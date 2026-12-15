<?php
/**
 * Atelier by GallusTech - Admin External Web App Deployment, Update Manager & Override Controller (Lot 2)
 *
 * Security invariants:
 * - Strictly restricted to authenticated administrators (`AuthManager::isAdminLoggedIn()`).
 * - Direct URL installs validated against SSRF via `UrlValidator::resolveAndValidateUrl()`.
 * - ZIP archives checked against Zip-Slip traversal, symlinks, and executable server extensions (`.php`, `.phar`, `.sh`, etc.).
 * - Staging extraction & health validation (`index.html` + `.wasm` > 0 bytes) before atomic promotion into `apps/external/`.
 * - Upstream updates (GitHub Releases SemVer check) are NEVER auto-installed: they are queued as `pending_update`
 *   for explicit administrator validation (`approveUpdate()`).
 */

namespace Atelier\Kernel;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Media\BinaryLocator;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\UrlValidator;

class ExternalAppManager {

    private const DEFAULT_MAX_ZIP_MB = 300;
    private const DEFAULT_SOFT_SINGLE_ENTRY_MB = 128;
    private const DEFAULT_SOFT_UNCOMPRESSED_MB = 512;
    private const DEFAULT_HARD_SINGLE_ENTRY_MB = 512;
    private const DEFAULT_HARD_UNCOMPRESSED_MB = 1536;
    private const DEFAULT_MAX_COMPRESSION_RATIO = 100;
    private const DEFAULT_MAX_ZIP_ENTRIES = 5000;
    private const SIZE_CONFIRM_TTL_SECONDS = 180; // One-time SHA-256-bound confirmation token lifetime

