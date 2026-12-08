<?php
/**
 * Atelier by GallusTech / Atelier - 3-Tier Cascading Permissions Matrix Manager
 * Cascade order (for public gallery & global capabilities):
 *   1. Role matrix (`anonymous`, `guest`, `user`) stored in `storage/permissions.json`
 *   2. Group overrides (`groups.permissions_json`, where explicit `deny` beats `allow` across groups)
 *   3. User overrides (`users.permissions_json`, highest precedence: `allow` | `deny`)
 * Administrators (`admin`, `superadmin`, legacy admin) always have full access.
 * User homes (`users/<login>/...`) and shares remain strictly governed by ShareManager ACLs.
 */

namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;

class PermissionsManager {
    public const DEFAULT_PERMISSIONS = [
        'can_upload'            => false,
        'can_delete'            => false,
        'can_move'              => false,
        'can_comment'           => false,
        'can_create_folder'     => false,
        'can_download_archive'  => false,
        'can_download_item'     => false,
        'can_use_browser_proxy' => false,
        'can_use_ai_agent'      => false
    ];

    public const MATRIX_ROLES = ['anonymous', 'guest', 'user'];

    /**
     * Storage-unit scoped permission keys (in addition to global capabilities).
     */
    public const STORAGE_SCOPED_PERMISSIONS = [
        'can_upload',
        'can_delete',
        'can_move',
        'can_comment',
        'can_create_folder',
        'can_download_archive',
        'can_download_item'
    ];

    /**
     * Sanitizes a storage-unit scope key (`public`, `home`, `mounts`, `ext:<id>`, `share:<id>`).
     */
    public static function sanitizeScopeKey(string $raw): string {
        $k = strtolower(trim($raw));
        if (in_array($k, ['public', 'home', 'mounts'], true)) {
            return $k;
        }
        if (preg_match('/^(ext|share):([1-9][0-9]*)$/', $k, $m)) {
            return $m[1] . ':' . $m[2];
        }
        return '';
    }

    /**
     * Sanitizes per-storage-unit permission overrides map:
     *   [ 'public' => ['can_upload' => 'allow'], 'home' => [...], 'mounts' => [...], 'ext:3' => [...] ]
     */
    public static function sanitizeScopedOverrides($raw): array {
        if (is_string($raw)) {
            $decoded = @json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $source = (isset($raw['_scopes']) && is_array($raw['_scopes'])) ? $raw['_scopes'] : $raw;
        $clean = [];
        foreach ($source as $scopeRaw => $perms) {
            if (!is_string($scopeRaw) || !is_array($perms)) continue;
            $scopeKey = self::sanitizeScopeKey($scopeRaw);
            if ($scopeKey === '') continue;
            $cleanPerms = [];
            foreach (self::STORAGE_SCOPED_PERMISSIONS as $pk) {
                if (!array_key_exists($pk, $perms)) continue;
                $v = $perms[$pk];
                if ($v === true || $v === 'allow' || $v === '1' || $v === 1) {
                    $cleanPerms[$pk] = 'allow';
                } elseif ($v === false || $v === 'deny' || $v === '0' || $v === 0) {
                    $cleanPerms[$pk] = 'deny';
                }
            }
            if (!empty($cleanPerms)) {
                $clean[$scopeKey] = $cleanPerms;
            }
        }
        return $clean;
    }

    /**
     * Extracts `_scopes` from a stored `permissions_json` blob (backwards-compatible with flat JSON).
     */
    public static function decodeScopedOverrides($raw): array {
        if (is_string($raw)) {
            $decoded = @json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw) || !isset($raw['_scopes']) || !is_array($raw['_scopes'])) {
            return [];
        }
        return self::sanitizeScopedOverrides($raw['_scopes']);
    }

