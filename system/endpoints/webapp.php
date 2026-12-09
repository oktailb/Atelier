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

$htmlContent = @file_get_contents($absHtml);
if ($htmlContent === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to read application entrypoint.';
    exit;
}

// Compute site base path from SCRIPT_NAME (e.g. `/Atelier/system/endpoints/webapp.php` -> `/Atelier`)
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/system/endpoints/webapp.php'));
$siteBase = preg_replace('#/system/endpoints/webapp\.php$#i', '', $scriptName);
$siteBase = rtrim((string)$siteBase, '/');

$appDirRel = trim(str_replace('\\', '/', dirname($htmlRel)), '/');
$isExternalApp = (strpos($appDirRel, 'apps/external/') === 0)
    || (($appInfo['source'] ?? '') === 'external')
    || (($manifest['source'] ?? '') === 'external');

// AUD-J-09: Enforce dedicated SOP origin isolation (`external_apps_origin`) on external web apps
$hardPol = HardeningService::getPolicy($projectRoot);
$extOrigin = trim((string)($hardPol['external_apps_origin'] ?? ''));
$servedFromDedicatedOrigin = false;
if ($extOrigin !== '' && $isExternalApp) {
    $normOrigin = static function (string $url): string {
        $p = @parse_url(trim($url));
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return '';
        $sch = strtolower((string)$p['scheme']);
        $host = strtolower((string)$p['host']);
        $port = isset($p['port']) ? (int)$p['port'] : ($sch === 'https' ? 443 : 80);
        return $sch . '://' . $host . ':' . $port;
    };
    $reqHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $reqHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqOrigin = $reqHost !== '' ? (($reqHttps ? 'https://' : 'http://') . $reqHost) : '';
    if ($reqOrigin === '' || $normOrigin($reqOrigin) !== $normOrigin($extOrigin)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'External applications must be loaded via the configured dedicated origin (external_apps_origin).';
        exit;
    }
    $servedFromDedicatedOrigin = true;
}

$webAppBaseUrl = ($siteBase !== '' ? $siteBase : '') . '/' . $appDirRel . '/';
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

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if ($servedFromDedicatedOrigin) {
    // Security (AUD-2026-14): Restrict frame-ancestors to the configured main Atelier origin when known
    $authCfg = \Atelier\Kernel\Auth\AuthSettings::load($project_root);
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
    header("Content-Security-Policy: frame-ancestors {$ancestors};");
} else {
    header('X-Frame-Options: SAMEORIGIN');
}
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header('Cache-Control: no-cache, must-revalidate');
// Sandboxed external web app HTML entrypoint served with strict SOP/frame-ancestors/Referrer-Policy headers
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request
echo $htmlContent;
