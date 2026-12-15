<?php
/**
 * Atelier by GallusTech - Automated Instance Backup & Snapshot Service (Phase C)
 *
 * Creates admin-only ZIP backups inside `storage/backups/` (protected by `.htaccess` Deny from all)
 * containing:
 *   - Relational database (`storage/atelier.sqlite` or `storage/atelier_db/*.json`)
 *   - Core JSON settings (`storage/*.json`, `config/*.json`)
 *   - Integrity manifest (`backup_manifest.json` with SHA-256 checksums)
 *   - Optionally user & media storage (`include_media = true`, excluding `.thumbnails/` & `backups/`)
 */

namespace Atelier\Kernel\Backup;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Storage\CredentialVault;

class InstanceBackupService {

    private const MANIFEST_HMAC_PURPOSE = 'instance_backup_manifest';

    /**
     * Computes canonical HMAC-SHA-384 over the backup manifest metadata & file checksum list (SEC-2026-M14).
     *
     * @param array<string, mixed> $manifest
     */
    private static function computeManifestSignature(array $manifest, string $hmacKey): string {
        $canonical = [
            'format'        => (string)($manifest['format'] ?? ''),
            'created_at'    => (string)($manifest['created_at'] ?? ''),
            'include_media' => !empty($manifest['include_media']),
            'files_count'   => (int)($manifest['files_count'] ?? 0),
            'files'         => is_array($manifest['files'] ?? null) ? $manifest['files'] : []
        ];
        return hash_hmac('sha384', (string)json_encode($canonical, JSON_UNESCAPED_SLASHES), $hmacKey);
    }

