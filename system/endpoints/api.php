<?php
/**
 * Atelier WebOS - Kernel API Gateway
 * Minimal, secure, modular REST/JSON syscall dispatcher.
 */

$project_root = dirname(dirname(__DIR__));
require_once $project_root . '/system/boot/bootstrap.php';
require_once $project_root . '/system/kernel/functions.php';

use Atelier\Kernel\Actions\ActionRouter;
use Atelier\Kernel\Security\SecurityManager;

ensure_session_started();

$action = $_GET['action'] ?? $_POST['action'] ?? null;
$raw_body = [];
$request_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($request_method === 'POST') {
    $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($content_type, 'application/json') !== false) {
        // AUD-J-17: Enforce 16 MiB JSON body cap before decoding to prevent RAM exhaustion DoS
        $maxJsonBytes = 16777216;
        $declaredLen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        if ($declaredLen > $maxJsonBytes) {
            http_response_code(413);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'code' => 'payload_too_large', 'error' => 'JSON request payload exceeds 16 MB limit.']);
            exit;
        }
        $raw_input = file_get_contents('php://input', false, null, 0, $maxJsonBytes + 1);
        if (is_string($raw_input) && strlen($raw_input) > $maxJsonBytes) {
            http_response_code(413);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'code' => 'payload_too_large', 'error' => 'JSON request payload exceeds 16 MB limit.']);
            exit;
        }
        if ($raw_input) {
            $raw_body = (array)@json_decode($raw_input, true);
            if (empty($action) && isset($raw_body['action'])) {
                $action = (string)$raw_body['action'];
            }
        }
    }
}

$action = $action ?? 'get_gallery';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
}

// CSRF Verification on modifying actions (kernel + plugin-declared mutating actions)
if (ActionRouter::isMutatingAction($action, $project_root)) {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? $raw_body['csrf_token'] ?? '';
    if (!SecurityManager::verifyCsrfToken($csrf)) {
        http_response_code(403);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'code'    => 'invalid_csrf',
            'error'   => __t('api.err_invalid_csrf', [], null, $project_root)
        ]);
        exit;
    }
}

try {
    $result = ActionRouter::dispatch(
        $action,
        $raw_body,
        $real_base_dir,
        $ignore_list,
        $media_types,
        $gallery_title,
        $thumbnail_dir ?? '.thumbnails',
        $project_root
    );
} catch (\Throwable $e) {
    error_log('[Atelier API] Uncaught error for action "' . $action . '": ' . $e->getMessage());
    http_response_code(500);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'success' => false,
        'code'    => 'internal_error',
        'error'   => 'Internal server error.'
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($result === null) {
    http_response_code(404);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['success' => false, 'error' => __t('api.err_unknown_action', [], null, $project_root)]);
    exit;
}

http_response_code($result['status'] ?? 200);
$data = $result['data'] ?? $result;
if (function_exists('sanitize_utf8')) {
    $data = sanitize_utf8($data);
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
}
// Content-Type: application/json + X-Content-Type-Options: nosniff + JSON_HEX_TAG prevent HTML/XSS interpretation
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request
echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
exit;
