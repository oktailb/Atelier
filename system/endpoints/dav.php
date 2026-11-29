<?php
/**
 * Atelier by GallusTech - WebDAV HTTP Endpoint (`system/endpoints/dav.php` -> `/dav/`)
 */

require_once __DIR__ . '/../boot/bootstrap.php';

use Atelier\Kernel\Dav\WebDavServer;

$projectRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
$mediaDir = $real_base_dir ?? ($projectRoot . '/storage/media');

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/system/endpoints/dav.php'));
$siteBase = rtrim((string)preg_replace('#/system/endpoints/dav\.php$#i', '', $scriptName), '/');
$davBaseUrl = ($siteBase !== '' ? $siteBase : '') . '/dav';

$davPath = isset($_GET['dav_path']) ? (string)$_GET['dav_path'] : '';
if ($davPath === '' && !empty($_SERVER['PATH_INFO'])) {
    $davPath = ltrim((string)$_SERVER['PATH_INFO'], '/');
}

$authHeader = $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? '';
if ($authHeader === '' && function_exists('apache_request_headers')) {
    $hdrs = @apache_request_headers() ?: [];
    foreach ($hdrs as $k => $v) {
        if (strtolower((string)$k) === 'authorization') {
            $authHeader = (string)$v;
            break;
        }
    }
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$body = '';
$bodyTmpFile = null;
if ($method === 'PUT') {
    // Stream PUT payload directly to a private temporary file instead of loading multi-GB files into RAM (SEC-AUD-25)
    $tmpDir = \Atelier\Kernel\Config\ConfigStore::getStorageDir($projectRoot) . '/chunks';
    if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0700, true);
    }
    $candidateTmp = $tmpDir . '/dav_put_' . bin2hex(random_bytes(8)) . '.tmp';
    $inFp = @fopen('php://input', 'rb');
    $outFp = @fopen($candidateTmp, 'wb');
    if ($inFp && $outFp) {
        @chmod($candidateTmp, 0600);
        stream_copy_to_stream($inFp, $outFp);
        fclose($inFp);
        fclose($outFp);
        $bodyTmpFile = $candidateTmp;
    } else {
        if ($inFp) fclose($inFp);
        if ($outFp) fclose($outFp);
        if (file_exists($candidateTmp)) @unlink($candidateTmp);
    }
}

$req = [
    'method'        => $method,
    'dav_path'      => $davPath,
    'dav_base_url'  => $davBaseUrl,
    'authorization' => $authHeader,
    'auth_user'     => $_SERVER['PHP_AUTH_USER'] ?? null,
    'auth_pass'     => $_SERVER['PHP_AUTH_PW'] ?? null,
    'depth'         => $_SERVER['HTTP_DEPTH'] ?? '1',
    'destination'   => $_SERVER['HTTP_DESTINATION'] ?? '',
    'overwrite'     => $_SERVER['HTTP_OVERWRITE'] ?? 'T',
    'client_ip'     => $_SERVER['REMOTE_ADDR'] ?? '',
    'body'          => $body,
    'body_file'     => $bodyTmpFile
];

if ($req['auth_user'] === null) {
    unset($req['auth_user'], $req['auth_pass']);
}

try {
    $resp = WebDavServer::handleRequest($projectRoot, $mediaDir, $req);
} finally {
    if ($bodyTmpFile !== null && file_exists($bodyTmpFile)) {
        @unlink($bodyTmpFile);
    }
}

http_response_code((int)($resp['status'] ?? 200));
foreach (($resp['headers'] ?? []) as $hName => $hVal) {
    header("{$hName}: {$hVal}");
}

if (!empty($resp['file_path']) && is_file((string)$resp['file_path'])) {
    if (function_exists('ob_get_level')) {
        while (ob_get_level() > 0) @ob_end_clean();
    }
    readfile((string)$resp['file_path']);
} else {
    echo (string)($resp['body'] ?? '');
}
