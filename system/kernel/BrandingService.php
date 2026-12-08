<?php
/**
 * Atelier by GallusTech - White-Label & Instance Branding Service (Phase D)
 * Manages per-instance/organization branding stored in `storage/branding.json`
 * and sanitized uploaded logo/favicon assets stored under `storage/branding/`.
 *
 * Security invariants:
 *   - Strict hex color validation (#RRGGBB) — zero CSS injection
 *   - Strict http(s) URL & RFC hostname validation — zero javascript:/data: XSS
 *   - Magic-byte MIME validation & in-place SVG sanitization via SecurityManager::sanitizeSvgContent()
 *   - Admin-only writes with AuditLogger trail
 */

namespace Atelier\Kernel;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\SecurityManager;

class BrandingService {

    private const MAX_ASSET_BYTES = 2097152; // 2 MiB
    private const ALLOWED_KINDS = ['logo', 'favicon'];
    private const ALLOWED_THEMES = [
        '', 'light-minimal', 'polaroid-classic', 'dark-glass', 'cyberpunk'
    ];

    public static function getConfigPath(string $projectRoot): string {
        $dir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/branding.json';
    }

    public static function getAssetsDir(string $projectRoot): string {
        $dir = ConfigStore::getStorageDir($projectRoot) . '/branding';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX);
        }
        return $dir;
    }

    public static function getDefaultConfig(): array {
        return [
            'enabled'          => false,
            'brand_name'       => 'Atelier',
            'brand_subtitle'   => 'by GallusTech',
            'hide_powered_by'  => false,
            'tagline'          => 'Sovereign Web Desktop, Media Cloud & Creative Studio',
            'custom_domain'    => '',
            'accent_color'     => '#4f46e5',
            'accent_secondary' => '#2563eb',
            'default_theme'    => '',
            'logo_file'        => '',
            'favicon_file'     => '',
            'login_title'      => '',
            'login_message'    => '',
            'login_accent_bg'  => '',
            'legal_company'    => '',
            'legal_email'      => '',
            'legal_url'        => '',
            'privacy_url'      => '',
            'terms_url'        => '',
            'legal_notice'     => '',
            'updated_at'       => 0
        ];
    }

    public static function getConfig(string $projectRoot): array {
        $defaults = self::getDefaultConfig();
        $path = self::getConfigPath($projectRoot);
        if (!is_file($path)) {
            return $defaults;
        }
        $decoded = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        return array_merge($defaults, $decoded);
    }

    /**
     * Returns the safe, ready-to-render public branding payload used by `index.php`,
     * `AuthModalService.js`, `delivery.php` (`/s/<token>`), and `setup.php`.
     */
    public static function getPublicBranding(
        string $projectRoot,
        string $fallbackTitle = 'Atelier',
        string $fallbackSubtitle = 'by GallusTech'
    ): array {
        $cfg = self::getConfig($projectRoot);
        $enabled = !empty($cfg['enabled']);

        $brandName = $enabled && trim((string)$cfg['brand_name']) !== ''
            ? trim((string)$cfg['brand_name'])
            : $fallbackTitle;

        $hidePowered = $enabled && !empty($cfg['hide_powered_by']);
        $brandSubtitle = $enabled
            ? ($hidePowered ? '' : trim((string)$cfg['brand_subtitle']))
            : $fallbackSubtitle;

        $accent = $enabled && self::isValidHexColor((string)$cfg['accent_color'])
            ? (string)$cfg['accent_color']
            : '#4f46e5';
        $accent2 = $enabled && self::isValidHexColor((string)$cfg['accent_secondary'])
            ? (string)$cfg['accent_secondary']
            : '#2563eb';

        $logoUrl = '';
        $faviconUrl = '';
        if ($enabled) {
            $logoInfo = self::resolveAssetPath($projectRoot, 'logo');
            if ($logoInfo !== null) {
                $v = (int)@filemtime($logoInfo['path']);
                $logoUrl = 'branding_asset.php?kind=logo&v=' . $v;
            }
            $favInfo = self::resolveAssetPath($projectRoot, 'favicon');
            if ($favInfo !== null) {
                $v = (int)@filemtime($favInfo['path']);
                $faviconUrl = 'branding_asset.php?kind=favicon&v=' . $v;
            }
        }

        $legalCompany = $enabled ? trim((string)$cfg['legal_company']) : '';
        $legalEmail = $enabled ? trim((string)$cfg['legal_email']) : '';
        $legalUrl = $enabled ? trim((string)$cfg['legal_url']) : '';
        $privacyUrl = $enabled ? trim((string)$cfg['privacy_url']) : '';
        $termsUrl = $enabled ? trim((string)$cfg['terms_url']) : '';
        $legalNotice = $enabled ? trim((string)$cfg['legal_notice']) : '';

        return [
            'enabled'          => $enabled,
            'brand_name'       => $brandName,
            'brand_subtitle'   => $brandSubtitle,
            'hide_powered_by'  => $hidePowered,
            'tagline'          => $enabled && trim((string)$cfg['tagline']) !== ''
                ? trim((string)$cfg['tagline'])
                : 'Sovereign Web Desktop, Media Cloud & Creative Studio',
            'custom_domain'    => $enabled ? trim((string)$cfg['custom_domain']) : '',
            'accent_color'     => $accent,
            'accent_secondary' => $accent2,
            'default_theme'    => $enabled ? trim((string)$cfg['default_theme']) : '',
            'logo_url'         => $logoUrl,
            'favicon_url'      => $faviconUrl,
            'has_logo'         => $logoUrl !== '',
            'has_favicon'      => $faviconUrl !== '',
            'login_title'      => $enabled ? trim((string)$cfg['login_title']) : '',
            'login_message'    => $enabled ? trim((string)$cfg['login_message']) : '',
            'login_accent_bg'  => ($enabled && self::isValidHexColor((string)$cfg['login_accent_bg']))
                ? (string)$cfg['login_accent_bg']
                : '',
            'legal_company'    => $legalCompany,
            'legal_email'      => $legalEmail,
            'legal_url'        => $legalUrl,
            'privacy_url'      => $privacyUrl,
            'terms_url'        => $termsUrl,
            'legal_notice'     => $legalNotice,
            'has_legal_info'   => ($legalCompany !== '' || $legalEmail !== '' || $legalUrl !== '' || $privacyUrl !== '' || $termsUrl !== '' || $legalNotice !== ''),
            'updated_at'       => (int)($cfg['updated_at'] ?? 0)
        ];
    }

    public static function isValidHexColor(string $color): bool {
        return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', trim($color));
    }

    public static function sanitizeHttpUrl(string $url): string {
        $u = trim($url);
        if ($u === '') return '';
        if (preg_match('/[\x00-\x1f\x7f\s]/', $u)) return '';
        $parts = @parse_url($u);
        if (!is_array($parts)) return '';
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = (string)($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return '';
        }
        return substr($u, 0, 500);
    }

    public static function sanitizeHostname(string $host): string {
        $h = strtolower(trim($host));
        $h = (string)preg_replace('#^https?://#i', '', $h);
        $h = rtrim(explode('/', $h)[0], '.');
        if ($h === '') return '';
        if (strlen($h) > 253 || !preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/', $h)) {
            return '';
        }
        return $h;
    }

    /**
     * Validates and persists White-Label branding settings.
     */
    public static function saveConfig(string $projectRoot, array $input): array {
        $current = self::getConfig($projectRoot);

        $brandName = trim((string)($input['brand_name'] ?? $current['brand_name']));
        if ($brandName === '') $brandName = 'Atelier';
        $brandName = mb_substr($brandName, 0, 64, 'UTF-8');

        $brandSubtitle = mb_substr(trim((string)($input['brand_subtitle'] ?? $current['brand_subtitle'])), 0, 64, 'UTF-8');
        $tagline = mb_substr(trim((string)($input['tagline'] ?? $current['tagline'])), 0, 180, 'UTF-8');

        $rawDomain = trim((string)($input['custom_domain'] ?? $current['custom_domain']));
        $cleanDomain = $rawDomain === '' ? '' : self::sanitizeHostname($rawDomain);
        if ($rawDomain !== '' && $cleanDomain === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid custom domain hostname (expected e.g. cloud.mystudio.com).'];
        }

        $accent = trim((string)($input['accent_color'] ?? $current['accent_color']));
        if (!self::isValidHexColor($accent)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid primary accent color (expected #RRGGBB).'];
        }
        $accent2 = trim((string)($input['accent_secondary'] ?? $current['accent_secondary']));
        if (!self::isValidHexColor($accent2)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid secondary accent color (expected #RRGGBB).'];
        }

        $loginBg = trim((string)($input['login_accent_bg'] ?? $current['login_accent_bg']));
        if ($loginBg !== '' && !self::isValidHexColor($loginBg)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid login background color (expected #RRGGBB or empty).'];
        }

        $defaultTheme = trim((string)($input['default_theme'] ?? $current['default_theme']));
        if (!in_array($defaultTheme, self::ALLOWED_THEMES, true)) {
            // Also allow installed custom themes under themes/<slug>/theme.css
            if (!preg_match('/^[a-z0-9][a-z0-9\-_]{0,48}$/', $defaultTheme)
                || !is_file(rtrim(str_replace('\\', '/', $projectRoot), '/') . '/themes/' . $defaultTheme . '/theme.css')) {
                $defaultTheme = '';
            }
        }

        $rawLegalEmail = trim((string)($input['legal_email'] ?? $current['legal_email']));
        if ($rawLegalEmail !== '' && !filter_var($rawLegalEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid legal contact email address.'];
        }

        foreach (['legal_url', 'privacy_url', 'terms_url'] as $urlField) {
            $rawU = trim((string)($input[$urlField] ?? $current[$urlField]));
            if ($rawU !== '' && self::sanitizeHttpUrl($rawU) === '') {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid URL for ' . $urlField . ' (must start with http:// or https://).'];
            }
        }

        $next = [
            'enabled'          => array_key_exists('enabled', $input) ? !empty($input['enabled']) : !empty($current['enabled']),
            'brand_name'       => $brandName,
            'brand_subtitle'   => $brandSubtitle,
            'hide_powered_by'  => array_key_exists('hide_powered_by', $input) ? !empty($input['hide_powered_by']) : !empty($current['hide_powered_by']),
            'tagline'          => $tagline,
            'custom_domain'    => $cleanDomain,
            'accent_color'     => strtolower($accent),
            'accent_secondary' => strtolower($accent2),
            'default_theme'    => $defaultTheme,
            'logo_file'        => (string)($current['logo_file'] ?? ''),
            'favicon_file'     => (string)($current['favicon_file'] ?? ''),
            'login_title'      => mb_substr(trim((string)($input['login_title'] ?? $current['login_title'])), 0, 100, 'UTF-8'),
            'login_message'    => mb_substr(trim((string)($input['login_message'] ?? $current['login_message'])), 0, 500, 'UTF-8'),
            'login_accent_bg'  => $loginBg !== '' ? strtolower($loginBg) : '',
            'legal_company'    => mb_substr(trim((string)($input['legal_company'] ?? $current['legal_company'])), 0, 120, 'UTF-8'),
            'legal_email'      => $rawLegalEmail,
            'legal_url'        => self::sanitizeHttpUrl((string)($input['legal_url'] ?? $current['legal_url'])),
            'privacy_url'      => self::sanitizeHttpUrl((string)($input['privacy_url'] ?? $current['privacy_url'])),
            'terms_url'        => self::sanitizeHttpUrl((string)($input['terms_url'] ?? $current['terms_url'])),
            'legal_notice'     => mb_substr(trim((string)($input['legal_notice'] ?? $current['legal_notice'])), 0, 4000, 'UTF-8'),
            'updated_at'       => time()
        ];

        $path = self::getConfigPath($projectRoot);
        $json = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($path, (string)$json, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to write branding configuration.'];
        }

        AuditLogger::log($projectRoot, 'branding_update', 'storage/branding.json', 'ok', [
            'enabled'       => $next['enabled'],
            'brand_name'    => $next['brand_name'],
            'custom_domain' => $next['custom_domain']
        ]);

        return [
            'success'  => true,
            'status'   => 200,
            'branding' => self::getPublicBranding($projectRoot)
        ];
    }

    /**
     * Uploads and validates a White-Label logo or favicon asset.
     */
    public static function uploadAsset(string $projectRoot, string $kind, string $rawBytes, string $originalName = ''): array {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, self::ALLOWED_KINDS, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid branding asset kind (expected logo or favicon).'];
        }
        $len = strlen($rawBytes);
        if ($len <= 0 || $len > self::MAX_ASSET_BYTES) {
            return ['success' => false, 'status' => 400, 'error' => 'Asset size must be between 1 byte and 2 MiB.'];
        }

        // Magic-byte & SVG format detection
        $ext = '';
        if (strncmp($rawBytes, "\x89PNG\r\n\x1a\n", 8) === 0) {
            $ext = 'png';
        } elseif (strncmp($rawBytes, "\xFF\xD8\xFF", 3) === 0) {
            $ext = 'jpg';
        } elseif (strncmp($rawBytes, "RIFF", 4) === 0 && substr($rawBytes, 8, 4) === 'WEBP') {
            $ext = 'webp';
        } elseif (strncmp($rawBytes, "GIF87a", 6) === 0 || strncmp($rawBytes, "GIF89a", 6) === 0) {
            $ext = 'gif';
        } elseif ($kind === 'favicon' && strncmp($rawBytes, "\x00\x00\x01\x00", 4) === 0) {
            $ext = 'ico';
        } elseif (preg_match('/^\s*(?:<\?xml[^>]*>\s*)?<svg\b/i', substr($rawBytes, 0, 512))) {
            $ext = 'svg';
        }

        if ($ext === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Unsupported image format. Allowed: PNG, WebP, JPEG, GIF, SVG' . ($kind === 'favicon' ? ', ICO' : '') . '.'];
        }

        $assetsDir = self::getAssetsDir($projectRoot);
        $fileName = $kind . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $destPath = $assetsDir . '/' . $fileName;

        if (@file_put_contents($destPath, $rawBytes, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to save branding asset.'];
        }

        if ($ext === 'svg') {
            if (!SecurityManager::sanitizeSvgContent($destPath)) {
                @unlink($destPath);
                return ['success' => false, 'status' => 400, 'error' => 'Invalid or unsafe SVG content rejected.'];
            }
        }

        $cfg = self::getConfig($projectRoot);
        $field = $kind === 'favicon' ? 'favicon_file' : 'logo_file';
        $prevFile = basename((string)($cfg[$field] ?? ''));
        if ($prevFile !== '' && is_file($assetsDir . '/' . $prevFile)) {
            @unlink($assetsDir . '/' . $prevFile);
        }

        $cfg[$field] = $fileName;
        $cfg['enabled'] = true;
        $cfg['updated_at'] = time();
        @file_put_contents(
            self::getConfigPath($projectRoot),
            (string)json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        AuditLogger::log($projectRoot, 'branding_asset_upload', 'storage/branding/' . $fileName, 'ok', [
            'kind' => $kind,
            'ext'  => $ext,
            'orig' => basename($originalName)
        ]);

        return [
            'success'  => true,
            'status'   => 200,
            'kind'     => $kind,
            'file'     => $fileName,
            'branding' => self::getPublicBranding($projectRoot)
        ];
    }

    public static function deleteAsset(string $projectRoot, string $kind): array {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, self::ALLOWED_KINDS, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid branding asset kind.'];
        }
        $cfg = self::getConfig($projectRoot);
        $field = $kind === 'favicon' ? 'favicon_file' : 'logo_file';
        $prevFile = basename((string)($cfg[$field] ?? ''));
        $assetsDir = self::getAssetsDir($projectRoot);
        if ($prevFile !== '' && is_file($assetsDir . '/' . $prevFile)) {
            @unlink($assetsDir . '/' . $prevFile);
        }
        $cfg[$field] = '';
        $cfg['updated_at'] = time();
        @file_put_contents(
            self::getConfigPath($projectRoot),
            (string)json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        AuditLogger::log($projectRoot, 'branding_asset_delete', $kind, 'ok');
        return [
            'success'  => true,
            'status'   => 200,
            'branding' => self::getPublicBranding($projectRoot)
        ];
    }

    public static function resetConfig(string $projectRoot): array {
        $cfg = self::getConfig($projectRoot);
        $assetsDir = self::getAssetsDir($projectRoot);
        foreach (['logo_file', 'favicon_file'] as $field) {
            $f = basename((string)($cfg[$field] ?? ''));
            if ($f !== '' && is_file($assetsDir . '/' . $f)) {
                @unlink($assetsDir . '/' . $f);
            }
        }
        $defaults = self::getDefaultConfig();
        $defaults['updated_at'] = time();
        @file_put_contents(
            self::getConfigPath($projectRoot),
            (string)json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        AuditLogger::log($projectRoot, 'branding_reset', 'storage/branding.json', 'ok');
        return [
            'success'  => true,
            'status'   => 200,
            'branding' => self::getPublicBranding($projectRoot)
        ];
    }

    /**
     * Resolves an uploaded branding asset for safe HTTP serving.
     *
     * @return array{path: string, mime: string, is_svg: bool}|null
     */
    public static function resolveAssetPath(string $projectRoot, string $kind): ?array {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, self::ALLOWED_KINDS, true)) {
            return null;
        }
        $cfg = self::getConfig($projectRoot);
        $field = $kind === 'favicon' ? 'favicon_file' : 'logo_file';
        $file = basename((string)($cfg[$field] ?? ''));
        if ($file === '' || !preg_match('/^(logo|favicon)_[a-f0-9]{16}\.(png|jpg|webp|gif|ico|svg)$/', $file)) {
            return null;
        }
        $full = self::getAssetsDir($projectRoot) . '/' . $file;
        if (!is_file($full) || !is_readable($full)) {
            return null;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimeMap = [
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'ico'  => 'image/x-icon',
            'svg'  => 'image/svg+xml'
        ];
        return [
            'path'   => $full,
            'mime'   => $mimeMap[$ext] ?? 'application/octet-stream',
            'is_svg' => ($ext === 'svg')
        ];
    }
}
