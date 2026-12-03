<?php
namespace Atelier\Apps\Tribune\Backend;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Storage\CredentialVault;

/**
 * Encrypted Server-Side Tribune OAuth2 Token Vault (AES-256-GCM)
 * Stores per-user remote board OAuth2 tokens strictly on the server so access/refresh
 * tokens are never exposed to browser localStorage or DOM scripts.
 */
class TribuneTokenVault {

    public static function isValidBoardId(string $boardId): bool {
        return (bool)preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $boardId);
    }

    /**
     * Returns the authenticated Atelier owner key ('u_<id>' or 'admin'), or null for guests.
     */
    public static function getCurrentOwnerKey(): ?string {
        $user = AuthManager::getCurrentUser();
        if (is_array($user) && !empty($user['id'])) {
            return 'u_' . (int)$user['id'];
        }
        if (AuthManager::isAdminLoggedIn()) {
            return 'admin';
        }
        return null;
    }

    private static function getVaultFilePath(string $baseDir): string {
        return ConfigStore::getStorageDir($baseDir) . '/tribune_tokens.json';
    }

    private static function readAllLocked($fp): array {
        rewind($fp);
        $raw = '';
        while (!feof($fp)) {
            $chunk = fread($fp, 8192);
            if ($chunk === false) break;
            $raw .= $chunk;
        }
        $decoded = @json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function writeAllLocked($fp, array $data): void {
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fp);
    }

    public static function saveBoardToken(string $baseDir, string $ownerKey, string $boardId, array $tokenData): bool {
        if ($ownerKey === '' || !self::isValidBoardId($boardId)) {
            return false;
        }
        $file = self::getVaultFilePath($baseDir);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return false;
        }
        $ok = false;
        if (@flock($fp, LOCK_EX)) {
            $all = self::readAllLocked($fp);
            if (!isset($all[$ownerKey]) || !is_array($all[$ownerKey])) {
                $all[$ownerKey] = [];
            }

            $existing = [];
            if (!empty($all[$ownerKey][$boardId]) && is_string($all[$ownerKey][$boardId])) {
                $existing = CredentialVault::decryptJson($baseDir, $all[$ownerKey][$boardId]);
            }

            $accessToken = trim((string)($tokenData['access_token'] ?? ($existing['access_token'] ?? '')));
            $refreshToken = trim((string)($tokenData['refresh_token'] ?? ($existing['refresh_token'] ?? '')));
            $expiresIn = (int)($tokenData['expires_in'] ?? 0);
            $expiresAt = isset($tokenData['expires_at'])
                ? (int)$tokenData['expires_at']
                : ($expiresIn > 0 ? (time() + $expiresIn) : (int)($existing['expires_at'] ?? 0));
            $login = trim((string)($tokenData['login'] ?? ($existing['login'] ?? '')));

            $payload = [
                'access_token'  => $accessToken,
                'refresh_token' => $refreshToken,
                'expires_at'    => $expiresAt,
                'login'         => $login,
                'updated_at'    => time()
            ];

            $enc = CredentialVault::encryptJson($baseDir, $payload);
            if ($enc !== '') {
                $all[$ownerKey][$boardId] = $enc;
                self::writeAllLocked($fp, $all);
                @chmod($file, 0600);
                $ok = true;
            }
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
        return $ok;
    }

    public static function getBoardToken(string $baseDir, string $ownerKey, string $boardId): ?array {
        if ($ownerKey === '' || !self::isValidBoardId($boardId)) {
            return null;
        }
        $file = self::getVaultFilePath($baseDir);
        if (!is_file($file)) {
            return null;
        }
        $fp = @fopen($file, 'r');
        if (!$fp) {
            return null;
        }
        $result = null;
        if (@flock($fp, LOCK_SH)) {
            $all = self::readAllLocked($fp);
            if (isset($all[$ownerKey][$boardId]) && is_string($all[$ownerKey][$boardId])) {
                $dec = CredentialVault::decryptJson($baseDir, $all[$ownerKey][$boardId]);
                if (is_array($dec) && (!empty($dec['access_token']) || !empty($dec['refresh_token']))) {
                    $result = $dec;
                }
            }
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
        return $result;
    }

    public static function deleteBoardToken(string $baseDir, string $ownerKey, string $boardId): bool {
        if ($ownerKey === '' || !self::isValidBoardId($boardId)) {
            return false;
        }
        $file = self::getVaultFilePath($baseDir);
        if (!is_file($file)) {
            return true;
        }
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return false;
        }
        $ok = false;
        if (@flock($fp, LOCK_EX)) {
            $all = self::readAllLocked($fp);
            if (isset($all[$ownerKey]) && is_array($all[$ownerKey])) {
                unset($all[$ownerKey][$boardId]);
                if (empty($all[$ownerKey])) {
                    unset($all[$ownerKey]);
                }
                self::writeAllLocked($fp, $all);
            }
            @flock($fp, LOCK_UN);
            $ok = true;
        }
        @fclose($fp);
        return $ok;
    }

    /**
     * Returns non-secret OAuth2 connection metadata for the given owner (never returns tokens).
     */
    public static function getStatusMap(string $baseDir, string $ownerKey): array {
        if ($ownerKey === '') {
            return [];
        }
        $file = self::getVaultFilePath($baseDir);
        if (!is_file($file)) {
            return [];
        }
        $fp = @fopen($file, 'r');
        if (!$fp) {
            return [];
        }
        $status = [];
        if (@flock($fp, LOCK_SH)) {
            $all = self::readAllLocked($fp);
            $ownerEntries = (isset($all[$ownerKey]) && is_array($all[$ownerKey])) ? $all[$ownerKey] : [];
            foreach ($ownerEntries as $boardId => $enc) {
                if (!is_string($boardId) || !self::isValidBoardId($boardId) || !is_string($enc)) continue;
                $dec = CredentialVault::decryptJson($baseDir, $enc);
                if (!is_array($dec)) continue;
                $hasAccess = !empty($dec['access_token']);
                $hasRefresh = !empty($dec['refresh_token']);
                if ($hasAccess || $hasRefresh) {
                    $status[$boardId] = [
                        'connected'         => $hasAccess || $hasRefresh,
                        'has_refresh_token' => $hasRefresh,
                        'expires_at'        => (int)($dec['expires_at'] ?? 0),
                        'login'             => (string)($dec['login'] ?? ''),
                        'updated_at'        => (int)($dec['updated_at'] ?? 0)
                    ];
                }
            }
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
        return $status;
    }
}
