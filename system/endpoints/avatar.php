<?php
/**
 * Atelier by GallusTech - Secure User Avatar Serving Endpoint
 * Serves validated raster avatars from `storage/avatars/` (protected by .htaccess)
 * with strict MIME, nosniff, and zero-script CSP headers.
 */
require_once __DIR__ . '/../boot/bootstrap.php';
require_once __DIR__ . '/../kernel/functions.php';

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\UserManager;

AuthManager::ensureSessionStarted();
if (!AuthManager::isLoggedIn()) {
    http_response_code(403);
    exit;
}

$uid = isset($_GET['u']) ? (int)$_GET['u'] : 0;
if ($uid <= 0) {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__, 2);
$resolved = UserManager::resolveUserAvatarFile($projectRoot, $uid);
if (!$resolved || !is_file($resolved['path'])) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $resolved['mime']);
header('Content-Length: ' . filesize($resolved['path']));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=3600');
readfile($resolved['path']);
exit;
