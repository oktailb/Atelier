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

// Security (AUD-2026-31 / SEC-2026-M15): Derive $davPath directly from REQUEST_URI (never trust query-string dav_path)
$davPath = '';
$reqUri = (string)($_SERVER['REQUEST_URI'] ?? '');
$reqPath = (string)(parse_url($reqUri, PHP_URL_PATH) ?: '');
if ($reqPath !== '') {
    $davPrefix = $davBaseUrl . '/';
    if ($reqPath === $davBaseUrl || $reqPath === $davPrefix) {
        $davPath = '';
    } elseif (strpos($reqPath, $davPrefix) === 0) {
        $davPath = rawurldecode(substr($reqPath, strlen($davPrefix)));
    } elseif (preg_match('#^/dav(?:/(.*))?$#', $reqPath, $dm)) {
        $davPath = isset($dm[1]) ? rawurldecode($dm[1]) : '';
    }
}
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
// SEC-2026-M14: Enforce Maintenance Mode write-lock on mutating WebDAV verbs
if (in_array($method, ['PUT', 'MKCOL', 'DELETE', 'MOVE', 'COPY', 'PROPPATCH', 'LOCK', 'UNLOCK'], true)
    && \Atelier\Kernel\Ops\MaintenanceAndMigrationService::isMaintenanceActive($projectRoot)) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Service Unavailable: instance is currently in maintenance mode.';
    exit;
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
    'body'          => '',
    'body_file'     => null
];
if ($req['auth_user'] === null) {
    unset($req['auth_user'], $req['auth_pass']);
}

$bodyTmpFile = null;
$earlyResp = null;
if ($method === 'PUT') {
    // AUD-J-06: Authenticate & verify write scope BEFORE reading php://input to disk (anti-disk-DoS)
    $pre = WebDavServer::preAuthenticatePut($projectRoot, $mediaDir, $req);
    if (empty($pre['ok'])) {
        $earlyResp = $pre['response'];
    } else {
        $req['_verified_auth'] = $pre['auth'];
        $maxPutBytes = (int)($pre['max_bytes'] ?? 2147483648);
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        if ($contentLength > $maxPutBytes) {
            $earlyResp = [
                'status'    => 413,
                'headers'   => ['Content-Type' => 'text/plain; charset=utf-8'],
                'body'      => 'Payload Too Large (exceeds WebDAV upload/quota ceiling).',
                'file_path' => null
            ];
        } else {
            // Stream PUT payload directly to a private temporary file with strict byte ceiling (SEC-AUD-25 + AUD-J-06)
            $tmpDir = \Atelier\Kernel\Config\ConfigStore::getStorageDir($projectRoot) . '/chunks';
            if (!is_dir($tmpDir)) {
                @mkdir($tmpDir, 0700, true);
            }
            $candidateTmp = $tmpDir . '/dav_put_' . bin2hex(random_bytes(8)) . '.tmp';
            $inFp = @fopen('php://input', 'rb');
            $outFp = @fopen($candidateTmp, 'wb');
            if ($inFp && $outFp) {
                @chmod($candidateTmp, 0600);
                $streamed = 0;
                $exceeded = false;
                while (!feof($inFp)) {
                    $chunk = fread($inFp, 65536);
                    if ($chunk === false || $chunk === '') {
                        if ($chunk === false) break;
                        continue;
                    }
                    $streamed += strlen($chunk);
                    if ($streamed > $maxPutBytes) {
                        $exceeded = true;
                        break;
                    }
                    fwrite($outFp, $chunk);
                }
                fclose($inFp);
                fclose($outFp);
                if ($exceeded) {
                    @unlink($candidateTmp);
                    $earlyResp = [
                        'status'    => 413,
                        'headers'   => ['Content-Type' => 'text/plain; charset=utf-8'],
                        'body'      => 'Payload Too Large (exceeds WebDAV upload/quota ceiling).',
                        'file_path' => null
                    ];
                } else {
                    $bodyTmpFile = $candidateTmp;
                    $req['body_file'] = $bodyTmpFile;
                }
            } else {
                if ($inFp) fclose($inFp);
                if ($outFp) fclose($outFp);
                if (file_exists($candidateTmp)) @unlink($candidateTmp);
            }
        }
    }
}

try {
    $resp = $earlyResp ?? WebDavServer::handleRequest($projectRoot, $mediaDir, $req);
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
    // WebDAV XML/plain protocol response with strict Content-Type & CSP/nosniff headers set by WebDavServer
    // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    echo (string)($resp['body'] ?? '');
}