    /**
     * Encodes flat permission overrides + per-storage-unit `_scopes` into a single backwards-compatible JSON string.
     */
    public static function encodePermissionPayload(array $flatOverrides, array $scopedOverrides): string {
        $payload = self::sanitizeOverrides($flatOverrides);
        $cleanScopes = self::sanitizeScopedOverrides($scopedOverrides);
        if (!empty($cleanScopes)) {
            $payload['_scopes'] = $cleanScopes;
        }
        return json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * Get path to runtime permissions matrix JSON file (`storage/permissions.json` under resolved root)
     */
    public static function getPermissionsFilePath(string $base_dir): string {
        return ConfigStore::getStorageDir($base_dir) . '/permissions.json';
    }

    /**
     * Get default permissions matrix array (honoring config/security.php $default_guest_permissions)
     */
    public static function getDefaultPermissions(): array {
        global $default_guest_permissions;
        if (isset($default_guest_permissions) && is_array($default_guest_permissions)) {
            $filtered = [];
            foreach (self::DEFAULT_PERMISSIONS as $key => $fallback) {
                $filtered[$key] = isset($default_guest_permissions[$key])
                    ? (bool)$default_guest_permissions[$key]
                    : $fallback;
            }
            return $filtered;
        }
        return self::DEFAULT_PERMISSIONS;
    }

    /**
     * Sanitizes a boolean permission map against DEFAULT_PERMISSIONS keys.
     */
    private static function sanitizeBooleanMap(array $input, array $fallback): array {
        $out = $fallback;
        foreach (self::DEFAULT_PERMISSIONS as $key => $defaultVal) {
            if (array_key_exists($key, $input)) {
                $out[$key] = (bool)$input[$key];
            }
        }
        return $out;
    }

    /**
     * Sanitizes sparse user/group permission overrides (`allow` | `deny`; `inherit`/empty omitted).
     */
    public static function sanitizeOverrides($raw): array {
        if (is_string($raw)) {
            $decoded = @json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach (self::DEFAULT_PERMISSIONS as $key => $_) {
            if (!array_key_exists($key, $raw)) {
                continue;
            }
            $val = $raw[$key];
            if ($val === true || $val === 'allow' || $val === '1' || $val === 1) {
                $clean[$key] = 'allow';
            } elseif ($val === false || $val === 'deny' || $val === '0' || $val === 0) {
                $clean[$key] = 'deny';
            }
            // 'inherit', null, '' -> omitted so lower tier applies
        }
        return $clean;
    }

    public static function decodeOverrides($raw): array {
        return self::sanitizeOverrides($raw);
    }

    /**
     * Reads raw decoded storage/permissions.json (or legacy config/permissions.json).
     */
    private static function readRawConfig(string $base_dir): array {
        $root = ConfigStore::resolveRoot($base_dir);
        $candidates = [
            $root . '/storage/permissions.json',
            $root . '/config/permissions.json'
        ];
        foreach ($candidates as $file) {
            if (file_exists($file)) {
                $json = @file_get_contents($file);
                $decoded = json_decode((string)$json, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        return [];
    }

    /**
     * Loads the 3-role permission matrices (`anonymous`, `guest`, `user`).
     * Legacy flat files seamlessly hydrate `anonymous`, and `guest`/`user` inherit from `anonymous`
     * unless explicitly customized.
     */
    public static function loadRoleMatrices(string $base_dir): array {
        $defaults = self::getDefaultPermissions();
        $raw = self::readRawConfig($base_dir);

        $topLevel = self::sanitizeBooleanMap($raw, $defaults);
        $rawRoles = (isset($raw['roles']) && is_array($raw['roles'])) ? $raw['roles'] : [];

        $anonymous = isset($rawRoles['anonymous']) && is_array($rawRoles['anonymous'])
            ? self::sanitizeBooleanMap($rawRoles['anonymous'], $topLevel)
            : $topLevel;
        $guest = isset($rawRoles['guest']) && is_array($rawRoles['guest'])
            ? self::sanitizeBooleanMap($rawRoles['guest'], $anonymous)
            : $anonymous;
        $user = isset($rawRoles['user']) && is_array($rawRoles['user'])
            ? self::sanitizeBooleanMap($rawRoles['user'], $anonymous)
            : $anonymous;

        return [
            'anonymous' => $anonymous,
            'guest'     => $guest,
            'user'      => $user
        ];
    }

    /**
     * Backwards-compatible flat loader returning the anonymous/public guest matrix.
     */
    public static function loadPermissions(string $base_dir): array {
        $matrices = self::loadRoleMatrices($base_dir);
        return $matrices['anonymous'];
    }

    /**
     * Saves updated permissions matrix (supports both flat legacy payloads and v2 `roles` payloads).
     */
    public static function savePermissions(string $base_dir, array $permissions): bool {
        $file = self::getPermissionsFilePath($base_dir);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $existingRaw = self::readRawConfig($base_dir);
        $existingRoles = self::loadRoleMatrices($base_dir);

        if (isset($permissions['roles']) && is_array($permissions['roles'])) {
            $rolesIn = $permissions['roles'];
            $anon = isset($rolesIn['anonymous']) && is_array($rolesIn['anonymous'])
                ? self::sanitizeBooleanMap($rolesIn['anonymous'], $existingRoles['anonymous'])
                : $existingRoles['anonymous'];
            $guest = isset($rolesIn['guest']) && is_array($rolesIn['guest'])
                ? self::sanitizeBooleanMap($rolesIn['guest'], $existingRoles['guest'])
                : $existingRoles['guest'];
            $user = isset($rolesIn['user']) && is_array($rolesIn['user'])
                ? self::sanitizeBooleanMap($rolesIn['user'], $existingRoles['user'])
                : $existingRoles['user'];
        } else {
            // Flat legacy save: update anonymous (and propagate to guest/user only if they weren't separately configured)
            $anon = self::sanitizeBooleanMap($permissions, self::getDefaultPermissions());
            $hadExplicitRoles = isset($existingRaw['roles']) && is_array($existingRaw['roles']);
            $guest = $hadExplicitRoles ? $existingRoles['guest'] : $anon;
            $user = $hadExplicitRoles ? $existingRoles['user'] : $anon;
        }

        // Mirror anonymous keys at top level for 100% legacy compatibility
        $payloadArr = array_merge($anon, [
            'roles' => [
                'anonymous' => $anon,
                'guest'     => $guest,
                'user'      => $user
            ]
        ]);

        $payload = json_encode($payloadArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        return @file_put_contents($file, $payload, LOCK_EX) !== false;
    }

    /**
     * Resolves the effective permissions matrix for the given (or active) user via 3-tier cascade:
     *   Admin => all true
     *   Level 1: Role matrix (`anonymous` | `guest` | `user`)
     *   Level 2: Group overrides (explicit `deny` wins over `allow` across multiple groups)
     *   Level 3: User explicit overrides (`allow` | `deny`)
     */
    public static function resolveEffectivePermissions(string $base_dir, ?array $user = null, ?bool $isAdmin = null): array {
        if ($user === null && $isAdmin === null) {
            $user = AuthManager::getCurrentUser();
            $isAdmin = AuthManager::isAdminLoggedIn();
        } elseif ($isAdmin === null) {
            $isAdmin = is_array($user) && in_array($user['role'] ?? '', ['superadmin', 'admin'], true);
        }

        if ($isAdmin || (is_array($user) && in_array($user['role'] ?? '', ['superadmin', 'admin'], true))) {
            $all = [];
            foreach (self::DEFAULT_PERMISSIONS as $k => $_) {
                $all[$k] = true;
            }
            return $all;
        }

        $matrices = self::loadRoleMatrices($base_dir);
        if (!$user || empty($user['id'])) {
            return $matrices['anonymous'];
        }

        $role = strtolower((string)($user['role'] ?? 'user'));
        $effective = ($role === 'guest') ? $matrices['guest'] : $matrices['user'];

        $root = ConfigStore::resolveRoot($base_dir);
        $userId = (int)$user['id'];

        try {
            $store = AtelierStore::forRoot($root);

            // Level 2: Group overrides (deny beats allow if user belongs to multiple groups)
            $memberships = $store->select('group_members', ['user_id' => $userId]);
            if (!empty($memberships)) {
                $groupAgg = [];
                foreach ($memberships as $m) {
                    $gid = (int)($m['group_id'] ?? 0);
                    if ($gid <= 0) continue;
                    $grp = $store->selectOne('groups', ['id' => $gid]);
                    if (!$grp || empty($grp['permissions_json'])) continue;
                    $gOverrides = self::decodeOverrides($grp['permissions_json']);
                    foreach ($gOverrides as $k => $decision) {
                        if ($decision === 'deny') {
                            $groupAgg[$k] = 'deny';
                        } elseif ($decision === 'allow' && ($groupAgg[$k] ?? '') !== 'deny') {
                            $groupAgg[$k] = 'allow';
                        }
                    }
                }
                foreach ($groupAgg as $k => $decision) {
                    $effective[$k] = ($decision === 'allow');
                }
            }

            // Level 3: User explicit overrides (highest precedence — always read fresh from store for live enforcement)
            $userOverrides = [];
            $dbUser = $store->selectOne('users', ['id' => $userId]);
            if ($dbUser && !empty($dbUser['permissions_json'])) {
                $userOverrides = self::decodeOverrides($dbUser['permissions_json']);
            } elseif (isset($user['permission_overrides']) && is_array($user['permission_overrides'])) {
                $userOverrides = self::sanitizeOverrides($user['permission_overrides']);
            }
            foreach ($userOverrides as $k => $decision) {
                $effective[$k] = ($decision === 'allow');
            }
        } catch (\Throwable $e) {
            // Fall back safely to role matrix if store is unavailable
        }

        return $effective;
    }

    /**
     * Resolves an explicit scoped override (`allow` | `deny` | null) for the given user & storage unit scope(s).
     * Evaluates candidate scopes in order of specificity (e.g. `['ext:5', 'mounts']`),
     * and within each scope cascades Group overrides (deny beats allow) -> User override (highest precedence).
     */
    public static function resolveScopedOverride(string $base_dir, ?array $user, array $scopeChain, string $permission_key): ?string {
        if (!$user || empty($user['id']) || empty($scopeChain)) {
            return null;
        }
        $root = ConfigStore::resolveRoot($base_dir);
        $userId = (int)$user['id'];

        try {
            $store = AtelierStore::forRoot($root);
            $dbUser = $store->selectOne('users', ['id' => $userId]);
            $userScopes = ($dbUser && !empty($dbUser['permissions_json']))
                ? self::decodeScopedOverrides($dbUser['permissions_json'])
                : self::sanitizeScopedOverrides($user['scoped_permissions'] ?? []);

            $memberships = $store->select('group_members', ['user_id' => $userId]);
            $groupScopesList = [];
            foreach ($memberships as $m) {
                $gid = (int)($m['group_id'] ?? 0);
                if ($gid <= 0) continue;
                $grp = $store->selectOne('groups', ['id' => $gid]);
                if ($grp && !empty($grp['permissions_json'])) {
                    $gs = self::decodeScopedOverrides($grp['permissions_json']);
                    if (!empty($gs)) $groupScopesList[] = $gs;
                }
            }

            foreach ($scopeChain as $rawScope) {
                $scopeKey = self::sanitizeScopeKey((string)$rawScope);
                if ($scopeKey === '') continue;

                // User explicit override for this scope has highest precedence
                if (isset($userScopes[$scopeKey][$permission_key])) {
                    return $userScopes[$scopeKey][$permission_key];
                }

                // Group overrides for this scope (deny beats allow across groups)
                $grpDecision = null;
                foreach ($groupScopesList as $gs) {
                    $d = $gs[$scopeKey][$permission_key] ?? null;
                    if ($d === 'deny') {
                        $grpDecision = 'deny';
                        break;
                    } elseif ($d === 'allow') {
                        $grpDecision = 'allow';
                    }
                }
                if ($grpDecision !== null) {
                    return $grpDecision;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * Check if a given permission is granted to the current user (Admin always returns true).
     * When $target_rel_path is provided, honors storage-unit scoped overrides (`public`, `home`, `mounts`,
     * `ext:<id>`, `share:<id>`) alongside multi-user home ownership, user/group shares, and external mounts.
     */
    public static function hasPermission(string $permission_key, string $base_dir, ?string $target_rel_path = null): bool {
        if (AuthManager::isAdminLoggedIn()) {
            return true;
        }

        $curUser = AuthManager::getCurrentUser();

        if ($target_rel_path !== null) {
            // Security (AUD-2026-07): Fail closed on any raw traversal segment or control char
            if (strpos($target_rel_path, "\0") !== false || preg_match('/[\x00-\x1f\x7f]/', $target_rel_path)) {
                return false;
            }
            $norm = trim(str_replace('\\', '/', $target_rel_path), '/');
            if ($norm !== '') {
                foreach (explode('/', $norm) as $_seg) {
                    if ($_seg === '..') {
                        return false;
                    }
                }
            }

            // 1. External Cloud/NAS Mount (`ext://<mount_id>/...`)
            $extParsed = \Atelier\Kernel\Storage\ExternalMountManager::parseExternalPath($norm);
            if ($extParsed !== null) {
                $mountId = (int)($extParsed['mount_id'] ?? 0);
                $projectRoot = ConfigStore::resolveRoot($base_dir);
                $resolvedMount = ($mountId > 0)
                    ? \Atelier\Kernel\Storage\ExternalMountManager::resolveMountForCurrentUser($projectRoot, $mountId)
                    : null;
                if (!$resolvedMount) {
                    return false;
                }
                $scoped = self::resolveScopedOverride($base_dir, $curUser, ['ext:' . $mountId, 'mounts'], $permission_key);
                if ($scoped === 'deny') {
                    return false;
                }
                if (in_array($permission_key, ['can_download_item', 'can_download_archive'], true)) {
                    return true;
                }
                if ($scoped === 'allow') {
                    return true;
                }
                return !empty($resolvedMount['can_write']);
            }

            // 2. Personal Home Directory (`users/<self>/...`)
            $isOwnHome = false;
            if ($curUser && !empty($curUser['username'])) {
                $ownHome = trim(str_replace('\\', '/', (string)($curUser['home_dir'] ?? ('users/' . $curUser['username']))), '/');
                if ($ownHome !== '' && (strcasecmp($norm, $ownHome) === 0 || stripos($norm, $ownHome . '/') === 0)) {
                    $isOwnHome = true;
                }
            }
            if ($isOwnHome) {
                $homeScoped = self::resolveScopedOverride($base_dir, $curUser, ['home'], $permission_key);
                if ($homeScoped === 'deny') {
                    return false;
                }
                if ($homeScoped === 'allow') {
                    return true;
                }
                // Default owner rights on personal space remain full read/write
                if (in_array($permission_key, self::STORAGE_SCOPED_PERMISSIONS, true)) {
                    return true;
                }
            }

            // 3. Shared folders / other users' namespace (`users/<other>/...` or mounted `user_shares`)
            $is_users_ns = (strcasecmp($norm, 'users') === 0 || stripos($norm, 'users/') === 0);
            $share_perm = \Atelier\Kernel\Auth\ShareManager::resolveEffectivePathPermission($norm, $base_dir);
            $is_acl_governed = $is_users_ns || ($share_perm !== 'none');

            if ($is_acl_governed) {
                // Strict isolation: unshared private homes of other users ALWAYS deny
                if ($share_perm === 'none') {
                    return false;
                }
                $mountScopeChain = ['mounts'];
                if ($curUser && !empty($curUser['id'])) {
                    try {
                        $store = AtelierStore::forRoot(ConfigStore::resolveRoot($base_dir));
                        $gids = \Atelier\Kernel\Auth\UserManager::getUserGroupIds(ConfigStore::resolveRoot($base_dir), (int)$curUser['id']);
                        foreach ($store->select('user_shares') as $sh) {
                            $src = trim(str_replace('\\', '/', (string)($sh['source_path'] ?? '')), '/');
                            if ($src === '' || (strcasecmp($norm, $src) !== 0 && stripos($norm, $src . '/') !== 0)) continue;
                            $hit = ($sh['target_type'] === 'user' && (int)$sh['target_id'] === (int)$curUser['id'])
                                || ($sh['target_type'] === 'group' && in_array((int)$sh['target_id'], $gids, true));
                            if ($hit && !empty($sh['id'])) {
                                array_unshift($mountScopeChain, 'share:' . (int)$sh['id']);
                            }
                        }
                    } catch (\Throwable $e) {}
                }
                $specificShareScoped = (count($mountScopeChain) > 1)
                    ? self::resolveScopedOverride($base_dir, $curUser, array_slice($mountScopeChain, 0, -1), $permission_key)
                    : null;
                $globalMountScoped = self::resolveScopedOverride($base_dir, $curUser, ['mounts'], $permission_key);
                if ($specificShareScoped === 'deny' || ($specificShareScoped === null && $globalMountScoped === 'deny')) {
                    return false;
                }
                if ($specificShareScoped === 'allow') {
                    return true;
                }
                if ($permission_key === 'can_upload') {
                    return \Atelier\Kernel\Auth\ShareManager::canUploadPath($norm, $base_dir);
                }
                if (in_array($permission_key, ['can_delete', 'can_move', 'can_comment', 'can_create_folder'], true)) {
                    return \Atelier\Kernel\Auth\ShareManager::canWritePath($norm, $base_dir);
                }
                if (in_array($permission_key, ['can_download_item', 'can_download_archive'], true)) {
                    return \Atelier\Kernel\Auth\ShareManager::canReadPath($norm, $base_dir);
                }
            }

            // 4. Public Space (`storage/media` — empty path or public folder)
            if (!$is_acl_governed && !$isOwnHome && in_array($permission_key, self::STORAGE_SCOPED_PERMISSIONS, true)) {
                $pubScoped = self::resolveScopedOverride($base_dir, $curUser, ['public'], $permission_key);
                if ($pubScoped !== null) {
                    return $pubScoped === 'allow';
                }
            }
        }

        $effective = self::resolveEffectivePermissions($base_dir);
        return !empty($effective[$permission_key]);
    }
}