    public static function getBackupsDir(string $projectRoot): string {
        $dir = ConfigStore::getStorageDir($projectRoot) . '/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Deny from all\n", LOCK_EX);
        }
        return $dir;
    }

    /**
     * Generates a timestamped backup ZIP snapshot of the Atelier instance.
     */
    public static function createBackup(string $projectRoot, bool $includeMedia = false, string $label = ''): array {
        if (!class_exists('\ZipArchive')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP ZipArchive extension is required for instance backups.'];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $storageDir = ConfigStore::getStorageDir($root);
        $backupsDir = self::getBackupsDir($root);

        $safeLabel = preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim($label));
        $safeLabel = trim((string)preg_replace('/-+/', '-', $safeLabel), '-');
        $stamp = gmdate('Ymd_His');
        $suffix = $safeLabel !== '' ? ('_' . substr($safeLabel, 0, 24)) : '';
        $filename = "atelier_backup_{$stamp}{$suffix}_" . bin2hex(random_bytes(3)) . '.zip';
        $zipPath = $backupsDir . '/' . $filename;

        $zip = new \ZipArchive();
        $oldMask = @umask(0077);
        $opened = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        @umask($oldMask);
        if ($opened !== true) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to create backup archive.'];
        }

        $fileCount = 0;
        $manifestEntries = [];

        $addFile = function (string $absPath, string $arcPath) use ($zip, &$fileCount, &$manifestEntries): void {
            if (!is_file($absPath) || !is_readable($absPath)) return;
            $zip->addFile($absPath, $arcPath);
            $fileCount++;
            $manifestEntries[] = [
                'path'   => $arcPath,
                'size'   => (int)@filesize($absPath),
                'sha256' => @hash_file('sha256', $absPath) ?: ''
            ];
        };

        // 1. SQLite database (transactional WAL-safe snapshot via VACUUM INTO, SEC-AUD-26) or JSON store
        $sqlitePath = $storageDir . '/atelier.sqlite';
        $sqliteSnapPath = null;
        if (is_file($sqlitePath)) {
            $addedSnap = false;
            if (class_exists('PDO') && in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                $candidateSnap = $backupsDir . '/.sqlite_snap_' . bin2hex(random_bytes(6)) . '.sqlite';
                try {
                    $pdo = new \PDO('sqlite:' . $sqlitePath);
                    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                    $quoted = str_replace("'", "''", $candidateSnap);
                    $pdo->exec("VACUUM INTO '{$quoted}'");
                    $pdo = null;
                    if (is_file($candidateSnap) && filesize($candidateSnap) > 0) {
                        $sqliteSnapPath = $candidateSnap;
                        $addFile($candidateSnap, 'storage/atelier.sqlite');
                        $addedSnap = true;
                    }
                } catch (\Throwable $e) {
                    if (file_exists($candidateSnap)) @unlink($candidateSnap);
                }
            }
            if (!$addedSnap) {
                $addFile($sqlitePath, 'storage/atelier.sqlite');
            }
        }
        $jsonDbDir = $storageDir . '/atelier_db';
        if (is_dir($jsonDbDir)) {
            foreach ((@scandir($jsonDbDir) ?: []) as $f) {
                if ($f[0] === '.' || substr($f, -5) !== '.json') continue;
                $addFile($jsonDbDir . '/' . $f, 'storage/atelier_db/' . $f);
            }
        }

        // 2. Top-level JSON configuration files in storage/ and config/
        foreach ([$storageDir => 'storage', $root . '/config' => 'config'] as $dir => $prefix) {
            if (!is_dir($dir)) continue;
            foreach ((@scandir($dir) ?: []) as $f) {
                if ($f[0] === '.' || substr($f, -5) !== '.json') continue;
                $addFile($dir . '/' . $f, $prefix . '/' . $f);
            }
        }

        // 3. Optional media & user homes (skipping cache/thumbnails/backups/chunks/exports)
        if ($includeMedia) {
            $skipDirs = ['.thumbnails', 'backups', 'chunks', 'exports', 'session', 'trash', 'versions'];
            foreach (['media', 'users'] as $sub) {
                $subDir = $storageDir . '/' . $sub;
                if (!is_dir($subDir)) continue;
                self::addDirectoryRecursive($subDir, 'storage/' . $sub, $skipDirs, $addFile);
            }
        }

        $manifest = [
            'format'        => 'atelier-instance-backup-v1',
            'created_at'    => gmdate('c'),
            'php_version'   => PHP_VERSION,
            'include_media' => $includeMedia,
            'files_count'   => $fileCount,
            'files'         => $manifestEntries
        ];
        // SEC-2026-M14: Sign manifest with HMAC-SHA-384 derived from CredentialVault purpose key
        $hmacKid = CredentialVault::getActiveKeyId($root);
        $hmacKey = CredentialVault::derivePurposeKey($root, self::MANIFEST_HMAC_PURPOSE, $hmacKid);
        $manifest['hmac_kid'] = $hmacKid;
        $manifest['hmac_sha384'] = self::computeManifestSignature($manifest, $hmacKey);
        $zip->addFromString('backup_manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->close();
        @chmod($zipPath, 0600);
        if ($sqliteSnapPath !== null && file_exists($sqliteSnapPath)) {
            @unlink($sqliteSnapPath);
        }

        $size = is_file($zipPath) ? (int)@filesize($zipPath) : 0;
        $sha = is_file($zipPath) ? (@hash_file('sha256', $zipPath) ?: '') : '';

        AuditLogger::log($root, 'instance_backup_create', 'storage/backups/' . $filename, 'ok', [
            'size_bytes'    => $size,
            'files_count'   => $fileCount,
            'include_media' => $includeMedia
        ]);

        return [
            'success' => true,
            'status'  => 200,
            'backup'  => [
                'filename'      => $filename,
                'size_bytes'    => $size,
                'sha256'        => $sha,
                'files_count'   => $fileCount,
                'include_media' => $includeMedia,
                'created_at'    => time()
            ]
        ];
    }

    /**
     * Lists existing instance backup ZIPs inside `storage/backups/`.
     */
    public static function listBackups(string $projectRoot): array {
        $dir = self::getBackupsDir($projectRoot);
        $files = @scandir($dir) ?: [];
        $list = [];
        foreach ($files as $f) {
            if ($f[0] === '.' || substr(strtolower($f), -4) !== '.zip') continue;
            $abs = $dir . '/' . $f;
            if (!is_file($abs)) continue;
            $list[] = [
                'filename'   => $f,
                'size_bytes' => (int)@filesize($abs),
                'created_at' => (int)@filemtime($abs)
            ];
        }
        usort($list, function ($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });
        return $list;
    }

    public static function resolveBackupFile(string $projectRoot, string $filename): ?string {
        $clean = basename(trim($filename));
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9._-]+\.zip$/', $clean)) {
            return null;
        }
        $dir = realpath(self::getBackupsDir($projectRoot));
        if (!$dir) return null;
        $abs = realpath($dir . '/' . $clean);
        if (!$abs || !is_file($abs)) return null;
        $normDir = rtrim(str_replace('\\', '/', $dir), '/');
        $normAbs = str_replace('\\', '/', $abs);
        if (strpos($normAbs, $normDir . '/') !== 0) {
            return null;
        }
        return $abs;
    }

    public static function deleteBackup(string $projectRoot, string $filename): array {
        $abs = self::resolveBackupFile($projectRoot, $filename);
        if ($abs === null) {
            return ['success' => false, 'status' => 404, 'error' => 'Backup archive not found.'];
        }
        if (!@unlink($abs)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to delete backup archive.'];
        }
        AuditLogger::log($projectRoot, 'instance_backup_delete', 'storage/backups/' . basename($abs), 'ok');
        return ['success' => true, 'status' => 200];
    }

    /**
     * Safely restores database and core JSON configuration files from a verified backup archive.
     * Enforces SHA-256 manifest verification, strict path allowlisting, and anti-Zip-Slip checks.
     */
    public static function restoreBackup(string $projectRoot, string $filename, bool $createSafetyBackup = false): array {
        if (!class_exists('\ZipArchive')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP ZipArchive extension is required for restore.'];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $abs = self::resolveBackupFile($root, $filename);
        if ($abs === null) {
            return ['success' => false, 'status' => 404, 'error' => 'Backup archive not found.'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($abs) !== true) {
            return ['success' => false, 'status' => 400, 'error' => 'Unable to open backup archive.'];
        }

        $manifestRaw = $zip->getFromName('backup_manifest.json');
        $manifest = is_string($manifestRaw) ? @json_decode($manifestRaw, true) : null;
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== 'atelier-instance-backup-v1' || !is_array($manifest['files'] ?? null)) {
            $zip->close();
            return ['success' => false, 'status' => 400, 'error' => 'Invalid or missing backup_manifest.json.'];
        }

        // SEC-2026-M14: Verify HMAC-SHA-384 integrity signature on backup_manifest.json (fail-closed)
        $manifestHmac = strtolower(trim((string)($manifest['hmac_sha384'] ?? '')));
        if (!preg_match('/^[a-f0-9]{96}$/', $manifestHmac)) {
            $zip->close();
            return ['success' => false, 'status' => 400, 'error' => 'Backup manifest is missing a valid HMAC-SHA-384 signature.'];
        }
        $hmacVerified = false;
        foreach (CredentialVault::deriveAllPurposeKeys($root, self::MANIFEST_HMAC_PURPOSE) as $candKey) {
            if (hash_equals(self::computeManifestSignature($manifest, $candKey), $manifestHmac)) {
                $hmacVerified = true;
                break;
            }
        }
        if (!$hmacVerified) {
            $zip->close();
            AuditLogger::log($root, 'instance_backup_restore_rejected', 'storage/backups/' . basename($abs), 'blocked', ['reason' => 'hmac_mismatch']);
            return ['success' => false, 'status' => 400, 'error' => 'Backup manifest HMAC-SHA-384 verification failed (tampered or foreign archive).'];
        }

        $expectedHashes = [];
        foreach ($manifest['files'] as $entry) {
            if (!is_array($entry) || empty($entry['path'])) continue;
            $p = ltrim(str_replace('\\', '/', (string)$entry['path']), '/');
            $expectedHashes[$p] = strtolower(trim((string)($entry['sha256'] ?? '')));
        }

        // Strict allowlist of restorable system state paths (never overwrites PHP code, dotfiles like .vault_keyring.json, or arbitrary files)
        $isAllowedTarget = static function (string $rel): bool {
            if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
                return false;
            }
            $bn = basename($rel);
            // SEC-2026-M14: Explicitly forbid ALL dotfiles (prevents overwriting .vault_keyring.json / .vault_master.key / .htaccess)
            if ($bn === '' || $bn[0] === '.') {
                return false;
            }
            if ($rel === 'storage/atelier.sqlite') {
                return true;
            }
            if (preg_match('#^storage/atelier_db/[a-zA-Z0-9_][a-zA-Z0-9_.-]*\.json$#', $rel)) {
                return true;
            }
            if (preg_match('#^(?:storage|config)/[a-zA-Z0-9_][a-zA-Z0-9_.-]*\.json$#', $rel)) {
                return true;
            }
            return false;
        };

        // Pre-validate every candidate entry and verify SHA-256 before writing anything to disk
        $toRestore = [];
        $totalRestoreBytes = 0;
        $maxRestoreBytes = 256 * 1024 * 1024;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat) || empty($stat['name'])) continue;
            $rawName = str_replace('\\', '/', (string)$stat['name']);
            if ($rawName === 'backup_manifest.json' || substr($rawName, -1) === '/') {
                continue;
            }
            if (strpos($rawName, '..') !== false || $rawName[0] === '/') {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => 'Backup archive contains unsafe entry path.'];
            }
            // Reject symlinks stored in ZIP external attributes
            $extAttr = (int)($stat['external_attributes'] ?? 0);
            $unixMode = ($extAttr >> 16) & 0170000;
            if ($unixMode === 0120000) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => 'Backup archive contains forbidden symlink entry.'];
            }
            if (!$isAllowedTarget($rawName)) {
                continue;
            }
            // AUD-2026-28: Fail closed if entry is missing from manifest hashes or exceeds 256 MiB total
            if (!isset($expectedHashes[$rawName]) || !is_string($expectedHashes[$rawName]) || !preg_match('/^[a-f0-9]{64}$/i', $expectedHashes[$rawName])) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => "Backup manifest missing valid SHA-256 hash for {$rawName}."];
            }
            $declaredSize = (int)($stat['size'] ?? 0);
            if ($declaredSize < 0 || ($totalRestoreBytes + $declaredSize) > $maxRestoreBytes) {
                $zip->close();
                return ['success' => false, 'status' => 413, 'error' => 'Backup archive exceeds maximum uncompressed restore size (256 MiB).'];
            }
            $stream = $zip->getStream($stat['name']);
            if (!$stream) {
                $zip->close();
                return ['success' => false, 'status' => 500, 'error' => "Failed reading archive entry: {$rawName}"];
            }
            $content = '';
            while (!feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false) break;
                $totalRestoreBytes += strlen($chunk);
                if ($totalRestoreBytes > $maxRestoreBytes) {
                    @fclose($stream);
                    $zip->close();
                    return ['success' => false, 'status' => 413, 'error' => 'Backup archive exceeds maximum uncompressed restore size (256 MiB).'];
                }
                $content .= $chunk;
            }
            @fclose($stream);
            $actual = hash('sha256', $content);
            if (!hash_equals(strtolower($expectedHashes[$rawName]), $actual)) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => "SHA-256 integrity mismatch for {$rawName}."];
            }
            $toRestore[$rawName] = $content;
        }
        $zip->close();

        if (empty($toRestore)) {
            return ['success' => false, 'status' => 400, 'error' => 'Backup archive contains no restorable database or config files.'];
        }

        $safetyBackupName = '';
        if ($createSafetyBackup) {
            $sb = self::createBackup($root, false, 'pre-restore');
            if (!empty($sb['success'])) {
                $safetyBackupName = (string)($sb['backup']['filename'] ?? '');
            }
        }

        // Release any active PDO/SQLite handles before replacing DB files
        if (class_exists('\Atelier\Kernel\Data\AtelierStore')) {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
        }
        if (function_exists('gc_collect_cycles')) {
            @gc_collect_cycles();
        }

        $storageDir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($root)), '/');
        $configDir = rtrim(str_replace('\\', '/', ConfigStore::getConfigDir($root)), '/');

        $restoredFiles = [];
        foreach ($toRestore as $rel => $content) {
            if (strpos($rel, 'storage/') === 0) {
                $dest = $storageDir . '/' . substr($rel, 8);
            } elseif (strpos($rel, 'config/') === 0) {
                $dest = $configDir . '/' . substr($rel, 7);
            } else {
                continue;
            }
            $parentDir = dirname($dest);
            if (!is_dir($parentDir)) {
                @mkdir($parentDir, 0755, true);
            }
            if ($rel === 'storage/atelier.sqlite') {
                // Clean stale WAL/SHM sidecars before replacing the SQLite database file
                if (file_exists($dest . '-wal')) @unlink($dest . '-wal');
                if (file_exists($dest . '-shm')) @unlink($dest . '-shm');
            }
            $tmp = $dest . '.restore.' . bin2hex(random_bytes(4));
            // SEC-2026-M14: Preserve strict 0600 permissions under umask(0077) on all restored DB/config/settings files
            $oldRestoreMask = @umask(0077);
            try {
                if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                    return ['success' => false, 'status' => 500, 'error' => "Failed writing restored file: {$rel}"];
                }
                @chmod($tmp, 0600);
                if (!@rename($tmp, $dest)) {
                    @unlink($tmp);
                    if (@file_put_contents($dest, $content, LOCK_EX) === false) {
                        return ['success' => false, 'status' => 500, 'error' => "Failed replacing restored file: {$rel}"];
                    }
                }
                @chmod($dest, 0600);
            } finally {
                @umask($oldRestoreMask);
            }
            $restoredFiles[] = $rel;
        }

        if (class_exists('\Atelier\Kernel\Data\AtelierStore')) {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
        }

        AuditLogger::log($root, 'instance_backup_restore', 'storage/backups/' . basename($abs), 'ok', [
            'restored_count' => count($restoredFiles),
            'safety_backup'  => $safetyBackupName
        ]);

        return [
            'success'        => true,
            'status'         => 200,
            'backup'         => basename($abs),
            'restored_files' => $restoredFiles,
            'restored_count' => count($restoredFiles),
            'safety_backup'  => $safetyBackupName
        ];
    }

    private static function addDirectoryRecursive(string $dir, string $arcPrefix, array $skipDirs, callable $addFile): void {
        foreach ((@scandir($dir) ?: []) as $item) {
            if ($item === '.' || $item === '..') continue;
            if (in_array($item, $skipDirs, true)) continue;
            $abs = $dir . '/' . $item;
            if (is_link($abs)) continue;
            $arc = $arcPrefix . '/' . $item;
            if (is_dir($abs)) {
                self::addDirectoryRecursive($abs, $arc, $skipDirs, $addFile);
            } elseif (is_file($abs)) {
                $addFile($abs, $arc);
            }
        }
    }
}
