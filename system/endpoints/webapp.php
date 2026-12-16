<?php
/**
 * Atelier by GallusTech — Standalone Web App Relocating Launcher (`system/endpoints/webapp.php`)
 *
 * Serves standalone third-party HTML5/WASM apps whose build hardcoded a root-absolute
 * `--public-url` / `base` prefix (e.g. GitHub Pages builds like `/epub-reader-rs/`) by
 * rewriting the HTML entrypoint paths on the fly to the app's real mount URL while
 * keeping all static JS/CSS/WASM files untouched (preserving SRI `integrity` hashes).
 */

require_once __DIR__ . '/../boot/bootstrap.php';

use Atelier\Kernel\PluginDiscovery;
use Atelier\Kernel\Security\HardeningService;
use Atelier\Kernel\StandaloneWebAppManifestSynthesizer;

$projectRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
$appId = trim((string)($_GET['app'] ?? ''));
$assetRel = trim(str_replace('\\', '/', (string)($_GET['asset'] ?? '')), '/');

// Optional PATH_INFO support: /system/endpoints/webapp.php/<appId>/<assetRel>
if ($appId === '' && !empty($_SERVER['PATH_INFO'])) {
    $pi = ltrim(str_replace('\\', '/', (string)$_SERVER['PATH_INFO']), '/');
    $parts = explode('/', $pi, 2);
    $appId = trim((string)($parts[0] ?? ''));
    if ($assetRel === '' && isset($parts[1])) {
        $assetRel = trim((string)$parts[1], '/');
    }
}

if ($appId === '' || !preg_match('/^[a-zA-Z0-9._-]{1,80}$/', $appId)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid application identifier.';
    exit;
}

$discovered = PluginDiscovery::getDiscoveredApps($projectRoot, false);
$appInfo = $discovered[$appId] ?? null;
if (!is_array($appInfo)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Application not found or disabled.';
    exit;
}

$manifest = is_array($appInfo['manifest'] ?? null) ? $appInfo['manifest'] : [];
$isStandalone = (($appInfo['distribution'] ?? '') === 'standalone-web')
    || (($manifest['distribution'] ?? '') === 'standalone-web')
    || (($manifest['runtime'] ?? '') === 'iframe');
$htmlRel = (string)($appInfo['html_entry'] ?? ($manifest['entry']['html'] ?? ''));

if (!$isStandalone || $htmlRel === '' || strpos($htmlRel, '..') !== false || strpos($htmlRel, 'apps/') !== 0) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unsupported application entrypoint.';
    exit;
}

$absHtml = realpath($projectRoot . '/' . ltrim($htmlRel, '/'));
$absApps = realpath($projectRoot . '/apps');
if (!$absHtml || !$absApps || !is_file($absHtml)
    || strpos(str_replace('\\', '/', $absHtml), str_replace('\\', '/', $absApps) . '/') !== 0) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Entrypoint file not found.';
    exit;
}

// Compute site base path from SCRIPT_NAME (e.g. `/Atelier/system/endpoints/webapp.php` -> `/Atelier`)
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/system/endpoints/webapp.php'));
$siteBase = preg_replace('#/system/endpoints/webapp\.php$#i', '', $scriptName);
$siteBase = rtrim((string)$siteBase, '/');

$appDirRel = trim(str_replace('\\', '/', dirname($htmlRel)), '/');
$appDirAbs = realpath(dirname($absHtml));
$isExternalApp = (strpos($appDirRel, 'apps/external/') === 0)
    || (($appInfo['source'] ?? '') === 'external')
    || (($manifest['source'] ?? '') === 'external');

// AUD-J-09 / SEC-2026-C05: Enforce dedicated SOP origin isolation (`external_apps_origin`) on external web apps
// Note: Passive static image icons (png/svg/webp/ico/jpg/gif/avif) remain loadable via webapp.php?app=<id>&asset=<icon>
// from the main origin (served with nosniff + sandboxed SVG CSP) so Desktop/Taskbar/Settings show each app's real icon.
$isPassiveImageAsset = ($assetRel !== '' && preg_match('/\.(png|jpe?g|gif|webp|avif|ico|svg)$/i', $assetRel) === 1);
$hardPol = HardeningService::getPolicy($projectRoot);
$extOrigin = trim((string)($hardPol['external_apps_origin'] ?? ''));
$servedFromDedicatedOrigin = false;
if ($extOrigin !== '' && $isExternalApp && !$isPassiveImageAsset) {
    $normOrigin = static function (string $url): string {
        $p = @parse_url(trim($url));
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return '';
        $sch = strtolower((string)$p['scheme']);
        $host = strtolower((string)$p['host']);
        $port = isset($p['port']) ? (int)$p['port'] : ($sch === 'https' ? 443 : 80);
        return $sch . '://' . $host . ':' . $port;
    };
    // SEC-2026-L02: Gate X-Forwarded-Proto / X-Forwarded-Host strictly on configured trusted_proxies
    $authCfgOrigin = \Atelier\Kernel\Auth\AuthSettings::load($projectRoot);
    $trustedProxyOrigin = \Atelier\Kernel\Auth\AuthSettings::isTrustedProxy($authCfgOrigin);
    $reqHttps = \Atelier\Kernel\Auth\AuthSettings::isRequestHttps($projectRoot);
    $reqHost = ($trustedProxyOrigin && !empty($_SERVER['HTTP_X_FORWARDED_HOST']))
        ? trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'])[0])
        : trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqOrigin = $reqHost !== '' ? (($reqHttps ? 'https://' : 'http://') . $reqHost) : '';
    if ($reqOrigin === '' || $normOrigin($reqOrigin) !== $normOrigin($extOrigin)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'External applications must be loaded via the configured dedicated origin (external_apps_origin).';
        exit;
    }
    $servedFromDedicatedOrigin = true;
}

