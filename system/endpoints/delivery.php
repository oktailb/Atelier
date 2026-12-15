<?php
/**
 * Atelier by GallusTech - Client Delivery Gallery Endpoint (Phase D)
 * Serves:
 *   - Clean White-Label client delivery portal (`/s/<token>` or `delivery.php?token=<token>`)
 *   - Dynamic GD watermarked thumbnails & previews (`&asset=thumb|preview&item=...`)
 *   - Protected HD original downloads (`&asset=hd&item=...`, strictly 403 when `allow_hd_download = 0`)
 *   - Selective HD ZIP downloads (`&asset=zip&favorites_only=1` or `&items=...`, strictly 403 when locked)
 */

if (!defined('ATELIER_BOOTED')) {
    $project_root = dirname(dirname(__DIR__));
    require_once $project_root . '/system/boot/bootstrap.php';
    require_once $project_root . '/system/kernel/functions.php';
} else {
    $project_root = isset($project_root) ? (string)$project_root : dirname(dirname(__DIR__));
}

use Atelier\Kernel\BrandingService;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Media\DeliveryGalleryService;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\CsrfManager;
use Atelier\Kernel\Security\HardeningService;
use Atelier\Kernel\Security\RateLimiter;

ensure_session_started();

$token = trim((string)($_GET['token'] ?? $_GET['share'] ?? $_POST['token'] ?? ''));
$assetMode = strtolower(trim((string)($_GET['asset'] ?? $_POST['asset'] ?? '')));

$resolved = DeliveryGalleryService::resolveLink($project_root, $token);
if (empty($resolved['ok'])) {
    http_response_code((int)($resolved['status'] ?? 404));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none';");
    header('Content-Type: text/html; charset=utf-8');
    $errEsc = htmlspecialchars((string)($resolved['error'] ?? 'Gallery unavailable.'), ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gallery Unavailable</title></head><body style="font-family:system-ui,sans-serif;background:#0f172a;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center;"><div style="max-width:440px;padding:28px;border-radius:16px;background:#1e293b;border:1px solid rgba(255,255,255,0.12);"><h2>🔗 ' . $errEsc . '</h2></div></body></html>';
    exit;
}

$link = $resolved['link'];
$unlocked = DeliveryGalleryService::isUnlockedForSession($link);

// Security (AUD-2026-04 / SEC-2026-H10): Emit sandboxed CSP & force attachment on active web/XML/SVGZ types
$emitSafeAssetHeaders = static function (string $ext, string $mime, string $disposition, string $filename): void {
    $e = strtolower($ext);
    $activeForceDownload = ['svgz', 'xml', 'xhtml', 'html', 'htm', 'xsl', 'xslt', 'mhtml', 'mht', 'swf', 'js', 'mjs', 'cjs', 'css'];
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if (in_array($e, $activeForceDownload, true) || preg_match('#(?:text/html|application/xhtml|application/xml|text/xml|javascript)#i', $mime)) {
        header('Content-Type: application/octet-stream');
        header("Content-Security-Policy: default-src 'none'; sandbox;");
        header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
        return;
    }
    if ($e === 'svg' || stripos($mime, 'svg') !== false) {
        header('Content-Type: image/svg+xml');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; sandbox;");
        header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($filename) . '"');
        return;
    }
    header('Content-Type: ' . $mime);
    header("Content-Security-Policy: default-src 'none'; sandbox;");
    header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($filename) . '"');
};

