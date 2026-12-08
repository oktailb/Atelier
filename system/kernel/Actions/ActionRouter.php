<?php
namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\PluginDiscovery;

class ActionRouter {

    public const MUTATING_ACTIONS = [
        'change_password',
        'update_dotfile',
        'lock_folder',
        'unlock_folder',
        'logout',
        'login',
        'upload_file',
        'upload_media',
        'create_folder',
        'move_item',
        'rename_item',
        'copy_item',
        'extract_archive',
        'delete_item',
        'delete_file',
        'delete_folder',
        'save_permissions',
        'edit_image',
        'save_text_file',
        'save_file_content',
        'save_comment',
        'save_folder_settings',
        'save_desktop_shortcuts',
        'save_autostart_settings',
        'set_app_enabled',
        'clear_all_caches',
        // Multi-user, Groups, Shares, Tags (Phase 1)
        'create_user',
        'update_user',
        'delete_user',
        'set_user_permissions',
        'create_group',
        'set_group_members',
        'set_group_permissions',
        'delete_group',
        'create_user_share',
        'revoke_user_share',
        'create_share_link',
        'revoke_share_link',
        'access_share_link',
        'set_item_tags',
        // Self-Registration, Email Verification, Password Reset, 2FA & Admin Auth Config (Phase A.2)
        'verify_2fa_login',
        'register_account',
        'verify_email',
        'resend_verification',
        'request_password_reset',
        'confirm_password_reset',
        'begin_2fa_setup',
        'confirm_2fa_setup',
        'disable_2fa',
        'regenerate_recovery_codes',
        'save_auth_settings',
        'send_test_email',
        'create_invite',
        'revoke_invite',
        'approve_user',
        'reject_user',
        'revoke_session',
        'revoke_other_sessions',
        'oidc_complete',
        'save_user_preferences',
        'create_account_export',
        'confirm_account_export_receipt',
        'delete_own_account',
        'update_own_profile',
        'upload_own_avatar',
        'delete_own_avatar',
        // Phase B: External Mounts, Chunked Uploads, Trash, File Versioning & Index
        'create_external_mount',
        'delete_external_mount',
        'test_external_mount',
        'test_external_mount_config',
        'gdrive_oauth_start',
        'dropbox_oauth_start',
        'onedrive_oauth_start',
        'start_cloud_archive_import',
        'gpicker_oauth_start',
        'gpicker_create_session',
        'gpicker_poll_session',
        'gpicker_import_selection',
        'upload_chunk_init',
        'upload_chunk',
        'upload_chunk_complete',
        'restore_trash_item',
        'purge_trash_item',
        'empty_trash',
        'restore_file_version',
        'create_snapshot',
        'restore_snapshot',
        'delete_snapshot',
        'gc_cas_blobs',
        'create_from_template',
        'file_lock_acquire',
        'file_lock_release',
        'rebuild_file_index',
        // External Standalone Web App Manager (Lot 2 — Admin Only)
        'install_external_app_zip',
        'install_external_app_url',
        'check_external_app_updates',
        'approve_external_app_update',
        'dismiss_external_app_update',
        'save_external_app_override',
        'save_external_apps_policy',
        'uninstall_external_app',
        // Phase C: WebDAV App Passwords, Async Jobs & Instance Backups
        'create_app_password',
        'revoke_app_password',
        'enqueue_job',
        'run_next_job',
        'cancel_job',
        'create_instance_backup',
        'delete_instance_backup',
        // Phase E (Lot 1): Universal AI Agent Gateway & Settings
        'ai_save_user_config',
        'ai_save_admin_policy',
        'ai_test_profile',
        'ai_chat',
        'ai_count_tokens',
        'ai_save_history',
        'ai_reset_usage_ledger',
        // Phase I (Lot 1): System Update & Deployment Watch (SuperAdmin Only)
        'save_system_update_settings',
        'dismiss_system_update',
        'apply_system_update',
        'rollback_system_update',
        // Phase J (Lot 1 & Lot 2): Cryptographic Policy, Zero-Knowledge E2EE Vault, Manifests & GPU TEE Attestation
        'crypto_save_policy',
        'crypto_trigger_rewrap',
        'crypto_register_vault',
        'crypto_save_folder_key',
        'crypto_update_migration_status',
        'crypto_save_manifest',
        'crypto_verify_tee_attestation',
        'crypto_revoke_tee_attestation',
        'hardening_save_policy',
        'hardening_test_kms',
        'hardening_rotate_vault_key',
        'hardening_test_siem',
        'hardening_clear_csp_violations',
        'webauthn_reg_begin',
        'webauthn_reg_finish',
        'webauthn_auth_begin',
        'webauthn_auth_finish',
        'webauthn_revoke_credential',
        'compliance_export_dossier',
        'compliance_generate_sbom',
        // Phase I (Lot 2): Unified Package Manager (Admin Only)
        'pkg_save_policy',
        'pkg_install_from_catalog',
        'pkg_install_theme_archive',
        'pkg_uninstall_theme',
        'pkg_batch_update',
        // Phase I (Lot 3): Automated Migrations, Maintenance Mode & Prod Health (SuperAdmin Only)
        'set_maintenance_mode',
        'run_storage_migrations',
        'restore_instance_backup',
        'test_ops_notification',
        // Phase D (Fin): White-Label Branding & Client Delivery Galleries
        'save_branding',
        'upload_branding_asset',
        'delete_branding_asset',
        'reset_branding',
        'delivery_toggle_favorite',
        'delivery_set_rating',
        'delivery_add_comment',
        'delivery_submit_selection',
        'delivery_update_settings',
        // Phase H (Lot 2): Automations (« Workflow Studio »)
        'automation_save_rule',
        'automation_toggle_rule',
        'automation_delete_rule',
        'automation_test_rule',
        // Legacy plugin mutating actions (also auto-discovered dynamically from apps/*/manifest.json)
        'tribune_clear_history',
        'tribune_boards_save',
        'tribune_file_upload',
        'tribune_schedule_post',
        'tribune_schedule_cancel',
        'tribune_post',
        'tribune_proxy_post',
        'tribune_oauth_refresh'
    ];

