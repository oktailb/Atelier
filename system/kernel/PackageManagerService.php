<?php
/**
 * Atelier by GallusTech - Unified Package Manager Service (Phase I — Lot 2)
 *
 * Unifies lifecycle management across:
 *   - Atelier Core (delegating status to SystemUpdateService)
 *   - External Web/WASM Applications (`apps/external/`, delegating to ExternalAppManager)
 *   - Community Themes (`themes/<slug>/` with strict CSS/font/image whitelist)
 *   - Signed Package Catalog Sources (JSON manifests, mandatory SHA-256, optional Ed25519 verification)
 *   - Release Channels (`stable` | `beta` | `main`), Prerequisite Verification & Batch Updates
 */

namespace Atelier\Kernel;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\UrlValidator;

class PackageManagerService {

    public const VALID_CHANNELS = ['stable', 'beta', 'main'];

    /** Strictly safe static asset extensions allowed inside community theme archives */
    private const THEME_ALLOWED_EXTS = [
        'css', 'json', 'txt', 'md', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'woff', 'woff2', 'ttf', 'otf'
    ];

    private const MAX_THEME_ARCHIVE_BYTES = 15728640; // 15 MB
    private const MAX_THEME_UNCOMPRESSED_BYTES = 31457280; // 30 MB
    private const MAX_THEME_ENTRIES = 200;

    private static function getPolicyPath(string $projectRoot): string {
        return ConfigStore::getStorageDir($projectRoot) . '/package_policy.json';
    }

    private static function getThemesRegistryPath(string $projectRoot): string {
        return ConfigStore::getStorageDir($projectRoot) . '/installed_themes.json';
    }

    public static function getDefaultPolicy(): array {
        return [
            'release_channel'   => 'stable',
            'require_sha256'    => true,
            'require_signature' => false,
            'catalog_sources'   => []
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

    public static function sanitizePolicy(array $input, ?array $base = null): array {
        $cur = is_array($base) ? array_merge(self::getDefaultPolicy(), $base) : self::getDefaultPolicy();
        $channel = strtolower(trim((string)($input['release_channel'] ?? $cur['release_channel'])));
        if (!in_array($channel, self::VALID_CHANNELS, true)) {
            $channel = 'stable';
        }
        $requireSha = array_key_exists('require_sha256', $input)
            ? (bool)$input['require_sha256']
            : (bool)$cur['require_sha256'];
        $requireSig = array_key_exists('require_signature', $input)
            ? (bool)$input['require_signature']
            : (bool)$cur['require_signature'];

        $rawSources = array_key_exists('catalog_sources', $input) ? $input['catalog_sources'] : $cur['catalog_sources'];
        $cleanSources = [];
        $seenUrls = [];
        if (is_array($rawSources)) {
            foreach ($rawSources as $idx => $src) {
                if (!is_array($src)) continue;
                $url = trim((string)($src['url'] ?? ''));
                if ($url === '' || !preg_match('#^https://#i', $url)) continue;
                if (isset($seenUrls[$url])) continue;
                $seenUrls[$url] = true;
                $id = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower(trim((string)($src['id'] ?? ''))));
                $id = trim((string)$id, '-_');
                if ($id === '') {
                    $id = 'catalog-' . ($idx + 1);
                }
                $name = trim((string)($src['name'] ?? $id));
                if ($name === '') $name = $id;
                $pubKey = str_replace("\r\n", "\n", trim((string)($src['public_key'] ?? '')));
                $cleanSources[] = [
                    'id'         => substr($id, 0, 48),
                    'name'       => substr($name, 0, 80),
                    'url'        => substr($url, 0, 512),
                    'enabled'    => array_key_exists('enabled', $src) ? (bool)$src['enabled'] : true,
                    // SEC-2026-H11: Allow up to 2048 bytes so full PEM SPKI P-384/P-521 keys (267+ bytes) are never truncated
                    'public_key' => substr($pubKey, 0, 2048)
                ];
                if (count($cleanSources) >= 20) break;
            }
        }

        return [
            'release_channel'   => $channel,
            'require_sha256'    => $requireSha,
            'require_signature' => $requireSig,
            'catalog_sources'   => $cleanSources
        ];
    }

    public static function savePolicy(string $projectRoot, array $input): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');

        // Validate every submitted catalog URL against SSRF before persisting
        if (isset($input['catalog_sources']) && is_array($input['catalog_sources'])) {
            foreach ($input['catalog_sources'] as $src) {
                if (!is_array($src)) continue;
                $u = trim((string)($src['url'] ?? ''));
                if ($u === '') continue;
                if (!preg_match('#^https://#i', $u)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Catalog sources must use HTTPS URLs.'];
                }
                if (!UrlValidator::isSafePublicUrl($u)) {
                    return ['success' => false, 'status' => 403, 'error' => 'Catalog URL blocked by SSRF security policy.'];
                }
            }
        }

        $policy = self::sanitizePolicy($input, self::getPolicy($root));
        $path = self::getPolicyPath($root);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to write package policy.'];
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return ['success' => false, 'status' => 500, 'error' => 'Failed to commit package policy.'];
        }
        @chmod($path, 0600);

        AuditLogger::log($root, 'package_policy_save', 'packages', 'ok', [
            'release_channel'   => $policy['release_channel'],
            'require_sha256'    => $policy['require_sha256'],
            'require_signature' => $policy['require_signature'],
            'sources_count'     => count($policy['catalog_sources'])
        ]);

