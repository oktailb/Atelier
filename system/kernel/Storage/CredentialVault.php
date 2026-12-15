<?php
/**
 * Atelier by GallusTech - Encrypted Credential Vault (AES-256-GCM / XChaCha20-Poly1305)
 *
 * Features (Phase J + AUD-J-01 remediation):
 *   - Versioned Keyring (`storage/.vault_keyring.json`, 0600) enabling zero-downtime key rotation
 *     while keeping historical `kid`s available for verifying legacy audit signatures & dossiers.
 *   - Backwards-compatible with `ATELIER_VAULT_KEY` env var and `storage/.vault_master.key`.
 *   - Fail-closed mode (`fail_closed_crypto`) strictly forbidding pure-PHP fallback encryption.
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Config\ConfigStore;

class CredentialVault {

    /**
     * Atomically writes a secret file with `umask(0077)` so there is NEVER a `0644` exposure window (SEC-2026-M13).
     */
    private static function atomicWriteSecretFile(string $path, string $content): bool {
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $oldMask = @umask(0077);
        try {
            if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                return false;
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                return false;
            }
            @chmod($path, 0600);
            return true;
        } finally {
            @umask($oldMask);
        }
    }

    /**
     * Serializes keyring initialization and rotation across concurrent requests via exclusive flock (SEC-2026-M13).
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private static function withKeyringLock(string $storageDir, callable $fn) {
        $lockPath = $storageDir . '/.vault_keyring.lock';
        $oldMask = @umask(0077);
        $fp = @fopen($lockPath, 'c+');
        @umask($oldMask);
        if ($fp !== false) {
            @chmod($lockPath, 0600);
            @flock($fp, LOCK_EX);
        }
        try {
            return $fn();
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    /**
     * Reads current keyring state from disk without modifying it.
     *
     * @return array{active_kid: string, keys: array<string, string>}
     */
    private static function readKeyringFromDisk(string $keyringFile): array {
        $keys = [];
        $activeKid = 'k1';
        if (is_file($keyringFile)) {
            $decoded = @json_decode((string)@file_get_contents($keyringFile), true);
            if (is_array($decoded) && !empty($decoded['keys']) && is_array($decoded['keys'])) {
                foreach ($decoded['keys'] as $kid => $hex) {
                    if (!is_string($kid) || !preg_match('/^k\d+$/', $kid) || !is_string($hex)) continue;
                    $bin = @hex2bin(trim($hex));
                    if ($bin !== false && strlen($bin) === 32) {
                        $keys[$kid] = $bin;
                    }
                }
                if (!empty($decoded['active_kid']) && isset($keys[(string)$decoded['active_kid']])) {
                    $activeKid = (string)$decoded['active_kid'];
                } elseif (!empty($keys)) {
                    $kids = array_keys($keys);
                    $activeKid = (string)end($kids);
                }
            }
        }
        return ['active_kid' => $activeKid, 'keys' => $keys];
    }

    /**
     * Loads or initializes the versioned local keyring (serialized via flock + umask 0077 — SEC-2026-M13).
     * Returns ['active_kid' => 'k1', 'keys' => ['k1' => <32-byte raw bin>, ...], 'source' => 'env'|'keyring']
     */
    public static function getKeyring(string $projectRoot): array {
        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/');
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }

        $keyringFile = $storageDir . '/.vault_keyring.json';
        $legacyKeyFile = $storageDir . '/.vault_master.key';

        $disk = self::readKeyringFromDisk($keyringFile);
        $keys = $disk['keys'];
        $activeKid = $disk['active_kid'];

        $needsInitOrSync = empty($keys);
        if (!$needsInitOrSync && is_file($legacyKeyFile)) {
            $raw = trim((string)@file_get_contents($legacyKeyFile));
            $bin = @hex2bin($raw);
            if ($bin !== false && strlen($bin) === 32 && !in_array($bin, $keys, true)) {
                $needsInitOrSync = true;
            }
        }

        $envKey = getenv('ATELIER_VAULT_KEY');
        if (is_string($envKey) && trim($envKey) !== '') {
            $trimmed = trim($envKey);
            $bin = @hex2bin($trimmed);
            $envBin = ($bin !== false && strlen($bin) === 32) ? $bin : hash('sha256', $trimmed, true);
            $keys['env'] = $envBin;
            return ['active_kid' => 'env', 'keys' => $keys, 'source' => 'env'];
        }

        if ($needsInitOrSync) {
            $synced = self::withKeyringLock($storageDir, static function () use ($keyringFile, $legacyKeyFile): array {
                $disk2 = self::readKeyringFromDisk($keyringFile);
                $keys2 = $disk2['keys'];
                $activeKid2 = $disk2['active_kid'];

                if (is_file($legacyKeyFile)) {
                    $raw = trim((string)@file_get_contents($legacyKeyFile));
                    $bin = @hex2bin($raw);
                    if ($bin !== false && strlen($bin) === 32) {
                        if (empty($keys2)) {
                            $keys2['k1'] = $bin;
                            $activeKid2 = 'k1';
                            self::persistKeyring($keyringFile, $activeKid2, $keys2);
                        } elseif (!in_array($bin, $keys2, true)) {
                            $nextNum = self::nextKeyNumber(array_keys($keys2));
                            $newKid = 'k' . $nextNum;
                            $keys2[$newKid] = $bin;
                            $activeKid2 = $newKid;
                            self::persistKeyring($keyringFile, $activeKid2, $keys2);
                        }
                    }
                }

                if (empty($keys2)) {
                    $newBin = random_bytes(32);
                    $keys2['k1'] = $newBin;
                    $activeKid2 = 'k1';
                    self::atomicWriteSecretFile($legacyKeyFile, bin2hex($newBin) . "\n");
                    self::persistKeyring($keyringFile, $activeKid2, $keys2);
                }

                return ['active_kid' => $activeKid2, 'keys' => $keys2];
            });
            $keys = $synced['keys'];
            $activeKid = $synced['active_kid'];
        }

        return ['active_kid' => $activeKid, 'keys' => $keys, 'source' => 'keyring'];
    }

    private static function nextKeyNumber(array $kids): int {
        $max = 0;
        foreach ($kids as $k) {
            if (preg_match('/^k(\d+)$/', (string)$k, $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        return $max + 1;
    }

    private static function persistKeyring(string $path, string $activeKid, array $rawKeys): bool {
        $hexMap = [];
        foreach ($rawKeys as $kid => $bin) {
            if ($kid === 'env' || !is_string($bin) || strlen($bin) !== 32) continue;
            $hexMap[$kid] = bin2hex($bin);
        }
        $payload = json_encode([
            'v'          => 1,
            'active_kid' => $activeKid,
            'updated_at' => gmdate('c'),
            'keys'       => $hexMap
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        return self::atomicWriteSecretFile($path, $payload);
    }

    /**
     * Atomically appends a new 256-bit master key to the keyring under exclusive flock and sets it active,
     * preserving all historical keys so audit chain signatures & previous dossiers remain verifiable.
     *
     * @return array{success:bool, kid?:string, previous_kid?:string, error?:string}
     */
    public static function appendRotatedMasterKey(string $projectRoot): array {
        $envKey = getenv('ATELIER_VAULT_KEY');
        if (is_string($envKey) && trim($envKey) !== '') {
            return ['success' => false, 'error' => 'Master key is supplied via ATELIER_VAULT_KEY environment variable.'];
        }
        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/');
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        $keyringFile = $storageDir . '/.vault_keyring.json';
        $legacyKeyFile = $storageDir . '/.vault_master.key';

        return self::withKeyringLock($storageDir, static function () use ($keyringFile, $legacyKeyFile): array {
            $disk = self::readKeyringFromDisk($keyringFile);
            $keys = $disk['keys'];
            $prevKid = $disk['active_kid'];
            if (empty($keys)) {
                if (is_file($legacyKeyFile)) {
                    $bin = @hex2bin(trim((string)@file_get_contents($legacyKeyFile)));
                    if ($bin !== false && strlen($bin) === 32) {
                        $keys['k1'] = $bin;
                        $prevKid = 'k1';
                    }
                }
            }
            $newKid = 'k' . self::nextKeyNumber(array_keys($keys));
            $newBin = random_bytes(32);
            $keys[$newKid] = $newBin;

            if (!self::persistKeyring($keyringFile, $newKid, $keys)) {
                return ['success' => false, 'error' => 'Unable to persist rotated keyring.'];
            }
            self::atomicWriteSecretFile($legacyKeyFile, bin2hex($newBin) . "\n");
            return ['success' => true, 'kid' => $newKid, 'previous_kid' => $prevKid];
        });
    }

    public static function getActiveKeyId(string $projectRoot): string {
        return self::getKeyring($projectRoot)['active_kid'];
    }

    private static function getMasterKey(string $projectRoot, ?string $kid = null): string {
        $kr = self::getKeyring($projectRoot);
        if ($kid !== null && $kid !== '' && isset($kr['keys'][$kid])) {
            return $kr['keys'][$kid];
        }
        return $kr['keys'][$kr['active_kid']];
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
        return true; // SEC-2026-M13: Fail-closed by default
    }

    /**
     * Derives a dedicated 32-byte subkey using HKDF-SHA-384 (or HMAC-SHA-384) for audit chain signing, dossiers, etc.
     * Supports explicit historical `kid` lookup so audit chains remain 100% verifiable across master key rotations.
     */
    public static function derivePurposeKey(string $projectRoot, string $purpose, ?string $kid = null): string {
        $master = self::getMasterKey($projectRoot, $kid);
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha384', $master, 32, 'atelier-purpose:' . $purpose);
        }
        return substr(hash_hmac('sha384', 'atelier-purpose:' . $purpose, $master, true), 0, 32);
    }

    /**
     * Returns all candidate purpose keys (ordered by requested kid, then active, then historical) for verification.
     *
     * @return array<string, string> map of kid => 32-byte derived key
     */
    public static function deriveAllPurposeKeys(string $projectRoot, string $purpose): array {
        $kr = self::getKeyring($projectRoot);
        $out = [];
        foreach ($kr['keys'] as $kid => $master) {
            if (function_exists('hash_hkdf')) {
                $out[$kid] = hash_hkdf('sha384', $master, 32, 'atelier-purpose:' . $purpose);
            } else {
                $out[$kid] = substr(hash_hmac('sha384', 'atelier-purpose:' . $purpose, $master, true), 0, 32);
            }
        }
        return $out;
    }

    private static function buildContextAad(string $baseTag, string $kid, string $purpose): string {
        $cleanPurpose = preg_replace('/[^a-zA-Z0-9._:-]/', '', trim($purpose)) ?: 'default';
        return $baseTag . '|kid=' . $kid . '|purpose=' . $cleanPurpose;
    }

    public static function encryptJson(string $projectRoot, array $payload, bool $forceFailClosed = false, string $purpose = 'default'): string {
        $plaintext = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($plaintext === false) {
            return '';
        }
        $kr = self::getKeyring($projectRoot);
        $activeKid = $kr['active_kid'];
        $key = $kr['keys'][$activeKid];
        $kidTag = $activeKid . ':';

        // 1. Primary audited AEAD: OpenSSL AES-256-GCM with kid + purpose context-bound AAD (SEC-2026-M13)
        if (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $iv = random_bytes(12);
            $tag = '';
            $aad = self::buildContextAad('atelier-vault-v1', $activeKid, $purpose);
            $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
            if ($ciphertext !== false && strlen($tag) === 16) {
                return 'v1:gcm:' . $kidTag . base64_encode($iv . $tag . $ciphertext);
            }
        }

        // 2. Secondary audited AEAD: libsodium XChaCha20-Poly1305 IETF with kid + purpose context-bound AAD
        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            $nonce = random_bytes(defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES') ? SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES : 24);
            $aad = self::buildContextAad('atelier-vault-v3', $activeKid, $purpose);
            $ct = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $aad, $nonce, $key);
            return 'v3:sodium:' . $kidTag . base64_encode($nonce . $ct);
        }

        // 3. Phase J (Lot 3): Fail-closed mode strictly forbids any pure-PHP fallback crypto
        if ($forceFailClosed || self::isFailClosedEnabled($projectRoot)) {
            throw new \RuntimeException('Fail-closed crypto policy active: OpenSSL AES-256-GCM or libsodium XChaCha20-Poly1305 is required.');
        }

        // Legacy pure-PHP authenticated fallback when fail-closed is explicitly disabled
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
        return 'v2:hmac:' . $kidTag . base64_encode($iv . $mac . $ciphertext);
    }

    private static function decryptWithSingleKey(string $format, string $b64, string $key, string $kid = 'k1', string $purpose = 'default'): ?array {
        $cleanPurpose = preg_replace('/[^a-zA-Z0-9._:-]/', '', trim($purpose)) ?: 'default';
        if ($format === 'v3:sodium:' && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
            $raw = base64_decode($b64, true);
            $nLen = defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES') ? SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES : 24;
            if ($raw === false || strlen($raw) <= $nLen) return null;
            $aad = self::buildContextAad('atelier-vault-v3', $kid, $cleanPurpose);
            $plain = @sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $nLen), $aad, substr($raw, 0, $nLen), $key);
            if ($plain === false && $cleanPurpose === 'default') {
                // Legacy pre-M13 blob compatibility (uncontextualized AAD only for default purpose)
                $plain = @sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $nLen), 'atelier-vault-v3', substr($raw, 0, $nLen), $key);
            }
            if ($plain === false) return null;
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : null;
        }

        if ($format === 'v1:gcm:' && function_exists('openssl_decrypt')) {
            $raw = base64_decode($b64, true);
            if ($raw === false || strlen($raw) < 28) return null;
            $aad = self::buildContextAad('atelier-vault-v1', $kid, $cleanPurpose);
            $plain = @openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $aad);
            if ($plain === false && $cleanPurpose === 'default') {
                // Legacy pre-M13 blob compatibility (uncontextualized AAD only for default purpose)
                $plain = @openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'atelier-vault-v1');
            }
            if ($plain === false) return null;
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : null;
        }

        if ($format === 'v2:hmac:' || $format === 'v1:hmac:') {
            $isV2 = ($format === 'v2:hmac:');
            $raw = base64_decode($b64, true);
            if ($raw === false || strlen($raw) < 48) return null;
            $iv = substr($raw, 0, 16);
            $mac = substr($raw, 16, 32);
            $ciphertext = substr($raw, 48);
            $encKey = $isV2 ? self::deriveSubKey($key, 'atelier-vault-v2-enc') : $key;
            $macKey = $isV2 ? self::deriveSubKey($key, 'atelier-vault-v2-mac') : $key;
            $expected = hash_hmac('sha256', $format . $iv . $ciphertext, $macKey, true);
            if (!hash_equals($expected, $mac)) return null;
            $stream = '';
            $blocks = (int)ceil(strlen($ciphertext) / 32);
            for ($i = 0; $i < $blocks; $i++) {
                $stream .= hash_hmac('sha256', $iv . pack('N', $i), $encKey, true);
            }
            $plain = $ciphertext ^ substr($stream, 0, strlen($ciphertext));
            $decoded = @json_decode($plain, true);
            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }

    public static function decryptJson(string $projectRoot, string $encoded, string $purpose = 'default'): array {
        if ($encoded === '') {
            return [];
        }
        $format = '';
        $rest = '';
        foreach (['v3:sodium:', 'v1:gcm:', 'v2:hmac:', 'v1:hmac:'] as $pfx) {
            if (strpos($encoded, $pfx) === 0) {
                $format = $pfx;
                $rest = substr($encoded, strlen($pfx));
                break;
            }
        }
        if ($format === '') {
            return [];
        }
        // AUD-2026-33: Refuse legacy pure-PHP HMAC-CTR formats when fail_closed_crypto is enforced
        if (($format === 'v1:hmac:' || $format === 'v2:hmac:') && self::isFailClosedEnabled($projectRoot)) {
            return [];
        }

        $explicitKid = null;
        if (preg_match('/^(k\d+|env):(.+)$/s', $rest, $m)) {
            $explicitKid = $m[1];
            $rest = $m[2];
        }

        $kr = self::getKeyring($projectRoot);
        $tryEntries = [];
        if ($explicitKid !== null && isset($kr['keys'][$explicitKid])) {
            $tryEntries[$explicitKid] = $kr['keys'][$explicitKid];
        }
        // For blobs without an explicit kid tag (legacy k1/env), try active then historical keys
        if ($explicitKid === null) {
            $tryEntries[$kr['active_kid']] = $kr['keys'][$kr['active_kid']];
            foreach (array_reverse($kr['keys'], true) as $kId => $kBin) {
                if (!isset($tryEntries[$kId])) {
                    $tryEntries[$kId] = $kBin;
                }
            }
        }

        foreach ($tryEntries as $candKid => $candidateKey) {
            $res = self::decryptWithSingleKey($format, $rest, $candidateKey, (string)$candKid, $purpose);
            if ($res !== null) {
                return $res;
            }
        }
        return [];
    }
}