// Compute restrictive HTML CSP headers (shared between entrypoint HTML and any nested HTML asset)
$emitHtmlSecurityHeaders = static function () use ($servedFromDedicatedOrigin, $isExternalApp, $projectRoot, $extOrigin): void {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if ($servedFromDedicatedOrigin) {
        // Security (AUD-2026-14 / SEC-2026-C05): Restrict frame-ancestors to the configured main Atelier origin
        $authCfg = \Atelier\Kernel\Auth\AuthSettings::load($projectRoot);
        $pubBase = trim((string)($authCfg['public_base_url'] ?? ''));
        $mainOrigin = '';
        if ($pubBase !== '') {
            $mp = @parse_url($pubBase);
            if (is_array($mp) && !empty($mp['scheme']) && !empty($mp['host'])) {
                $mainOrigin = strtolower((string)$mp['scheme']) . '://' . strtolower((string)$mp['host'])
                    . (!empty($mp['port']) ? (':' . (int)$mp['port']) : '');
            }
        }
        $ancestors = $mainOrigin !== ''
            ? ("'self' " . $mainOrigin)
            : ((stripos($extOrigin, 'https://') === 0) ? "'self' https:" : "'self' https: http:");
        header("Content-Security-Policy: frame-ancestors {$ancestors}; object-src 'none';");
    } elseif ($isExternalApp) {
        // Security (SEC-2026-C05): Force opaque null origin via HTTP CSP sandbox even on direct top-level navigation
        header("Content-Security-Policy: sandbox allow-scripts allow-forms allow-downloads allow-modals; frame-ancestors 'self'; object-src 'none';");
        header('X-Frame-Options: SAMEORIGIN');
    } else {
        header("Content-Security-Policy: frame-ancestors 'self'; object-src 'none';");
        header('X-Frame-Options: SAMEORIGIN');
    }
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cache-Control: no-cache, must-revalidate');
};

// Static asset proxy mode (`?app=<id>&asset=<rel>` or `/webapp/<id>/<rel>`) so direct `/apps/external/` stays 403 on main origin
if ($assetRel !== '') {
    if (!$appDirAbs
        || strpos($assetRel, "\0") !== false
        || strpos($assetRel, '..') !== false
        || preg_match('#(^|/)\.#', $assetRel)
        || preg_match('/\.(php[0-9]?|phtml|phar|phps|pht|shtml|htaccess)$/i', $assetRel)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden asset path.';
        exit;
    }

    $candidate = $appDirAbs . '/' . $assetRel;
    // Split-bundle WASM/Trunk fallback (mirrors .htaccess: app/snippets/* -> snippets/*)
    if (!is_file($candidate) && preg_match('#^app/(snippets/.+)$#', $assetRel, $sm)) {
        $candidate = $appDirAbs . '/' . $sm[1];
    }
    $absAsset = realpath($candidate);
    $normAppDir = rtrim(str_replace('\\', '/', $appDirAbs), '/') . '/';
    if (!$absAsset || !is_file($absAsset) || strpos(str_replace('\\', '/', $absAsset), $normAppDir) !== 0) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Asset not found.';
        exit;
    }

    $ext = strtolower((string)pathinfo($absAsset, PATHINFO_EXTENSION));
    $mimeMap = [
        'js'          => 'application/javascript; charset=utf-8',
        'mjs'         => 'application/javascript; charset=utf-8',
        'css'         => 'text/css; charset=utf-8',
        'wasm'        => 'application/wasm',
        'json'        => 'application/json; charset=utf-8',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'map'         => 'application/json; charset=utf-8',
        'png'         => 'image/png',
        'jpg'         => 'image/jpeg',
        'jpeg'        => 'image/jpeg',
        'gif'         => 'image/gif',
        'webp'        => 'image/webp',
        'avif'        => 'image/avif',
        'ico'         => 'image/x-icon',
        'svg'         => 'image/svg+xml',
        'woff'        => 'font/woff',
        'woff2'       => 'font/woff2',
        'ttf'         => 'font/ttf',
        'otf'         => 'font/otf',
        'eot'         => 'application/vnd.ms-fontobject',
        'txt'         => 'text/plain; charset=utf-8',
        'xml'         => 'application/xml; charset=utf-8',
        'mp3'         => 'audio/mpeg',
        'ogg'         => 'audio/ogg',
        'wav'         => 'audio/wav',
        'mp4'         => 'video/mp4',
        'webm'        => 'video/webm',
        'bin'         => 'application/octet-stream',
        'data'        => 'application/octet-stream',
        'html'        => 'text/html; charset=utf-8',
        'htm'         => 'text/html; charset=utf-8'
    ];

    if ($ext === 'html' || $ext === 'htm') {
        $emitHtmlSecurityHeaders();
        readfile($absAsset);
        exit;
    }

    if ($ext === 'svgz') {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . rawurlencode(basename($absAsset)) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; sandbox;");
        readfile($absAsset);
        exit;
    }

    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if ($ext === 'svg') {
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; sandbox;");
    }
    // Allow opaque-origin sandboxed iframes (`Origin: null`) to load static ES modules / WASM / assets without credentials
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=300');
    readfile($absAsset);
    exit;
}

