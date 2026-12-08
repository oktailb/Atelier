<?php
/**
 * Atelier by GallusTech - Soft-Delete Trash (30-day retention) & Lightweight File Versioning Engine (Phase B)
 *  - Trash: user-scoped `storage/trash/<scope>/<id>/` with 1-click restore & automatic 30-day expiry purge
 *  - Versioning: automatic pre-overwrite snapshots (`storage/versions/<hash>/`) keeping last N revisions
 */

namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\PathValidator;

class TrashAndVersioningManager {

    public const TRASH_RETENTION_DAYS = 30;
    public const MAX_VERSIONS_PER_FILE = 30;
    public const MAX_VERSION_FILE_BYTES = 52428800; // 50 MB cap per versioned snapshot
    public const MAX_SNAPSHOT_FILES = 1500;
    public const MAX_SNAPSHOTS_PER_TARGET = 50;
    public const MAX_DIFF_TEXT_BYTES = 262144; // 256 KB max for text diff
    public const MAX_DIFF_IMAGE_BYTES = 4194304; // 4 MB max for inline before/after image diff

    private const TEXT_DIFF_EXTS = [
        'txt', 'md', 'markdown', 'json', 'csv', 'tsv', 'xml', 'html', 'htm', 'css',
        'js', 'mjs', 'ts', 'jsx', 'tsx', 'php', 'py', 'rb', 'go', 'rs', 'java', 'c',
        'cpp', 'h', 'sh', 'bash', 'sql', 'yaml', 'yml', 'ini', 'conf', 'log', 'tex', 'latex'
    ];

