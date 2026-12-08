<?php
namespace Atelier\Kernel\FS;

use Atelier\Kernel\Security\PathValidator;

/**
 * Kernel Cache Manager
 * Manages directory listings cache and thumbnail cache paths.
 */
class CacheManager {

    public static function getCacheStorageDir(string $base_dir, string $thumb_dir): string {
        global $storage_cache_dir;
        if (!empty($storage_cache_dir)) {
            $cache_dir = $storage_cache_dir;
        } else {
            $parent = dirname($base_dir);
            $cache_dir = (is_dir($parent) && is_writable($parent)) ? ($parent . '/' . $thumb_dir) : ($base_dir . '/' . $thumb_dir);
        }
        if (!is_dir($cache_dir)) {
            @mkdir($cache_dir, 0755, true);
        }
        if (!is_dir($cache_dir) || !is_writable($cache_dir)) {
            $cache_dir = sys_get_temp_dir() . '/atelier_thumbnails';
            if (!is_dir($cache_dir)) {
                @mkdir($cache_dir, 0755, true);
            }
        }
        return $cache_dir;
    }

    /**
     * Returns the base thumbnail directory anchored to `$projectRoot/storage/.thumbnails`
     * (never hijacked by a global `$storage_cache_dir` from another root).
     */
    public static function getThumbnailRoot(string $projectRoot, string $mediaDir = '', string $thumb_dir = '.thumbnails'): string {
        $storageDir = \Atelier\Kernel\Config\ConfigStore::getStorageDir($projectRoot);
        $base = rtrim(str_replace('\\', '/', $storageDir), '/') . '/' . trim($thumb_dir, '/');
        if (!is_dir($base)) {
            @mkdir($base, 0755, true);
        }
        return $base;
    }

    /**
     * Returns the root directory for user-scoped thumbnails (`storage/.thumbnails/users`),
     * physically separated from public gallery thumbnails (`storage/.thumbnails/media`).
     */
    public static function getUsersThumbnailRoot(string $projectRoot, string $mediaDir = '', string $thumb_dir = '.thumbnails'): string {
        return self::getThumbnailRoot($projectRoot, $mediaDir, $thumb_dir) . '/users';
    }

    /**
     * Returns a physically scoped thumbnail cache directory:
     *   - Files inside `storage/users/<username>/...` -> `storage/.thumbnails/users/<username>`
     *   - Public gallery files (`storage/media/...`)  -> `storage/.thumbnails/media`
     * Guarantees user thumbnails never mix with public gallery thumbnails.
     */
    public static function getScopedThumbnailDir(string $projectRoot, string $mediaDir, string $filePath, string $thumb_dir = '.thumbnails'): string {
        $baseThumb = self::getThumbnailRoot($projectRoot, $mediaDir, $thumb_dir);
        $normFile = str_replace('\\', '/', realpath($filePath) ?: $filePath);
        $usersRoot = rtrim(str_replace('\\', '/', realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir)), '/');

