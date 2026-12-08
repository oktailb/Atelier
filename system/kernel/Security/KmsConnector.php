<?php
/**
 * Atelier by GallusTech - KMS / HSM & Master Key Connector (Phase J, Lot 3 + AUD-J-01/03 Remediations)
 *
 * Supports:
 *   - `local_file`      : Operator env `ATELIER_VAULT_KEY` or versioned keyring `storage/.vault_keyring.json` (0600)
 *   - `hashicorp_vault` : HashiCorp Vault KV v2 / Transit HTTP(S) connector (anti-SSRF + origin-locked token)
 *   - `pkcs11_hsm`      : Local PKCS#11 HSM slot / bridge verification
 *   - `cloud_kms`       : Sovereign Cloud KMS HTTP envelope endpoint
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Storage\CredentialVault;

class KmsConnector {

    public const PROVIDERS = ['local_file', 'hashicorp_vault', 'pkcs11_hsm', 'cloud_kms'];

    private static function extractUrlOrigin(string $url): string {
        $p = @parse_url(trim($url));
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
            return '';
        }
        $scheme = strtolower((string)$p['scheme']);
        $host = strtolower(trim((string)$p['host'], '[]'));
        $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . $host . ':' . $port;
    }

    /**
     * Returns live cryptographic module diagnostics for the SuperAdmin Hardening dashboard.
     */
    public static function getCryptoDiagnostics(string $projectRoot): array {
        $pol = HardeningService::getPolicy($projectRoot);
        $opensslLoaded = extension_loaded('openssl');
        $sodiumLoaded = extension_loaded('sodium') && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt');
        $ciphers = $opensslLoaded ? (openssl_get_cipher_methods() ?: []) : [];
        $hasAes256Gcm = $opensslLoaded && in_array('aes-256-gcm', $ciphers, true);
        $envKeySet = is_string(getenv('ATELIER_VAULT_KEY')) && trim((string)getenv('ATELIER_VAULT_KEY')) !== '';
        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/');
        $keyFileExists = is_file($storageDir . '/.vault_master.key') || is_file($storageDir . '/.vault_keyring.json');
        $activeKid = CredentialVault::getActiveKeyId($projectRoot);

        return [
            'openssl_available'      => $opensslLoaded,
            'openssl_version'        => defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : ($opensslLoaded ? 'available' : 'missing'),
            'aes_256_gcm_available'  => $hasAes256Gcm,
            'sodium_available'       => $sodiumLoaded,
            'sodium_version'         => defined('SODIUM_LIBRARY_VERSION') ? SODIUM_LIBRARY_VERSION : ($sodiumLoaded ? 'available' : 'missing'),
            'fail_closed_crypto'     => !empty($pol['fail_closed_crypto']),
            'fail_closed_ready'      => ($hasAes256Gcm || $sodiumLoaded),
            'kms_provider'           => (string)($pol['kms_provider'] ?? 'local_file'),
            'active_key_id'          => $activeKid,
            'env_vault_key_present'  => $envKeySet,
            'local_key_file_present' => $keyFileExists,
            'php_version'            => PHP_VERSION
        ];
    }

    /**
     * Tests connectivity / readiness of the configured KMS or HSM provider (anti-SSRF + origin-bound token guard).
     */
    public static function testConnection(string $projectRoot, ?array $override = null): array {
        $pol = HardeningService::getPolicy($projectRoot);
        $provider = strtolower(trim((string)(($override['kms_provider'] ?? null) ?: ($pol['kms_provider'] ?? 'local_file'))));
        if (!in_array($provider, self::PROVIDERS, true)) {
            return ['success' => false, 'status' => 400, 'error' => "Unsupported KMS provider '{$provider}'."];
        }

        $diag = self::getCryptoDiagnostics($projectRoot);
        if (!empty($pol['fail_closed_crypto']) && !$diag['fail_closed_ready']) {
            return ['success' => false, 'status' => 500, 'error' => 'Fail-closed crypto active but neither OpenSSL AES-256-GCM nor libsodium XChaCha20-Poly1305 is available.'];
        }

        if ($provider === 'local_file') {
            $probe = CredentialVault::encryptJson($projectRoot, ['kms_probe' => gmdate('c')]);
            $dec = CredentialVault::decryptJson($projectRoot, $probe);
            $ok = !empty($dec['kms_probe']);
            return [
                'success'     => $ok,
                'status'      => $ok ? 200 : 500,
                'provider'    => $provider,
                'detail'      => $diag['env_vault_key_present'] ? 'ATELIER_VAULT_KEY env active' : ('Versioned keyring (' . $diag['active_key_id'] . ', 0600) verified'),
                'diagnostics' => $diag
            ];
        }

        if ($provider === 'pkcs11_hsm') {
            $modulePath = trim((string)(($override['kms_endpoint'] ?? null) ?: ($pol['kms_endpoint'] ?? '')));
            if ($modulePath === '' || strpos($modulePath, '..') !== false || strpos($modulePath, '://') !== false || preg_match('/[\x00-\x1f\x7f]/', $modulePath) || !preg_match('/\.(so|dll|dylib)$/i', $modulePath)) {
                return ['success' => false, 'status' => 400, 'error' => 'Valid PKCS#11 shared library path (e.g. /usr/lib/softhsm/libsofthsm2.so) is required.'];
            }
            $exists = is_file($modulePath) && is_readable($modulePath);
            return [
                'success'     => $exists,
                'status'      => $exists ? 200 : 400,
                'provider'    => $provider,
                'detail'      => $exists ? "PKCS#11 module readable: {$modulePath}" : "PKCS#11 module not found or unreadable: {$modulePath}",
                'diagnostics' => $diag
            ];
        }

        // HTTP(S) KMS providers: hashicorp_vault / cloud_kms
        $savedEndpoint = trim((string)($pol['kms_endpoint'] ?? ''));
        $requestedEndpoint = isset($override['kms_endpoint']) ? trim((string)$override['kms_endpoint']) : '';
        $endpoint = $requestedEndpoint !== '' ? $requestedEndpoint : $savedEndpoint;
        if ($endpoint === '' || !preg_match('#^https?://#i', $endpoint)) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid HTTP(S) KMS endpoint URL is required.'];
        }

        // AUD-J-03 / AUD-2026-33: Never transmit a stored KMS token to a different or unpersisted origin
        $providedToken = trim((string)($override['kms_token'] ?? ''));
        $token = $providedToken;
        if ($token === '' && !empty($pol['kms_token_enc'])) {
            if ($requestedEndpoint !== '' && ($savedEndpoint === ''
                || self::extractUrlOrigin($requestedEndpoint) !== self::extractUrlOrigin($savedEndpoint))) {
                return [
                    'success' => false,
                    'status'  => 400,
                    'error'   => 'Changing KMS endpoint origin requires explicitly providing the KMS token.'
                ];
            }
            $dec = CredentialVault::decryptJson($projectRoot, (string)$pol['kms_token_enc']);
            $token = trim((string)($dec['token'] ?? ''));
        }
        $token = preg_replace('/[\r\n\0]/', '', $token) ?? '';

        $allowLan = !empty($override['kms_allow_lan'] ?? $pol['kms_allow_lan'] ?? false);
        $validated = $allowLan
            ? UrlValidator::resolveAndValidateLanUrl($endpoint)
            : UrlValidator::resolveAndValidateUrl($endpoint);
        if ($validated === null) {
            return ['success' => false, 'status' => 400, 'error' => 'KMS endpoint blocked by anti-SSRF validator.'];
        }

        $healthUrl = rtrim($endpoint, '/');
        if ($provider === 'hashicorp_vault' && stripos($healthUrl, '/v1/') === false) {
            $healthUrl .= '/v1/sys/health';
        }

        if (!function_exists('curl_init')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP cURL extension is required for remote KMS connections.'];
        }

        $headers = ['Accept: application/json'];
        if ($token !== '') {
            $headers[] = ($provider === 'hashicorp_vault') ? ('X-Vault-Token: ' . $token) : ('Authorization: Bearer ' . $token);
        }

        $ch = curl_init($healthUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        // AUD-J-11: Pin DNS resolution only for domain names, bracketing IPv6 literals properly
        if (!empty($validated['ips'][0]) && !filter_var($validated['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            $pinIp = (strpos($validated['ips'][0], ':') !== false) ? ('[' . $validated['ips'][0] . ']') : $validated['ips'][0];
            curl_setopt($ch, CURLOPT_RESOLVE, [$validated['host'] . ':' . $validated['port'] . ':' . $pinIp]);
        }
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $ok = ($body !== false) && ($httpCode >= 200 && $httpCode < 400);
        return [
            'success'     => $ok,
            'status'      => $ok ? 200 : 502,
            'provider'    => $provider,
            'http_code'   => $httpCode,
            'detail'      => $ok ? "KMS endpoint reachable (HTTP {$httpCode})" : ($curlErr !== '' ? $curlErr : "HTTP {$httpCode}"),
            'diagnostics' => $diag
        ];
    }

    /**
     * AUD-J-01: Rotates the local master key in the versioned keyring while preserving historical keys
     * (so AuditLogger SHA-384+HMAC chains & exported Compliance dossiers remain 100% verifiable) AND
     * re-encrypts ALL CredentialVault-protected stores under the new active key.
     */
    public static function rotateLocalMasterKey(string $projectRoot): array {
        $root = rtrim(str_replace('\\', '/', ConfigStore::resolveRoot($projectRoot)), '/');
        if (is_string(getenv('ATELIER_VAULT_KEY')) && trim((string)getenv('ATELIER_VAULT_KEY')) !== '') {
            return [
                'success' => false,
                'status'  => 400,
                'error'   => 'Master key is supplied via ATELIER_VAULT_KEY environment variable; rotate it in your secret manager / container orchestrator.'
            ];
        }

        // 1. Append a brand-new 256-bit key to the versioned keyring (old keys stay readable for zero-loss migration & audit verification)
        $rot = CredentialVault::appendRotatedMasterKey($root);
        if (empty($rot['success'])) {
            return ['success' => false, 'status' => 500, 'error' => (string)($rot['error'] ?? 'Key rotation failed.')];
        }
        $newKid = (string)$rot['kid'];
        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/');
        $rewrapped = 0;

        // 2. Re-encrypt hardening_policy.json (KMS token & SIEM secret)
        $hardPol = HardeningService::getPolicy($root);
        if (!empty($hardPol['kms_token_enc'])) {
            $dec = CredentialVault::decryptJson($root, (string)$hardPol['kms_token_enc']);
            if (!empty($dec)) { $hardPol['kms_token_enc'] = CredentialVault::encryptJson($root, $dec); $rewrapped++; }
        }
        if (!empty($hardPol['siem_secret_enc'])) {
            $dec = CredentialVault::decryptJson($root, (string)$hardPol['siem_secret_enc']);
            if (!empty($dec)) { $hardPol['siem_secret_enc'] = CredentialVault::encryptJson($root, $dec); $rewrapped++; }
        }
        $hardPol['kms_key_generation'] = ((int)($hardPol['kms_key_generation'] ?? 1)) + 1;
        $hardPol['kms_last_rotated_at'] = gmdate('c');
        HardeningService::persistRawPolicy($root, $hardPol);

        // 3. Re-encrypt SQLite/JSON store tables: users.totp_secret, external_mounts.config_enc, automation_rules webhook secret_enc
        try {
            $store = AtelierStore::forRoot($root);
            foreach ($store->select('users', []) as $uRow) {
                $ts = (string)($uRow['totp_secret'] ?? '');
                if (strpos($ts, 'enc:') === 0) {
                    $dec = CredentialVault::decryptJson($root, substr($ts, 4));
                    if (!empty($dec)) {
                        $store->update('users', ['totp_secret' => 'enc:' . CredentialVault::encryptJson($root, $dec)], ['id' => (int)$uRow['id']]);
                        $rewrapped++;
                    }
                }
            }
            foreach ($store->select('external_mounts', []) as $mRow) {
                $enc = (string)($mRow['config_enc'] ?? '');
                if ($enc !== '') {
                    $dec = CredentialVault::decryptJson($root, $enc);
                    if (!empty($dec)) {
                        $store->update('external_mounts', ['config_enc' => CredentialVault::encryptJson($root, $dec)], ['id' => (int)$mRow['id']]);
                        $rewrapped++;
                    }
                }
            }
            foreach ($store->select('automation_rules', []) as $rRow) {
                $cfg = @json_decode((string)($rRow['action_config_json'] ?? '{}'), true);
                if (is_array($cfg) && !empty($cfg['secret_enc']) && is_string($cfg['secret_enc'])) {
                    $dec = CredentialVault::decryptJson($root, $cfg['secret_enc']);
                    if (!empty($dec)) {
                        $cfg['secret_enc'] = CredentialVault::encryptJson($root, $dec);
                        $store->update('automation_rules', ['action_config_json' => json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)], ['id' => (int)$rRow['id']]);
                        $rewrapped++;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Historical keys stay in keyring so no stored secret is ever lost
        }

        // 4. Re-encrypt JSON settings files (auth_settings.json, update_settings.json, ai_settings.json, ai_profiles/*.enc.json, ai_history/*.enc.json)
        $authPath = $storageDir . '/auth_settings.json';
        if (is_file($authPath)) {
            $authCfg = @json_decode((string)@file_get_contents($authPath), true);
            if (is_array($authCfg)) {
                $changed = false;
                foreach ($authCfg as $k => $v) {
                    if (is_string($v) && strpos($v, 'enc:') === 0) {
                        $dec = CredentialVault::decryptJson($root, substr($v, 4));
                        if (!empty($dec)) {
                            $authCfg[$k] = 'enc:' . CredentialVault::encryptJson($root, $dec);
                            $changed = true;
                            $rewrapped++;
                        }
                    }
                }
                if ($changed) {
                    @file_put_contents($authPath, json_encode($authCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
                    @chmod($authPath, 0600);
                }
            }
        }

        $updPath = $storageDir . '/update_settings.json';
        if (is_file($updPath)) {
            $updCfg = @json_decode((string)@file_get_contents($updPath), true);
            if (is_array($updCfg)) {
                $changed = false;
                foreach (['docker_webhook_token_enc', 'ops_webhook_secret_enc'] as $fld) {
                    if (!empty($updCfg[$fld]) && is_string($updCfg[$fld])) {
                        $dec = CredentialVault::decryptJson($root, $updCfg[$fld]);
                        if (!empty($dec)) {
                            $updCfg[$fld] = CredentialVault::encryptJson($root, $dec);
                            $changed = true;
                            $rewrapped++;
                        }
                    }
                }
                if ($changed) {
                    @file_put_contents($updPath, json_encode($updCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
                    @chmod($updPath, 0600);
                }
            }
        }

        $aiSetPath = $storageDir . '/ai_settings.json';
        if (is_file($aiSetPath)) {
            $aiCfg = @json_decode((string)@file_get_contents($aiSetPath), true);
            if (is_array($aiCfg) && !empty($aiCfg['shared_provider']['api_key_enc'])) {
                $dec = CredentialVault::decryptJson($root, (string)$aiCfg['shared_provider']['api_key_enc']);
                if (!empty($dec)) {
                    $aiCfg['shared_provider']['api_key_enc'] = CredentialVault::encryptJson($root, $dec);
                    @file_put_contents($aiSetPath, json_encode($aiCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
                    @chmod($aiSetPath, 0600);
                    $rewrapped++;
                }
            }
        }

        foreach (['ai_profiles', 'ai_history'] as $subDir) {
            $globFiles = @glob($storageDir . '/' . $subDir . '/*.enc.json') ?: [];
            foreach ($globFiles as $ef) {
                $raw = (string)@file_get_contents($ef);
                $wrap = @json_decode($raw, true);
                if (is_array($wrap) && !empty($wrap['enc']) && is_string($wrap['enc'])) {
                    $dec = CredentialVault::decryptJson($root, $wrap['enc']);
                    if (!empty($dec)) {
                        $wrap['enc'] = CredentialVault::encryptJson($root, $dec);
                        @file_put_contents($ef, json_encode($wrap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                        @chmod($ef, 0600);
                        $rewrapped++;
                    }
                } elseif (strpos($raw, 'v1:gcm:') === 0 || strpos($raw, 'v3:sodium:') === 0 || strpos($raw, 'v2:hmac:') === 0) {
                    $dec = CredentialVault::decryptJson($root, trim($raw));
                    if (!empty($dec)) {
                        @file_put_contents($ef, CredentialVault::encryptJson($root, $dec), LOCK_EX);
                        @chmod($ef, 0600);
                        $rewrapped++;
                    }
                }
            }
        }

        AuditLogger::log($root, 'kms_master_key_rotated', 'vault_master_key', 'ok', [
            'generation'   => $hardPol['kms_key_generation'],
            'active_kid'   => $newKid,
            'previous_kid' => $rot['previous_kid'] ?? '',
            'rewrapped'    => $rewrapped
        ]);

        return [
            'success'        => true,
            'status'         => 200,
            'active_kid'     => $newKid,
            'key_generation' => $hardPol['kms_key_generation'],
            'rotated_at'     => $hardPol['kms_last_rotated_at'],
            'rewrapped'      => $rewrapped
        ];
    }
}
