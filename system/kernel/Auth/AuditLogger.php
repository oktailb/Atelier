<?php
/**
 * Atelier by GallusTech - Tamper-Evident Security & GDPR Audit Logger v2 (Phase J, Lot 3)
 *
 * Features:
 *   - Cryptographic SHA-384 hash-chain + HMAC-SHA-384 signature per log entry (zero breaking DDL changes)
 *   - Privacy-preserving path & IP pseudonymization when enabled in CryptoPolicyService
 *   - Independent chain integrity verification (`verifyChain()`) detecting edits, deletions or injections
 *   - External SIEM / WORM forwarding in CEF, JSON or OpenTelemetry format (anti-SSRF enforced)
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\HardeningService;
use Atelier\Kernel\Security\RateLimiter;
use Atelier\Kernel\Security\UrlValidator;
use Atelier\Kernel\Storage\CredentialVault;

class AuditLogger {

    public const GENESIS_HASH = '000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000'; // 96 hex zeros (384 bits)

    /**
     * Derives the instance-scoped HMAC key for log pseudonymization (SEC-2026-H15: never unsalted SHA-256).
     */
    private static function derivePseudonymKey(?string $projectRoot): string {
        $root = ($projectRoot !== null && trim($projectRoot) !== '')
            ? ConfigStore::resolveRoot($projectRoot)
            : ConfigStore::resolveRoot(dirname(__DIR__, 3));
        return CredentialVault::derivePurposeKey($root, 'audit_pseudonym_v1');
    }

    /**
     * Masks an IP address for privacy-preserving logging (zeros last IPv4 octet or keyed HMAC-SHA-256 for IPv6).
     */
    public static function pseudonymizeIp(string $ip, ?string $projectRoot = null): string {
        $clean = trim($ip);
        if ($clean === '' || $clean === 'cli' || $clean === 'unknown') return $clean;
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $clean);
            $parts[3] = '0';
            return implode('.', $parts);
        }
        $key = self::derivePseudonymKey($projectRoot);
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return 'ipv6:' . substr(hash_hmac('sha256', 'ip:' . strtolower($clean), $key), 0, 12);
        }
        return substr(hash_hmac('sha256', 'ip:' . $clean, $key), 0, 12);
    }

    /**
     * Redacts user filenames / subpaths under `users/<user>/...` with keyed HMAC-SHA-256 when log pseudonymization is active.
     */
    public static function pseudonymizePath(string $path, ?string $projectRoot = null): string {
        $norm = trim(str_replace('\\', '/', $path), '/');
        if ($norm === '') return '';
        if ($norm === 'users' || strpos($norm, 'users/') === 0) {
            $parts = explode('/', $norm);
            if (isset($parts[1]) && $parts[1] !== '') {
                $key = self::derivePseudonymKey($projectRoot);
                $userToken = substr(hash_hmac('sha256', 'user:' . strtolower($parts[1]), $key), 0, 12);
            } else {
                $userToken = 'anon';
            }
            return count($parts) > 2 ? ("users/{$userToken}/[redacted]") : ("users/{$userToken}");
        }
        return $path;
    }

    /**
     * Builds the canonical SHA-384 digest input for a single audit log row.
     */
    private static function computeEntryHash(string $prevHash, array $row, array $cleanDetails): string {
        $payload = json_encode([
            'prev_hash'   => $prevHash,
            'user_id'     => $row['user_id'] ?? null,
            'username'    => (string)($row['username'] ?? ''),
            'action'      => (string)($row['action'] ?? ''),
            'target_path' => (string)($row['target_path'] ?? ''),
            'ip_address'  => (string)($row['ip_address'] ?? ''),
            'status'      => (string)($row['status'] ?? ''),
            'details'     => $cleanDetails,
            'created_at'  => (int)($row['created_at'] ?? 0)
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return hash('sha384', (string)$payload);
    }

    private static function signEntryHash(string $root, string $entryHash, ?string $kid = null): string {
        $signKey = CredentialVault::derivePurposeKey($root, 'audit_chain_v2', $kid);
        return hash_hmac('sha384', 'atelier-audit-v2:' . $entryHash, $signKey);
    }

    private static function verifyEntrySignature(string $root, string $entryHash, string $recordedSig, ?string $kid = null): bool {
        if ($recordedSig === '') return false;
        if ($kid !== null && $kid !== '') {
            $expected = self::signEntryHash($root, $entryHash, $kid);
            if (hash_equals($expected, $recordedSig)) {
                return true;
            }
        }
        // Fallback across all keys in versioned keyring (handles pre-kid historical rows after key rotation)
        foreach (CredentialVault::deriveAllPurposeKeys($root, 'audit_chain_v2') as $signKey) {
            if (hash_equals(hash_hmac('sha384', 'atelier-audit-v2:' . $entryHash, $signKey), $recordedSig)) {
                return true;
            }
        }
        return false;
    }

    private static function getCheckpointPath(string $root): string {
        return rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/') . '/.audit_chain_checkpoint.json';
    }

    /**
     * Canonical signing payload for the external HMAC-SHA-384 chain-head checkpoint (SEC-2026-H15).
     *
     * @param array<string, mixed> $cp
     */
    private static function checkpointSigningInput(array $cp): string {
        return 'atelier-audit-cp-v2|'
            . (int)($cp['head_id'] ?? 0) . '|'
            . (string)($cp['head_hash'] ?? '') . '|'
            . (int)($cp['entry_count'] ?? 0) . '|'
            . (int)($cp['first_chained_id'] ?? 0) . '|'
            . (string)($cp['kid'] ?? '');
    }

    /**
     * Reads and verifies the external HMAC-SHA-384 chain-head checkpoint (survives master key rotations).
     *
     * @return array{exists: bool, valid: bool, data: ?array<string, mixed>}
     */
    private static function readAndVerifyCheckpoint(string $root): array {
        $path = self::getCheckpointPath($root);
        if (!is_file($path)) {
            return ['exists' => false, 'valid' => true, 'data' => null];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return ['exists' => true, 'valid' => false, 'data' => null];
        }
        $dec = @json_decode($raw, true);
        if (!is_array($dec) || empty($dec['mac']) || !is_string($dec['mac']) || empty($dec['head_hash'])) {
            return ['exists' => true, 'valid' => false, 'data' => null];
        }
        $input = self::checkpointSigningInput($dec);
        $recordedMac = $dec['mac'];
        $kid = isset($dec['kid']) && is_string($dec['kid']) && $dec['kid'] !== '' ? $dec['kid'] : null;
        if ($kid !== null) {
            $k = CredentialVault::derivePurposeKey($root, 'audit_chain_checkpoint_v2', $kid);
            if (hash_equals(hash_hmac('sha384', $input, $k), $recordedMac)) {
                return ['exists' => true, 'valid' => true, 'data' => $dec];
            }
        }
        foreach (CredentialVault::deriveAllPurposeKeys($root, 'audit_chain_checkpoint_v2') as $k) {
            if (hash_equals(hash_hmac('sha384', $input, $k), $recordedMac)) {
                return ['exists' => true, 'valid' => true, 'data' => $dec];
            }
        }
        return ['exists' => true, 'valid' => false, 'data' => null];
    }

    private static function writeSignedCheckpoint(
        string $root,
        int $headId,
        string $headHash,
        int $entryCount,
        int $firstChainedId,
        string $activeKid
    ): void {
        $path = self::getCheckpointPath($root);
        $cp = [
            'v'                => 2,
            'head_id'          => $headId,
            'head_hash'        => $headHash,
            'entry_count'      => $entryCount,
            'first_chained_id' => $firstChainedId,
            'kid'              => $activeKid,
            'updated_at'       => time()
        ];
        $key = CredentialVault::derivePurposeKey($root, 'audit_chain_checkpoint_v2', $activeKid);
        $cp['mac'] = hash_hmac('sha384', self::checkpointSigningInput($cp), $key);
        $json = json_encode($cp, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            return;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) !== false) {
            @chmod($tmp, 0600);
            if (!@rename($tmp, $path)) {
                @file_put_contents($path, $json . "\n", LOCK_EX);
                @unlink($tmp);
            }
            @chmod($path, 0600);
        }
    }

    public static function enqueueSiemEvent(string $root, array $rowData): void {
        try {
            $cacheDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/') . '/cache';
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0700, true);
            $queueFile = $cacheDir . '/siem_queue.jsonl';
            // Cap spool at 5 MB to prevent unbounded growth if SIEM stays offline
            if (is_file($queueFile) && @filesize($queueFile) > 5242880) {
                return;
            }
            $line = json_encode($rowData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($line !== false) {
                @file_put_contents($queueFile, $line . "\n", FILE_APPEND | LOCK_EX);
                @chmod($queueFile, 0600);
            }
        } catch (\Throwable $e) {
            // Non-blocking best-effort spool
        }
    }

    /**
     * Drains queued SIEM events asynchronously (invoked by `bin/worker.php` or maintenance tasks).
     */
    public static function flushSiemQueue(string $projectRoot, int $maxBatch = 50): array {
        $root = ConfigStore::resolveRoot($projectRoot);
        $queueFile = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/') . '/cache/siem_queue.jsonl';
        if (!is_file($queueFile)) {
            return ['sent' => 0, 'failed' => 0, 'remaining' => 0];
        }
        $pol = HardeningService::getPolicy($root);
        if (empty($pol['siem_enabled']) || empty($pol['siem_endpoint'])) {
            return ['sent' => 0, 'failed' => 0, 'remaining' => 0];
        }
        // Security (AUD-2026-12): Atomically rename spool to a unique `.draining` file so concurrent appends are never lost
        $drainingFile = $queueFile . '.draining.' . bin2hex(random_bytes(4));
        if (!@rename($queueFile, $drainingFile)) {
            return ['sent' => 0, 'failed' => 0, 'remaining' => 0];
        }
        $lines = @file($drainingFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || empty($lines)) {
            @unlink($drainingFile);
            return ['sent' => 0, 'failed' => 0, 'remaining' => 0];
        }
        $sent = 0;
        $failed = 0;
        $keep = [];
        foreach ($lines as $idx => $ln) {
            if ($idx >= $maxBatch) {
                $keep[] = $ln;
                continue;
            }
            $row = @json_decode($ln, true);
            if (!is_array($row)) continue;
            $r = self::forwardToSiem($root, $row, $pol);
            if (!empty($r['success'])) {
                $sent++;
            } else {
                $failed++;
                $keep[] = $ln;
            }
        }
        @unlink($drainingFile);
        if (!empty($keep)) {
            @file_put_contents($queueFile, implode("\n", $keep) . "\n", FILE_APPEND | LOCK_EX);
            @chmod($queueFile, 0600);
        }
        return ['sent' => $sent, 'failed' => $failed, 'remaining' => count($keep)];
    }

    public static function log(
        string $baseOrRoot,
        string $action,
        string $targetPath = '',
        string $status = 'ok',
        array $details = []
    ): void {
        try {
            $root = ConfigStore::resolveRoot($baseOrRoot);
            $policy = CryptoPolicyService::getPolicy($root);
            $pseudo = !empty($policy['pseudonymize_logs']);

            $store = AtelierStore::forRoot($baseOrRoot);
            $user = AuthManager::getCurrentUser();
            $rawUsername = $user ? (string)$user['username'] : (AuthManager::isAdminLoggedIn() ? 'admin' : 'guest');
            $rawIp = RateLimiter::getClientIp();

            $loggedTarget = $pseudo ? self::pseudonymizePath($targetPath, $root) : $targetPath;
            $loggedIp = $pseudo ? self::pseudonymizeIp($rawIp, $root) : $rawIp;
            $cleanDetails = $details;
            unset($cleanDetails['_chain']);
            if ($pseudo && !empty($cleanDetails)) {
                foreach ($cleanDetails as $k => $v) {
                    if (is_string($v) && (stripos((string)$k, 'path') !== false || stripos((string)$k, 'file') !== false || strpos($v, 'users/') === 0)) {
                        $cleanDetails[$k] = self::pseudonymizePath($v, $root);
                    }
                }
            }

            // Security (AUD-2026-12 / SEC-2026-H15): Serialize chain-head read + insert + HMAC checkpoint under exclusive flock
            $lockDir = ConfigStore::getStorageDir($root);
            if (!is_dir($lockDir)) {
                @mkdir($lockDir, 0755, true);
            }
            $chainLockPath = $lockDir . '/.audit_chain.lock';
            $chainLockFp = @fopen($chainLockPath, 'c+b');
            if ($chainLockFp) {
                @chmod($chainLockPath, 0600);
                @flock($chainLockFp, LOCK_EX);
            }
            try {
                $prevCp = self::readAndVerifyCheckpoint($root);
                $cpValidData = ($prevCp['exists'] && $prevCp['valid'] && is_array($prevCp['data'])) ? $prevCp['data'] : null;

                // Retrieve previous chain head hash
                $prevHash = self::GENESIS_HASH;
                $lastRows = $store->select('audit_logs', [], ['id' => 'DESC'], 1);
                if (!empty($lastRows) && is_array($lastRows[0])) {
                    $prevDecoded = @json_decode((string)($lastRows[0]['details_json'] ?? '{}'), true);
                    if (is_array($prevDecoded) && !empty($prevDecoded['_chain']['entry_hash'])) {
                        $prevHash = (string)$prevDecoded['_chain']['entry_hash'];
                    }
                }
                // SEC-2026-H15: If DB was truncated/wiped since last valid checkpoint, anchor new row to checkpoint head hash
                if ($cpValidData !== null && !empty($cpValidData['head_hash']) && is_string($cpValidData['head_hash'])
                    && !hash_equals($cpValidData['head_hash'], $prevHash)) {
                    $prevHash = $cpValidData['head_hash'];
                }

                $now = time();
                $rowData = [
                    'user_id'     => $user ? (int)$user['id'] : null,
                    'username'    => $rawUsername,
                    'action'      => $action,
                    'target_path' => $loggedTarget,
                    'ip_address'  => $loggedIp,
                    'status'      => $status,
                    'created_at'  => $now
                ];

                $activeKid = CredentialVault::getActiveKeyId($root);
                $entryHash = self::computeEntryHash($prevHash, $rowData, $cleanDetails);
                $sig = self::signEntryHash($root, $entryHash, $activeKid);
                $storedDetails = $cleanDetails;
                $storedDetails['_chain'] = [
                    'v'          => 2,
                    'alg'        => 'SHA-384+HMAC-SHA-384',
                    'kid'        => $activeKid,
                    'prev_hash'  => $prevHash,
                    'entry_hash' => $entryHash,
                    'sig'        => $sig
                ];

                $rowData['details_json'] = json_encode($storedDetails, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
                $insertedId = (int)$store->insert('audit_logs', $rowData);
                $rowData['id'] = $insertedId;

                // SEC-2026-H15: Advance HMAC-SHA-384 signed chain-head checkpoint outside audit_logs.
                // Never overwrite an existing tampered checkpoint so verifyChain() always reports checkpoint_tampered.
                if (!($prevCp['exists'] && !$prevCp['valid'])) {
                    if ($cpValidData !== null) {
                        $prevCount = (int)($cpValidData['entry_count'] ?? 0);
                        $firstChainedId = (int)($cpValidData['first_chained_id'] ?? 0);
                        $nextCount = $prevCount > 0 ? ($prevCount + 1) : 0;
                    } elseif (hash_equals(self::GENESIS_HASH, $prevHash)) {
                        $nextCount = 1;
                        $firstChainedId = $insertedId;
                    } else {
                        // First checkpoint created on an already-chained pre-upgrade DB: protect head without miscounting legacy rows
                        $nextCount = 0;
                        $firstChainedId = 0;
                    }
                    self::writeSignedCheckpoint($root, $insertedId, $entryHash, $nextCount, $firstChainedId, $activeKid);
                }
            } finally {
                if ($chainLockFp) {
                    @flock($chainLockFp, LOCK_UN);
                    @fclose($chainLockFp);
                }
            }

            // AUD-J-11: Enqueue SIEM WORM events non-blockingly so slow/offline SIEM never stalls user API requests
            if (class_exists('\Atelier\Kernel\Security\HardeningService')) {
                $hardPol = HardeningService::getPolicy($root);
                if (!empty($hardPol['siem_enabled']) && !empty($hardPol['siem_endpoint'])) {
                    self::enqueueSiemEvent($root, $rowData);
                }
            }
        } catch (\Throwable $e) {
            // Never break user flow if audit logging fails
        }
    }

    public static function recent(string $baseOrRoot, int $limit = 50): array {
        $store = AtelierStore::forRoot($baseOrRoot);
        return $store->select('audit_logs', [], ['created_at' => 'DESC', 'id' => 'DESC'], max(1, min($limit, 200)));
    }

    /**
     * Verifies the cryptographic SHA-384 hash-chain, HMAC-SHA-384 signatures, genesis anchor,
     * and external HMAC-signed chain-head checkpoint (SEC-2026-H15: detects full wipe,
     * tail/head truncation, >500-row genesis breaks, and `_chain` stripping).
     */
    public static function verifyChain(string $baseOrRoot, int $limit = 500): array {
        $root = ConfigStore::resolveRoot($baseOrRoot);
        $store = AtelierStore::forRoot($baseOrRoot);
        $maxRows = max(1, min($limit, 5000));

        $lockDir = ConfigStore::getStorageDir($root);
        $chainLockFp = is_dir($lockDir) ? @fopen($lockDir . '/.audit_chain.lock', 'c+b') : false;
        if ($chainLockFp) {
            @flock($chainLockFp, LOCK_SH);
        }

        try {
            $totalRows = $store->count('audit_logs', []);
            $rows = array_reverse($store->select('audit_logs', [], ['id' => 'DESC'], $maxRows));
            $isFullScan = ($totalRows <= count($rows));
            $cpStatus = self::readAndVerifyCheckpoint($root);
            $cpData = ($cpStatus['exists'] && $cpStatus['valid'] && is_array($cpStatus['data'])) ? $cpStatus['data'] : null;
            $cpFirstChainedId = $cpData !== null ? (int)($cpData['first_chained_id'] ?? 0) : 0;

            $checked = 0;
            $legacyUnhashed = 0;
            $broken = [];
            $expectedPrev = null;
            $seenChained = false;
            $headHash = self::GENESIS_HASH;
            $firstId = null;
            $firstChainedId = null;
            $lastId = null;

            foreach ($rows as $row) {
                $id = (int)($row['id'] ?? 0);
                if ($firstId === null) $firstId = $id;
                $lastId = $id;

                $decoded = @json_decode((string)($row['details_json'] ?? '{}'), true);
                if (!is_array($decoded) || empty($decoded['_chain']) || !is_array($decoded['_chain'])) {
                    $legacyUnhashed++;
                    // Security (AUD-2026-12 / SEC-2026-H15): Flag any unhashed row after chained entries OR at/after anchored first_chained_id
                    if ($seenChained) {
                        $broken[] = ['id' => $id, 'action' => (string)($row['action'] ?? ''), 'reasons' => ['unhashed_after_chain']];
                    } elseif ($cpFirstChainedId > 0 && $id >= $cpFirstChainedId) {
                        $broken[] = ['id' => $id, 'action' => (string)($row['action'] ?? ''), 'reasons' => ['stripped_chain_entry']];
                    }
                    continue;
                }
                $chain = $decoded['_chain'];
                $cleanDetails = $decoded;
                unset($cleanDetails['_chain']);

                $checked++;
                if ($firstChainedId === null) {
                    $firstChainedId = $id;
                }
                $prevHash = (string)($chain['prev_hash'] ?? '');
                $recordedHash = (string)($chain['entry_hash'] ?? '');
                $recordedSig = (string)($chain['sig'] ?? '');

                $reasons = [];
                if (!$seenChained) {
                    // On a full scan (or when this row is the anchored first chained entry), verify GENESIS_HASH
                    if (($isFullScan || ($cpFirstChainedId > 0 && $id === $cpFirstChainedId))
                        && !hash_equals(self::GENESIS_HASH, $prevHash)) {
                        $reasons[] = 'broken_genesis_link';
                    }
                } elseif ($expectedPrev !== null && !hash_equals($expectedPrev, $prevHash)) {
                    $reasons[] = 'broken_prev_link';
                }
                $seenChained = true;
                $recomputed = self::computeEntryHash($prevHash, $row, $cleanDetails);
                if (!hash_equals($recomputed, $recordedHash)) {
                    $reasons[] = 'entry_hash_mismatch';
                }
                $entryKid = isset($chain['kid']) && is_string($chain['kid']) ? $chain['kid'] : null;
                if (!self::verifyEntrySignature($root, $recordedHash, $recordedSig, $entryKid)) {
                    $reasons[] = 'hmac_signature_mismatch';
                }
                if (!empty($reasons)) {
                    $broken[] = ['id' => $id, 'action' => (string)($row['action'] ?? ''), 'reasons' => $reasons];
                }
                $expectedPrev = $recordedHash;
                $headHash = $recordedHash;
            }

            // SEC-2026-H15: When table exceeds $maxRows (!isFullScan), still verify the earliest chained row's GENESIS_HASH
            if (!$isFullScan && $totalRows > 0) {
                $genesisRow = ($cpFirstChainedId > 0)
                    ? $store->selectOne('audit_logs', ['id' => $cpFirstChainedId])
                    : null;
                if ($genesisRow === null && $cpFirstChainedId === 0) {
                    $earliest = $store->select('audit_logs', [], ['id' => 'ASC'], 1);
                    $genesisRow = !empty($earliest) && is_array($earliest[0]) ? $earliest[0] : null;
                }
                if (!is_array($genesisRow)) {
                    $broken[] = ['id' => $cpFirstChainedId, 'action' => 'genesis', 'reasons' => ['missing_genesis_entry']];
                } else {
                    $gDec = @json_decode((string)($genesisRow['details_json'] ?? '{}'), true);
                    $gChain = (is_array($gDec) && is_array($gDec['_chain'] ?? null)) ? $gDec['_chain'] : null;
                    if ($gChain === null) {
                        if ($cpFirstChainedId > 0) {
                            $broken[] = ['id' => (int)($genesisRow['id'] ?? 0), 'action' => (string)($genesisRow['action'] ?? ''), 'reasons' => ['stripped_genesis_entry']];
                        }
                    } else {
                        $gPrev = (string)($gChain['prev_hash'] ?? '');
                        $gHash = (string)($gChain['entry_hash'] ?? '');
                        $gSig = (string)($gChain['sig'] ?? '');
                        $gKid = isset($gChain['kid']) && is_string($gChain['kid']) ? $gChain['kid'] : null;
                        $gClean = $gDec;
                        unset($gClean['_chain']);
                        $gReasons = [];
                        if (!hash_equals(self::GENESIS_HASH, $gPrev)) {
                            $gReasons[] = 'broken_genesis_link';
                        }
                        if (!hash_equals(self::computeEntryHash($gPrev, $genesisRow, $gClean), $gHash)) {
                            $gReasons[] = 'entry_hash_mismatch';
                        }
                        if (!self::verifyEntrySignature($root, $gHash, $gSig, $gKid)) {
                            $gReasons[] = 'hmac_signature_mismatch';
                        }
                        if (!empty($gReasons)) {
                            $broken[] = ['id' => (int)($genesisRow['id'] ?? 0), 'action' => (string)($genesisRow['action'] ?? ''), 'reasons' => $gReasons];
                        }
                    }
                }
            }

            // SEC-2026-H15: External HMAC-SHA-384 checkpoint validation (detects wipe, tail rollback, head deletion, stripping)
            $checkpointVerified = false;
            if ($cpStatus['exists']) {
                if (!$cpStatus['valid'] || $cpData === null) {
                    $broken[] = ['id' => 0, 'action' => 'checkpoint', 'reasons' => ['checkpoint_tampered']];
                } else {
                    $cpHeadId = (int)($cpData['head_id'] ?? 0);
                    $cpHeadHash = (string)($cpData['head_hash'] ?? '');
                    $cpEntryCount = (int)($cpData['entry_count'] ?? 0);
                    $cpOk = true;
                    if ($cpHeadId > 0 && ($totalRows === 0 || $checked === 0)) {
                        $broken[] = ['id' => 0, 'action' => 'audit_logs', 'reasons' => ['audit_table_wiped_or_stripped']];
                        $cpOk = false;
                    } else {
                        if ($cpHeadId > 0 && ((int)($lastId ?? 0) !== $cpHeadId || !hash_equals($cpHeadHash, $headHash))) {
                            $broken[] = ['id' => (int)($lastId ?? 0), 'action' => 'audit_logs', 'reasons' => ['head_checkpoint_mismatch']];
                            $cpOk = false;
                        }
                        if ($cpEntryCount > 0 && (($isFullScan && $checked < $cpEntryCount) || (!$isFullScan && $totalRows < $cpEntryCount))) {
                            $broken[] = ['id' => 0, 'action' => 'audit_logs', 'reasons' => ['entries_deleted_or_stripped']];
                            $cpOk = false;
                        }
                        if ($isFullScan && $cpFirstChainedId > 0 && ($firstChainedId === null || $firstChainedId > $cpFirstChainedId)) {
                            $broken[] = ['id' => (int)($firstChainedId ?? 0), 'action' => 'audit_logs', 'reasons' => ['head_entries_stripped_or_deleted']];
                            $cpOk = false;
                        }
                    }
                    $checkpointVerified = $cpOk;
                }
            } elseif ($totalRows > 0 && $checked === 0) {
                // Non-empty audit table with zero chained rows and no checkpoint -> flag unchained/stripped logs
                $broken[] = ['id' => (int)($firstId ?? 0), 'action' => 'audit_logs', 'reasons' => ['all_entries_unhashed']];
            }

            return [
                'success'             => true,
                'valid'               => empty($broken),
                'checked'             => $checked,
                'total_rows'          => $totalRows,
                'legacy_unhashed'     => $legacyUnhashed,
                'checkpoint_verified' => $checkpointVerified,
                'broken_count'        => count($broken),
                'broken_entries'      => array_slice($broken, 0, 25),
                'head_hash'           => $headHash,
                'first_id'            => $firstId,
                'last_id'             => $lastId,
                'algorithm'           => 'SHA-384+HMAC-SHA-384'
            ];
        } finally {
            if ($chainLockFp) {
                @flock($chainLockFp, LOCK_UN);
                @fclose($chainLockFp);
            }
        }
    }

    /**
     * Formats an audit row in Common Event Format (CEF:0) for SIEM ingestion.
     */
    public static function formatCef(array $row): string {
        $esc = static function (string $s): string {
            return str_replace(['\\', '|', '=', "\r", "\n"], ['\\\\', '\\|', '\\=', ' ', ' '], $s);
        };
        $action = $esc((string)($row['action'] ?? 'event'));
        $status = (string)($row['status'] ?? 'ok');
        $severity = ($status === 'ok') ? 3 : (($status === 'blocked') ? 7 : 6);
        $ts = ((int)($row['created_at'] ?? time())) * 1000;
        $ext = sprintf(
            'rt=%d suser=%s src=%s fname=%s outcome=%s',
            $ts,
            $esc((string)($row['username'] ?? 'guest')),
            $esc((string)($row['ip_address'] ?? '')),
            $esc((string)($row['target_path'] ?? '')),
            $esc($status)
        );
        return "CEF:0|GallusTech|Atelier|2.0|{$action}|{$action}|{$severity}|{$ext}";
    }

    /**
     * Formats an audit row as an OpenTelemetry LogRecord JSON payload.
     */
    public static function formatOtel(array $row): array {
        $tsNano = (string)(((int)($row['created_at'] ?? time())) * 1000000000);
        return [
            'resourceLogs' => [[
                'resource' => [
                    'attributes' => [
                        ['key' => 'service.name', 'value' => ['stringValue' => 'atelier-webos']]
                    ]
                ],
                'scopeLogs' => [[
                    'logRecords' => [[
                        'timeUnixNano' => $tsNano,
                        'severityText' => ((string)($row['status'] ?? 'ok')) === 'ok' ? 'INFO' : 'WARN',
                        'body'         => ['stringValue' => (string)($row['action'] ?? 'audit')],
                        'attributes'   => [
                            ['key' => 'atelier.username', 'value' => ['stringValue' => (string)($row['username'] ?? 'guest')]],
                            ['key' => 'atelier.target', 'value' => ['stringValue' => (string)($row['target_path'] ?? '')]],
                            ['key' => 'atelier.status', 'value' => ['stringValue' => (string)($row['status'] ?? 'ok')]],
                            ['key' => 'client.address', 'value' => ['stringValue' => (string)($row['ip_address'] ?? '')]]
                        ]
                    ]]
                ]]
            ]]
        ];
    }

    /**
     * Forwards a single audit entry to an external SIEM collector (anti-SSRF enforced).
     */
    public static function forwardToSiem(string $projectRoot, array $row, ?array $policy = null): array {
        $pol = $policy ?: HardeningService::getPolicy($projectRoot);
        $endpoint = trim((string)($pol['siem_endpoint'] ?? ''));
        if ($endpoint === '' || !preg_match('#^https?://#i', $endpoint)) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid HTTP(S) SIEM collector endpoint is required.'];
        }
        $allowLan = !empty($pol['siem_allow_lan']);
        $validated = $allowLan
            ? UrlValidator::resolveAndValidateLanUrl($endpoint)
            : UrlValidator::resolveAndValidateUrl($endpoint);
        if ($validated === null) {
            return ['success' => false, 'status' => 400, 'error' => 'SIEM endpoint blocked by anti-SSRF validator.'];
        }
        if (!function_exists('curl_init')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP cURL extension is required for SIEM forwarding.'];
        }

        $format = strtolower((string)($pol['siem_format'] ?? 'json'));
        if ($format === 'cef') {
            $body = self::formatCef($row);
            $contentType = 'text/plain; charset=utf-8';
        } elseif ($format === 'otel') {
            $body = json_encode(self::formatOtel($row), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $contentType = 'application/json';
        } else {
            $body = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $contentType = 'application/json';
        }

        $headers = ['Content-Type: ' . $contentType];
        if (!empty($pol['siem_secret_enc'])) {
            $dec = CredentialVault::decryptJson($projectRoot, (string)$pol['siem_secret_enc']);
            $sec = (string)($dec['secret'] ?? '');
            if ($sec !== '') {
                $headers[] = 'X-Atelier-SIEM-Signature: sha384=' . hash_hmac('sha384', $body, $sec);
            }
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if (!empty($validated['ips'][0]) && !filter_var($validated['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            $pinIp = (strpos($validated['ips'][0], ':') !== false) ? ('[' . $validated['ips'][0] . ']') : $validated['ips'][0];
            curl_setopt($ch, CURLOPT_RESOLVE, [$validated['host'] . ':' . $validated['port'] . ':' . $pinIp]);
        }
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $ok = ($resp !== false) && ($code >= 200 && $code < 300);
        return [
            'success'   => $ok,
            'status'    => $ok ? 200 : 502,
            'http_code' => $code,
            'error'     => $ok ? null : ($err !== '' ? $err : "SIEM collector returned HTTP {$code}")
        ];
    }

    public static function testSiemConnection(string $projectRoot, ?array $override = null): array {
        $pol = HardeningService::getPolicy($projectRoot);
        $persistedEndpoint = trim((string)($pol['siem_endpoint'] ?? ''));
        if (is_array($override)) {
            if (!empty($override['siem_endpoint'])) {
                $overrideEndpoint = trim((string)$override['siem_endpoint']);
                // AUD-J-03: Never forward persisted SIEM HMAC secret to an untrusted override origin
                $originOf = static function (string $url): string {
                    $p = @parse_url($url);
                    if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return '';
                    $sch = strtolower((string)$p['scheme']);
                    $host = strtolower((string)$p['host']);
                    $port = isset($p['port']) ? (int)$p['port'] : ($sch === 'https' ? 443 : 80);
                    return $sch . '://' . $host . ':' . $port;
                };
                if ($persistedEndpoint === '' || $originOf($overrideEndpoint) !== $originOf($persistedEndpoint)) {
                    $pol['siem_secret_enc'] = '';
                }
                $pol['siem_endpoint'] = $overrideEndpoint;
            }
            if (!empty($override['siem_format'])) $pol['siem_format'] = (string)$override['siem_format'];
            if (array_key_exists('siem_allow_lan', $override)) $pol['siem_allow_lan'] = !empty($override['siem_allow_lan']);
        }
        $probeRow = [
            'id'          => 0,
            'username'    => 'system',
            'action'      => 'siem_connectivity_test',
            'target_path' => 'hardening_siem',
            'ip_address'  => '0.0.0.0',
            'status'      => 'ok',
            'created_at'  => time()
        ];
        return self::forwardToSiem($projectRoot, $probeRow, $pol);
    }
}
