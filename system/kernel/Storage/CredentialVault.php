<?php
/**
 * Atelier by GallusTech - Encrypted Credential Vault (AES-256-GCM)
 * Protects external storage credentials, S3 secrets, WebDAV passwords, and OAuth2 refresh tokens at rest.
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Config\ConfigStore;

class CredentialVault {

    private static function getMasterKey(string $projectRoot): string {
        // SEC-AUD-16: Prefer operator-supplied ATELIER_VAULT_KEY env var outside storage/
        $envKey = getenv('ATELIER_VAULT_KEY');
        if (is_string($envKey) && trim($envKey) !== '') {
            $trimmed = trim($envKey);
            $bin = @hex2bin($trimmed);
            if ($bin !== false && strlen($bin) === 32) {
                return $bin;
            }
            return hash('sha256', $trimmed, true);
        }

        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/');
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        $keyFile = $storageDir . '/.vault_master.key';
        if (is_file($keyFile)) {
            $raw = trim((string)@file_get_contents($keyFile));
            $bin = @hex2bin($raw);
            if ($bin !== false && strlen($bin) === 32) {
                return $bin;
            }
        }
        $newBin = random_bytes(32);
        @file_put_contents($keyFile, bin2hex($newBin) . "\n", LOCK_EX);
        @chmod($keyFile, 0600);
        return $newBin;
    }

    private static function deriveSubKey(string $masterKey, string $context): string {
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha256', $masterKey, 32, $context);
        }
        return hash_hmac('sha256', $context, $masterKey, true);
    }

    public static function isFailClosedEnabled(string $projectRoot): bool {
        if (class_exists('\Atelier\Kernel\Security\HardeningService')) {
            $pol = \Atelier\Kernel\Security\HardeningService::getPolicy($projectRoot);
            return !empty($pol['fail_closed_crypto']);
        }
        return false;
    }

    /**
     * Derives a dedicated 32-byte subkey using HKDF-SHA-384 (or HMAC-SHA-384) for audit chain signing, etc.
     */
    public static function derivePurposeKey(string $projectRoot, string $purpose): string {
        $master = self::getMasterKey($projectRoot);
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha384', $master, 32, 'atelier-purpose:' . $purpose);
        }
        return substr(hash_hmac('sha384', 'atelier-purpose:' . $purpose, $master, true), 0, 32);
    }

    public static function encryptJson(string $projectRoot, array $payload, bool $forceFailClosed = false): string {
        $plaintext = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($plaintext === false) {
            return '';
        }
        $key = self::getMasterKey($projectRoot);

        // 1. Primary audited AEAD: OpenSSL AES-256-GCM
        if (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $iv = random_bytes(12);
            $tag = '';
            $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'atelier-vault-v1');
            if ($ciphertext !== false && strlen($tag) === 16) {
                return 'v1:gcm:' . base64_encode($iv . $tag . $ciphertext);
            }
        }

        // 2. Secondary audited AEAD: libsodium XChaCha20-Poly1305 IETF
        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            $nonce = random_bytes(defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES') ? SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES : 24);
            $ct = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, 'atelier-vault-v3', $nonce, $key);
            return 'v3:sodium:' . base64_encode($nonce . $ct);
        }

        // 3. Phase J (Lot 3): Fail-closed mode strictly forbids any pure-PHP fallback crypto
        if ($forceFailClosed || self::isFailClosedEnabled($projectRoot)) {
            throw new \RuntimeException('Fail-closed crypto policy active: OpenSSL AES-256-GCM or libsodium XChaCha20-Poly1305 is required.');
        }

        // Legacy pure-PHP authenticated fallback when fail-closed is disabled
        $encKey = self::deriveSubKey($key, 'atelier-vault-v2-enc');
        $macKey = self::deriveSubKey($key, 'atelier-vault-v2-mac');
        $iv = random_bytes(16);
        $stream = '';
        $blocks = (int)ceil(strlen($plaintext) / 32);
        for ($i = 0; $i < $blocks; $i++) {
            $stream .= hash_hmac('sha256', $iv . pack('N', $i), $encKey, true);
        }
        $ciphertext = $plaintext ^ substr($stream, 0, strlen($plaintext));
        $mac = hash_hmac('sha256', 'v2:hmac:' . $iv . $ciphertext, $macKey, true);
        return 'v2:hmac:' . base64_encode($iv . $mac . $ciphertext);
    }

    public static function decryptJson(string $projectRoot, string $encoded): array {
        if ($encoded === '') {
            return [];
        }
        $key = self::getMasterKey($projectRoot);

        if (strpos($encoded, 'v3:sodium:') === 0 && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
            $raw = base64_decode(substr($encoded, 10), true);
            $nLen = defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES') ? SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES : 24;
            if ($raw === false || strlen($raw) <= $nLen) {
                return [];
            }
            $nonce = substr($raw, 0, $nLen);
            $ct = substr($raw, $nLen);
            $plain = @sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ct, 'atelier-vault-v3', $nonce, $key);
            if ($plain === false) {
                return [];
            }
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : [];
        }

        if (strpos($encoded, 'v1:gcm:') === 0 && function_exists('openssl_decrypt')) {
            $raw = base64_decode(substr($encoded, 7), true);
            if ($raw === false || strlen($raw) < 28) {
                return [];
            }
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ciphertext = substr($raw, 28);
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'atelier-vault-v1');
            if ($plain === false) {
                return [];
            }
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : [];
        }

        if (strpos($encoded, 'v2:hmac:') === 0 || strpos($encoded, 'v1:hmac:') === 0) {
            $isV2 = strpos($encoded, 'v2:hmac:') === 0;
            $raw = base64_decode(substr($encoded, 8), true);
            if ($raw === false || strlen($raw) < 48) {
                return [];
            }
            $iv = substr($raw, 0, 16);
            $mac = substr($raw, 16, 32);
            $ciphertext = substr($raw, 48);
            $encKey = $isV2 ? self::deriveSubKey($key, 'atelier-vault-v2-enc') : $key;
            $macKey = $isV2 ? self::deriveSubKey($key, 'atelier-vault-v2-mac') : $key;
            $prefix = $isV2 ? 'v2:hmac:' : 'v1:hmac:';
            $expected = hash_hmac('sha256', $prefix . $iv . $ciphertext, $macKey, true);
            if (!hash_equals($expected, $mac)) {
                return [];
            }
            $stream = '';
            $blocks = (int)ceil(strlen($ciphertext) / 32);
            for ($i = 0; $i < $blocks; $i++) {
                $stream .= hash_hmac('sha256', $iv . pack('N', $i), $encKey, true);
            }
            $plain = $ciphertext ^ substr($stream, 0, strlen($ciphertext));
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