// -----------------------------------------------------------------------------
// 1. BINARY ASSET SERVING (thumb / preview / hd / zip)
// -----------------------------------------------------------------------------
if ($assetMode !== '') {
    if (!$unlocked) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Authentication required.';
        exit;
    }

    $allowHd = !isset($link['allow_hd_download']) || !empty($link['allow_hd_download']);
    $wmText = trim((string)($link['watermark_text'] ?? ''));
    $wmOpacity = (int)($link['watermark_opacity'] ?? 35);
    $wmPosition = (string)($link['watermark_position'] ?? 'diagonal');

    if ($assetMode === 'zip') {
        // SEC-2026-M14: Block delivery ZIP generation / slot writes during Maintenance Mode (503)
        if (\Atelier\Kernel\Ops\MaintenanceAndMigrationService::isMaintenanceActive($project_root)) {
            http_response_code(503);
            header('Retry-After: 60');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'code' => 'maintenance_mode', 'error' => 'Instance is in maintenance mode.'], JSON_HEX_TAG);
            exit;
        }
        // Security (AUD-2026-20): Require POST + CSRF + rate limit for server-side ZIP generation
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'POST required for archive downloads.'], JSON_HEX_TAG);
            exit;
        }
        $csrfSubmitted = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!CsrfManager::verifyToken($csrfSubmitted)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.'], JSON_HEX_TAG);
            exit;
        }
        $zipRlKey = 'delivery_zip_' . md5((string)$link['token'] . '|' . RateLimiter::getClientIp());
        if (!RateLimiter::check($zipRlKey, 10, 300)) {
            http_response_code(429);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Too many archive download requests.'], JSON_HEX_TAG);
            exit;
        }
        RateLimiter::increment($zipRlKey);

        $reqItemsRaw = $_POST['items'] ?? [];
        if (is_string($reqItemsRaw)) {
            $dec = @json_decode($reqItemsRaw, true);
            $reqItems = is_array($dec) ? $dec : array_filter(explode(',', $reqItemsRaw));
        } else {
            $reqItems = is_array($reqItemsRaw) ? $reqItemsRaw : [];
        }
        $favOnly = !empty($_POST['favorites_only']);
        $zipRes = DeliveryGalleryService::buildSelectedZip($project_root, $real_base_dir, $link, $reqItems, $favOnly);
        if (empty($zipRes['success'])) {
            http_response_code((int)($zipRes['status'] ?? 403));
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            // JSON API error payload with JSON_HEX_TAG + nosniff
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode($zipRes, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
            exit;
        }
        $zipPath = (string)$zipRes['zip_path'];
        $zipName = (string)$zipRes['zip_name'];
        // Always clean up temp ZIP even on mid-transfer client abort (AUD-2026-20)
        register_shutdown_function(static function () use ($zipPath): void {
            if ($zipPath !== '' && is_file($zipPath)) {
                @unlink($zipPath);
            }
        });
        if (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox;");
        header('Content-Disposition: attachment; filename="' . rawurlencode($zipName) . '"');
        header('Content-Length: ' . (int)@filesize($zipPath));
        header('Cache-Control: private, no-store, max-age=0');
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    $itemRel = (string)($_GET['item'] ?? '');
    $itemInfo = DeliveryGalleryService::resolveItemInsideShare($real_base_dir, $link, $itemRel);
    if (!$itemInfo) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Item not found.';
        exit;
    }

    $isItemEncrypted = DeliveryGalleryService::isFileAte2Encrypted($itemInfo['abs']);
    $isE2eeShare = !empty($link['e2ee_keyring']);

    if ($assetMode === 'raw') {
        if ($isItemEncrypted) {
            if (!$isE2eeShare) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'code'    => 'e2ee_missing_keyring',
                    'error'   => 'This share targets an E2EE folder but was created without a Zero-Knowledge keyring.'
                ], JSON_HEX_TAG);
                exit;
            }
            // SEC-2026-M05: Enforce atomic max_downloads quota on E2EE `asset=raw` deliveries
            if (!DeliveryGalleryService::consumeDownloadSlot($project_root, $link)) {
                http_response_code(410);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Download quota reached.';
                exit;
            }
            header('Content-Type: application/octet-stream');
            header('X-Atelier-E2EE: ate2');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; sandbox;");
            header('Content-Length: ' . (int)@filesize($itemInfo['abs']));
            header(!empty($link['max_downloads']) ? 'Cache-Control: private, no-store, max-age=0' : 'Cache-Control: private, max-age=600');
            readfile($itemInfo['abs']);
            exit;
        }
        if (!$allowHd) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'code' => 'hd_download_locked', 'error' => 'Original access is disabled on this gallery.'], JSON_HEX_TAG);
            exit;
        }
        // Security (AUD-2026-20): Enforce atomic max_downloads quota on plaintext `asset=raw`
        if (!DeliveryGalleryService::consumeDownloadSlot($project_root, $link)) {
            http_response_code(410);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Download quota reached.';
            exit;
        }
        $mime = FormatRegistry::getHttpContentType($itemInfo['ext'], $project_root, is_array($media_types ?? null) ? $media_types : []);
        $emitSafeAssetHeaders($itemInfo['ext'], $mime, 'inline', basename($itemInfo['abs']));
        header('Content-Length: ' . (int)@filesize($itemInfo['abs']));
        header('Cache-Control: private, no-store, max-age=0');
        readfile($itemInfo['abs']);
        exit;
    }

    if ($assetMode === 'hd') {
        if (!$allowHd) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'code'    => 'hd_download_locked',
                'error'   => 'HD original downloads are disabled on this gallery.'
            ], JSON_HEX_TAG);
            exit;
        }
        if (!DeliveryGalleryService::consumeDownloadSlot($project_root, $link)) {
            http_response_code(410);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Download quota reached.';
            exit;
        }
        $mime = FormatRegistry::getHttpContentType($itemInfo['ext'], $project_root, is_array($media_types ?? null) ? $media_types : []);
        $emitSafeAssetHeaders($itemInfo['ext'], $mime, 'attachment', basename($itemInfo['abs']));
        header('Content-Length: ' . (int)@filesize($itemInfo['abs']));
        header('Cache-Control: private, no-store, max-age=0');
        readfile($itemInfo['abs']);
        exit;
    }

    // Never attempt GD image decoding on E2EE `ATE2` encrypted files (client must decrypt via `asset=raw` + `#k=`)
    if ($isItemEncrypted) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'code'    => 'e2ee_encrypted_asset',
            'error'   => 'E2EE encrypted asset cannot be rendered server-side; decrypt client-side with #k= fragment.'
        ], JSON_HEX_TAG);
        exit;
    }

    // `thumb` (max 640px) or `preview` (max 1600px)
    $isImage = in_array($itemInfo['ext'], ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true);
    if ($isImage) {
        $effectiveWm = $wmText;
        if ($effectiveWm === '' && !$allowHd) {
            $brandTmp = BrandingService::getPublicBranding($project_root, (string)($gallery_title ?? 'Atelier'), '');
            $effectiveWm = 'PROOF · ' . (string)$brandTmp['brand_name'];
        }
        $maxW = ($assetMode === 'thumb') ? 640 : 1500;
        $rendered = DeliveryGalleryService::renderPreviewImage(
            $project_root,
            $itemInfo['abs'],
            $effectiveWm,
            $wmOpacity,
            $wmPosition,
            $maxW
        );
        if ($rendered !== null && is_file($rendered)) {
            header('Content-Type: image/jpeg');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; sandbox;");
            header('Cache-Control: private, max-age=3600');
            header('Content-Length: ' . (int)@filesize($rendered));
            readfile($rendered);
            exit;
        }
        // Fail-closed: if GD is missing and HD is locked, NEVER leak unwatermarked HD original!
        if (!$allowHd || $wmText !== '') {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Watermarked preview requires PHP GD extension.';
            exit;
        }
    }

    // Security (AUD-2026-20): Non-raster fallback MUST NOT leak original files when `allow_hd_download = 0` or quota exhausted
    if (!$allowHd) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'code'    => 'hd_download_locked',
            'error'   => 'Original file preview is disabled on this proof-only gallery.'
        ], JSON_HEX_TAG);
        exit;
    }
    // SEC-2026-M05: Atomically consume a download slot on non-raster original fallback previews
    if (!DeliveryGalleryService::consumeDownloadSlot($project_root, $link)) {
        http_response_code(410);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Download quota reached.';
        exit;
    }

    $mime = FormatRegistry::getHttpContentType($itemInfo['ext'], $project_root, is_array($media_types ?? null) ? $media_types : []);
    $emitSafeAssetHeaders($itemInfo['ext'], $mime, 'inline', basename($itemInfo['abs']));
    header('Content-Length: ' . (int)@filesize($itemInfo['abs']));
    header(!empty($link['max_downloads']) ? 'Cache-Control: private, no-store, max-age=0' : 'Cache-Control: private, max-age=600');
    readfile($itemInfo['abs']);
    exit;
}

