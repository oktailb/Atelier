<?php
/**
 * Atelier by GallusTech - Multi-User & Group Management Service
 * Manages users, groups, group memberships, Argon2id/BCRYPT password hashing,
 * isolated personal home directories (`users/<username>`), and quotas.
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\FS\CacheManager;
use Atelier\Kernel\Security\PathValidator;

class UserManager {

    public const VALID_ROLES = ['superadmin', 'admin', 'user', 'guest'];
    public const DEFAULT_HOME_SUBDIRS = ['Documents', 'Music', 'Pictures', 'Videos'];
    // SEC-2026-L04: Constant-cost dummy hashes used when username does not exist to mitigate timing enumeration
    private const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHRzb21lc2FsdA$RdescudvJCsgt3ub+b+dWRWJTmaaJObG';
    private const DUMMY_BCRYPT_HASH   = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public static function hashPassword(string $password): string {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algo);
    }

    public static function sanitizeUsername(string $raw): string {
        $slug = strtolower(trim($raw));
        $slug = preg_replace('/[^a-z0-9._-]/', '', $slug);
        $slug = trim((string)$slug, '.-_');
        return (string)$slug;
    }

    public static function sanitizeUserForOutput(?array $user): ?array {
        if (!$user) return null;
        $hasConfirmed2fa = !empty($user['totp_secret']) && !empty($user['totp_confirmed_at']);
        $prefs = [];
        if (!empty($user['preferences_json']) && is_string($user['preferences_json'])) {
            $dec = @json_decode($user['preferences_json'], true);
            if (is_array($dec)) $prefs = $dec;
        }
        $avatarFile = !empty($prefs['avatar_file']) ? basename((string)$prefs['avatar_file']) : '';
        $avatarVer = (int)($prefs['avatar_v'] ?? 0);
        $uid = (int)$user['id'];
        $avatarUrl = ($avatarFile !== '' && $uid > 0)
            ? ('system/endpoints/avatar.php?u=' . $uid . ($avatarVer > 0 ? '&v=' . $avatarVer : ''))
            : null;
        return [
            'id'                => $uid,
            'username'          => (string)$user['username'],
            'display_name'      => (string)($user['display_name'] ?? $user['username']),
            'email'             => (string)($user['email'] ?? ''),
            'email_verified'    => !empty($user['email_verified_at']),
            'email_verified_at' => isset($user['email_verified_at']) ? (int)$user['email_verified_at'] : null,
            'approval_status'   => (string)($user['approval_status'] ?? 'approved'),
            'role'              => (string)($user['role'] ?? 'user'),
            'home_dir'          => (string)($user['home_dir'] ?? ('users/' . $user['username'])),
            'quota_bytes'       => (int)($user['quota_bytes'] ?? 0),
            'is_active'         => !empty($user['is_active']),
            'avatar_url'        => $avatarUrl,
            'has_2fa'              => $hasConfirmed2fa,
            'totp_pending'         => !empty($user['totp_secret']) && empty($user['totp_confirmed_at']),
            'has_e2ee_key'         => !empty($user['public_key']),
            'permission_overrides' => \Atelier\Kernel\FS\PermissionsManager::decodeOverrides($user['permissions_json'] ?? null),
            'scoped_permissions'   => \Atelier\Kernel\FS\PermissionsManager::decodeScopedOverrides($user['permissions_json'] ?? null),
            'created_at'           => (int)($user['created_at'] ?? 0),
            'last_login_at'        => isset($user['last_login_at']) ? (int)$user['last_login_at'] : null
        ];
    }

    /**
     * Ensures dedicated `storage/users/` root and `storage/users/<username>/` home directory
     * exist (cleanly separated from public `storage/media/`), are private by default, and
     * contain starter organization folders (Documents, Music, Pictures, Videos) on first init.
     */
    public static function ensureUserHomeDir(string $mediaDir, string $username, string $displayName = ''): string {
        $cleanUsername = self::sanitizeUsername($username);
        if ($cleanUsername === '') {
            $cleanUsername = preg_replace('/[^a-z0-9._-]/', '', strtolower(trim($username)));
        }
        $relHome = 'users/' . $cleanUsername;
        $realBase = rtrim(str_replace('\\', '/', $mediaDir), '/');
        if ($realBase === '' || $cleanUsername === '') {
            return $relHome;
        }

        $usersRoot = PathValidator::getUsersRoot($realBase);
        if (!is_dir($usersRoot)) {
            @mkdir($usersRoot, 0755, true);
        }
        if (!file_exists($usersRoot . '/.htaccess')) {
            @file_put_contents($usersRoot . '/.htaccess', "Deny from all\n", LOCK_EX);
        }
        if (!file_exists($usersRoot . '/.private')) {
            @file_put_contents($usersRoot . '/.private', "1\n", LOCK_EX);
        }
        if (!file_exists($usersRoot . '/.title')) {
            @file_put_contents($usersRoot . '/.title', "Users\n", LOCK_EX);
        }

        $homeAbs = $usersRoot . '/' . $cleanUsername;
        $isNewHome = !is_dir($homeAbs);
        if ($isNewHome) {
            @mkdir($homeAbs, 0755, true);
        }
        if (!file_exists($homeAbs . '/.private')) {
            @file_put_contents($homeAbs . '/.private', "1\n", LOCK_EX);
        }
        if (!file_exists($homeAbs . '/.title')) {
            $title = $displayName !== '' ? $displayName : ucfirst($cleanUsername);
            @file_put_contents($homeAbs . '/.title', $title . "\n", LOCK_EX);
        }

        // Seed starter folders once on brand-new or uninitialized empty homes (never recreate folders the user deleted)
        $initMarker = $homeAbs . '/.home_initialized';
        if (is_dir($homeAbs) && ($isNewHome || !file_exists($initMarker))) {
            $hasVisibleEntries = false;
            if (!$isNewHome) {
                $existingEntries = @scandir($homeAbs) ?: [];
                foreach ($existingEntries as $entry) {
                    if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
                    $hasVisibleEntries = true;
                    break;
                }
            }
            if ($isNewHome || !$hasVisibleEntries) {
                foreach (self::DEFAULT_HOME_SUBDIRS as $sub) {
                    $subPath = $homeAbs . '/' . $sub;
                    if (!is_dir($subPath)) {
                        @mkdir($subPath, 0755, true);
                    }
                }
            }
            @file_put_contents($initMarker, "1\n", LOCK_EX);
        }

        // Invalidate Explorer directory cache for users/ and the new home so it appears immediately
        if (class_exists(CacheManager::class)) {
            $thumbDir = isset($GLOBALS['thumbnail_dir']) ? (string)$GLOBALS['thumbnail_dir'] : '.thumbnails';
            CacheManager::invalidateDirCache($usersRoot, $realBase, $thumbDir);
            CacheManager::invalidateDirCache($homeAbs, $realBase, $thumbDir);
        }

        return $relHome;
    }

    /**
     * Recursively calculates total bytes used inside a directory (excluding `.thumbnails`).
     */
    public static function computeDirectorySize(string $absDir): int {
        if (!is_dir($absDir)) {
            return 0;
        }
        $total = 0;
        $normBase = rtrim(str_replace('\\', '/', realpath($absDir) ?: $absDir), '/');
        try {
            $iter = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($absDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iter as $file) {
                $p = str_replace('\\', '/', $file->getPathname());
                $rel = (strpos($p, $normBase) === 0) ? substr($p, strlen($normBase)) : $p;
                if (strpos($rel, '/.thumbnails/') !== false) {
                    continue;
                }
                if ($file->isFile()) {
                    $total += (int)$file->getSize();
                }
            }
        } catch (\Throwable $e) {}
        return $total;
    }

    /**
     * Computes disk quota usage metrics for a given user account.
     */
    public static function getUserQuotaInfo(string $projectRoot, string $mediaDir, array $user): array {
        $username = (string)($user['username'] ?? '');
        $quotaBytes = max(0, (int)($user['quota_bytes'] ?? 0));
        $usersRoot = PathValidator::getUsersRoot($mediaDir);
        $homeAbs = $username !== '' ? ($usersRoot . '/' . $username) : '';
        $usedBytes = ($homeAbs !== '' && is_dir($homeAbs)) ? self::computeDirectorySize($homeAbs) : 0;
        $percent = $quotaBytes > 0 ? min(100, round(($usedBytes / $quotaBytes) * 100, 1)) : 0;
        return [
            'used_bytes'      => $usedBytes,
            'quota_bytes'     => $quotaBytes,
            'remaining_bytes' => $quotaBytes > 0 ? max(0, $quotaBytes - $usedBytes) : null,
            'percent'         => $percent,
            'is_limited'      => $quotaBytes > 0
        ];
    }

    public static function listUsers(string $baseOrRoot): array {
        $store = AtelierStore::forRoot($baseOrRoot);
        $rows = $store->select('users', [], ['username' => 'ASC']);
        return array_values(array_map([self::class, 'sanitizeUserForOutput'], $rows));
    }

    public static function findById(string $baseOrRoot, int $id): ?array {
        $store = AtelierStore::forRoot($baseOrRoot);
        return $store->selectOne('users', ['id' => $id]);
    }

    public static function findByUsername(string $baseOrRoot, string $username): ?array {
        $slug = self::sanitizeUsername($username);
        if ($slug === '') return null;
        $store = AtelierStore::forRoot($baseOrRoot);
        return $store->selectOne('users', ['username' => $slug]);
    }

    public static function findByEmail(string $baseOrRoot, string $email): ?array {
        $needle = strtolower(trim($email));
        if ($needle === '' || strpos($needle, '@') === false) {
            return null;
        }
        $store = AtelierStore::forRoot($baseOrRoot);
        $rows = $store->select('users');
        foreach ($rows as $row) {
            if (strtolower(trim((string)($row['email'] ?? ''))) === $needle) {
                return $row;
            }
        }
        return null;
    }

    public static function createUser(string $projectRoot, string $mediaDir, array $input): array {
        $username = self::sanitizeUsername((string)($input['username'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $displayName = trim((string)($input['display_name'] ?? $username));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $role = strtolower(trim((string)($input['role'] ?? 'user')));
        $quotaBytes = max(0, (int)($input['quota_bytes'] ?? 0));
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;
        $approvalStatus = in_array($input['approval_status'] ?? 'approved', ['approved', 'pending', 'rejected'], true)
            ? (string)($input['approval_status'] ?? 'approved')
            : 'approved';
        $emailVerifiedAt = array_key_exists('email_verified_at', $input)
            ? ($input['email_verified_at'] !== null ? (int)$input['email_verified_at'] : null)
            : ($email !== '' && $isActive === 1 ? time() : null);
        $createHome = array_key_exists('create_home', $input) ? (bool)$input['create_home'] : ($isActive === 1);

        if ($username === '' || strlen($username) < 2 || strlen($username) > 40) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid username (2-40 chars, a-z0-9._-).'];
        }
        if (in_array($username, ['shared', 'public', 'private', 'system', 'storage'], true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Reserved username.'];
        }
        $authCfg = AuthSettings::load($projectRoot);
        $minPwdLen = max(6, (int)($authCfg['min_password_length'] ?? 8));
        if (strlen($password) < $minPwdLen) {
            return ['success' => false, 'status' => 400, 'error' => "Password must be at least {$minPwdLen} characters."];
        }
        if (!in_array($role, self::VALID_ROLES, true)) {
            $role = 'user';
        }

        $store = AtelierStore::forRoot($projectRoot);
        if ($store->selectOne('users', ['username' => $username]) !== null) {
            return ['success' => false, 'status' => 409, 'error' => 'Username already exists.'];
        }
        if ($email !== '' && self::findByEmail($projectRoot, $email) !== null) {
            return ['success' => false, 'status' => 409, 'error' => 'Email address is already in use.'];
        }

        $now = time();
        $homeDir = $createHome
            ? self::ensureUserHomeDir($mediaDir, $username, $displayName)
            : ('users/' . $username);

        $id = $store->insert('users', [
            'username'                 => $username,
            'display_name'             => $displayName !== '' ? $displayName : $username,
            'email'                    => $email,
            'email_verified_at'        => $emailVerifiedAt,
            'approval_status'          => $approvalStatus,
            'password_hash'            => self::hashPassword($password),
            'role'                     => $role,
            'home_dir'                 => $homeDir,
            'quota_bytes'              => $quotaBytes,
            'is_active'                => $isActive,
            'totp_secret'              => null,
            'totp_confirmed_at'        => null,
            'totp_recovery_codes_json' => null,
            'totp_last_step'           => null,
            'public_key'               => null,
            'key_salt'                 => null,
            'preferences_json'         => json_encode(['theme' => 'light-minimal']),
            'permissions_json'         => '{}',
            'created_at'               => $now,
            'updated_at'               => $now,
            'last_login_at'            => null
        ]);

        $created = self::findById($projectRoot, (int)$id);
        AuditLogger::log($projectRoot, 'user_create', $homeDir, 'ok', ['username' => $username, 'role' => $role]);

        return [
            'success' => true,
            'status'  => 200,
            'user'    => self::sanitizeUserForOutput($created)
        ];
    }

    public static function updateUser(string $projectRoot, int $userId, array $input, ?string $mediaDir = null): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('users', ['id' => $userId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        $now = time();
        $patch = ['updated_at' => $now];
        $revokeSessions = false;

        // Admin-only username rename with collision check & safe home directory rename
        $oldUsername = (string)($existing['username'] ?? '');
        $oldHome = trim(str_replace('\\', '/', (string)($existing['home_dir'] ?? ('users/' . $oldUsername))), '/');
        if (isset($input['username'])) {
            $newUsername = self::sanitizeUsername((string)$input['username']);
            if ($newUsername === '' || strlen($newUsername) < 2 || strlen($newUsername) > 32) {
                return ['success' => false, 'status' => 400, 'error' => 'Username must be 2–32 alphanumeric characters.'];
            }
            if (strcasecmp($newUsername, $oldUsername) !== 0) {
                $collision = self::findByUsername($projectRoot, $newUsername);
                if ($collision && (int)($collision['id'] ?? 0) !== $userId) {
                    return ['success' => false, 'status' => 409, 'error' => 'Username is already taken.'];
                }
                $newHome = 'users/' . $newUsername;
                if ($mediaDir !== null && $mediaDir !== '') {
                    $usersRoot = PathValidator::getUsersRoot($mediaDir);
                    $oldAbs = $usersRoot . '/' . $oldUsername;
                    $newAbs = $usersRoot . '/' . $newUsername;
                    if (is_dir($oldAbs) && !file_exists($newAbs)) {
                        @rename($oldAbs, $newAbs);
                    }
                }
                $patch['username'] = $newUsername;
                $patch['home_dir'] = $newHome;
                $revokeSessions = true;

                // Update user_shares source_path prefix owned by this user
                if ($oldHome !== '') {
                    foreach ($store->select('user_shares', ['owner_user_id' => $userId]) as $sh) {
                        $src = trim(str_replace('\\', '/', (string)($sh['source_path'] ?? '')), '/');
                        if (strcasecmp($src, $oldHome) === 0 || stripos($src, $oldHome . '/') === 0) {
                            $updatedSrc = $newHome . substr($src, strlen($oldHome));
                            $store->update('user_shares', ['source_path' => $updatedSrc], ['id' => (int)$sh['id']]);
                        }
                    }
                }
            }
        }

        if (isset($input['display_name'])) {
            $dn = trim((string)$input['display_name']);
            if ($dn !== '') $patch['display_name'] = substr($dn, 0, 80);
        }
        if (isset($input['email'])) {
            $newEmail = strtolower(trim((string)$input['email']));
            if ($newEmail !== '') {
                if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Invalid email address.'];
                }
                $existingEmailOwner = self::findByEmail($projectRoot, $newEmail);
                if ($existingEmailOwner && (int)($existingEmailOwner['id'] ?? 0) !== $userId) {
                    return ['success' => false, 'status' => 409, 'error' => 'Email address is already in use.'];
                }
            }
            $patch['email'] = $newEmail;
        }
        if (array_key_exists('email_verified', $input)) {
            $wantVerified = !empty($input['email_verified']);
            $wasVerified = !empty($existing['email_verified_at']);
            if ($wantVerified !== $wasVerified) {
                $patch['email_verified_at'] = $wantVerified ? $now : null;
            }
        }

        // Guard against demoting or disabling the last active superadmin
        $curRole = strtolower((string)($existing['role'] ?? 'user'));
        $nextRole = isset($input['role']) ? strtolower(trim((string)$input['role'])) : $curRole;
        $nextActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : (!empty($existing['is_active']) ? 1 : 0);
        if ($curRole === 'superadmin' && ($nextRole !== 'superadmin' || $nextActive === 0)) {
            $otherSuperAdmins = 0;
            foreach ($store->select('users') as $uRow) {
                if ((int)($uRow['id'] ?? 0) !== $userId && !empty($uRow['is_active']) && strtolower((string)($uRow['role'] ?? '')) === 'superadmin') {
                    $otherSuperAdmins++;
                }
            }
            if ($otherSuperAdmins === 0) {
                return ['success' => false, 'status' => 400, 'error' => 'Cannot demote or disable the last active superadmin.'];
            }
        }

        if (isset($input['role'])) {
            if (in_array($nextRole, self::VALID_ROLES, true)) {
                if ($nextRole !== $curRole) {
                    $revokeSessions = true;
                }
                $patch['role'] = $nextRole;
            }
        }
        if (isset($input['quota_bytes'])) {
            $patch['quota_bytes'] = max(0, (int)$input['quota_bytes']);
        } elseif (isset($input['quota_mb']) && $input['quota_mb'] !== '') {
            $patch['quota_bytes'] = max(0, (int)$input['quota_mb']) * 1024 * 1024;
        }
        if (array_key_exists('is_active', $input)) {
            if ($nextActive === 0) {
                $revokeSessions = true;
            }
            $patch['is_active'] = $nextActive;
        }
        if (array_key_exists('permission_overrides', $input) || array_key_exists('scoped_permissions', $input)) {
            $curFlat = \Atelier\Kernel\FS\PermissionsManager::decodeOverrides($existing['permissions_json'] ?? null);
            $curScoped = \Atelier\Kernel\FS\PermissionsManager::decodeScopedOverrides($existing['permissions_json'] ?? null);
            $nextFlat = array_key_exists('permission_overrides', $input)
                ? \Atelier\Kernel\FS\PermissionsManager::sanitizeOverrides($input['permission_overrides'])
                : $curFlat;
            $nextScoped = array_key_exists('scoped_permissions', $input)
                ? \Atelier\Kernel\FS\PermissionsManager::sanitizeScopedOverrides($input['scoped_permissions'])
                : $curScoped;
            $patch['permissions_json'] = \Atelier\Kernel\FS\PermissionsManager::encodePermissionPayload($nextFlat, $nextScoped);
        }
        if (!empty($input['password'])) {
            $pwd = (string)$input['password'];
            $authCfg = AuthSettings::load($projectRoot);
            $minPwdLen = max(6, (int)($authCfg['min_password_length'] ?? 8));
            if (strlen($pwd) < $minPwdLen) {
                return ['success' => false, 'status' => 400, 'error' => "Password must be at least {$minPwdLen} characters."];
            }
            $patch['password_hash'] = self::hashPassword($pwd);
            $revokeSessions = true;
        }

        $store->update('users', $patch, ['id' => $userId]);

        if (!empty($input['clear_avatar'])) {
            self::deleteUserAvatar($projectRoot, $userId);
        }

        if (array_key_exists('group_ids', $input) && is_array($input['group_ids'])) {
            $store->delete('group_members', ['user_id' => $userId]);
            $cleanGids = array_values(array_unique(array_filter(array_map('intval', $input['group_ids']), fn($v) => $v > 0)));
            foreach ($cleanGids as $gid) {
                if ($store->selectOne('groups', ['id' => $gid]) !== null) {
                    $store->insert('group_members', [
                        'group_id' => $gid,
                        'user_id'  => $userId,
                        'role'     => 'member',
                        'added_at' => $now
                    ]);
                }
            }
        }

        if ($revokeSessions) {
            SessionRegistry::revokeAllForUser($projectRoot, $userId);
        }

        $fresh = self::sanitizeUserForOutput(self::findById($projectRoot, $userId));
        // Keep active session in sync if admin edited themselves
        $curSessionUser = AuthManager::getCurrentUser();
        if ($curSessionUser && (int)$curSessionUser['id'] === $userId && !$revokeSessions && $fresh) {
            $_SESSION['atelier_user'] = $fresh;
        }

        AuditLogger::log($projectRoot, 'user_update', (string)($fresh['home_dir'] ?? $existing['home_dir']), 'ok', ['user_id' => $userId]);

        return [
            'success' => true,
            'status'  => 200,
            'user'    => $fresh
        ];
    }

    /**
     * Self-service profile update: strictly allows ONLY display_name & email.
     * Login (`username`), role, quota, active status, and permissions are strictly immutable here.
     */
    public static function updateOwnProfile(string $projectRoot, int $userId, array $input): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('users', ['id' => $userId]);
        if (!$existing || empty($existing['is_active'])) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        $patch = ['updated_at' => time()];
        if (array_key_exists('display_name', $input)) {
            $dn = trim((string)$input['display_name']);
            if ($dn === '' || strlen($dn) > 80) {
                return ['success' => false, 'status' => 400, 'error' => 'Display name must be 1–80 characters.'];
            }
            $patch['display_name'] = $dn;
        }
        if (array_key_exists('email', $input)) {
            $newEmail = strtolower(trim((string)$input['email']));
            $prevEmail = strtolower(trim((string)($existing['email'] ?? '')));
            if ($newEmail !== $prevEmail) {
                if ($newEmail !== '') {
                    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                        return ['success' => false, 'status' => 400, 'error' => 'Invalid email address.'];
                    }
                    // Security (AUD-2026-24): Enforce instance email domain allowlist/blocklist on self-service changes
                    $authCfg = AuthSettings::load($projectRoot);
                    if (!AuthSettings::isEmailDomainAllowed($newEmail, $authCfg)) {
                        return ['success' => false, 'status' => 403, 'error' => 'This email domain is not allowed on this server.'];
                    }
                    $owner = self::findByEmail($projectRoot, $newEmail);
                    if ($owner && (int)($owner['id'] ?? 0) !== $userId) {
                        return ['success' => false, 'status' => 409, 'error' => 'Email address is already in use.'];
                    }
                }
                $patch['email'] = $newEmail;
                // Security (AUD-2026-24): Reset email_verified_at whenever the user changes their email address
                $patch['email_verified_at'] = null;
            }
        }

        $store->update('users', $patch, ['id' => $userId]);
        $fresh = self::sanitizeUserForOutput(self::findById($projectRoot, $userId));
        AuthManager::ensureSessionStarted();
        if ($fresh && isset($_SESSION['atelier_user']) && (int)($_SESSION['atelier_user']['id'] ?? 0) === $userId) {
            $_SESSION['atelier_user'] = $fresh;
        }
        AuditLogger::log($projectRoot, 'profile_update', (string)$existing['home_dir'], 'ok', ['user_id' => $userId]);

        return [
            'success' => true,
            'status'  => 200,
            'user'    => $fresh
        ];
    }

    public static function getAvatarsDir(string $projectRoot): string {
        $dir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/') . '/avatars';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && !file_exists($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX);
        }
        return $dir;
    }

    /**
     * Validates and stores a raster user avatar (PNG/JPEG/WebP only, max 2 MB, anti-SVG/XSS/polyglot).
     */
    public static function saveUserAvatar(string $projectRoot, int $userId, string $binaryData): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('users', ['id' => $userId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        if ($binaryData === '' || strlen($binaryData) > 2 * 1024 * 1024) {
            return ['success' => false, 'status' => 400, 'error' => 'Avatar image must be non-empty and under 2 MB.'];
        }
        $info = @getimagesizefromstring($binaryData);
        if (!is_array($info) || empty($info['mime'])) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid raster image file (PNG, JPEG, or WebP required).'];
        }
        $mime = strtolower((string)$info['mime']);
        $mimeToExt = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp'
        ];
        if (!isset($mimeToExt[$mime])) {
            return ['success' => false, 'status' => 400, 'error' => 'Only PNG, JPEG, and WebP avatars are allowed.'];
        }
        $w = (int)$info[0];
        $h = (int)$info[1];
        if ($w < 1 || $h < 1 || $w > 4096 || $h > 4096) {
            return ['success' => false, 'status' => 400, 'error' => 'Avatar dimensions out of allowed range.'];
        }

        $dir = self::getAvatarsDir($projectRoot);
        $ext = $mimeToExt[$mime];
        $outBytes = $binaryData;

        // Re-encode & center-crop to clean 256x256 square if GD is available (destroys EXIF/polyglot payloads)
        if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
            $src = @imagecreatefromstring($binaryData);
            if ($src) {
                $side = min($w, $h);
                $srcX = (int)floor(($w - $side) / 2);
                $srcY = (int)floor(($h - $side) / 2);
                $dstSize = min(256, max(64, $side));
                $dst = imagecreatetruecolor($dstSize, $dstSize);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $dstSize, $dstSize, $side, $side);
                ob_start();
                if ($ext === 'webp' && function_exists('imagewebp')) {
                    imagewebp($dst, null, 86);
                } elseif ($ext === 'jpg' && function_exists('imagejpeg')) {
                    imagejpeg($dst, null, 88);
                } else {
                    $ext = 'png';
                    imagepng($dst, null, 6);
                }
                $reencoded = ob_get_clean();
                unset($src, $dst);
                if (is_string($reencoded) && $reencoded !== '') {
                    $outBytes = $reencoded;
                }
            }
        }

        // Remove any previous avatar file for this user
        foreach (['png', 'jpg', 'webp'] as $oldExt) {
            $oldPath = $dir . '/u_' . $userId . '.' . $oldExt;
            if (is_file($oldPath)) @unlink($oldPath);
        }

        $filename = 'u_' . $userId . '.' . $ext;
        $targetPath = $dir . '/' . $filename;
        if (@file_put_contents($targetPath, $outBytes, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to save avatar file.'];
        }

        $prefs = self::getUserPreferences($projectRoot, $userId);
        $prefs['avatar_file'] = $filename;
        $prefs['avatar_v'] = time();
        $store->update('users', [
            'preferences_json' => json_encode($prefs, JSON_UNESCAPED_SLASHES),
            'updated_at'       => time()
        ], ['id' => $userId]);

        $fresh = self::sanitizeUserForOutput(self::findById($projectRoot, $userId));
        AuthManager::ensureSessionStarted();
        if ($fresh && isset($_SESSION['atelier_user']) && (int)($_SESSION['atelier_user']['id'] ?? 0) === $userId) {
            $_SESSION['atelier_user'] = $fresh;
        }
        AuditLogger::log($projectRoot, 'avatar_update', (string)$existing['home_dir'], 'ok', ['user_id' => $userId]);

        return [
            'success'    => true,
            'status'     => 200,
            'avatar_url' => $fresh['avatar_url'] ?? null,
            'user'       => $fresh
        ];
    }

    public static function deleteUserAvatar(string $projectRoot, int $userId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('users', ['id' => $userId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $dir = self::getAvatarsDir($projectRoot);
        foreach (['png', 'jpg', 'webp'] as $ext) {
            $p = $dir . '/u_' . $userId . '.' . $ext;
            if (is_file($p)) @unlink($p);
        }
        $prefs = self::getUserPreferences($projectRoot, $userId);
        unset($prefs['avatar_file'], $prefs['avatar_v']);
        $store->update('users', [
            'preferences_json' => json_encode($prefs, JSON_UNESCAPED_SLASHES),
            'updated_at'       => time()
        ], ['id' => $userId]);

        $fresh = self::sanitizeUserForOutput(self::findById($projectRoot, $userId));
        AuthManager::ensureSessionStarted();
        if ($fresh && isset($_SESSION['atelier_user']) && (int)($_SESSION['atelier_user']['id'] ?? 0) === $userId) {
            $_SESSION['atelier_user'] = $fresh;
        }
        return ['success' => true, 'status' => 200, 'user' => $fresh];
    }

    public static function resolveUserAvatarFile(string $projectRoot, int $userId): ?array {
        if ($userId <= 0) return null;
        $user = self::findById($projectRoot, $userId);
        if (!$user || empty($user['preferences_json'])) return null;
        $prefs = @json_decode((string)$user['preferences_json'], true);
        if (!is_array($prefs) || empty($prefs['avatar_file'])) return null;
        $base = basename((string)$prefs['avatar_file']);
        if (!preg_match('/^u_' . $userId . '\.(png|jpg|webp)$/', $base, $m)) return null;
        $abs = self::getAvatarsDir($projectRoot) . '/' . $base;
        if (!is_file($abs)) return null;
        $mimeMap = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        return ['path' => $abs, 'mime' => $mimeMap[$m[1]]];
    }

    public static function deleteUser(string $projectRoot, int $userId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('users', ['id' => $userId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        // Clean up memberships, shares, links, tokens, vault keys, sessions & ACLs owned/targeting this user (SEC-2026-L04)
        $store->delete('group_members', ['user_id' => $userId]);
        $store->delete('user_shares', ['owner_user_id' => $userId]);
        $store->delete('user_shares', ['target_type' => 'user', 'target_id' => $userId]);
        $store->delete('share_links', ['owner_user_id' => $userId]);
        $store->delete('auth_tokens', ['user_id' => $userId]);
        $store->delete('external_mounts', ['owner_user_id' => $userId]);
        $store->delete('external_mounts', ['target_type' => 'user', 'target_id' => $userId]);
        $store->delete('app_passwords', ['user_id' => $userId]);
        $store->delete('vault_keys', ['owner_user_id' => $userId]);
        $store->delete('user_sessions', ['user_id' => $userId]);
        $store->delete('acl_rules', ['subject_type' => 'user', 'subject_id' => $userId]);
        $store->delete('users', ['id' => $userId]);

        AuditLogger::log($projectRoot, 'user_delete', (string)$existing['home_dir'], 'ok', ['username' => $existing['username']]);
        return ['success' => true, 'status' => 200];
    }

    /**
     * Authenticates a user by username (or email) + password and returns sanitized user array on success, or null.
     * Also returns raw status via `authenticateDetailed()` for 2FA/pending-verification flows.
     */
    public static function authenticateDetailed(string $projectRoot, string $identifier, string $password): array {
        $rawId = trim($identifier);
        $user = self::findByUsername($projectRoot, $rawId);
        if (!$user && strpos($rawId, '@') !== false) {
            $user = self::findByEmail($projectRoot, $rawId);
        }
        if (!$user) {
            // SEC-2026-L04: Perform dummy password_verify to equalize timing with existing-user bad-password checks
            $dummyHash = defined('PASSWORD_ARGON2ID') ? self::DUMMY_ARGON2ID_HASH : self::DUMMY_BCRYPT_HASH;
            if (password_verify($password, $dummyHash)) {
                return ['ok' => false, 'reason' => 'invalid_credentials'];
            }
            return ['ok' => false, 'reason' => 'invalid_credentials'];
        }
        if (!password_verify($password, (string)$user['password_hash'])) {
            return ['ok' => false, 'reason' => 'invalid_credentials'];
        }
        if (empty($user['is_active'])) {
            $approval = (string)($user['approval_status'] ?? 'approved');
            if ($approval === 'rejected') {
                return ['ok' => false, 'reason' => 'account_rejected'];
            }
            if (empty($user['email_verified_at']) && !empty($user['email'])) {
                return ['ok' => false, 'reason' => 'email_unverified', 'email' => (string)$user['email']];
            }
            if ($approval === 'pending') {
                return ['ok' => false, 'reason' => 'pending_approval'];
            }
            return ['ok' => false, 'reason' => 'account_disabled'];
        }

        return [
            'ok'   => true,
            'raw'  => $user,
            'user' => self::sanitizeUserForOutput($user)
        ];
    }

    public static function authenticate(string $projectRoot, string $username, string $password): ?array {
        $res = self::authenticateDetailed($projectRoot, $username, $password);
        if (empty($res['ok'])) {
            return null;
        }
        $user = $res['raw'];
        $store = AtelierStore::forRoot($projectRoot);
        $now = time();
        $store->update('users', ['last_login_at' => $now], ['id' => (int)$user['id']]);
        $user['last_login_at'] = $now;

        return self::sanitizeUserForOutput($user);
    }

    // -------------------------------------------------------------------------
    // Groups & Memberships
    // -------------------------------------------------------------------------

    public static function listGroups(string $projectRoot): array {
        $store = AtelierStore::forRoot($projectRoot);
        $groups = $store->select('groups', [], ['name' => 'ASC']);
        $members = $store->select('group_members');
        $byGroup = [];
        foreach ($members as $m) {
            $gid = (int)$m['group_id'];
            $byGroup[$gid][] = (int)$m['user_id'];
        }
        foreach ($groups as &$g) {
            $gid = (int)$g['id'];
            $g['id'] = $gid;
            $g['member_ids'] = $byGroup[$gid] ?? [];
            $g['permission_overrides'] = \Atelier\Kernel\FS\PermissionsManager::decodeOverrides($g['permissions_json'] ?? null);
            $g['scoped_permissions'] = \Atelier\Kernel\FS\PermissionsManager::decodeScopedOverrides($g['permissions_json'] ?? null);
        }
        return $groups;
    }

    public static function getUserGroupIds(string $projectRoot, int $userId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $rows = $store->select('group_members', ['user_id' => $userId]);
        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int)$r['group_id'];
        }
        return array_values(array_unique($ids));
    }

    public static function createGroup(string $projectRoot, array $input): array {
        $name = self::sanitizeUsername((string)($input['name'] ?? ''));
        $displayName = trim((string)($input['display_name'] ?? $name));
        $description = trim((string)($input['description'] ?? ''));

        if ($name === '' || strlen($name) < 2 || strlen($name) > 40) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid group name.'];
        }

        $store = AtelierStore::forRoot($projectRoot);
        if ($store->selectOne('groups', ['name' => $name]) !== null) {
            return ['success' => false, 'status' => 409, 'error' => 'Group already exists.'];
        }

        $id = $store->insert('groups', [
            'name'             => $name,
            'display_name'     => $displayName !== '' ? $displayName : $name,
            'description'      => $description,
            'permissions_json' => '{}',
            'created_at'       => time()
        ]);

        AuditLogger::log($projectRoot, 'group_create', 'group:' . $name, 'ok', ['group_id' => $id]);
        return [
            'success' => true,
            'status'  => 200,
            'group'   => [
                'id'                   => (int)$id,
                'name'                 => $name,
                'display_name'         => $displayName !== '' ? $displayName : $name,
                'description'          => $description,
                'member_ids'           => [],
                'permission_overrides' => []
            ]
        ];
    }

    /**
     * @param mixed $overrides
     * @param mixed $scopedOverrides
     */
    public static function setGroupPermissions(string $projectRoot, int $groupId, $overrides, $scopedOverrides = null): array {
        $store = AtelierStore::forRoot($projectRoot);
        $group = $store->selectOne('groups', ['id' => $groupId]);
        if (!$group) {
            return ['success' => false, 'status' => 404, 'error' => 'Group not found.'];
        }
        $clean = \Atelier\Kernel\FS\PermissionsManager::sanitizeOverrides($overrides);
        $cleanScoped = ($scopedOverrides !== null)
            ? \Atelier\Kernel\FS\PermissionsManager::sanitizeScopedOverrides($scopedOverrides)
            : \Atelier\Kernel\FS\PermissionsManager::decodeScopedOverrides($group['permissions_json'] ?? null);
        $store->update('groups', [
            'permissions_json' => \Atelier\Kernel\FS\PermissionsManager::encodePermissionPayload($clean, $cleanScoped)
        ], ['id' => $groupId]);
        AuditLogger::log($projectRoot, 'group_permissions_update', 'group:' . $group['name'], 'ok', ['overrides' => $clean, 'scoped' => $cleanScoped]);
        return [
            'success'              => true,
            'status'               => 200,
            'group_id'             => $groupId,
            'permission_overrides' => $clean,
            'scoped_permissions'   => $cleanScoped
        ];
    }

    /**
     * @param mixed $overrides
     * @param mixed $scopedOverrides
     */
    public static function setUserPermissions(string $projectRoot, int $userId, $overrides, $scopedOverrides = null): array {
        $store = AtelierStore::forRoot($projectRoot);
        $user = $store->selectOne('users', ['id' => $userId]);
        if (!$user) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $clean = \Atelier\Kernel\FS\PermissionsManager::sanitizeOverrides($overrides);
        $cleanScoped = ($scopedOverrides !== null)
            ? \Atelier\Kernel\FS\PermissionsManager::sanitizeScopedOverrides($scopedOverrides)
            : \Atelier\Kernel\FS\PermissionsManager::decodeScopedOverrides($user['permissions_json'] ?? null);
        $store->update('users', [
            'permissions_json' => \Atelier\Kernel\FS\PermissionsManager::encodePermissionPayload($clean, $cleanScoped),
            'updated_at'       => time()
        ], ['id' => $userId]);
        AuditLogger::log($projectRoot, 'user_permissions_update', (string)($user['home_dir'] ?? $user['username']), 'ok', ['user_id' => $userId, 'overrides' => $clean, 'scoped' => $cleanScoped]);
        return [
            'success'              => true,
            'status'               => 200,
            'user_id'              => $userId,
            'permission_overrides' => $clean,
            'scoped_permissions'   => $cleanScoped
        ];
    }

    public static function setGroupMembers(string $projectRoot, int $groupId, array $userIds): array {
        $store = AtelierStore::forRoot($projectRoot);
        $group = $store->selectOne('groups', ['id' => $groupId]);
        if (!$group) {
            return ['success' => false, 'status' => 404, 'error' => 'Group not found.'];
        }

        $store->delete('group_members', ['group_id' => $groupId]);
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $userIds), function ($v) { return $v > 0; })));
        $now = time();
        foreach ($cleanIds as $uid) {
            if ($store->selectOne('users', ['id' => $uid]) !== null) {
                $store->insert('group_members', [
                    'group_id' => $groupId,
                    'user_id'  => $uid,
                    'role'     => 'member',
                    'added_at' => $now
                ]);
            }
        }

        AuditLogger::log($projectRoot, 'group_members_update', 'group:' . $group['name'], 'ok', ['member_ids' => $cleanIds]);
        return ['success' => true, 'status' => 200, 'member_ids' => $cleanIds];
    }

    public static function deleteGroup(string $projectRoot, int $groupId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $group = $store->selectOne('groups', ['id' => $groupId]);
        if (!$group) {
            return ['success' => false, 'status' => 404, 'error' => 'Group not found.'];
        }
        $store->delete('group_members', ['group_id' => $groupId]);
        $store->delete('user_shares', ['target_type' => 'group', 'target_id' => $groupId]);
        $store->delete('groups', ['id' => $groupId]);

        AuditLogger::log($projectRoot, 'group_delete', 'group:' . $group['name'], 'ok');
        return ['success' => true, 'status' => 200];
    }

    // -------------------------------------------------------------------------
    // Per-User Preferences & Isolated Personal Desktop (`users.preferences_json`)
    // -------------------------------------------------------------------------

    public static function sanitizeDesktopShortcuts(array $shortcuts): ?array {
        if (count($shortcuts) > 100) {
            return null;
        }
        $sanitized = [];
        foreach ($shortcuts as $item) {
            if (!is_array($item)) {
                return null;
            }
            foreach (['url', 'icon', 'icon_url', 'target', 'path'] as $field) {
                if (isset($item[$field]) && is_string($item[$field])) {
                    $val = trim($item[$field]);
                    if (preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html)\s*:/i', $val) || strpos($val, '..') !== false) {
                        return null;
                    }
                }
            }
            $sanitized[] = $item;
        }
        return $sanitized;
    }

    public static function getUserPreferences(string $projectRoot, int $userId): array {
        $row = self::findById($projectRoot, $userId);
        if (!$row || empty($row['preferences_json'])) {
            return [];
        }
        $decoded = @json_decode((string)$row['preferences_json'], true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function saveUserPreferences(string $projectRoot, int $userId, array $patch): array {
        $store = AtelierStore::forRoot($projectRoot);
        $row = $store->selectOne('users', ['id' => $userId]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'User not found.'];
        }

        $current = [];
        if (!empty($row['preferences_json'])) {
            $decoded = @json_decode((string)$row['preferences_json'], true);
            if (is_array($decoded)) {
                $current = $decoded;
            }
        }

        $allowedScalarKeys = ['theme', 'wallpaper', 'window_style', 'locale', 'explorer_view_mode'];
        foreach ($allowedScalarKeys as $k) {
            if (array_key_exists($k, $patch)) {
                if ($patch[$k] === null || $patch[$k] === '') {
                    unset($current[$k]);
                } elseif (is_string($patch[$k])) {
                    $val = trim($patch[$k]);
                    if (strlen($val) <= 512 && !preg_match('/^\s*javascript\s*:/i', $val)) {
                        $current[$k] = $val;
                    }
                }
            }
        }

        if (isset($patch['desktop']) && is_array($patch['desktop'])) {
            if (isset($patch['desktop']['shortcuts']) && is_array($patch['desktop']['shortcuts'])) {
                $clean = self::sanitizeDesktopShortcuts($patch['desktop']['shortcuts']);
                if ($clean === null) {
                    return ['success' => false, 'status' => 400, 'error' => 'Invalid desktop shortcuts payload.'];
                }
                $current['desktop'] = ['shortcuts' => $clean];
            }
        }

        if (isset($patch['default_apps']) && is_array($patch['default_apps'])) {
            $cleanDefaults = [];
            foreach ($patch['default_apps'] as $rawExt => $rawAppId) {
                if (count($cleanDefaults) >= 64) break;
                $ext = strtolower(ltrim(trim((string)$rawExt), '.'));
                if (!preg_match('/^[a-z0-9]{1,12}$/', $ext)) continue;
                if ($rawAppId === null || $rawAppId === '') continue;
                $appId = trim((string)$rawAppId);
                if (!preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $appId)) continue;
                $cleanDefaults[$ext] = $appId;
            }
            if (empty($cleanDefaults)) {
                unset($current['default_apps']);
            } else {
                $current['default_apps'] = $cleanDefaults;
            }
        }

        if (isset($patch['app_data']) && is_array($patch['app_data'])) {
            $appData = is_array($current['app_data'] ?? null) ? $current['app_data'] : [];
            foreach ($patch['app_data'] as $appKey => $val) {
                $cleanKey = preg_replace('/[^a-zA-Z0-9._-]/', '', (string)$appKey);
                if ($cleanKey === '' || strlen($cleanKey) > 64) continue;
                if ($val === null) {
                    unset($appData[$cleanKey]);
                } else {
                    $appData[$cleanKey] = $val;
                }
            }
            $current['app_data'] = $appData;
        }

        $encoded = json_encode($current, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false || strlen($encoded) > 131072) {
            return ['success' => false, 'status' => 413, 'error' => 'User preferences exceed 128 KB limit.'];
        }

        $store->update('users', [
            'preferences_json' => $encoded,
            'updated_at'       => time()
        ], ['id' => $userId]);

        return [
            'success'     => true,
            'status'      => 200,
            'preferences' => $current
        ];
    }

    /**
     * Returns the instance-wide default desktop template (`storage/desktop.json`) used by guests
     * and as the initial layout for new accounts.
     */
    public static function getGlobalDesktopTemplate(string $projectRoot): array {
        $global = ConfigStore::get('desktop', ['shortcuts' => []], $projectRoot);
        $shortcuts = (is_array($global) && isset($global['shortcuts']) && is_array($global['shortcuts']))
            ? $global['shortcuts']
            : (is_array($global) ? $global : []);
        return [
            'shortcuts' => $shortcuts,
            'scope'     => 'global'
        ];
    }

    /**
     * Returns the effective desktop shortcuts config for the current session:
     *  - Multi-user account (`$user['id']`): personal desktop (`users.preferences_json`) or global template fallback
     *  - Legacy root admin (`!$user && $isAdmin`): isolated `storage/desktop_admin.json` or global template fallback
     *  - Anonymous guest: strictly `storage/desktop.json` (never sees admin or user shortcuts)
     */
    public static function getEffectiveDesktopConfig(string $projectRoot, ?array $user = null, ?bool $isAdmin = null): array {
        if ($user && !empty($user['id'])) {
            $prefs = self::getUserPreferences($projectRoot, (int)$user['id']);
            if (isset($prefs['desktop']['shortcuts']) && is_array($prefs['desktop']['shortcuts'])) {
                return [
                    'shortcuts' => $prefs['desktop']['shortcuts'],
                    'scope'     => 'user'
                ];
            }
            return self::getGlobalDesktopTemplate($projectRoot);
        }

        $resolvedAdmin = ($isAdmin !== null) ? $isAdmin : AuthManager::isAdminLoggedIn();
        if ($resolvedAdmin) {
            $adminDesk = ConfigStore::get('desktop_admin', null, $projectRoot);
            if (is_array($adminDesk) && isset($adminDesk['shortcuts']) && is_array($adminDesk['shortcuts'])) {
                return [
                    'shortcuts' => $adminDesk['shortcuts'],
                    'scope'     => 'admin'
                ];
            }
        }

        return self::getGlobalDesktopTemplate($projectRoot);
    }
}
