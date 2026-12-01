<?php
/**
 * Atelier by GallusTech - Phase H (Lot 4): Collaborative Soft-Lock & Lightweight Presence Manager
 * Provides non-blocking advisory edit locks with automatic TTL expiry (90s) stored in
 * `storage/locks/locks.json` (protected by `.htaccess` + atomic `flock`).
 */

namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;

class FileLockManager {

    public const DEFAULT_TTL_SECONDS = 90;

    private static function getLockFilePath(string $projectRoot): string {
        $dir = ConfigStore::getStorageDir($projectRoot) . '/locks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n");
        }
        return $dir . '/locks.json';
    }

    private static function normalizePath(string $relPath): string {
        return trim(str_replace('\\', '/', $relPath), '/');
    }

    private static function pathKey(string $relPath): string {
        return sha1(strtolower(self::normalizePath($relPath)));
    }

    public static function getCurrentActor(): array {
        AuthManager::ensureSessionStarted();
        $user = AuthManager::getCurrentUser();
        $sid = session_id() ?: ('cli_' . substr(sha1((string)getmypid()), 0, 12));
        if ($user) {
            return [
                'holder_id'       => 'u_' . (int)$user['id'],
                'holder_username' => (string)($user['username'] ?? ''),
                'holder_name'     => (string)($user['display_name'] ?: ($user['username'] ?? 'User')),
                'session_id'      => sha1($sid)
            ];
        }
        if (AuthManager::isAdminLoggedIn()) {
            return [
                'holder_id'       => 'admin',
                'holder_username' => 'admin',
                'holder_name'     => 'Admin',
                'session_id'      => sha1($sid)
            ];
        }
        return [
            'holder_id'       => 'guest_' . substr(sha1($sid), 0, 10),
            'holder_username' => 'guest',
            'holder_name'     => 'Guest',
            'session_id'      => sha1($sid)
        ];
    }

    private static function isSameHolder(array $lock, array $actor): bool {
        if (($lock['holder_id'] ?? '') !== ($actor['holder_id'] ?? '')) {
            return false;
        }
        // Same user on same session -> always same holder
        if (($lock['session_id'] ?? '') === ($actor['session_id'] ?? '')) {
            return true;
        }
        // Same authenticated user across another tab -> still same person (not "another user")
        if (strpos((string)($actor['holder_id'] ?? ''), 'u_') === 0 || ($actor['holder_id'] ?? '') === 'admin') {
            return true;
        }
        return false;
    }

    /**
     * Atomically reads, mutates (via callback), prunes expired locks, and writes locks.json.
     */
    private static function withLockStore(string $projectRoot, callable $fn, ?int $now = null) {
        $path = self::getLockFilePath($projectRoot);
        $nowTs = $now ?? time();
        $fp = @fopen($path, 'c+');
        if (!$fp) {
            $empty = [];
            return $fn($empty, $nowTs);
        }
        @flock($fp, LOCK_EX);
        rewind($fp);
        $raw = stream_get_contents($fp);
        $data = is_string($raw) && $raw !== '' ? @json_decode($raw, true) : [];
        if (!is_array($data)) $data = [];

        // Auto-prune expired locks
        foreach ($data as $k => $entry) {
            if (!is_array($entry) || (int)($entry['expires_at'] ?? 0) <= $nowTs) {
                unset($data[$k]);
            }
        }

        $mutated = false;
        $result = $fn($data, $nowTs, $mutated);

        if ($mutated) {
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');
            fflush($fp);
        }
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return $result;
    }

    private static function publicLockView(array $lock, int $nowTs): array {
        return [
            'path'            => (string)($lock['path'] ?? ''),
            'holder_id'       => (string)($lock['holder_id'] ?? ''),
            'holder_username' => (string)($lock['holder_username'] ?? ''),
            'holder_name'     => (string)($lock['holder_name'] ?? ''),
            'app_id'          => (string)($lock['app_id'] ?? ''),
            'acquired_at'     => (int)($lock['acquired_at'] ?? $nowTs),
            'updated_at'      => (int)($lock['updated_at'] ?? $nowTs),
            'expires_at'      => (int)($lock['expires_at'] ?? $nowTs),
            'age_seconds'     => max(0, $nowTs - (int)($lock['acquired_at'] ?? $nowTs))
        ];
    }

    /**
     * Checks whether a file is currently soft-locked by someone else.
     */
    public static function getLockStatus(string $projectRoot, string $relPath, ?int $now = null): array {
        $norm = self::normalizePath($relPath);
        if ($norm === '' || strpos($norm, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid file path.'];
        }
        $key = self::pathKey($norm);
        $actor = self::getCurrentActor();

        return self::withLockStore($projectRoot, function (array &$locks, int $nowTs, bool &$mutated) use ($key, $actor, $norm) {
            $existing = $locks[$key] ?? null;
            if (!$existing) {
                return [
                    'success'         => true,
                    'status'          => 200,
                    'path'            => $norm,
                    'locked'          => false,
                    'locked_by_other' => false,
                    'lock'            => null
                ];
            }
            $byOther = !self::isSameHolder($existing, $actor);
            return [
                'success'         => true,
                'status'          => 200,
                'path'            => $norm,
                'locked'          => true,
                'locked_by_other' => $byOther,
                'lock'            => self::publicLockView($existing, $nowTs)
            ];
        }, $now);
    }

    /**
     * Acquires or refreshes a soft-lock on `$relPath`.
     * Non-blocking: if held by another user and `$force === false`, returns `locked_by_other: true`
     * without overwriting the existing holder's lock.
     */
    public static function acquireLock(
        string $projectRoot,
        string $relPath,
        string $appId = 'editor',
        bool $force = false,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
        ?int $now = null
    ): array {
        $norm = self::normalizePath($relPath);
        if ($norm === '' || strpos($norm, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid file path.'];
        }
        $key = self::pathKey($norm);
        $actor = self::getCurrentActor();
        $ttl = max(15, min(600, $ttlSeconds));
        $cleanApp = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($appId)) ?: 'editor';

        return self::withLockStore($projectRoot, function (array &$locks, int $nowTs, bool &$mutated) use ($key, $actor, $norm, $cleanApp, $force, $ttl) {
            $existing = $locks[$key] ?? null;
            if ($existing && !self::isSameHolder($existing, $actor) && !$force) {
                return [
                    'success'         => true,
                    'status'          => 200,
                    'path'            => $norm,
                    'acquired'        => false,
                    'locked_by_other' => true,
                    'lock'            => self::publicLockView($existing, $nowTs)
                ];
            }

            $acquiredAt = ($existing && self::isSameHolder($existing, $actor))
                ? (int)($existing['acquired_at'] ?? $nowTs)
                : $nowTs;

            $entry = [
                'path'            => $norm,
                'holder_id'       => $actor['holder_id'],
                'holder_username' => $actor['holder_username'],
                'holder_name'     => $actor['holder_name'],
                'session_id'      => $actor['session_id'],
                'app_id'          => $cleanApp,
                'acquired_at'     => $acquiredAt,
                'updated_at'      => $nowTs,
                'expires_at'      => $nowTs + $ttl
            ];
            $locks[$key] = $entry;
            $mutated = true;

            return [
                'success'         => true,
                'status'          => 200,
                'path'            => $norm,
                'acquired'        => true,
                'locked_by_other' => false,
                'lock'            => self::publicLockView($entry, $nowTs)
            ];
        }, $now);
    }

    /**
     * Releases a soft-lock if held by the current actor (or admin).
     */
    public static function releaseLock(string $projectRoot, string $relPath, ?int $now = null): array {
        $norm = self::normalizePath($relPath);
        if ($norm === '' || strpos($norm, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid file path.'];
        }
        $key = self::pathKey($norm);
        $actor = self::getCurrentActor();
        $isAdmin = AuthManager::isAdminLoggedIn();

        return self::withLockStore($projectRoot, function (array &$locks, int $nowTs, bool &$mutated) use ($key, $actor, $isAdmin, $norm) {
            $existing = $locks[$key] ?? null;
            if (!$existing) {
                return ['success' => true, 'status' => 200, 'path' => $norm, 'released' => false];
            }
            if (!$isAdmin && !self::isSameHolder($existing, $actor)) {
                return ['success' => false, 'status' => 403, 'error' => 'Lock held by another user.'];
            }
            unset($locks[$key]);
            $mutated = true;
            return ['success' => true, 'status' => 200, 'path' => $norm, 'released' => true];
        }, $now);
    }

    /**
     * Lists all non-expired soft-locks (optionally scoped under a directory prefix).
     */
    public static function listActiveLocks(string $projectRoot, string $dirPrefix = '', ?int $now = null): array {
        $normDir = self::normalizePath($dirPrefix);
        $actor = self::getCurrentActor();

        return self::withLockStore($projectRoot, function (array &$locks, int $nowTs, bool &$mutated) use ($normDir, $actor) {
            $out = [];
            foreach ($locks as $entry) {
                $p = (string)($entry['path'] ?? '');
                if ($normDir !== '' && strtolower($p) !== strtolower($normDir) && stripos($p, $normDir . '/') !== 0) {
                    continue;
                }
                $view = self::publicLockView($entry, $nowTs);
                $view['locked_by_other'] = !self::isSameHolder($entry, $actor);
                $out[] = $view;
            }
            return $out;
        }, $now);
    }
}
