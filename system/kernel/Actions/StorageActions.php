<?php
/**
 * Atelier by GallusTech - Phase B Storage, External Mounts, Chunked Uploads, Trash, Versioning & File Index Controller
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AppPasswordManager;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\AuthSettings;
use Atelier\Kernel\Backup\InstanceBackupService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\FS\CacheManager;
use Atelier\Kernel\FS\ChunkedUploadManager;
use Atelier\Kernel\FS\DocumentTemplateManager;
use Atelier\Kernel\FS\DotfileManager;
use Atelier\Kernel\FS\FileIndexManager;
use Atelier\Kernel\FS\FileLockManager;
use Atelier\Kernel\FS\PermissionsManager;
use Atelier\Kernel\FS\TrashAndVersioningManager;
use Atelier\Kernel\Jobs\JobQueueManager;
use Atelier\Kernel\Security\PathValidator;
use Atelier\Kernel\Storage\ExternalMountManager;

class StorageActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir      = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root  = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $media_types   = is_array($context) ? ($context['media_types'] ?? []) : [];
        $ignore_list   = is_array($context) ? ($context['ignore_list'] ?? []) : [];
        $thumbnail_dir = is_array($context) ? ($context['thumbnail_dir'] ?? '.thumbnails') : '.thumbnails';
        $raw_body      = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in            = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        // ---------------------------------------------------------------------
        // 1. EXTERNAL CLOUD & STORAGE MOUNTS (`ext://<id>`)
        // ---------------------------------------------------------------------
        if ($action === 'list_external_mounts') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $authCfg = AuthSettings::load($project_root);
            $baseUrl = AuthSettings::resolvePublicBaseUrl($authCfg);
            $isGoogleOidc = !empty($authCfg['oidc_client_id'])
                && stripos((string)($authCfg['oidc_issuer_url'] ?? ''), 'accounts.google.com') !== false;
            return ['status' => 200, 'data' => [
                'success'                     => true,
                'mounts'                      => ExternalMountManager::listAccessibleMounts($project_root),
                'gdrive_oauth_redirect_uri'   => $baseUrl . '/api.php?action=gdrive_oauth_callback',
                'dropbox_oauth_redirect_uri'  => $baseUrl . '/api.php?action=dropbox_oauth_callback',
                'onedrive_oauth_redirect_uri' => $baseUrl . '/api.php?action=onedrive_oauth_callback',
                'gpicker_oauth_redirect_uri'  => $baseUrl . '/api.php?action=gpicker_oauth_callback',
                'gdrive_has_server_client'    => $isGoogleOidc,
                'capabilities'                => ExternalMountManager::getCapabilities()
            ]];
        }

        if ($action === 'create_external_mount') {
            $res = ExternalMountManager::createMount($project_root, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'delete_external_mount') {
            $id = (int)($in['mount_id'] ?? $in['id'] ?? 0);
            $res = ExternalMountManager::deleteMount($project_root, $id);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'test_external_mount') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $curU = AuthManager::getCurrentUser();
            $actorKey = (is_array($curU) && !empty($curU['id'])) ? ('u_' . (int)$curU['id']) : 'admin';
            $rlKeyIp = 'ext_mount_saved_ip_' . \Atelier\Kernel\Security\RateLimiter::getClientIp();
            $rlKeyActor = 'ext_mount_saved_actor_' . $actorKey;
            if (!\Atelier\Kernel\Security\RateLimiter::check($rlKeyIp, 12, 300)
                || !\Atelier\Kernel\Security\RateLimiter::check($rlKeyActor, 12, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            \Atelier\Kernel\Security\RateLimiter::increment($rlKeyIp);
            \Atelier\Kernel\Security\RateLimiter::increment($rlKeyActor);
            $id = (int)($in['mount_id'] ?? $in['id'] ?? 0);
            $res = ExternalMountManager::testMount($project_root, $id);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'test_external_mount_config') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $curU = AuthManager::getCurrentUser();
            if (!AuthManager::isAdminLoggedIn() && is_array($curU) && strtolower((string)($curU['role'] ?? '')) === 'guest') {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $actorKey = (is_array($curU) && !empty($curU['id'])) ? ('u_' . (int)$curU['id']) : 'admin';
            $drvType = strtolower(trim((string)($in['driver'] ?? '')));
            $rlKeyIp = 'ext_mount_test_ip_' . \Atelier\Kernel\Security\RateLimiter::getClientIp();
            $rlKeyActor = 'ext_mount_test_actor_' . $actorKey;
            if (!\Atelier\Kernel\Security\RateLimiter::check($rlKeyIp, 8, 300)
                || !\Atelier\Kernel\Security\RateLimiter::check($rlKeyActor, 8, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            if ($drvType === 'sftp') {
                $rlSftpIp = 'ext_mount_test_sftp_ip_' . \Atelier\Kernel\Security\RateLimiter::getClientIp();
                $rlSftpActor = 'ext_mount_test_sftp_actor_' . $actorKey;
                if (!\Atelier\Kernel\Security\RateLimiter::check($rlSftpIp, 5, 300)
                    || !\Atelier\Kernel\Security\RateLimiter::check($rlSftpActor, 5, 300)) {
                    return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
                }
                \Atelier\Kernel\Security\RateLimiter::increment($rlSftpIp);
                \Atelier\Kernel\Security\RateLimiter::increment($rlSftpActor);
            }
            \Atelier\Kernel\Security\RateLimiter::increment($rlKeyIp);
            \Atelier\Kernel\Security\RateLimiter::increment($rlKeyActor);
            $res = ExternalMountManager::testRawConfig($project_root, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'gdrive_oauth_start') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $authCfg = AuthSettings::load($project_root);
            $clientId = trim((string)($in['client_id'] ?? ''));
            $clientSecret = trim((string)($in['client_secret'] ?? ''));
            if ($clientId === '' && stripos((string)($authCfg['oidc_issuer_url'] ?? ''), 'accounts.google.com') !== false) {
                $clientId = trim((string)($authCfg['oidc_client_id'] ?? ''));
                if ($clientSecret === '') {
                    $clientSecret = trim((string)($authCfg['oidc_client_secret'] ?? ''));
                }
            }
            if ($clientId === '') {
                return ['status' => 400, 'data' => [
                    'success' => false,
                    'error'   => 'Google Client ID is required to start OAuth2 sign-in.'
                ]];
            }

            AuthManager::ensureSessionStarted();
            $state = bin2hex(random_bytes(16));
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $redirectUri = AuthSettings::resolvePublicBaseUrl($authCfg) . '/api.php?action=gdrive_oauth_callback';
            $permission = strtolower(trim((string)($in['permission'] ?? 'write'))) === 'read' ? 'read' : 'write';
            $scopeMode = strtolower(trim((string)($in['scope_mode'] ?? 'full')));
            if ($scopeMode === 'drive_file') {
                $scope = 'https://www.googleapis.com/auth/drive.file';
            } else {
                $scope = $permission === 'read'
                    ? 'https://www.googleapis.com/auth/drive.readonly'
                    : 'https://www.googleapis.com/auth/drive';
            }
            $mountName = trim((string)($in['mount_name'] ?? '')) ?: 'Google Drive';
            $targetType = (string)($in['target_type'] ?? 'user');
            $showOnDesktop = !array_key_exists('show_on_desktop', $in) || !empty($in['show_on_desktop']);
            $rootFolderId = trim((string)($in['root_folder_id'] ?? 'root')) ?: 'root';

            $_SESSION['atelier_gdrive_oauth'] = [
                'state'           => $state,
                'code_verifier'   => $verifier,
                'redirect_uri'    => $redirectUri,
                'client_id'       => $clientId,
                'client_secret'   => $clientSecret,
                'mount_name'      => $mountName,
                'permission'      => $permission,
                'target_type'     => $targetType,
                'show_on_desktop' => $showOnDesktop,
                'root_folder_id'  => $rootFolderId,
                'expires_at'      => time() + 600
            ];

            $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'client_id'             => $clientId,
                'redirect_uri'          => $redirectUri,
                'response_type'         => 'code',
                'scope'                 => $scope,
                'access_type'           => 'offline',
                'prompt'                => 'consent',
                'state'                 => $state,
                'code_challenge'        => $challenge,
                'code_challenge_method' => 'S256'
            ]);

            return ['status' => 200, 'data' => [
                'success'      => true,
                'auth_url'     => $authUrl,
                'redirect_uri' => $redirectUri
            ]];
        }

        if ($action === 'gdrive_oauth_callback') {
            AuthManager::ensureSessionStarted();
            $saved = $_SESSION['atelier_gdrive_oauth'] ?? null;
            unset($_SESSION['atelier_gdrive_oauth']);

            $code = trim((string)($in['code'] ?? ''));
            $state = trim((string)($in['state'] ?? ''));
            $oauthErr = trim((string)($in['error'] ?? ''));

            $payload = ['type' => 'atelier_gdrive_oauth_result', 'success' => false, 'error' => 'OAuth2 failed.'];

            if (!AuthManager::isLoggedIn()) {
                $payload['error'] = 'Authentication required.';
                return self::renderGdriveOauthCallbackResponse($payload, 403);
            }
            if ($oauthErr !== '') {
                $payload['error'] = 'Google OAuth2 error: ' . $oauthErr;
                return self::renderGdriveOauthCallbackResponse($payload, 400);
            }
            if (!is_array($saved) || (int)($saved['expires_at'] ?? 0) < time()) {
                $payload['error'] = 'OAuth2 session expired. Please try again.';
                return self::renderGdriveOauthCallbackResponse($payload, 400);
            }
            if ($code === '' || $state === '' || !hash_equals((string)($saved['state'] ?? ''), $state)) {
                $payload['error'] = 'Invalid OAuth2 state parameter.';
                return self::renderGdriveOauthCallbackResponse($payload, 403);
            }

            $postFields = [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => (string)$saved['redirect_uri'],
                'client_id'     => (string)$saved['client_id'],
                'code_verifier' => (string)$saved['code_verifier']
            ];
            if (!empty($saved['client_secret'])) {
                $postFields['client_secret'] = (string)$saved['client_secret'];
            }

            $tokenData = null;
            if (function_exists('curl_init')) {
                $ch = curl_init('https://oauth2.googleapis.com/token');
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
                if (defined('CURLPROTO_HTTPS')) {
                    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
                }
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
                $resp = curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($httpCode === 200 && is_string($resp)) {
                    $tokenData = @json_decode($resp, true);
                }
            }

            if (!is_array($tokenData) || empty($tokenData['access_token'])) {
                $payload['error'] = 'Failed to exchange Google OAuth2 authorization code for tokens.';
                return self::renderGdriveOauthCallbackResponse($payload, 502);
            }

            $created = ExternalMountManager::createMount($project_root, [
                'driver'          => 'gdrive',
                'mount_name'      => (string)($saved['mount_name'] ?? 'Google Drive'),
                'permission'      => (string)($saved['permission'] ?? 'write'),
                'target_type'     => (string)($saved['target_type'] ?? 'user'),
                'show_on_desktop' => !empty($saved['show_on_desktop']),
                'config'          => [
                    'access_token'   => (string)$tokenData['access_token'],
                    'refresh_token'  => (string)($tokenData['refresh_token'] ?? ''),
                    'client_id'      => (string)$saved['client_id'],
                    'client_secret'  => (string)($saved['client_secret'] ?? ''),
                    'expires_at'     => time() + max(300, (int)($tokenData['expires_in'] ?? 3600)),
                    'root_folder_id' => (string)($saved['root_folder_id'] ?? 'root')
                ]
            ]);

            if (!empty($created['success'])) {
                $payload = [
                    'type'    => 'atelier_gdrive_oauth_result',
                    'success' => true,
                    'mount'   => $created['mount'] ?? null
                ];
                return self::renderGdriveOauthCallbackResponse($payload, 200);
            }

            $payload['error'] = (string)($created['error'] ?? 'Could not create Google Drive mount.');
            return self::renderGdriveOauthCallbackResponse($payload, (int)($created['status'] ?? 500));
        }

        if ($action === 'dropbox_oauth_start') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $clientId = trim((string)($in['client_id'] ?? ''));
            $clientSecret = trim((string)($in['client_secret'] ?? ''));
            if ($clientId === '') {
                return ['status' => 400, 'data' => [
                    'success' => false,
                    'error'   => 'Dropbox App Key (Client ID) is required to start OAuth2 sign-in.'
                ]];
            }
            $authCfg = AuthSettings::load($project_root);
            AuthManager::ensureSessionStarted();
            $state = bin2hex(random_bytes(16));
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $redirectUri = AuthSettings::resolvePublicBaseUrl($authCfg) . '/api.php?action=dropbox_oauth_callback';
            $permission = strtolower(trim((string)($in['permission'] ?? 'write'))) === 'read' ? 'read' : 'write';
            $mountName = trim((string)($in['mount_name'] ?? '')) ?: 'Dropbox';
            $targetType = (string)($in['target_type'] ?? 'user');
            $showOnDesktop = !array_key_exists('show_on_desktop', $in) || !empty($in['show_on_desktop']);
            $rootPath = trim(str_replace('\\', '/', (string)($in['root_path'] ?? '')), '/');

            $_SESSION['atelier_dropbox_oauth'] = [
                'state'           => $state,
                'code_verifier'   => $verifier,
                'redirect_uri'    => $redirectUri,
                'client_id'       => $clientId,
                'client_secret'   => $clientSecret,
                'mount_name'      => $mountName,
                'permission'      => $permission,
                'target_type'     => $targetType,
                'show_on_desktop' => $showOnDesktop,
                'root_path'       => $rootPath,
                'expires_at'      => time() + 600
            ];

            $authUrl = 'https://www.dropbox.com/oauth2/authorize?' . http_build_query([
                'client_id'             => $clientId,
                'redirect_uri'          => $redirectUri,
                'response_type'         => 'code',
                'token_access_type'     => 'offline',
                'state'                 => $state,
                'code_challenge'        => $challenge,
                'code_challenge_method' => 'S256'
            ]);

            return ['status' => 200, 'data' => [
                'success'      => true,
                'auth_url'     => $authUrl,
                'redirect_uri' => $redirectUri
            ]];
        }

        if ($action === 'dropbox_oauth_callback') {
            AuthManager::ensureSessionStarted();
            $saved = $_SESSION['atelier_dropbox_oauth'] ?? null;
            unset($_SESSION['atelier_dropbox_oauth']);

            $code = trim((string)($in['code'] ?? ''));
            $state = trim((string)($in['state'] ?? ''));
            $oauthErr = trim((string)($in['error'] ?? ''));

            $payload = ['type' => 'atelier_dropbox_oauth_result', 'success' => false, 'error' => 'OAuth2 failed.'];

            if (!AuthManager::isLoggedIn()) {
                $payload['error'] = 'Authentication required.';
                return self::renderOauthCallbackResponse($payload, 403, 'Dropbox');
            }
            if ($oauthErr !== '') {
                $payload['error'] = 'Dropbox OAuth2 error: ' . preg_replace('/[^a-zA-Z0-9_.\- ]/', '', $oauthErr);
                return self::renderOauthCallbackResponse($payload, 400, 'Dropbox');
            }
            if (!is_array($saved) || (int)($saved['expires_at'] ?? 0) < time()) {
                $payload['error'] = 'OAuth2 session expired. Please try again.';
                return self::renderOauthCallbackResponse($payload, 400, 'Dropbox');
            }
            if ($code === '' || $state === '' || !hash_equals((string)($saved['state'] ?? ''), $state)) {
                $payload['error'] = 'Invalid OAuth2 state parameter.';
                return self::renderOauthCallbackResponse($payload, 403, 'Dropbox');
            }

            $postFields = [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => (string)$saved['redirect_uri'],
                'client_id'     => (string)$saved['client_id'],
                'code_verifier' => (string)$saved['code_verifier']
            ];
            if (!empty($saved['client_secret'])) {
                $postFields['client_secret'] = (string)$saved['client_secret'];
            }

            $tokenData = self::exchangeOauthToken('https://api.dropboxapi.com/oauth2/token', $postFields);
            if (!is_array($tokenData) || empty($tokenData['access_token'])) {
                $payload['error'] = 'Failed to exchange Dropbox OAuth2 authorization code for tokens.';
                return self::renderOauthCallbackResponse($payload, 502, 'Dropbox');
            }

            $created = ExternalMountManager::createMount($project_root, [
                'driver'          => 'dropbox',
                'mount_name'      => (string)($saved['mount_name'] ?? 'Dropbox'),
                'permission'      => (string)($saved['permission'] ?? 'write'),
                'target_type'     => (string)($saved['target_type'] ?? 'user'),
                'show_on_desktop' => !empty($saved['show_on_desktop']),
                'config'          => [
                    'access_token'  => (string)$tokenData['access_token'],
                    'refresh_token' => (string)($tokenData['refresh_token'] ?? ''),
                    'client_id'     => (string)$saved['client_id'],
                    'client_secret' => (string)($saved['client_secret'] ?? ''),
                    'expires_at'    => time() + max(300, (int)($tokenData['expires_in'] ?? 14400)),
                    'root_path'     => (string)($saved['root_path'] ?? '')
                ]
            ]);

            if (!empty($created['success'])) {
                $payload = [
                    'type'    => 'atelier_dropbox_oauth_result',
                    'success' => true,
                    'mount'   => $created['mount'] ?? null
                ];
                return self::renderOauthCallbackResponse($payload, 200, 'Dropbox');
            }

            $payload['error'] = (string)($created['error'] ?? 'Could not create Dropbox mount.');
            return self::renderOauthCallbackResponse($payload, (int)($created['status'] ?? 500), 'Dropbox');
        }

        if ($action === 'onedrive_oauth_start') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $clientId = trim((string)($in['client_id'] ?? ''));
            $clientSecret = trim((string)($in['client_secret'] ?? ''));
            if ($clientId === '') {
                return ['status' => 400, 'data' => [
                    'success' => false,
                    'error'   => 'Microsoft Entra ID Client ID is required to start OAuth2 sign-in.'
                ]];
            }
            $tenantRaw = trim((string)($in['tenant'] ?? 'common'));
            $tenant = preg_match('/^[a-zA-Z0-9._-]{1,128}$/', $tenantRaw) ? $tenantRaw : 'common';

            $authCfg = AuthSettings::load($project_root);
            AuthManager::ensureSessionStarted();
            $state = bin2hex(random_bytes(16));
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $redirectUri = AuthSettings::resolvePublicBaseUrl($authCfg) . '/api.php?action=onedrive_oauth_callback';
            $permission = strtolower(trim((string)($in['permission'] ?? 'write'))) === 'read' ? 'read' : 'write';
            $driveId = trim((string)($in['drive_id'] ?? ''));
            $siteId = trim((string)($in['site_id'] ?? ''));
            $rootPath = trim(str_replace('\\', '/', (string)($in['root_path'] ?? '')), '/');

            $scopes = ['offline_access'];
            if ($driveId !== '' || $siteId !== '') {
                $scopes[] = $permission === 'read' ? 'Sites.Read.All' : 'Sites.ReadWrite.All';
            }
            $scopes[] = $permission === 'read' ? 'Files.Read' : 'Files.ReadWrite';

            $mountName = trim((string)($in['mount_name'] ?? '')) ?: (($driveId !== '' || $siteId !== '') ? 'SharePoint' : 'OneDrive');
            $targetType = (string)($in['target_type'] ?? 'user');
            $showOnDesktop = !array_key_exists('show_on_desktop', $in) || !empty($in['show_on_desktop']);

            $_SESSION['atelier_onedrive_oauth'] = [
                'state'           => $state,
                'code_verifier'   => $verifier,
                'redirect_uri'    => $redirectUri,
                'client_id'       => $clientId,
                'client_secret'   => $clientSecret,
                'tenant'          => $tenant,
                'drive_id'        => $driveId,
                'site_id'         => $siteId,
                'root_path'       => $rootPath,
                'mount_name'      => $mountName,
                'permission'      => $permission,
                'target_type'     => $targetType,
                'show_on_desktop' => $showOnDesktop,
                'expires_at'      => time() + 600
            ];

            $authUrl = 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize?' . http_build_query([
                'client_id'             => $clientId,
                'redirect_uri'          => $redirectUri,
                'response_type'         => 'code',
                'response_mode'         => 'query',
                'scope'                 => implode(' ', $scopes),
                'state'                 => $state,
                'code_challenge'        => $challenge,
                'code_challenge_method' => 'S256'
            ]);

            return ['status' => 200, 'data' => [
                'success'      => true,
                'auth_url'     => $authUrl,
                'redirect_uri' => $redirectUri
            ]];
        }

        if ($action === 'onedrive_oauth_callback') {
            AuthManager::ensureSessionStarted();
            $saved = $_SESSION['atelier_onedrive_oauth'] ?? null;
            unset($_SESSION['atelier_onedrive_oauth']);

            $code = trim((string)($in['code'] ?? ''));
            $state = trim((string)($in['state'] ?? ''));
            $oauthErr = trim((string)($in['error'] ?? ''));

            $payload = ['type' => 'atelier_onedrive_oauth_result', 'success' => false, 'error' => 'OAuth2 failed.'];

            if (!AuthManager::isLoggedIn()) {
                $payload['error'] = 'Authentication required.';
                return self::renderOauthCallbackResponse($payload, 403, 'OneDrive');
            }
            if ($oauthErr !== '') {
                $payload['error'] = 'Microsoft OAuth2 error: ' . preg_replace('/[^a-zA-Z0-9_.\- ]/', '', $oauthErr);
                return self::renderOauthCallbackResponse($payload, 400, 'OneDrive');
            }
            if (!is_array($saved) || (int)($saved['expires_at'] ?? 0) < time()) {
                $payload['error'] = 'OAuth2 session expired. Please try again.';
                return self::renderOauthCallbackResponse($payload, 400, 'OneDrive');
            }
            if ($code === '' || $state === '' || !hash_equals((string)($saved['state'] ?? ''), $state)) {
                $payload['error'] = 'Invalid OAuth2 state parameter.';
                return self::renderOauthCallbackResponse($payload, 403, 'OneDrive');
            }

            $tenant = (string)($saved['tenant'] ?? 'common');
            $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token';
            $postFields = [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => (string)$saved['redirect_uri'],
                'client_id'     => (string)$saved['client_id'],
                'code_verifier' => (string)$saved['code_verifier']
            ];
            if (!empty($saved['client_secret'])) {
                $postFields['client_secret'] = (string)$saved['client_secret'];
            }

            $tokenData = self::exchangeOauthToken($tokenUrl, $postFields);
            if (!is_array($tokenData) || empty($tokenData['access_token'])) {
                $payload['error'] = 'Failed to exchange Microsoft OAuth2 authorization code for tokens.';
                return self::renderOauthCallbackResponse($payload, 502, 'OneDrive');
            }

            $created = ExternalMountManager::createMount($project_root, [
                'driver'          => 'onedrive',
                'mount_name'      => (string)($saved['mount_name'] ?? 'OneDrive'),
                'permission'      => (string)($saved['permission'] ?? 'write'),
                'target_type'     => (string)($saved['target_type'] ?? 'user'),
                'show_on_desktop' => !empty($saved['show_on_desktop']),
                'config'          => [
                    'access_token'  => (string)$tokenData['access_token'],
                    'refresh_token' => (string)($tokenData['refresh_token'] ?? ''),
                    'client_id'     => (string)$saved['client_id'],
                    'client_secret' => (string)($saved['client_secret'] ?? ''),
                    'tenant'        => $tenant,
                    'drive_id'      => (string)($saved['drive_id'] ?? ''),
                    'site_id'       => (string)($saved['site_id'] ?? ''),
                    'root_path'     => (string)($saved['root_path'] ?? ''),
                    'expires_at'    => time() + max(300, (int)($tokenData['expires_in'] ?? 3600))
                ]
            ]);

            if (!empty($created['success'])) {
                $payload = [
                    'type'    => 'atelier_onedrive_oauth_result',
                    'success' => true,
                    'mount'   => $created['mount'] ?? null
                ];
                return self::renderOauthCallbackResponse($payload, 200, 'OneDrive');
            }

            $payload['error'] = (string)($created['error'] ?? 'Could not create OneDrive mount.');
            return self::renderOauthCallbackResponse($payload, (int)($created['status'] ?? 500), 'OneDrive');
        }

        // ---------------------------------------------------------------------
        // 1b. PHASE B (LOT B.4): OFFLINE CLOUD ARCHIVE IMPORTER (Takeout / Meta / Apple)
        // ---------------------------------------------------------------------
        if ($action === 'start_cloud_archive_import') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $isAdmin = AuthManager::isAdminLoggedIn();
            $curUser = AuthManager::getCurrentUser();
            $uid = ($curUser && !empty($curUser['id'])) ? (int)$curUser['id'] : null;

            $archiveRel = trim(str_replace('\\', '/', (string)($in['archive_path'] ?? $in['file'] ?? '')), '/');
            $archiveAbs = PathValidator::sanitizeFile($archiveRel, $base_dir);
            if (!$archiveAbs || !is_file($archiveAbs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            if (strtolower(pathinfo($archiveAbs, PATHINFO_EXTENSION)) !== 'zip') {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Cloud archive importer requires a .zip archive.']];
            }
            $srcRelNorm = PathValidator::getRelativePath($archiveAbs, $base_dir);
            $srcIsUsers = (strcasecmp($srcRelNorm, 'users') === 0 || stripos($srcRelNorm, 'users/') === 0);
            if (!DotfileManager::isDirAccessible(dirname($archiveAbs), $base_dir)
                || ($srcIsUsers && !$isAdmin && !\Atelier\Kernel\Auth\ShareManager::canReadPath($srcRelNorm, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }

            $defaultTarget = ($curUser && !empty($curUser['home_dir']))
                ? (trim((string)$curUser['home_dir'], '/') . '/Imports')
                : 'Imports';
            $targetDir = trim(str_replace('\\', '/', (string)($in['target_dir'] ?? '')), '/');
            if ($targetDir === '') {
                $targetDir = $defaultTarget;
            }
            if (strpos($targetDir, '..') !== false || strpos($targetDir, "\0") !== false) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Invalid target directory.']];
            }
            if (!$isAdmin
                && ((!\Atelier\Kernel\Auth\ShareManager::canWritePath($targetDir, $base_dir)
                        && !PermissionsManager::hasPermission('can_upload', $base_dir, $targetDir))
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($targetDir, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
            }
            // SEC-2026-H08: Reject dot-directories (.templates/.private/.password) and enforce DotfileManager ACLs on existing ancestor
            $impTargetCheck = \Atelier\Kernel\FS\ArchiveImportService::validateImportTargetDir($project_root, $base_dir, $targetDir, true, $isAdmin, null);
            if (empty($impTargetCheck['ok'])) {
                return ['status' => (int)$impTargetCheck['status'], 'data' => ['success' => false, 'error' => (string)$impTargetCheck['error']]];
            }

            // Early E2EE guard before enqueuing
            if (strcasecmp($targetDir, 'users') === 0 || stripos($targetDir, 'users/') === 0) {
                $cryptoPol = \Atelier\Kernel\Security\CryptoPolicyService::getPolicy($project_root);
                if (($cryptoPol['user_storage_mode'] ?? '') === \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED) {
                    return ['status' => 403, 'data' => [
                        'success' => false,
                        'code'    => 'e2ee_server_import_blocked',
                        'error'   => 'Server-side archive import into encrypted user spaces is blocked while E2EE mode is active.'
                    ]];
                }
            }

            $format = strtolower(trim((string)($in['format'] ?? 'auto')));
            $deduplicate = !array_key_exists('deduplicate', $in) || !empty($in['deduplicate']);
            $async = !empty($in['async']) || ((int)@filesize($archiveAbs) > 52428800 && empty($in['run_now']));

            if ($async) {
                $jobRes = JobQueueManager::enqueue($project_root, 'import_cloud_archive', [
                    'archive_path'    => $srcRelNorm,
                    'target_dir'      => $targetDir,
                    'format'          => $format,
                    'deduplicate'     => $deduplicate,
                    '_owner_is_admin' => $isAdmin
                ], $uid, 35);
                return ['status' => (int)($jobRes['status'] ?? 200), 'data' => array_merge($jobRes, ['queued' => true])];
            }

            $res = \Atelier\Kernel\FS\ArchiveImportService::importArchive($project_root, $base_dir, $archiveAbs, $targetDir, [
                'format'         => $format,
                'deduplicate'    => $deduplicate,
                'media_types'    => $media_types,
                'enforce_acl'    => true,
                'actor_is_admin' => $isAdmin
            ]);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 1c. PHASE B (LOT B.5): GOOGLE PHOTOS PICKER API
        // ---------------------------------------------------------------------
        if ($action === 'gpicker_oauth_start') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $authCfg = AuthSettings::load($project_root);
            $clientId = trim((string)($in['client_id'] ?? ''));
            $clientSecret = trim((string)($in['client_secret'] ?? ''));
            if ($clientId === '' && stripos((string)($authCfg['oidc_issuer_url'] ?? ''), 'accounts.google.com') !== false) {
                $clientId = trim((string)($authCfg['oidc_client_id'] ?? ''));
                if ($clientSecret === '') {
                    $clientSecret = trim((string)($authCfg['oidc_client_secret'] ?? ''));
                }
            }
            if ($clientId === '') {
                return ['status' => 400, 'data' => [
                    'success' => false,
                    'error'   => 'Google Client ID is required to start Google Photos Picker sign-in.'
                ]];
            }

            AuthManager::ensureSessionStarted();
            $state = bin2hex(random_bytes(16));
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $redirectUri = AuthSettings::resolvePublicBaseUrl($authCfg) . '/api.php?action=gpicker_oauth_callback';

            $_SESSION['atelier_gpicker_oauth'] = [
                'state'         => $state,
                'code_verifier' => $verifier,
                'redirect_uri'  => $redirectUri,
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'expires_at'    => time() + 600
            ];

            $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'client_id'             => $clientId,
                'redirect_uri'          => $redirectUri,
                'response_type'         => 'code',
                'scope'                 => \Atelier\Kernel\Storage\GooglePickerService::PICKER_SCOPE,
                'access_type'           => 'online',
                'prompt'                => 'select_account',
                'state'                 => $state,
                'code_challenge'        => $challenge,
                'code_challenge_method' => 'S256'
            ]);

            return ['status' => 200, 'data' => [
                'success'      => true,
                'auth_url'     => $authUrl,
                'redirect_uri' => $redirectUri
            ]];
        }

        if ($action === 'gpicker_oauth_callback') {
            AuthManager::ensureSessionStarted();
            $saved = $_SESSION['atelier_gpicker_oauth'] ?? null;
            unset($_SESSION['atelier_gpicker_oauth']);

            $code = trim((string)($in['code'] ?? ''));
            $state = trim((string)($in['state'] ?? ''));
            $oauthErr = trim((string)($in['error'] ?? ''));

            $payload = ['type' => 'atelier_gpicker_oauth_result', 'success' => false, 'error' => 'OAuth2 failed.'];

            if (!AuthManager::isLoggedIn()) {
                $payload['error'] = 'Authentication required.';
                return self::renderOauthCallbackResponse($payload, 403, 'Google Photos Picker');
            }
            if ($oauthErr !== '') {
                $payload['error'] = 'Google OAuth2 error: ' . preg_replace('/[^a-zA-Z0-9_.\- ]/', '', $oauthErr);
                return self::renderOauthCallbackResponse($payload, 400, 'Google Photos Picker');
            }
            if (!is_array($saved) || (int)($saved['expires_at'] ?? 0) < time()) {
                $payload['error'] = 'OAuth2 session expired. Please try again.';
                return self::renderOauthCallbackResponse($payload, 400, 'Google Photos Picker');
            }
            if ($code === '' || $state === '' || !hash_equals((string)($saved['state'] ?? ''), $state)) {
                $payload['error'] = 'Invalid OAuth2 state parameter.';
                return self::renderOauthCallbackResponse($payload, 403, 'Google Photos Picker');
            }

            $postFields = [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => (string)$saved['redirect_uri'],
                'client_id'     => (string)$saved['client_id'],
                'code_verifier' => (string)$saved['code_verifier']
            ];
            if (!empty($saved['client_secret'])) {
                $postFields['client_secret'] = (string)$saved['client_secret'];
            }

            $tokenData = self::exchangeOauthToken('https://oauth2.googleapis.com/token', $postFields);
            if (!is_array($tokenData) || empty($tokenData['access_token'])) {
                $payload['error'] = 'Failed to exchange Google Photos Picker OAuth2 code.';
                return self::renderOauthCallbackResponse($payload, 502, 'Google Photos Picker');
            }

            $expiresAt = time() + max(300, (int)($tokenData['expires_in'] ?? 3600));
            $_SESSION['atelier_gpicker_token'] = [
                'enc'        => \Atelier\Kernel\Storage\CredentialVault::encryptJson($project_root, [
                    'access_token' => (string)$tokenData['access_token']
                ]),
                'expires_at' => $expiresAt
            ];

            $payload = [
                'type'       => 'atelier_gpicker_oauth_result',
                'success'    => true,
                'expires_at' => $expiresAt
            ];
            return self::renderOauthCallbackResponse($payload, 200, 'Google Photos Picker');
        }

        if ($action === 'gpicker_create_session') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            AuthManager::ensureSessionStarted();
            $tokInfo = $_SESSION['atelier_gpicker_token'] ?? null;
            if (!is_array($tokInfo) || empty($tokInfo['enc']) || (int)($tokInfo['expires_at'] ?? 0) < time()) {
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Google Photos Picker token missing or expired. Please sign in first.']];
            }
            $dec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($project_root, (string)$tokInfo['enc']);
            $accessToken = (string)($dec['access_token'] ?? '');
            $res = \Atelier\Kernel\Storage\GooglePickerService::createSession($accessToken);
            if (!empty($res['success']) && !empty($res['session_id'])) {
                $_SESSION['atelier_gpicker_session_id'] = (string)$res['session_id'];
            }
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'gpicker_poll_session') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            AuthManager::ensureSessionStarted();
            $tokInfo = $_SESSION['atelier_gpicker_token'] ?? null;
            if (!is_array($tokInfo) || empty($tokInfo['enc']) || (int)($tokInfo['expires_at'] ?? 0) < time()) {
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Google Photos Picker token missing or expired.']];
            }
            $sessionId = trim((string)($in['session_id'] ?? ($_SESSION['atelier_gpicker_session_id'] ?? '')));
            if (!\Atelier\Kernel\Storage\GooglePickerService::isValidSessionId($sessionId)) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Invalid Google Picker session ID.']];
            }
            $dec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($project_root, (string)$tokInfo['enc']);
            $accessToken = (string)($dec['access_token'] ?? '');
            $poll = \Atelier\Kernel\Storage\GooglePickerService::pollSession($accessToken, $sessionId);
            if (!empty($poll['success']) && !empty($poll['media_items_set'])) {
                $listed = \Atelier\Kernel\Storage\GooglePickerService::listMediaItems($accessToken, $sessionId);
                $poll['items'] = $listed['items'] ?? [];
                $poll['items_count'] = count($poll['items']);
                $_SESSION['atelier_gpicker_last_items'] = $poll['items'];
            }
            return ['status' => (int)($poll['status'] ?? 200), 'data' => $poll];
        }

        if ($action === 'gpicker_import_selection') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $isAdmin = AuthManager::isAdminLoggedIn();
            $curUser = AuthManager::getCurrentUser();
            $uid = ($curUser && !empty($curUser['id'])) ? (int)$curUser['id'] : null;

            AuthManager::ensureSessionStarted();
            $tokInfo = $_SESSION['atelier_gpicker_token'] ?? null;
            if (!is_array($tokInfo) || empty($tokInfo['enc']) || (int)($tokInfo['expires_at'] ?? 0) < time()) {
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Google Photos Picker token missing or expired.']];
            }
            $dec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($project_root, (string)$tokInfo['enc']);
            $accessToken = (string)($dec['access_token'] ?? '');

            $items = is_array($in['items'] ?? null) ? $in['items'] : ($_SESSION['atelier_gpicker_last_items'] ?? []);
            if (empty($items) && !empty($in['session_id'])) {
                $listed = \Atelier\Kernel\Storage\GooglePickerService::listMediaItems($accessToken, trim((string)$in['session_id']));
                $items = $listed['items'] ?? [];
            }
            if (empty($items)) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'No Google Photos items selected for import.']];
            }

            $defaultTarget = ($curUser && !empty($curUser['home_dir']))
                ? (trim((string)$curUser['home_dir'], '/') . '/Imports/GooglePhotos')
                : 'Imports/GooglePhotos';
            $targetDir = trim(str_replace('\\', '/', (string)($in['target_dir'] ?? '')), '/');
            if ($targetDir === '') {
                $targetDir = $defaultTarget;
            }
            if (strpos($targetDir, '..') !== false || strpos($targetDir, "\0") !== false) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Invalid target directory.']];
            }
            if (!$isAdmin
                && ((!\Atelier\Kernel\Auth\ShareManager::canWritePath($targetDir, $base_dir)
                        && !PermissionsManager::hasPermission('can_upload', $base_dir, $targetDir))
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($targetDir, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
            }
            // SEC-2026-H08: Reject dot-directories (.templates/.private/.password) and enforce DotfileManager ACLs on existing ancestor
            $gpTargetCheck = \Atelier\Kernel\FS\ArchiveImportService::validateImportTargetDir($project_root, $base_dir, $targetDir, true, $isAdmin, null);
            if (empty($gpTargetCheck['ok'])) {
                return ['status' => (int)$gpTargetCheck['status'], 'data' => ['success' => false, 'error' => (string)$gpTargetCheck['error']]];
            }

            if (strcasecmp($targetDir, 'users') === 0 || stripos($targetDir, 'users/') === 0) {
                $cryptoPol = \Atelier\Kernel\Security\CryptoPolicyService::getPolicy($project_root);
                if (($cryptoPol['user_storage_mode'] ?? '') === \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED) {
                    return ['status' => 403, 'data' => [
                        'success' => false,
                        'code'    => 'e2ee_server_import_blocked',
                        'error'   => 'Server-side Google Photos import into encrypted user spaces is blocked while E2EE mode is active.'
                    ]];
                }
            }

            $async = !empty($in['async']) || (count($items) > 20 && empty($in['run_now']));
            if ($async) {
                $jobRes = JobQueueManager::enqueue($project_root, 'import_gphotos_picker', [
                    'access_token_enc' => (string)$tokInfo['enc'],
                    'target_dir'       => $targetDir,
                    'items'            => $items,
                    '_owner_is_admin'  => $isAdmin
                ], $uid, 30);
                return ['status' => (int)($jobRes['status'] ?? 200), 'data' => array_merge($jobRes, ['queued' => true])];
            }

            $res = \Atelier\Kernel\Storage\GooglePickerService::importSelectedItems(
                $project_root,
                $base_dir,
                $targetDir,
                $accessToken,
                $items,
                $media_types,
                null,
                [
                    'enforce_acl'    => true,
                    'actor_is_admin' => $isAdmin
                ]
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 2. RESUMABLE CHUNKED UPLOADS
        // ---------------------------------------------------------------------
        if ($action === 'upload_chunk_init') {
            $res = ChunkedUploadManager::initUpload($project_root, $base_dir, $media_types, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'upload_chunk') {
            $uploadId = (string)($in['upload_id'] ?? '');
            $chunkIndex = (int)($in['chunk_index'] ?? -1);
            $tmpFile = isset($_FILES['chunk']['tmp_name']) && is_string($_FILES['chunk']['tmp_name'])
                ? $_FILES['chunk']['tmp_name']
                : (isset($_FILES['file']['tmp_name']) && is_string($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : null);
            $rawData = ($tmpFile === null && isset($in['chunk_base64'])) ? base64_decode((string)$in['chunk_base64'], true) : null;
            $res = ChunkedUploadManager::storeChunk($project_root, $uploadId, $chunkIndex, $tmpFile, is_string($rawData) ? $rawData : null, $base_dir);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'upload_chunk_complete') {
            $uploadId = (string)($in['upload_id'] ?? '');
            $res = ChunkedUploadManager::completeUpload($project_root, $base_dir, $media_types, $uploadId, $thumbnail_dir);
            if (!empty($res['success']) && !empty($res['file']['path'])) {
                \Atelier\Kernel\Automation\AutomationEngine::onFileUploaded($project_root, $base_dir, (string)$res['file']['path'], [
                    'chunked' => true
                ]);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 3. SOFT-DELETE TRASH (30-Day Retention & 1-Click Restore)
        // ---------------------------------------------------------------------
        if ($action === 'list_trash') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $all = !empty($in['all']) && AuthManager::isAdminLoggedIn();
            return ['status' => 200, 'data' => [
                'success' => true,
                'items'   => TrashAndVersioningManager::listTrash($project_root, null, $all)
            ]];
        }

        if ($action === 'restore_trash_item') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $trashId = (string)($in['trash_id'] ?? $in['id'] ?? '');
            $res = TrashAndVersioningManager::restoreItem($project_root, $base_dir, $trashId);
            if (!empty($res['success']) && !empty($res['restored_path'])) {
                $abs = PathValidator::sanitizePath((string)$res['restored_path'], $base_dir);
                if ($abs) {
                    CacheManager::invalidateDirCache(dirname($abs), $base_dir, $thumbnail_dir);
                    if (is_file($abs)) FileIndexManager::upsertFile($project_root, $base_dir, $abs, $media_types);
                }
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'purge_trash_item') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $trashId = (string)($in['trash_id'] ?? $in['id'] ?? '');
            $res = TrashAndVersioningManager::purgeItem($project_root, $trashId);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'empty_trash') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = TrashAndVersioningManager::emptyTrash($project_root);
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 4. LIGHTWEIGHT FILE VERSIONING
        // ---------------------------------------------------------------------
        if ($action === 'list_file_versions') {
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''));
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            if (!$abs || !is_file($abs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            if (!DotfileManager::isDirAccessible(dirname($abs), $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $rel = PathValidator::getRelativePath($abs, $base_dir);
            return ['status' => 200, 'data' => [
                'success'  => true,
                'path'     => $rel,
                'versions' => TrashAndVersioningManager::listVersions($project_root, $rel)
            ]];
        }

        if ($action === 'restore_file_version') {
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''));
            $versionId = trim((string)($in['version_id'] ?? ''));
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            if (!$abs || !is_file($abs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            $rel = PathValidator::getRelativePath($abs, $base_dir);
            $relParent = PathValidator::getRelativePath(dirname($abs), $base_dir);
            if (!AuthManager::isAdminLoggedIn()
                && (!PermissionsManager::hasPermission('can_upload', $base_dir, $rel)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($rel, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($relParent, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
            }
            if (!DotfileManager::isDirAccessible(dirname($abs), $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = TrashAndVersioningManager::restoreVersion($project_root, $base_dir, $rel, $versionId);
            if (!empty($res['success'])) {
                CacheManager::invalidateDirCache(dirname($abs), $base_dir, $thumbnail_dir);
                FileIndexManager::upsertFile($project_root, $base_dir, $abs, $media_types);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        // Phase H (Lot 3): Time Machine Visual Diff, Named Snapshots (File/Dir) & CAS GC
        if ($action === 'get_version_diff') {
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''));
            $versionId = trim((string)($in['version_id'] ?? ''));
            $snapshotId = trim((string)($in['snapshot_id'] ?? ''));
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            if (!$abs || !is_file($abs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            $rel = PathValidator::getRelativePath($abs, $base_dir);
            $isUsersNs = (strcasecmp($rel, 'users') === 0 || stripos($rel, 'users/') === 0);
            if (!DotfileManager::isDirAccessible(dirname($abs), $base_dir) || ($isUsersNs && !AuthManager::isAdminLoggedIn() && !\Atelier\Kernel\Auth\ShareManager::canReadPath($rel, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = TrashAndVersioningManager::readVersionForDiff($project_root, $base_dir, $rel, $versionId, $snapshotId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'list_snapshots') {
            $targetParam = trim((string)($in['path'] ?? $in['file'] ?? $in['dir'] ?? ''), '/');
            if ($targetParam !== '') {
                $abs = PathValidator::sanitizePath($targetParam, $base_dir, true)
                    ?: PathValidator::sanitizeFile($targetParam, $base_dir);
                if (!$abs) {
                    return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
                }
                $rel = PathValidator::getRelativePath($abs, $base_dir);
                $checkDir = is_dir($abs) ? $abs : dirname($abs);
                $isUsersNs = (strcasecmp($rel, 'users') === 0 || stripos($rel, 'users/') === 0);
                if (!DotfileManager::isDirAccessible($checkDir, $base_dir) || ($isUsersNs && !AuthManager::isAdminLoggedIn() && !\Atelier\Kernel\Auth\ShareManager::canReadPath($rel, $base_dir))) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                }
                $snaps = TrashAndVersioningManager::listSnapshots($project_root, $rel, true);
            } else {
                $snaps = TrashAndVersioningManager::listSnapshots($project_root, '', true);
                if (!AuthManager::isAdminLoggedIn()) {
                    $snaps = array_values(array_filter($snaps, function (array $s) use ($base_dir): bool {
                        $sRel = trim((string)($s['target_path'] ?? ''), '/');
                        if ($sRel === '') {
                            return DotfileManager::isDirAccessible($base_dir, $base_dir);
                        }
                        $isU = (strcasecmp($sRel, 'users') === 0 || stripos($sRel, 'users/') === 0);
                        if ($isU && !\Atelier\Kernel\Auth\ShareManager::canReadPath($sRel, $base_dir)) {
                            return false;
                        }
                        $sAbs = PathValidator::sanitizePath($sRel, $base_dir, false)
                            ?: PathValidator::sanitizeFile($sRel, $base_dir);
                        if (!$sAbs) return false;
                        $cDir = is_dir($sAbs) ? $sAbs : dirname($sAbs);
                        return is_dir($cDir) ? DotfileManager::isDirAccessible($cDir, $base_dir) : true;
                    }));
                }
            }
            if (!AuthManager::isAdminLoggedIn()) {
                // Security (AUD-2026-08): Filter out restricted sample_files from snapshots visible to non-admins
                $snaps = array_map(static function (array $s) use ($base_dir): array {
                    if (!empty($s['sample_files']) && is_array($s['sample_files'])) {
                        $tp = trim((string)($s['target_path'] ?? ''), '/');
                        $safeSamples = [];
                        foreach ($s['sample_files'] as $sf) {
                            $sfRel = ($tp !== '' && ($s['target_type'] ?? 'dir') === 'dir') ? ($tp . '/' . ltrim((string)$sf, '/')) : ltrim((string)$sf, '/');
                            if (preg_match('#(?:^|/)private(?:/|$)#i', $sfRel) || preg_match('#(?:^|/)\.#', $sfRel)) {
                                continue;
                            }
                            $absCand = PathValidator::sanitizeFile($sfRel, $base_dir);
                            if ($absCand && !DotfileManager::isDirAccessible(dirname($absCand), $base_dir)) {
                                continue;
                            }
                            $safeSamples[] = $sf;
                        }
                        $s['sample_files'] = $safeSamples;
                    }
                    return $s;
                }, $snaps);
            }
            return ['status' => 200, 'data' => [
                'success'   => true,
                'path'      => $targetParam,
                'snapshots' => $snaps
            ]];
        }

        if ($action === 'create_snapshot') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $targetParam = trim((string)($in['path'] ?? $in['file'] ?? $in['dir'] ?? ''), '/');
            $label = (string)($in['label'] ?? '');
            $note = (string)($in['note'] ?? '');
            $abs = $targetParam === ''
                ? realpath($base_dir)
                : (PathValidator::sanitizePath($targetParam, $base_dir, true) ?: PathValidator::sanitizeFile($targetParam, $base_dir));
            if (!$abs || (!is_file($abs) && !is_dir($abs))) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            $rel = $targetParam === '' ? '' : PathValidator::getRelativePath($abs, $base_dir);
            $checkDir = is_dir($abs) ? $abs : dirname($abs);
            if (!AuthManager::isAdminLoggedIn()) {
                $checkDirRel = PathValidator::getRelativePath($checkDir, $base_dir);
                if (!DotfileManager::isDirAccessible($checkDir, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($rel, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($checkDirRel, $base_dir)
                    || (!\Atelier\Kernel\Auth\ShareManager::canWritePath($rel, $base_dir) && !PermissionsManager::hasPermission('can_upload', $base_dir, $rel))) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
                }
            }
            $res = TrashAndVersioningManager::createSnapshot($project_root, $base_dir, $rel, $label, $note);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'restore_snapshot') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $snapId = trim((string)($in['snapshot_id'] ?? $in['id'] ?? ''));
            $snap = TrashAndVersioningManager::getSnapshot($project_root, $snapId);
            if (!$snap) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => 'Snapshot not found.']];
            }
            $rel = trim((string)($snap['target_path'] ?? ''), '/');
            if (!AuthManager::isAdminLoggedIn()) {
                $targetCheckAbs = $rel === ''
                    ? realpath($base_dir)
                    : (PathValidator::sanitizePath($rel, $base_dir, false) ?: PathValidator::sanitizeFile($rel, $base_dir));
                $checkDir = $targetCheckAbs ? (is_dir($targetCheckAbs) ? $targetCheckAbs : dirname($targetCheckAbs)) : null;
                $checkDirRel = $checkDir ? PathValidator::getRelativePath($checkDir, $base_dir) : '';
                if (!$checkDir || !DotfileManager::isDirAccessible($checkDir, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($rel, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($checkDirRel, $base_dir)
                    || (!\Atelier\Kernel\Auth\ShareManager::canWritePath($rel, $base_dir) && !PermissionsManager::hasPermission('can_upload', $base_dir, $rel))) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
                }
            }
            $res = TrashAndVersioningManager::restoreSnapshot($project_root, $base_dir, $snapId);
            if (!empty($res['success'])) {
                $targetAbs = $rel === ''
                    ? realpath($base_dir)
                    : (PathValidator::sanitizePath($rel, $base_dir, false) ?: PathValidator::sanitizeFile($rel, $base_dir));
                if ($targetAbs) {
                    $invDir = is_dir($targetAbs) ? $targetAbs : dirname($targetAbs);
                    CacheManager::invalidateDirCache($invDir, $base_dir, $thumbnail_dir);
                }
            }
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delete_snapshot') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $snapId = trim((string)($in['snapshot_id'] ?? $in['id'] ?? ''));
            $snap = TrashAndVersioningManager::getSnapshot($project_root, $snapId);
            if (!$snap) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => 'Snapshot not found.']];
            }
            $rel = trim((string)($snap['target_path'] ?? ''), '/');
            if (!AuthManager::isAdminLoggedIn()) {
                $targetCheckAbs = $rel === ''
                    ? realpath($base_dir)
                    : (PathValidator::sanitizePath($rel, $base_dir, false) ?: PathValidator::sanitizeFile($rel, $base_dir));
                $checkDir = $targetCheckAbs ? (is_dir($targetCheckAbs) ? $targetCheckAbs : dirname($targetCheckAbs)) : null;
                if (!$checkDir || !DotfileManager::isDirAccessible($checkDir, $base_dir)
                    || (!\Atelier\Kernel\Auth\ShareManager::canWritePath($rel, $base_dir) && !PermissionsManager::hasPermission('can_delete', $base_dir, $rel))) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                }
            }
            $res = TrashAndVersioningManager::deleteSnapshot($project_root, $snapId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'get_cas_stats') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'stats'   => TrashAndVersioningManager::getCasStats($project_root)
            ]];
        }

        if ($action === 'gc_cas_blobs') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = TrashAndVersioningManager::gcUnreferencedCasBlobs($project_root);
            return ['status' => 200, 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 4b. PHASE H (LOT 4): DOCUMENT TEMPLATES (.templates/) & SOFT-LOCK PRESENCE
        // ---------------------------------------------------------------------
        if ($action === 'list_document_templates') {
            $curDir = trim((string)($in['dir'] ?? $in['path'] ?? ''), '/');
            $locale = trim((string)($in['locale'] ?? ($_COOKIE['atelier_lang'] ?? 'fr')));
            $templates = DocumentTemplateManager::listTemplates($base_dir, $curDir, $locale);
            return ['status' => 200, 'data' => [
                'success'   => true,
                'templates' => $templates
            ]];
        }

        if ($action === 'create_from_template') {
            $dir = trim((string)($in['dir'] ?? ''), '/');
            if (!AuthManager::isAdminLoggedIn()
                && ((!AuthManager::isLoggedIn() && !PermissionsManager::hasPermission('can_upload', $base_dir, $dir))
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($dir, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
            }
            $tplId = trim((string)($in['template_id'] ?? ''));
            $filename = trim((string)($in['filename'] ?? $in['name'] ?? ''));
            $locale = trim((string)($in['locale'] ?? ($_COOKIE['atelier_lang'] ?? 'fr')));
            $res = DocumentTemplateManager::createFromTemplate($project_root, $base_dir, $tplId, $dir, $filename, $locale, $media_types);
            if (!empty($res['success'])) {
                $absDir = $dir === '' ? realpath($base_dir) : PathValidator::sanitizePath($dir, $base_dir, false);
                if ($absDir && is_dir($absDir)) {
                    CacheManager::invalidateDirCache($absDir, $base_dir, $thumbnail_dir);
                }
            }
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'file_lock_status') {
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''), '/');
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            if (!$abs || !is_file($abs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            $rel = PathValidator::getRelativePath($abs, $base_dir);
            $isUsersNs = (strcasecmp($rel, 'users') === 0 || stripos($rel, 'users/') === 0);
            if (!DotfileManager::isDirAccessible(dirname($abs), $base_dir) || ($isUsersNs && !AuthManager::isAdminLoggedIn() && !\Atelier\Kernel\Auth\ShareManager::canReadPath($rel, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = FileLockManager::getLockStatus($project_root, $rel);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'file_lock_acquire') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''), '/');
            $appId = trim((string)($in['app_id'] ?? 'editor'));
            $force = !empty($in['force']);
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            if (!$abs || !is_file($abs)) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
            }
            $rel = PathValidator::getRelativePath($abs, $base_dir);
            $isUsersNs = (strcasecmp($rel, 'users') === 0 || stripos($rel, 'users/') === 0);
            if (!DotfileManager::isDirAccessible(dirname($abs), $base_dir) || ($isUsersNs && !AuthManager::isAdminLoggedIn() && !\Atelier\Kernel\Auth\ShareManager::canReadPath($rel, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $relParentLock = PathValidator::getRelativePath(dirname($abs), $base_dir);
            if (!AuthManager::isAdminLoggedIn()
                && ((!PermissionsManager::hasPermission('can_upload', $base_dir, $rel) && !\Atelier\Kernel\Auth\ShareManager::canWritePath($rel, $base_dir))
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($rel, $base_dir)
                    || \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($relParentLock, $base_dir))) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_save_denied')]];
            }
            $res = FileLockManager::acquireLock($project_root, $rel, $appId, $force);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'file_lock_release') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $fileParam = trim((string)($in['file'] ?? $in['path'] ?? ''), '/');
            $abs = PathValidator::sanitizeFile($fileParam, $base_dir);
            $rel = $abs ? PathValidator::getRelativePath($abs, $base_dir) : trim(str_replace('\\', '/', $fileParam), '/');
            $res = FileLockManager::releaseLock($project_root, $rel);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'list_active_locks') {
            $dirParam = trim((string)($in['dir'] ?? $in['path'] ?? ''), '/');
            $locks = FileLockManager::listActiveLocks($project_root, $dirParam);
            if (!AuthManager::isAdminLoggedIn()) {
                $locks = array_values(array_filter($locks, function (array $l) use ($base_dir): bool {
                    $p = trim((string)($l['path'] ?? ''), '/');
                    if ($p === '') return false;
                    $isU = (strcasecmp($p, 'users') === 0 || stripos($p, 'users/') === 0);
                    if ($isU && !\Atelier\Kernel\Auth\ShareManager::canReadPath($p, $base_dir)) {
                        return false;
                    }
                    $abs = PathValidator::sanitizeFile($p, $base_dir);
                    return $abs ? DotfileManager::isDirAccessible(dirname($abs), $base_dir) : false;
                }));
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'locks'   => $locks
            ]];
        }

        // ---------------------------------------------------------------------
        // 5. SQLITE INCREMENTAL FILE INDEX
        // ---------------------------------------------------------------------
        if ($action === 'get_file_index_stats') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'stats'   => FileIndexManager::getStats($project_root)
            ]];
        }

        if ($action === 'rebuild_file_index') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = FileIndexManager::rebuildIndex($project_root, $base_dir, $media_types, $ignore_list);
            return ['status' => 200, 'data' => $res];
        }

        if ($action === 'search_file_index') {
            $q = (string)($in['q'] ?? '');
            $cat = (string)($in['category'] ?? 'all');
            $limit = max(1, min(300, (int)($in['limit'] ?? 100)));

            // Auto-populate index once on a fresh install if completely empty (authenticated & rate-limited to prevent unauth CPU DoS, SEC-AUD-25)
            $stats = FileIndexManager::getStats($project_root);
            if ((int)($stats['total_files'] ?? 0) === 0 && AuthManager::isLoggedIn()) {
                $idxRlKey = 'file_index_autorebuild';
                if (\Atelier\Kernel\Security\RateLimiter::check($idxRlKey, 1, 30)) {
                    \Atelier\Kernel\Security\RateLimiter::increment($idxRlKey);
                    FileIndexManager::rebuildIndex($project_root, $base_dir, $media_types, $ignore_list);
                }
            }

            $filters = [
                'tag'        => (string)($in['tag'] ?? ''),
                'dir'        => (string)($in['dir'] ?? ''),
                'scope'      => (string)($in['scope'] ?? 'global'),
                'size_range' => (string)($in['size_range'] ?? 'all'),
                'timing'     => (string)($in['timing'] ?? 'all'),
                'date_from'  => (string)($in['date_from'] ?? ''),
                'date_to'    => (string)($in['date_to'] ?? ''),
                'gps_only'   => !empty($in['gps_only']),
                'enrich'     => true
            ];

            return ['status' => 200, 'data' => [
                'success' => true,
                'results' => FileIndexManager::search($project_root, $base_dir, $q, $cat, $limit, $filters)
            ]];
        }

        // ---------------------------------------------------------------------
        // 6. PHASE C — WEBDAV APP PASSWORDS (`/dav/`)
        // ---------------------------------------------------------------------
        if ($action === 'list_app_passwords') {
            $curUser = AuthManager::getCurrentUser();
            if (!$curUser || empty($curUser['id'])) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $authCfg = AuthSettings::load($project_root);
            $baseUrl = AuthSettings::resolvePublicBaseUrl($authCfg);
            return ['status' => 200, 'data' => [
                'success'       => true,
                'dav_url'       => rtrim($baseUrl, '/') . '/dav/',
                'username'      => (string)$curUser['username'],
                'app_passwords' => AppPasswordManager::listForUser($project_root, (int)$curUser['id'])
            ]];
        }

        if ($action === 'create_app_password') {
            $curUser = AuthManager::getCurrentUser();
            if (!$curUser || empty($curUser['id'])) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $label = (string)($in['label'] ?? 'WebDAV Client');
            $scope = (string)($in['scope'] ?? 'write');
            $res = AppPasswordManager::createForUser($project_root, (int)$curUser['id'], $label, $scope);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'revoke_app_password') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $curUser = AuthManager::getCurrentUser();
            $id = (int)($in['id'] ?? $in['app_password_id'] ?? 0);
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($project_root);
            $apRow = $store->selectOne('app_passwords', ['id' => $id]);
            if ($apRow && !empty($apRow['user_id']) && !AuthManager::canManageTargetUser($project_root, (int)$apRow['user_id'])) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = AppPasswordManager::revoke(
                $project_root,
                $id,
                $curUser ? (int)$curUser['id'] : null,
                AuthManager::isAdminLoggedIn()
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 7. PHASE C — ASYNC BACKGROUND JOB QUEUE (`bin/worker.php`)
        // ---------------------------------------------------------------------
        if ($action === 'list_jobs') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $isAdmin = AuthManager::isAdminLoggedIn();
            $curUser = AuthManager::getCurrentUser();
            $uid = $curUser ? (int)$curUser['id'] : null;
            return ['status' => 200, 'data' => [
                'success' => true,
                'stats'   => JobQueueManager::getStats($project_root, $uid, $isAdmin),
                'jobs'    => JobQueueManager::listJobs($project_root, $uid, $isAdmin, 50)
            ]];
        }

        if ($action === 'enqueue_job') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $isAdmin = AuthManager::isAdminLoggedIn();
            $curUser = AuthManager::getCurrentUser();
            $uid = $curUser ? (int)$curUser['id'] : null;
            $jobType = strtolower(trim((string)($in['job_type'] ?? '')));
            // Security (AUD-2026-06): Block internal-only job types from direct client enqueue_job API
            if (in_array($jobType, JobQueueManager::INTERNAL_ONLY_TYPES, true)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (in_array($jobType, JobQueueManager::ADMIN_ONLY_TYPES, true) && !$isAdmin) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $payload = is_array($in['payload'] ?? null) ? $in['payload'] : [];
            if (isset($in['dir']) && !isset($payload['dir'])) {
                $payload['dir'] = (string)$in['dir'];
            }
            if (isset($in['file']) && !isset($payload['file'])) {
                $payload['file'] = (string)$in['file'];
            }
            if (isset($in['include_media']) && !isset($payload['include_media'])) {
                $payload['include_media'] = !empty($in['include_media']);
            }

            // Enforce strict read ACLs on target dir/file before enqueuing background jobs (anti-IDOR)
            if (in_array($jobType, ['generate_thumbnails', 'build_zip_archive'], true)) {
                $reqDir = trim(str_replace('\\', '/', (string)($payload['dir'] ?? '')), '/');
                if ($reqDir === '') {
                    if (!$isAdmin) {
                        return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                    }
                    $payload['dir'] = '';
                } else {
                    $targetAbs = PathValidator::sanitizeDirectory($reqDir, $base_dir);
                    if (!$targetAbs || !is_dir($targetAbs)) {
                        return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_folder_not_found')]];
                    }
                    $canonDir = PathValidator::getRelativePath($targetAbs, $base_dir);
                    if (!$isAdmin && !DotfileManager::isDirAccessible($targetAbs, $base_dir)) {
                        return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                    }
                    if (!$isAdmin && $jobType === 'build_zip_archive' && !PermissionsManager::hasPermission('can_download_archive', $base_dir, $canonDir)) {
                        return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                    }
                    $payload['dir'] = $canonDir;
                }
            } elseif ($jobType === 'video_preview') {
                $reqFile = trim(str_replace('\\', '/', (string)($payload['file'] ?? '')), '/');
                $targetFile = PathValidator::sanitizeFile($reqFile, $base_dir);
                if (!$targetFile || !is_file($targetFile)) {
                    return ['status' => 404, 'data' => ['success' => false, 'error' => __t('api.err_file_not_found')]];
                }
                if (!$isAdmin && !DotfileManager::isDirAccessible(dirname($targetFile), $base_dir)) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
                }
                // SEC-2026-H07: Reject non-video or spoofed playlist/text files before enqueueing FFmpeg job
                if (!\Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($targetFile)) {
                    return ['status' => 400, 'data' => ['success' => false, 'error' => 'Unsupported or invalid video file for preview transcoding.']];
                }
                $payload['file'] = PathValidator::getRelativePath($targetFile, $base_dir);
            }

            // Prevent queue-flooding DoS by non-admin users
            if (!$isAdmin && $uid !== null) {
                $userStats = JobQueueManager::getStats($project_root, $uid, false);
                if (((int)$userStats['pending'] + (int)$userStats['running']) >= 15) {
                    return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many active background jobs. Please wait for current jobs to finish.']];
                }
            }

            $payload['_owner_is_admin'] = $isAdmin;
            $res = JobQueueManager::enqueue(
                $project_root,
                $jobType,
                $payload,
                $uid,
                (int)($in['priority'] ?? 50)
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'run_next_job') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $job = JobQueueManager::runNextJob($project_root, $base_dir, $media_types);
            return ['status' => 200, 'data' => [
                'success'   => true,
                'processed' => $job !== null,
                'job'       => $job,
                'stats'     => JobQueueManager::getStats($project_root)
            ]];
        }

        if ($action === 'cancel_job') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $curUser = AuthManager::getCurrentUser();
            $jobId = (int)($in['job_id'] ?? $in['id'] ?? 0);
            $res = JobQueueManager::cancelJob(
                $project_root,
                $jobId,
                $curUser ? (int)$curUser['id'] : null,
                AuthManager::isAdminLoggedIn()
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // 8. PHASE C — AUTOMATED INSTANCE BACKUPS (Admin Only)
        // ---------------------------------------------------------------------
        if ($action === 'list_instance_backups') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'backups' => InstanceBackupService::listBackups($project_root)
            ]];
        }

        if ($action === 'create_instance_backup') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $includeMedia = !empty($in['include_media']);
            $label = (string)($in['label'] ?? '');
            $res = InstanceBackupService::createBackup($project_root, $includeMedia, $label);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delete_instance_backup') {
            // SEC-2026-M14: Restrict backup deletion to SuperAdmin (matches restore_instance_backup RBAC)
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $filename = (string)($in['filename'] ?? '');
            $res = InstanceBackupService::deleteBackup($project_root, $filename);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }

    /**
     * Performs a strict HTTPS-only OAuth2 token exchange request.
     */
    private static function exchangeOauthToken(string $tokenUrl, array $postFields): ?array {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($tokenUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode === 200 && is_string($resp)) {
            $decoded = @json_decode($resp, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    /**
     * Emits an origin-locked postMessage HTML page for browser OAuth2 popups,
     * or returns a structured JSON response when invoked in CLI/unit tests.
     */
    private static function renderGdriveOauthCallbackResponse(array $payload, int $status): array {
        return self::renderOauthCallbackResponse($payload, $status, 'Google Drive');
    }

    private static function renderOauthCallbackResponse(array $payload, int $status, string $providerLabel = 'OAuth2'): array {
        if (PHP_SAPI === 'cli') {
            return ['status' => $status, 'data' => $payload];
        }
        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $title = !empty($payload['success']) ? ($providerLabel . ' connected') : ($providerLabel . ' connection error');
        $msg = !empty($payload['success'])
            ? ($providerLabel . ' connected successfully. You can close this window.')
            : (string)($payload['error'] ?? 'OAuth2 error');
        http_response_code($status);
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
            . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center}.card{max-width:420px;padding:24px;border-radius:14px;border:1px solid rgba(255,255,255,0.14);background:rgba(30,41,59,0.9)}</style></head><body>'
            . '<div class="card"><h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p></div>'
            . '<script>(function(){var d=' . $json . ';try{if(window.opener&&!window.opener.closed){window.opener.postMessage(d,window.location.origin);}}catch(e){}if(d&&d.success){setTimeout(function(){window.close();},900);}})();</script>'
            . '</body></html>';
        exit;
    }
}
