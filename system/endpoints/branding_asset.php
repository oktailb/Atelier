<?php
/**
 * Atelier by GallusTech - Safe White-Label Asset Endpoint (`branding_asset.php`)
 * Serves uploaded instance logo or favicon from `storage/branding/` with strict headers
 * and sandboxed CSP for SVG assets.
 */

$project_root = dirname(dirname(__DIR__));
require_once $project_root . '/system/boot/bootstrap.php';
require_once $project_root . '/system/kernel/functions.php';

use Atelier\Kernel\BrandingService;

$kind = strtolower(trim((string)($_GET['kind'] ?? 'logo')));
$asset = BrandingService::resolveAssetPath($project_root, $kind);

if (!$asset || !is_file($asset['path'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

$mtime = (int)@filemtime($asset['path']);
$size = (int)@filesize($asset['path']);
$etag = '"' . md5($asset['path'] . '|' . $mtime . '|' . $size) . '"';

header('Content-Type: ' . $asset['mime']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

if (!empty($asset['is_svg'])) {
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; sandbox;");
}

$ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) : '';
if ($ifNoneMatch !== '' && $ifNoneMatch === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . $size);
readfile($asset['path']);
exit;