$htmlContent = @file_get_contents($absHtml);
if ($htmlContent === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to read application entrypoint.';
    exit;
}

$webAppBaseUrl = $isExternalApp
    ? (($siteBase !== '' ? $siteBase : '') . '/webapp/' . rawurlencode($appId) . '/')
    : (($siteBase !== '' ? $siteBase : '') . '/' . $appDirRel . '/');
$publicBase = (string)($manifest['publicBase'] ?? ($manifest['health']['public_base'] ?? ''));

if ($publicBase !== '') {
    $htmlContent = StandaloneWebAppManifestSynthesizer::rewriteHtmlPublicBase($htmlContent, $publicBase, $webAppBaseUrl);
} elseif (stripos($htmlContent, '<base ') === false) {
    $baseTag = '<base href="' . htmlspecialchars($webAppBaseUrl, ENT_QUOTES, 'UTF-8') . '">';
    if (preg_match('/<head\b[^>]*>/i', $htmlContent)) {
        $htmlContent = preg_replace('/(<head\b[^>]*>)/i', '$1' . $baseTag, $htmlContent, 1);
    } else {
        $htmlContent = $baseTag . $htmlContent;
    }
}

// Inject zero-privilege VFS PostMessage Shim synchronously before module/WASM scripts so sandboxed
// external apps (opaque null origin OR dedicated external_apps_origin) keep full Atelier VFS integration.
$shimFile = $projectRoot . '/system/userland/core/webapp-vfs-shim.js';
if (is_file($shimFile)) {
    $shimCode = (string)@file_get_contents($shimFile);
    if ($shimCode !== '') {
        $vfsDecl = $manifest['vfsBridge'] ?? true;
        $craftPrefix = '';
        if (isset($manifest['hostBridge']['prefix']) && is_string($manifest['hostBridge']['prefix'])) {
            $craftPrefix = trim($manifest['hostBridge']['prefix']);
        } elseif (isset($manifest['craftApiPrefix']) && is_string($manifest['craftApiPrefix'])) {
            $craftPrefix = trim($manifest['craftApiPrefix']);
        }
        $shimCfg = [
            'enabled'     => true,
            'hookOpen'    => true,
            'hookSave'    => true,
            'appId'       => $appId,
            'craftPrefix' => $craftPrefix
        ];
        if ($vfsDecl === false) {
            $shimCfg = ['enabled' => false, 'hookOpen' => false, 'hookSave' => false];
        } elseif (is_array($vfsDecl)) {
            if (array_key_exists('enabled', $vfsDecl) && $vfsDecl['enabled'] === false) $shimCfg['enabled'] = false;
            if (array_key_exists('hookOpen', $vfsDecl) && $vfsDecl['hookOpen'] === false) $shimCfg['hookOpen'] = false;
            if (array_key_exists('hookSave', $vfsDecl) && $vfsDecl['hookSave'] === false) $shimCfg['hookSave'] = false;
        }
        $safeShimCode = str_ireplace('</script', '<\/script', $shimCode);
        $cfgJson = json_encode($shimCfg, JSON_UNESCAPED_SLASHES) ?: '{}';
        $shimTag = '<script>window.__ATELIER_VFS_SHIM_CFG__=' . $cfgJson . ";\n" . $safeShimCode . '</script>';
        if (preg_match('/<base\b[^>]*>/i', $htmlContent)) {
            $htmlContent = (string)preg_replace_callback('/<base\b[^>]*>/i', static function (array $m) use ($shimTag): string {
                return $m[0] . $shimTag;
            }, $htmlContent, 1);
        } elseif (preg_match('/<head\b[^>]*>/i', $htmlContent)) {
            $htmlContent = (string)preg_replace_callback('/<head\b[^>]*>/i', static function (array $m) use ($shimTag): string {
                return $m[0] . $shimTag;
            }, $htmlContent, 1);
        } else {
            $htmlContent = $shimTag . $htmlContent;
        }
    }
}

$emitHtmlSecurityHeaders();
// Sandboxed external web app HTML entrypoint served with strict SOP/sandbox/frame-ancestors/Referrer-Policy headers
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request
echo $htmlContent;
