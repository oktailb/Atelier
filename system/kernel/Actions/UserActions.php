<?php
/**
 * Atelier by GallusTech - Multi-User, Group, Shares, Mounted Volumes, Tags & Audit API Controller
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\ShareManager;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Security\RateLimiter;

class UserActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        // 1. Current Identity, Preferences, Isolated Desktop & Mounted Volumes
        if ($action === 'get_current_user') {
            $user = AuthManager::getCurrentUser();
            $isAdmin = AuthManager::isAdminLoggedIn();
            $store = AtelierStore::forRoot($project_root);
            return ['status' => 200, 'data' => [
                'success'         => true,
                'user'            => $user,
                'is_admin'        => $isAdmin,
                'is_logged_in'    => AuthManager::isLoggedIn(),
                'store_driver'    => $store->getDriverName(),
                'quota'                 => $user ? UserManager::getUserQuotaInfo($project_root, $base_dir, $user) : null,
                'preferences'           => $user ? UserManager::getUserPreferences($project_root, (int)$user['id']) : [],
                'desktop_config'        => UserManager::getEffectiveDesktopConfig($project_root, $user, $isAdmin),
                'effective_permissions' => \Atelier\Kernel\FS\PermissionsManager::resolveEffectivePermissions($project_root, $user, $isAdmin),
                'mounted_volumes'       => ShareManager::getMountedVolumesForCurrentUser($base_dir),
                'csrf_token'            => get_csrf_token()
            ]];
        }

        if ($action === 'get_user_preferences') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            return ['status' => 200, 'data' => [
                'success'     => true,
                'preferences' => UserManager::getUserPreferences($project_root, (int)$user['id'])
            ]];
        }

        if ($action === 'save_user_preferences') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $patch = $in['preferences'] ?? $in;
            if (is_string($patch)) {
                $patch = @json_decode($patch, true) ?: [];
            }
            $res = UserManager::saveUserPreferences($project_root, (int)$user['id'], is_array($patch) ? $patch : []);
            return ['status' => $res['status'], 'data' => $res];
        }

        // 1b. Self-Service Data Export (Signed ZIP) & Account Deletion
        if ($action === 'create_account_export') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $ttlHours = (int)($in['ttl_hours'] ?? \Atelier\Kernel\Auth\AccountExportService::DEFAULT_TTL_HOURS);
            $res = \Atelier\Kernel\Auth\AccountExportService::createExport($project_root, $base_dir, $user, $ttlHours, false);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'list_account_exports') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'exports' => \Atelier\Kernel\Auth\AccountExportService::listUserExports($project_root, (int)$user['id'])
            ]];
        }

        if ($action === 'confirm_account_export_receipt') {
            $token = isset($in['token']) ? trim((string)$in['token']) : null;
            $exportId = isset($in['export_id']) ? (int)$in['export_id'] : null;
            $discard = !empty($in['discard_without_download']);
            $user = AuthManager::getCurrentUser();
            if (($token === null || $token === '') && !$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = \Atelier\Kernel\Auth\AccountExportService::confirmReceipt(
                $project_root,
                $token,
                $exportId,
                $user ? (int)$user['id'] : null,
                $discard
            );
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'delete_own_account') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = \Atelier\Kernel\Auth\AccountExportService::deleteSelfAccount($project_root, $base_dir, $user, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        // 1c. Self-Service Profile Edition (display_name, email — NEVER username/role/permissions) & Secure Avatar
        if ($action === 'update_own_profile') {
            $user = AuthManager::getCurrentUser();
            if (!$user) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = UserManager::updateOwnProfile($project_root, (int)$user['id'], $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'upload_own_avatar') {
            $cur = AuthManager::getCurrentUser();
            $isAdmin = AuthManager::isAdminLoggedIn();
            if (!$cur && !$isAdmin) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $targetUid = (isset($in['user_id']) && (int)$in['user_id'] > 0 && $isAdmin)
                ? (int)$in['user_id']
                : ($cur ? (int)$cur['id'] : 0);
            if ($targetUid <= 0) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Target user required.']];
            }
            if ($cur && $targetUid !== (int)$cur['id'] && !$isAdmin) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!AuthManager::canManageTargetUser($project_root, $targetUid)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }

            $binary = '';
            if (!empty($_FILES['avatar']['tmp_name']) && is_uploaded_file($_FILES['avatar']['tmp_name'])) {
                $binary = (string)@file_get_contents($_FILES['avatar']['tmp_name']);
            } elseif (!empty($in['avatar_data']) && is_string($in['avatar_data'])) {
                $rawB64 = trim($in['avatar_data']);
                if (preg_match('/^data:image\/(?:png|jpeg|jpg|webp);base64,(.+)$/i', $rawB64, $m)) {
                    $rawB64 = $m[1];
                }
                $decoded = base64_decode($rawB64, true);
                if (is_string($decoded)) {
                    $binary = $decoded;
                }
            }
            $res = UserManager::saveUserAvatar($project_root, $targetUid, $binary);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'delete_own_avatar') {
            $cur = AuthManager::getCurrentUser();
            $isAdmin = AuthManager::isAdminLoggedIn();
            if (!$cur && !$isAdmin) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $targetUid = (isset($in['user_id']) && (int)$in['user_id'] > 0 && $isAdmin)
                ? (int)$in['user_id']
                : ($cur ? (int)$cur['id'] : 0);
            if ($targetUid <= 0) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Target user required.']];
            }
            if ($cur && $targetUid !== (int)$cur['id'] && !$isAdmin) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            if (!AuthManager::canManageTargetUser($project_root, $targetUid)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = UserManager::deleteUserAvatar($project_root, $targetUid);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'get_mounted_volumes') {
            return ['status' => 200, 'data' => [
                'success' => true,
                'volumes' => ShareManager::getMountedVolumesForCurrentUser($base_dir)
            ]];
        }

        // 2. Users Management
        if ($action === 'list_users') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $all = UserManager::listUsers($project_root);
            if (!AuthManager::isAdminLoggedIn()) {
                // Non-admin users only see minimal directory entries to select share recipients
                $directory = [];
                foreach ($all as $u) {
                    if (empty($u['is_active'])) continue;
                    $directory[] = [
                        'id'           => $u['id'],
                        'username'     => $u['username'],
                        'display_name' => $u['display_name'],
                        'avatar_url'   => $u['avatar_url'] ?? null
                    ];
                }
                return ['status' => 200, 'data' => ['success' => true, 'users' => $directory]];
            }
            return ['status' => 200, 'data' => ['success' => true, 'users' => $all]];
        }

        if ($action === 'create_user') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $reqRole = strtolower(trim((string)($in['role'] ?? 'user')));
            if ($reqRole === 'superadmin' && !AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Only a superadmin may create a superadmin account.']];
            }
            $res = UserManager::createUser($project_root, $base_dir, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'update_user') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $uid = (int)($in['user_id'] ?? $in['id'] ?? 0);
            $targetUser = UserManager::findById($project_root, $uid);
            $reqRole = isset($in['role']) ? strtolower(trim((string)$in['role'])) : '';
            if (!AuthManager::isSuperAdminLoggedIn() && (($targetUser && strtolower((string)($targetUser['role'] ?? '')) === 'superadmin') || $reqRole === 'superadmin')) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Only a superadmin may modify or assign the superadmin role.']];
            }
            $res = UserManager::updateUser($project_root, $uid, $in, $base_dir);
            if (!empty($res['success']) && !empty($res['user']['is_active']) && !empty($res['user']['username'])) {
                UserManager::ensureUserHomeDir(
                    $base_dir,
                    (string)$res['user']['username'],
                    (string)($res['user']['display_name'] ?? '')
                );
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'delete_user') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $uid = (int)($in['user_id'] ?? $in['id'] ?? 0);
            $targetUser = UserManager::findById($project_root, $uid);
            if (!AuthManager::isSuperAdminLoggedIn() && $targetUser && strtolower((string)($targetUser['role'] ?? '')) === 'superadmin') {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Only a superadmin may delete a superadmin account.']];
            }
            $cur = AuthManager::getCurrentUser();
            if ($cur && (int)$cur['id'] === $uid) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Cannot delete your own active account.']];
            }
            $res = UserManager::deleteUser($project_root, $uid);
            return ['status' => $res['status'], 'data' => $res];
        }

        // 3. Groups Management
        if ($action === 'list_groups') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $groups = UserManager::listGroups($project_root);
            if (!AuthManager::isAdminLoggedIn()) {
                // Security (AUD-2026-33): Strip internal membership & RBAC overrides for non-admin share pickers
                $groups = array_map(static function (array $g): array {
                    return [
                        'id'           => (int)($g['id'] ?? 0),
                        'name'         => (string)($g['name'] ?? ''),
                        'display_name' => (string)($g['display_name'] ?? ($g['name'] ?? ''))
                    ];
                }, $groups);
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'groups'  => $groups
            ]];
        }

        if ($action === 'create_group') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = UserManager::createGroup($project_root, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'set_group_members') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $gid = (int)($in['group_id'] ?? $in['id'] ?? 0);
            $memberIds = $in['member_ids'] ?? $in['user_ids'] ?? [];
            if (is_string($memberIds)) {
                $memberIds = json_decode($memberIds, true) ?: [];
            }
            $res = UserManager::setGroupMembers($project_root, $gid, is_array($memberIds) ? $memberIds : []);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'delete_group') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $gid = (int)($in['group_id'] ?? $in['id'] ?? 0);
            $res = UserManager::deleteGroup($project_root, $gid);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'set_group_permissions') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $gid = (int)($in['group_id'] ?? $in['id'] ?? 0);
            $overrides = $in['permission_overrides'] ?? $in['permissions'] ?? [];
            $scoped = array_key_exists('scoped_permissions', $in) ? $in['scoped_permissions'] : null;
            $res = UserManager::setGroupPermissions($project_root, $gid, $overrides, $scoped);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'set_user_permissions') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $uid = (int)($in['user_id'] ?? $in['id'] ?? 0);
            if (!AuthManager::canManageTargetUser($project_root, $uid)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Only a superadmin may modify permissions of a superadmin account.']];
            }
            $overrides = $in['permission_overrides'] ?? $in['permissions'] ?? [];
            $scoped = array_key_exists('scoped_permissions', $in) ? $in['scoped_permissions'] : null;
            $res = UserManager::setUserPermissions($project_root, $uid, $overrides, $scoped);
            return ['status' => $res['status'], 'data' => $res];
        }

        // 4. User-to-User & Group Folder Shares (Mounted Volumes)
        if ($action === 'list_user_shares') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $all = !empty($in['all']) && AuthManager::isAdminLoggedIn();
            return ['status' => 200, 'data' => [
                'success' => true,
                'shares'  => ShareManager::listUserShares($project_root, $all)
            ]];
        }

        if ($action === 'create_user_share') {
            $res = ShareManager::createUserShare($project_root, $base_dir, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'revoke_user_share') {
            $sid = (int)($in['share_id'] ?? $in['id'] ?? 0);
            $res = ShareManager::revokeUserShare($project_root, $sid);
            return ['status' => $res['status'], 'data' => $res];
        }

        // 5. Signed External Share Links
        if ($action === 'list_share_links') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'links'   => ShareManager::listShareLinks($project_root)
            ]];
        }

        if ($action === 'create_share_link') {
            $res = ShareManager::createShareLink($project_root, $base_dir, $in);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'revoke_share_link') {
            $lid = (int)($in['link_id'] ?? $in['id'] ?? 0);
            $res = ShareManager::revokeShareLink($project_root, $lid);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'access_share_link') {
            $token = preg_replace('/[^a-fA-F0-9]/', '', trim((string)($in['token'] ?? '')));
            $password = (string)($in['password'] ?? '');
            $rlKey = 'share_link_' . md5((string)$token) . '_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($rlKey, 10, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            $res = ShareManager::accessShareLink($project_root, (string)$token, $password);
            if (empty($res['success']) && ($res['status'] ?? 0) === 401) {
                RateLimiter::increment($rlKey);
            } elseif (!empty($res['success'])) {
                RateLimiter::reset($rlKey);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        // 5b. Phase D: Client Delivery Gallery & Proofing API
        if ($action === 'delivery_get_gallery') {
            $token = preg_replace('/[^a-fA-F0-9]/', '', trim((string)($in['token'] ?? '')));
            $resolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($project_root, (string)$token);
            if (empty($resolved['ok'])) {
                return ['status' => (int)$resolved['status'], 'data' => ['success' => false, 'error' => (string)$resolved['error']]];
            }
            $link = $resolved['link'];
            if (!\Atelier\Kernel\Media\DeliveryGalleryService::isUnlockedForSession($link)) {
                return ['status' => 401, 'data' => [
                    'success'           => false,
                    'requires_password' => true,
                    'label'             => '',
                    'error'             => 'Password required.'
                ]];
            }
            $ignore = is_array($context) && is_array($context['ignore_list'] ?? null) ? $context['ignore_list'] : [];
            $items = \Atelier\Kernel\Media\DeliveryGalleryService::listGalleryItems($project_root, $base_dir, $link, $ignore);
            $keyringDec = null;
            if (!empty($link['e2ee_keyring'])) {
                $tmpKr = is_string($link['e2ee_keyring']) ? @json_decode($link['e2ee_keyring'], true) : $link['e2ee_keyring'];
                if (is_array($tmpKr) && !empty($tmpKr['iv_b64']) && !empty($tmpKr['ct_b64'])) {
                    $keyringDec = $tmpKr;
                }
            }
            $hasEncryptedItems = false;
            foreach ($items as $_it) {
                if (!empty($_it['is_encrypted'])) {
                    $hasEncryptedItems = true;
                    break;
                }
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'gallery' => [
                    'id'                 => (int)$link['id'],
                    'label'              => (string)($link['label'] ?? ''),
                    'mode'               => (string)($link['mode'] ?? 'gallery'),
                    'delivery_layout'    => (string)($link['delivery_layout'] ?? 'mosaic'),
                    'allow_proofing'     => !isset($link['allow_proofing']) || !empty($link['allow_proofing']),
                    'allow_hd_download'  => !isset($link['allow_hd_download']) || !empty($link['allow_hd_download']),
                    'allow_zip'          => !isset($link['allow_zip']) || !empty($link['allow_zip']),
                    'proofing_locked'    => !empty($link['proofing_locked']),
                    'watermark_text'     => $keyringDec !== null ? '' : (string)($link['watermark_text'] ?? ''),
                    'watermark_opacity'  => (int)($link['watermark_opacity'] ?? 35),
                    'watermark_position' => (string)($link['watermark_position'] ?? 'diagonal'),
                    'client_message'     => (string)($link['client_message'] ?? ''),
                    'max_downloads'      => !empty($link['max_downloads']) ? (int)$link['max_downloads'] : null,
                    'download_count'     => (int)($link['download_count'] ?? 0),
                    'is_e2ee_share'      => ($keyringDec !== null),
                    'e2ee_keyring'       => $keyringDec,
                    'has_unkeyed_e2ee'   => ($keyringDec === null && $hasEncryptedItems)
                ],
                'items'   => $items
            ]];
        }

        if ($action === 'delivery_toggle_favorite' || $action === 'delivery_set_rating') {
            $token = (string)preg_replace('/[^a-fA-F0-9]/', '', trim((string)($in['token'] ?? '')));
            $resolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($project_root, $token);
            if (empty($resolved['ok'])) {
                return ['status' => (int)$resolved['status'], 'data' => ['success' => false, 'error' => (string)$resolved['error']]];
            }
            $link = $resolved['link'];
            if (!\Atelier\Kernel\Media\DeliveryGalleryService::isUnlockedForSession($link)) {
                return ['status' => 401, 'data' => ['success' => false, 'requires_password' => true, 'error' => 'Password required.']];
            }
            $rlKey = 'delivery_pf_' . md5((string)$link['token'] . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 180, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);
            $itemRel = (string)($in['item'] ?? $in['rel_item'] ?? '');
            $clientName = (string)($in['client_name'] ?? '');
            $isFav = $action === 'delivery_toggle_favorite'
                ? (array_key_exists('is_favorite', $in) ? !empty($in['is_favorite']) : null)
                : null;
            $rating = $action === 'delivery_set_rating' ? (int)($in['rating'] ?? 0) : null;
            $res = \Atelier\Kernel\Media\DeliveryGalleryService::updateItemProofingState(
                $project_root,
                $base_dir,
                $link,
                $itemRel,
                $isFav,
                $rating,
                $clientName,
                $action === 'delivery_toggle_favorite'
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delivery_add_comment') {
            $token = (string)preg_replace('/[^a-fA-F0-9]/', '', trim((string)($in['token'] ?? '')));
            $resolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($project_root, $token);
            if (empty($resolved['ok'])) {
                return ['status' => (int)$resolved['status'], 'data' => ['success' => false, 'error' => (string)$resolved['error']]];
            }
            $link = $resolved['link'];
            if (!\Atelier\Kernel\Media\DeliveryGalleryService::isUnlockedForSession($link)) {
                return ['status' => 401, 'data' => ['success' => false, 'requires_password' => true, 'error' => 'Password required.']];
            }
            $rlKey = 'delivery_cmt_' . md5((string)$link['token'] . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 40, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);
            $res = \Atelier\Kernel\Media\DeliveryGalleryService::addItemComment(
                $project_root,
                $base_dir,
                $link,
                (string)($in['item'] ?? $in['rel_item'] ?? ''),
                (string)($in['comment'] ?? ''),
                (string)($in['client_name'] ?? '')
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delivery_submit_selection') {
            $token = (string)preg_replace('/[^a-fA-F0-9]/', '', trim((string)($in['token'] ?? '')));
            $resolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($project_root, $token);
            if (empty($resolved['ok'])) {
                return ['status' => (int)$resolved['status'], 'data' => ['success' => false, 'error' => (string)$resolved['error']]];
            }
            $link = $resolved['link'];
            if (!\Atelier\Kernel\Media\DeliveryGalleryService::isUnlockedForSession($link)) {
                return ['status' => 401, 'data' => ['success' => false, 'requires_password' => true, 'error' => 'Password required.']];
            }
            $rlKey = 'delivery_sub_' . md5((string)$link['token'] . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 10, 600)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);
            $res = \Atelier\Kernel\Media\DeliveryGalleryService::submitSelection(
                $project_root,
                $link,
                (string)($in['client_name'] ?? ''),
                (string)($in['note'] ?? ''),
                !empty($in['lock_selection'])
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'delivery_get_proofing_summary') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $linkId = (int)($in['link_id'] ?? $in['id'] ?? 0);
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($project_root);
            $link = $store->selectOne('share_links', ['id' => $linkId]);
            if (!$link) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => 'Share link not found.']];
            }
            $curUser = AuthManager::getCurrentUser();
            if (!AuthManager::isAdminLoggedIn() && (!$curUser || (int)$link['owner_user_id'] !== (int)$curUser['id'])) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = \Atelier\Kernel\Media\DeliveryGalleryService::getProofingSummary($project_root, $link);
            return ['status' => 200, 'data' => $res];
        }

        if ($action === 'delivery_update_settings') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $linkId = (int)($in['link_id'] ?? $in['id'] ?? 0);
            $res = \Atelier\Kernel\Media\DeliveryGalleryService::updateDeliverySettings($project_root, $linkId, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // 6. Future-Proof Tagging, Classification & Crypto Metadata Endpoints
        if ($action === 'list_tags') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $ns = isset($in['namespace']) ? (string)$in['namespace'] : null;
            $tags = ShareManager::listTags($project_root, $ns);
            if (!AuthManager::isAdminLoggedIn()) {
                $cur = AuthManager::getCurrentUser();
                $curId = $cur ? (int)$cur['id'] : 0;
                $tags = array_values(array_filter($tags, function ($t) use ($curId) {
                    return empty($t['owner_user_id']) || (int)$t['owner_user_id'] === $curId;
                }));
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'tags'    => $tags
            ]];
        }

        if ($action === 'get_item_tags') {
            $rel = ShareManager::normalizeRelPath((string)($in['path'] ?? ''));
            if ($rel === '') {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Path required.']];
            }
            // Enforce strict read ACL / dotfile visibility (anti-IDOR)
            $canRead = AuthManager::isAdminLoggedIn() || ShareManager::canReadPath($rel, $base_dir);
            if (!$canRead) {
                $resolved = \Atelier\Kernel\Security\PathValidator::canonicalize($rel, $base_dir, true, true);
                if ($resolved !== null) {
                    $checkDir = is_dir($resolved) ? $resolved : dirname($resolved);
                    $canRead = \Atelier\Kernel\FS\DotfileManager::isDirAccessible($checkDir, $base_dir);
                }
            }
            if (!$canRead) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            return ['status' => 200, 'data' => [
                'success'  => true,
                'tags'     => ShareManager::getItemTags($project_root, $rel),
                'metadata' => ShareManager::getItemMetadata($project_root, $rel)
            ]];
        }

        if ($action === 'set_item_tags') {
            $rel = ShareManager::normalizeRelPath((string)($in['path'] ?? ''));
            if ($rel === '' || !ShareManager::canWritePath($rel, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $tags = $in['tags'] ?? [];
            if (is_string($tags)) {
                $tags = json_decode($tags, true) ?: array_map('trim', explode(',', $tags));
            }
            $extractTagNames = function (array $rows): array {
                $out = [];
                foreach ($rows as $row) {
                    if (is_array($row)) {
                        $n = trim((string)($row['name'] ?? $row['slug'] ?? ''));
                        if ($n !== '') $out[] = $n;
                    } elseif (is_string($row) && trim($row) !== '') {
                        $out[] = trim($row);
                    }
                }
                return array_values(array_unique($out));
            };
            $prevTagNames = $extractTagNames(ShareManager::getItemTags($project_root, $rel));
            $savedTags = ShareManager::setItemTags($project_root, $rel, is_array($tags) ? $tags : []);
            \Atelier\Kernel\FS\FileIndexManager::updateTagsText($project_root, $rel, $savedTags);
            $addedTags = array_values(array_diff($extractTagNames($savedTags), $prevTagNames));
            if (!empty($addedTags)) {
                try {
                    \Atelier\Kernel\Automation\AutomationEngine::dispatchEvent($project_root, $base_dir, 'on_tag_added', [
                        'path' => $rel,
                        'tags' => $addedTags
                    ], 0);
                } catch (\Throwable $e) {}
            }
            if (isset($in['classification']) || isset($in['is_encrypted']) || isset($in['crypto_algo'])) {
                ShareManager::setItemMetadata($project_root, $rel, $in);
            }
            return ['status' => 200, 'data' => [
                'success'  => true,
                'tags'     => $savedTags,
                'metadata' => ShareManager::getItemMetadata($project_root, $rel)
            ]];
        }

        // 7. Audit Log (Admin only)
        if ($action === 'get_audit_logs') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $limit = (int)($in['limit'] ?? 50);
            return ['status' => 200, 'data' => [
                'success' => true,
                'logs'    => AuditLogger::recent($project_root, $limit)
            ]];
        }

        return null;
    }
}
