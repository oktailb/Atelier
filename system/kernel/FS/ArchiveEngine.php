<?php
namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Media\BinaryLocator;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\PathValidator;
use Atelier\Kernel\Security\SecurityManager;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use RecursiveCallbackFilterIterator;
use ZipArchive;

/**
 * Kernel Archive Engine (ZIP, 7Z, TAR)
 */
class ArchiveEngine {

    private const FORBIDDEN_EXTS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'phps', 'phar', 'inc',
        'htaccess', 'htpasswd', 'ini', 'sh', 'bash', 'bat', 'cmd', 'exe',
        'cgi', 'pl', 'py', 'hash', 'sql', 'bak', 'user.ini'
    ];

    /**
     * Collects all files inside $real_target that are safe and permitted for archiving:
     * - Prunes dotfiles, dot-directories, ignored paths, and any .private / locked .password subtrees
     * - Excludes forbidden executable/system extensions
     * @return array<int, array{full: string, local: string}>
     */
    public static function collectAllowedFiles(string $real_target, string $base_dir, array $ignore_list = []): array {
        $real_target = str_replace('\\', '/', $real_target);
        if (!is_dir($real_target) || !DotfileManager::isDirAccessible($real_target, $base_dir)) {
            return [];
        }

        $dir_iter = new RecursiveDirectoryIterator($real_target, RecursiveDirectoryIterator::SKIP_DOTS);
        $filter_iter = new RecursiveCallbackFilterIterator($dir_iter, function ($current) use ($base_dir, $ignore_list): bool {
            $name = $current->getFilename();
            if ($name === '' || $name[0] === '.' || in_array($name, $ignore_list, true)) {
                return false;
            }
            if ($current->isDir()) {
                return DotfileManager::isDirAccessible($current->getPathname(), $base_dir);
            }
            return true;
        });

        $files = new RecursiveIteratorIterator($filter_iter, RecursiveIteratorIterator::LEAVES_ONLY);
        $allowed = [];

        foreach ($files as $file) {
            if ($file->isLink() || !$file->isFile()) continue;
            $filePath = str_replace('\\', '/', $file->getRealPath());
            if (!$filePath) continue;

            $filename = basename($filePath);
            if ($filename === '' || $filename[0] === '.') continue;

            $localPath = PathValidator::getRelativePath($filePath, $real_target);
            if ($localPath === '' || $localPath[0] === '-' || preg_match('/[\x00-\x1f\x7f]/', $localPath)) continue;

            $parts = explode('/', $localPath);
            $has_dot_part = false;
            foreach ($parts as $p) {
                if ($p !== '' && ($p[0] === '.' || in_array($p, $ignore_list, true))) {
                    $has_dot_part = true;
                    break;
                }
            }
            if ($has_dot_part) continue;

            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            if ($ext === '' || in_array($ext, self::FORBIDDEN_EXTS, true)) continue;

            if (!DotfileManager::isDirAccessible(dirname($filePath), $base_dir)) {
                continue;
            }

            $allowed[] = [
                'full'  => $filePath,
                'local' => $localPath
            ];
        }

        return $allowed;
    }

    public static function createArchive(string $format, string $target_dir, string $output_file, string $base_dir, array $ignore_list = []): bool {
        if (!is_dir($target_dir)) return false;

        $real_target = realpath($target_dir);
        if (!$real_target) return false;
        $real_target = str_replace('\\', '/', $real_target);

        if (!DotfileManager::isDirAccessible($real_target, $base_dir)) {
            return false;
        }

        $allowed_files = self::collectAllowedFiles($real_target, $base_dir, $ignore_list);
        if (empty($allowed_files)) {
            return false;
        }

        if ($format === 'zip' && (extension_loaded('zip') || class_exists('ZipArchive'))) {
            $zip = new ZipArchive();
            if ($zip->open($output_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return false;
            }

            foreach ($allowed_files as $entry) {
                $zip->addFile($entry['full'], $entry['local']);
            }

            return $zip->close();
        }

        // For CLI archive engines (zip CLI, 7z, tar), feed ONLY the explicitly validated file list
        // so .private / locked .password subtrees, dotfiles, and forbidden extensions can never be archived.
        $list_file = $output_file . '.filelist_' . bin2hex(random_bytes(6)) . '.txt';
        $rel_lines = array_map(static fn($entry) => $entry['local'], $allowed_files);
        if (@file_put_contents($list_file, implode("\n", $rel_lines) . "\n", LOCK_EX) === false) {
            return false;
        }

        try {
            if ($format === 'zip') {
                $zip_cli = BinaryLocator::find('zip');
                if ($zip_cli) {
                    $cmd = sprintf(
                        'cd %s && %s %s -@ < %s 2>&1',
                        escapeshellarg($real_target),
                        escapeshellarg($zip_cli),
                        escapeshellarg($output_file),
                        escapeshellarg($list_file)
                    );
                    @exec($cmd);
                    return (file_exists($output_file) && filesize($output_file) > 0);
                }
            }

            if ($format === '7z') {
                $sz_cli = BinaryLocator::find('7z') ?: BinaryLocator::find('7za');
                if ($sz_cli) {
                    $cmd = sprintf(
                        'cd %s && %s a -t7z %s %s 2>&1',
                        escapeshellarg($real_target),
                        escapeshellarg($sz_cli),
                        escapeshellarg($output_file),
                        escapeshellarg('@' . $list_file)
                    );
                    @exec($cmd);
                    return (file_exists($output_file) && filesize($output_file) > 0);
                }
            }

            if ($format === 'tar') {
                $tar_cli = BinaryLocator::find('tar');
                if ($tar_cli) {
                    // Defense-in-depth (SEC-AUD-01): NUL-delimited list + explicit './' prefix prevents
                    // GNU/BSD tar from ever interpreting a filename (or embedded newline) as a CLI option.
                    $tar_list_file = $output_file . '.tarlist_' . bin2hex(random_bytes(6)) . '.nul';
                    $safe_tar_entries = [];
                    foreach ($rel_lines as $rl) {
                        if ($rl === '' || preg_match('/[\x00-\x1f\x7f]/', $rl)) {
                            continue;
                        }
                        $safe_tar_entries[] = './' . ltrim($rl, '/');
                    }
                    if (empty($safe_tar_entries)) {
                        return false;
                    }
                    if (@file_put_contents($tar_list_file, implode("\0", $safe_tar_entries) . "\0", LOCK_EX) === false) {
                        return false;
                    }
                    try {
                        $cmd = sprintf(
                            'cd %s && %s -czf %s --null -T %s 2>&1',
                            escapeshellarg($real_target),
                            escapeshellarg($tar_cli),
                            escapeshellarg($output_file),
                            escapeshellarg($tar_list_file)
                        );
                        @exec($cmd);
                        return (file_exists($output_file) && filesize($output_file) > 0);
                    } finally {
                        if (file_exists($tar_list_file)) {
                            @unlink($tar_list_file);
                        }
                    }
                }
            }
        } finally {
            if (file_exists($list_file)) {
                @unlink($list_file);
            }
        }

        return false;
    }

    /**
     * Safely extracts entries from a ZIP archive into $dest_dir.
     * Enforces strict anti-Zip-Slip, symlink rejection, dotfile/dot-directory blocking,
     * forbidden & allowed extension filtering, and streaming anti-Zip-Bomb limits.
     *
     * @param string $zip_path Absolute path to source .zip file
     * @param string $dest_dir Absolute path to destination directory (created if missing)
     * @param array<int, string> $only_entries Optional subset of entry names or directory prefixes
     * @param int $max_files Maximum extracted files (default 200)
     * @param int $max_bytes Maximum total extracted bytes (default 50 MB)
     * @param array<int, string>|null $allowed_exts Optional whitelist of allowed file extensions
     * @param int $max_dirs Maximum created directories (default 200, prevents empty-directory inode exhaustion — SEC-2026-M07)
     * @return array{success: bool, error?: string, extracted?: array<int, string>, skipped?: array<int, array{entry: string, reason: string}>, extracted_count?: int, total_bytes?: int}
     */
    public static function extractZipEntries(
        string $zip_path,
        string $dest_dir,
        array $only_entries = [],
        int $max_files = 200,
        int $max_bytes = 52428800,
        ?array $allowed_exts = null,
        int $max_dirs = 200
    ): array {
        if (!is_file($zip_path) || !is_readable($zip_path)) {
            return ['success' => false, 'error' => 'Archive file not found or unreadable.'];
        }
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'error' => 'PHP ZipArchive extension is not available on this server.'];
        }
        if (!is_dir($dest_dir) && !@mkdir($dest_dir, 0755, true)) {
            return ['success' => false, 'error' => 'Unable to create extraction destination directory.'];
        }
        $real_dest = realpath($dest_dir);
        if (!$real_dest) {
            return ['success' => false, 'error' => 'Destination directory could not be resolved.'];
        }
        $real_dest = rtrim(str_replace('\\', '/', $real_dest), '/');

        $zip = new ZipArchive();
        if ($zip->open($zip_path) !== true) {
            return ['success' => false, 'error' => 'Failed to open ZIP archive (corrupted or unsupported format).'];
        }

        // Normalize requested entry filter
        $filter_set = [];
        foreach ($only_entries as $req) {
            $norm = ltrim(str_replace('\\', '/', trim((string)$req)), '/');
            $norm = preg_replace('#^\./+#', '', $norm);
            if ($norm !== '') {
                $filter_set[] = $norm;
            }
        }

        $allowed_map = null;
        if (is_array($allowed_exts)) {
            $allowed_map = array_flip(array_map('strtolower', $allowed_exts));
        }

        $extracted = [];
        $skipped = [];
        $total_bytes = 0;
        $max_dirs = max(1, min(2000, $max_dirs));
        $created_dirs = 0;
        $num = $zip->numFiles;

        try {
            for ($i = 0; $i < $num; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || !isset($stat['name'])) continue;

                $raw_name = str_replace('\\', '/', (string)$stat['name']);
                $norm_name = ltrim($raw_name, '/');
                $norm_name = preg_replace('#^\./+#', '', $norm_name);
                if ($norm_name === '') continue;

                $is_dir = substr($norm_name, -1) === '/';
                $clean_rel = rtrim($norm_name, '/');

                // Apply optional entry filter
                if (!empty($filter_set)) {
                    $matched = false;
                    foreach ($filter_set as $f) {
                        $f_trim = rtrim($f, '/');
                        if ($clean_rel === $f_trim || strpos($clean_rel, $f_trim . '/') === 0) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) continue;
                }

                // Reject control chars, drive letters, traversal, dotfiles, and __MACOSX
                if (
                    preg_match('/[\x00-\x1f\x7f]/', $clean_rel) ||
                    preg_match('/^[a-zA-Z]:/', $clean_rel)
                ) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'unsafe_path'];
                    continue;
                }

                $segments = explode('/', $clean_rel);
                $bad_segment = false;
                foreach ($segments as $seg) {
                    if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.' || $seg === '__MACOSX') {
                        $bad_segment = true;
                        break;
                    }
                }
                if ($bad_segment) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'hidden_or_traversal'];
                    continue;
                }

                // Reject POSIX symlinks stored in ZIP external attributes
                $opsys = 0;
                $attr = 0;
                if (method_exists($zip, 'getExternalAttributesIndex') && $zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                    $posix_type = (($attr >> 16) & 0xF000);
                    if ($posix_type === 0xA000) {
                        $skipped[] = ['entry' => $norm_name, 'reason' => 'symlink_blocked'];
                        continue;
                    }
                }

                if ($is_dir) {
                    $sub_dir = $real_dest . '/' . $clean_rel;
                    if (!is_dir($sub_dir)) {
                        // SEC-2026-M07: Cap directory inode creation during ZIP extraction (prevents empty-dir inode exhaustion)
                        if ($created_dirs >= $max_dirs) {
                            $skipped[] = ['entry' => $norm_name, 'reason' => 'max_dirs_limit'];
                            continue;
                        }
                        if (@mkdir($sub_dir, 0755, true)) {
                            $created_dirs++;
                        }
                    }
                    continue;
                }

                if (count($extracted) >= $max_files) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'max_files_limit'];
                    continue;
                }

                $ext = strtolower(pathinfo($clean_rel, PATHINFO_EXTENSION));
                $baseEntryName = basename($clean_rel);
                // AUD-J-07: Enforce full forbidden-extension list AND dangerous double-extension blocking (e.g. shell.php.jpg)
                if ($ext === '' || in_array($ext, self::FORBIDDEN_EXTS, true)
                    || FormatRegistry::isForbiddenExtension($ext)
                    || FormatRegistry::hasForbiddenDoubleExtension($baseEntryName)) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'forbidden_extension'];
                    continue;
                }
                if ($allowed_map !== null && !isset($allowed_map[$ext])) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'disallowed_extension'];
                    continue;
                }

                $out_path = $real_dest . '/' . $clean_rel;
                $out_parent = dirname($out_path);
                if (!is_dir($out_parent)) {
                    if ($created_dirs >= $max_dirs) {
                        $skipped[] = ['entry' => $norm_name, 'reason' => 'max_dirs_limit'];
                        continue;
                    }
                    if (!@mkdir($out_parent, 0755, true)) {
                        $skipped[] = ['entry' => $norm_name, 'reason' => 'mkdir_failed'];
                        continue;
                    }
                    $created_dirs++;
                }
                $real_parent = realpath($out_parent);
                if (!$real_parent) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'invalid_parent'];
                    continue;
                }
                $real_parent_norm = rtrim(str_replace('\\', '/', $real_parent), '/');
                if ($real_parent_norm !== $real_dest && strpos($real_parent_norm, $real_dest . '/') !== 0) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'zip_slip_blocked'];
                    continue;
                }

                $in_stream = $zip->getStream($stat['name']);
                if (!$in_stream) {
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'stream_read_failed'];
                    continue;
                }

                if (is_link($out_path)) {
                    @fclose($in_stream);
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'symlink_target_blocked'];
                    continue;
                }

                $out_fp = @fopen($out_path, 'wb');
                if (!$out_fp) {
                    @fclose($in_stream);
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'write_open_failed'];
                    continue;
                }

                $entry_bytes = 0;
                $limit_exceeded = false;
                while (!feof($in_stream)) {
                    $chunk = fread($in_stream, 8192);
                    if ($chunk === false) break;
                    $chunk_len = strlen($chunk);
                    if ($chunk_len === 0) continue;
                    if (($total_bytes + $entry_bytes + $chunk_len) > $max_bytes) {
                        $limit_exceeded = true;
                        break;
                    }
                    fwrite($out_fp, $chunk);
                    $entry_bytes += $chunk_len;
                }
                @fclose($in_stream);
                @fclose($out_fp);

                if ($limit_exceeded) {
                    @unlink($out_path);
                    $skipped[] = ['entry' => $norm_name, 'reason' => 'max_bytes_or_quota_limit'];
                    break;
                }

                // AUD-J-07 / AUD-2026-27: Sanitize extracted SVG files and fail closed if sanitization fails
                if ($ext === 'svg') {
                    if (!SecurityManager::sanitizeSvgContent($out_path)) {
                        @unlink($out_path);
                        $skipped[] = ['entry' => $norm_name, 'reason' => 'svg_sanitization_failed'];
                        continue;
                    }
                    $entry_bytes = (int)@filesize($out_path);
                }

                $total_bytes += $entry_bytes;
                $extracted[] = $clean_rel;
            }
        } finally {
            $zip->close();
        }

        return [
            'success'         => true,
            'extracted'       => $extracted,
            'skipped'         => $skipped,
            'extracted_count' => count($extracted),
            'total_bytes'     => $total_bytes
        ];
    }
}
