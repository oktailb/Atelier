<?php
/**
 * Atelier by GallusTech - Cryptographic Policy & E2EE Vault API Actions (Phase J, Lot 1)
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\CryptoPolicyService;

class CryptoActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;

        if ($action === 'crypto_get_policy') {
            return [
                'status' => 200,
                'data'   => [
                    'success' => true,
                    'policy'  => CryptoPolicyService::getPublicPolicy($project_root)
                ]
            ];
        }

        if ($action === 'crypto_save_policy') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $input = is_array($raw_body['policy'] ?? null) ? $raw_body['policy'] : $raw_body;
            $res = CryptoPolicyService::savePolicy($project_root, $base_dir, $input);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_trigger_rewrap') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = CryptoPolicyService::triggerSuiteRewrap($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_get_admin_overview') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = CryptoPolicyService::getAdminOverview($project_root, $base_dir);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // User-scoped Zero-Knowledge vault endpoints (support both multi-user accounts and legacy Admin)
        $userId = CryptoPolicyService::resolveVaultActorId($project_root);

        if ($action === 'crypto_get_vault_bundle') {
            if ($userId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'code' => 'vault_auth_required', 'error' => 'Authenticated account required.']];
            }
            $res = CryptoPolicyService::getUserVaultBundle($project_root, $userId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_register_vault') {
            if ($userId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'code' => 'vault_auth_required', 'error' => 'Authenticated account required.']];
            }
            $input = is_array($raw_body['vault'] ?? null) ? $raw_body['vault'] : $raw_body;
            $res = CryptoPolicyService::registerUserVaultIdentity($project_root, $userId, $input);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_save_folder_key') {
            if ($userId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'code' => 'vault_auth_required', 'error' => 'Authenticated account required.']];
            }
            $res = CryptoPolicyService::saveWrappedFolderKey($project_root, $userId, $raw_body);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_update_migration_status') {
            if ($userId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'code' => 'vault_auth_required', 'error' => 'Authenticated account required.']];
            }
            $res = CryptoPolicyService::updateUserMigrationStatus($project_root, $userId, $raw_body);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'crypto_list_user_public_keys') {
            if ($userId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'code' => 'vault_auth_required', 'error' => 'Authenticated account required.']];
            }
            $res = CryptoPolicyService::listUserPublicKeys($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