    /**
     * O(1) Core Kernel Action Map to domain controller classes.
     * Application-specific actions (e.g. tribune_*, browser_proxy) are dynamically discovered
     * from `apps/<id>/manifest.json` (`backend` block) via PluginDiscovery::getDiscoveredBackendActions().
     */
    private const ACTION_MAP = [
        // Gallery & Exploration
        'get_gallery'             => GalleryActions::class,
        'get_metadata'            => GalleryActions::class,
        'get_all_media_flat'      => GalleryActions::class,
        'get_stream_url'          => GalleryActions::class,

        // Auth & System Administration
        'login'                   => AuthActions::class,
        'verify_2fa_login'        => AuthActions::class,
        'logout'                  => AuthActions::class,
        'change_password'         => AuthActions::class,
        'get_permissions'         => AuthActions::class,
        'save_permissions'        => AuthActions::class,
        'get_autostart_settings'  => AuthActions::class,
        'save_autostart_settings' => AuthActions::class,
        // Self-Registration, Email Verification, 2FA & Admin Auth Settings (Phase A.2)
        'get_auth_policy'         => AuthActions::class,
        'get_auth_settings'       => AuthActions::class,
        'save_auth_settings'      => AuthActions::class,
        'send_test_email'         => AuthActions::class,
        'register_account'        => AuthActions::class,
        'verify_email'            => AuthActions::class,
        'resend_verification'     => AuthActions::class,
        'request_password_reset'  => AuthActions::class,
        'confirm_password_reset'  => AuthActions::class,
        'inspect_invite'          => AuthActions::class,
        'list_invites'            => AuthActions::class,
        'create_invite'           => AuthActions::class,
        'revoke_invite'           => AuthActions::class,
        'approve_user'            => AuthActions::class,
        'reject_user'             => AuthActions::class,
        'begin_2fa_setup'         => AuthActions::class,
        'confirm_2fa_setup'       => AuthActions::class,
        'disable_2fa'             => AuthActions::class,
        'regenerate_recovery_codes' => AuthActions::class,
        'list_sessions'           => AuthActions::class,
        'revoke_session'          => AuthActions::class,
        'revoke_other_sessions'   => AuthActions::class,
        'oidc_start'              => AuthActions::class,
        'oidc_complete'           => AuthActions::class,

        // Multi-User, Groups, Shares, Mounted Volumes, Tags & Audit (Phase 1)
        'get_current_user'        => UserActions::class,
        'get_user_preferences'    => UserActions::class,
        'save_user_preferences'   => UserActions::class,
        'create_account_export'   => UserActions::class,
        'list_account_exports'    => UserActions::class,
        'confirm_account_export_receipt' => UserActions::class,
        'delete_own_account'      => UserActions::class,
        'update_own_profile'      => UserActions::class,
        'upload_own_avatar'       => UserActions::class,
        'delete_own_avatar'       => UserActions::class,

        // Phase B: External Mounts, Chunked Uploads, Trash, File Versioning & Index
        'list_external_mounts'    => StorageActions::class,
        'create_external_mount'   => StorageActions::class,
        'delete_external_mount'   => StorageActions::class,
        'test_external_mount'     => StorageActions::class,
        'test_external_mount_config' => StorageActions::class,
        'gdrive_oauth_start'      => StorageActions::class,
        'gdrive_oauth_callback'   => StorageActions::class,
        'dropbox_oauth_start'     => StorageActions::class,
        'dropbox_oauth_callback'  => StorageActions::class,
        'onedrive_oauth_start'    => StorageActions::class,
        'onedrive_oauth_callback' => StorageActions::class,
        'start_cloud_archive_import' => StorageActions::class,
        'gpicker_oauth_start'     => StorageActions::class,
        'gpicker_oauth_callback'  => StorageActions::class,
        'gpicker_create_session'  => StorageActions::class,
        'gpicker_poll_session'    => StorageActions::class,
        'gpicker_import_selection' => StorageActions::class,
        'upload_chunk_init'       => StorageActions::class,
        'upload_chunk'            => StorageActions::class,
        'upload_chunk_complete'   => StorageActions::class,
        'list_trash'              => StorageActions::class,
        'restore_trash_item'      => StorageActions::class,
        'purge_trash_item'        => StorageActions::class,
        'empty_trash'             => StorageActions::class,
        'list_file_versions'      => StorageActions::class,
        'restore_file_version'    => StorageActions::class,
        'get_version_diff'        => StorageActions::class,
        'list_snapshots'          => StorageActions::class,
        'create_snapshot'         => StorageActions::class,
        'restore_snapshot'        => StorageActions::class,
        'delete_snapshot'         => StorageActions::class,
        'get_cas_stats'           => StorageActions::class,
        'gc_cas_blobs'            => StorageActions::class,
        'list_document_templates' => StorageActions::class,
        'create_from_template'    => StorageActions::class,
        'file_lock_status'        => StorageActions::class,
        'file_lock_acquire'       => StorageActions::class,
        'file_lock_release'       => StorageActions::class,
        'list_active_locks'       => StorageActions::class,
        'get_file_index_stats'    => StorageActions::class,
        'rebuild_file_index'      => StorageActions::class,
        'search_file_index'       => StorageActions::class,
        // Phase C: WebDAV App Passwords, Async Jobs & Instance Backups
        'list_app_passwords'      => StorageActions::class,
        'create_app_password'     => StorageActions::class,
        'revoke_app_password'     => StorageActions::class,
        'list_jobs'               => StorageActions::class,
        'enqueue_job'             => StorageActions::class,
        'run_next_job'            => StorageActions::class,
        'cancel_job'              => StorageActions::class,
        'list_instance_backups'   => StorageActions::class,
        'create_instance_backup'  => StorageActions::class,
        'delete_instance_backup'  => StorageActions::class,
        // Phase E (Lot 1): Universal AI Agent Gateway & Settings
        'ai_get_config'           => AiAgentActions::class,
        'ai_save_user_config'     => AiAgentActions::class,
        'ai_save_admin_policy'    => AiAgentActions::class,
        'ai_test_profile'         => AiAgentActions::class,
        'ai_chat'                 => AiAgentActions::class,
        'ai_count_tokens'         => AiAgentActions::class,
        'ai_get_quotas'           => AiAgentActions::class,
        'ai_reset_usage_ledger'   => AiAgentActions::class,
        'ai_get_history'          => AiAgentActions::class,
        'ai_save_history'         => AiAgentActions::class,
        // Phase H (Lot 2): Automations (« Workflow Studio »)
        'automation_list_rules'   => AutomationActions::class,
        'automation_list_runs'    => AutomationActions::class,
        'automation_save_rule'    => AutomationActions::class,
        'automation_toggle_rule'  => AutomationActions::class,
        'automation_delete_rule'  => AutomationActions::class,
        'automation_test_rule'    => AutomationActions::class,
        'get_mounted_volumes'     => UserActions::class,
        'list_users'              => UserActions::class,
        'create_user'             => UserActions::class,
        'update_user'             => UserActions::class,
        'delete_user'             => UserActions::class,
        'set_user_permissions'    => UserActions::class,
        'list_groups'             => UserActions::class,
        'create_group'            => UserActions::class,
        'set_group_members'       => UserActions::class,
        'set_group_permissions'   => UserActions::class,
        'delete_group'            => UserActions::class,
        'list_user_shares'        => UserActions::class,
        'create_user_share'       => UserActions::class,
        'revoke_user_share'       => UserActions::class,
        'list_share_links'        => UserActions::class,
        'create_share_link'       => UserActions::class,
        'revoke_share_link'       => UserActions::class,
        'access_share_link'            => UserActions::class,
        'delivery_get_gallery'         => UserActions::class,
        'delivery_toggle_favorite'     => UserActions::class,
        'delivery_set_rating'          => UserActions::class,
        'delivery_add_comment'         => UserActions::class,
        'delivery_submit_selection'    => UserActions::class,
        'delivery_get_proofing_summary'=> UserActions::class,
        'delivery_update_settings'     => UserActions::class,
        'list_tags'               => UserActions::class,
        'get_item_tags'           => UserActions::class,
        'set_item_tags'           => UserActions::class,
        'get_audit_logs'          => UserActions::class,

        // System, Telemetry & i18n
        'get_locales'             => SystemActions::class,
        'get_locale'              => SystemActions::class,
        'get_theme'               => SystemActions::class,
        'get_system_info'         => SystemActions::class,
        'clear_all_caches'        => SystemActions::class,
        'save_desktop_shortcuts'  => SystemActions::class,
        'get_desktop_shortcuts'   => SystemActions::class,
        'get_disabled_apps'       => SystemActions::class,
        'set_app_enabled'         => SystemActions::class,
        'get_wm_styles'           => SystemActions::class,
        'list_external_apps'          => SystemActions::class,
        'install_external_app_zip'    => SystemActions::class,
        'install_external_app_url'    => SystemActions::class,
        'check_external_app_updates'  => SystemActions::class,
        'approve_external_app_update' => SystemActions::class,
        'dismiss_external_app_update' => SystemActions::class,
        'save_external_app_override'  => SystemActions::class,
        'save_external_apps_policy'   => SystemActions::class,
        'uninstall_external_app'      => SystemActions::class,
        // Phase I (Lot 1): System Update & Deployment Watch (SuperAdmin Only)
        'get_system_update_status'    => SystemActions::class,
        'save_system_update_settings' => SystemActions::class,
        'dismiss_system_update'       => SystemActions::class,
        'apply_system_update'         => SystemActions::class,
        'rollback_system_update'      => SystemActions::class,
        // Phase J (Lot 1 & Lot 2): Cryptographic Policy, Zero-Knowledge E2EE Vault, Manifests & GPU TEE Attestation
        'crypto_get_policy'              => CryptoActions::class,
        'crypto_save_policy'             => CryptoActions::class,
        'crypto_trigger_rewrap'          => CryptoActions::class,
        'crypto_get_admin_overview'      => CryptoActions::class,
        'crypto_get_vault_bundle'        => CryptoActions::class,
        'crypto_register_vault'          => CryptoActions::class,
        'crypto_save_folder_key'         => CryptoActions::class,
        'crypto_update_migration_status' => CryptoActions::class,
        'crypto_list_user_public_keys'   => CryptoActions::class,
        'crypto_get_manifest'            => CryptoActions::class,
        'crypto_save_manifest'           => CryptoActions::class,
        'crypto_read_ate2_headers'       => CryptoActions::class,
        'crypto_list_tee_attestations'   => CryptoActions::class,
        'crypto_verify_tee_attestation'  => CryptoActions::class,
        'crypto_revoke_tee_attestation'  => CryptoActions::class,
        'csp_report'                     => HardeningActions::class,
        'hardening_get_overview'         => HardeningActions::class,
        'hardening_save_policy'          => HardeningActions::class,
        'hardening_test_kms'             => HardeningActions::class,
        'hardening_rotate_vault_key'     => HardeningActions::class,
        'hardening_verify_audit_chain'   => HardeningActions::class,
        'hardening_test_siem'            => HardeningActions::class,
        'hardening_clear_csp_violations' => HardeningActions::class,
        'webauthn_reg_begin'             => HardeningActions::class,
        'webauthn_reg_finish'            => HardeningActions::class,
        'webauthn_list_credentials'      => HardeningActions::class,
        'webauthn_revoke_credential'     => HardeningActions::class,
        'webauthn_auth_begin'            => HardeningActions::class,
        'webauthn_auth_finish'           => HardeningActions::class,
        'compliance_get_dashboard'       => HardeningActions::class,
        'compliance_export_dossier'      => HardeningActions::class,
        'compliance_generate_sbom'       => HardeningActions::class,
        // Phase I (Lot 2): Unified Package Manager (Admin Only)
        'pkg_get_overview'            => SystemActions::class,
        'pkg_list_catalog'            => SystemActions::class,
        'pkg_save_policy'             => SystemActions::class,
        'pkg_install_from_catalog'    => SystemActions::class,
        'pkg_install_theme_archive'   => SystemActions::class,
        'pkg_uninstall_theme'         => SystemActions::class,
        'pkg_batch_update'            => SystemActions::class,
        // Phase I (Lot 3): Automated Migrations, Maintenance Mode & Prod Health
        'get_maintenance_status'      => SystemActions::class,
        'get_prod_health'             => SystemActions::class,
        'set_maintenance_mode'        => SystemActions::class,
        'run_storage_migrations'      => SystemActions::class,
        'restore_instance_backup'     => SystemActions::class,
        'test_ops_notification'       => SystemActions::class,
        // Phase D (Fin): White-Label Branding
        'get_branding'                => SystemActions::class,
        'save_branding'               => SystemActions::class,
        'upload_branding_asset'       => SystemActions::class,
        'delete_branding_asset'       => SystemActions::class,
        'reset_branding'              => SystemActions::class,

        // Media & Search
        'search'                  => MediaActions::class,
        'search_media'            => MediaActions::class,
        'view_file'               => MediaActions::class,
        'raw_file'                => MediaActions::class,
        'download_archive'        => MediaActions::class,

        // File CRUD & Dotfiles
        'unlock_folder'           => FileActions::class,
        'lock_folder'             => FileActions::class,
        'update_dotfile'          => FileActions::class,
        'save_folder_settings'    => FileActions::class,
        'save_comment'            => FileActions::class,
        'save_text_file'          => FileActions::class,
        'save_file_content'       => FileActions::class,
        'edit_image'              => FileActions::class,
        'delete_item'             => FileActions::class,
        'delete_file'             => FileActions::class,
        'delete_folder'           => FileActions::class,
        'create_folder'           => FileActions::class,
        'extract_archive'         => FileActions::class,
        'upload_file'             => FileActions::class,
        'upload_media'            => FileActions::class,
        'move_item'               => FileActions::class,
        'rename_item'             => FileActions::class,
        'copy_item'               => FileActions::class
    ];

