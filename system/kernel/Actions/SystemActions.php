<?php
namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\FS\CacheManager;
use Atelier\Kernel\I18n\I18nEngine;
use Atelier\Kernel\Media\ExifParser;

class SystemActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : \Atelier\Kernel\Config\ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;

        if ($action === 'get_locales') {
            $locales = I18nEngine::getAvailableLocales($base_dir);
            $detected = I18nEngine::detectBrowserLocale($locales, 'fr');
            return ['status' => 200, 'data' => [
                'success'  => true,
                'locales'  => $locales,
                'detected' => $detected
            ]];
        }

        if ($action === 'get_locale') {
            $code = $_GET['code'] ?? $raw_body['code'] ?? 'fr';
            $code = preg_replace('/[^a-zA-Z0-9_-]/', '', $code);
            $translations = I18nEngine::loadLocaleTranslations($base_dir, $code);
            return ['status' => 200, 'data' => [
                'success'      => true,
                'code'         => $code,
                'translations' => $translations
            ]];
        }

        if ($action === 'get_system_info') {
            $is_admin = AuthManager::isAdminLoggedIn();
            if (!$is_admin) {
                // SEC-AUD-24: Prevent unauthenticated server fingerprinting (PHP/OS/paths/load/cache internals)
                return ['status' => 200, 'data' => [
                    'success'     => true,
                    'system_info' => [
                        'restricted'           => true,
                        'php_version'          => '—',
                        'php_os'               => '—',
                        'php_sapi'             => '—',
                        'zend_version'         => '—',
                        'server_software'      => 'Atelier',
                        'gd_available'         => extension_loaded('gd'),
                        'gd_webp'              => false,
                        'gd_avif'              => false,
                        'exif_available'       => extension_loaded('exif'),
                        'zip_available'        => class_exists('ZipArchive'),
                        'intl_available'       => false,
                        'pdo_available'        => false,
                        'sqlite_available'     => false,
                        'curl_available'       => false,
                        'mbstring_available'   => false,
                        'opcache_available'    => false,
                        'ffmpeg_available'     => false,
                        'upload_max_filesize'  => '—',
                        'post_max_size'        => '—',
                        'memory_limit'         => '—',
                        'memory_current'       => 0,
                        'memory_current_fmt'   => '—',
                        'memory_peak'          => 0,
                        'memory_peak_fmt'      => '—',
                        'disk_total'           => 0,
                        'disk_total_fmt'       => '—',
                        'disk_free'            => 0,
                        'disk_free_fmt'        => '—',
                        'disk_used'            => 0,
                        'disk_used_fmt'        => '—',
                        'disk_used_percent'    => 0,
                        'cache_count'          => 0,
                        'cache_size'           => 0,
                        'cache_size_fmt'       => '—',
                        'thumbs_count'         => 0,
                        'thumbs_size'          => 0,
                        'thumbs_size_fmt'      => '—',
                        'server_load'          => null,
                        'is_admin'             => false
                    ]
                ]];
            }

            $has_gd = extension_loaded('gd');
            $gd_info = $has_gd ? gd_info() : [];
            $has_ffmpeg = false;
            if (function_exists('exec')) {
                @exec('ffmpeg -version 2>&1', $ff_out, $ff_code);
                $has_ffmpeg = ($ff_code === 0);
            }

            global $thumbnail_dir;
            $storage_dir = CacheManager::getCacheStorageDir($base_dir, $thumbnail_dir ?? '.thumbnails');
            $cache_count = 0;
            $cache_size = 0;
            $thumbs_count = 0;
            $thumbs_size = 0;

            if (is_dir($storage_dir)) {
                $files = @scandir($storage_dir) ?: [];
                foreach ($files as $f) {
                    if ($f[0] === '.') continue;
                    $f_path = $storage_dir . '/' . $f;
                    if (is_file($f_path)) {
                        $f_size = @filesize($f_path) ?: 0;
                        if (str_starts_with($f, 'cache_') && str_ends_with($f, '.json')) {
                            $cache_count++;
                            $cache_size += $f_size;
                        } else {
                            $thumbs_count++;
                            $thumbs_size += $f_size;
                        }
                    }
                }
            }

            $mem_current = memory_get_usage(true);
            $mem_peak = memory_get_peak_usage(true);
            $disk_total = @disk_total_space($base_dir) ?: 0;
            $disk_free = @disk_free_space($base_dir) ?: 0;
            $disk_used = max(0, $disk_total - $disk_free);
            $disk_percent = $disk_total > 0 ? round(($disk_used / $disk_total) * 100, 1) : 0;
            $load_avg = function_exists('sys_getloadavg') ? @sys_getloadavg() : null;

            return ['status' => 200, 'data' => [
                'success'     => true,
                'system_info' => [
                    'php_version'          => PHP_VERSION,
                    'php_os'               => PHP_OS_FAMILY . ' (' . PHP_OS . ')',
                    'php_sapi'             => PHP_SAPI,
                    'zend_version'         => zend_version(),
                    'server_software'      => $_SERVER['SERVER_SOFTWARE'] ?? 'PHP CLI / Built-in',
                    'gd_available'         => $has_gd,
                    'gd_webp'              => !empty($gd_info['WebP Support']),
                    'gd_avif'              => !empty($gd_info['AVIF Support']),
                    'exif_available'       => extension_loaded('exif'),
                    'zip_available'        => class_exists('ZipArchive'),
                    'intl_available'       => extension_loaded('intl'),
                    'pdo_available'        => extension_loaded('pdo'),
                    'sqlite_available'     => extension_loaded('pdo_sqlite') || extension_loaded('sqlite3'),
                    'curl_available'       => extension_loaded('curl'),
                    'mbstring_available'   => extension_loaded('mbstring'),
                    'opcache_available'    => extension_loaded('Zend OPcache') || extension_loaded('opcache'),
                    'ffmpeg_available'     => $has_ffmpeg,
                    'upload_max_filesize'  => ini_get('upload_max_filesize'),
                    'post_max_size'        => ini_get('post_max_size'),
                    'memory_limit'         => ini_get('memory_limit'),
                    'memory_current'       => $mem_current,
                    'memory_current_fmt'   => ExifParser::formatBytes($mem_current),
                    'memory_peak'          => $mem_peak,
                    'memory_peak_fmt'      => ExifParser::formatBytes($mem_peak),
                    'disk_total'           => $disk_total,
                    'disk_total_fmt'       => ExifParser::formatBytes((int)$disk_total),
                    'disk_free'            => $disk_free,
                    'disk_free_fmt'        => ExifParser::formatBytes((int)$disk_free),
                    'disk_used'            => $disk_used,
                    'disk_used_fmt'        => ExifParser::formatBytes((int)$disk_used),
                    'disk_used_percent'    => $disk_percent,
                    'cache_count'          => $cache_count,
                    'cache_size'           => $cache_size,
                    'cache_size_fmt'       => ExifParser::formatBytes($cache_size),
                    'thumbs_count'         => $thumbs_count,
                    'thumbs_size'          => $thumbs_size,
                    'thumbs_size_fmt'      => ExifParser::formatBytes($thumbs_size),
                    'server_load'          => $load_avg,
                    'is_admin'             => AuthManager::isAdminLoggedIn()
                ]
            ]];
        }

        if ($action === 'clear_all_caches') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            global $thumbnail_dir;
            $storage_dir = CacheManager::getCacheStorageDir($base_dir, $thumbnail_dir ?? '.thumbnails');
            $deleted_count = 0;
            $freed_bytes = 0;

            if (is_dir($storage_dir)) {
                $files = @scandir($storage_dir) ?: [];
                foreach ($files as $f) {
                    if ($f[0] === '.') continue;
                    $f_path = $storage_dir . '/' . $f;
                    if (is_file($f_path)) {
                        $freed_bytes += @filesize($f_path) ?: 0;
                        if (@unlink($f_path)) {
                            $deleted_count++;
                        }
                    }
                }
            }

            return ['status' => 200, 'data' => [
                'success'       => true,
                'deleted_count' => $deleted_count,
                'freed_bytes'   => $freed_bytes,
                'freed_fmt'     => ExifParser::formatBytes($freed_bytes)
            ]];
        }

        if ($action === 'save_desktop_shortcuts') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            $shortcuts = $raw_body['shortcuts'] ?? $_POST['shortcuts'] ?? null;
            if (!is_array($shortcuts)) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => __t('api.err_invalid_data')]];
            }
            $sanitized_shortcuts = \Atelier\Kernel\Auth\UserManager::sanitizeDesktopShortcuts($shortcuts);
            if ($sanitized_shortcuts === null) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => __t('api.err_invalid_data')]];
            }

            $curUser = AuthManager::getCurrentUser();
            $reqScope = strtolower(trim((string)($raw_body['scope'] ?? $_POST['scope'] ?? '')));

            // Explicit global template edit (admin only -> `storage/desktop.json` served to guests & new users)
            if ($reqScope === 'global') {
                if (!AuthManager::isAdminLoggedIn()) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
                }
                $saved = \Atelier\Kernel\Config\ConfigStore::set('desktop', ['shortcuts' => $sanitized_shortcuts], $project_root);
                if ($saved) {
                    return ['status' => 200, 'data' => [
                        'success'   => true,
                        'scope'     => 'global',
                        'shortcuts' => $sanitized_shortcuts,
                        'message'   => 'Global desktop template saved'
                    ]];
                }
                return ['status' => 500, 'data' => ['success' => false, 'error' => 'Failed to save global desktop template']];
            }

            // Multi-user accounts persist their OWN isolated desktop in `users.preferences_json`
            if ($curUser) {
                $res = \Atelier\Kernel\Auth\UserManager::saveUserPreferences($project_root, (int)$curUser['id'], [
                    'desktop' => ['shortcuts' => $sanitized_shortcuts]
                ]);
                if (!empty($res['success'])) {
                    return ['status' => 200, 'data' => [
                        'success'   => true,
                        'scope'     => 'user',
                        'shortcuts' => $sanitized_shortcuts,
                        'message'   => 'Personal desktop shortcuts saved'
                    ]];
                }
                return ['status' => $res['status'] ?? 500, 'data' => $res];
            }

            // Legacy root admin (no `users` row) persists its OWN isolated desktop in `storage/desktop_admin.json`
            // so admin shortcuts never leak onto the anonymous guest desktop (`storage/desktop.json`).
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            $saved = \Atelier\Kernel\Config\ConfigStore::set('desktop_admin', ['shortcuts' => $sanitized_shortcuts], $project_root);
            if ($saved) {
                return ['status' => 200, 'data' => [
                    'success'   => true,
                    'scope'     => 'admin',
                    'shortcuts' => $sanitized_shortcuts,
                    'message'   => 'Admin desktop shortcuts saved'
                ]];
            }
            return ['status' => 500, 'data' => ['success' => false, 'error' => 'Failed to save shortcuts']];
        }

        if ($action === 'get_desktop_shortcuts') {
            $reqScope = strtolower(trim((string)($_GET['scope'] ?? $raw_body['scope'] ?? '')));
            if ($reqScope === 'global') {
                $effective = \Atelier\Kernel\Auth\UserManager::getGlobalDesktopTemplate($project_root);
            } else {
                $effective = \Atelier\Kernel\Auth\UserManager::getEffectiveDesktopConfig(
                    $project_root,
                    AuthManager::getCurrentUser(),
                    AuthManager::isAdminLoggedIn()
                );
            }
            return ['status' => 200, 'data' => [
                'success'   => true,
                'scope'     => $effective['scope'],
                'shortcuts' => $effective['shortcuts']
            ]];
        }

        if ($action === 'get_disabled_apps') {
            $disabled = \Atelier\Kernel\PluginDiscovery::getDisabledAppIds($project_root);
            return ['status' => 200, 'data' => ['success' => true, 'disabled_apps' => $disabled]];
        }

        if ($action === 'set_app_enabled') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $app_id = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $enabled = filter_var($raw_body['enabled'] ?? $_POST['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);

            if ($app_id === '') {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'App ID required']];
            }

            $disabled = \Atelier\Kernel\PluginDiscovery::getDisabledAppIds($project_root);
            if ($enabled) {
                $disabled = array_values(array_filter($disabled, function ($id) use ($app_id) {
                    return $id !== $app_id;
                }));
            } else {
                if (!in_array($app_id, $disabled, true)) {
                    $disabled[] = $app_id;
                }
            }

            $storage_dir = \Atelier\Kernel\Config\ConfigStore::getStorageDir($project_root);
            $saved = @file_put_contents($storage_dir . '/disabled_apps.json', json_encode($disabled, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;

            return ['status' => 200, 'data' => [
                'success'       => $saved,
                'app_id'        => $app_id,
                'enabled'       => $enabled,
                'disabled_apps' => $disabled
            ]];
        }

        if ($action === 'get_wm_styles') {
            $styles = \Atelier\Kernel\PluginDiscovery::getDiscoveredWindowStyles($project_root);
            return ['status' => 200, 'data' => ['success' => true, 'styles' => $styles]];
        }

        // -----------------------------------------------------------------
        // External Standalone Web App Manager (Lot 2 — SuperAdmin Only, SEC-2026-C05)
        // -----------------------------------------------------------------
        if ($action === 'list_external_apps') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\ExternalAppManager::listExternalApps($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'install_external_app_zip') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $file = $_FILES['archive'] ?? $_FILES['file'] ?? null;
            if (!$file || !is_array($file) || empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Archive manquante ou invalide.']];
            }
            $meta = [
                'github_repo'         => trim((string)($raw_body['github_repo'] ?? $_POST['github_repo'] ?? '')),
                'asset_pattern'       => trim((string)($raw_body['asset_pattern'] ?? $_POST['asset_pattern'] ?? '')),
                'size_confirm_token'  => trim((string)($raw_body['size_confirm_token'] ?? $_POST['size_confirm_token'] ?? '')),
                'strip_confirm_token' => trim((string)($raw_body['strip_confirm_token'] ?? $_POST['strip_confirm_token'] ?? '')),
                'strip_forbidden'     => !empty($raw_body['strip_forbidden']) || !empty($_POST['strip_forbidden']),
                'source_type'         => 'archive'
            ];
            $res = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile(
                $project_root,
                (string)$file['tmp_name'],
                (string)($file['name'] ?? 'app.zip'),
                $meta
            );
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'install_external_app_url') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $url = trim((string)($raw_body['url'] ?? $_POST['url'] ?? ''));
            $meta = [
                'github_repo'         => trim((string)($raw_body['github_repo'] ?? $_POST['github_repo'] ?? '')),
                'asset_pattern'       => trim((string)($raw_body['asset_pattern'] ?? $_POST['asset_pattern'] ?? '')),
                'expected_sha256'     => trim((string)($raw_body['expected_sha256'] ?? $_POST['expected_sha256'] ?? '')),
                'size_confirm_token'  => trim((string)($raw_body['size_confirm_token'] ?? $_POST['size_confirm_token'] ?? '')),
                'strip_confirm_token' => trim((string)($raw_body['strip_confirm_token'] ?? $_POST['strip_confirm_token'] ?? '')),
                'strip_forbidden'     => !empty($raw_body['strip_forbidden']) || !empty($_POST['strip_forbidden']),
                'source_type'         => 'url'
            ];
            $res = \Atelier\Kernel\ExternalAppManager::installFromUrl($project_root, $url, $meta);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'check_external_app_updates') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $onlyAppId = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $res = \Atelier\Kernel\ExternalAppManager::checkUpdates($project_root, $onlyAppId !== '' ? $onlyAppId : null);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'approve_external_app_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $appId = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $confirmToken = trim((string)($raw_body['size_confirm_token'] ?? $_POST['size_confirm_token'] ?? ''));
            $stripToken = trim((string)($raw_body['strip_confirm_token'] ?? $_POST['strip_confirm_token'] ?? ''));
            $res = \Atelier\Kernel\ExternalAppManager::approveUpdate($project_root, $appId, [
                'expected_sha256'     => trim((string)($raw_body['expected_sha256'] ?? $_POST['expected_sha256'] ?? '')),
                'size_confirm_token'  => $confirmToken,
                'strip_confirm_token' => $stripToken,
                'strip_forbidden'     => !empty($raw_body['strip_forbidden']) || !empty($_POST['strip_forbidden'])
            ]);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'dismiss_external_app_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $appId = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $res = \Atelier\Kernel\ExternalAppManager::dismissUpdate($project_root, $appId);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'save_external_app_override') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $appId = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $input = is_array($raw_body['override'] ?? null) ? $raw_body['override'] : $raw_body;
            $res = \Atelier\Kernel\ExternalAppManager::saveOverride($project_root, $appId, $input);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'save_external_apps_policy') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $input = is_array($raw_body['policy'] ?? null) ? $raw_body['policy'] : $raw_body;
            $res = \Atelier\Kernel\ExternalAppManager::savePolicy($project_root, $input);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'uninstall_external_app') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $appId = trim((string)($raw_body['app_id'] ?? $_POST['app_id'] ?? ''));
            $res = \Atelier\Kernel\ExternalAppManager::uninstallApp($project_root, $appId);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        // -----------------------------------------------------------------
        // Phase I (Lot 1): System Update & Deployment Watch (SuperAdmin Only)
        // -----------------------------------------------------------------
        if ($action === 'get_system_update_status') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $forceRaw = $_GET['force'] ?? $raw_body['force'] ?? $_POST['force'] ?? false;
            $force = ($forceRaw === true || $forceRaw === 1 || $forceRaw === '1' || $forceRaw === 'true');
            $res = \Atelier\Kernel\SystemUpdateService::checkForUpdates($project_root, $force);
            return ['status' => 200, 'data' => $res];
        }

        if ($action === 'save_system_update_settings') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $input = is_array($raw_body['settings'] ?? null) ? $raw_body['settings'] : $raw_body;
            $res = \Atelier\Kernel\SystemUpdateService::saveSettings($project_root, $input);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'dismiss_system_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $sha = trim((string)($raw_body['sha'] ?? $_POST['sha'] ?? ''));
            $res = \Atelier\Kernel\SystemUpdateService::dismissUpdate($project_root, $sha);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'apply_system_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!\Atelier\Kernel\Security\RateLimiter::check('system_update_apply', 5, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many update attempts. Please wait a few minutes.']];
            }
            \Atelier\Kernel\Security\RateLimiter::increment('system_update_apply');
            $res = \Atelier\Kernel\SystemUpdateService::applyUpdate($project_root);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'rollback_system_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!\Atelier\Kernel\Security\RateLimiter::check('system_update_rollback', 5, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many rollback attempts. Please wait a few minutes.']];
            }
            \Atelier\Kernel\Security\RateLimiter::increment('system_update_rollback');
            $res = \Atelier\Kernel\SystemUpdateService::rollbackUpdate($project_root);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        // Phase I (Lot 2): Unified Package Manager (SuperAdmin Only — SEC-2026-H11)
        if ($action === 'pkg_get_overview') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\PackageManagerService::getOverview($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'pkg_list_catalog') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\PackageManagerService::fetchCatalogPackages($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'pkg_save_policy') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $input = is_array($raw_body['policy'] ?? null) ? $raw_body['policy'] : $raw_body;
            $res = \Atelier\Kernel\PackageManagerService::savePolicy($project_root, $input);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'pkg_install_from_catalog') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            // SEC-2026-H11: Accept ONLY (source_id, package_id, version); never forward client-supplied download_url/sha256
            $pkgIn = is_array($raw_body['package'] ?? null) ? $raw_body['package'] : [];
            $catalogRef = [
                'source_id'  => trim((string)($raw_body['source_id'] ?? ($pkgIn['source_id'] ?? ''))),
                'package_id' => trim((string)($raw_body['package_id'] ?? ($pkgIn['package_id'] ?? ($pkgIn['id'] ?? ($raw_body['id'] ?? ''))))),
                'version'    => trim((string)($raw_body['version'] ?? ($pkgIn['version'] ?? '')))
            ];
            $res = \Atelier\Kernel\PackageManagerService::installPackageFromCatalogSpec($project_root, $catalogRef, [
                'size_confirm_token'  => trim((string)($raw_body['size_confirm_token'] ?? '')),
                'strip_confirm_token' => trim((string)($raw_body['strip_confirm_token'] ?? '')),
                'strip_forbidden'     => !empty($raw_body['strip_forbidden'])
            ]);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'pkg_install_theme_archive') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $file = $_FILES['archive'] ?? $_FILES['file'] ?? null;
            if (!$file || !is_array($file) || empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Archive de thème manquante ou invalide.']];
            }
            $res = \Atelier\Kernel\PackageManagerService::installThemeFromArchive(
                $project_root,
                (string)$file['tmp_name'],
                (string)($file['name'] ?? 'theme.zip')
            );
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'pkg_uninstall_theme') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $slug = trim((string)($raw_body['theme_id'] ?? $_POST['theme_id'] ?? ''));
            $res = \Atelier\Kernel\PackageManagerService::uninstallTheme($project_root, $slug);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'pkg_batch_update') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $ids = is_array($raw_body['app_ids'] ?? null) ? $raw_body['app_ids'] : [];
            $res = \Atelier\Kernel\PackageManagerService::applyBatchUpdates($project_root, $ids, [
                'strip_forbidden' => !empty($raw_body['strip_forbidden'])
            ]);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // -----------------------------------------------------------------
        // Phase I (Lot 3): Automated Migrations, Maintenance Mode & Prod Health
        // -----------------------------------------------------------------
        if ($action === 'get_maintenance_status') {
            $maint = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceStatus($project_root);
            $publicMaint = [
                'active'     => !empty($maint['active']),
                'message'    => (string)($maint['message'] ?? ''),
                'expires_at' => $maint['expires_at'] ?? null
            ];
            if (AuthManager::isSuperAdminLoggedIn()) {
                $publicMaint['reason'] = (string)($maint['reason'] ?? '');
                $publicMaint['started_at'] = $maint['started_at'] ?? null;
                $publicMaint['actor'] = (string)($maint['actor'] ?? '');
            }
            return ['status' => 200, 'data' => ['success' => true, 'maintenance' => $publicMaint]];
        }

        if ($action === 'get_prod_health') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getProductionHealth($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'set_maintenance_mode') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $active = !empty($raw_body['active']) || !empty($_POST['active']);
            $actor = (string)((AuthManager::getCurrentUser()['username'] ?? '') ?: 'superadmin');
            if ($active) {
                $reason = trim((string)($raw_body['reason'] ?? $_POST['reason'] ?? 'manual'));
                $message = trim((string)($raw_body['message'] ?? $_POST['message'] ?? ''));
                $ttl = (int)($raw_body['ttl_seconds'] ?? $_POST['ttl_seconds'] ?? \Atelier\Kernel\Ops\MaintenanceAndMigrationService::DEFAULT_MAINTENANCE_TTL);
                $res = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::enableMaintenance($project_root, $reason, $message, $ttl, $actor);
            } else {
                $res = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::disableMaintenance($project_root, $actor);
            }
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'run_storage_migrations') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!\Atelier\Kernel\Security\RateLimiter::check('schema_migrations', 10, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many migration requests. Please wait.']];
            }
            \Atelier\Kernel\Security\RateLimiter::increment('schema_migrations');
            $res = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($project_root, true);
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 500)), 'data' => $res];
        }

        if ($action === 'restore_instance_backup') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!\Atelier\Kernel\Security\RateLimiter::check('restore_instance_backup', 5, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many backup restore attempts. Please wait.']];
            }
            \Atelier\Kernel\Security\RateLimiter::increment('restore_instance_backup');

            $filename = trim((string)($raw_body['filename'] ?? $_POST['filename'] ?? ''));
            if ($filename === '') {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Missing backup filename.']];
            }
            $actor = (string)((AuthManager::getCurrentUser()['username'] ?? '') ?: 'superadmin');
            $maintWasActive = !empty(\Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceStatus($project_root)['active']);
            if (!$maintWasActive) {
                \Atelier\Kernel\Ops\MaintenanceAndMigrationService::enableMaintenance(
                    $project_root,
                    'backup_restore',
                    'Restoring instance backup snapshot...',
                    300,
                    $actor
                );
            }
            try {
                $res = \Atelier\Kernel\Backup\InstanceBackupService::restoreBackup($project_root, $filename, true);
            } finally {
                if (!$maintWasActive) {
                    \Atelier\Kernel\Ops\MaintenanceAndMigrationService::disableMaintenance($project_root, $actor);
                }
            }
            return ['status' => (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400)), 'data' => $res];
        }

        if ($action === 'test_ops_notification') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!\Atelier\Kernel\Security\RateLimiter::check('ops_test_notification', 10, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many test notifications sent. Please wait.']];
            }
            \Atelier\Kernel\Security\RateLimiter::increment('ops_test_notification');
            $actor = (string)((AuthManager::getCurrentUser()['username'] ?? '') ?: 'superadmin');
            $res = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::notifyOps($project_root, 'ops_test', [
                'triggered_by' => $actor
            ], null, true);
            return ['status' => !empty($res['success']) ? 200 : 502, 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // PHASE D — WHITE-LABEL & INSTANCE BRANDING
        // ---------------------------------------------------------------------
        if ($action === 'get_branding') {
            global $gallery_title, $gallery_brand_subtitle;
            return ['status' => 200, 'data' => [
                'success'  => true,
                'branding' => \Atelier\Kernel\BrandingService::getPublicBranding(
                    $project_root,
                    (string)($gallery_title ?? 'Atelier'),
                    (string)($gallery_brand_subtitle ?? 'by GallusTech')
                ),
                'raw'      => AuthManager::isAdminLoggedIn() ? \Atelier\Kernel\BrandingService::getConfig($project_root) : null
            ]];
        }

        if ($action === 'save_branding') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\BrandingService::saveConfig($project_root, is_array($raw_body) ? $raw_body : $_POST);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'upload_branding_asset') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $kind = trim((string)($raw_body['kind'] ?? $_POST['kind'] ?? 'logo'));
            $origName = trim((string)($raw_body['filename'] ?? $_POST['filename'] ?? ''));
            $rawBytes = '';
            if (isset($_FILES['file']['tmp_name']) && is_string($_FILES['file']['tmp_name']) && is_file($_FILES['file']['tmp_name'])) {
                $rawBytes = (string)@file_get_contents($_FILES['file']['tmp_name']);
                if ($origName === '') {
                    $origName = (string)($_FILES['file']['name'] ?? '');
                }
            } elseif (!empty($raw_body['data_base64']) && is_string($raw_body['data_base64'])) {
                $b64 = $raw_body['data_base64'];
                if (strpos($b64, ',') !== false) {
                    $b64 = substr($b64, strpos($b64, ',') + 1);
                }
                $dec = base64_decode($b64, true);
                if (is_string($dec)) {
                    $rawBytes = $dec;
                }
            }
            $res = \Atelier\Kernel\BrandingService::uploadAsset($project_root, $kind, $rawBytes, $origName);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delete_branding_asset') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $kind = trim((string)($raw_body['kind'] ?? $_POST['kind'] ?? ''));
            $res = \Atelier\Kernel\BrandingService::deleteAsset($project_root, $kind);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'reset_branding') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = \Atelier\Kernel\BrandingService::resetConfig($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
