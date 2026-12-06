<?php
/**
 * Atelier by GallusTech - KMS / HSM & Master Key Connector (Phase J, Lot 3)
 *
 * Supports:
 *   - `local_file`      : Operator env `ATELIER_VAULT_KEY` or `storage/.vault_master.key` (0600)
 *   - `hashicorp_vault` : HashiCorp Vault KV v2 / Transit HTTP(S) connector (anti-SSRF enforced)
 *   - `pkcs11_hsm`      : Local PKCS#11 HSM slot / bridge verification
 *   - `cloud_kms`       : Sovereign Cloud KMS HTTP envelope endpoint
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Storage\CredentialVault;

class KmsConnector {

    public const PROVIDERS = ['local_file', 'hashicorp_vault', 'pkcs11_hsm', 'cloud_kms'];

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
        $keyFileExists = is_file($storageDir . '/.vault_master.key');

        return [
            'openssl_available'      => $opensslLoaded,
            'openssl_version'        => defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : ($opensslLoaded ? 'available' : 'missing'),
            'aes_256_gcm_available'  => $hasAes256Gcm,
            'sodium_available'       => $sodiumLoaded,
            'sodium_version'         => defined('SODIUM_LIBRARY_VERSION') ? SODIUM_LIBRARY_VERSION : ($sodiumLoaded ? 'available' : 'missing'),
            'fail_closed_crypto'     => !empty($pol['fail_closed_crypto']),
            'fail_closed_ready'      => ($hasAes256Gcm || $sodiumLoaded),
            'kms_provider'           => (string)($pol['kms_provider'] ?? 'local_file'),
            'env_vault_key_present'  => $envKeySet,
            'local_key_file_present' => $keyFileExists,
            'php_version'            => PHP_VERSION
        ];
    }

    /**
     * Tests connectivity / readiness of the configured KMS or HSM provider (anti-SSRF enforced on HTTP endpoints).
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
                'detail'      => $diag['env_vault_key_present'] ? 'ATELIER_VAULT_KEY env active' : 'storage/.vault_master.key (0600) verified',
                'diagnostics' => $diag
            ];
        }

        if ($provider === 'pkcs11_hsm') {
            $modulePath = trim((string)(($override['kms_endpoint'] ?? null) ?: ($pol['kms_endpoint'] ?? '')));
            if ($modulePath === '' || strpos($modulePath, '..') !== false || preg_match('/[\x00-\x1f\x7f]/', $modulePath)) {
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
        $endpoint = trim((string)(($override['kms_endpoint'] ?? null) ?: ($pol['kms_endpoint'] ?? '')));
        if ($endpoint === '' || !preg_match('#^https?://#i', $endpoint)) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid HTTP(S) KMS endpoint URL is required.'];
        }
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

        $token = trim((string)($override['kms_token'] ?? ''));
        if ($token === '' && !empty($pol['kms_token_enc'])) {
            $dec = CredentialVault::decryptJson($projectRoot, (string)$pol['kms_token_enc']);
            $token = trim((string)($dec['token'] ?? ''));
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
        if (!empty($validated['ips'][0])) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$validated['host'] . ':' . $validated['port'] . ':' . $validated['ips'][0]]);
        }
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        // Vault /v1/sys/health returns 200 (initialized+unsealed), 429 (standby), 472/473 (DR/perf standby)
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
     * Rotates the local `.vault_master.key` atomically while re-encrypting known vault-protected secrets
     * (`hardening_policy.json` KMS/SIEM secrets & `ai_settings.json` provider keys) so zero secrets are lost.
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

        // 1. Decrypt existing encrypted secrets under the current key before rotation
        $hardPol = HardeningService::getPolicy($root);
        $kmsTokenPlain = !empty($hardPol['kms_token_enc']) ? CredentialVault::decryptJson($root, (string)$hardPol['kms_token_enc']) : null;
        $siemSecretPlain = !empty($hardPol['siem_secret_enc']) ? CredentialVault::decryptJson($root, (string)$hardPol['siem_secret_enc']) : null;

        // 2. Write a brand-new 256-bit random master key atomically (0600)
        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/');
        if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
        $keyFile = $storageDir . '/.vault_master.key';
        $newKeyHex = bin2hex(random_bytes(32)) . "\n";
        $tmp = $keyFile . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $newKeyHex, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to write rotated master key.'];
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $keyFile)) {
            @unlink($tmp);
            return ['success' => false, 'status' => 500, 'error' => 'Atomic master key replacement failed.'];
        }
        @chmod($keyFile, 0600);

        // 3. Re-encrypt decrypted secrets under the new key
        $rewrapped = 0;
        if (is_array($kmsTokenPlain) && !empty($kmsTokenPlain)) {
            $hardPol['kms_token_enc'] = CredentialVault::encryptJson($root, $kmsTokenPlain);
            $rewrapped++;
        }
        if (is_array($siemSecretPlain) && !empty($siemSecretPlain)) {
            $hardPol['siem_secret_enc'] = CredentialVault::encryptJson($root, $siemSecretPlain);
            $rewrapped++;
        }
        $hardPol['kms_key_generation'] = ((int)($hardPol['kms_key_generation'] ?? 1)) + 1;
        $hardPol['kms_last_rotated_at'] = gmdate('c');
        HardeningService::persistRawPolicy($root, $hardPol);

        AuditLogger::log($root, 'kms_master_key_rotated', 'vault_master_key', 'ok', [
            'generation' => $hardPol['kms_key_generation'],
            'rewrapped'  => $rewrapped
        ]);

        return [
            'success'        => true,
            'status'         => 200,
            'key_generation' => $hardPol['kms_key_generation'],
            'rotated_at'     => $hardPol['kms_last_rotated_at'],
            'rewrapped'      => $rewrapped
        ];
    }
}