    private const IMAGE_DIFF_MIMES = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'bmp'  => 'image/bmp'
    ];

    private static function ensureProtectedDir(string $dir): string {
        $norm = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($norm)) {
            @mkdir($norm, 0755, true);
        }
        $ht = $norm . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Deny from all\n", LOCK_EX);
        }
        return $norm;
    }

    public static function getTrashRoot(string $projectRoot): string {
        return self::ensureProtectedDir(ConfigStore::getStorageDir($projectRoot) . '/trash');
    }

    public static function getVersionsRoot(string $projectRoot): string {
        return self::ensureProtectedDir(ConfigStore::getStorageDir($projectRoot) . '/versions');
    }

    public static function getCasObjectsRoot(string $projectRoot): string {
        return self::ensureProtectedDir(ConfigStore::getStorageDir($projectRoot) . '/cas/objects');
    }

    public static function getSnapshotsRoot(string $projectRoot): string {
        return self::ensureProtectedDir(ConfigStore::getStorageDir($projectRoot) . '/snapshots');
    }

    public static function getCurrentTrashScope(): string {
        $user = AuthManager::getCurrentUser();
        if ($user && !empty($user['id'])) {
            return 'u_' . (int)$user['id'];
        }
        return AuthManager::isAdminLoggedIn() ? 'admin' : 'public';
    }

    private static function rrmdir(string $dir): bool {
        if (!is_dir($dir)) return true;
        $items = @scandir($dir) ?: [];
        foreach ($items as $it) {
            if ($it === '.' || $it === '..') continue;
            $p = $dir . '/' . $it;
            if (is_dir($p) && !is_link($p)) {
                self::rrmdir($p);
            } else {
                @unlink($p);
            }
        }
        return @rmdir($dir);
    }

    private static function computeSize(string $path): int {
        if (is_file($path)) {
            return (int)@filesize($path);
        }
        if (!is_dir($path)) return 0;
        $total = 0;
        try {
            $iter = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iter as $f) {
                if ($f->isFile()) $total += (int)$f->getSize();
            }
        } catch (\Throwable $e) {}
        return $total;
    }

    /**
     * Moves a local file or directory into the user's isolated Trash bin instead of hard-deleting.
     */
    public static function moveToTrash(
        string $projectRoot,
        string $absTargetPath,
        string $relOriginalPath,
        ?string $scope = null
    ): array {
        if (!file_exists($absTargetPath)) {
            return ['success' => false, 'error' => 'Target path does not exist.'];
        }
        self::purgeExpired($projectRoot);

        $scopeKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope ?: self::getCurrentTrashScope()) ?: 'public';
        $trashId = 'tr_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5));
        $entryDir = self::ensureProtectedDir(self::getTrashRoot($projectRoot) . '/' . $scopeKey . '/' . $trashId);
        $isDir = is_dir($absTargetPath);
        $sizeBytes = self::computeSize($absTargetPath);
        $name = basename($absTargetPath);
        $payloadPath = $entryDir . '/payload';

        if (!@rename($absTargetPath, $payloadPath)) {
            self::rrmdir($entryDir);
            return ['success' => false, 'error' => 'Failed to move item to trash.'];
        }

        $now = time();
        $user = AuthManager::getCurrentUser();
        $meta = [
            'id'            => $trashId,
            'scope'         => $scopeKey,
            'original_path' => trim(str_replace('\\', '/', $relOriginalPath), '/'),
            'name'          => $name,
            'is_dir'        => $isDir,
            'size_bytes'    => $sizeBytes,
            'deleted_by'    => $user ? (string)$user['username'] : (AuthManager::isAdminLoggedIn() ? 'admin' : 'guest'),
            'deleted_at'    => $now,
            'expires_at'    => $now + (self::TRASH_RETENTION_DAYS * 86400)
        ];
        @file_put_contents($entryDir . '/meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

        AuditLogger::log($projectRoot, 'trash_move', $meta['original_path'], 'ok', ['trash_id' => $trashId]);
        return ['success' => true, 'item' => $meta];
    }

    /**
     * Purges any trash entries whose retention period (30 days) has elapsed.
     */
    public static function purgeExpired(string $projectRoot): int {
        $root = self::getTrashRoot($projectRoot);
        $now = time();
        $purged = 0;

        foreach (@scandir($root) ?: [] as $scopeDir) {
            if ($scopeDir === '.' || $scopeDir === '..' || $scopeDir === '.htaccess') continue;
            $scopeAbs = $root . '/' . $scopeDir;
            if (!is_dir($scopeAbs)) continue;
            foreach (@scandir($scopeAbs) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess') continue;
                $entryAbs = $scopeAbs . '/' . $entry;
                $metaPath = $entryAbs . '/meta.json';
                $meta = is_file($metaPath) ? @json_decode((string)@file_get_contents($metaPath), true) : null;
                $expires = is_array($meta) ? (int)($meta['expires_at'] ?? 0) : 0;
                if ($expires > 0 && $expires <= $now) {
                    self::rrmdir($entryAbs);
                    $purged++;
                }
            }
        }
        return $purged;
    }

    public static function listTrash(string $projectRoot, ?string $scope = null, bool $allScopes = false): array {
        self::purgeExpired($projectRoot);
        $root = self::getTrashRoot($projectRoot);
        $targetScope = $scope ?: self::getCurrentTrashScope();
        $scopesToRead = [];

        if ($allScopes && AuthManager::isAdminLoggedIn()) {
            foreach (@scandir($root) ?: [] as $s) {
                if ($s !== '.' && $s !== '..' && $s !== '.htaccess' && is_dir($root . '/' . $s)) {
                    $scopesToRead[] = $s;
                }
            }
        } else {
            $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $targetScope);
            if ($clean !== '' && is_dir($root . '/' . $clean)) {
                $scopesToRead[] = $clean;
            }
        }

        $items = [];
        foreach ($scopesToRead as $s) {
            $sAbs = $root . '/' . $s;
            foreach (@scandir($sAbs) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess') continue;
                $metaPath = $sAbs . '/' . $entry . '/meta.json';
                if (!is_file($metaPath)) continue;
                $meta = @json_decode((string)@file_get_contents($metaPath), true);
                if (is_array($meta)) {
                    $items[] = $meta;
                }
            }
        }

        usort($items, function ($a, $b) {
            return (int)($b['deleted_at'] ?? 0) <=> (int)($a['deleted_at'] ?? 0);
        });
        return $items;
    }

    private static function findTrashEntryDir(string $projectRoot, string $trashId, ?string $scope, bool $isAdmin): ?array {
        $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', $trashId);
        if ($cleanId === '') return null;
        $root = self::getTrashRoot($projectRoot);
        $candidates = [];
        if ($isAdmin) {
            foreach (@scandir($root) ?: [] as $s) {
                if ($s !== '.' && $s !== '..' && $s !== '.htaccess' && is_dir($root . '/' . $s)) {
                    $candidates[] = $s;
                }
            }
        } else {
            $candidates[] = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope ?: self::getCurrentTrashScope());
        }

        foreach ($candidates as $s) {
            $entryAbs = $root . '/' . $s . '/' . $cleanId;
            $metaPath = $entryAbs . '/meta.json';
            if (is_dir($entryAbs) && is_file($metaPath)) {
                $meta = @json_decode((string)@file_get_contents($metaPath), true);
                if (is_array($meta)) {
                    return ['dir' => $entryAbs, 'meta' => $meta];
                }
            }
        }
        return null;
    }

    public static function restoreItem(string $projectRoot, string $mediaDir, string $trashId, ?string $scope = null): array {
        $isAdmin = AuthManager::isAdminLoggedIn();
        $found = self::findTrashEntryDir($projectRoot, $trashId, $scope, $isAdmin);
        if (!$found) {
            return ['success' => false, 'status' => 404, 'error' => 'Trash item not found.'];
        }

        $meta = $found['meta'];
        $payloadPath = $found['dir'] . '/payload';
        if (!file_exists($payloadPath)) {
            self::rrmdir($found['dir']);
            return ['success' => false, 'status' => 404, 'error' => 'Trash payload missing.'];
        }

        $origRel = trim(str_replace('\\', '/', (string)($meta['original_path'] ?? '')), '/');
        if ($origRel === '' || strpos($origRel, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid restore destination.'];
        }

        $baseName = basename($origRel);
        if ($baseName === '' || $baseName[0] === '.') {
            return ['success' => false, 'status' => 403, 'error' => 'Forbidden restore filename.'];
        }
        if (empty($meta['is_dir'])) {
            $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
            if (\Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension($ext) || \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension($baseName)) {
                return ['success' => false, 'status' => 403, 'error' => 'Forbidden restore file type.'];
            }
        }

        $parentRel = strpos($origRel, '/') !== false ? dirname($origRel) : '';
        $parentAbs = PathValidator::sanitizePath($parentRel, $mediaDir, false);
        if (!$parentAbs) {
            return ['success' => false, 'status' => 403, 'error' => 'Restore destination outside sandbox.'];
        }

        // Re-verify write permissions & folder visibility at restore time (prevents post-revocation restore)
        if (!$isAdmin) {
            if (!PermissionsManager::hasPermission('can_upload', $mediaDir, $parentRel)) {
                return ['success' => false, 'status' => 403, 'error' => 'Write permission revoked on restore destination.'];
            }
            if (is_dir($parentAbs) && !DotfileManager::isDirAccessible($parentAbs, $mediaDir)) {
                return ['success' => false, 'status' => 403, 'error' => 'Access denied on restore destination.'];
            }
        }

        // Enforce personal disk quota when restoring inside `users/<username>`
        if (preg_match('#^users/([^/]+)(?:/|$)#i', $origRel, $um)) {
            $owner = \Atelier\Kernel\Auth\UserManager::findByUsername($projectRoot, $um[1]);
            if ($owner && (int)($owner['quota_bytes'] ?? 0) > 0) {
                $qinfo = \Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $owner);
                $restoreBytes = max(0, (int)($meta['size_bytes'] ?? (is_file($payloadPath) ? @filesize($payloadPath) : 0)));
                if (($qinfo['used_bytes'] + $restoreBytes) > $qinfo['quota_bytes']) {
                    return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded: unable to restore item from trash.'];
                }
            }
        }

        if (!is_dir($parentAbs)) {
            @mkdir($parentAbs, 0755, true);
        }

        $destAbs = $parentAbs . '/' . $baseName;
        if (file_exists($destAbs)) {
            $ext = pathinfo($baseName, PATHINFO_EXTENSION);
            $stem = pathinfo($baseName, PATHINFO_FILENAME);
            $suffix = '_restored_' . date('His');
            $destAbs = $parentAbs . '/' . ($ext !== '' && empty($meta['is_dir']) ? "{$stem}{$suffix}.{$ext}" : "{$baseName}{$suffix}");
        }

        if (!@rename($payloadPath, $destAbs)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to restore item from trash.'];
        }

        self::rrmdir($found['dir']);
        $restoredRel = PathValidator::getRelativePath($destAbs, $mediaDir);
        AuditLogger::log($projectRoot, 'trash_restore', $restoredRel, 'ok', ['trash_id' => $trashId]);

        return [
            'success'       => true,
            'status'        => 200,
            'restored_path' => $restoredRel
        ];
    }

    public static function purgeItem(string $projectRoot, string $trashId, ?string $scope = null): array {
        $isAdmin = AuthManager::isAdminLoggedIn();
        $found = self::findTrashEntryDir($projectRoot, $trashId, $scope, $isAdmin);
        if (!$found) {
            return ['success' => false, 'status' => 404, 'error' => 'Trash item not found.'];
        }
        self::rrmdir($found['dir']);
        AuditLogger::log($projectRoot, 'trash_purge', (string)($found['meta']['original_path'] ?? ''), 'ok', ['trash_id' => $trashId]);
        return ['success' => true, 'status' => 200];
    }

    public static function emptyTrash(string $projectRoot, ?string $scope = null): array {
        $scopeKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope ?: self::getCurrentTrashScope());
        $sAbs = self::getTrashRoot($projectRoot) . '/' . $scopeKey;
        $count = 0;
        if (is_dir($sAbs)) {
            foreach (@scandir($sAbs) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess') continue;
                self::rrmdir($sAbs . '/' . $entry);
                $count++;
            }
        }
        AuditLogger::log($projectRoot, 'trash_empty', $scopeKey, 'ok', ['count' => $count]);
        return ['success' => true, 'status' => 200, 'purged' => $count];
    }

    // -------------------------------------------------------------------------
    // CONTENT-ADDRESSED STORE (SHA-256 CAS) & TIME MACHINE VERSIONING (Phase H Lot 3)
    // -------------------------------------------------------------------------

    public static function isValidSha256(string $sha): bool {
        return (bool)preg_match('/^[0-9a-f]{64}$/i', $sha);
    }

    /**
     * Stores a file into the deduplicated SHA-256 Content-Addressed Store (`storage/cas/objects/xx/<sha256>`).
     * Lock-free & idempotent: if an identical blob already exists, zero disk write occurs.
     */
    public static function storeCasBlob(string $projectRoot, string $absFilePath): ?array {
        if (!is_file($absFilePath) || !is_readable($absFilePath) || is_link($absFilePath)) {
            return null;
        }
        $size = (int)@filesize($absFilePath);
        if ($size > self::MAX_VERSION_FILE_BYTES) {
            return null;
        }
        $sha = strtolower((string)@hash_file('sha256', $absFilePath));
        if (!self::isValidSha256($sha)) {
            return null;
        }

        $objectsRoot = self::getCasObjectsRoot($projectRoot);
        $shardDir = $objectsRoot . '/' . substr($sha, 0, 2);
        if (!is_dir($shardDir)) {
            @mkdir($shardDir, 0755, true);
        }
        $blobPath = $shardDir . '/' . $sha;
        $deduplicated = false;
        if (is_file($blobPath) && (int)@filesize($blobPath) === $size) {
            $deduplicated = true;
        } else {
            $tmp = $blobPath . '.tmp.' . bin2hex(random_bytes(4));
            if (!@copy($absFilePath, $tmp)) {
                @unlink($tmp);
                return null;
            }
            @chmod($tmp, 0640);
            if (!@rename($tmp, $blobPath)) {
                // Race with concurrent identical write: if target exists with matching size, treat as deduplicated
                @unlink($tmp);
                if (!is_file($blobPath) || (int)@filesize($blobPath) !== $size) {
                    return null;
                }
                $deduplicated = true;
            }
        }

        return [
            'sha256'       => $sha,
            'size_bytes'   => $size,
            'blob_path'    => $blobPath,
            'deduplicated' => $deduplicated
        ];
    }

    public static function getCasBlobPath(string $projectRoot, string $sha256): ?string {
        $sha = strtolower(trim($sha256));
        if (!self::isValidSha256($sha)) {
            return null;
        }
        $path = self::getCasObjectsRoot($projectRoot) . '/' . substr($sha, 0, 2) . '/' . $sha;
        return is_file($path) ? $path : null;
    }

    private static function resolveVersionPayloadPath(string $projectRoot, string $bucketDir, array $entry): ?string {
        $sha = (string)($entry['sha256'] ?? '');
        if ($sha !== '') {
            $casPath = self::getCasBlobPath($projectRoot, $sha);
            if ($casPath !== null) {
                return $casPath;
            }
        }
        if (!empty($entry['bak_file'])) {
            $legacy = $bucketDir . '/' . basename((string)$entry['bak_file']);
            if (is_file($legacy)) {
                return $legacy;
            }
        }
        return null;
    }

    private static function getVersionBucketDir(string $projectRoot, string $relPath): string {
        $norm = trim(str_replace('\\', '/', $relPath), '/');
        $hash = sha1(strtolower($norm));
        return self::ensureProtectedDir(self::getVersionsRoot($projectRoot) . '/' . $hash);
    }

    /**
     * Snapshots an existing file before overwriting it into the deduplicated SHA-256 CAS,
     * retaining up to MAX_VERSIONS_PER_FILE (30) revisions at minimal disk cost.
     */
    public static function snapshotBeforeOverwrite(
        string $projectRoot,
        string $absFilePath,
        string $relPath,
        ?string $actor = null
    ): ?array {
        if (!is_file($absFilePath) || !is_readable($absFilePath) || is_link($absFilePath)) {
            return null;
        }
        $size = (int)@filesize($absFilePath);
        if ($size > self::MAX_VERSION_FILE_BYTES) {
            return null;
        }

        $bucketDir = self::getVersionBucketDir($projectRoot, $relPath);
        $indexPath = $bucketDir . '/index.json';
        $history = is_file($indexPath) ? (@json_decode((string)@file_get_contents($indexPath), true) ?: []) : [];
        if (!is_array($history)) $history = [];

        $stored = self::storeCasBlob($projectRoot, $absFilePath);
        if ($stored === null) {
            return null;
        }
        $sha256 = $stored['sha256'];

        // Avoid duplicating identical consecutive snapshot
        if (!empty($history) && ($history[0]['sha256'] ?? '') === $sha256) {
            return $history[0];
        }

        $now = time();
        $vid = 'v_' . $now . '_' . bin2hex(random_bytes(3));
        $user = AuthManager::getCurrentUser();
        $actorName = $actor ?: ($user ? (string)$user['username'] : (AuthManager::isAdminLoggedIn() ? 'admin' : 'guest'));
        $entry = [
            'version_id'   => $vid,
            'file_path'    => trim(str_replace('\\', '/', $relPath), '/'),
            'storage'      => 'cas',
            'size_bytes'   => $size,
            'sha256'       => $sha256,
            'deduplicated' => !empty($stored['deduplicated']),
            'actor'        => $actorName,
            'created_at'   => $now
        ];

        array_unshift($history, $entry);
        while (count($history) > self::MAX_VERSIONS_PER_FILE) {
            $old = array_pop($history);
            if (!empty($old['bak_file'])) {
                @unlink($bucketDir . '/' . basename((string)$old['bak_file']));
            }
        }

        @file_put_contents($indexPath, json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $entry;
    }

    public static function listVersions(string $projectRoot, string $relPath): array {
        $norm = trim(str_replace('\\', '/', $relPath), '/');
        if ($norm === '') return [];
        $bucketDir = self::getVersionsRoot($projectRoot) . '/' . sha1(strtolower($norm));
        $indexPath = $bucketDir . '/index.json';
        if (!is_file($indexPath)) return [];
        $history = @json_decode((string)@file_get_contents($indexPath), true);
        if (!is_array($history)) return [];
        return array_values(array_map(function ($v) {
            unset($v['bak_file']);
            if (empty($v['storage'])) $v['storage'] = 'legacy';
            return $v;
        }, $history));
    }

    public static function restoreVersion(string $projectRoot, string $mediaDir, string $relPath, string $versionId): array {
        $norm = trim(str_replace('\\', '/', $relPath), '/');
        $absTarget = PathValidator::sanitizeFile($norm, $mediaDir);
        if (!$absTarget) {
            return ['success' => false, 'status' => 404, 'error' => 'Target file not found.'];
        }
        $bucketDir = self::getVersionsRoot($projectRoot) . '/' . sha1(strtolower($norm));
        $indexPath = $bucketDir . '/index.json';
        if (!is_file($indexPath)) {
            return ['success' => false, 'status' => 404, 'error' => 'No version history found.'];
        }
        $history = @json_decode((string)@file_get_contents($indexPath), true) ?: [];
        $match = null;
        foreach ($history as $v) {
            if (($v['version_id'] ?? '') === $versionId) {
                $match = $v;
                break;
            }
        }
        if (!$match) {
            return ['success' => false, 'status' => 404, 'error' => 'Requested version not found.'];
        }
        $payloadPath = self::resolveVersionPayloadPath($projectRoot, $bucketDir, $match);
        if (!$payloadPath || !is_file($payloadPath)) {
            return ['success' => false, 'status' => 404, 'error' => 'Version backup missing on disk.'];
        }

        // Enforce personal disk quota delta when restoring a larger version inside `users/<username>`
        if (preg_match('#^users/([^/]+)(?:/|$)#i', $norm, $um)) {
            $owner = \Atelier\Kernel\Auth\UserManager::findByUsername($projectRoot, $um[1]);
            if ($owner && (int)($owner['quota_bytes'] ?? 0) > 0) {
                $qinfo = \Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $owner);
                $curSize = is_file($absTarget) ? (int)@filesize($absTarget) : 0;
                $bakSize = (int)@filesize($payloadPath);
                $delta = max(0, $bakSize - $curSize);
                if (($qinfo['used_bytes'] + $delta) > $qinfo['quota_bytes']) {
                    return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded: unable to restore file version.'];
                }
            }
        }

        // Non-destructive: snapshot current state before restoring older revision
        self::snapshotBeforeOverwrite($projectRoot, $absTarget, $norm);
        if (!@copy($payloadPath, $absTarget)) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to restore file version.'];
        }

        AuditLogger::log($projectRoot, 'version_restore', $norm, 'ok', ['version_id' => $versionId]);
        return ['success' => true, 'status' => 200, 'version_id' => $versionId];
    }

    // -------------------------------------------------------------------------
    // NAMED SNAPSHOTS / TAGS (FILE OR ENTIRE DIRECTORY MANIFESTS)
    // -------------------------------------------------------------------------

    /**
     * Creates a named Time Machine snapshot (tag + note) for a single file OR an entire directory tree.
     * Stores a JSON manifest pointing to deduplicated SHA-256 CAS blobs.
     */
    public static function createSnapshot(
        string $projectRoot,
        string $mediaDir,
        string $relPath,
        string $label,
        string $note = '',
        ?string $actor = null
    ): array {
        $norm = trim(str_replace('\\', '/', $relPath), '/');
        if (strpos($norm, '..') !== false || strpos($norm, "\0") !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid target path.'];
        }
        $cleanLabel = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $label)), 0, 80);
        if ($cleanLabel === '') {
            $cleanLabel = 'Snapshot ' . gmdate('Y-m-d H:i');
        }
        $cleanNote = mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $note)), 0, 400);

        $absTarget = $norm === ''
            ? realpath($mediaDir)
            : (PathValidator::sanitizePath($norm, $mediaDir, true) ?: PathValidator::sanitizeFile($norm, $mediaDir));
        if (!$absTarget || (!is_file($absTarget) && !is_dir($absTarget)) || is_link($absTarget)) {
            return ['success' => false, 'status' => 404, 'error' => 'Target file or folder not found.'];
        }

        $isAdmin = AuthManager::isAdminLoggedIn();
        $isDir = is_dir($absTarget);
        $filesMap = [];
        $totalBytes = 0;
        $dedupCount = 0;
        $skippedLarge = 0;

        if (!$isDir) {
            $stored = self::storeCasBlob($projectRoot, $absTarget);
            if (!$stored) {
                return ['success' => false, 'status' => 400, 'error' => 'File could not be snapshotted (unreadable or > 50 MB).'];
            }
            $filesMap[basename($absTarget)] = [
                'sha256'     => $stored['sha256'],
                'size_bytes' => $stored['size_bytes']
            ];
            $totalBytes = $stored['size_bytes'];
            if (!empty($stored['deduplicated'])) $dedupCount++;
        } else {
            $baseReal = rtrim(str_replace('\\', '/', (string)realpath($absTarget)), '/');
            $dirIter = new \RecursiveDirectoryIterator($baseReal, \FilesystemIterator::SKIP_DOTS);
            $filter = new \RecursiveCallbackFilterIterator($dirIter, function (\SplFileInfo $cur) use ($isAdmin, $norm, $mediaDir): bool {
                if ($cur->isLink()) return false;
                $bn = $cur->getFilename();
                if ($bn === '' || $bn[0] === '.') return false;
                if ($cur->isDir() && !$isAdmin) {
                    $p = $cur->getPathname();
                    // Security (AUD-2026-08): Respect implicit `private/` dirs + `.private`/`.password` via DotfileManager
                    if (strcasecmp($bn, 'private') === 0 || !DotfileManager::isDirAccessible($p, $mediaDir)) return false;
                    if ($norm === '' && strcasecmp($bn, 'users') === 0) return false;
                }
                return true;
            });
            $iter = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY);
            foreach ($iter as $fi) {
                if (!$fi->isFile() || $fi->isLink()) continue;
                if (count($filesMap) >= self::MAX_SNAPSHOT_FILES) {
                    break;
                }
                $abs = str_replace('\\', '/', $fi->getPathname());
                $subRel = ltrim(substr($abs, strlen($baseReal)), '/');
                if ($subRel === '' || strpos($subRel, '..') !== false) continue;
                $sz = (int)$fi->getSize();
                if ($sz > self::MAX_VERSION_FILE_BYTES) {
                    $skippedLarge++;
                    continue;
                }
                $stored = self::storeCasBlob($projectRoot, $abs);
                if (!$stored) continue;
                $filesMap[$subRel] = [
                    'sha256'     => $stored['sha256'],
                    'size_bytes' => $stored['size_bytes']
                ];
                $totalBytes += $stored['size_bytes'];
                if (!empty($stored['deduplicated'])) $dedupCount++;
            }
        }

        $now = time();
        $snapId = 'snap_' . gmdate('Ymd_His', $now) . '_' . bin2hex(random_bytes(4));
        $user = AuthManager::getCurrentUser();
        $actorName = $actor ?: ($user ? (string)$user['username'] : ($isAdmin ? 'admin' : 'guest'));
        $manifest = [
            'snapshot_id'        => $snapId,
            'label'              => $cleanLabel,
            'note'               => $cleanNote,
            'target_type'        => $isDir ? 'dir' : 'file',
            'target_path'        => $norm,
            'actor'              => $actorName,
            'created_at'         => $now,
            'file_count'         => count($filesMap),
            'total_bytes'        => $totalBytes,
            'deduplicated_files' => $dedupCount,
            'skipped_large'      => $skippedLarge,
            'files'              => $filesMap
        ];

        $snapsRoot = self::getSnapshotsRoot($projectRoot);
        $snapFile = $snapsRoot . '/' . $snapId . '.json';
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || @file_put_contents($snapFile, $json . "\n", LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to persist snapshot manifest.'];
        }
        @chmod($snapFile, 0640);

        // Enforce per-target retention ceiling
        $existingForTarget = self::listSnapshots($projectRoot, $norm, true);
        if (count($existingForTarget) > self::MAX_SNAPSHOTS_PER_TARGET) {
            $toPrune = array_slice($existingForTarget, self::MAX_SNAPSHOTS_PER_TARGET);
            foreach ($toPrune as $oldSnap) {
                $oldId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($oldSnap['snapshot_id'] ?? ''));
                if ($oldId !== '') @unlink($snapsRoot . '/' . $oldId . '.json');
            }
        }

        AuditLogger::log($projectRoot, 'snapshot_create', $norm === '' ? '/' : $norm, 'ok', [
            'snapshot_id' => $snapId,
            'label'       => $cleanLabel,
            'file_count'  => count($filesMap)
        ]);

        return ['success' => true, 'status' => 200, 'snapshot' => self::summarizeSnapshot($manifest)];
    }

    public static function getSnapshot(string $projectRoot, string $snapshotId): ?array {
        $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($snapshotId));
        if ($cleanId === '') return null;
        $path = self::getSnapshotsRoot($projectRoot) . '/' . $cleanId . '.json';
        if (!is_file($path)) return null;
        $decoded = @json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Lists named snapshots for a specific file/folder (or all snapshots when `$relPath === null`).
     */
    public static function listSnapshots(string $projectRoot, ?string $relPath = null, bool $exactOnly = true): array {
        $snapsRoot = self::getSnapshotsRoot($projectRoot);
        $normFilter = $relPath !== null ? trim(str_replace('\\', '/', $relPath), '/') : null;
        $out = [];
        foreach (@scandir($snapsRoot) ?: [] as $f) {
            if ($f === '.' || $f === '..' || substr($f, -5) !== '.json') continue;
            $dec = @json_decode((string)@file_get_contents($snapsRoot . '/' . $f), true);
            if (!is_array($dec) || empty($dec['snapshot_id'])) continue;
            $tp = trim(str_replace('\\', '/', (string)($dec['target_path'] ?? '')), '/');
            if ($normFilter !== null) {
                if ($exactOnly) {
                    if (strtolower($tp) !== strtolower($normFilter)) continue;
                } else {
                    if (strtolower($tp) !== strtolower($normFilter) && stripos($normFilter, $tp . '/') !== 0) continue;
                }
            }
            $out[] = self::summarizeSnapshot($dec);
        }
        usort($out, function ($a, $b) {
            $tCmp = ((int)($b['created_at'] ?? 0)) <=> ((int)($a['created_at'] ?? 0));
            return $tCmp !== 0 ? $tCmp : strcmp((string)($b['snapshot_id'] ?? ''), (string)($a['snapshot_id'] ?? ''));
        });
        return $out;
    }

    private static function summarizeSnapshot(array $manifest): array {
        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        return [
            'snapshot_id'        => (string)($manifest['snapshot_id'] ?? ''),
            'label'              => (string)($manifest['label'] ?? ''),
            'note'               => (string)($manifest['note'] ?? ''),
            'target_type'        => (string)($manifest['target_type'] ?? 'file'),
            'target_path'        => (string)($manifest['target_path'] ?? ''),
            'actor'              => (string)($manifest['actor'] ?? ''),
            'created_at'         => (int)($manifest['created_at'] ?? 0),
            'file_count'         => (int)($manifest['file_count'] ?? count($files)),
            'total_bytes'        => (int)($manifest['total_bytes'] ?? 0),
            'deduplicated_files' => (int)($manifest['deduplicated_files'] ?? 0),
            'sample_files'       => array_slice(array_keys($files), 0, 20)
        ];
    }

    /**
     * Restores a named file or directory snapshot from CAS blobs (non-destructive: snapshots overwritten files first).
     */
    public static function restoreSnapshot(string $projectRoot, string $mediaDir, string $snapshotId): array {
        $manifest = self::getSnapshot($projectRoot, $snapshotId);
        if (!$manifest) {
            return ['success' => false, 'status' => 404, 'error' => 'Snapshot not found.'];
        }
        $targetPath = trim(str_replace('\\', '/', (string)($manifest['target_path'] ?? '')), '/');
        $targetType = (string)($manifest['target_type'] ?? 'file');
        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        if (empty($files)) {
            return ['success' => false, 'status' => 400, 'error' => 'Snapshot contains no files to restore.'];
        }

        // Enforce personal disk quota delta before restoring inside `users/<username>`
        if (preg_match('#^users/([^/]+)(?:/|$)#i', $targetPath, $um)) {
            $owner = \Atelier\Kernel\Auth\UserManager::findByUsername($projectRoot, $um[1]);
            if ($owner && (int)($owner['quota_bytes'] ?? 0) > 0) {
                $qinfo = \Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $owner);
                $neededBytes = (int)($manifest['total_bytes'] ?? 0);
                if (($qinfo['used_bytes'] + $neededBytes) > $qinfo['quota_bytes']) {
                    return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded: unable to restore snapshot.'];
                }
            }
        }

        $isUsersTarget = (strcasecmp($targetPath, 'users') === 0 || stripos($targetPath, 'users/') === 0);
        $realMedia = rtrim(str_replace('\\', '/', (string)realpath($mediaDir)), '/');
        $realUsersRoot = rtrim(str_replace('\\', '/', (string)(realpath(PathValidator::getUsersRoot($mediaDir)) ?: PathValidator::getUsersRoot($mediaDir))), '/');
        $guardRoot = $isUsersTarget ? $realUsersRoot : $realMedia;
        if ($guardRoot === '') {
            return ['success' => false, 'status' => 500, 'error' => 'Media directory unavailable.'];
        }
        $isAdmin = AuthManager::isAdminLoggedIn();

        $restoredCount = 0;
        $missingBlobs = 0;

        foreach ($files as $subRel => $meta) {
            $cleanSub = trim(str_replace('\\', '/', (string)$subRel), '/');
            if ($cleanSub === '' || strpos($cleanSub, '..') !== false || strpos($cleanSub, "\0") !== false) {
                continue;
            }
            // Reject any intermediate dot-directory segment
            $hasDotSeg = false;
            foreach (explode('/', $cleanSub) as $_seg) {
                if ($_seg === '' || $_seg[0] === '.') {
                    $hasDotSeg = true;
                    break;
                }
            }
            if ($hasDotSeg) {
                continue;
            }
            $bn = basename($cleanSub);
            $ext = strtolower((string)pathinfo($bn, PATHINFO_EXTENSION));
            if ($bn === '' || $bn[0] === '.' || \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension($bn) || ($ext !== '' && \Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension($ext))) {
                continue;
            }

            $sha = (string)($meta['sha256'] ?? '');
            $blobPath = self::getCasBlobPath($projectRoot, $sha);
            if ($blobPath === null) {
                $missingBlobs++;
                continue;
            }

            $destRel = ($targetType === 'file')
                ? $targetPath
                : ($targetPath !== '' ? ($targetPath . '/' . $cleanSub) : $cleanSub);
            if ($destRel === '' || strpos($destRel, '..') !== false) continue;

            // Security (AUD-2026-32): Route `users/...` into isolated storage/users/ root (with legacy fallback via PathValidator)
            $vt = PathValidator::resolveVirtualTarget($destRel, $mediaDir);
            if ($vt === null) {
                continue;
            }
            $destAbs = $vt['abs'];
            $entryRoot = $vt['sandbox'];
            $parentDir = dirname($destAbs);
            if (!is_dir($parentDir)) {
                @mkdir($parentDir, 0755, true);
            }
            $realParent = rtrim(str_replace('\\', '/', (string)realpath($parentDir)), '/');
            if ($realParent === '' || ($realParent !== $entryRoot && strpos($realParent, $entryRoot . '/') !== 0)) {
                continue;
            }
            // Security (AUD-2026-08 & AUD-2026-33): Never overwrite restricted subdirs or follow symlinks
            if (!$isAdmin && !DotfileManager::isDirAccessible($realParent, $mediaDir)) {
                continue;
            }
            if (is_link($destAbs)) {
                continue;
            }

            if (is_file($destAbs)) {
                self::snapshotBeforeOverwrite($projectRoot, $destAbs, $destRel);
            }
            if (@copy($blobPath, $destAbs)) {
                @chmod($destAbs, 0644);
                FileIndexManager::upsertFile($projectRoot, $mediaDir, $destAbs);
                $restoredCount++;
            }
        }

        if ($restoredCount === 0 && $missingBlobs > 0) {
            return ['success' => false, 'status' => 404, 'error' => 'Snapshot CAS blobs missing on disk.'];
        }

        AuditLogger::log($projectRoot, 'snapshot_restore', $targetPath === '' ? '/' : $targetPath, 'ok', [
            'snapshot_id'    => $snapshotId,
            'restored_files' => $restoredCount
        ]);

        return [
            'success'        => true,
            'status'         => 200,
            'snapshot_id'    => $snapshotId,
            'target_path'    => $targetPath,
            'restored_files' => $restoredCount,
            'missing_blobs'  => $missingBlobs
        ];
    }

    public static function deleteSnapshot(string $projectRoot, string $snapshotId): array {
        $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($snapshotId));
        if ($cleanId === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid snapshot ID.'];
        }
        $path = self::getSnapshotsRoot($projectRoot) . '/' . $cleanId . '.json';
        if (!is_file($path)) {
            return ['success' => false, 'status' => 404, 'error' => 'Snapshot not found.'];
        }
        @unlink($path);
        AuditLogger::log($projectRoot, 'snapshot_delete', $cleanId, 'ok');
        return ['success' => true, 'status' => 200, 'deleted_id' => $cleanId];
    }

    // -------------------------------------------------------------------------
    // VISUAL DIFF READER (TEXT LINE DIFF & BEFORE/AFTER IMAGE COMPARATOR)
    // -------------------------------------------------------------------------

    /**
     * Returns old & current payloads for visual diffing in Explorer (text/code or raster image).
     */
    public static function readVersionForDiff(
        string $projectRoot,
        string $mediaDir,
        string $relPath,
        string $versionId = '',
        string $snapshotId = ''
    ): array {
        $norm = trim(str_replace('\\', '/', $relPath), '/');
        $absTarget = PathValidator::sanitizeFile($norm, $mediaDir);
        if (!$absTarget || !is_file($absTarget)) {
            return ['success' => false, 'status' => 404, 'error' => 'Current file not found.'];
        }

        $oldPath = null;
        $oldMeta = [];
        if ($versionId !== '') {
            $bucketDir = self::getVersionsRoot($projectRoot) . '/' . sha1(strtolower($norm));
            $indexPath = $bucketDir . '/index.json';
            $history = is_file($indexPath) ? (@json_decode((string)@file_get_contents($indexPath), true) ?: []) : [];
            foreach ($history as $v) {
                if (($v['version_id'] ?? '') === $versionId) {
                    $oldPath = self::resolveVersionPayloadPath($projectRoot, $bucketDir, $v);
                    $oldMeta = [
                        'version_id' => $versionId,
                        'created_at' => (int)($v['created_at'] ?? 0),
                        'actor'      => (string)($v['actor'] ?? ''),
                        'sha256'     => (string)($v['sha256'] ?? ''),
                        'size_bytes' => (int)($v['size_bytes'] ?? 0)
                    ];
                    break;
                }
            }
        } elseif ($snapshotId !== '') {
            $snap = self::getSnapshot($projectRoot, $snapshotId);
            if ($snap && is_array($snap['files'] ?? null)) {
                $tp = trim(str_replace('\\', '/', (string)($snap['target_path'] ?? '')), '/');
                $snapType = (string)($snap['target_type'] ?? 'file');
                // Security (AUD-2026-08): Strictly bind requested file `$norm` to snapshot's `target_path` (anti-IDOR)
                $lookupKey = null;
                if ($snapType === 'file') {
                    if ($tp !== '' && strcasecmp($tp, $norm) === 0) {
                        $lookupKey = basename($norm);
                    }
                } else {
                    if ($tp === '') {
                        $lookupKey = $norm;
                    } elseif (stripos($norm, $tp . '/') === 0) {
                        $lookupKey = substr($norm, strlen($tp) + 1);
                    }
                }
                $fMeta = ($lookupKey !== null) ? ($snap['files'][$lookupKey] ?? null) : null;
                if (is_array($fMeta) && !empty($fMeta['sha256'])) {
                    $oldPath = self::getCasBlobPath($projectRoot, (string)$fMeta['sha256']);
                    $oldMeta = [
                        'snapshot_id' => $snapshotId,
                        'label'       => (string)($snap['label'] ?? ''),
                        'created_at'  => (int)($snap['created_at'] ?? 0),
                        'actor'       => (string)($snap['actor'] ?? ''),
                        'sha256'      => (string)$fMeta['sha256'],
                        'size_bytes'  => (int)($fMeta['size_bytes'] ?? 0)
                    ];
                }
            }
        }

        if (!$oldPath || !is_file($oldPath)) {
            return ['success' => false, 'status' => 404, 'error' => 'Requested historical revision not found.'];
        }

        $ext = strtolower((string)pathinfo($absTarget, PATHINFO_EXTENSION));
        $curSize = (int)@filesize($absTarget);
        $oldSize = (int)@filesize($oldPath);
        $curSha = strtolower((string)@hash_file('sha256', $absTarget));

        if (in_array($ext, self::TEXT_DIFF_EXTS, true)) {
            $fpOld = @fopen($oldPath, 'rb');
            $oldText = $fpOld ? (string)@fread($fpOld, self::MAX_DIFF_TEXT_BYTES) : '';
            if ($fpOld) fclose($fpOld);

            $fpNew = @fopen($absTarget, 'rb');
            $newText = $fpNew ? (string)@fread($fpNew, self::MAX_DIFF_TEXT_BYTES) : '';
            if ($fpNew) fclose($fpNew);

            return [
                'success'       => true,
                'status'        => 200,
                'mode'          => 'text',
                'file_path'     => $norm,
                'filename'      => basename($absTarget),
                'identical'     => ($curSha !== '' && $curSha === strtolower((string)($oldMeta['sha256'] ?? ''))),
                'truncated'     => ($oldSize > self::MAX_DIFF_TEXT_BYTES || $curSize > self::MAX_DIFF_TEXT_BYTES),
                'old_meta'      => $oldMeta,
                'current_meta'  => ['size_bytes' => $curSize, 'sha256' => $curSha],
                'old_text'      => $oldText,
                'current_text'  => $newText
            ];
        }

        if (isset(self::IMAGE_DIFF_MIMES[$ext])) {
            $mime = self::IMAGE_DIFF_MIMES[$ext];
            if ($oldSize > self::MAX_DIFF_IMAGE_BYTES || $curSize > self::MAX_DIFF_IMAGE_BYTES) {
                return [
                    'success'      => true,
                    'status'       => 200,
                    'mode'         => 'binary',
                    'file_path'    => $norm,
                    'filename'     => basename($absTarget),
                    'identical'    => ($curSha !== '' && $curSha === strtolower((string)($oldMeta['sha256'] ?? ''))),
                    'old_meta'     => $oldMeta,
                    'current_meta' => ['size_bytes' => $curSize, 'sha256' => $curSha],
                    'reason'       => 'Image exceeds 4 MB inline comparator limit.'
                ];
            }
            $oldRaw = @file_get_contents($oldPath);
            $newRaw = @file_get_contents($absTarget);
            return [
                'success'          => true,
                'status'           => 200,
                'mode'             => 'image',
                'mime'             => $mime,
                'file_path'        => $norm,
                'filename'         => basename($absTarget),
                'identical'        => ($curSha !== '' && $curSha === strtolower((string)($oldMeta['sha256'] ?? ''))),
                'old_meta'         => $oldMeta,
                'current_meta'     => ['size_bytes' => $curSize, 'sha256' => $curSha],
                'old_data_url'     => 'data:' . $mime . ';base64,' . base64_encode((string)$oldRaw),
                'current_data_url' => 'data:' . $mime . ';base64,' . base64_encode((string)$newRaw)
            ];
        }

        return [
            'success'      => true,
            'status'       => 200,
            'mode'         => 'binary',
            'file_path'    => $norm,
            'filename'     => basename($absTarget),
            'identical'    => ($curSha !== '' && $curSha === strtolower((string)($oldMeta['sha256'] ?? ''))),
            'old_meta'     => $oldMeta,
            'current_meta' => ['size_bytes' => $curSize, 'sha256' => $curSha]
        ];
    }

    // -------------------------------------------------------------------------
    // CAS DEDUPLICATION STATS & GARBAGE COLLECTION
    // -------------------------------------------------------------------------

    private static function collectReferencedCasHashes(string $projectRoot): array {
        $refs = []; // sha256 => ['count' => int, 'logical_bytes' => int]
        $addRef = function (string $sha, int $size) use (&$refs): void {
            $clean = strtolower(trim($sha));
            if (!self::isValidSha256($clean)) return;
            if (!isset($refs[$clean])) {
                $refs[$clean] = ['count' => 0, 'logical_bytes' => 0];
            }
            $refs[$clean]['count']++;
            $refs[$clean]['logical_bytes'] += max(0, $size);
        };

        // 1. Scan all file version buckets
        $verRoot = self::getVersionsRoot($projectRoot);
        foreach (@scandir($verRoot) ?: [] as $bucket) {
            if ($bucket === '.' || $bucket === '..' || $bucket === '.htaccess') continue;
            $idx = $verRoot . '/' . $bucket . '/index.json';
            if (!is_file($idx)) continue;
            $hist = @json_decode((string)@file_get_contents($idx), true);
            if (!is_array($hist)) continue;
            foreach ($hist as $v) {
                if (is_array($v) && !empty($v['sha256'])) {
                    $addRef((string)$v['sha256'], (int)($v['size_bytes'] ?? 0));
                }
            }
        }

        // 2. Scan all snapshot manifests
        $snapsRoot = self::getSnapshotsRoot($projectRoot);
        foreach (@scandir($snapsRoot) ?: [] as $f) {
            if ($f === '.' || $f === '..' || substr($f, -5) !== '.json') continue;
            $snap = @json_decode((string)@file_get_contents($snapsRoot . '/' . $f), true);
            if (!is_array($snap) || !is_array($snap['files'] ?? null)) continue;
            foreach ($snap['files'] as $meta) {
                if (is_array($meta) && !empty($meta['sha256'])) {
                    $addRef((string)$meta['sha256'], (int)($meta['size_bytes'] ?? 0));
                }
            }
        }

        return $refs;
    }

    public static function getCasStats(string $projectRoot): array {
        $refs = self::collectReferencedCasHashes($projectRoot);
        $objectsRoot = self::getCasObjectsRoot($projectRoot);
        $uniqueBlobs = 0;
        $physicalBytes = 0;
        $orphanBlobs = 0;

        foreach (@scandir($objectsRoot) ?: [] as $shard) {
            if ($shard === '.' || $shard === '..' || $shard === '.htaccess') continue;
            $shardAbs = $objectsRoot . '/' . $shard;
            if (!is_dir($shardAbs)) continue;
            foreach (@scandir($shardAbs) ?: [] as $obj) {
                if ($obj === '.' || $obj === '..') continue;
                $objAbs = $shardAbs . '/' . $obj;
                if (!is_file($objAbs) || !self::isValidSha256($obj)) continue;
                $uniqueBlobs++;
                $physicalBytes += (int)@filesize($objAbs);
                if (!isset($refs[strtolower($obj)])) {
                    $orphanBlobs++;
                }
            }
        }

        $totalRefs = 0;
        $logicalBytes = 0;
        foreach ($refs as $r) {
            $totalRefs += $r['count'];
            $logicalBytes += $r['logical_bytes'];
        }

        return [
            'unique_blobs'   => $uniqueBlobs,
            'total_refs'     => $totalRefs,
            'orphan_blobs'   => $orphanBlobs,
            'physical_bytes' => $physicalBytes,
            'logical_bytes'  => $logicalBytes,
            'saved_bytes'    => max(0, $logicalBytes - $physicalBytes)
        ];
    }

    /**
     * Garbage-collects unreferenced SHA-256 CAS blobs (safe: keeps every hash referenced by any version or snapshot).
     */
    public static function gcUnreferencedCasBlobs(string $projectRoot): array {
        $refs = self::collectReferencedCasHashes($projectRoot);
        $objectsRoot = self::getCasObjectsRoot($projectRoot);
        $checked = 0;
        $removed = 0;
        $freedBytes = 0;

        foreach (@scandir($objectsRoot) ?: [] as $shard) {
            if ($shard === '.' || $shard === '..' || $shard === '.htaccess') continue;
            $shardAbs = $objectsRoot . '/' . $shard;
            if (!is_dir($shardAbs)) continue;
            foreach (@scandir($shardAbs) ?: [] as $obj) {
                if ($obj === '.' || $obj === '..') continue;
                $objAbs = $shardAbs . '/' . $obj;
                if (!is_file($objAbs) || !self::isValidSha256($obj)) continue;
                $checked++;
                if (!isset($refs[strtolower($obj)])) {
                    $sz = (int)@filesize($objAbs);
                    if (@unlink($objAbs)) {
                        $removed++;
                        $freedBytes += $sz;
                    }
                }
            }
        }

        AuditLogger::log($projectRoot, 'cas_gc', 'storage/cas', 'ok', [
            'checked'     => $checked,
            'removed'     => $removed,
            'freed_bytes' => $freedBytes
        ]);

        return [
            'success'     => true,
            'checked'     => $checked,
            'removed'     => $removed,
            'kept'        => $checked - $removed,
            'freed_bytes' => $freedBytes
        ];
    }
}