    /**
     * Returns whether an action requires CSRF validation (checks both Core + plugin-declared mutating actions).
     */
    public static function isMutatingAction(string $action, ?string $project_root = null): bool {
        if (in_array($action, self::MUTATING_ACTIONS, true)) {
            return true;
        }
        $root = $project_root ?: dirname(dirname(dirname(__DIR__)));
        $discovered = PluginDiscovery::getDiscoveredBackendActions($root);
        return in_array($action, $discovered['mutating_actions'] ?? [], true);
    }

    /**
     * Resolves a dynamically discovered plugin backend handler for an action.
     */
    public static function resolvePluginAction(string $action, ?string $project_root = null): ?array {
        $root = $project_root ?: dirname(dirname(dirname(__DIR__)));
        $discovered = PluginDiscovery::getDiscoveredBackendActions($root);
        return $discovered['actions'][$action] ?? null;
    }

    /**
     * Dispatch an incoming API action with O(1) Core & Plugin routing
     */
    public static function dispatch(
        string $action,
        array $raw_body,
        string $base_dir,
        array $ignore_list,
        array $media_types,
        string $gallery_title = 'Atelier by GallusTech',
        string $thumbnail_dir = '.thumbnails',
        string $project_root = ''
    ): ?array {
        $resolved_project_root = ($project_root !== '')
            ? rtrim(str_replace('\\', '/', $project_root), '/')
            : ConfigStore::resolveRoot($base_dir);

        // Immediately revoke disabled/deleted user sessions & sync role changes on every API request
        \Atelier\Kernel\Auth\AuthManager::revalidateActiveUser($resolved_project_root);

        // Phase I (Lot 3): Enforce lightweight Maintenance Mode temporary write lock (HTTP 503)
        if (\Atelier\Kernel\Ops\MaintenanceAndMigrationService::isActionBlockedByMaintenance($action, $resolved_project_root)) {
            $maint = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceStatus($resolved_project_root);
            return [
                'status' => 503,
                'data'   => [
                    'success'     => false,
                    'code'        => 'maintenance_mode',
                    'error'       => 'System is currently in maintenance mode (writes temporarily locked).',
                    'maintenance' => [
                        'active'     => true,
                        'message'    => (string)($maint['message'] ?? ''),
                        'expires_at' => $maint['expires_at'] ?? null
                    ]
                ]
            ];
        }

        $params = array_merge($_GET, $_POST, $raw_body);
        $context = [
            'project_root'  => $resolved_project_root,
            'base_dir'      => $base_dir,
            'media_dir'     => $base_dir,
            'ignore_list'   => $ignore_list,
            'media_types'   => $media_types,
            'gallery_title' => $gallery_title,
            'thumbnail_dir' => $thumbnail_dir,
            'raw_body'      => $raw_body
        ];

        // 1. Direct O(1) Core Kernel Lookup
        if (isset(self::ACTION_MAP[$action])) {
            $controller = self::ACTION_MAP[$action];
            $res = $controller::handle($action, $params, $context);
            if ($res !== null) {
                return $res;
            }
        }

        // 2. Dynamic Plugin Backend Lookup (declared in apps/<id>/manifest.json)
        $plugin_route = self::resolvePluginAction($action, $resolved_project_root);
        if ($plugin_route !== null) {
            if (!empty($plugin_route['file']) && file_exists($plugin_route['file'])) {
                require_once $plugin_route['file'];
            }
            $controller = $plugin_route['class'];
            if (class_exists($controller) && method_exists($controller, 'handle')) {
                $res = $controller::handle($action, $params, $context);
                if ($res !== null) {
                    return $res;
                }
            }
        }

        // 3. Core Dynamic Fallback Chain
        $controllers = [
            GalleryActions::class,
            AuthActions::class,
            SystemActions::class,
            MediaActions::class,
            FileActions::class
        ];

        foreach ($controllers as $controller) {
            $res = $controller::handle($action, $params, $context);
            if ($res !== null) {
                return $res;
            }
        }

        return null;
    }
}
