<?php
namespace Atelier\Kernel\Api;

use Atelier\Kernel\Security\SecurityManager;
use Atelier\Kernel\Security\CsrfManager;

/**
 * Atelier WebOS - Unified App API Endpoint Gateway
 * Standardizes session management, JSON parsing, CSRF verification, error handling, and response delivery for app backends.
 */
class AppEndpoint {

    /**
     * Run an app API action handler with standard boilerplate handling
     * 
     * @param string $app_id Application identifier (e.g. 'tribune', 'explorer')
     * @param callable $handler Function signature: fn(string $action, array $params, array $context): ?array
     * @param array $options Configuration options (e.g. ['mutating_actions' => [...], 'require_admin' => [...]])
     */
    public static function handle(string $app_id, callable $handler, array $options = []): void {
        global $real_base_dir, $ignore_list, $media_types, $gallery_title, $thumbnail_dir;

        $project_root = str_replace('\\', '/', dirname(dirname(dirname(__DIR__))));

        // Ensure session is active & revalidate active user status (AUD-2026-33)
        if (function_exists('ensure_session_started')) {
            ensure_session_started();
        } else {
            SecurityManager::ensureSessionStarted();
        }
        \Atelier\Kernel\Auth\AuthManager::revalidateActiveUser($project_root);

        // Set JSON Header
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        // Resolve Action
        $action = $_GET['action'] ?? $_POST['action'] ?? null;
        $raw_body = [];
        $request_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($request_method === 'POST') {
            $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (stripos($content_type, 'application/json') !== false) {
                $max_json_bytes = 16 * 1024 * 1024;
                $content_len = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
                if ($content_len > $max_json_bytes) {
                    http_response_code(413);
                    echo json_encode(['success' => false, 'error' => 'JSON payload too large.']);
                    exit;
                }
                $raw_input = file_get_contents('php://input', false, null, 0, $max_json_bytes + 1);
                if (is_string($raw_input) && strlen($raw_input) > $max_json_bytes) {
                    http_response_code(413);
                    echo json_encode(['success' => false, 'error' => 'JSON payload too large.']);
                    exit;
                }
                if ($raw_input) {
                    $decoded_body = @json_decode($raw_input, true);
                    if (is_array($decoded_body)) {
                        $raw_body = $decoded_body;
                    }
                    if (empty($action) && isset($raw_body['action'])) {
                        $action = (string)$raw_body['action'];
                    }
                }
            }
        }

        if (empty($action)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Action requise.']);
            exit;
        }

        $mutating_actions = $options['mutating_actions'] ?? [];
        $admin_actions = $options['require_admin'] ?? [];

        // Verify CSRF token for mutating actions
        if (in_array($action, $mutating_actions, true)) {
            $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? $raw_body['csrf_token'] ?? '';
            if (!SecurityManager::verifyCsrfToken($csrf)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Jeton CSRF invalide ou expiré.']);
                exit;
            }
        }

        // Verify Admin permission if required
        if (in_array($action, $admin_actions, true)) {
            if (!SecurityManager::isAdminLoggedIn()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Privilèges administrateur requis.']);
                exit;
            }
        }

        $base_dir = $real_base_dir ?? $project_root;
        $params = array_merge($_GET, $_POST, $raw_body);

        $context = [
            'app_id'        => $app_id,
            'project_root'  => $project_root,
            'base_dir'      => $base_dir,
            'media_dir'     => $base_dir,
            'ignore_list'   => $ignore_list ?? [],
            'media_types'   => $media_types ?? [],
            'gallery_title' => $gallery_title ?? 'Atelier by GallusTech',
            'thumbnail_dir' => $thumbnail_dir ?? '.thumbnails',
            'raw_body'      => $raw_body,
            'is_admin'      => SecurityManager::isAdminLoggedIn()
        ];

        try {
            $result = $handler($action, $params, $context);

            if ($result === null) {
                http_response_code(404);
                $safe_app = preg_replace('/[^a-zA-Z0-9_.-]/', '', $app_id);
                echo json_encode(
                    ['success' => false, 'error' => "Action inconnue pour l'application {$safe_app}."],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
                );
                exit;
            }

            $status = $result['status'] ?? 200;
            $data = $result['data'] ?? $result;

            http_response_code($status);

            if (function_exists('sanitize_utf8')) {
                $data = sanitize_utf8($data);
            }

            // Content-Type: application/json + X-Content-Type-Options: nosniff + JSON_HEX_TAG prevent HTML/XSS interpretation
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
            exit;

        } catch (\Throwable $e) {
            @error_log('[Atelier AppEndpoint:' . $app_id . '] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error'   => 'Erreur interne de traitement.'
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
