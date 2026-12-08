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
     * Masks an IP address for privacy-preserving logging (zeros last IPv4 octet or hashes IPv6).
     */
    public static function pseudonymizeIp(string $ip): string {
        $clean = trim($ip);
        if ($clean === '' || $clean === 'cli' || $clean === 'unknown') return $clean;
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $clean);
            $parts[3] = '0';
            return implode('.', $parts);
        }
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return 'ipv6:' . substr(hash('sha256', $clean), 0, 12);
        }
        return substr(hash('sha256', $clean), 0, 12);
    }

    /**
     * Redacts user filenames / subpaths under `users/<user>/...` when log pseudonymization is active.
     */
    public static function pseudonymizePath(string $path): string {
        $norm = trim(str_replace('\\', '/', $path), '/');
        if ($norm === '') return '';
        if ($norm === 'users' || strpos($norm, 'users/') === 0) {
            $parts = explode('/', $norm);
            $userToken = isset($parts[1]) && $parts[1] !== '' ? substr(hash('sha256', $parts[1]), 0, 8) : 'anon';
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

            $loggedTarget = $pseudo ? self::pseudonymizePath($targetPath) : $targetPath;
            $loggedIp = $pseudo ? self::pseudonymizeIp($rawIp) : $rawIp;
            $cleanDetails = $details;
            unset($cleanDetails['_chain']);
            if ($pseudo && !empty($cleanDetails)) {
                foreach ($cleanDetails as $k => $v) {
                    if (is_string($v) && (stripos((string)$k, 'path') !== false || stripos((string)$k, 'file') !== false || strpos($v, 'users/') === 0)) {
                        $cleanDetails[$k] = self::pseudonymizePath($v);
                    }
                }
            }

            // Security (AUD-2026-12): Serialize chain-head read + insert under an exclusive flock to prevent concurrent forks
            $lockDir = ConfigStore::getStorageDir($root);
            if (!is_dir($lockDir)) {
                @mkdir($lockDir, 0755, true);
            }
            $chainLockFp = @fopen($lockDir . '/.audit_chain.lock', 'c+');
            if ($chainLockFp) {
                @flock($chainLockFp, LOCK_EX);
            }
            try {
                // Retrieve previous chain head hash
                $prevHash = self::GENESIS_HASH;
                $lastRows = $store->select('audit_logs', [], ['id' => 'DESC'], 1);
                if (!empty($lastRows) && is_array($lastRows[0])) {
                    $prevDecoded = @json_decode((string)($lastRows[0]['details_json'] ?? '{}'), true);
                    if (is_array($prevDecoded) && !empty($prevDecoded['_chain']['entry_hash'])) {
                        $prevHash = (string)$prevDecoded['_chain']['entry_hash'];
                    }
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
                $insertedId = $store->insert('audit_logs', $rowData);
                $rowData['id'] = $insertedId;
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
     * Verifies the cryptographic SHA-384 hash-chain & HMAC-SHA-384 signatures of stored audit logs.
     */
    public static function verifyChain(string $baseOrRoot, int $limit = 500): array {
        $root = ConfigStore::resolveRoot($baseOrRoot);
        $store = AtelierStore::forRoot($baseOrRoot);
        $maxRows = max(1, min($limit, 5000));
        $rows = array_reverse($store->select('audit_logs', [], ['id' => 'DESC'], $maxRows));
        $isFullScan = (count($rows) < $maxRows);

        $checked = 0;
        $legacyUnhashed = 0;
        $broken = [];
        $expectedPrev = null;
        $seenChained = false;
        $headHash = self::GENESIS_HASH;
        $firstId = null;
        $lastId = null;

        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($firstId === null) $firstId = $id;
            $lastId = $id;

            $decoded = @json_decode((string)($row['details_json'] ?? '{}'), true);
            if (!is_array($decoded) || empty($decoded['_chain']) || !is_array($decoded['_chain'])) {
                $legacyUnhashed++;
                // Security (AUD-2026-12): An unhashed entry AFTER chained v2 entries indicates tampering/injection
                if ($seenChained) {
                    $broken[] = ['id' => $id, 'action' => (string)($row['action'] ?? ''), 'reasons' => ['unhashed_after_chain']];
                }
                continue;
            }
            $chain = $decoded['_chain'];
            $cleanDetails = $decoded;
            unset($cleanDetails['_chain']);

            $checked++;
            $prevHash = (string)($chain['prev_hash'] ?? '');
            $recordedHash = (string)($chain['entry_hash'] ?? '');
            $recordedSig = (string)($chain['sig'] ?? '');

            $reasons = [];
            if (!$seenChained) {
                // On a full scan with no prior truncation, the very first chained entry must anchor to GENESIS_HASH
                if ($isFullScan && !hash_equals(self::GENESIS_HASH, $prevHash)) {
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

        return [
            'success'         => true,
            'valid'           => empty($broken),
            'checked'         => $checked,
            'legacy_unhashed' => $legacyUnhashed,
            'broken_count'    => count($broken),
            'broken_entries'  => array_slice($broken, 0, 25),
            'head_hash'       => $headHash,
            'first_id'        => $firstId,
            'last_id'         => $lastId,
            'algorithm'       => 'SHA-384+HMAC-SHA-384'
        ];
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