    /** Server-side web executable extensions ALWAYS hard-blocked (never strippable via opt-in) */
    private const HARD_FORBIDDEN_SERVER_EXTS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht',
        'inc', 'cgi', 'shtml', 'asp', 'aspx', 'jsp', 'jspx', 'war'
    ];

    /** Non-web script/binary extensions blocked by default, but purgeable upon explicit admin confirmation */
    private const STRIPPABLE_NON_WEB_EXTS = [
        'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'exe', 'dll', 'bat', 'cmd', 'com', 'ps1', 'vbs', 'msi'
    ];

    /** Complete set of extensions forbidden inside extracted web app bundles */
    private const FORBIDDEN_BUNDLE_EXTS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht', 'inc',
        'cgi', 'shtml', 'asp', 'aspx', 'jsp', 'jspx', 'war',
        'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'exe', 'dll', 'bat', 'cmd', 'com', 'ps1', 'vbs', 'msi'
    ];

    private static function getRegistryPath(string $projectRoot): string {
        return ConfigStore::getStorageDir($projectRoot) . '/external_apps_registry.json';
    }

    private static function getPolicyPath(string $projectRoot): string {
        return ConfigStore::getStorageDir($projectRoot) . '/external_apps_policy.json';
    }

    public static function getDefaultPolicy(): array {
        return [
            'max_zip_mb'             => self::DEFAULT_MAX_ZIP_MB,
            'soft_single_entry_mb'   => self::DEFAULT_SOFT_SINGLE_ENTRY_MB,
            'soft_uncompressed_mb'   => self::DEFAULT_SOFT_UNCOMPRESSED_MB,
            'hard_single_entry_mb'   => self::DEFAULT_HARD_SINGLE_ENTRY_MB,
            'hard_uncompressed_mb'   => self::DEFAULT_HARD_UNCOMPRESSED_MB,
            'max_compression_ratio'  => self::DEFAULT_MAX_COMPRESSION_RATIO,
            'max_zip_entries'        => self::DEFAULT_MAX_ZIP_ENTRIES
        ];
    }

    private static function sanitizePolicy(array $input, ?array $base = null): array {
        $cur = is_array($base) ? array_merge(self::getDefaultPolicy(), $base) : self::getDefaultPolicy();
        $clampInt = function ($val, int $min, int $max, int $fallback): int {
            if ($val === null || $val === '' || !is_numeric($val)) return $fallback;
            $n = (int)round((float)$val);
            return max($min, min($max, $n));
        };

        $maxZipMb = $clampInt($input['max_zip_mb'] ?? null, 10, 2048, (int)$cur['max_zip_mb']);
        $softSingleMb = $clampInt($input['soft_single_entry_mb'] ?? null, 8, 2048, (int)$cur['soft_single_entry_mb']);
        $softTotalMb = $clampInt($input['soft_uncompressed_mb'] ?? null, 32, 4096, (int)$cur['soft_uncompressed_mb']);
        $hardSingleMb = $clampInt($input['hard_single_entry_mb'] ?? null, 16, 2048, (int)$cur['hard_single_entry_mb']);
        $hardTotalMb = $clampInt($input['hard_uncompressed_mb'] ?? null, 64, 8192, (int)$cur['hard_uncompressed_mb']);
        $maxRatio = $clampInt($input['max_compression_ratio'] ?? null, 10, 500, (int)$cur['max_compression_ratio']);
        $maxEntries = $clampInt($input['max_zip_entries'] ?? null, 100, 50000, (int)$cur['max_zip_entries']);

        // Enforce monotonic consistency: soft <= hard and single <= total
        if ($softTotalMb < $softSingleMb) $softTotalMb = $softSingleMb;
        if ($hardSingleMb < $softSingleMb) $hardSingleMb = $softSingleMb;
        if ($hardTotalMb < $softTotalMb) $hardTotalMb = $softTotalMb;
        if ($hardTotalMb < $hardSingleMb) $hardTotalMb = $hardSingleMb;

        return [
            'max_zip_mb'            => $maxZipMb,
            'soft_single_entry_mb'  => $softSingleMb,
            'soft_uncompressed_mb'  => $softTotalMb,
            'hard_single_entry_mb'  => $hardSingleMb,
            'hard_uncompressed_mb'  => $hardTotalMb,
            'max_compression_ratio' => $maxRatio,
            'max_zip_entries'       => $maxEntries
        ];
    }

    public static function getPolicy(string $projectRoot): array {
        $path = self::getPolicyPath($projectRoot);
        if (!is_file($path)) {
            return self::getDefaultPolicy();
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) {
            return self::getDefaultPolicy();
        }
        return self::sanitizePolicy($decoded);
    }

    public static function savePolicy(string $projectRoot, array $input): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $policy = !empty($input['reset_defaults'])
            ? self::getDefaultPolicy()
            : self::sanitizePolicy($input, self::getPolicy($root));

        $path = self::getPolicyPath($root);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to save archive size policy.'];
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return ['success' => false, 'status' => 500, 'error' => 'Failed to commit archive size policy.'];
        }
        @chmod($path, 0600);

        AuditLogger::log($root, 'external_apps_policy_save', 'external_apps', 'ok', $policy);
        return ['success' => true, 'status' => 200, 'policy' => $policy];
    }

    private static function getOverridesPath(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', $projectRoot), '/') . '/config/external_apps.json';
    }

    public static function loadRegistry(string $projectRoot): array {
        $path = self::getRegistryPath($projectRoot);
        if (!is_file($path)) {
            return [];
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function saveRegistry(string $projectRoot, array $data): bool {
        $path = self::getRegistryPath($projectRoot);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
    }

    public static function loadOverrides(string $projectRoot): array {
        $path = self::getOverridesPath($projectRoot);
        if (!is_file($path)) {
            return [];
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function saveOverrides(string $projectRoot, array $data): bool {
        $path = self::getOverridesPath($projectRoot);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
    }

    /**
     * Auto-detects an upstream GitHub repository (`owner/repo`) from an app's README.md if present.
     */
    public static function detectGithubRepoFromAppDir(string $appDir, string $appId = ''): string {
        $readme = is_file($appDir . '/README.md') ? (@file_get_contents($appDir . '/README.md') ?: '') : '';
        if ($readme === '') {
            return '';
        }
        if (preg_match_all('#https?://github\.com/([a-zA-Z0-9_.-]+)/([a-zA-Z0-9_.-]+)#i', $readme, $matches, PREG_SET_ORDER)) {
            $fallback = '';
            $slug = strtolower($appId);
            foreach ($matches as $m) {
                $owner = $m[1];
                $repo = preg_replace('/\.git$/i', '', rtrim($m[2], '/'));
                if (in_array(strtolower($owner), ['features', 'topics', 'sponsors', 'orgs'], true)) {
                    continue;
                }
                $candidate = $owner . '/' . $repo;
                if ($slug !== '' && stripos($repo, $slug) !== false) {
                    return $candidate;
                }
                if ($fallback === '') {
                    $fallback = $candidate;
                }
            }
            return $fallback;
        }
        return '';
    }

    /**
     * Computes directory disk size safely (bounded).
     */
    private static function computeDirSize(string $dir): int {
        if (!is_dir($dir)) return 0;
        $total = 0;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $fi) {
                if ($fi->isFile()) $total += (int)$fi->getSize();
            }
        } catch (\Throwable $e) {
            return $total;
        }
        return $total;
    }

    private static function rrmdir(string $dir): bool {
        if (!is_dir($dir)) return true;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $fi) {
                $p = $fi->getPathname();
                if ($fi->isDir() && !$fi->isLink()) {
                    @rmdir($p);
                } else {
                    @unlink($p);
                }
            }
            return @rmdir($dir);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Lists all discovered standalone external web apps (including unhealthy deployments) with metadata,
     * admin overrides, disk size, and any pending upstream updates.
     */
    public static function listExternalApps(string $projectRoot): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $discovered = PluginDiscovery::getDiscoveredApps($root, true);
        $registry = self::loadRegistry($root);
        $overrides = self::loadOverrides($root);
        $list = [];

        foreach ($discovered as $id => $info) {
            $m = $info['manifest'] ?? [];
            $isStandalone = (($info['distribution'] ?? '') === 'standalone-web')
                || (($m['distribution'] ?? '') === 'standalone-web')
                || (($m['runtime'] ?? '') === 'iframe');
            if (!$isStandalone) {
                continue;
            }
            $htmlEntry = (string)($info['html_entry'] ?? ($m['entry']['html'] ?? ''));
            $relDir = $htmlEntry !== '' ? str_replace('\\', '/', dirname($htmlEntry)) : '';
            $absDir = $relDir !== '' ? ($root . '/' . ltrim($relDir, '/')) : '';
            $regEntry = is_array($registry[$id] ?? null) ? $registry[$id] : [];
            $githubRepo = (string)($regEntry['github_repo'] ?? '');
            if ($githubRepo === '' && $absDir !== '' && is_dir($absDir)) {
                $githubRepo = self::detectGithubRepoFromAppDir($absDir, (string)$id);
            }
            $override = is_array($overrides[$id] ?? null) ? $overrides[$id] : [];

            $list[] = [
                'id'                 => (string)$id,
                'name'               => (string)($info['name'] ?? $id),
                'version'            => (string)($info['version'] ?? '1.0.0'),
                'category'           => (string)($info['category'] ?? ''),
                'icon'               => (string)($info['icon'] ?? '🌐'),
                'icon_url'           => $info['icon_url'] ?? null,
                'enabled'            => !empty($info['enabled']),
                'health'             => $m['health'] ?? ['ok' => true, 'reason' => 'ok'],
                'extensions'         => array_values((array)($m['extensions'] ?? [])),
                'host_bridge'        => $m['hostBridge'] ?? null,
                'protocol'           => !empty($m['hostBridge']) ? 'host-parent' : 'vfs-bridge',
                'open_file_param'    => $m['openFileParam'] ?? null,
                'rel_dir'            => $relDir,
                'rel_path'           => $relDir,
                'folder'             => (string)($m['source_folder'] ?? basename($relDir)),
                'is_in_external_dir' => stripos($relDir, 'apps/external/') === 0,
                'managed'            => stripos($relDir, 'apps/external/') === 0,
                'size_bytes'         => $absDir !== '' ? self::computeDirSize($absDir) : 0,
                'github_repo'        => $githubRepo,
                'source_url'         => (string)($regEntry['source_url'] ?? ''),
                'asset_pattern'      => (string)($regEntry['asset_pattern'] ?? ''),
                'pending_update'     => is_array($regEntry['pending_update'] ?? null) ? $regEntry['pending_update'] : null,
                'last_checked_at'    => (int)($regEntry['last_checked_at'] ?? 0),
                'override'           => $override
            ];
        }

        usort($list, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        $archiveCaps = self::getSupportedArchiveFormats();
        return [
            'success'         => true,
            'status'          => 200,
            'zip_enabled'     => !empty($archiveCaps['formats']['zip']['supported']),
            'archive_formats' => $archiveCaps,
            'curl_enabled'    => function_exists('curl_init'),
            'policy'          => self::getPolicy($root),
            'apps'            => $list
        ];
    }

    /**
     * Detects which archive formats are actually extractable on this server
     * (native PHP ZipArchive/PharData + system binaries tar/gzip/bzip2/7z via BinaryLocator).
     */
    public static function getSupportedArchiveFormats(): array {
        static $cached = null;
        if (is_array($cached)) {
            return $cached;
        }

        $hasZip = class_exists('\ZipArchive');
        $hasPhar = class_exists('\PharData');
        $hasZlib = extension_loaded('zlib');
        $hasBz2 = extension_loaded('bz2');

        $bins = BinaryLocator::findArchiveBinaries();
        $tarBin = !empty($bins['tar']) ? (string)$bins['tar'] : null;
        $sevenZBin = !empty($bins['7z']) ? (string)$bins['7z'] : null;

        $tarVersionStr = '';
        if ($tarBin !== null) {
            $tarVersionStr = (string)@shell_exec(escapeshellarg($tarBin) . ' --version 2>&1');
        }
        $tarHasGzip = $tarBin !== null && (
            stripos($tarVersionStr, 'zlib') !== false ||
            BinaryLocator::find('gzip') !== null ||
            BinaryLocator::find('gunzip') !== null
        );
        $tarHasBzip2 = $tarBin !== null && (
            stripos($tarVersionStr, 'libbz2') !== false ||
            stripos($tarVersionStr, 'bz2') !== false ||
            BinaryLocator::find('bzip2') !== null ||
            BinaryLocator::find('bunzip2') !== null
        );

        $formats = [
            'zip' => [
                'supported'  => $hasZip || $sevenZBin !== null,
                'engine'     => $hasZip ? 'php_zip' : ($sevenZBin !== null ? 'bin_7z' : null),
                'extensions' => ['.zip'],
                'label'      => 'ZIP'
            ],
            'tar' => [
                'supported'  => $hasPhar || $tarBin !== null || $sevenZBin !== null,
                'engine'     => $hasPhar ? 'php_phar' : ($tarBin !== null ? 'bin_tar' : ($sevenZBin !== null ? 'bin_7z' : null)),
                'extensions' => ['.tar'],
                'label'      => 'TAR'
            ],
            'tar.gz' => [
                'supported'  => ($hasPhar && $hasZlib) || $tarHasGzip || $sevenZBin !== null,
                'engine'     => ($hasPhar && $hasZlib) ? 'php_phar' : ($tarHasGzip ? 'bin_tar' : ($sevenZBin !== null ? 'bin_7z' : null)),
                'extensions' => ['.tar.gz', '.tgz'],
                'label'      => 'TAR.GZ'
            ],
            'tar.bz2' => [
                'supported'  => ($hasPhar && $hasBz2) || $tarHasBzip2 || $sevenZBin !== null,
                'engine'     => ($hasPhar && $hasBz2) ? 'php_phar' : ($tarHasBzip2 ? 'bin_tar' : ($sevenZBin !== null ? 'bin_7z' : null)),
                'extensions' => ['.tar.bz2', '.tbz2'],
                'label'      => 'TAR.BZ2'
            ],
            '7z' => [
                'supported'  => $sevenZBin !== null,
                'engine'     => $sevenZBin !== null ? 'bin_7z' : null,
                'extensions' => ['.7z'],
                'label'      => '7Z'
            ]
        ];

        $exts = [];
        $labels = [];
        foreach ($formats as $fmt) {
            if (!empty($fmt['supported'])) {
                $labels[] = $fmt['label'];
                foreach ($fmt['extensions'] as $e) {
                    $exts[] = $e;
                }
            }
        }

        $cached = [
            'formats'    => $formats,
            'extensions' => $exts,
            'labels'     => $labels,
            'binaries'   => [
                'tar' => $tarBin !== null,
                '7z'  => $sevenZBin !== null
            ]
        ];
        return $cached;
    }

    /**
     * Detects normalized archive format (`zip`, `tar`, `tar.gz`, `tar.bz2`, `7z`) via magic bytes + filename extension.
     */
    public static function detectArchiveFormat(string $filePath, string $archiveName = ''): ?string {
        if (is_file($filePath) && is_readable($filePath)) {
            $fp = @fopen($filePath, 'rb');
            if ($fp) {
                $head = (string)@fread($fp, 265);
                fclose($fp);
                if (strlen($head) >= 4 && (substr($head, 0, 4) === "PK\x03\x04" || substr($head, 0, 4) === "PK\x05\x06")) {
                    return 'zip';
                }
                if (strlen($head) >= 6 && substr($head, 0, 6) === "7z\xBC\xAF\x27\x1C") {
                    return '7z';
                }
                if (strlen($head) >= 2 && substr($head, 0, 2) === "\x1F\x8B") {
                    return 'tar.gz';
                }
                if (strlen($head) >= 3 && substr($head, 0, 3) === 'BZh') {
                    return 'tar.bz2';
                }
                if (strlen($head) >= 262 && substr($head, 257, 5) === 'ustar') {
                    return 'tar';
                }
            }
        }

        $lower = strtolower(trim($archiveName !== '' ? $archiveName : basename($filePath)));
        if (preg_match('/(\.tar\.gz|\.tgz)$/', $lower)) return 'tar.gz';
        if (preg_match('/(\.tar\.bz2|\.tbz2|\.tbz)$/', $lower)) return 'tar.bz2';
        if (preg_match('/\.tar$/', $lower)) return 'tar';
        if (preg_match('/\.7z$/', $lower)) return '7z';
        if (preg_match('/\.zip$/', $lower)) return 'zip';
        return null;
    }

    public static function stripArchiveExtension(string $filename): string {
        $base = basename($filename);
        $stripped = preg_replace('/\.(tar\.gz|tar\.bz2|tgz|tbz2|tbz|tar|zip|7z)$/i', '', $base);
        return ($stripped !== null && $stripped !== '') ? $stripped : $base;
    }

    /**
     * Backward-compatible wrapper delegating to `installFromArchiveFile()`.
     */
    public static function installFromZipFile(string $projectRoot, string $zipFilePath, string $archiveName = 'app.zip', array $meta = []): array {
        return self::installFromArchiveFile($projectRoot, $zipFilePath, $archiveName, $meta);
    }

    /**
     * Installs or upgrades a standalone web app from a local archive (`.zip`, `.tar`, `.tar.gz`/`.tgz`,
     * `.tar.bz2`/`.tbz2`, `.7z`) with identical security audit & anti-Zip-Bomb enforcement (admin-only).
     */
    public static function installFromArchiveFile(string $projectRoot, string $zipFilePath, string $archiveName = 'app.zip', array $meta = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        if (!is_file($zipFilePath) || !is_readable($zipFilePath)) {
            return ['success' => false, 'status' => 400, 'error' => 'Archive file not found or unreadable.'];
        }

        $format = self::detectArchiveFormat($zipFilePath, $archiveName);
        if ($format === null) {
            return ['success' => false, 'status' => 400, 'error' => 'Unsupported or unrecognized archive format (expected .zip, .tar, .tar.gz, .tar.bz2, or .7z).'];
        }
        $caps = self::getSupportedArchiveFormats();
        $fmtInfo = $caps['formats'][$format] ?? null;
        if (!$fmtInfo || empty($fmtInfo['supported']) || empty($fmtInfo['engine'])) {
            $hintMap = [
                'zip'     => 'PHP ZipArchive extension or 7z binary',
                'tar'     => 'PHP PharData, tar, or 7z binary',
                'tar.gz'  => 'PHP PharData+zlib, tar+gzip, or 7z binary',
                'tar.bz2' => 'PHP bz2 extension, tar+bzip2, or 7z binary',
                '7z'      => '7z / 7za system binary'
            ];
            $hint = $hintMap[$format] ?? 'matching server archive tool';
            return ['success' => false, 'status' => 400, 'error' => "Archive format .{$format} is not supported on this server (requires {$hint})."];
        }
        $engine = (string)$fmtInfo['engine'];

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $policy = self::getPolicy($root);
        $maxZipBytes = (int)$policy['max_zip_mb'] * 1048576;
        $softSingleBytes = (int)$policy['soft_single_entry_mb'] * 1048576;
        $softTotalBytes = (int)$policy['soft_uncompressed_mb'] * 1048576;
        $hardSingleBytes = (int)$policy['hard_single_entry_mb'] * 1048576;
        $hardTotalBytes = (int)$policy['hard_uncompressed_mb'] * 1048576;
        $hardMaxRatio = (float)$policy['max_compression_ratio'];
        $maxZipEntries = (int)$policy['max_zip_entries'];

        $zipSize = (int)@filesize($zipFilePath);
        if ($zipSize <= 0 || $zipSize > $maxZipBytes) {
            return ['success' => false, 'status' => 400, 'error' => "Invalid archive size (max {$policy['max_zip_mb']} MB)."];
        }

        $externalDir = $root . '/apps/external';
        if (!is_dir($externalDir) && !@mkdir($externalDir, 0755, true)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to create apps/external directory.'];
        }

        // Security audit of all archive entries before extracting a single byte
        $audit = self::auditArchiveBeforeExtract($root, $zipFilePath, $format, $engine, $policy);
        if (empty($audit['success'])) {
            return $audit;
        }

        $numFiles = (int)$audit['entry_count'];
        $topSegments = (array)$audit['top_segments'];
        $declaredUncompressed = (int)$audit['declared_uncompressed'];
        $largestEntryBytes = (int)$audit['largest_entry_bytes'];
        $largestEntryName = (string)$audit['largest_entry_name'];
        $strippableBlocked = (array)($audit['strippable_blocked'] ?? []);
        $strippableBlockedTotal = (int)($audit['strippable_blocked_total'] ?? count($strippableBlocked));

        $archiveSha256 = '';
        $needStripPurge = ($strippableBlockedTotal > 0);
        $stripTokenToConsume = '';
        if ($needStripPurge) {
            $archiveSha256 = (string)(@hash_file('sha256', $zipFilePath) ?: '');
            $providedStripToken = trim((string)($meta['strip_confirm_token'] ?? ''));
            $stripApproved = !empty($meta['strip_forbidden']);
            if (!$stripApproved && $providedStripToken !== '' && $archiveSha256 !== '') {
                $stripApproved = self::verifyStripConfirmationToken($providedStripToken, $archiveSha256, false);
                if ($stripApproved) {
                    $stripTokenToConsume = $providedStripToken;
                }
            }
            if (!$stripApproved) {
                $stripToken = self::issueStripConfirmationToken($archiveSha256, $strippableBlockedTotal);
                $sampleFile = basename((string)($strippableBlocked[0] ?? 'script'));
                return [
                    'success'                     => false,
                    'status'                      => 409,
                    'requires_strip_confirmation' => true,
                    'strip_confirm_token'         => $stripToken,
                    'blocked_files'               => array_slice($strippableBlocked, 0, 50),
                    'blocked_count'               => $strippableBlockedTotal,
                    'error'                       => sprintf(
                        'Archive contains %d non-web/script file(s) (e.g. "%s") blocked by security policy. You may install anyway by permanently purging these files (no guarantee).',
                        $strippableBlockedTotal,
                        $sampleFile
                    )
                ];
            }
        }

        // Anti-Zip-Bomb ratio & two-tier confirmation gate (prevents automated bypasses while allowing large legitimate WASM apps)
        $compressionRatio = $zipSize > 0 ? round($declaredUncompressed / $zipSize, 2) : 0.0;
        $exceedsSoftSingle = ($largestEntryBytes > $softSingleBytes);
        $exceedsSoftTotal = ($declaredUncompressed > $softTotalBytes);

        if (($exceedsSoftSingle || $exceedsSoftTotal) && $compressionRatio > $hardMaxRatio) {
            return ['success' => false, 'status' => 400, 'error' => "Suspicious compression ratio ({$compressionRatio}x > {$policy['max_compression_ratio']}x) detected on large archive (Zip-Bomb blocked)."];
        }

        // Check available disk space before accepting large extractions (leave >= 20% headroom)
        $freeSpace = @disk_free_space($externalDir);
        if ($freeSpace !== false && $declaredUncompressed > 0 && ($declaredUncompressed > ($freeSpace * 0.8))) {
            return ['success' => false, 'status' => 507, 'error' => 'Insufficient free disk space to safely extract this archive.'];
        }

        $effectiveSingleLimit = $softSingleBytes;
        $effectiveTotalLimit = $softTotalBytes;
        if ($exceedsSoftSingle || $exceedsSoftTotal) {
            if ($archiveSha256 === '') {
                $archiveSha256 = (string)(@hash_file('sha256', $zipFilePath) ?: '');
            }
            $providedToken = trim((string)($meta['size_confirm_token'] ?? ''));
            $approved = ($providedToken !== '' && $archiveSha256 !== '')
                ? self::consumeSizeConfirmationToken($providedToken, $archiveSha256)
                : null;

            if ($approved === null) {
                $token = self::issueSizeConfirmationToken($archiveSha256, $largestEntryBytes, $declaredUncompressed);
                return [
                    'success'                    => false,
                    'status'                     => 409,
                    'requires_size_confirmation' => true,
                    'confirm_token'              => $token,
                    'size_warning'               => [
                        'archive_name'            => basename($archiveName),
                        'archive_format'          => $format,
                        'zip_bytes'               => $zipSize,
                        'total_uncompressed_bytes'=> $declaredUncompressed,
                        'largest_entry_name'      => basename($largestEntryName) ?: $largestEntryName,
                        'largest_entry_bytes'     => $largestEntryBytes,
                        'compression_ratio'       => $compressionRatio,
                        'entry_count'             => $numFiles,
                        'soft_single_limit_bytes' => $softSingleBytes,
                        'soft_total_limit_bytes'  => $softTotalBytes
                    ],
                    'error' => sprintf(
                        'Large archive requires admin confirmation: largest file "%s" is %s uncompressed (%s total, %.1fx ratio).',
                        basename($largestEntryName) ?: $largestEntryName,
                        self::formatBytesSimple($largestEntryBytes),
                        self::formatBytesSimple($declaredUncompressed),
                        $compressionRatio
                    )
                ];
            }

            // Cap real-time streaming extraction strictly to the approved archive's declared bounds (never exceeds hard limits)
            $effectiveSingleLimit = min($hardSingleBytes, max($softSingleBytes, (int)$approved['max_entry_bytes']));
            $effectiveTotalLimit = min($hardTotalBytes, max($softTotalBytes, (int)$approved['total_bytes']));
            AuditLogger::log($root, 'external_app_large_archive_confirmed', basename($archiveName), 'ok', [
                'format'       => $format,
                'sha256'       => substr($archiveSha256, 0, 16),
                'largest_file' => basename($largestEntryName),
                'largest_mb'   => round($largestEntryBytes / 1048576, 1),
                'total_mb'     => round($declaredUncompressed / 1048576, 1),
                'ratio'        => $compressionRatio
            ]);
        }

        if ($stripTokenToConsume !== '' && $archiveSha256 !== '') {
            self::verifyStripConfirmationToken($stripTokenToConsume, $archiveSha256, true);
        }
        if ($needStripPurge) {
            AuditLogger::log($root, 'external_app_strip_forbidden_confirmed', basename($archiveName), 'ok', [
                'format'        => $format,
                'sha256'        => substr($archiveSha256, 0, 16),
                'blocked_count' => $strippableBlockedTotal,
                'sample'        => array_slice($strippableBlocked, 0, 10)
            ]);
        }

        $stagingDir = ConfigStore::getStorageDir($root) . '/.app_staging_' . bin2hex(random_bytes(6));
        if (!@mkdir($stagingDir, 0755, true)) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to create temporary staging directory.'];
        }

        $extractRes = self::extractArchiveToStaging(
            $root,
            $zipFilePath,
            $format,
            $engine,
            $stagingDir,
            $effectiveSingleLimit,
            $effectiveTotalLimit,
            $maxZipEntries,
            $needStripPurge
        );
        if (empty($extractRes['success'])) {
            self::rrmdir($stagingDir);
            return $extractRes;
        }
        $strippedFiles = (array)($extractRes['stripped_files'] ?? []);

        // Unwrap single top-level directory (e.g. `gridcraft-web-0.20.0/index.html` or `pyodide/console.html`)
        $sourceDir = $stagingDir;
        $suggestedFolder = self::stripArchiveExtension($archiveName);
        if (count($topSegments) === 1) {
            $onlyTop = array_key_first($topSegments);
            if (is_dir($stagingDir . '/' . $onlyTop)) {
                $sourceDir = $stagingDir . '/' . $onlyTop;
                $suggestedFolder = $onlyTop;
            }
        }

        // Verify valid standalone HTML entry exists and is healthy
        $htmlEntry = StandaloneWebAppManifestSynthesizer::detectHtmlEntryFile($sourceDir);
        if ($htmlEntry === null || (int)@filesize($sourceDir . '/' . $htmlEntry) <= 0) {
            self::rrmdir($stagingDir);
            return ['success' => false, 'status' => 400, 'error' => 'Archive does not contain a valid non-empty HTML entrypoint (index.html, console.html, or unique root .html).'];
        }

        $safeFolder = preg_replace('/[^a-zA-Z0-9._-]+/', '-', (string)$suggestedFolder);
        $safeFolder = trim((string)preg_replace('/-+/', '-', $safeFolder), '.-_');
        if ($safeFolder === '') {
            $safeFolder = 'webapp-' . date('YmdHis');
        }

        // Synthesize manifest from staged directory to validate health & derive app ID/version
        $synth = StandaloneWebAppManifestSynthesizer::synthesize($sourceDir, 'external/' . $safeFolder, $root);
        if (empty($synth['health']['ok'])) {
            $reason = (string)($synth['health']['reason'] ?? 'unhealthy');
            self::rrmdir($stagingDir);
            return ['success' => false, 'status' => 400, 'error' => "Extracted app failed health check ({$reason})."];
        }

        $appId = (string)$synth['id'];
        $newVersion = (string)($synth['version'] ?? '1.0.0');
        $targetDir = $externalDir . '/' . $safeFolder;

        // If replacing exact same folder, clear old folder first
        if (is_dir($targetDir)) {
            self::rrmdir($targetDir);
        }

        // Move staged folder into apps/external/<safeFolder>
        $moved = @rename($sourceDir, $targetDir);
        if (!$moved) {
            // Cross-device fallback copy
            self::copyDir($sourceDir, $targetDir);
        }
        self::rrmdir($stagingDir);

        if (!is_dir($targetDir) || !is_file($targetDir . '/' . $htmlEntry)) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to install app into apps/external/.'];
        }

        // Clean up older versions of the same app inside apps/external/ (never touches root apps/)
        $registry = self::loadRegistry($root);
        $prevFolder = (string)($registry[$appId]['folder'] ?? '');
        if ($prevFolder !== '' && $prevFolder !== $safeFolder
            && strpos($prevFolder, '/') === false && strpos($prevFolder, '\\') === false && strpos($prevFolder, '..') === false
            && is_dir($externalDir . '/' . $prevFolder)) {
            self::rrmdir($externalDir . '/' . $prevFolder);
        }

        $detectedRepo = trim((string)($meta['github_repo'] ?? ''));
        if ($detectedRepo === '') {
            $detectedRepo = (string)($registry[$appId]['github_repo'] ?? '');
        }
        if ($detectedRepo === '') {
            $detectedRepo = self::detectGithubRepoFromAppDir($targetDir, $appId);
        }

        $registry[$appId] = array_merge($registry[$appId] ?? [], [
            'id'                => $appId,
            'folder'            => $safeFolder,
            'installed_version' => $newVersion,
            'installed_at'      => time(),
            'source_url'        => trim((string)($meta['source_url'] ?? ($registry[$appId]['source_url'] ?? ''))),
            'github_repo'       => self::sanitizeGithubRepo($detectedRepo),
            'asset_pattern'     => trim((string)($meta['asset_pattern'] ?? ($registry[$appId]['asset_pattern'] ?? ''))),
            'pending_update'    => null
        ]);
        self::saveRegistry($root, $registry);
        FormatRegistry::clearCache();

        AuditLogger::log($root, 'external_app_install', 'apps/external/' . $safeFolder, 'ok', [
            'app_id'  => $appId,
            'version' => $newVersion,
            'format'  => $format,
            'source'  => !empty($meta['source_url']) ? 'url' : 'archive_upload'
        ]);

        return [
            'success'        => true,
            'status'         => 200,
            'archive_format' => $format,
            'stripped_files' => $strippedFiles,
            'app'            => [
                'id'         => $appId,
                'name'       => (string)($synth['name'] ?? $appId),
                'version'    => $newVersion,
                'folder'     => $safeFolder,
                'entry_html' => $htmlEntry,
                'rel_dir'    => 'apps/external/' . $safeFolder
            ]
        ];
    }

    /**
     * Downloads a supported archive bundle (`.zip`, `.tar`, `.tar.gz`, `.tar.bz2`, `.7z`)
     * from a validated public HTTPS URL (anti-SSRF, HTTPS-only, optional/mandatory SHA-256)
     * and installs it (SuperAdmin-only, SEC-2026-H11).
     */
    public static function installFromUrl(string $projectRoot, string $url, array $meta = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $cleanUrl = trim($url);
        if ($cleanUrl === '' || !preg_match('#^https?://#i', $cleanUrl)) {
            return ['success' => false, 'status' => 400, 'error' => 'A valid https:// archive URL is required.'];
        }
        $downloadFetcher = (isset($meta['_download_fetcher']) && is_callable($meta['_download_fetcher']))
            ? $meta['_download_fetcher']
            : null;
        if ($downloadFetcher === null && UrlValidator::resolveAndValidateUrl($cleanUrl) === null) {
            return ['success' => false, 'status' => 403, 'error' => 'Download URL blocked by SSRF security policy.'];
        }
        // SEC-2026-H11: Strictly forbid plaintext http:// downloads (HTTPS-only)
        if (!preg_match('#^https://#i', $cleanUrl)) {
            return ['success' => false, 'status' => 400, 'error' => 'HTTPS is strictly required for package and application downloads (http:// is forbidden).'];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $expectedSha = strtolower(trim((string)($meta['expected_sha256'] ?? ($meta['sha256'] ?? ''))));
        if ($expectedSha !== '' && !preg_match('/^[a-f0-9]{64}$/', $expectedSha)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid expected_sha256 checksum format (64 hex chars required).'];
        }
        if (!empty($meta['require_sha256']) && $expectedSha === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Archive rejected: SHA-256 checksum is mandatory under current integrity policy.'];
        }

        if ($downloadFetcher === null && !function_exists('curl_init')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP cURL extension is required for direct URL downloads.'];
        }

        $policy = self::getPolicy($root);
        $maxZipBytes = (int)$policy['max_zip_mb'] * 1048576;
        $tmpZip = ConfigStore::getStorageDir($root) . '/.app_dl_' . bin2hex(random_bytes(6)) . '.tmp';

        $currentUrl = $cleanUrl;
        $downloaded = false;
        $httpErr = '';
        if ($downloadFetcher !== null) {
            $dlOut = $downloadFetcher($cleanUrl, $tmpZip);
            if (is_array($dlOut) && !empty($dlOut['success']) && is_file($tmpZip) && filesize($tmpZip) > 0) {
                $downloaded = true;
            } else {
                $httpErr = is_array($dlOut) ? (string)($dlOut['error'] ?? 'mock download failed') : 'mock download failed';
            }
        } else {
            for ($hop = 0; $hop < 6; $hop++) {
                if (!preg_match('#^https://#i', $currentUrl)) {
                    @unlink($tmpZip);
                    return ['success' => false, 'status' => 400, 'error' => 'Redirect downgrade to non-HTTPS URL blocked.'];
                }
                $validated = UrlValidator::resolveAndValidateUrl($currentUrl);
                if ($validated === null) {
                    @unlink($tmpZip);
                    return ['success' => false, 'status' => 403, 'error' => 'Redirect target blocked by SSRF policy.'];
                }
                $fp = @fopen($tmpZip, 'wb');
                if (!$fp) {
                    return ['success' => false, 'status' => 500, 'error' => 'Unable to open temporary download file.'];
                }
                $locationHeader = '';
                $downloadedBytes = 0;
                $sizeLimitExceeded = false;
                $ch = curl_init($currentUrl);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
                curl_setopt($ch, CURLOPT_TIMEOUT, 180);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Atelier-WebOS/1.0');
                // SEC-2026-H11: Restrict cURL strictly to HTTPS
                if (defined('CURLPROTO_HTTPS')) {
                    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
                }
                // Pin hostname -> validated public IP to defeat DNS-rebinding TOCTOU
                $host = (string)$validated['host'];
                $port = (int)$validated['port'];
                $pinnedIp = (string)$validated['ips'][0];
                if (!filter_var($host, FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
                    $resolveIp = (strpos($pinnedIp, ':') !== false) ? "[{$pinnedIp}]" : $pinnedIp;
                    curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$resolveIp}"]);
                }
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$locationHeader) {
                    if (stripos($line, 'Location:') === 0) {
                        $locationHeader = trim(substr($line, 9));
                    }
                    return strlen($line);
                });
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use ($fp, &$downloadedBytes, &$sizeLimitExceeded, $maxZipBytes) {
                    $len = strlen($chunk);
                    $downloadedBytes += $len;
                    if ($downloadedBytes > $maxZipBytes) {
                        $sizeLimitExceeded = true;
                        return 0;
                    }
                    return (int)fwrite($fp, $chunk);
                });
                $ok = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $cerr = (string)curl_error($ch);
                curl_close($ch);
                fclose($fp);

                if ($sizeLimitExceeded) {
                    @unlink($tmpZip);
                    return ['success' => false, 'status' => 413, 'error' => "Remote archive exceeds configured {$policy['max_zip_mb']} MB safety cap."];
                }

                if ($code >= 300 && $code < 400 && $locationHeader !== '') {
                    $nextUrl = UrlValidator::resolveRedirectUrl($currentUrl, $locationHeader);
                    if ($nextUrl === null) {
                        @unlink($tmpZip);
                        return ['success' => false, 'status' => 403, 'error' => 'Invalid redirect URL.'];
                    }
                    if (!preg_match('#^https://#i', $nextUrl)) {
                        @unlink($tmpZip);
                        return ['success' => false, 'status' => 400, 'error' => 'Redirect downgrade to non-HTTPS URL blocked.'];
                    }
                    $currentUrl = $nextUrl;
                    continue;
                }
                if ($ok && $code >= 200 && $code < 300 && is_file($tmpZip) && filesize($tmpZip) > 0) {
                    $downloaded = true;
                } else {
                    $httpErr = $cerr !== '' ? $cerr : "HTTP {$code}";
                }
                break;
            }
        }

        if (!$downloaded) {
            @unlink($tmpZip);
            return ['success' => false, 'status' => 502, 'error' => 'Failed to download archive: ' . ($httpErr ?: 'unknown error')];
        }

        // SEC-2026-H11: Enforce SHA-256 verification whenever pinned/supplied
        if ($expectedSha !== '' && !PackageManagerService::verifyFileSha256($tmpZip, $expectedSha)) {
            @unlink($tmpZip);
            AuditLogger::log($root, 'ext_app_sha256_mismatch', basename($cleanUrl), 'blocked', [
                'expected' => substr($expectedSha, 0, 16)
            ]);
            return ['success' => false, 'status' => 400, 'error' => 'Integrity check failed: downloaded archive SHA-256 checksum does not match expected hash.'];
        }

        $urlPath = (string)(parse_url($currentUrl, PHP_URL_PATH) ?: '');
        $archiveName = basename($urlPath) ?: 'external-app.zip';

        $meta['source_url'] = $cleanUrl;
        unset($meta['_download_fetcher']);
        if (empty($meta['github_repo']) && preg_match('#^https://github\.com/([a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+)/#i', $cleanUrl, $gm)) {
            $meta['github_repo'] = $gm[1];
        }

        $res = self::installFromArchiveFile($root, $tmpZip, $archiveName, $meta);
        @unlink($tmpZip);
        return $res;
    }

    /**
     * Checks GitHub Releases API for newer versions of installed external apps.
     * NEVER auto-installs: stores detected updates as `pending_update` awaiting SuperAdmin approval.
     */
    public static function checkUpdates(string $projectRoot, ?string $onlyAppId = null, ?callable $httpFetcher = null): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }

        $listRes = self::listExternalApps($projectRoot);
        if (empty($listRes['success'])) {
            return $listRes;
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $registry = self::loadRegistry($root);
        $checked = 0;
        $updatesFound = [];
        $errors = [];

        foreach ($listRes['apps'] as $app) {
            $appId = (string)$app['id'];
            if ($onlyAppId !== null && $onlyAppId !== '' && $appId !== $onlyAppId) {
                continue;
            }
            $repo = self::sanitizeGithubRepo((string)($app['github_repo'] ?? ''));
            if ($repo === '') {
                continue;
            }

            $checked++;
            $apiUrl = "https://api.github.com/repos/{$repo}/releases/latest";
            $release = is_callable($httpFetcher) ? $httpFetcher($apiUrl, $app) : self::fetchGithubReleaseJson($apiUrl);
            if (!is_array($release) || empty($release['tag_name'])) {
                $errors[$appId] = 'Unable to query latest release for ' . $repo;
                continue;
            }

            $latestVer = ltrim(trim((string)$release['tag_name']), 'vV');
            $installedVer = ltrim(trim((string)($app['version'] ?? '0.0.0')), 'vV');

            $asset = self::selectWebZipAsset(
                is_array($release['assets'] ?? null) ? $release['assets'] : [],
                $appId,
                (string)($app['asset_pattern'] ?? '')
            );

            $now = time();
            $entry = is_array($registry[$appId] ?? null) ? $registry[$appId] : ['id' => $appId, 'folder' => $app['folder']];
            $entry['github_repo'] = $repo;
            $entry['last_checked_at'] = $now;

            if ($latestVer !== '' && version_compare($latestVer, $installedVer, '>')) {
                $assetSha256 = '';
                if (is_array($asset)) {
                    $rawDigest = trim((string)($asset['digest'] ?? ($asset['sha256'] ?? '')));
                    if (stripos($rawDigest, 'sha256:') === 0) {
                        $rawDigest = trim(substr($rawDigest, 7));
                    }
                    if (preg_match('/^[a-f0-9]{64}$/i', $rawDigest)) {
                        $assetSha256 = strtolower($rawDigest);
                    }
                }
                $pending = [
                    'version'      => $latestVer,
                    'tag_name'     => (string)$release['tag_name'],
                    'download_url' => $asset ? (string)$asset['browser_download_url'] : '',
                    'asset_name'   => $asset ? (string)$asset['name'] : '',
                    'asset_size'   => $asset ? (int)($asset['size'] ?? 0) : 0,
                    'sha256'       => $assetSha256,
                    'notes_url'    => (string)($release['html_url'] ?? "https://github.com/{$repo}/releases/latest"),
                    'published_at' => (string)($release['published_at'] ?? ''),
                    'checked_at'   => $now
                ];
                $entry['pending_update'] = $pending;
                $updatesFound[] = array_merge(['app_id' => $appId, 'current_version' => $installedVer], $pending);
            } else {
                $entry['pending_update'] = null;
            }
            $registry[$appId] = $entry;
        }

        self::saveRegistry($root, $registry);

        return [
            'success'       => true,
            'status'        => 200,
            'checked'       => $checked,
            'checked_count' => $checked,
            'updates_found' => count($updatesFound),
            'updates'       => $updatesFound,
            'errors'        => $errors
        ];
    }

    /**
     * Explicit SuperAdmin validation & installation of a pending upstream update
     * with HTTPS-only and SHA-256 integrity enforcement (SEC-2026-H11).
     */
    public static function approveUpdate(string $projectRoot, string $appId, array $opts = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $cleanId = trim($appId);
        $registry = self::loadRegistry($projectRoot);
        $entry = is_array($registry[$cleanId] ?? null) ? $registry[$cleanId] : null;
        $pending = ($entry && is_array($entry['pending_update'] ?? null)) ? $entry['pending_update'] : null;
        if (!$pending || empty($pending['download_url'])) {
            return ['success' => false, 'status' => 404, 'error' => 'No downloadable pending update found for this application.'];
        }
        $dlUrl = trim((string)$pending['download_url']);
        if (!preg_match('#^https://#i', $dlUrl)) {
            return ['success' => false, 'status' => 400, 'error' => 'Pending update download URL must use HTTPS.'];
        }

        $pkgPolicy = PackageManagerService::getPolicy($projectRoot);
        $requireSha = !empty($pkgPolicy['require_sha256']);
        $pinnedSha = strtolower(trim((string)($pending['sha256'] ?? '')));
        $optSha = strtolower(trim((string)($opts['expected_sha256'] ?? '')));
        if ($pinnedSha !== '' && $optSha !== '' && !hash_equals($pinnedSha, $optSha)) {
            return ['success' => false, 'status' => 400, 'error' => 'Provided SHA-256 checksum conflicts with the release manifest digest.'];
        }
        $expectedSha = ($pinnedSha !== '') ? $pinnedSha : $optSha;
        if ($requireSha && !preg_match('/^[a-f0-9]{64}$/', $expectedSha)) {
            return [
                'success' => false,
                'status'  => 400,
                'error'   => 'Update rejected: pending release has no verified SHA-256 checksum while require_sha256 policy is active.'
            ];
        }

        $installMeta = [
            'github_repo'         => (string)($entry['github_repo'] ?? ''),
            'asset_pattern'       => (string)($entry['asset_pattern'] ?? ''),
            'expected_sha256'     => $expectedSha,
            'require_sha256'      => $requireSha,
            'size_confirm_token'  => trim((string)($opts['size_confirm_token'] ?? '')),
            'strip_confirm_token' => trim((string)($opts['strip_confirm_token'] ?? '')),
            'strip_forbidden'     => !empty($opts['strip_forbidden'])
        ];
        if (isset($opts['_download_fetcher']) && is_callable($opts['_download_fetcher'])) {
            $installMeta['_download_fetcher'] = $opts['_download_fetcher'];
        }
        return self::installFromUrl($projectRoot, $dlUrl, $installMeta);
    }

    public static function dismissUpdate(string $projectRoot, string $appId): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $cleanId = trim($appId);
        $registry = self::loadRegistry($projectRoot);
        if (isset($registry[$cleanId]) && is_array($registry[$cleanId])) {
            $registry[$cleanId]['pending_update'] = null;
            self::saveRegistry($projectRoot, $registry);
        }
        return ['success' => true, 'status' => 200];
    }

    /**
     * Saves admin overrides (`config/external_apps.json`) and optional upstream update repo metadata.
     */
    public static function saveOverride(string $projectRoot, string $appId, array $input): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $cleanId = preg_replace('/[^a-zA-Z0-9_-]+/', '', trim($appId));
        if ($cleanId === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Valid app_id required.'];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $overrides = self::loadOverrides($root);
        $patch = is_array($input['override'] ?? null) ? $input['override'] : $input;
        $sanitized = [];

        if (isset($patch['icon']) && trim((string)$patch['icon']) !== '') {
            $iconVal = trim((string)$patch['icon']);
            if (strpos($iconVal, '..') === false && !preg_match('/^\s*(javascript|data)\s*:/i', $iconVal)) {
                $sanitized['icon'] = mb_substr($iconVal, 0, 128);
            }
        }
        if (isset($patch['category']) && trim((string)$patch['category']) !== '') {
            $cat = strtolower(preg_replace('/[^a-z0-9_-]/i', '', trim((string)$patch['category'])));
            if ($cat !== '') $sanitized['category'] = $cat;
        }
        if (array_key_exists('extensions', $patch)) {
            $rawExts = is_array($patch['extensions'])
                ? $patch['extensions']
                : preg_split('/[\s,;]+/', (string)$patch['extensions']);
            $cleanExts = [];
            foreach ((array)$rawExts as $e) {
                $ce = ltrim(strtolower(trim((string)$e)), '.');
                if ($ce !== '' && preg_match('/^[a-z0-9]{1,12}$/', $ce) && !FormatRegistry::isForbiddenExtension($ce)) {
                    $cleanExts[$ce] = true;
                }
            }
            if (!empty($cleanExts)) {
                $sanitized['extensions'] = array_keys($cleanExts);
            }
        }
        if (array_key_exists('vfsBridge', $patch)) {
            $sanitized['vfsBridge'] = (bool)$patch['vfsBridge'];
        }

        if (empty($sanitized)) {
            unset($overrides[$cleanId]);
        } else {
            $overrides[$cleanId] = $sanitized;
        }
        self::saveOverrides($root, $overrides);

        // Update optional upstream GitHub repo / asset pattern in registry
        $hasRepo = array_key_exists('github_repo', $input) || array_key_exists('github_repo', $patch);
        $hasPat = array_key_exists('asset_pattern', $input) || array_key_exists('asset_pattern', $patch);
        if ($hasRepo || $hasPat) {
            $registry = self::loadRegistry($root);
            $entry = is_array($registry[$cleanId] ?? null) ? $registry[$cleanId] : ['id' => $cleanId];
            if ($hasRepo) {
                $repoVal = array_key_exists('github_repo', $patch) ? $patch['github_repo'] : $input['github_repo'];
                $entry['github_repo'] = self::sanitizeGithubRepo((string)$repoVal);
            }
            if ($hasPat) {
                $patVal = array_key_exists('asset_pattern', $patch) ? $patch['asset_pattern'] : $input['asset_pattern'];
                $entry['asset_pattern'] = substr(trim((string)$patVal), 0, 80);
            }
            $registry[$cleanId] = $entry;
            self::saveRegistry($root, $registry);
        }

        FormatRegistry::clearCache();
        AuditLogger::log($root, 'external_app_override', $cleanId, 'ok');

        return [
            'success'  => true,
            'status'   => 200,
            'app_id'   => $cleanId,
            'override' => $sanitized
        ];
    }

    /**
     * Uninstalls a standalone external web app (strictly blocks native Atelier core apps).
     */
    public static function uninstallApp(string $projectRoot, string $appId): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $cleanId = trim($appId);
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $discovered = PluginDiscovery::getDiscoveredApps($root, true);
        if (!isset($discovered[$cleanId])) {
            return ['success' => false, 'status' => 404, 'error' => 'External app not found.'];
        }
        $info = $discovered[$cleanId];
        $m = $info['manifest'] ?? [];
        if (($info['distribution'] ?? '') !== 'standalone-web' && ($m['distribution'] ?? '') !== 'standalone-web') {
            return ['success' => false, 'status' => 403, 'error' => 'Core native applications cannot be uninstalled.'];
        }
        $htmlEntry = (string)($info['html_entry'] ?? ($m['entry']['html'] ?? ''));
        $relDir = $htmlEntry !== '' ? str_replace('\\', '/', dirname($htmlEntry)) : '';
        if ($relDir === '' || strpos($relDir, 'apps/') !== 0 || strpos($relDir, '..') !== false) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid external app path.'];
        }
        $absDir = realpath($root . '/' . $relDir);
        $appsRoot = realpath($root . '/apps');
        if (!$absDir || !$appsRoot || strpos(str_replace('\\', '/', $absDir), str_replace('\\', '/', $appsRoot) . '/') !== 0) {
            return ['success' => false, 'status' => 403, 'error' => 'Refused to delete path outside apps/.'];
        }

        self::rrmdir($absDir);
        $registry = self::loadRegistry($root);
        unset($registry[$cleanId]);
        self::saveRegistry($root, $registry);
        FormatRegistry::clearCache();
        AuditLogger::log($root, 'external_app_uninstall', $relDir, 'ok', ['app_id' => $cleanId]);

        return ['success' => true, 'status' => 200, 'app_id' => $cleanId];
    }

    public static function selectWebZipAsset(array $assets, string $appId, string $customPattern = '', ?array $allowedExtensions = null): ?array {
        $supportedExts = is_array($allowedExtensions)
            ? $allowedExtensions
            : (self::getSupportedArchiveFormats()['extensions'] ?? ['.zip']);
        if (empty($supportedExts)) {
            $supportedExts = ['.zip'];
        }
        $matchesSupportedExt = function (string $name) use ($supportedExts): bool {
            $ln = strtolower($name);
            foreach ($supportedExts as $ext) {
                $e = strtolower((string)$ext);
                if ($e !== '' && substr($ln, -strlen($e)) === $e) {
                    return true;
                }
            }
            return false;
        };

        $candidates = [];
        foreach ($assets as $a) {
            if (!is_array($a) || empty($a['name']) || empty($a['browser_download_url'])) continue;
            $name = (string)$a['name'];
            if (!$matchesSupportedExt($name)) continue;
            $candidates[] = $a;
        }
        if (empty($candidates)) return null;

        // Sort gently so .zip wins ties over .tar.gz/.tar.bz2/.7z while keeping original order otherwise
        usort($candidates, function ($a, $b) {
            $aZip = substr(strtolower((string)$a['name']), -4) === '.zip' ? 0 : 1;
            $bZip = substr(strtolower((string)$b['name']), -4) === '.zip' ? 0 : 1;
            return $aZip <=> $bZip;
        });

        if ($customPattern !== '') {
            foreach ($candidates as $a) {
                if (fnmatch(strtolower($customPattern), strtolower((string)$a['name']))) {
                    return $a;
                }
            }
        }
        // Prefer `*-web-*` / `*web*` / `*wasm*` over desktop OS bundles
        foreach ($candidates as $a) {
            $ln = strtolower((string)$a['name']);
            if (strpos($ln, 'web') !== false || strpos($ln, 'wasm') !== false) {
                return $a;
            }
        }
        foreach ($candidates as $a) {
            $ln = strtolower((string)$a['name']);
            if (!preg_match('/(windows|win64|macos|darwin|linux|arm64|x86_64|amd64|deb|rpm|msi)/i', $ln)) {
                return $a;
            }
        }
        return $candidates[0];
    }

    // -------------------------------------------------------------------------
    // MULTI-FORMAT ARCHIVE PRE-AUDIT & SAFE STAGING EXTRACTION HELPERS
    // -------------------------------------------------------------------------

    private static function normalizeArchiveEntryPath(string $rawName, bool &$isDir): string {
        $name = str_replace('\\', '/', $rawName);
        if ($name !== '' && substr($name, -1) === '/') {
            $isDir = true;
        }
        // Preserve leading `/` and Windows drive prefixes so absolute-path checks catch them!
        if ($name === '' || $name[0] === '/' || preg_match('#^[a-zA-Z]:/#', $name)) {
            return $name;
        }
        $name = (string)preg_replace('#^(?:\./)+#', '', $name);
        return $name;
    }

    /**
     * Validates a single archive entry against Zip-Slip, absolute paths, symlinks, server config,
     * forbidden executables, and configured hard size limits.
     *
     * @param callable|null $readHtaccessCallback Optional callback returning `.htaccess` contents (max 64KB)
     */
    private static function validateArchiveEntry(
        string $rawName,
        int $entrySize,
        bool $isDir,
        bool $isSymlink,
        array $policy,
        array &$state,
        ?callable $readHtaccessCallback = null
    ): ?array {
        $hardSingleBytes = (int)$policy['hard_single_entry_mb'] * 1048576;
        $hardTotalBytes = (int)$policy['hard_uncompressed_mb'] * 1048576;
        $maxEntries = (int)$policy['max_zip_entries'];

        $name = self::normalizeArchiveEntryPath($rawName, $isDir);
        if ($name === '' || $name === '.' || $name === './') {
            return null;
        }
        $state['entry_count']++;
        if ($state['entry_count'] > $maxEntries) {
            return ['success' => false, 'status' => 400, 'error' => "Archive entry count out of allowed bounds (max {$maxEntries})."];
        }
        if (strpos($name, "\0") !== false || preg_match('/[\x00-\x1f\x7f]/', $rawName) || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            return ['success' => false, 'status' => 400, 'error' => 'Unsafe archive entry detected.'];
        }
        // Security (AUD-2026-02): Block leading-dash entry paths to prevent CLI option injection in tar/7z
        if ($rawName !== '' && ($rawName[0] === '-' || $name[0] === '-')) {
            return ['success' => false, 'status' => 400, 'error' => 'Archive contains unsafe leading-dash entry path (blocked).'];
        }
        if ($name[0] === '/' || preg_match('#^[a-zA-Z]:/#', $name)) {
            return ['success' => false, 'status' => 400, 'error' => 'Archive contains absolute paths (blocked).'];
        }
        $parts = explode('/', trim($name, '/'));
        foreach ($parts as $seg) {
            if ($seg === '..') {
                return ['success' => false, 'status' => 400, 'error' => 'Archive contains path traversal (Zip-Slip blocked).'];
            }
        }
        if ($isSymlink) {
            return ['success' => false, 'status' => 400, 'error' => 'Archive contains symlinks (blocked for security).'];
        }

        $safeSize = max(0, $entrySize);
        if ($safeSize > $state['largest_entry_bytes']) {
            $state['largest_entry_bytes'] = $safeSize;
            $state['largest_entry_name'] = $name;
        }
        if ($safeSize > $hardSingleBytes) {
            return ['success' => false, 'status' => 400, 'error' => "Archive entry exceeds configured hard uncompressed limit ({$policy['hard_single_entry_mb']} MB Zip-Bomb blocked)."];
        }
        $state['declared_uncompressed'] += $safeSize;
        if ($state['declared_uncompressed'] > $hardTotalBytes) {
            return ['success' => false, 'status' => 400, 'error' => "Archive total uncompressed size exceeds configured hard ceiling ({$policy['hard_uncompressed_mb']} MB Zip-Bomb blocked)."];
        }

        if (!$isDir) {
            $bn = strtolower(basename($name));
            if (in_array($bn, ['.user.ini', '.htpasswd'], true)) {
                return ['success' => false, 'status' => 400, 'error' => "Forbidden web server configuration file ({$bn}) inside archive."];
            }
            if ($bn === '.htaccess') {
                $htContent = $readHtaccessCallback !== null ? (string)$readHtaccessCallback() : '';
                if ($htContent !== '' && self::isDangerousHtaccessContent($htContent)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Forbidden web server configuration file (.htaccess) inside archive.'];
                }
                // Benign standalone web bundle .htaccess: allowed during audit, ALWAYS stripped on extraction.
                return null;
            }
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if (in_array($ext, self::HARD_FORBIDDEN_SERVER_EXTS, true) || FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                return ['success' => false, 'status' => 400, 'error' => "Forbidden server-executable file (.{$ext}) inside archive: {$bn}"];
            }
            if (in_array($ext, self::STRIPPABLE_NON_WEB_EXTS, true)) {
                if (!isset($state['strippable_blocked'])) {
                    $state['strippable_blocked'] = [];
                }
                if (count($state['strippable_blocked']) < 200) {
                    $state['strippable_blocked'][] = $name;
                }
                $state['strippable_blocked_total'] = (int)($state['strippable_blocked_total'] ?? 0) + 1;
            }
        }

        $first = $parts[0] ?? '';
        if ($first !== '' && $first !== '__MACOSX') {
            $state['top_segments'][$first] = true;
        }
        return null;
    }

    private static function runCommandCapture(string $binary, array $args, int $maxStdoutBytes = 8388608): array {
        $cmdParts = [escapeshellarg($binary)];
        foreach ($args as $a) {
            $cmdParts[] = escapeshellarg((string)$a);
        }
        $cmd = implode(' ', $cmdParts);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            return ['code' => -1, 'stdout' => '', 'stderr' => 'Unable to execute archive binary.'];
        }
        @fclose($pipes[0]);
        $stdout = '';
        while (!feof($pipes[1])) {
            $chunk = fread($pipes[1], 65536);
            if ($chunk === false || $chunk === '') break;
            if (strlen($stdout) < $maxStdoutBytes) {
                $stdout .= substr($chunk, 0, $maxStdoutBytes - strlen($stdout));
            }
        }
        $stderr = (string)@stream_get_contents($pipes[2]);
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        $code = proc_close($proc);
        return ['code' => (int)$code, 'stdout' => $stdout, 'stderr' => trim($stderr)];
    }

    /**
     * Copies an archive file to a temp path bearing the exact extension required by `PharData`.
     */
    private static function copyToTypedTempArchive(string $projectRoot, string $archiveFilePath, string $format): ?string {
        $extMap = [
            'tar'     => '.tar',
            'tar.gz'  => '.tar.gz',
            'tar.bz2' => '.tar.bz2'
        ];
        $ext = $extMap[$format] ?? '.tar';
        $tmp = ConfigStore::getStorageDir($projectRoot) . '/.app_phar_' . bin2hex(random_bytes(6)) . $ext;
        if (!@copy($archiveFilePath, $tmp)) {
            return null;
        }
        return $tmp;
    }

    /**
     * Audits 100% of archive entries before extracting a single byte to disk.
     */
    private static function auditArchiveBeforeExtract(
        string $projectRoot,
        string $archiveFilePath,
        string $format,
        string $engine,
        array $policy
    ): array {
        $state = [
            'entry_count'              => 0,
            'declared_uncompressed'    => 0,
            'largest_entry_bytes'      => 0,
            'largest_entry_name'       => '',
            'top_segments'             => [],
            'strippable_blocked'       => [],
            'strippable_blocked_total' => 0
        ];

        if ($engine === 'php_zip') {
            $zip = new \ZipArchive();
            if ($zip->open($archiveFilePath) !== true) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or corrupted ZIP archive.'];
            }
            $numFiles = $zip->numFiles;
            if ($numFiles <= 0 || $numFiles > (int)$policy['max_zip_entries']) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => "Archive entry count out of allowed bounds (max {$policy['max_zip_entries']})."];
            }
            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) continue;
                $rawName = (string)($stat['name'] ?? '');
                $entrySize = max(0, (int)($stat['size'] ?? 0));
                $isDir = (substr(str_replace('\\', '/', $rawName), -1) === '/');
                $extAttr = (int)($stat['external_attributes'] ?? 0);
                $unixMode = ($extAttr >> 16) & 0170000;
                $isSymlink = ($unixMode === 0120000);
                $err = self::validateArchiveEntry(
                    $rawName,
                    $entrySize,
                    $isDir,
                    $isSymlink,
                    $policy,
                    $state,
                    function () use ($zip, $i): string {
                        return (string)$zip->getFromIndex($i, 65536);
                    }
                );
                if ($err !== null) {
                    $zip->close();
                    return $err;
                }
            }
            $zip->close();
        } elseif ($engine === 'php_phar') {
            $typedTmp = self::copyToTypedTempArchive($projectRoot, $archiveFilePath, $format);
            if ($typedTmp === null) {
                return ['success' => false, 'status' => 500, 'error' => 'Unable to prepare temporary archive for inspection.'];
            }
            try {
                $phar = new \PharData($typedTmp);
                $it = new \RecursiveIteratorIterator($phar, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $fi) {
                    $sub = str_replace('\\', '/', (string)$it->getSubPathName());
                    $isDir = $fi->isDir();
                    $isLink = $fi->isLink();
                    $size = $isDir ? 0 : max(0, (int)$fi->getSize());
                    $err = self::validateArchiveEntry(
                        $sub,
                        $size,
                        $isDir,
                        $isLink,
                        $policy,
                        $state,
                        function () use ($fi): string {
                            $fp = @fopen($fi->getPathname(), 'rb');
                            if (!$fp) return '';
                            $buf = (string)@fread($fp, 65536);
                            fclose($fp);
                            return $buf;
                        }
                    );
                    if ($err !== null) {
                        unset($fi, $it, $phar);
                        gc_collect_cycles();
                        @unlink($typedTmp);
                        return $err;
                    }
                }
                unset($fi, $it, $phar);
                gc_collect_cycles();
                @unlink($typedTmp);
            } catch (\Throwable $e) {
                unset($fi, $it, $phar);
                gc_collect_cycles();
                @unlink($typedTmp);
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or corrupted TAR archive: ' . $e->getMessage()];
            }
        } elseif ($engine === 'bin_tar') {
            $tarBin = BinaryLocator::find('tar');
            if ($tarBin === null) {
                return ['success' => false, 'status' => 500, 'error' => 'tar binary unavailable on server.'];
            }
            $flag = ($format === 'tar.gz') ? '-tzvf' : (($format === 'tar.bz2') ? '-tjvf' : '-tvf');
            $res = self::runCommandCapture($tarBin, [$flag, $archiveFilePath]);
            if ($res['code'] !== 0) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or unreadable TAR archive.'];
            }
            $entries = self::parseTarVerboseListing($res['stdout']);
            if (empty($entries)) {
                return ['success' => false, 'status' => 400, 'error' => 'Archive is empty or could not be parsed.'];
            }
            foreach ($entries as $ent) {
                $rawPath = (string)$ent['name'];
                $extractFlag = ($format === 'tar.gz') ? '-xzOf' : (($format === 'tar.bz2') ? '-xjOf' : '-xOf');
                $err = self::validateArchiveEntry(
                    $rawPath,
                    (int)$ent['size'],
                    !empty($ent['is_dir']),
                    !empty($ent['is_link']),
                    $policy,
                    $state,
                    function () use ($tarBin, $extractFlag, $archiveFilePath, $rawPath): string {
                        if ($rawPath === '' || $rawPath[0] === '-' || preg_match('/[\x00-\x1f\x7f]/', $rawPath)) {
                            return '';
                        }
                        $ht = self::runCommandCapture($tarBin, ['--no-wildcards', $extractFlag, $archiveFilePath, '--', $rawPath], 65536);
                        return $ht['code'] === 0 ? $ht['stdout'] : '';
                    }
                );
                if ($err !== null) {
                    return $err;
                }
            }
        } elseif ($engine === 'bin_7z') {
            $sevenZ = BinaryLocator::find('7z') ?: BinaryLocator::find('7za');
            if ($sevenZ === null) {
                return ['success' => false, 'status' => 500, 'error' => '7z binary unavailable on server.'];
            }
            // For `.tar.gz` / `.tar.bz2` handled via 7z, decompress outer stream into a temp .tar first so inner entries are audited!
            $targetForList = $archiveFilePath;
            $tempTarDir = null;
            if ($format === 'tar.gz' || $format === 'tar.bz2') {
                // Security (AUD-2026-28): Pre-check outer compressed stream declared size via `7z l -slt` before decompressing
                $hardTotalBytes = (int)$policy['hard_uncompressed_mb'] * 1048576;
                $outerList = self::runCommandCapture($sevenZ, ['l', '-slt', '--', $archiveFilePath]);
                if ($outerList['code'] === 0) {
                    foreach (self::parseSevenZSltListing($outerList['stdout']) as $oEnt) {
                        if ((int)($oEnt['size'] ?? 0) > $hardTotalBytes) {
                            return ['success' => false, 'status' => 400, 'error' => "Archive total uncompressed size exceeds configured hard ceiling ({$policy['hard_uncompressed_mb']} MB Zip-Bomb blocked)."];
                        }
                    }
                }
                $tempTarDir = ConfigStore::getStorageDir($projectRoot) . '/.app_7ztar_' . bin2hex(random_bytes(5));
                @mkdir($tempTarDir, 0755, true);
                $decRes = self::runCommandCapture($sevenZ, ['x', '-y', '-bd', '-o' . $tempTarDir, '--', $archiveFilePath]);
                if ($decRes['code'] !== 0) {
                    self::rrmdir($tempTarDir);
                    return ['success' => false, 'status' => 400, 'error' => 'Failed to inspect compressed TAR archive with 7z.'];
                }
                $innerFiles = glob($tempTarDir . '/*') ?: [];
                if (empty($innerFiles) || !is_file($innerFiles[0])) {
                    self::rrmdir($tempTarDir);
                    return ['success' => false, 'status' => 400, 'error' => 'Compressed archive did not yield a valid TAR stream.'];
                }
                if ((int)@filesize($innerFiles[0]) > $hardTotalBytes) {
                    self::rrmdir($tempTarDir);
                    return ['success' => false, 'status' => 400, 'error' => "Archive total uncompressed size exceeds configured hard ceiling ({$policy['hard_uncompressed_mb']} MB Zip-Bomb blocked)."];
                }
                $targetForList = $innerFiles[0];
            }

            $listRes = self::runCommandCapture($sevenZ, ['l', '-slt', '--', $targetForList]);
            if ($listRes['code'] !== 0) {
                if ($tempTarDir !== null) self::rrmdir($tempTarDir);
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or corrupted archive (7z inspection failed).'];
            }
            $entries = self::parseSevenZSltListing($listRes['stdout']);
            if (empty($entries)) {
                if ($tempTarDir !== null) self::rrmdir($tempTarDir);
                return ['success' => false, 'status' => 400, 'error' => 'Archive is empty or could not be parsed.'];
            }
            foreach ($entries as $ent) {
                if (!empty($ent['encrypted'])) {
                    if ($tempTarDir !== null) self::rrmdir($tempTarDir);
                    return ['success' => false, 'status' => 400, 'error' => 'Password-protected encrypted archives are not supported.'];
                }
                $rawPath = (string)$ent['name'];
                $err = self::validateArchiveEntry(
                    $rawPath,
                    (int)$ent['size'],
                    !empty($ent['is_dir']),
                    !empty($ent['is_link']),
                    $policy,
                    $state,
                    function () use ($sevenZ, $targetForList, $rawPath): string {
                        $ht = self::runCommandCapture($sevenZ, ['x', '-so', '-bd', '--', $targetForList, $rawPath], 65536);
                        return $ht['code'] === 0 ? $ht['stdout'] : '';
                    }
                );
                if ($err !== null) {
                    if ($tempTarDir !== null) self::rrmdir($tempTarDir);
                    return $err;
                }
            }
            if ($tempTarDir !== null) {
                self::rrmdir($tempTarDir);
            }
        }

        if ($state['entry_count'] <= 0) {
            return ['success' => false, 'status' => 400, 'error' => 'Archive contains no extractable entries.'];
        }

        return array_merge(['success' => true], $state);
    }

    /**
     * Parses `tar -tvf` / `bsdtar -tvf` listing lines into `[{ name, size, is_dir, is_link }]`.
     */
    public static function parseTarVerboseListing(string $stdout): array {
        $entries = [];
        $lines = preg_split('/\r\n|\r|\n/', $stdout) ?: [];
        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine);
            if ($line === '') continue;
            $typeChar = $line[0];
            if (!in_array($typeChar, ['-', 'd', 'l', 'h', 'b', 'c', 'p'], true)) {
                // Fail closed on unexpected non-empty tar listing lines (AUD-2026-02)
                return [];
            }
            // Match both GNU tar (`-rw-r--r-- owner/group 1234 2026-01-01 12:00 path`)
            // and BSD tar (`-rw-r--r--  0 owner group 1234 Jan  1 12:00 path` or `Jan  1  2026 path`)
            $size = 0;
            $name = '';
            if (preg_match('/^[a-zA-Z-]{10}[+@.]?\s+\S+\s+(\d+)\s+\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}(?::\d{2})?\s+(.+)$/', $line, $m)) {
                $size = (int)$m[1];
                $name = $m[2];
            } elseif (preg_match('/^[a-zA-Z-]{10}[+@.]?\s+\d+\s+\S+\s+\S+\s+(\d+)\s+[A-Za-z]{3}\s+\d{1,2}\s+(?:\d{2}:\d{2}|\d{4})\s+(.+)$/', $line, $m)) {
                $size = (int)$m[1];
                $name = $m[2];
            } else {
                // Fail closed: never skip unparseable lines so no unaudited entry can reach `tar -xf`
                return [];
            }
            $isLink = in_array($typeChar, ['l', 'h', 'b', 'c', 'p'], true);
            if ($isLink && strpos($name, ' -> ') !== false) {
                $name = explode(' -> ', $name, 2)[0];
            } elseif ($typeChar === 'h' && strpos($name, ' link to ') !== false) {
                $name = explode(' link to ', $name, 2)[0];
            }
            $entries[] = [
                'name'    => $name,
                'size'    => $size,
                'is_dir'  => ($typeChar === 'd') || (substr($name, -1) === '/'),
                'is_link' => $isLink
            ];
        }
        return $entries;
    }

    /**
     * Parses `7z l -slt` structured output into `[{ name, size, is_dir, is_link, encrypted }]`.
     */
    public static function parseSevenZSltListing(string $stdout): array {
        $entries = [];
        $parts = preg_split('/\r?\n-{10,}\r?\n/', $stdout, 2);
        $body = $parts[1] ?? $stdout;
        $blocks = preg_split('/\r?\n\r?\n/', trim($body)) ?: [];
        foreach ($blocks as $block) {
            $kv = [];
            foreach (preg_split('/\r?\n/', $block) ?: [] as $line) {
                $pos = strpos($line, ' = ');
                if ($pos === false) continue;
                $k = trim(substr($line, 0, $pos));
                $v = trim(substr($line, $pos + 3));
                $kv[$k] = $v;
            }
            if (empty($kv['Path'])) continue;
            $attrs = (string)($kv['Attributes'] ?? '');
            $mode = (string)($kv['Mode'] ?? '');
            $isDir = (($kv['Folder'] ?? '') === '+') || (stripos($attrs, 'D') !== false) || (isset($mode[0]) && $mode[0] === 'd');
            $isLink = !empty($kv['Symbolic Link'])
                || !empty($kv['Hard Link'])
                || (isset($mode[0]) && in_array($mode[0], ['l', 'b', 'c', 'p'], true))
                || (stripos($attrs, 'L') !== false);
            $entries[] = [
                'name'      => (string)$kv['Path'],
                'size'      => max(0, (int)($kv['Size'] ?? 0)),
                'is_dir'    => $isDir,
                'is_link'   => $isLink,
                'encrypted' => (($kv['Encrypted'] ?? '') === '+')
            ];
        }
        return $entries;
    }

    private static function isStrippableNonWebFile(string $basename): bool {
        $bn = strtolower(trim($basename));
        if ($bn === '') return false;
        $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
        if ($ext === '' || in_array($ext, self::HARD_FORBIDDEN_SERVER_EXTS, true) || FormatRegistry::hasForbiddenDoubleExtension($bn)) {
            return false;
        }
        return in_array($ext, self::STRIPPABLE_NON_WEB_EXTS, true);
    }

    /**
     * Extracts a pre-audited archive into `$stagingDir` while enforcing real-time or post-extract byte/symlink/htaccess invariants.
     */
    private static function extractArchiveToStaging(
        string $projectRoot,
        string $archiveFilePath,
        string $format,
        string $engine,
        string $stagingDir,
        int $effectiveSingleLimit,
        int $effectiveTotalLimit,
        int $maxEntries,
        bool $stripNonWeb = false
    ): array {
        $strippedFiles = [];

        if ($engine === 'php_zip') {
            $zip = new \ZipArchive();
            if ($zip->open($archiveFilePath) !== true) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or corrupted ZIP archive.'];
            }
            $totalExtractedBytes = 0;
            $numFiles = $zip->numFiles;
            for ($i = 0; $i < $numFiles; $i++) {
                $isDir = false;
                $name = self::normalizeArchiveEntryPath((string)$zip->getNameIndex($i), $isDir);
                if ($name === '' || $name === '.' || strpos($name, '__MACOSX/') === 0 || $name === '__MACOSX') continue;
                if (!$isDir && (strtolower(basename($name)) === '.htaccess' || ($stripNonWeb && self::isStrippableNonWebFile(basename($name))))) {
                    $strippedFiles[] = $name;
                    continue;
                }
                $destPath = $stagingDir . '/' . ltrim($name, '/');
                if ($isDir) {
                    @mkdir($destPath, 0755, true);
                    continue;
                }
                $parent = dirname($destPath);
                if (!is_dir($parent)) @mkdir($parent, 0755, true);
                $stream = $zip->getStream($zip->getNameIndex($i));
                if ($stream === false) continue;
                $outFp = @fopen($destPath, 'wb');
                if (!$outFp) {
                    fclose($stream);
                    continue;
                }
                $entryBytes = 0;
                $bombDetected = false;
                while (!feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false || $chunk === '') break;
                    $len = strlen($chunk);
                    $entryBytes += $len;
                    $totalExtractedBytes += $len;
                    if ($entryBytes > $effectiveSingleLimit || $totalExtractedBytes > $effectiveTotalLimit) {
                        $bombDetected = true;
                        break;
                    }
                    fwrite($outFp, $chunk);
                }
                fclose($outFp);
                fclose($stream);
                if ($bombDetected) {
                    $zip->close();
                    return ['success' => false, 'status' => 400, 'error' => 'Archive exceeded maximum allowed uncompressed size during extraction (Zip-Bomb blocked).'];
                }
            }
            $zip->close();
            return ['success' => true, 'stripped_files' => $strippedFiles];
        }

        if ($engine === 'php_phar') {
            $typedTmp = self::copyToTypedTempArchive($projectRoot, $archiveFilePath, $format);
            if ($typedTmp === null) {
                return ['success' => false, 'status' => 500, 'error' => 'Unable to prepare temporary archive for extraction.'];
            }
            $totalExtractedBytes = 0;
            try {
                $phar = new \PharData($typedTmp);
                $it = new \RecursiveIteratorIterator($phar, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $fi) {
                    $isDir = $fi->isDir();
                    $name = self::normalizeArchiveEntryPath((string)$it->getSubPathName(), $isDir);
                    if ($name === '' || $name === '.' || strpos($name, '__MACOSX/') === 0 || $name === '__MACOSX') continue;
                    if (!$isDir && (strtolower(basename($name)) === '.htaccess' || ($stripNonWeb && self::isStrippableNonWebFile(basename($name))))) {
                        $strippedFiles[] = $name;
                        continue;
                    }
                    $destPath = $stagingDir . '/' . ltrim($name, '/');
                    if ($isDir) {
                        @mkdir($destPath, 0755, true);
                        continue;
                    }
                    $parent = dirname($destPath);
                    if (!is_dir($parent)) @mkdir($parent, 0755, true);
                    $stream = @fopen($fi->getPathname(), 'rb');
                    if ($stream === false) continue;
                    $outFp = @fopen($destPath, 'wb');
                    if (!$outFp) {
                        fclose($stream);
                        continue;
                    }
                    $entryBytes = 0;
                    $bombDetected = false;
                    while (!feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false || $chunk === '') break;
                        $len = strlen($chunk);
                        $entryBytes += $len;
                        $totalExtractedBytes += $len;
                        if ($entryBytes > $effectiveSingleLimit || $totalExtractedBytes > $effectiveTotalLimit) {
                            $bombDetected = true;
                            break;
                        }
                        fwrite($outFp, $chunk);
                    }
                    fclose($outFp);
                    fclose($stream);
                    if ($bombDetected) {
                        unset($fi, $it, $phar);
                        gc_collect_cycles();
                        @unlink($typedTmp);
                        return ['success' => false, 'status' => 400, 'error' => 'Archive exceeded maximum allowed uncompressed size during extraction (Zip-Bomb blocked).'];
                    }
                }
                unset($fi, $it, $phar);
                gc_collect_cycles();
                @unlink($typedTmp);
                return ['success' => true, 'stripped_files' => $strippedFiles];
            } catch (\Throwable $e) {
                unset($fi, $it, $phar);
                gc_collect_cycles();
                @unlink($typedTmp);
                return ['success' => false, 'status' => 400, 'error' => 'Failed to extract TAR archive: ' . $e->getMessage()];
            }
        }

        if ($engine === 'bin_tar') {
            $tarBin = BinaryLocator::find('tar');
            if ($tarBin === null) {
                return ['success' => false, 'status' => 500, 'error' => 'tar binary unavailable on server.'];
            }
            $flag = ($format === 'tar.gz') ? '-xzf' : (($format === 'tar.bz2') ? '-xjf' : '-xf');
            $res = self::runCommandCapture($tarBin, ['--no-same-owner', '--no-same-permissions', $flag, $archiveFilePath, '-C', $stagingDir]);
            if ($res['code'] !== 0) {
                return ['success' => false, 'status' => 400, 'error' => 'Archive extraction failed (tar error).'];
            }
            return self::postVerifyStagingDirectory($stagingDir, $effectiveSingleLimit, $effectiveTotalLimit, $maxEntries, $stripNonWeb);
        }

        if ($engine === 'bin_7z') {
            $sevenZ = BinaryLocator::find('7z') ?: BinaryLocator::find('7za');
            if ($sevenZ === null) {
                return ['success' => false, 'status' => 500, 'error' => '7z binary unavailable on server.'];
            }
            if ($format === 'tar.gz' || $format === 'tar.bz2') {
                $tempTarDir = ConfigStore::getStorageDir($projectRoot) . '/.app_7zext_' . bin2hex(random_bytes(5));
                @mkdir($tempTarDir, 0755, true);
                $decRes = self::runCommandCapture($sevenZ, ['x', '-y', '-bd', '-o' . $tempTarDir, '--', $archiveFilePath]);
                $innerFiles = glob($tempTarDir . '/*') ?: [];
                if ($decRes['code'] !== 0 || empty($innerFiles) || !is_file($innerFiles[0])) {
                    self::rrmdir($tempTarDir);
                    return ['success' => false, 'status' => 400, 'error' => 'Failed to decompress TAR archive via 7z.'];
                }
                $res = self::runCommandCapture($sevenZ, ['x', '-y', '-bd', '-o' . $stagingDir, '--', $innerFiles[0]]);
                self::rrmdir($tempTarDir);
                if ($res['code'] !== 0) {
                    return ['success' => false, 'status' => 400, 'error' => 'Failed to extract inner TAR archive via 7z.'];
                }
            } else {
                $res = self::runCommandCapture($sevenZ, ['x', '-y', '-bd', '-o' . $stagingDir, '--', $archiveFilePath]);
                if ($res['code'] !== 0) {
                    return ['success' => false, 'status' => 400, 'error' => 'Archive extraction failed (7z error).'];
                }
            }
            return self::postVerifyStagingDirectory($stagingDir, $effectiveSingleLimit, $effectiveTotalLimit, $maxEntries, $stripNonWeb);
        }

        return ['success' => false, 'status' => 500, 'error' => 'No compatible extraction engine available.'];
    }

    /**
     * Defense-in-depth post-extraction verification for external binary extractors (`tar`, `7z`):
     * removes `__MACOSX`, `.htaccess`, and (when admin-approved) non-web scripts, rejects symlinks, PHP/server executables, or size overflow.
     */
    private static function postVerifyStagingDirectory(
        string $stagingDir,
        int $effectiveSingleLimit,
        int $effectiveTotalLimit,
        int $maxEntries,
        bool $stripNonWeb = false
    ): array {
        if (is_dir($stagingDir . '/__MACOSX')) {
            self::rrmdir($stagingDir . '/__MACOSX');
        }
        $strippedFiles = [];
        $totalBytes = 0;
        $count = 0;
        $realStaging = rtrim(str_replace('\\', '/', realpath($stagingDir) ?: $stagingDir), '/');

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stagingDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $fi) {
            $count++;
            if ($count > $maxEntries) {
                return ['success' => false, 'status' => 400, 'error' => "Extracted entry count exceeded limit ({$maxEntries})."];
            }
            $path = $fi->getPathname();
            if ($fi->isLink()) {
                return ['success' => false, 'status' => 400, 'error' => 'Archive extracted a symlink (blocked for security).'];
            }
            $realPath = str_replace('\\', '/', realpath($path) ?: $path);
            if (strpos($realPath, $realStaging . '/') !== 0) {
                return ['success' => false, 'status' => 400, 'error' => 'Extracted path escaped staging sandbox (blocked).'];
            }
            if ($fi->isDir()) continue;
            $bn = strtolower($fi->getFilename());
            $rel = ltrim(substr($realPath, strlen($realStaging)), '/');
            if ($bn === '.htaccess') {
                $htContent = (string)@file_get_contents($path, false, null, 0, 65536);
                @unlink($path);
                if (self::isDangerousHtaccessContent($htContent)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Forbidden web server configuration file (.htaccess) inside archive.'];
                }
                $strippedFiles[] = $rel;
                continue;
            }
            if (in_array($bn, ['.user.ini', '.htpasswd'], true)) {
                return ['success' => false, 'status' => 400, 'error' => "Forbidden web server configuration file ({$bn}) inside archive."];
            }
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if (in_array($ext, self::HARD_FORBIDDEN_SERVER_EXTS, true) || FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                return ['success' => false, 'status' => 400, 'error' => "Forbidden server-executable file (.{$ext}) inside archive: {$bn}"];
            }
            if (in_array($ext, self::STRIPPABLE_NON_WEB_EXTS, true)) {
                if (!$stripNonWeb) {
                    return ['success' => false, 'status' => 400, 'error' => "Forbidden non-web script/binary (.{$ext}) inside archive: {$bn}"];
                }
                @unlink($path);
                $strippedFiles[] = $rel;
                continue;
            }
            $sz = max(0, (int)$fi->getSize());
            $totalBytes += $sz;
            if ($sz > $effectiveSingleLimit || $totalBytes > $effectiveTotalLimit) {
                return ['success' => false, 'status' => 400, 'error' => 'Archive exceeded maximum allowed uncompressed size during extraction (Zip-Bomb blocked).'];
            }
        }
        return ['success' => true, 'stripped_files' => $strippedFiles];
    }

    private static function formatBytesSimple(int $bytes): string {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
        if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
        return $bytes . ' B';
    }

    private static function issueSizeConfirmationToken(string $sha256, int $maxEntryBytes, int $totalBytes): string {
        AuthManager::ensureSessionStarted();
        $now = time();
        $store = is_array($_SESSION['atelier_zip_size_confirm'] ?? null) ? $_SESSION['atelier_zip_size_confirm'] : [];
        // Prune expired tokens and cap table size
        foreach ($store as $k => $v) {
            if (!is_array($v) || (int)($v['expires_at'] ?? 0) < $now) {
                unset($store[$k]);
            }
        }
        if (count($store) >= 12) {
            $store = array_slice($store, -11, null, true);
        }
        $token = bin2hex(random_bytes(16));
        $store[$token] = [
            'sha256'          => $sha256,
            'max_entry_bytes' => $maxEntryBytes,
            'total_bytes'     => $totalBytes,
            'expires_at'      => $now + self::SIZE_CONFIRM_TTL_SECONDS
        ];
        $_SESSION['atelier_zip_size_confirm'] = $store;
        return $token;
    }

    private static function consumeSizeConfirmationToken(string $token, string $expectedSha256): ?array {
        AuthManager::ensureSessionStarted();
        $store = is_array($_SESSION['atelier_zip_size_confirm'] ?? null) ? $_SESSION['atelier_zip_size_confirm'] : [];
        if (!isset($store[$token]) || !is_array($store[$token])) {
            return null;
        }
        $entry = $store[$token];
        // One-time use: always consume immediately
        unset($store[$token]);
        $_SESSION['atelier_zip_size_confirm'] = $store;

        if ((int)($entry['expires_at'] ?? 0) < time()) {
            return null;
        }
        $storedSha = (string)($entry['sha256'] ?? '');
        if ($storedSha === '' || $expectedSha256 === '' || !hash_equals($storedSha, $expectedSha256)) {
            return null;
        }
        return $entry;
    }

    private static function issueStripConfirmationToken(string $sha256, int $blockedCount): string {
        AuthManager::ensureSessionStarted();
        $now = time();
        $store = is_array($_SESSION['atelier_zip_strip_confirm'] ?? null) ? $_SESSION['atelier_zip_strip_confirm'] : [];
        foreach ($store as $k => $v) {
            if (!is_array($v) || (int)($v['expires_at'] ?? 0) < $now) {
                unset($store[$k]);
            }
        }
        if (count($store) >= 12) {
            $store = array_slice($store, -11, null, true);
        }
        $token = bin2hex(random_bytes(16));
        $store[$token] = [
            'sha256'        => $sha256,
            'blocked_count' => $blockedCount,
            'expires_at'    => $now + self::SIZE_CONFIRM_TTL_SECONDS
        ];
        $_SESSION['atelier_zip_strip_confirm'] = $store;
        return $token;
    }

    private static function verifyStripConfirmationToken(string $token, string $expectedSha256, bool $consume = true): bool {
        AuthManager::ensureSessionStarted();
        $store = is_array($_SESSION['atelier_zip_strip_confirm'] ?? null) ? $_SESSION['atelier_zip_strip_confirm'] : [];
        if (!isset($store[$token]) || !is_array($store[$token])) {
            return false;
        }
        $entry = $store[$token];
        if ($consume) {
            unset($store[$token]);
            $_SESSION['atelier_zip_strip_confirm'] = $store;
        }
        if ((int)($entry['expires_at'] ?? 0) < time()) {
            return false;
        }
        $storedSha = (string)($entry['sha256'] ?? '');
        return ($storedSha !== '' && $expectedSha256 !== '' && hash_equals($storedSha, $expectedSha256));
    }

    /**
     * Checks whether a `.htaccess` file inside an external web app archive contains
     * server-execution or proxy directives (PHP/CGI handlers, php_value, ProxyPass, etc.).
     * Note: even benign `.htaccess` files are NEVER extracted onto disk inside `apps/external/`.
     */
    public static function isDangerousHtaccessContent(string $content): bool {
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/\b(ForceType|SetHandler|AddHandler|RemoveHandler|php_value|php_flag|php_admin_value|php_admin_flag|Action|ScriptAlias|SuexecUserGroup|PassEnv|Include|IncludeOptional|ProxyPass|ProxyPassMatch)\b/i', $line)) {
                return true;
            }
            if (preg_match('/\b(application\/x-httpd-|server-parsed|cgi-script)\b/i', $line)) {
                return true;
            }
            if (preg_match('/\bAddType\b.*\b(php|phtml|phar|cgi|pl|py|sh|exe)\b/i', $line)) {
                return true;
            }
            if (preg_match('/\bOptions\b.*\bExecCGI\b/i', $line)) {
                return true;
            }
            if (preg_match('/\bRewriteRule\b.*(\[[^\]]*\bP\b[^\]]*\]|https?:\/\/)/i', $line)) {
                return true;
            }
        }
        return false;
    }

    private static function sanitizeGithubRepo(string $raw): string {
        $v = trim($raw);
        if (preg_match('#^https?://github\.com/([a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+)#i', $v, $m)) {
            $v = $m[1];
        }
        $v = preg_replace('/\.git$/i', '', trim($v, '/'));
        return preg_match('/^[a-zA-Z0-9_.-]+\/[a-zA-Z0-9_.-]+$/', $v) ? $v : '';
    }

    private static function fetchGithubReleaseJson(string $apiUrl): ?array {
        $res = UrlValidator::safeCurlFetch($apiUrl, [
            'method'           => 'GET',
            'headers'          => ['Accept: application/vnd.github+json'],
            'connect_timeout'  => 5,
            'timeout'          => 12,
            'follow_redirects' => false,
            'user_agent'       => 'Atelier-WebOS/1.0',
            'max_bytes'        => 1024 * 1024
        ]);
        if (empty($res['success']) || (int)($res['status_code'] ?? 0) !== 200 || !is_string($res['body'] ?? null)) {
            return null;
        }
        $json = @json_decode($res['body'], true);
        return is_array($json) ? $json : null;
    }

    private static function copyDir(string $src, string $dst): void {
        @mkdir($dst, 0755, true);
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $fi) {
            $rel = substr($fi->getPathname(), strlen($src));
            $target = $dst . $rel;
            if ($fi->isDir()) {
                @mkdir($target, 0755, true);
            } else {
                @copy($fi->getPathname(), $target);
            }
        }
    }
}