// -----------------------------------------------------------------------------
// 2. STANDALONE CLIENT DELIVERY GALLERY HTML PAGE
// -----------------------------------------------------------------------------
$nonce = base64_encode(random_bytes(16));
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; frame-src 'self' blob:; connect-src 'self'; font-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'self';");
header('Content-Type: text/html; charset=utf-8');

$isE2eeShare = !empty($link['e2ee_keyring']);

$available_locales = get_available_locales($real_base_dir);
$default_locale = detect_browser_locale($available_locales, 'fr');
$initial_translations = load_locale_translations($real_base_dir, $default_locale);

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
if (preg_match('#^(.*)/system/endpoints/[^/]+$#', $scriptName, $m)) {
    $appBase = $m[1];
} elseif (preg_match('#^(.*)/s/[A-Za-z0-9_-]{12,128}/?$#', $scriptName, $m)) {
    $appBase = $m[1];
} else {
    $appBase = dirname($scriptName);
}
$appBase = rtrim(str_replace('\\', '/', $appBase), '/');
if ($appBase === '.') {
    $appBase = '';
}
$baseHref = ($appBase === '' ? '' : $appBase) . '/';

$branding = BrandingService::getPublicBranding(
    $project_root,
    (string)($gallery_title ?? 'Atelier'),
    (string)($gallery_brand_subtitle ?? 'by GallusTech')
);
$brandName = (string)$branding['brand_name'];
$accent1 = (string)$branding['accent_color'];
$accent2 = (string)$branding['accent_secondary'];
$rawFavicon = !empty($branding['favicon_url']) ? (string)$branding['favicon_url'] : '';
if ($rawFavicon !== '' && !preg_match('#^(?:https?://|data:|/)#i', $rawFavicon)) {
    $rawFavicon = $baseHref . ltrim($rawFavicon, '/');
}
$faviconHref = $rawFavicon !== ''
    ? $rawFavicon
    : "data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'><rect width='64' height='64' rx='16' fill='" . rawurlencode($accent1) . "'/><text x='32' y='44' font-size='34' font-family='sans-serif' font-weight='bold' fill='%23fff' text-anchor='middle'>" . rawurlencode(mb_strtoupper(mb_substr($brandName, 0, 1, 'UTF-8'), 'UTF-8')) . "</text></svg>";

