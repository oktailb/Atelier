<?php
/**
 * Atelier by GallusTech - Instance Cryptographic Policy & Zero-Knowledge E2EE Key Registry
 * (Phase J, Lot 1 — CNSA 2.0 / NIST Level 5 Crypto-Agile Profile)
 *
 * Architectural guarantees:
 *   - Binary instance policy for user spaces (`storage/users/`):
 *       1. `standard_webdav` : Classic server-side user spaces with native OS WebDAV `/dav/`
 *       2. `e2ee_encrypted`  : 100% client-side Zero-Knowledge E2EE user spaces; WebDAV disabled on user homes/shares
 *   - Common/public gallery (`storage/media/`) ALWAYS remains unencrypted for public media, streaming & galleries.
 *   - Curves <= 256 bits (`P-256`, `secp256r1`, `X25519`, `Ed25519`, `RSA-2048`) are strictly rejected.
 *   - Allowed Level-5 suites:
 *       - `p384-mlkem1024-aes256gcm-sha384` (Hybrid ECDH P-384 + FIPS 203 ML-KEM-1024 + AES-256-GCM + HKDF-SHA-384)
 *       - `p521-mlkem1024-aes256gcm-sha512` (Hybrid ECDH P-521 + FIPS 203 ML-KEM-1024 + AES-256-GCM + HKDF-SHA-512)
 *       - `mlkem1024-pure-aes256gcm-sha512` (Pure Post-Quantum FIPS 203 ML-KEM-1024, zero ECC + AES-256-GCM + HKDF-SHA-512)
 *   - The server NEVER receives or stores plaintext passphrases, master keys, or private keys.
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Backup\InstanceBackupService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\FS\CacheManager;

class CryptoPolicyService {

    public const MODE_STANDARD_WEBDAV = 'standard_webdav';
    public const MODE_E2EE_ENCRYPTED = 'e2ee_encrypted';
    public const LEGACY_ADMIN_USER_ID = -1;

    /**
     * Resolves the current vault actor ID:
     *   - Multi-user account -> positive `users.id`
     *   - Legacy single-admin session -> `users.id` for username `'admin'` if present, else `LEGACY_ADMIN_USER_ID` (`-1`)
     *   - Unauthenticated / guest -> `0`
     */
    public static function resolveVaultActorId(string $projectRoot): int {
        $user = \Atelier\Kernel\Auth\AuthManager::getCurrentUser();
        if (is_array($user) && !empty($user['id'])) {
            return (int)$user['id'];
        }
        if (\Atelier\Kernel\Auth\AuthManager::isAdminLoggedIn()) {
            try {
                $store = AtelierStore::forRoot(self::normalizeRoot($projectRoot));
                $adminRow = $store->selectOne('users', ['username' => 'admin']);
                if (is_array($adminRow) && !empty($adminRow['id'])) {
                    return (int)$adminRow['id'];
                }
            } catch (\Throwable $e) {
                // Fallback to synthetic legacy admin ID
            }
            return self::LEGACY_ADMIN_USER_ID;
        }
        return 0;
    }

    private static function isValidVaultActorId(int $userId): bool {
        return $userId > 0 || $userId === self::LEGACY_ADMIN_USER_ID;
    }

    private static function resolveActorRecord(string $root, int $userId): ?array {
        if ($userId === self::LEGACY_ADMIN_USER_ID) {
            return [
                'id'           => self::LEGACY_ADMIN_USER_ID,
                'username'     => 'admin',
                'display_name' => 'Admin',
                'role'         => 'superadmin',
                'home_dir'     => 'users/admin',
                'public_key'   => '',
                'key_salt'     => ''
            ];
        }
        if ($userId <= 0) return null;
        $store = AtelierStore::forRoot($root);
        return $store->selectOne('users', ['id' => $userId]) ?: null;
    }

    public const ALLOWED_SUITES = [
        'p384-mlkem1024-aes256gcm-sha384' => [
            'id'           => 'p384-mlkem1024-aes256gcm-sha384',
            'label'        => 'Hybride P-384 + ML-KEM-1024 (AES-256-GCM / SHA-384)',
            'ecc_curve'    => 'P-384',
            'pqc_kem'      => 'ML-KEM-1024',
            'symmetric'    => 'AES-256-GCM',
            'hash'         => 'SHA-384',
            'nist_level'   => 5,
            'hybrid'       => true
        ],
        'p521-mlkem1024-aes256gcm-sha512' => [
            'id'           => 'p521-mlkem1024-aes256gcm-sha512',
            'label'        => 'Hybride P-521 + ML-KEM-1024 (AES-256-GCM / SHA-512)',
            'ecc_curve'    => 'P-521',
            'pqc_kem'      => 'ML-KEM-1024',
            'symmetric'    => 'AES-256-GCM',
            'hash'         => 'SHA-512',
            'nist_level'   => 5,
            'hybrid'       => true
        ],
        'mlkem1024-pure-aes256gcm-sha512' => [
            'id'           => 'mlkem1024-pure-aes256gcm-sha512',
            'label'        => 'PQC Pur ML-KEM-1024 (Zéro ECC, AES-256-GCM / SHA-512)',
            'ecc_curve'    => null,
            'pqc_kem'      => 'ML-KEM-1024',
            'symmetric'    => 'AES-256-GCM',
            'hash'         => 'SHA-512',
            'nist_level'   => 5,
            'hybrid'       => false
        ]
    ];

    /** Patterns explicitly forbidden under the >=384-bit ECC / CNSA 2.0 floor */
    private const FORBIDDEN_WEAK_CURVE_PATTERNS = [
        'p-256', 'p256', 'secp256r1', 'prime256v1', 'nistp256',
        'x25519', 'ed25519', 'curve25519', 'secp256k1', 'rsa-2048', 'rsa2048', 'sha-1', 'sha1', 'md5'
    ];

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', ConfigStore::resolveRoot($projectRoot)), '/');
    }

    public static function getPolicyPath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        return $storageDir . '/crypto_policy.json';
    }

    public const ALLOWED_PADDING_MODES = ['none', 'block_64k', 'pow2'];

    public const AI_E2EE_SOVEREIGN_ONLY = 'sovereign_only';
    public const AI_E2EE_CLOUD_NO_CONTEXT = 'cloud_no_e2ee_context';
    public const AI_E2EE_ALLOW_WITH_WARNING = 'allow_cloud_with_warning';
    public const ALLOWED_AI_E2EE_MODES = [
        self::AI_E2EE_SOVEREIGN_ONLY,
        self::AI_E2EE_CLOUD_NO_CONTEXT,
        self::AI_E2EE_ALLOW_WITH_WARNING
    ];

    /** Well-known third-party cloud LLM provider types/hosts blocked under Sovereign AI E2EE mode */
    private const THIRD_PARTY_CLOUD_AI_TYPES = ['anthropic', 'gemini'];
    private const THIRD_PARTY_CLOUD_AI_HOSTS = [
        'api.openai.com', 'api.anthropic.com', 'generativelanguage.googleapis.com',
        'openrouter.ai', 'api.mistral.ai', 'api.groq.com', 'api.together.xyz',
        'api.deepseek.com', 'api.cohere.com', 'api.perplexity.ai', 'api.x.ai'
    ];

    public static function getDefaultPolicy(): array {
        return [
            'user_storage_mode'               => self::MODE_STANDARD_WEBDAV,
            'active_suite_id'                 => 'p384-mlkem1024-aes256gcm-sha384',
            'reject_curves_under_384'         => true,
            'argon2_memory_kb'                => 65536,   // 64 MiB
            'argon2_iterations'               => 3,
            'argon2_parallelism'              => 1,
            'pbkdf2_iterations'               => 600000,  // WebCrypto fallback when Argon2 WASM is not loaded
            'chunk_size_mb'                   => 2,       // 1..4 MB streaming E2EE chunks
            'require_recovery_key_confirm'    => true,
            'suite_generation'                => 1,
            // Phase J, Lot 2: Metadata / Size Padding, Opaque UUID Manifest, Sovereign AI (3-level) & Audit Log Minimization
            'padding_mode'                    => 'none',  // 'none' | 'block_64k' | 'pow2'
            'opaque_metadata_manifest'        => false,
            'ai_e2ee_mode'                    => self::AI_E2EE_SOVEREIGN_ONLY,
            'block_third_party_cloud_ai'      => true,
            'sovereign_ai_domains'            => [],
            'require_tee_attestation'         => false,
            'pseudonymize_logs'               => false,
            'log_retention_days'              => 90,
            'enabled_at'                      => null,
            'last_backup_filename'            => '',
            'updated_at'                      => null
        ];
    }

    public static function containsForbiddenWeakCurve(string $value): bool {
        $low = strtolower($value);
        foreach (self::FORBIDDEN_WEAK_CURVE_PATTERNS as $pat) {
            if (strpos($low, $pat) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function isAllowedSuite(string $suiteId): bool {
        return isset(self::ALLOWED_SUITES[$suiteId]);
    }

    public static function getPolicy(string $projectRoot): array {
        $defaults = self::getDefaultPolicy();
        $path = self::getPolicyPath($projectRoot);
        if (!is_file($path)) {
            return $defaults;
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $merged = array_merge($defaults, $decoded);
        if (!in_array($merged['user_storage_mode'], [self::MODE_STANDARD_WEBDAV, self::MODE_E2EE_ENCRYPTED], true)) {
            $merged['user_storage_mode'] = self::MODE_STANDARD_WEBDAV;
        }
        if (!self::isAllowedSuite((string)$merged['active_suite_id'])) {
            $merged['active_suite_id'] = $defaults['active_suite_id'];
        }
        // Floor invariant is always enforced
        $merged['reject_curves_under_384'] = true;
        $merged['chunk_size_mb'] = max(1, min(4, (int)$merged['chunk_size_mb']));
        $merged['argon2_memory_kb'] = max(16384, min(524288, (int)$merged['argon2_memory_kb']));
        $merged['argon2_iterations'] = max(2, min(10, (int)$merged['argon2_iterations']));
        $merged['argon2_parallelism'] = max(1, min(4, (int)$merged['argon2_parallelism']));
        $merged['pbkdf2_iterations'] = max(300000, min(2000000, (int)$merged['pbkdf2_iterations']));
        $merged['suite_generation'] = max(1, (int)$merged['suite_generation']);
        if (!in_array((string)($merged['padding_mode'] ?? 'none'), self::ALLOWED_PADDING_MODES, true)) {
            $merged['padding_mode'] = 'none';
        }
        $merged['opaque_metadata_manifest'] = !empty($merged['opaque_metadata_manifest']);
        $rawAiMode = isset($merged['ai_e2ee_mode']) ? trim((string)$merged['ai_e2ee_mode']) : '';
        if (!in_array($rawAiMode, self::ALLOWED_AI_E2EE_MODES, true)) {
            $rawAiMode = !empty($merged['block_third_party_cloud_ai'])
                ? self::AI_E2EE_SOVEREIGN_ONLY
                : self::AI_E2EE_ALLOW_WITH_WARNING;
        }
        $merged['ai_e2ee_mode'] = $rawAiMode;
        $merged['block_third_party_cloud_ai'] = ($rawAiMode === self::AI_E2EE_SOVEREIGN_ONLY);
        $merged['sovereign_ai_domains'] = self::normalizeDomainList($merged['sovereign_ai_domains'] ?? []);
        $merged['require_tee_attestation'] = !empty($merged['require_tee_attestation']);
        $merged['pseudonymize_logs'] = !empty($merged['pseudonymize_logs']);
        $merged['log_retention_days'] = max(7, min(3650, (int)($merged['log_retention_days'] ?? 90)));
        return $merged;
    }

    /**
     * @param mixed $raw
     */
    public static function normalizeDomainList($raw): array {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;]+/', $raw) ?: [];
        }
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $item) {
            $d = strtolower(trim((string)$item));
            $d = preg_replace('#^https?://#', '', $d);
            $d = preg_replace('#[:/].*$#', '', (string)$d);
            if ($d !== '' && preg_match('/^[a-z0-9.-]+$/', $d) && !in_array($d, $out, true)) {
                $out[] = $d;
            }
        }
        return array_slice($out, 0, 50);
    }

    /**
     * Checks whether a given LLM profile endpoint is inherently sovereign (Ollama, loopback/RFC1918 LAN,
     * `.local`/`.lan`/`.internal`, or explicitly allowlisted in `sovereign_ai_domains`).
     */
    public static function isProfileInherentlySovereign(string $projectRoot, array $profile): bool {
        $policy = self::getPolicy($projectRoot);
        $type = strtolower(trim((string)($profile['type'] ?? 'openai_compat')));
        $baseUrl = trim((string)($profile['base_url'] ?? ''));

        if ($baseUrl === '') {
            if ($type === 'ollama') return true;
            if (in_array($type, self::THIRD_PARTY_CLOUD_AI_TYPES, true)) return false;
            return false; // Default openai_compat without base_url points to api.openai.com
        }

        $parts = @parse_url($baseUrl);
        $host = rtrim(strtolower(trim((string)($parts['host'] ?? ''), '[]')), '.');
        if ($host === '') return false;

        // Security (AUD-2026-11): ALWAYS block cloud metadata hostnames & IPs BEFORE `.internal` check
        if (in_array($host, ['metadata.google.internal', 'metadata', '169.254.169.254', 'fd00:ec2::254', '100.100.100.200'], true)
            || (filter_var($host, FILTER_VALIDATE_IP) && UrlValidator::isCloudMetadataIp($host))) {
            return false;
        }

        // Explicit SuperAdmin sovereign / TEE allowlist
        foreach ((array)$policy['sovereign_ai_domains'] as $dom) {
            if ($host === $dom || (strlen($host) > strlen($dom) && substr($host, -(strlen($dom) + 1)) === '.' . $dom)) {
                return true;
            }
        }

        // Known third-party cloud LLM hosts are never sovereign
        foreach (self::THIRD_PARTY_CLOUD_AI_HOSTS as $cloudHost) {
            if ($host === $cloudHost || substr($host, -(strlen($cloudHost) + 1)) === '.' . $cloudHost) {
                return false;
            }
        }

        // Loopback & local LAN hostnames
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1'
            || substr($host, -6) === '.local' || substr($host, -4) === '.lan' || substr($host, -9) === '.internal') {
            return true;
        }

        // Private RFC1918 IPv4 / ULA IPv6 (self-hosted Ollama / vLLM / LM Studio on LAN)
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $isPublic = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            return ($isPublic === false);
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $isPublic = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            return ($isPublic === false);
        }

        return false;
    }

    /**
     * Checks whether an LLM provider profile is allowed under Sovereign AI E2EE isolation.
     * Allowed when:
     *   - Instance is NOT in E2EE mode, OR `ai_e2ee_mode` is not `sovereign_only`, OR
     *   - The profile endpoint is inherently sovereign (Ollama / LAN / allowlisted domain).
     */
    public static function isSovereignAiProfile(string $projectRoot, array $profile): bool {
        $policy = self::getPolicy($projectRoot);
        if ($policy['user_storage_mode'] !== self::MODE_E2EE_ENCRYPTED || ($policy['ai_e2ee_mode'] ?? self::AI_E2EE_SOVEREIGN_ONLY) !== self::AI_E2EE_SOVEREIGN_ONLY) {
            return true;
        }
        return self::isProfileInherentlySovereign($projectRoot, $profile);
    }

    /**
     * Evaluates the 3-level E2EE AI policy for an outgoing LLM request.
     *   - `sovereign_only`           : blocks all third-party cloud LLMs (403 `e2ee_cloud_ai_blocked`)
     *   - `cloud_no_e2ee_context`    : allows cloud LLMs for OS/public tasks, blocks requests carrying E2EE context (403 `e2ee_context_blocked_for_cloud_ai`)
     *   - `allow_cloud_with_warning` : allows cloud LLMs with explicit risk warning & audit trail
     */
    public static function evaluateAiRequestPolicy(string $projectRoot, array $profile, bool $hasE2eeContext = false): array {
        $policy = self::getPolicy($projectRoot);
        $e2eeActive = ($policy['user_storage_mode'] === self::MODE_E2EE_ENCRYPTED);
        $mode = (string)($policy['ai_e2ee_mode'] ?? self::AI_E2EE_SOVEREIGN_ONLY);
        $sovereign = self::isProfileInherentlySovereign($projectRoot, $profile);

        if (!$e2eeActive || $sovereign) {
            // SEC-2026-M12: Enforce TEE remote attestation at runtime on remote sovereign_ai_domains enclaves
            // (blocks expired registered enclaves unconditionally, and requires valid attestation when `require_tee_attestation` is active)
            if ($e2eeActive && $sovereign && class_exists(TeeAttestationService::class)) {
                $baseUrl = trim((string)($profile['base_url'] ?? ''));
                $host = $baseUrl !== '' ? rtrim(strtolower(trim((string)(@parse_url($baseUrl, PHP_URL_HOST) ?: ''), '[]')), '.') : '';
                if ($host !== '') {
                    $matchedSovDomain = false;
                    foreach ((array)($policy['sovereign_ai_domains'] ?? []) as $dom) {
                        if ($host === $dom || (strlen($host) > strlen($dom) && substr($host, -(strlen($dom) + 1)) === '.' . $dom)) {
                            $matchedSovDomain = true;
                            break;
                        }
                    }
                    if ($matchedSovDomain) {
                        $attState = TeeAttestationService::inspectAttestationForHost($projectRoot, $host);
                        if ($attState['expired']) {
                            AuditLogger::log($projectRoot, 'tee_runtime_blocked', $host, 'blocked', ['reason' => 'tee_attestation_expired']);
                            return [
                                'allowed'              => false,
                                'e2ee_active'          => true,
                                'mode'                 => $mode,
                                'is_sovereign_profile' => true,
                                'cloud_e2ee_warning'   => false,
                                'code'                 => 'tee_attestation_expired',
                                'error'                => 'Sovereign enclave TEE attestation has expired; re-verify hardware attestation before sending E2EE data.'
                            ];
                        }
                        if (!empty($policy['require_tee_attestation']) && !$attState['valid']) {
                            AuditLogger::log($projectRoot, 'tee_runtime_blocked', $host, 'blocked', ['reason' => 'tee_attestation_required']);
                            return [
                                'allowed'              => false,
                                'e2ee_active'          => true,
                                'mode'                 => $mode,
                                'is_sovereign_profile' => true,
                                'cloud_e2ee_warning'   => false,
                                'code'                 => 'tee_attestation_required',
                                'error'                => 'Valid hardware TEE remote attestation is required by instance policy for this sovereign AI enclave.'
                            ];
                        }
                    }
                }
            }
            return [
                'allowed'              => true,
                'e2ee_active'          => $e2eeActive,
                'mode'                 => $mode,
                'is_sovereign_profile' => $sovereign,
                'cloud_e2ee_warning'   => false,
                'code'                 => '',
                'error'                => ''
            ];
        }

        if ($mode === self::AI_E2EE_SOVEREIGN_ONLY) {
            return [
                'allowed'              => false,
                'e2ee_active'          => true,
                'mode'                 => $mode,
                'is_sovereign_profile' => false,
                'cloud_e2ee_warning'   => false,
                'code'                 => 'e2ee_cloud_ai_blocked',
                'error'                => 'Third-party cloud LLM providers are blocked while E2EE Sovereign AI isolation is active. Use a local/LAN provider (Ollama, vLLM, LM Studio) or allowlist a sovereign enclave domain.'
            ];
        }

        if ($mode === self::AI_E2EE_CLOUD_NO_CONTEXT && $hasE2eeContext) {
            return [
                'allowed'              => false,
                'e2ee_active'          => true,
                'mode'                 => $mode,
                'is_sovereign_profile' => false,
                'cloud_e2ee_warning'   => true,
                'code'                 => 'e2ee_context_blocked_for_cloud_ai',
                'error'                => 'Sending E2EE vault files/context to third-party cloud LLMs is blocked by instance policy (cloud_no_e2ee_context). Switch to a local/sovereign model or detach E2EE files.'
            ];
        }

        return [
            'allowed'              => true,
            'e2ee_active'          => true,
            'mode'                 => $mode,
            'is_sovereign_profile' => false,
            'cloud_e2ee_warning'   => true,
            'code'                 => '',
            'error'                => ''
        ];
    }

    public static function getPublicPolicy(string $projectRoot): array {
        $pol = self::getPolicy($projectRoot);
        $pol['suites'] = array_values(self::ALLOWED_SUITES);
        $pol['webdav_users_disabled'] = ($pol['user_storage_mode'] === self::MODE_E2EE_ENCRYPTED);
        $pol['public_media_plaintext'] = true;
        return $pol;
    }

    public static function isUserE2eeEnabled(string $projectRoot): bool {
        $pol = self::getPolicy($projectRoot);
        return $pol['user_storage_mode'] === self::MODE_E2EE_ENCRYPTED;
    }

    private static function persistPolicy(string $projectRoot, array $policy): bool {
        $path = self::getPolicyPath($projectRoot);
        $json = json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        @chmod($path, 0600);
        return true;
    }

    /**
     * Saves the SuperAdmin cryptographic policy.
     * Transitioning from `standard_webdav` to `e2ee_encrypted` automatically:
     *   1. Creates a pre-flight backup snapshot (`InstanceBackupService::createBackup(..., false, 'pre-e2ee')`)
     *   2. Purges all plaintext user thumbnails (`storage/.thumbnails/users/`) & plaintext SQLite `file_index` rows for `users/`
     *   3. Disables WebDAV access on user homes & user shares (while keeping `storage/media/` intact)
     */
    public static function savePolicy(string $projectRoot, string $mediaDir, array $input): array {
        $root = self::normalizeRoot($projectRoot);
        $current = self::getPolicy($root);

        $mode = isset($input['user_storage_mode']) ? trim((string)$input['user_storage_mode']) : $current['user_storage_mode'];
        if (!in_array($mode, [self::MODE_STANDARD_WEBDAV, self::MODE_E2EE_ENCRYPTED], true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid user_storage_mode (expected standard_webdav or e2ee_encrypted).'];
        }

        $suiteId = isset($input['active_suite_id']) ? trim((string)$input['active_suite_id']) : $current['active_suite_id'];
        if (self::containsForbiddenWeakCurve($suiteId) || !self::isAllowedSuite($suiteId)) {
            return [
                'success' => false,
                'status'  => 400,
                'error'   => 'Forbidden or unsupported cryptographic suite. Curves <= 256 bits are strictly rejected; select a Level-5 (>=384-bit / ML-KEM-1024) suite.'
            ];
        }

        $clampInt = function ($val, int $min, int $max, int $fallback): int {
            if ($val === null || $val === '' || !is_numeric($val)) return $fallback;
            return max($min, min($max, (int)round((float)$val)));
        };

        $switchingToE2ee = ($current['user_storage_mode'] !== self::MODE_E2EE_ENCRYPTED && $mode === self::MODE_E2EE_ENCRYPTED);
        $suiteChanged = ($current['active_suite_id'] !== $suiteId);

        $backupFilename = (string)($current['last_backup_filename'] ?? '');
        $purgeStats = null;

        if ($switchingToE2ee) {
            if (class_exists('\ZipArchive')) {
                $backup = InstanceBackupService::createBackup($root, false, 'pre-e2ee');
                if (empty($backup['success'])) {
                    return [
                        'success' => false,
                        'status'  => 500,
                        'error'   => 'Pre-E2EE safety backup failed: ' . (string)($backup['error'] ?? 'unknown error')
                    ];
                }
                $backupFilename = (string)($backup['backup']['filename'] ?? '');
            }
            // Immediately purge any plaintext derived caches/thumbnails/index entries for user spaces
            $purgeStats = CacheManager::purgeUserDerivedCaches($root, $mediaDir);
        }

        $nextGen = (int)$current['suite_generation'];
        if ($suiteChanged && $mode === self::MODE_E2EE_ENCRYPTED) {
            $nextGen++;
        }

        $paddingMode = isset($input['padding_mode']) ? trim((string)$input['padding_mode']) : (string)($current['padding_mode'] ?? 'none');
        if (!in_array($paddingMode, self::ALLOWED_PADDING_MODES, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid padding_mode (expected none, block_64k or pow2).'];
        }
        $sovereignDomains = array_key_exists('sovereign_ai_domains', $input)
            ? self::normalizeDomainList($input['sovereign_ai_domains'])
            : (array)($current['sovereign_ai_domains'] ?? []);
        if (isset($input['ai_e2ee_mode'])) {
            $aiE2eeMode = trim((string)$input['ai_e2ee_mode']);
            if (!in_array($aiE2eeMode, self::ALLOWED_AI_E2EE_MODES, true)) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid ai_e2ee_mode (expected sovereign_only, cloud_no_e2ee_context or allow_cloud_with_warning).'];
            }
            $blockCloudAi = ($aiE2eeMode === self::AI_E2EE_SOVEREIGN_ONLY);
        } elseif (array_key_exists('block_third_party_cloud_ai', $input)) {
            $blockCloudAi = !empty($input['block_third_party_cloud_ai']);
            $aiE2eeMode = $blockCloudAi ? self::AI_E2EE_SOVEREIGN_ONLY : self::AI_E2EE_ALLOW_WITH_WARNING;
        } else {
            $aiE2eeMode = (string)($current['ai_e2ee_mode'] ?? self::AI_E2EE_SOVEREIGN_ONLY);
            $blockCloudAi = ($aiE2eeMode === self::AI_E2EE_SOVEREIGN_ONLY);
        }
        $pseudonymizeLogs = array_key_exists('pseudonymize_logs', $input)
            ? !empty($input['pseudonymize_logs'])
            : ($switchingToE2ee ? true : !empty($current['pseudonymize_logs']));

        $updated = [
            'user_storage_mode'            => $mode,
            'active_suite_id'              => $suiteId,
            'reject_curves_under_384'      => true,
            'argon2_memory_kb'             => $clampInt($input['argon2_memory_kb'] ?? null, 16384, 524288, (int)$current['argon2_memory_kb']),
            'argon2_iterations'            => $clampInt($input['argon2_iterations'] ?? null, 2, 10, (int)$current['argon2_iterations']),
            'argon2_parallelism'           => $clampInt($input['argon2_parallelism'] ?? null, 1, 4, (int)$current['argon2_parallelism']),
            'pbkdf2_iterations'            => $clampInt($input['pbkdf2_iterations'] ?? null, 300000, 2000000, (int)$current['pbkdf2_iterations']),
            'chunk_size_mb'                => $clampInt($input['chunk_size_mb'] ?? null, 1, 4, (int)$current['chunk_size_mb']),
            'require_recovery_key_confirm' => array_key_exists('require_recovery_key_confirm', $input)
                ? !empty($input['require_recovery_key_confirm'])
                : !empty($current['require_recovery_key_confirm']),
            'suite_generation'             => $nextGen,
            'padding_mode'                 => $paddingMode,
            'opaque_metadata_manifest'     => array_key_exists('opaque_metadata_manifest', $input)
                ? !empty($input['opaque_metadata_manifest'])
                : !empty($current['opaque_metadata_manifest']),
            'ai_e2ee_mode'                 => $aiE2eeMode,
            'block_third_party_cloud_ai'   => $blockCloudAi,
            'sovereign_ai_domains'         => $sovereignDomains,
            'require_tee_attestation'      => array_key_exists('require_tee_attestation', $input) ? !empty($input['require_tee_attestation']) : !empty($current['require_tee_attestation']),
            'pseudonymize_logs'            => $pseudonymizeLogs,
            'log_retention_days'           => $clampInt($input['log_retention_days'] ?? null, 7, 3650, (int)($current['log_retention_days'] ?? 90)),
            'enabled_at'                   => $switchingToE2ee ? gmdate('c') : ($mode === self::MODE_E2EE_ENCRYPTED ? ($current['enabled_at'] ?: gmdate('c')) : $current['enabled_at']),
            'last_backup_filename'         => $backupFilename,
            'updated_at'                   => gmdate('c')
        ];

        if (!self::persistPolicy($root, $updated)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to persist cryptographic policy.'];
        }

        AuditLogger::log($root, $switchingToE2ee ? 'crypto_e2ee_enabled' : 'crypto_policy_save', 'crypto_policy', 'ok', [
            'mode'             => $mode,
            'suite_id'         => $suiteId,
            'suite_generation' => $nextGen,
            'backup'           => $backupFilename,
            'purged_caches'    => $purgeStats
        ]);

        return [
            'success'         => true,
            'status'          => 200,
            'policy'          => self::getPublicPolicy($root),
            'backup_filename' => $backupFilename,
            'purge_stats'     => $purgeStats
        ];
    }

    /**
     * Increments suite_generation so every user client re-wraps its envelope keys with the active suite on next unlock.
     */
    public static function triggerSuiteRewrap(string $projectRoot): array {
        $root = self::normalizeRoot($projectRoot);
        $current = self::getPolicy($root);
        $current['suite_generation'] = ((int)$current['suite_generation']) + 1;
        $current['updated_at'] = gmdate('c');
        if (!self::persistPolicy($root, $current)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to update suite generation.'];
        }
        AuditLogger::log($root, 'crypto_suite_rewrap_triggered', $current['active_suite_id'], 'ok', [
            'suite_generation' => $current['suite_generation']
        ]);
        return [
            'success' => true,
            'status'  => 200,
            'policy'  => self::getPublicPolicy($root)
        ];
    }

    // -------------------------------------------------------------------------
    // ZERO-KNOWLEDGE USER VAULT & FOLDER KEY REGISTRY (`vault_keys` + `users.public_key`)
    // -------------------------------------------------------------------------

    /**
     * Registers or updates a user's Zero-Knowledge hybrid public key and client-wrapped private key bundle.
     * Strictly rejects any key/suite mentioning weak curves <= 256 bits.
     */
    public static function registerUserVaultIdentity(string $projectRoot, int $userId, array $input): array {
        if (!self::isValidVaultActorId($userId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated user required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $policy = self::getPolicy($root);

        $suiteId = trim((string)($input['suite_id'] ?? $policy['active_suite_id']));
        if (self::containsForbiddenWeakCurve($suiteId) || !self::isAllowedSuite($suiteId)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid or weak cryptographic suite rejected (minimum >=384-bit / ML-KEM-1024).'];
        }

        $publicKeyJson = is_array($input['public_key'] ?? null)
            ? json_encode($input['public_key'], JSON_UNESCAPED_SLASHES)
            : trim((string)($input['public_key'] ?? ''));
        if ($publicKeyJson === '' || strlen($publicKeyJson) > 32768) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid hybrid public key payload is required.'];
        }
        if (self::containsForbiddenWeakCurve($publicKeyJson)) {
            return ['success' => false, 'status' => 400, 'error' => 'Public key using a forbidden <=256-bit curve was rejected.'];
        }
        $pubDecoded = @json_decode($publicKeyJson, true);
        if (!is_array($pubDecoded) || empty($pubDecoded['mlkem1024_ek_b64'])) {
            return ['success' => false, 'status' => 400, 'error' => 'Public key must include an ML-KEM-1024 encapsulation key (mlkem1024_ek_b64).'];
        }
        $ekBin = base64_decode((string)$pubDecoded['mlkem1024_ek_b64'], true);
        if ($ekBin === false || strlen($ekBin) !== 1568) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid FIPS 203 ML-KEM-1024 encapsulation key length (expected 1568 bytes).'];
        }
        $suiteSpec = self::ALLOWED_SUITES[$suiteId];
        if (!empty($suiteSpec['hybrid'])) {
            if (empty($pubDecoded['ecdh_jwk']) || !is_array($pubDecoded['ecdh_jwk'])) {
                return ['success' => false, 'status' => 400, 'error' => "Hybrid suite {$suiteId} requires an ECDH {$suiteSpec['ecc_curve']} public JWK."];
            }
            $crv = (string)($pubDecoded['ecdh_jwk']['crv'] ?? '');
            if ($crv !== $suiteSpec['ecc_curve']) {
                return ['success' => false, 'status' => 400, 'error' => "ECDH curve mismatch: expected {$suiteSpec['ecc_curve']}, got '{$crv}'."];
            }
            if (!empty($pubDecoded['ecdh_jwk']['d'])) {
                return ['success' => false, 'status' => 400, 'error' => 'Refused: private key material ("d") must NEVER be sent in public_key.'];
            }
        }

        $wrappedPrivate = trim((string)($input['wrapped_private_key'] ?? ''));
        $wrappedRecovery = trim((string)($input['wrapped_recovery_key'] ?? ''));
        $wrappedHomeKey = trim((string)($input['wrapped_home_folder_key'] ?? ''));
        $keySalt = trim((string)($input['key_salt'] ?? ''));
        $recoveryConfirmed = !empty($input['recovery_confirmed']);

        if ($wrappedPrivate === '' || $wrappedHomeKey === '' || $keySalt === '') {
            return ['success' => false, 'status' => 400, 'error' => 'wrapped_private_key, wrapped_home_folder_key and key_salt are required.'];
        }
        if (!empty($policy['require_recovery_key_confirm']) && (!$recoveryConfirmed || $wrappedRecovery === '')) {
            return ['success' => false, 'status' => 400, 'error' => 'Offline recovery key confirmation is required by instance crypto policy.'];
        }

        $kdfParams = is_array($input['kdf_params'] ?? null) ? $input['kdf_params'] : [];
        $fingerprint = hash('sha384', $suiteId . '|' . $publicKeyJson);

        $store = AtelierStore::forRoot($root);
        $user = self::resolveActorRecord($root, $userId);
        if (!$user) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        $now = time();
        $bundlePayload = json_encode([
            'kind'                    => 'user_identity_v1',
            'suite_id'                => $suiteId,
            'suite_generation'        => (int)$policy['suite_generation'],
            'public_key'              => $pubDecoded,
            'key_salt'                => $keySalt,
            'wrapped_private_key'     => $wrappedPrivate,
            'wrapped_recovery_key'    => $wrappedRecovery,
            'wrapped_home_folder_key' => $wrappedHomeKey,
            'recovery_confirmed'      => $recoveryConfirmed,
            'migration'               => [
                'status'          => (string)($input['migration_status'] ?? 'pending'),
                'encrypted_files' => max(0, (int)($input['encrypted_files'] ?? 0)),
                'total_files'     => max(0, (int)($input['total_files'] ?? 0)),
                'updated_at'      => gmdate('c')
            ]
        ], JSON_UNESCAPED_SLASHES);

        // SEC-2026-H15: Serialize identity registration/rotation & validate expected_previous_fingerprint
        // STRICTLY BEFORE any write to `users` or `vault_keys` (inside an atomic DB transaction when SQLite)
        $lockDir = ConfigStore::getStorageDir($root);
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockPath = $lockDir . '/.vault_identity.lock';
        $lockFp = @fopen($lockPath, 'c+b');
        if ($lockFp === false || !@flock($lockFp, LOCK_EX)) {
            if ($lockFp !== false) {
                @fclose($lockFp);
            }
            return ['success' => false, 'status' => 500, 'error' => 'Unable to acquire vault identity lock.'];
        }
        @chmod($lockPath, 0600);

        $pdo = ($store instanceof \Atelier\Kernel\Data\SqliteStoreDriver) ? $store->getPdo() : null;
        $inTx = false;
        $rewrappedFolderCount = 0;

        try {
            if ($pdo !== null && !$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $inTx = true;
            }

            // Read existing vault_keys and check optimistic concurrency BEFORE mutating `users.key_salt` / `users.public_key`!
            $existingKeys = $store->select('vault_keys', ['owner_user_id' => $userId]);
            $identityRow = null;
            foreach ($existingKeys as $row) {
                $meta = @json_decode((string)($row['wrapped_key'] ?? ''), true);
                if (is_array($meta) && ($meta['kind'] ?? '') === 'user_identity_v1') {
                    $identityRow = $row;
                    break;
                }
            }

            if ($identityRow) {
                // AUD-J-13 / AUD-2026-29 / SEC-2026-H15: Reject conflict BEFORE any write so users.key_salt is never corrupted
                $expectedPrevFp = trim((string)($input['expected_previous_fingerprint'] ?? ''));
                $currentFp = (string)($identityRow['key_fingerprint'] ?? '');
                $currentSuffix = (string)preg_replace('/^uid:-?\d+:/', '', $currentFp);
                if ($expectedPrevFp === ''
                    || (!hash_equals($currentFp, $expectedPrevFp) && !hash_equals($currentSuffix, $expectedPrevFp))) {
                    if ($inTx && $pdo !== null && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success' => false,
                        'status'  => 409,
                        'error'   => 'Vault identity fingerprint mismatch or missing expected_previous_fingerprint (concurrent rotation or stale session detected).'
                    ];
                }
            }

            // Validation passed: commit `users` + `vault_keys` + folder-key rewraps atomically
            if ($userId > 0) {
                $store->update('users', [
                    'public_key' => $publicKeyJson,
                    'key_salt'   => $keySalt,
                    'updated_at' => $now
                ], ['id' => $userId]);
            }

            if ($identityRow) {
                $store->update('vault_keys', [
                    'key_fingerprint' => 'uid:' . $userId . ':' . substr($fingerprint, 0, 32),
                    'algorithm'       => $suiteId,
                    'wrapped_key'     => $bundlePayload,
                    'kdf_params_json' => json_encode($kdfParams, JSON_UNESCAPED_SLASHES),
                    'rotated_at'      => $now
                ], ['id' => (int)$identityRow['id']]);
            } else {
                $store->insert('vault_keys', [
                    'owner_user_id'   => $userId,
                    'key_fingerprint' => 'uid:' . $userId . ':' . substr($fingerprint, 0, 32),
                    'algorithm'       => $suiteId,
                    'wrapped_key'     => $bundlePayload,
                    'kdf_params_json' => json_encode($kdfParams, JSON_UNESCAPED_SLASHES),
                    'created_at'      => $now,
                    'rotated_at'      => null
                ]);
            }

            // AUD-J-04 + SEC-2026-C03: Atomically re-wrap the actor's OWN existing non-home shared folder keys during PQ identity rotation
            $actorHomeNorm = trim(str_replace('\\', '/', (string)($user['home_dir'] ?? '')), '/');
            if (isset($input['rewrap_folder_keys']) && is_array($input['rewrap_folder_keys'])) {
                $existingByPath = [];
                foreach ($existingKeys as $ekRow) {
                    $ekMeta = @json_decode((string)($ekRow['wrapped_key'] ?? ''), true);
                    if (is_array($ekMeta) && ($ekMeta['kind'] ?? '') === 'folder_key_v1' && !empty($ekMeta['folder_path'])) {
                        $existingByPath[(string)$ekMeta['folder_path']] = ['row' => $ekRow, 'meta' => $ekMeta];
                    }
                }
                foreach (array_slice($input['rewrap_folder_keys'], 0, 200) as $rfk) {
                    if (!is_array($rfk)) continue;
                    $rPath = trim(str_replace('\\', '/', (string)($rfk['folder_path'] ?? '')), '/');
                    $rWrapped = trim((string)($rfk['wrapped_folder_key'] ?? ''));
                    if ($rPath === '' || $rPath === 'users' || $rWrapped === '' || !isset($existingByPath[$rPath])) continue;
                    if ($actorHomeNorm !== '' && ($rPath === $actorHomeNorm || strpos($rPath, $actorHomeNorm . '/') === 0 || strpos($actorHomeNorm, $rPath . '/') === 0)) continue;
                    if (self::containsForbiddenWeakCurve($rWrapped)) continue;
                    $curRow = $existingByPath[$rPath]['row'];
                    $curMeta = $existingByPath[$rPath]['meta'];
                    $curMeta['suite_id'] = $suiteId;
                    $curMeta['key_version'] = max(1, (int)($curMeta['key_version'] ?? 1)) + 1;
                    $curMeta['wrapped_folder_key'] = $rWrapped;
                    $store->update('vault_keys', [
                        'algorithm'   => $suiteId,
                        'wrapped_key' => json_encode($curMeta, JSON_UNESCAPED_SLASHES),
                        'rotated_at'  => $now
                    ], ['id' => (int)$curRow['id']]);
                    $rewrappedFolderCount++;
                }
            }

            if ($inTx && $pdo !== null && $pdo->inTransaction()) {
                $pdo->commit();
                $inTx = false;
            }
        } catch (\Throwable $e) {
            if ($inTx && $pdo !== null && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'status' => 500, 'error' => 'Failed to persist vault identity atomically.'];
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }

        AuditLogger::log($root, 'crypto_vault_identity_saved', 'users/' . ($user['username'] ?? $userId), 'ok', [
            'suite_id'               => $suiteId,
            'suite_generation'       => (int)$policy['suite_generation'],
            'fingerprint'            => substr($fingerprint, 0, 24),
            'rewrapped_folder_keys'  => $rewrappedFolderCount
        ]);

        return [
            'success'               => true,
            'status'                => 200,
            'fingerprint'           => substr($fingerprint, 0, 32),
            'rewrapped_folder_keys' => $rewrappedFolderCount,
            'bundle'                => self::getUserVaultBundle($root, $userId)['bundle'] ?? null
        ];
    }

    /**
     * Returns the active policy + user's Zero-Knowledge encrypted vault bundle & shared wrapped folder keys.
     */
    public static function getUserVaultBundle(string $projectRoot, int $userId): array {
        if (!self::isValidVaultActorId($userId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated user required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $policy = self::getPublicPolicy($root);
        $store = AtelierStore::forRoot($root);
        $user = self::resolveActorRecord($root, $userId);
        if (!$user) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        $rows = $store->select('vault_keys', ['owner_user_id' => $userId]);
        $userHomeNorm = trim(str_replace('\\', '/', (string)($user['home_dir'] ?? '')), '/');
        $identity = null;
        $folderKeys = [];
        foreach ($rows as $row) {
            $decoded = @json_decode((string)($row['wrapped_key'] ?? ''), true);
            if (!is_array($decoded)) continue;
            if (($decoded['kind'] ?? '') === 'user_identity_v1') {
                $pubFromUser = !empty($user['public_key']) ? @json_decode((string)$user['public_key'], true) : null;
                $pubEffective = is_array($pubFromUser) ? $pubFromUser : (is_array($decoded['public_key'] ?? null) ? $decoded['public_key'] : null);
                $saltEffective = !empty($user['key_salt']) ? (string)$user['key_salt'] : (string)($decoded['key_salt'] ?? '');
                $identity = [
                    'owner_user_id'           => $userId,
                    'home_dir'                => $userHomeNorm,
                    'fingerprint'             => (string)$row['key_fingerprint'],
                    'suite_id'                => (string)($decoded['suite_id'] ?? $row['algorithm']),
                    'suite_generation'        => (int)($decoded['suite_generation'] ?? 1),
                    'public_key'              => $pubEffective,
                    'key_salt'                => $saltEffective,
                    'kdf_params'              => @json_decode((string)($row['kdf_params_json'] ?? '{}'), true) ?: [],
                    'wrapped_private_key'     => (string)($decoded['wrapped_private_key'] ?? ''),
                    'wrapped_recovery_key'    => (string)($decoded['wrapped_recovery_key'] ?? ''),
                    'wrapped_home_folder_key' => (string)($decoded['wrapped_home_folder_key'] ?? ''),
                    'recovery_confirmed'      => !empty($decoded['recovery_confirmed']),
                    'migration'               => is_array($decoded['migration'] ?? null) ? $decoded['migration'] : ['status' => 'pending', 'encrypted_files' => 0, 'total_files' => 0],
                    'created_at'              => (int)($row['created_at'] ?? 0),
                    'rotated_at'              => $row['rotated_at'] ? (int)$row['rotated_at'] : null
                ];
            } elseif (($decoded['kind'] ?? '') === 'folder_key_v1') {
                $fkPath = trim(str_replace('\\', '/', (string)($decoded['folder_path'] ?? '')), '/');
                // Security (SEC-2026-C03): Never serve a shared folder key that targets 'users' root or shadows the recipient's own home_dir
                if ($fkPath === '' || $fkPath === 'users' || strpos($fkPath, '..') !== false) {
                    continue;
                }
                if ($userHomeNorm !== '' && ($fkPath === $userHomeNorm || strpos($fkPath, $userHomeNorm . '/') === 0 || strpos($userHomeNorm, $fkPath . '/') === 0)) {
                    continue;
                }
                $folderKeys[] = [
                    'folder_path'        => $fkPath,
                    'granted_by_user_id' => (int)($decoded['granted_by_user_id'] ?? 0),
                    'suite_id'           => (string)($decoded['suite_id'] ?? $row['algorithm']),
                    'key_version'        => (int)($decoded['key_version'] ?? 1),
                    'wrapped_folder_key' => (string)($decoded['wrapped_folder_key'] ?? ''),
                    'updated_at'         => (int)($row['rotated_at'] ?: $row['created_at'])
                ];
            }
        }

        $needsRewrap = ($identity !== null && (
            $identity['suite_id'] !== $policy['active_suite_id']
            || (int)$identity['suite_generation'] < (int)$policy['suite_generation']
        ));

        return [
            'success'      => true,
            'status'       => 200,
            'policy'       => $policy,
            'initialized'  => $identity !== null,
            'needs_rewrap' => $needsRewrap,
            'bundle'       => $identity,
            'folder_keys'  => $folderKeys
        ];
    }

    /**
     * Stores a client-encapsulated FolderKey for a target user (used for E2EE sharing & post-revocation key rotation).
     */
    public static function saveWrappedFolderKey(string $projectRoot, int $actorUserId, array $input): array {
        if (!self::isValidVaultActorId($actorUserId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated user required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $targetUserId = (int)($input['target_user_id'] ?? $actorUserId);
        $folderPath = trim(str_replace('\\', '/', (string)($input['folder_path'] ?? '')), '/');
        $wrappedKey = trim((string)($input['wrapped_folder_key'] ?? ''));
        $suiteId = trim((string)($input['suite_id'] ?? self::getPolicy($root)['active_suite_id']));
        $keyVersion = max(1, (int)($input['key_version'] ?? 1));

        if (!self::isValidVaultActorId($targetUserId) || $folderPath === '' || $wrappedKey === '') {
            return ['success' => false, 'status' => 400, 'error' => 'target_user_id, folder_path and wrapped_folder_key are required.'];
        }
        if (strpos($folderPath, '..') !== false || $folderPath === 'users') {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid folder_path.'];
        }
        if (self::containsForbiddenWeakCurve($suiteId) || !self::isAllowedSuite($suiteId)) {
            return ['success' => false, 'status' => 400, 'error' => 'Forbidden or unsupported suite_id.'];
        }

        $store = AtelierStore::forRoot($root);
        $actor = self::resolveActorRecord($root, $actorUserId);
        $target = self::resolveActorRecord($root, $targetUserId);
        if (!$actor || !$target) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        // Security (SEC-2026-C03): Never allow ANY actor (including admins) to inject a shared folder key
        // targeting or shadowing the recipient's own home directory, nor another user's private home space.
        $actorHome = trim(str_replace('\\', '/', (string)($actor['home_dir'] ?? '')), '/');
        $targetHome = trim(str_replace('\\', '/', (string)($target['home_dir'] ?? '')), '/');
        $isAdmin = in_array((string)($actor['role'] ?? ''), ['superadmin', 'admin'], true);

        if ($targetHome !== '' && ($folderPath === $targetHome || strpos($folderPath, $targetHome . '/') === 0 || strpos($targetHome, $folderPath . '/') === 0)) {
            AuditLogger::log($root, 'crypto_folder_key_denied', $folderPath, 'denied', [
                'target_user_id' => $targetUserId,
                'reason'         => 'cannot_shadow_target_home'
            ]);
            return ['success' => false, 'status' => 403, 'error' => 'Shared folder keys may never target or shadow a user home directory.'];
        }

        $isUserSpace = strpos($folderPath, 'users/') === 0;
        $actorOwnsPath = $actorHome !== '' && ($folderPath === $actorHome || strpos($folderPath, $actorHome . '/') === 0);
        if ($isUserSpace) {
            if (!$actorOwnsPath) {
                AuditLogger::log($root, 'crypto_folder_key_denied', $folderPath, 'denied', [
                    'target_user_id' => $targetUserId,
                    'reason'         => 'not_user_space_owner'
                ]);
                return ['success' => false, 'status' => 403, 'error' => 'Only the folder owner can manage wrapped folder keys for a user space.'];
            }
        } elseif (!$isAdmin) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the folder owner can manage wrapped folder keys.'];
        }

        $fp = 'fk:' . $targetUserId . ':' . substr(hash('sha384', $folderPath), 0, 32);
        $existing = $store->selectOne('vault_keys', ['key_fingerprint' => $fp]);

        $payload = json_encode([
            'kind'               => 'folder_key_v1',
            'folder_path'        => $folderPath,
            'granted_by_user_id' => $actorUserId,
            'suite_id'           => $suiteId,
            'key_version'        => $keyVersion,
            'wrapped_folder_key' => $wrappedKey
        ], JSON_UNESCAPED_SLASHES);

        $now = time();
        if ($existing) {
            $store->update('vault_keys', [
                'algorithm'   => $suiteId,
                'wrapped_key' => $payload,
                'rotated_at'  => $now
            ], ['id' => (int)$existing['id']]);
        } else {
            $store->insert('vault_keys', [
                'owner_user_id'   => $targetUserId,
                'key_fingerprint' => $fp,
                'algorithm'       => $suiteId,
                'wrapped_key'     => $payload,
                'kdf_params_json' => '{}',
                'created_at'      => $now,
                'rotated_at'      => null
            ]);
        }

        AuditLogger::log($root, 'crypto_folder_key_wrapped', $folderPath, 'ok', [
            'target_user_id' => $targetUserId,
            'suite_id'       => $suiteId,
            'key_version'    => $keyVersion
        ]);

        return ['success' => true, 'status' => 200, 'key_fingerprint' => $fp, 'key_version' => $keyVersion];
    }

    /**
     * Updates the client-side migration progress counters for a user's E2EE space.
     */
    public static function updateUserMigrationStatus(string $projectRoot, int $userId, array $input): array {
        if (!self::isValidVaultActorId($userId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated user required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $store = AtelierStore::forRoot($root);
        $rows = $store->select('vault_keys', ['owner_user_id' => $userId]);
        $identityRow = null;
        $decoded = null;
        foreach ($rows as $row) {
            $d = @json_decode((string)($row['wrapped_key'] ?? ''), true);
            if (is_array($d) && ($d['kind'] ?? '') === 'user_identity_v1') {
                $identityRow = $row;
                $decoded = $d;
                break;
            }
        }
        if (!$identityRow || !is_array($decoded)) {
            return ['success' => false, 'status' => 404, 'error' => 'User vault identity is not initialized yet.'];
        }

        $status = trim((string)($input['status'] ?? 'in_progress'));
        if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $status = 'in_progress';
        }
        $decoded['migration'] = [
            'status'          => $status,
            'encrypted_files' => max(0, (int)($input['encrypted_files'] ?? 0)),
            'total_files'     => max(0, (int)($input['total_files'] ?? 0)),
            'updated_at'      => gmdate('c')
        ];

        $store->update('vault_keys', [
            'wrapped_key' => json_encode($decoded, JSON_UNESCAPED_SLASHES),
            'rotated_at'  => time()
        ], ['id' => (int)$identityRow['id']]);

        return ['success' => true, 'status' => 200, 'migration' => $decoded['migration']];
    }

    /**
     * Lists public hybrid keys of active users so a folder owner can encapsulate a shared FolderKey.
     */
    public static function listUserPublicKeys(string $projectRoot): array {
        $root = self::normalizeRoot($projectRoot);
        $store = AtelierStore::forRoot($root);
        $users = $store->select('users', []);
        $out = [];
        foreach ($users as $u) {
            if (empty($u['is_active'])) continue;
            $pubRaw = (string)($u['public_key'] ?? '');
            $pub = $pubRaw !== '' ? @json_decode($pubRaw, true) : null;
            if (!is_array($pub) || empty($pub['mlkem1024_ek_b64'])) continue;
            $out[] = [
                'id'           => (int)$u['id'],
                'username'     => (string)$u['username'],
                'display_name' => (string)($u['display_name'] ?? $u['username']),
                'public_key'   => $pub
            ];
        }
        return ['success' => true, 'status' => 200, 'users' => $out];
    }

    /**
     * SuperAdmin overview of E2EE adoption, migration progress, WebDAV isolation & thumbnail cache separation.
     */
    public static function getAdminOverview(string $projectRoot, string $mediaDir): array {
        $root = self::normalizeRoot($projectRoot);
        $policy = self::getPublicPolicy($root);
        $store = AtelierStore::forRoot($root);
        $users = $store->select('users', []);
        $allVaultRows = $store->select('vault_keys', []);

        $byUser = [];
        foreach ($allVaultRows as $row) {
            $d = @json_decode((string)($row['wrapped_key'] ?? ''), true);
            if (is_array($d) && ($d['kind'] ?? '') === 'user_identity_v1') {
                $byUser[(int)$row['owner_user_id']] = [
                    'suite_id'         => (string)($d['suite_id'] ?? $row['algorithm']),
                    'suite_generation' => (int)($d['suite_generation'] ?? 1),
                    'recovery_confirmed'=> !empty($d['recovery_confirmed']),
                    'migration'        => is_array($d['migration'] ?? null) ? $d['migration'] : ['status' => 'pending', 'encrypted_files' => 0, 'total_files' => 0]
                ];
            }
        }

        $summary = ['total_users' => 0, 'initialized' => 0, 'migrated' => 0, 'needs_rewrap' => 0];
        $userList = [];
        if (isset($byUser[self::LEGACY_ADMIN_USER_ID])) {
            $users[] = [
                'id'           => self::LEGACY_ADMIN_USER_ID,
                'username'     => 'admin',
                'display_name' => 'Admin (Legacy)',
                'role'         => 'superadmin'
            ];
        }
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $summary['total_users']++;
            $v = $byUser[$uid] ?? null;
            $initialized = ($v !== null);
            $migStatus = $v ? (string)($v['migration']['status'] ?? 'pending') : 'not_initialized';
            $needsRewrap = $initialized && (
                $v['suite_id'] !== $policy['active_suite_id']
                || (int)$v['suite_generation'] < (int)$policy['suite_generation']
            );
            if ($initialized) $summary['initialized']++;
            if ($migStatus === 'completed') $summary['migrated']++;
            if ($needsRewrap) $summary['needs_rewrap']++;

            $userList[] = [
                'id'                 => $uid,
                'username'           => (string)$u['username'],
                'display_name'       => (string)($u['display_name'] ?? $u['username']),
                'role'               => (string)($u['role'] ?? 'user'),
                'initialized'        => $initialized,
                'suite_id'           => $v ? $v['suite_id'] : null,
                'suite_generation'   => $v ? $v['suite_generation'] : 0,
                'needs_rewrap'       => $needsRewrap,
                'recovery_confirmed' => $v ? $v['recovery_confirmed'] : false,
                'migration'          => $v ? $v['migration'] : ['status' => 'not_initialized', 'encrypted_files' => 0, 'total_files' => 0]
            ];
        }

        $userThumbDir = CacheManager::getUsersThumbnailRoot($root, $mediaDir);
        $userThumbFiles = 0;
        if (is_dir($userThumbDir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($userThumbDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $fi) {
                if ($fi->isFile() && $fi->getFilename() !== '.htaccess') $userThumbFiles++;
            }
        }

        $teeAtts = class_exists(TeeAttestationService::class)
            ? TeeAttestationService::listAttestations($root)
            : [];

        return [
            'success' => true,
            'status'  => 200,
            'policy'  => $policy,
            'summary' => $summary,
            'users'   => $userList,
            'tee_attestations' => $teeAtts,
            'diagnostics' => [
                'webdav_users_disabled'  => $policy['webdav_users_disabled'],
                'public_media_plaintext' => true,
                'user_thumbs_plaintext_count' => $userThumbFiles,
                'openssl_available'      => extension_loaded('openssl'),
                'sodium_available'       => extension_loaded('sodium'),
                'tee_verified_count'     => count(array_filter($teeAtts, static fn($a) => !empty($a['valid'])))
            ]
        ];
    }

    /**
     * Resolves whether an authenticated vault actor is authorized to read/write an encrypted folder manifest.
     * AUD-J-18: Non-owner shared folder access strictly verifies an active (unexpired) ShareManager user/group
     * share AND enforces `permission === 'write'|'admin'` when `$requireWrite` is true (blocking read-only
     * recipients or revoked shares from overwriting/wiping the owner's encrypted manifest).
     */
    private static function canActorAccessManifestFolder(string $root, int $actorUserId, string $folderPath, bool $requireWrite = false): bool {
        if (!self::isValidVaultActorId($actorUserId)) return false;
        $clean = trim(str_replace('\\', '/', $folderPath), '/');
        if ($clean === '' || strpos($clean, '..') !== false || !preg_match('#^users/[^/]+(/.*)?$#i', $clean)) {
            return false;
        }
        if ($actorUserId === self::LEGACY_ADMIN_USER_ID) {
            $home = 'users/admin';
            return $clean === $home || stripos($clean, $home . '/') === 0;
        }
        $store = AtelierStore::forRoot($root);
        $actor = $store->selectOne('users', ['id' => $actorUserId]);
        if (!$actor) return false;
        $actorHome = trim(str_replace('\\', '/', (string)($actor['home_dir'] ?? '')), '/');
        if ($actorHome !== '' && ($clean === $actorHome || strpos($clean, $actorHome . '/') === 0)) {
            return true;
        }
        // Check if actor has a wrapped FolderKey for this folder or an ancestor folder (shared E2EE folder)
        $hasWrappedKey = false;
        $rows = $store->select('vault_keys', ['owner_user_id' => $actorUserId]);
        foreach ($rows as $row) {
            $d = @json_decode((string)($row['wrapped_key'] ?? ''), true);
            if (!is_array($d) || ($d['kind'] ?? '') !== 'folder_key_v1') continue;
            $fkPath = trim(str_replace('\\', '/', (string)($d['folder_path'] ?? '')), '/');
            if ($fkPath !== '' && ($clean === $fkPath || strpos($clean, $fkPath . '/') === 0)) {
                $hasWrappedKey = true;
                break;
            }
        }
        if (!$hasWrappedKey) {
            return false;
        }
        // Cross-check active user/group share permission in user_shares (blocks read-only write & revoked shares)
        $now = time();
        $groupIds = \Atelier\Kernel\Auth\UserManager::getUserGroupIds($root, $actorUserId);
        $shares = $store->select('user_shares');
        foreach ($shares as $s) {
            if (!empty($s['expires_at']) && (int)$s['expires_at'] < $now) {
                continue;
            }
            $matchesTarget =
                (($s['target_type'] ?? '') === 'user' && (int)($s['target_id'] ?? 0) === $actorUserId) ||
                (($s['target_type'] ?? '') === 'group' && in_array((int)($s['target_id'] ?? 0), $groupIds, true));
            if (!$matchesTarget) continue;
            if (!\Atelier\Kernel\Auth\ShareManager::isPathWithin($clean, (string)($s['source_path'] ?? ''))) continue;
            $perm = strtolower((string)($s['permission'] ?? 'read'));
            if ($requireWrite) {
                if (in_array($perm, ['write', 'admin'], true)) return true;
            } else {
                if (in_array($perm, ['read', 'write', 'admin'], true)) return true;
            }
        }
        return false;
    }

    private static function getManifestStoragePath(string $root, string $cleanFolder): string {
        $dir = ConfigStore::getStorageDir($root) . '/vault_manifests';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        return $dir . '/' . hash('sha384', strtolower($cleanFolder)) . '.json';
    }

    /**
     * Retrieves the opaque AES-256-GCM encrypted metadata manifest for an E2EE user folder.
     * The server NEVER sees plaintext filenames, tags, or notes — only ciphertext + IV + version.
     */
    public static function getEncryptedManifest(string $projectRoot, int $actorUserId, string $folderPath): array {
        if (!self::isValidVaultActorId($actorUserId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated vault actor required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $clean = trim(str_replace('\\', '/', $folderPath), '/');
        if (!self::canActorAccessManifestFolder($root, $actorUserId, $clean)) {
            return ['success' => false, 'status' => 403, 'error' => 'Access denied to encrypted folder manifest.'];
        }
        $path = self::getManifestStoragePath($root, $clean);
        if (!is_file($path)) {
            return [
                'success'        => true,
                'status'         => 200,
                'exists'         => false,
                'folder_path'    => $clean,
                'version'        => 0,
                'ciphertext_b64' => '',
                'iv_b64'         => '',
                'updated_at'     => null
            ];
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) {
            return ['success' => false, 'status' => 500, 'error' => 'Corrupted encrypted manifest storage.'];
        }
        return [
            'success'        => true,
            'status'         => 200,
            'exists'         => true,
            'folder_path'    => $clean,
            'version'        => (int)($decoded['version'] ?? 1),
            'aad_version'    => (int)($decoded['aad_version'] ?? 1),
            'ciphertext_b64' => (string)($decoded['ciphertext_b64'] ?? ''),
            'iv_b64'         => (string)($decoded['iv_b64'] ?? ''),
            'updated_at'     => $decoded['updated_at'] ?? null
        ];
    }

    /**
     * Atomically saves an encrypted metadata manifest blob (AES-256-GCM ciphertext) with exclusive flock + optimistic locking.
     */
    public static function saveEncryptedManifest(string $projectRoot, int $actorUserId, array $input): array {
        if (!self::isValidVaultActorId($actorUserId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated vault actor required.'];
        }
        $root = self::normalizeRoot($projectRoot);
        $clean = trim(str_replace('\\', '/', (string)($input['folder_path'] ?? '')), '/');
        if (!self::canActorAccessManifestFolder($root, $actorUserId, $clean, true)) {
            return ['success' => false, 'status' => 403, 'error' => 'Write access denied to encrypted folder manifest.'];
        }

        $ctB64 = trim((string)($input['ciphertext_b64'] ?? ''));
        $ivB64 = trim((string)($input['iv_b64'] ?? ''));
        if ($ctB64 === '' || $ivB64 === '' || strlen($ctB64) > 2 * 1024 * 1024 || strlen($ivB64) > 64) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid encrypted manifest payload or IV.'];
        }
        $ivBin = base64_decode($ivB64, true);
        $ctBin = base64_decode($ctB64, true);
        if ($ivBin === false || strlen($ivBin) !== 12 || $ctBin === false || strlen($ctBin) < 16) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid AES-256-GCM IV (expected 12 bytes) or ciphertext.'];
        }

        $path = self::getManifestStoragePath($root, $clean);
        // Security (SEC-2026-M10): Serialize manifest version check + atomic rename under exclusive flock
        $lockPath = $path . '.lock';
        $lockFp = @fopen($lockPath, 'c+');
        if ($lockFp === false || !@flock($lockFp, LOCK_EX)) {
            if ($lockFp !== false) {
                @fclose($lockFp);
            }
            return ['success' => false, 'status' => 503, 'error' => 'Unable to acquire manifest write lock.'];
        }

        try {
            $curVersion = 0;
            if (is_file($path)) {
                $existing = @json_decode((string)@file_get_contents($path), true);
                if (is_array($existing)) {
                    $curVersion = (int)($existing['version'] ?? 0);
                }
            }
            if (array_key_exists('expected_version', $input) && $input['expected_version'] !== null && $input['expected_version'] !== '') {
                $expVer = (int)$input['expected_version'];
                if ($expVer !== $curVersion) {
                    return [
                        'success'         => false,
                        'status'          => 409,
                        'code'            => 'manifest_version_conflict',
                        'current_version' => $curVersion,
                        'error'           => 'Encrypted manifest was updated concurrently; reload and merge before saving.'
                    ];
                }
            }

            $nextVersion = $curVersion + 1;
            $aadVersion = max(1, min(2, (int)($input['aad_version'] ?? 1)));
            $record = [
                'schema'         => $aadVersion >= 2 ? 2 : 1,
                'version'        => $nextVersion,
                'aad_version'    => $aadVersion,
                'ciphertext_b64' => $ctB64,
                'iv_b64'         => $ivB64,
                'updated_at'     => gmdate('c')
            ];
            $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, json_encode($record, JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
                return ['success' => false, 'status' => 500, 'error' => 'Failed to persist encrypted manifest.'];
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                return ['success' => false, 'status' => 500, 'error' => 'Failed to finalize encrypted manifest write.'];
            }

            return [
                'success'     => true,
                'status'      => 200,
                'version'     => $nextVersion,
                'aad_version' => $aadVersion,
                'updated_at'  => $record['updated_at']
            ];
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    /**
     * Reads ONLY the small unencrypted JSON framing header (~400 bytes, capped at 64 KiB)
     * from an `ATE2` v1 file. Never reads encrypted payload chunks.
     *
     * @return array<string, mixed>|null
     */
    public static function parseAte2HeaderFromFile(string $absPath): ?array {
        if (!is_file($absPath) || !is_readable($absPath)) {
            return null;
        }
        $fh = @fopen($absPath, 'rb');
        if (!$fh) {
            return null;
        }
        try {
            $prefix = @fread($fh, 9);
            if (!is_string($prefix) || strlen($prefix) < 9) {
                return null;
            }
            if (substr($prefix, 0, 4) !== 'ATE2' || ord($prefix[4]) !== 1) {
                return null;
            }
            $unpacked = unpack('Nlen', substr($prefix, 5, 4));
            $headerLen = is_array($unpacked) ? (int)($unpacked['len'] ?? 0) : 0;
            if ($headerLen <= 0 || $headerLen > 65536) {
                return null;
            }
            $raw = @fread($fh, $headerLen);
            if (!is_string($raw) || strlen($raw) !== $headerLen) {
                return null;
            }
            $hdr = @json_decode($raw, true);
            return is_array($hdr) ? $hdr : null;
        } finally {
            @fclose($fh);
        }
    }

    /**
     * Collects `ATE2` headers for every file inside a shareable folder (or single file)
     * so the authenticated owner's browser can unwrap per-file DEKs in RAM and seal a
     * Zero-Knowledge Share Keyring (`#k=...` URL fragment) without exposing `homeFolderKey`
     * or transferring gigabytes of encrypted payloads.
     *
     * @return array<string, mixed>
     */
    public static function readAte2HeadersForShare(string $projectRoot, string $mediaDir, int $userId, string $targetPath): array {
        $isAdmin = \Atelier\Kernel\Auth\AuthManager::isAdminLoggedIn();
        if (!$isAdmin && !self::isValidVaultActorId($userId)) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated account required.'];
        }
        $targetRel = \Atelier\Kernel\Auth\ShareManager::normalizeRelPath($targetPath);
        if ($targetRel === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Target path required.'];
        }
        if (!$isAdmin && !\Atelier\Kernel\Auth\ShareManager::canManagePath($targetRel, $mediaDir)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permission denied for target path.'];
        }

        $isSingleFile = false;
        $abs = PathValidator::sanitizeDirectory($targetRel, $mediaDir);
        if ($abs === null || !is_dir($abs)) {
            $abs = PathValidator::sanitizeFile($targetRel, $mediaDir);
            $isSingleFile = ($abs !== null && is_file($abs));
        }
        if ($abs === null || !file_exists($abs)) {
            return ['success' => false, 'status' => 404, 'error' => 'Target path not found.'];
        }

        $realTarget = realpath($abs);
        if (!$realTarget) {
            return ['success' => false, 'status' => 404, 'error' => 'Target path not found.'];
        }
        $realNorm = rtrim(str_replace('\\', '/', $realTarget), '/');
        $files = [];

        if ($isSingleFile) {
            $bn = basename($realNorm);
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if ($bn !== '' && $bn[0] !== '.'
                && !\Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension($ext)
                && !\Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                $hdr = self::parseAte2HeaderFromFile($realNorm);
                $files[] = [
                    'rel_item'     => $bn,
                    'full_path'    => $targetRel,
                    'is_encrypted' => ($hdr !== null),
                    'header'       => $hdr,
                    'size'         => (int)@filesize($realNorm),
                    'mtime'        => (int)@filemtime($realNorm)
                ];
            }
            return [
                'success' => true,
                'status'  => 200,
                'path'    => $targetRel,
                'is_file' => true,
                'files'   => $files
            ];
        }

        $dirIter = new \RecursiveDirectoryIterator($realNorm, \FilesystemIterator::SKIP_DOTS);
        $filterIter = new \RecursiveCallbackFilterIterator($dirIter, static function (\SplFileInfo $cur): bool {
            if ($cur->isLink()) return false;
            $bn = $cur->getFilename();
            if ($bn === '' || $bn[0] === '.') return false;
            if ($cur->isDir()) {
                $p = $cur->getPathname();
                if (file_exists($p . '/.private') || file_exists($p . '/.password')) {
                    return false;
                }
            }
            return true;
        });
        $iter = new \RecursiveIteratorIterator($filterIter, \RecursiveIteratorIterator::LEAVES_ONLY);

        foreach ($iter as $fi) {
            if (!$fi->isFile() || $fi->isLink()) continue;
            $fAbs = str_replace('\\', '/', $fi->getRealPath() ?: '');
            if ($fAbs === '' || strpos($fAbs, $realNorm . '/') !== 0) continue;
            $bn = basename($fAbs);
            if ($bn === '' || $bn[0] === '.') continue;
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if (\Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension($ext)
                || \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                continue;
            }
            $relItem = ltrim(substr($fAbs, strlen($realNorm)), '/');
            $hdr = self::parseAte2HeaderFromFile($fAbs);
            $files[] = [
                'rel_item'     => $relItem,
                'full_path'    => $targetRel . '/' . $relItem,
                'is_encrypted' => ($hdr !== null),
                'header'       => $hdr,
                'size'         => (int)$fi->getSize(),
                'mtime'        => (int)$fi->getMTime()
            ];
            if (count($files) >= 5000) {
                break;
            }
        }

        return [
            'success' => true,
            'status'  => 200,
            'path'    => $targetRel,
            'is_file' => false,
            'files'   => $files
        ];
    }
}