        if ($usersRoot !== '' && strpos($normFile, $usersRoot . '/') === 0) {
            $usersThumbRoot = $baseThumb . '/users';
            if (!is_dir($usersThumbRoot)) {
                @mkdir($usersThumbRoot, 0755, true);
            }
            if (!file_exists($usersThumbRoot . '/.htaccess')) {
                @file_put_contents($usersThumbRoot . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX);
            }
            $relUser = substr($normFile, strlen($usersRoot) + 1);
            $parts = explode('/', $relUser);
            $userSlug = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)($parts[0] ?? 'unknown'));
            $dir = $usersThumbRoot . '/' . ($userSlug !== '' ? $userSlug : 'unknown');
        } else {
            $dir = $baseThumb . '/media';
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX);
        }
        return $dir;
    }

    /**
     * Checks whether a given physical file path belongs to any user's personal home directory (`storage/users/`).
     */
    public static function isUserSpaceFile(string $filePath, string $mediaDir): bool {
        $normFile = str_replace('\\', '/', realpath($filePath) ?: $filePath);
        $usersRoot = rtrim(str_replace('\\', '/', realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir)), '/');
        return $usersRoot !== '' && ($normFile === $usersRoot || strpos($normFile, $usersRoot . '/') === 0);
    }

    /**
     * Purges all plaintext derived caches for user spaces when switching to E2EE mode:
     *   - `storage/.thumbnails/users/` (all per-user thumbnails)
     *   - `file_index` SQLite/JSON rows whose path starts with `users/`
     */
    public static function purgeUserDerivedCaches(string $projectRoot, string $mediaDir = '', string $thumb_dir = '.thumbnails'): array {
        $thumbsDeleted = 0;
        $indexDeleted = 0;

        $usersThumbRoot = self::getUsersThumbnailRoot($projectRoot, $mediaDir, $thumb_dir);
        if (is_dir($usersThumbRoot)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($usersThumbRoot, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $fi) {
                if ($fi->isDir()) {
                    @rmdir($fi->getPathname());
                } else {
                    if (@unlink($fi->getPathname())) $thumbsDeleted++;
                }
            }
            @rmdir($usersThumbRoot);
        }

        try {
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($projectRoot);
            $rows = $store->select('file_index', []);
            foreach ($rows as $row) {
                $p = trim(str_replace('\\', '/', (string)($row['path'] ?? '')), '/');
                if ($p === 'users' || strpos($p, 'users/') === 0) {
                    $indexDeleted += $store->delete('file_index', ['id' => (int)$row['id']]);
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal if store not yet initialized
        }

        return [
            'user_thumbnails_deleted' => $thumbsDeleted,
            'user_index_rows_deleted' => $indexDeleted
        ];
    }

    public static function getDirCacheFilePath(string $dir_path, string $base_dir, string $thumb_dir): string {
        $storage = self::getCacheStorageDir($base_dir, $thumb_dir);
        $rel = PathValidator::getRelativePath($dir_path, $base_dir);
        $key = md5('dir_index_v7_kernel_' . $rel);
        return $storage . '/cache_' . $key . '.json';
    }

    public static function isDirCacheValid(string $cache_file, string $dir_path): bool {
        if (!file_exists($cache_file) || filesize($cache_file) === 0) {
            return false;
        }
        $cache_mtime = filemtime($cache_file);
        $dir_mtime = filemtime($dir_path);

        if ($cache_mtime < $dir_mtime) {
            return false;
        }

        $dotfiles = ['.title', '.desc', '.description', '.comment', '.theme', '.bg', '.private', '.password', '.public', '.autorun.json', 'autorun.json'];
        foreach ($dotfiles as $df) {
            $df_path = $dir_path . '/' . $df;
            if (file_exists($df_path) && filemtime($df_path) > $cache_mtime) {
                return false;
            }
        }

        return true;
    }



    public static function invalidateDirCache(string $dir_path, string $base_dir, string $thumb_dir): void {
        $cache_file = self::getDirCacheFilePath($dir_path, $base_dir, $thumb_dir);
        if (file_exists($cache_file)) {
            @unlink($cache_file);
        }

        $real_base = str_replace('\\', '/', realpath($base_dir) ?: $base_dir);
        $real_dir  = str_replace('\\', '/', realpath($dir_path) ?: $dir_path);

        if ($real_dir !== $real_base) {
            $parent_dir = dirname($real_dir);
            $users_root = rtrim(str_replace('\\', '/', realpath(PathValidator::getUsersRoot($base_dir)) ?: PathValidator::getUsersRoot($base_dir)), '/');
            if (strpos($parent_dir, $real_base) === 0 || $parent_dir === $users_root || strpos($parent_dir, $users_root . '/') === 0) {
                $parent_cache_file = self::getDirCacheFilePath($parent_dir, $base_dir, $thumb_dir);
                if (file_exists($parent_cache_file)) {
                    @unlink($parent_cache_file);
                }
            }
        }
    }
}