$csrfToken = CsrfManager::getToken();
$h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Security (AUD-2026-29): Hide private share label/message before password unlock
$visibleLabel = $unlocked ? (string)($link['label'] ?? '') : '';
$visibleClientMessage = $unlocked ? (string)($link['client_message'] ?? '') : '';

$bootConfig = [
    'token'             => (string)$link['token'],
    'base_path'         => $baseHref,
    'label'             => $visibleLabel,
    'unlocked'          => $unlocked,
    'requires_password' => !$unlocked && !empty($link['password_hash']),
    'default_layout'    => (string)($link['delivery_layout'] ?? 'mosaic'),
    'allow_proofing'    => !isset($link['allow_proofing']) || !empty($link['allow_proofing']),
    'allow_hd_download' => !isset($link['allow_hd_download']) || !empty($link['allow_hd_download']),
    'allow_zip'         => !isset($link['allow_zip']) || !empty($link['allow_zip']),
    'proofing_locked'   => !empty($link['proofing_locked']),
    'watermark_text'    => $isE2eeShare ? '' : (string)($link['watermark_text'] ?? ''),
    'client_message'    => $visibleClientMessage,
    'is_e2ee_share'     => $isE2eeShare,
    'branding'          => $branding,
    'csrf_token'        => $csrfToken,
    'locale'            => $default_locale,
    'translations'      => $initial_translations
];
?>
<!DOCTYPE html>
<html lang="<?= $h($default_locale) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <base href="<?= $h($baseHref) ?>">
  <meta name="csrf-token" content="<?= $h($csrfToken) ?>">
  <meta name="theme-color" content="<?= $h($accent1) ?>">
  <link rel="icon" href="<?= $h($faviconHref) ?>">
  <title><?= $h(($visibleLabel !== '' ? $visibleLabel : 'Gallery') . ' — ' . $brandName) ?></title>
  <style>
    :root {
      --dl-accent: <?= $h($accent1) ?>;
      --dl-accent-2: <?= $h($accent2) ?>;
    }
  </style>
  <link rel="stylesheet" href="<?= $h($baseHref) ?>system/userland/delivery/delivery-gallery.css?v=<?= @filemtime($project_root . '/system/userland/delivery/delivery-gallery.css') ?: '1' ?>">
  <script src="<?= $h($baseHref) ?>system/userland/core/SyscallClient.js?v=<?= @filemtime($project_root . '/system/userland/core/SyscallClient.js') ?: '1' ?>" defer></script>
<?php if ($isE2eeShare): ?>
  <script src="<?= $h($baseHref) ?>system/userland/services/E2eeCryptoService.js?v=<?= @filemtime($project_root . '/system/userland/services/E2eeCryptoService.js') ?: '1' ?>" defer></script>
<?php endif; ?>
  <script src="<?= $h($baseHref) ?>system/userland/delivery/delivery-gallery.js?v=<?= @filemtime($project_root . '/system/userland/delivery/delivery-gallery.js') ?: '1' ?>" defer></script>
</head>
<body class="dl-body" data-layout="<?= $h($link['delivery_layout'] ?? 'mosaic') ?>">
  <div id="deliveryGalleryApp" class="dl-app">
    <div class="dl-loading">⏳</div>
  </div>
  <script nonce="<?= $h($nonce) ?>">
    window.ATELIER_DELIVERY_BOOT = <?= json_encode($bootConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    window.CSRF_TOKEN = window.ATELIER_DELIVERY_BOOT.csrf_token;
    window.ATELIER_CSRF_TOKEN = window.ATELIER_DELIVERY_BOOT.csrf_token;
  </script>
</body>
</html>