        return ['success' => true, 'status' => 200, 'policy' => $policy];
    }

    // -------------------------------------------------------------------------
    // ENVIRONMENT, RELEASE CHANNELS & PREREQUISITES
    // -------------------------------------------------------------------------

    public static function getAtelierCoreVersion(string $projectRoot): string {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $buildInfo = $root . '/BUILD_INFO.json';
        if (is_file($buildInfo)) {
            $bi = @json_decode((string)@file_get_contents($buildInfo), true);
            if (is_array($bi) && !empty($bi['version'])) {
                return ltrim(trim((string)$bi['version']), 'vV');
            }
        }
        return '2.0.0';
    }

    public static function getEnvironmentSnapshot(string $projectRoot): array {
        $exts = array_map('strtolower', get_loaded_extensions());
        sort($exts);
        $archiveCaps = ExternalAppManager::getSupportedArchiveFormats();
        return [
            'php_version'       => PHP_VERSION,
            'atelier_version'   => self::getAtelierCoreVersion($projectRoot),
            'sodium_available'  => function_exists('sodium_crypto_sign_verify_detached'),
            'archive_formats'   => $archiveCaps,
            'loaded_extensions' => $exts
        ];
    }

    /**
     * Checks whether a package version/channel tag is eligible under the active instance release channel.
     */
    public static function matchesReleaseChannel(string $version, string $instanceChannel, ?string $pkgChannel = null): bool {
        $ch = in_array($instanceChannel, self::VALID_CHANNELS, true) ? $instanceChannel : 'stable';
        $declared = $pkgChannel !== null ? strtolower(trim($pkgChannel)) : '';
        if ($declared !== '' && in_array($declared, self::VALID_CHANNELS, true)) {
            if ($ch === 'stable') return $declared === 'stable';
            if ($ch === 'beta') return in_array($declared, ['stable', 'beta'], true);
            return true;
        }
        $v = strtolower(trim($version));
        $isMain = (bool)preg_match('/(-dev|nightly|main|edge|canary)/i', $v);
        $isPre = (bool)preg_match('/-(alpha|beta|rc)[0-9._-]*/i', $v);
        if ($ch === 'stable') {
            return !$isMain && !$isPre;
        }
        if ($ch === 'beta') {
            return !$isMain;
        }
        return true;
    }

    /**
     * Evaluates compatibility prerequisites (`php`, `atelier_min`, `extensions`, `archive_format`).
     */
    public static function checkPrerequisites(array $requires, string $projectRoot): array {
        $env = self::getEnvironmentSnapshot($projectRoot);
        $checks = [];
        $unmet = [];

        if (!empty($requires['php'])) {
            $reqPhp = ltrim(trim((string)$requires['php']), '>=< vV');
            $ok = $reqPhp === '' || version_compare($env['php_version'], $reqPhp, '>=');
            $checks[] = ['kind' => 'php', 'required' => '>=' . $reqPhp, 'actual' => $env['php_version'], 'ok' => $ok];
            if (!$ok) $unmet[] = "PHP >= {$reqPhp} required (server has {$env['php_version']})";
        }

        if (!empty($requires['atelier_min'])) {
            $reqCore = ltrim(trim((string)$requires['atelier_min']), '>=< vV');
            $ok = $reqCore === '' || version_compare($env['atelier_version'], $reqCore, '>=');
            $checks[] = ['kind' => 'atelier_min', 'required' => '>=' . $reqCore, 'actual' => $env['atelier_version'], 'ok' => $ok];
            if (!$ok) $unmet[] = "Atelier >= {$reqCore} required (installed {$env['atelier_version']})";
        }

        if (!empty($requires['extensions']) && is_array($requires['extensions'])) {
            $loadedMap = array_flip($env['loaded_extensions']);
            foreach ($requires['extensions'] as $ext) {
                $e = strtolower(trim((string)$ext));
                if ($e === '') continue;
                $ok = isset($loadedMap[$e]) || extension_loaded($e);
                $checks[] = ['kind' => 'extension', 'required' => $e, 'actual' => $ok ? 'loaded' : 'missing', 'ok' => $ok];
                if (!$ok) $unmet[] = "PHP extension '{$e}' is missing";
            }
        }

        if (!empty($requires['archive_format'])) {
            $fmt = strtolower(trim((string)$requires['archive_format']));
            $fmtInfo = $env['archive_formats']['formats'][$fmt] ?? null;
            $ok = !empty($fmtInfo['supported']);
            $checks[] = ['kind' => 'archive_format', 'required' => $fmt, 'actual' => $ok ? ($fmtInfo['engine'] ?? 'ok') : 'unsupported', 'ok' => $ok];
            if (!$ok) $unmet[] = "Archive format '.{$fmt}' is not supported on this server";
        }

        return [
            'compatible' => empty($unmet),
            'checks'     => $checks,
            'unmet'      => $unmet
        ];
    }

    // -------------------------------------------------------------------------
    // INTEGRITY: SHA-256 & ED25519 SIGNATURE VERIFICATION
    // -------------------------------------------------------------------------

    public static function verifyFileSha256(string $filePath, string $expectedHex): bool {
        $clean = strtolower(trim($expectedHex));
        if (!preg_match('/^[a-f0-9]{64}$/', $clean) || !is_file($filePath) || !is_readable($filePath)) {
            return false;
        }
        $actual = @hash_file('sha256', $filePath);
        return is_string($actual) && hash_equals($clean, strtolower($actual));
    }

    private static function ksortRecursive(&$arr): void {
        if (!is_array($arr)) return;
        $isAssoc = array_keys($arr) !== range(0, count($arr) - 1);
        if ($isAssoc) {
            ksort($arr);
        }
        foreach ($arr as &$v) {
            if (is_array($v)) {
                self::ksortRecursive($v);
            }
        }
        unset($v);
    }

    public static function canonicalizeCatalogPayload(array $catalog): string {
        $copy = $catalog;
        unset($copy['signature']);
        self::ksortRecursive($copy);
        return (string)json_encode($copy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function decodeKeyOrSig(string $encoded, int $expectedBytes): ?string {
        $s = trim($encoded);
        if ($s === '') return null;
        if (preg_match('/^[a-fA-F0-9]+$/', $s) && strlen($s) === ($expectedBytes * 2)) {
            $bin = @hex2bin($s);
            return (is_string($bin) && strlen($bin) === $expectedBytes) ? $bin : null;
        }
        $bin = @base64_decode($s, true);
        if (is_string($bin) && strlen($bin) === $expectedBytes) {
            return $bin;
        }
        return null;
    }

    /**
     * Verifies a detached signature over a canonicalized catalog manifest.
     * Supports CNSA-aligned ECDSA P-384 / P-521 (`sig_alg: 'ecdsa-p384-sha384'` / `'ecdsa-p521-sha512'`, PEM SPKI)
     * as well as legacy Ed25519 signatures (AUD-J-15).
     */
    public static function verifyCatalogSignature(array $catalog, string $publicKeyEncoded): array {
        $sigEncoded = trim((string)($catalog['signature'] ?? ''));
        if ($sigEncoded === '') {
            return ['verified' => false, 'status' => 'unsigned', 'reason' => 'Catalog manifest is not signed.'];
        }
        $pkTrim = trim($publicKeyEncoded);
        if ($pkTrim === '') {
            return ['verified' => false, 'status' => 'no_public_key', 'reason' => 'No public key configured for this catalog source.'];
        }

        $sigAlg = strtolower(trim((string)($catalog['sig_alg'] ?? '')));
        $isEcdsaHigh = in_array($sigAlg, ['ecdsa-p384-sha384', 'ecdsa-p521-sha512'], true)
            || strpos($pkTrim, '-----BEGIN PUBLIC KEY-----') !== false;

        if ($isEcdsaHigh) {
            if (!function_exists('openssl_verify') || !function_exists('openssl_pkey_get_public')) {
                return ['verified' => false, 'status' => 'openssl_unavailable', 'reason' => 'PHP OpenSSL extension is required to verify ECDSA P-384/P-521 catalog signatures.'];
            }
            $pubKey = @openssl_pkey_get_public($pkTrim);
            if ($pubKey === false) {
                return ['verified' => false, 'status' => 'malformed_key_or_sig', 'reason' => 'Invalid PEM public key for ECDSA catalog signature.'];
            }
            $details = @openssl_pkey_get_details($pubKey);
            $bits = is_array($details) ? (int)($details['bits'] ?? 0) : 0;
            $keyType = is_array($details) ? (int)($details['type'] ?? -1) : -1;
            if ($keyType !== OPENSSL_KEYTYPE_EC || $bits < 384) {
                return ['verified' => false, 'status' => 'weak_key_rejected', 'reason' => 'ECDSA catalog public key must be >= 384 bits (P-384 or P-521).'];
            }
            if ($sigAlg === 'ecdsa-p521-sha512' && $bits < 521) {
                return ['verified' => false, 'status' => 'alg_key_mismatch', 'reason' => 'Catalog declares ecdsa-p521-sha512 but pinned public key is smaller than 521 bits.'];
            }
            if ($sigAlg === 'ecdsa-p384-sha384' && $bits !== 384) {
                return ['verified' => false, 'status' => 'alg_key_mismatch', 'reason' => 'Catalog declares ecdsa-p384-sha384 but pinned public key is not P-384.'];
            }
            $sigBin = @base64_decode($sigEncoded, true);
            if (!is_string($sigBin) || strlen($sigBin) < 64) {
                return ['verified' => false, 'status' => 'malformed_key_or_sig', 'reason' => 'Invalid base64 DER ECDSA signature encoding.'];
            }
            $canonical = self::canonicalizeCatalogPayload($catalog);
            $opensslAlg = ($sigAlg === 'ecdsa-p521-sha512' || $bits >= 521) ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA384;
            $ok = @openssl_verify($canonical, $sigBin, $pubKey, $opensslAlg);
            return ($ok === 1)
                ? ['verified' => true, 'status' => 'verified', 'alg' => ($opensslAlg === OPENSSL_ALGO_SHA512 ? 'ecdsa-p521-sha512' : 'ecdsa-p384-sha384'), 'reason' => 'ECDSA >=384-bit signature valid.']
                : ['verified' => false, 'status' => 'invalid_signature', 'reason' => 'ECDSA signature mismatch (tampered or wrong key).'];
        }

        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return ['verified' => false, 'status' => 'sodium_unavailable', 'reason' => 'PHP ext-sodium is not available on this server.'];
        }
        $pkLen = defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES') ? SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES : 32;
        $sigLen = defined('SODIUM_CRYPTO_SIGN_BYTES') ? SODIUM_CRYPTO_SIGN_BYTES : 64;
        $pkBin = self::decodeKeyOrSig($pkTrim, $pkLen);
        $sigBin = self::decodeKeyOrSig($sigEncoded, $sigLen);
        if ($pkBin === null || $sigBin === null) {
            return ['verified' => false, 'status' => 'malformed_key_or_sig', 'reason' => 'Invalid Ed25519 public key or signature encoding.'];
        }
        $canonical = self::canonicalizeCatalogPayload($catalog);
        $ok = false;
        try {
            $ok = sodium_crypto_sign_verify_detached($sigBin, $canonical, $pkBin);
        } catch (\Throwable $e) {
            return ['verified' => false, 'status' => 'verify_error', 'reason' => 'Signature verification threw an error.'];
        }
        return $ok
            ? ['verified' => true, 'status' => 'verified', 'alg' => 'ed25519', 'reason' => 'Ed25519 signature valid.']
            : ['verified' => false, 'status' => 'invalid_signature', 'reason' => 'Ed25519 signature mismatch (tampered or wrong key).'];
    }

    // -------------------------------------------------------------------------
    // COMMUNITY THEMES LIFECYCLE (`themes/<slug>/`)
    // -------------------------------------------------------------------------

    private static function loadThemesRegistry(string $projectRoot): array {
        $path = self::getThemesRegistryPath($projectRoot);
        if (!is_file($path)) return [];
        $dec = @json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : [];
    }

    private static function saveThemesRegistry(string $projectRoot, array $reg): bool {
        $path = self::getThemesRegistryPath($projectRoot);
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        return @file_put_contents($path, json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
    }

    public static function listThemes(string $projectRoot): array {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $themesDir = $root . '/themes';
        $reg = self::loadThemesRegistry($root);
        $items = [];

        if (is_dir($themesDir)) {
            foreach ((@scandir($themesDir) ?: []) as $entry) {
                if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
                $full = $themesDir . '/' . $entry;
                if (!is_dir($full) || !is_file($full . '/theme.css')) continue;
                $meta = [];
                if (is_file($full . '/theme.json')) {
                    $m = @json_decode((string)@file_get_contents($full . '/theme.json'), true);
                    if (is_array($m)) $meta = $m;
                }
                $regEntry = is_array($reg[$entry] ?? null) ? $reg[$entry] : null;
                $items[] = [
                    'id'           => $entry,
                    'name'         => (string)($meta['name'] ?? ($regEntry['name'] ?? ucwords(str_replace(['-', '_'], ' ', $entry)))),
                    'version'      => (string)($meta['version'] ?? ($regEntry['version'] ?? '1.0.0')),
                    'author'       => (string)($meta['author'] ?? ($regEntry['author'] ?? ($regEntry ? 'Community' : 'Atelier Core'))),
                    'description'  => (string)($meta['description'] ?? ($regEntry['description'] ?? '')),
                    'builtin'      => ($regEntry === null),
                    'installed_at' => $regEntry ? (int)($regEntry['installed_at'] ?? 0) : null
                ];
            }
        }
        usort($items, static fn($a, $b) => strcmp($a['id'], $b['id']));
        return $items;
    }

    /**
     * Installs or updates a community theme from a `.zip` archive into `themes/<slug>/`.
     * Enforces strict asset whitelist (CSS/JSON/images/fonts only; zero PHP/JS/HTML/symlinks).
     */
    public static function installThemeFromArchive(string $projectRoot, string $archivePath, string $archiveName = 'theme.zip', array $meta = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        if (!is_file($archivePath) || !is_readable($archivePath)) {
            return ['success' => false, 'status' => 400, 'error' => 'Theme archive not found or unreadable.'];
        }
        $sz = (int)@filesize($archivePath);
        if ($sz <= 0 || $sz > self::MAX_THEME_ARCHIVE_BYTES) {
            return ['success' => false, 'status' => 400, 'error' => 'Theme archive exceeds 15 MB limit.'];
        }
        if (!class_exists('\ZipArchive')) {
            return ['success' => false, 'status' => 400, 'error' => 'PHP ZipArchive extension is required for theme installation.'];
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $zip = new \ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid or corrupted theme ZIP archive.'];
        }

        $num = $zip->numFiles;
        if ($num <= 0 || $num > self::MAX_THEME_ENTRIES) {
            $zip->close();
            return ['success' => false, 'status' => 400, 'error' => 'Theme archive entry count out of allowed bounds.'];
        }

        $topSegments = [];
        $totalUncomp = 0;
        for ($i = 0; $i < $num; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) continue;
            $raw = str_replace('\\', '/', (string)($stat['name'] ?? ''));
            $norm = ltrim($raw, '/');
            $norm = (string)preg_replace('#^\./+#', '', $norm);
            if ($norm === '' || strpos($norm, '__MACOSX/') === 0 || $norm === '__MACOSX') continue;
            $isDir = substr($norm, -1) === '/';
            $clean = rtrim($norm, '/');
            if ($clean === '') continue;

            if (preg_match('/[\x00-\x1f\x7f]/', $clean) || preg_match('/^[a-zA-Z]:/', $clean)) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => 'Unsafe path in theme archive.'];
            }
            $parts = explode('/', $clean);
            foreach ($parts as $seg) {
                if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                    $zip->close();
                    return ['success' => false, 'status' => 400, 'error' => 'Hidden file or path traversal blocked in theme archive.'];
                }
            }
            $extAttr = (int)($stat['external_attributes'] ?? 0);
            if ((($extAttr >> 16) & 0170000) === 0120000) {
                $zip->close();
                return ['success' => false, 'status' => 400, 'error' => 'Symlinks are forbidden inside theme archives.'];
            }
            $topSegments[$parts[0]] = true;
            if (!$isDir) {
                $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
                if (!in_array($ext, self::THEME_ALLOWED_EXTS, true)) {
                    $zip->close();
                    return ['success' => false, 'status' => 400, 'error' => "Disallowed file type (.{$ext}) inside theme archive: " . basename($clean)];
                }
                $totalUncomp += max(0, (int)($stat['size'] ?? 0));
                if ($totalUncomp > self::MAX_THEME_UNCOMPRESSED_BYTES) {
                    $zip->close();
                    return ['success' => false, 'status' => 400, 'error' => 'Theme archive exceeds 30 MB uncompressed limit.'];
                }
            }
        }

        $staging = ConfigStore::getStorageDir($root) . '/.theme_staging_' . bin2hex(random_bytes(5));
        @mkdir($staging, 0755, true);

        $extractedTotal = 0;
        for ($i = 0; $i < $num; $i++) {
            $raw = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            $norm = ltrim((string)preg_replace('#^\./+#', '', ltrim($raw, '/')), '/');
            if ($norm === '' || strpos($norm, '__MACOSX/') === 0 || $norm === '__MACOSX') continue;
            $isDir = substr($norm, -1) === '/';
            $clean = rtrim($norm, '/');
            if ($clean === '') continue;
            $dest = $staging . '/' . $clean;
            if ($isDir) {
                @mkdir($dest, 0755, true);
                continue;
            }
            @mkdir(dirname($dest), 0755, true);
            $st = $zip->getStream($zip->getNameIndex($i));
            if (!$st) continue;
            $fp = @fopen($dest, 'wb');
            if (!$fp) {
                @fclose($st);
                continue;
            }
            while (!feof($st)) {
                $chunk = fread($st, 8192);
                if ($chunk === false || $chunk === '') break;
                $extractedTotal += strlen($chunk);
                if ($extractedTotal > self::MAX_THEME_UNCOMPRESSED_BYTES) {
                    @fclose($fp);
                    @fclose($st);
                    $zip->close();
                    self::rrmdir($staging);
                    return ['success' => false, 'status' => 400, 'error' => 'Theme archive exceeded uncompressed cap during extraction.'];
                }
                fwrite($fp, $chunk);
            }
            @fclose($fp);
            @fclose($st);
        }
        $zip->close();

        $sourceDir = $staging;
        $suggested = preg_replace('/\.zip$/i', '', basename($archiveName));
        if (count($topSegments) === 1) {
            $onlyTop = (string)array_key_first($topSegments);
            if (is_dir($staging . '/' . $onlyTop)) {
                $sourceDir = $staging . '/' . $onlyTop;
                $suggested = $onlyTop;
            }
        }

        if (!is_file($sourceDir . '/theme.css') || (int)@filesize($sourceDir . '/theme.css') <= 0) {
            self::rrmdir($staging);
            return ['success' => false, 'status' => 400, 'error' => 'Theme archive must contain a non-empty theme.css file.'];
        }

        $themeMeta = [];
        if (is_file($sourceDir . '/theme.json')) {
            $tm = @json_decode((string)@file_get_contents($sourceDir . '/theme.json'), true);
            if (is_array($tm)) $themeMeta = $tm;
        }

        if (!empty($themeMeta['requires']) && is_array($themeMeta['requires'])) {
            $pre = self::checkPrerequisites($themeMeta['requires'], $root);
            if (!$pre['compatible']) {
                self::rrmdir($staging);
                return [
                    'success'       => false,
                    'status'        => 400,
                    'prerequisites' => $pre,
                    'error'         => 'Theme prerequisites not met: ' . implode('; ', $pre['unmet'])
                ];
            }
        }

        $rawSlug = (string)($meta['slug'] ?? ($themeMeta['id'] ?? $suggested));
        $slug = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $rawSlug));
        $slug = trim((string)preg_replace('/-+/', '-', $slug), '-_');
        if ($slug === '' || $slug === 'base') {
            self::rrmdir($staging);
            return ['success' => false, 'status' => 400, 'error' => 'Invalid theme identifier.'];
        }

        // Protect existing built-in themes from being overwritten by community uploads
        $reg = self::loadThemesRegistry($root);
        $targetDir = $root . '/themes/' . $slug;
        if (is_dir($targetDir) && !isset($reg[$slug])) {
            self::rrmdir($staging);
            return ['success' => false, 'status' => 409, 'error' => "Cannot overwrite built-in core theme '{$slug}'."];
        }

        if (is_dir($targetDir)) {
            self::rrmdir($targetDir);
        }
        if (!is_dir($root . '/themes')) {
            @mkdir($root . '/themes', 0755, true);
        }
        if (!@rename($sourceDir, $targetDir)) {
            self::copyDir($sourceDir, $targetDir);
        }
        self::rrmdir($staging);

        $entry = [
            'id'           => $slug,
            'name'         => (string)($themeMeta['name'] ?? ($meta['name'] ?? ucwords(str_replace('-', ' ', $slug)))),
            'version'      => (string)($themeMeta['version'] ?? ($meta['version'] ?? '1.0.0')),
            'author'       => (string)($themeMeta['author'] ?? ($meta['author'] ?? 'Community')),
            'description'  => (string)($themeMeta['description'] ?? ($meta['description'] ?? '')),
            'source_url'   => (string)($meta['source_url'] ?? ''),
            'installed_at' => time()
        ];
        $reg[$slug] = $entry;
        self::saveThemesRegistry($root, $reg);

        AuditLogger::log($root, 'package_theme_install', 'themes/' . $slug, 'ok', [
            'theme_id' => $slug,
            'version'  => $entry['version']
        ]);

        return ['success' => true, 'status' => 200, 'theme' => $entry];
    }

    public static function uninstallTheme(string $projectRoot, string $slug): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $clean = preg_replace('/[^a-zA-Z0-9_-]+/', '', trim($slug));
        if ($clean === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid theme ID.'];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $reg = self::loadThemesRegistry($root);
        if (!isset($reg[$clean])) {
            return ['success' => false, 'status' => 403, 'error' => 'Only installed community themes can be uninstalled (built-in themes are protected).'];
        }
        $targetDir = $root . '/themes/' . $clean;
        if (is_dir($targetDir)) {
            self::rrmdir($targetDir);
        }
        unset($reg[$clean]);
        self::saveThemesRegistry($root, $reg);
        AuditLogger::log($root, 'package_theme_uninstall', 'themes/' . $clean, 'ok', ['theme_id' => $clean]);
        return ['success' => true, 'status' => 200, 'uninstalled' => $clean];
    }

    // -------------------------------------------------------------------------
    // CATALOG DISCOVERY, UNIFIED OVERVIEW & BATCH UPDATES
    // -------------------------------------------------------------------------

    /**
     * Parses and evaluates a raw catalog manifest array against the instance policy, channel, and prerequisites.
     */
    public static function evaluateCatalogManifest(array $catalog, array $sourceMeta, string $projectRoot, ?array $policy = null): array {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $pol = $policy ?? self::getPolicy($root);
        $channel = (string)($pol['release_channel'] ?? 'stable');
        $pubKey = trim((string)($sourceMeta['public_key'] ?? ''));

        $sigCheck = self::verifyCatalogSignature($catalog, $pubKey);
        if (!empty($pol['require_signature']) && empty($sigCheck['verified'])) {
            return [
                'success'          => false,
                'source'           => $sourceMeta,
                'signature_status' => $sigCheck,
                'packages'         => [],
                'error'            => 'Catalog rejected by signature policy: ' . $sigCheck['reason']
            ];
        }
        // Security (AUD-2026-26): Whenever a catalog source has a pinned public_key, signature verification is mandatory (no stripping by omitting `signature`)
        if ($pubKey !== '' && empty($sigCheck['verified'])) {
            return [
                'success'          => false,
                'source'           => $sourceMeta,
                'signature_status' => $sigCheck,
                'packages'         => [],
                'error'            => 'Catalog signature verification failed: ' . $sigCheck['reason']
            ];
        }

        $extApps = ExternalAppManager::listExternalApps($root);
        $installedApps = [];
        foreach (($extApps['apps'] ?? []) as $a) {
            if (!empty($a['id'])) {
                $installedApps[(string)$a['id']] = (string)($a['version'] ?? '0.0.0');
            }
        }
        $installedThemes = [];
        foreach (self::listThemes($root) as $th) {
            $installedThemes[(string)$th['id']] = (string)($th['version'] ?? '0.0.0');
        }

        $pkgs = [];
        $rawList = is_array($catalog['packages'] ?? null) ? $catalog['packages'] : [];
        foreach ($rawList as $p) {
            if (!is_array($p) || empty($p['id']) || empty($p['download_url'])) continue;
            $pid = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower(trim((string)$p['id'])));
            $kind = strtolower(trim((string)($p['kind'] ?? 'app')));
            if (!in_array($kind, ['app', 'theme', 'extension'], true)) $kind = 'app';
            $ver = ltrim(trim((string)($p['version'] ?? '1.0.0')), 'vV');
            $pChan = isset($p['channel']) ? (string)$p['channel'] : null;

            if (!self::matchesReleaseChannel($ver, $channel, $pChan)) {
                continue;
            }

            $dlUrl = trim((string)$p['download_url']);
            if (!preg_match('#^https://#i', $dlUrl)) continue;
            $sha256 = strtolower(trim((string)($p['sha256'] ?? '')));
            $hasSha = (bool)preg_match('/^[a-f0-9]{64}$/', $sha256);

            $reqs = is_array($p['requires'] ?? null) ? $p['requires'] : [];
            $pre = self::checkPrerequisites($reqs, $root);

            $installedVer = null;
            if ($kind === 'theme' && isset($installedThemes[$pid])) {
                $installedVer = $installedThemes[$pid];
            } elseif ($kind !== 'theme' && isset($installedApps[$pid])) {
                $installedVer = $installedApps[$pid];
            }
            $updateAvail = ($installedVer !== null && version_compare($ver, ltrim($installedVer, 'vV'), '>'));

            $pkgs[] = [
                'id'               => $pid,
                'kind'             => $kind,
                'name'             => (string)($p['name'] ?? $pid),
                'version'          => $ver,
                'channel'          => $pChan ?? 'stable',
                'description'      => (string)($p['description'] ?? ''),
                'author'           => (string)($p['author'] ?? ''),
                'changelog'        => (string)($p['changelog'] ?? ''),
                'download_url'     => $dlUrl,
                'sha256'           => $hasSha ? $sha256 : '',
                'has_sha256'       => $hasSha,
                'github_repo'      => (string)($p['github_repo'] ?? ''),
                'source_id'        => (string)($sourceMeta['id'] ?? 'catalog'),
                'source_name'      => (string)($sourceMeta['name'] ?? 'Catalog'),
                'signature_status' => $sigCheck['status'],
                'requires'         => $reqs,
                'prerequisites'    => $pre,
                'installed'        => ($installedVer !== null),
                'installed_version'=> $installedVer,
                'update_available' => $updateAvail
            ];
        }

        return [
            'success'          => true,
            'source'           => $sourceMeta,
            'signature_status' => $sigCheck,
            'packages'         => $pkgs
        ];
    }

    public static function fetchCatalogPackages(string $projectRoot): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $policy = self::getPolicy($root);
        $packages = [];
        $sourcesStatus = [];

        foreach ($policy['catalog_sources'] as $src) {
            if (empty($src['enabled'])) continue;
            $url = (string)($src['url'] ?? '');
            $fetch = UrlValidator::safeCurlFetch($url, [
                'method'           => 'GET',
                'headers'          => ['Accept: application/json'],
                'connect_timeout'  => 6,
                'timeout'          => 15,
                'follow_redirects' => false,
                'user_agent'       => 'Atelier-WebOS/1.0',
                'max_bytes'        => 2 * 1024 * 1024
            ]);
            if (empty($fetch['success']) || (int)($fetch['status_code'] ?? 0) !== 200) {
                $sourcesStatus[] = [
                    'id'      => $src['id'],
                    'name'    => $src['name'],
                    'ok'      => false,
                    'error'   => (string)($fetch['error'] ?? ('HTTP ' . (int)($fetch['status_code'] ?? 0)))
                ];
                continue;
            }
            $decoded = @json_decode((string)$fetch['body'], true);
            if (!is_array($decoded)) {
                $sourcesStatus[] = ['id' => $src['id'], 'name' => $src['name'], 'ok' => false, 'error' => 'Invalid catalog JSON.'];
                continue;
            }
            $eval = self::evaluateCatalogManifest($decoded, $src, $root, $policy);
            $sourcesStatus[] = [
                'id'               => $src['id'],
                'name'             => $src['name'],
                'ok'               => !empty($eval['success']),
                'signature_status' => $eval['signature_status'] ?? null,
                'count'            => count($eval['packages'] ?? []),
                'error'            => $eval['error'] ?? null
            ];
            if (!empty($eval['success'])) {
                foreach ($eval['packages'] as $p) {
                    $packages[] = $p;
                }
            }
        }

        return [
            'success'  => true,
            'status'   => 200,
            'policy'   => $policy,
            'sources'  => $sourcesStatus,
            'packages' => $packages
        ];
    }

    /**
     * Unified overview combining Core status, External Apps, Community Themes, Policy, and Pending Updates Queue.
     */
    public static function getOverview(string $projectRoot): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $policy = self::getPolicy($root);
        $env = self::getEnvironmentSnapshot($root);
        $ext = ExternalAppManager::listExternalApps($root);
        $themes = self::listThemes($root);

        $coreSummary = [
            'version'          => $env['atelier_version'],
            'update_available' => false,
            'mode'             => 'unknown'
        ];
        if (class_exists('\Atelier\Kernel\SystemUpdateService')) {
            try {
                // SEC-2026-M14: Use live checkForUpdates() instead of nonexistent status helper
                $st = SystemUpdateService::checkForUpdates($root, false);
                if (is_array($st) && !empty($st['success'])) {
                    $coreSummary = [
                        'version'          => (string)($st['environment']['local_version'] ?? $env['atelier_version']),
                        'mode'             => (string)($st['environment']['mode'] ?? 'unknown'),
                        'update_available' => !empty($st['update_available']),
                        'behind_by'        => (int)($st['behind_by'] ?? 0)
                    ];
                }
            } catch (\Throwable $e) {}
        }

        $queue = [];
        foreach (($ext['apps'] ?? []) as $app) {
            if (!empty($app['pending_update']) && is_array($app['pending_update'])) {
                $pu = $app['pending_update'];
                $queue[] = [
                    'kind'            => 'app',
                    'id'              => (string)$app['id'],
                    'name'            => (string)($app['name'] ?? $app['id']),
                    'current_version' => (string)($app['version'] ?? '0.0.0'),
                    'new_version'     => (string)($pu['version'] ?? ''),
                    'notes_url'       => (string)($pu['notes_url'] ?? ''),
                    'download_url'    => (string)($pu['download_url'] ?? ''),
                    'source'          => 'github'
                ];
            }
        }

        return [
            'success'               => true,
            'status'                => 200,
            'policy'                => $policy,
            'environment'           => $env,
            'core'                  => $coreSummary,
            'external_apps'         => $ext['apps'] ?? [],
            'themes'                => $themes,
            'update_queue'          => $queue,
            'pending_updates_count' => count($queue) + (!empty($coreSummary['update_available']) ? 1 : 0)
        ];
    }

    /**
     * Downloads and installs a catalog package strictly from a server-verified catalog manifest
     * (SEC-2026-H11): accepts ONLY `(source_id, package_id, version)` from the caller, re-fetches
     * and cryptographically verifies the configured catalog source server-side, and never trusts
     * client-supplied `download_url`, `sha256`, `kind`, or `requires`.
     */
    public static function installPackageFromCatalogSpec(string $projectRoot, array $pkgSpec, array $opts = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $policy = self::getPolicy($root);

        $sourceId = trim((string)($pkgSpec['source_id'] ?? ''));
        $rawPkgId = trim((string)($pkgSpec['package_id'] ?? ($pkgSpec['id'] ?? '')));
        $packageId = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $rawPkgId));
        $requestedVersion = ltrim(trim((string)($pkgSpec['version'] ?? '')), 'vV');

        if ($sourceId === '' || $packageId === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Catalog source_id and package_id are required.'];
        }

        // Locate the configured, enabled catalog source strictly from server-side policy
        $matchedSource = null;
        foreach (($policy['catalog_sources'] ?? []) as $src) {
            if (!is_array($src) || empty($src['enabled'])) {
                continue;
            }
            if ((string)($src['id'] ?? '') === $sourceId) {
                $matchedSource = $src;
                break;
            }
        }
        if ($matchedSource === null) {
            return ['success' => false, 'status' => 404, 'error' => 'Configured catalog source not found or disabled.'];
        }

        $sourceUrl = trim((string)($matchedSource['url'] ?? ''));
        if ($sourceUrl === '' || !preg_match('#^https://#i', $sourceUrl)) {
            return ['success' => false, 'status' => 400, 'error' => 'Catalog source URL must use HTTPS.'];
        }

        // Fetch catalog manifest server-side (optional callable hook reserved for internal PHP unit tests only)
        $catalogFetcher = (isset($opts['_catalog_fetcher']) && is_callable($opts['_catalog_fetcher']))
            ? $opts['_catalog_fetcher']
            : null;
        if ($catalogFetcher !== null) {
            $decoded = $catalogFetcher($sourceUrl, $matchedSource);
            if (!is_array($decoded)) {
                return ['success' => false, 'status' => 502, 'error' => 'Failed to load catalog manifest from source.'];
            }
        } else {
            if (!UrlValidator::isSafePublicUrl($sourceUrl)) {
                return ['success' => false, 'status' => 403, 'error' => 'Catalog source URL blocked by SSRF security policy.'];
            }
            $fetch = UrlValidator::safeCurlFetch($sourceUrl, [
                'method'           => 'GET',
                'headers'          => ['Accept: application/json'],
                'connect_timeout'  => 6,
                'timeout'          => 15,
                'follow_redirects' => false,
                'user_agent'       => 'Atelier-WebOS/1.0',
                'max_bytes'        => 2 * 1024 * 1024
            ]);
            if (empty($fetch['success']) || (int)($fetch['status_code'] ?? 0) !== 200) {
                return ['success' => false, 'status' => 502, 'error' => 'Failed to fetch catalog manifest: ' . (string)($fetch['error'] ?? ('HTTP ' . (int)($fetch['status_code'] ?? 0)))];
            }
            $decoded = @json_decode((string)$fetch['body'], true);
            if (!is_array($decoded)) {
                return ['success' => false, 'status' => 502, 'error' => 'Invalid catalog manifest JSON from source.'];
            }
        }

        // Re-verify catalog cryptographic signature & release channel server-side before trusting any entry
        $eval = self::evaluateCatalogManifest($decoded, $matchedSource, $root, $policy);
        if (empty($eval['success'])) {
            AuditLogger::log($root, 'package_catalog_sig_rejected', $sourceId, 'blocked', [
                'package_id' => $packageId,
                'status'     => (string)($eval['signature_status']['status'] ?? 'invalid')
            ]);
            return ['success' => false, 'status' => 403, 'error' => (string)($eval['error'] ?? 'Catalog manifest verification failed.')];
        }

        // Resolve the target package strictly from the server-verified catalog entries
        $verifiedPkg = null;
        foreach (($eval['packages'] ?? []) as $entry) {
            if (!is_array($entry)) continue;
            if ((string)($entry['id'] ?? '') !== $packageId) continue;
            if ($requestedVersion !== '' && ltrim((string)($entry['version'] ?? ''), 'vV') !== $requestedVersion) {
                continue;
            }
            $verifiedPkg = $entry;
            break;
        }
        if ($verifiedPkg === null) {
            return ['success' => false, 'status' => 404, 'error' => 'Requested package or version not found in verified catalog manifest.'];
        }

        $dlUrl = trim((string)($verifiedPkg['download_url'] ?? ''));
        $kind = strtolower(trim((string)($verifiedPkg['kind'] ?? 'app')));
        $sha256 = strtolower(trim((string)($verifiedPkg['sha256'] ?? '')));
        $reqs = is_array($verifiedPkg['requires'] ?? null) ? $verifiedPkg['requires'] : [];

        if ($dlUrl === '' || !preg_match('#^https://#i', $dlUrl)) {
            return ['success' => false, 'status' => 400, 'error' => 'A valid HTTPS package download_url is required in catalog manifest.'];
        }

        $archiveFetcher = (isset($opts['_archive_fetcher']) && is_callable($opts['_archive_fetcher']))
            ? $opts['_archive_fetcher']
            : null;
        if ($archiveFetcher === null && UrlValidator::resolveAndValidateUrl($dlUrl) === null) {
            return ['success' => false, 'status' => 403, 'error' => 'Package download URL blocked by SSRF security policy.'];
        }
        if (!empty($policy['require_sha256']) && !preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            return ['success' => false, 'status' => 400, 'error' => 'Package rejected: SHA-256 checksum is mandatory under current integrity policy.'];
        }

        $pre = self::checkPrerequisites($reqs, $root);
        if (!$pre['compatible']) {
            return [
                'success'       => false,
                'status'        => 400,
                'prerequisites' => $pre,
                'error'         => 'Prerequisites not satisfied: ' . implode('; ', $pre['unmet'])
            ];
        }

        $tmpFile = ConfigStore::getStorageDir($root) . '/.pkg_dl_' . bin2hex(random_bytes(6)) . '.tmp';
        if ($archiveFetcher !== null) {
            $dlRes = $archiveFetcher($dlUrl, $tmpFile);
            if (!is_array($dlRes) || empty($dlRes['success']) || !is_file($tmpFile)) {
                @unlink($tmpFile);
                return is_array($dlRes) ? $dlRes : ['success' => false, 'status' => 502, 'error' => 'Archive download failed.'];
            }
        } else {
            $dlRes = self::downloadVerifiedFile($dlUrl, $tmpFile, 300 * 1048576);
            if (empty($dlRes['success'])) {
                @unlink($tmpFile);
                return $dlRes;
            }
        }

        if ($sha256 !== '' && !self::verifyFileSha256($tmpFile, $sha256)) {
            @unlink($tmpFile);
            AuditLogger::log($root, 'package_sha256_mismatch', $packageId, 'blocked', [
                'source_id' => $sourceId,
                'expected'  => substr($sha256, 0, 16)
            ]);
            return ['success' => false, 'status' => 400, 'error' => 'Integrity check failed: downloaded archive SHA-256 checksum does not match catalog manifest.'];
        }

        $archiveName = basename((string)(parse_url($dlUrl, PHP_URL_PATH) ?: 'package.zip'));
        try {
            if ($kind === 'theme') {
                return self::installThemeFromArchive($root, $tmpFile, $archiveName, [
                    'slug'        => (string)($verifiedPkg['id'] ?? ''),
                    'name'        => (string)($verifiedPkg['name'] ?? ''),
                    'version'     => (string)($verifiedPkg['version'] ?? ''),
                    'author'      => (string)($verifiedPkg['author'] ?? ''),
                    'description' => (string)($verifiedPkg['description'] ?? ''),
                    'source_url'  => $dlUrl
                ]);
            }
            return ExternalAppManager::installFromArchiveFile($root, $tmpFile, $archiveName, [
                'source_url'          => $dlUrl,
                'github_repo'         => (string)($verifiedPkg['github_repo'] ?? ''),
                'size_confirm_token'  => trim((string)($opts['size_confirm_token'] ?? '')),
                'strip_confirm_token' => trim((string)($opts['strip_confirm_token'] ?? '')),
                'strip_forbidden'     => !empty($opts['strip_forbidden'])
            ]);
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Executes queued updates for external apps sequentially and reports per-package results.
     */
    public static function applyBatchUpdates(string $projectRoot, array $appIds = [], array $opts = []): array {
        if (!AuthManager::isSuperAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => __t('api.err_admin_required')];
        }
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $overview = self::getOverview($root);
        $queue = (array)($overview['update_queue'] ?? []);

        $filterSet = [];
        foreach ($appIds as $id) {
            $clean = trim((string)$id);
            if ($clean !== '') $filterSet[$clean] = true;
        }

        $results = [];
        $updated = 0;
        $failed = 0;
        foreach ($queue as $item) {
            $id = (string)$item['id'];
            if (!empty($filterSet) && !isset($filterSet[$id])) continue;
            $res = ExternalAppManager::approveUpdate($root, $id, [
                'strip_forbidden' => !empty($opts['strip_forbidden'])
            ]);
            if (!empty($res['success'])) {
                $updated++;
                $results[] = ['id' => $id, 'success' => true, 'version' => (string)($item['new_version'] ?? '')];
            } else {
                $failed++;
                $results[] = [
                    'id'                          => $id,
                    'success'                     => false,
                    'error'                       => (string)($res['error'] ?? 'Update failed'),
                    'requires_size_confirmation'  => !empty($res['requires_size_confirmation']),
                    'requires_strip_confirmation' => !empty($res['requires_strip_confirmation'])
                ];
            }
        }

        return [
            'success' => ($failed === 0),
            'status'  => 200,
            'updated' => $updated,
            'failed'  => $failed,
            'results' => $results
        ];
    }

    private static function downloadVerifiedFile(string $url, string $destPath, int $maxBytes): array {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP cURL extension is required.'];
        }
        $currentUrl = $url;
        for ($hop = 0; $hop < 6; $hop++) {
            if (!preg_match('#^https://#i', $currentUrl)) {
                return ['success' => false, 'status' => 400, 'error' => 'Package download URL and redirects must use HTTPS.'];
            }
            $validated = UrlValidator::resolveAndValidateUrl($currentUrl);
            if ($validated === null) {
                return ['success' => false, 'status' => 403, 'error' => 'Download URL or redirect target blocked by SSRF policy.'];
            }
            $fp = @fopen($destPath, 'wb');
            if (!$fp) {
                return ['success' => false, 'status' => 500, 'error' => 'Unable to open temporary file.'];
            }
            $location = '';
            $bytes = 0;
            $tooLarge = false;
            $ch = curl_init($currentUrl);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
            curl_setopt($ch, CURLOPT_TIMEOUT, 180);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Atelier-WebOS/1.0');
            if (defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }
            $host = (string)$validated['host'];
            $port = (int)$validated['port'];
            $pinnedIp = (string)$validated['ips'][0];
            if (!filter_var($host, FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
                $rIp = (strpos($pinnedIp, ':') !== false) ? "[{$pinnedIp}]" : $pinnedIp;
                curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$rIp}"]);
            }
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, $line) use (&$location) {
                if (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
                return strlen($line);
            });
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, $data) use ($fp, $maxBytes, &$bytes, &$tooLarge) {
                $len = strlen($data);
                $bytes += $len;
                if ($bytes > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                return fwrite($fp, $data);
            });
            $ok = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            fclose($fp);

            if ($tooLarge) {
                @unlink($destPath);
                return ['success' => false, 'status' => 400, 'error' => 'Downloaded package exceeds maximum allowed size.'];
            }
            if ($code >= 300 && $code < 400 && $location !== '') {
                $nextUrl = UrlValidator::resolveRedirectUrl($currentUrl, $location);
                if ($nextUrl === null) {
                    @unlink($destPath);
                    return ['success' => false, 'status' => 403, 'error' => 'Invalid or unsafe package redirect URL.'];
                }
                if (!preg_match('#^https://#i', $nextUrl)) {
                    @unlink($destPath);
                    return ['success' => false, 'status' => 400, 'error' => 'Redirect downgrade to non-HTTPS URL blocked.'];
                }
                $currentUrl = $nextUrl;
                continue;
            }
            if ($ok && $code === 200 && $bytes > 0) {
                return ['success' => true, 'bytes' => $bytes];
            }
            @unlink($destPath);
            return ['success' => false, 'status' => 400, 'error' => "Failed to download package (HTTP {$code}" . ($err ? ": {$err}" : '') . ').'];
        }
        return ['success' => false, 'status' => 400, 'error' => 'Too many redirects while downloading package.'];
    }

    private static function copyDir(string $src, string $dst): void {
        @mkdir($dst, 0755, true);
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $fi) {
            $rel = substr($fi->getPathname(), strlen($src) + 1);
            $target = $dst . '/' . $rel;
            if ($fi->isDir()) {
                @mkdir($target, 0755, true);
            } else {
                @mkdir(dirname($target), 0755, true);
                @copy($fi->getPathname(), $target);
            }
        }
    }

    private static function rrmdir(string $dir): void {
        if (!is_dir($dir)) return;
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
        @rmdir($dir);
    }
}
