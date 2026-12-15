<?php
namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\AuthSettings;
use Atelier\Kernel\Auth\OidcProvider;
use Atelier\Kernel\Auth\RegistrationService;
use Atelier\Kernel\Auth\SessionRegistry;
use Atelier\Kernel\Auth\ShareManager;
use Atelier\Kernel\Auth\TotpManager;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Auth\WebAuthnService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\FS\PermissionsManager;
use Atelier\Kernel\Mail\Mailer;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\RateLimiter;

class AuthActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);
        $lang = strtolower(trim((string)($in['lang'] ?? $_COOKIE['atelier_lang'] ?? 'fr')));
        if (!in_array($lang, ['fr', 'en', 'ja'], true)) {
            $lang = 'fr';
        }

        if ($action === 'login') {
            $username = trim((string)($in['username'] ?? ''));
            $password = (string)($in['password'] ?? '');
            $totpCode = trim((string)($in['totp_code'] ?? ''));
            $ip_key = 'login_' . RateLimiter::getClientIp();

            if (!RateLimiter::check($ip_key, 5, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }

            // 1. Multi-user account authentication when a username (or email) is supplied
            if ($username !== '') {
                $detail = UserManager::authenticateDetailed($project_root, $username, $password);

                if (!empty($detail['ok'])) {
                    $rawUser = $detail['raw'];
                    $authUser = $detail['user'];
                    $cfg = AuthSettings::load($project_root);
                    $has2fa = !empty($rawUser['totp_secret']) && !empty($rawUser['totp_confirmed_at']);
                    $totpRequired = AuthSettings::isTotpRequiredForRole((string)($rawUser['role'] ?? 'user'), $cfg);

                    // AUD-J-02: Enforce mandatory WebAuthn (FIDO2) policy — block password downgrade when a Passkey is enrolled
                    $webauthnRequired = WebAuthnService::isRequiredForRole($project_root, (string)($rawUser['role'] ?? 'user'));
                    $hasPasskey = $webauthnRequired ? WebAuthnService::hasEnrolledCredential($project_root, (int)$rawUser['id']) : false;
                    if ($webauthnRequired && $hasPasskey) {
                        AuditLogger::log($project_root, 'user_login_webauthn_required', (string)$rawUser['home_dir'], 'blocked', [
                            'username' => $rawUser['username'],
                            'role'     => (string)($rawUser['role'] ?? 'user')
                        ]);
                        return ['status' => 403, 'data' => [
                            'success'           => false,
                            'code'              => 'webauthn_required',
                            'requires_webauthn' => true,
                            'username'          => $authUser['username'],
                            'error'             => 'Passkey (FIDO2) authentication is required by instance hardening policy. Please sign in with your Passkey.'
                        ]];
                    }

                    // Case A: Account has 2FA enabled
                    if ($has2fa) {
                        if ($totpCode !== '') {
                            $v = TotpManager::verifyUserLoginCode($project_root, $rawUser, $totpCode);
                            if (empty($v['ok'])) {
                                RateLimiter::increment($ip_key);
                                AuditLogger::log($project_root, 'user_login_2fa', (string)$rawUser['home_dir'], 'failed', ['username' => $rawUser['username']]);
                                return ['status' => 401, 'data' => [
                                    'success'      => false,
                                    'requires_2fa' => true,
                                    'error'        => $v['error'] ?? 'Invalid 2FA code.'
                                ]];
                            }
                            RateLimiter::reset($ip_key);
                            unset($_SESSION['atelier_2fa_pending']);
                            $freshUser = UserManager::sanitizeUserForOutput(UserManager::findById($project_root, (int)$rawUser['id']));
                            UserManager::ensureUserHomeDir($base_dir, (string)$freshUser['username'], (string)($freshUser['display_name'] ?? ''));
                            AuthManager::loginUserSession($freshUser, $project_root);
                            AuditLogger::log($project_root, 'user_login', $freshUser['home_dir'], 'ok', ['username' => $freshUser['username'], '2fa' => true]);
                            return ['status' => 200, 'data' => [
                                'success'                      => true,
                                'message'                      => __t('api.msg_auth_success'),
                                'user'                         => $freshUser,
                                'is_admin'                     => AuthManager::isAdminLoggedIn(),
                                'mounted_volumes'              => ShareManager::getMountedVolumesForCurrentUser($base_dir),
                                'used_recovery_code'           => !empty($v['used_recovery']),
                                'remaining_recovery_codes'     => $v['remaining_recovery_codes'] ?? null,
                                'webauthn_enrollment_required' => ($webauthnRequired && !$hasPasskey),
                                'csrf_token'                   => get_csrf_token()
                            ]];
                        }

                        // Step 1 complete: create pending 2FA challenge ONLY (do NOT elevate session yet!)
                        AuthManager::ensureSessionStarted();
                        $_SESSION['atelier_2fa_pending'] = [
                            'user_id'    => (int)$rawUser['id'],
                            'mode'       => 'verify',
                            'expires_at' => time() + 300
                        ];
                        return ['status' => 200, 'data' => [
                            'success'      => false,
                            'requires_2fa' => true,
                            'username'     => $authUser['username']
                        ]];
                    }

                    // Case B: Admin policy mandates 2FA enrollment for this role before granting full access
                    if ($totpRequired && ($cfg['totp_policy'] ?? 'optional') !== 'disabled') {
                        AuthManager::ensureSessionStarted();
                        $_SESSION['atelier_2fa_pending'] = [
                            'user_id'    => (int)$rawUser['id'],
                            'mode'       => 'setup',
                            'expires_at' => time() + 600
                        ];
                        $setup = TotpManager::beginSetup($project_root, (int)$rawUser['id']);
                        return ['status' => 200, 'data' => [
                            'success'            => false,
                            'requires_2fa_setup' => true,
                            'username'           => $authUser['username'],
                            'setup'              => $setup
                        ]];
                    }

                    // Case C: Standard login complete
                    RateLimiter::reset($ip_key);
                    $store = AtelierStore::forRoot($project_root);
                    $now = time();
                    $store->update('users', ['last_login_at' => $now], ['id' => (int)$rawUser['id']]);
                    $authUser['last_login_at'] = $now;
                    unset($_SESSION['atelier_2fa_pending']);
                    UserManager::ensureUserHomeDir($base_dir, (string)$authUser['username'], (string)($authUser['display_name'] ?? ''));
                    AuthManager::loginUserSession($authUser, $project_root);
                    AuditLogger::log($project_root, 'user_login', $authUser['home_dir'], 'ok', ['username' => $authUser['username']]);
                    return ['status' => 200, 'data' => [
                        'success'                      => true,
                        'message'                      => __t('api.msg_auth_success'),
                        'user'                         => $authUser,
                        'is_admin'                     => AuthManager::isAdminLoggedIn(),
                        'mounted_volumes'              => ShareManager::getMountedVolumesForCurrentUser($base_dir),
                        'webauthn_enrollment_required' => ($webauthnRequired && !$hasPasskey),
                        'csrf_token'                   => get_csrf_token()
                    ]];
                }

                // Clear contextual status when password matched an inactive/unverified/pending account
                $reason = (string)($detail['reason'] ?? 'invalid_credentials');
                if ($reason === 'email_unverified') {
                    return ['status' => 403, 'data' => [
                        'success' => false,
                        'code'    => 'email_unverified',
                        'email'   => (string)($detail['email'] ?? ''),
                        'error'   => 'Please verify your email address before signing in.'
                    ]];
                }
                if ($reason === 'pending_approval') {
                    return ['status' => 403, 'data' => [
                        'success' => false,
                        'code'    => 'pending_approval',
                        'error'   => 'Your account is pending administrator approval.'
                    ]];
                }
                if ($reason === 'account_rejected') {
                    return ['status' => 403, 'data' => [
                        'success' => false,
                        'code'    => 'account_rejected',
                        'error'   => 'This account registration was declined by the administrator.'
                    ]];
                }

                // Allow 'admin' username to fall through to legacy .admin_password_hash if no SQLite 'admin' user exists
                if (strtolower($username) !== 'admin' || UserManager::findByUsername($project_root, 'admin') !== null) {
                    RateLimiter::increment($ip_key);
                    AuditLogger::log($project_root, 'user_login', '', 'failed', ['username' => $username]);
                    return ['status' => 401, 'data' => ['success' => false, 'error' => __t('api.err_invalid_password')]];
                }
            }

            // 2. Legacy single-admin authentication (.admin_password_hash)
            // Block legacy hash bypass when mandatory admin 2FA is active and SQLite admin accounts exist (SEC-AUD-20)
            $authCfg = AuthSettings::load($project_root);
            $hasSqliteAdmin = false;
            foreach (UserManager::listUsers($project_root) as $uRow) {
                if (!empty($uRow['is_active']) && in_array(strtolower((string)($uRow['role'] ?? '')), ['admin', 'superadmin'], true)) {
                    $hasSqliteAdmin = true;
                    break;
                }
            }
            if ($hasSqliteAdmin && AuthSettings::isTotpRequiredForRole('admin', $authCfg)) {
                RateLimiter::increment($ip_key);
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Legacy admin login is disabled while mandatory 2FA is enforced. Sign in with your multi-user admin account.']];
            }
            // AUD-J-02: Block legacy password bypass when mandatory admin Passkey policy is active
            $legacyWebauthnReq = WebAuthnService::isRequiredForRole($project_root, 'admin');
            if ($legacyWebauthnReq && ($hasSqliteAdmin || WebAuthnService::hasEnrolledCredential($project_root, CryptoPolicyService::LEGACY_ADMIN_USER_ID))) {
                RateLimiter::increment($ip_key);
                AuditLogger::log($project_root, 'admin_login_webauthn_required', '', 'blocked');
                return ['status' => 403, 'data' => [
                    'success'           => false,
                    'code'              => 'webauthn_required',
                    'requires_webauthn' => true,
                    'error'             => 'Legacy admin password login is disabled while mandatory Passkey (FIDO2) policy is enforced.'
                ]];
            }

            $admin_hash = AuthManager::getPasswordHash('', $base_dir);

            if (!empty($admin_hash) && password_verify($password, $admin_hash)) {
                RateLimiter::reset($ip_key);
                AuthManager::ensureSessionStarted();
                if (PHP_SAPI !== 'cli') {
                    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                        @session_regenerate_id(true);
                    }
                    \Atelier\Kernel\Security\CsrfManager::regenerateToken();
                }
                unset($_SESSION['atelier_user'], $_SESSION['atelier_2fa_pending']);
                $_SESSION['atelier_admin_logged'] = true;
                $_SESSION['is_admin'] = true;
                $adminHome = UserManager::ensureUserHomeDir($base_dir, 'admin', 'Admin');
                SessionRegistry::registerCurrentSession($project_root, null, 'admin');
                AuditLogger::log($project_root, 'admin_login', $adminHome, 'ok');

                return ['status' => 200, 'data' => [
                    'success'    => true,
                    'message'    => __t('api.msg_auth_success'),
                    'user'       => null,
                    'is_admin'   => true,
                    'home_dir'   => $adminHome,
                    'csrf_token' => get_csrf_token()
                ]];
            }

            RateLimiter::increment($ip_key);
            return ['status' => 401, 'data' => ['success' => false, 'error' => __t('api.err_invalid_password')]];
        }

        if ($action === 'verify_2fa_login') {
            AuthManager::ensureSessionStarted();
            $pending = $_SESSION['atelier_2fa_pending'] ?? null;
            if (!is_array($pending) || empty($pending['user_id']) || (int)($pending['expires_at'] ?? 0) < time()) {
                unset($_SESSION['atelier_2fa_pending']);
                return ['status' => 401, 'data' => ['success' => false, 'error' => '2FA session expired. Please sign in again.']];
            }

            $ip_key = '2fa_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($ip_key, 6, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }

            $code = trim((string)($in['totp_code'] ?? $in['code'] ?? ''));
            $userId = (int)$pending['user_id'];
            $mode = (string)($pending['mode'] ?? 'verify');
            $rawUser = UserManager::findById($project_root, $userId);
            if (!$rawUser || empty($rawUser['is_active'])) {
                unset($_SESSION['atelier_2fa_pending']);
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Account unavailable.']];
            }

            if ($mode === 'setup') {
                $res = TotpManager::confirmSetup($project_root, $userId, $code);
                if (empty($res['success'])) {
                    RateLimiter::increment($ip_key);
                    return ['status' => $res['status'] ?? 400, 'data' => $res];
                }
                RateLimiter::reset($ip_key);
                unset($_SESSION['atelier_2fa_pending']);
                $store = AtelierStore::forRoot($project_root);
                $store->update('users', ['last_login_at' => time()], ['id' => $userId]);
                $freshUser = UserManager::sanitizeUserForOutput(UserManager::findById($project_root, $userId));
                UserManager::ensureUserHomeDir($base_dir, (string)$freshUser['username'], (string)($freshUser['display_name'] ?? ''));
                AuthManager::loginUserSession($freshUser, $project_root);
                AuditLogger::log($project_root, 'user_login', $freshUser['home_dir'], 'ok', ['username' => $freshUser['username'], '2fa_enrolled' => true]);
                return ['status' => 200, 'data' => [
                    'success'         => true,
                    'message'         => __t('api.msg_auth_success'),
                    'user'            => $freshUser,
                    'is_admin'        => AuthManager::isAdminLoggedIn(),
                    'mounted_volumes' => ShareManager::getMountedVolumesForCurrentUser($base_dir),
                    'recovery_codes'  => $res['recovery_codes'] ?? [],
                    'csrf_token'      => get_csrf_token()
                ]];
            }

            $v = TotpManager::verifyUserLoginCode($project_root, $rawUser, $code);
            if (empty($v['ok'])) {
                RateLimiter::increment($ip_key);
                AuditLogger::log($project_root, 'user_login_2fa', (string)$rawUser['home_dir'], 'failed', ['username' => $rawUser['username']]);
                return ['status' => 401, 'data' => ['success' => false, 'error' => $v['error'] ?? 'Invalid 2FA code.']];
            }

            RateLimiter::reset($ip_key);
            unset($_SESSION['atelier_2fa_pending']);
            $freshUser = UserManager::sanitizeUserForOutput(UserManager::findById($project_root, $userId));
            UserManager::ensureUserHomeDir($base_dir, (string)$freshUser['username'], (string)($freshUser['display_name'] ?? ''));
            AuthManager::loginUserSession($freshUser, $project_root);
            AuditLogger::log($project_root, 'user_login', $freshUser['home_dir'], 'ok', ['username' => $freshUser['username'], '2fa' => true]);
            return ['status' => 200, 'data' => [
                'success'                  => true,
                'message'                  => __t('api.msg_auth_success'),
                'user'                     => $freshUser,
                'is_admin'                 => AuthManager::isAdminLoggedIn(),
                'mounted_volumes'          => ShareManager::getMountedVolumesForCurrentUser($base_dir),
                'used_recovery_code'       => !empty($v['used_recovery']),
                'remaining_recovery_codes' => $v['remaining_recovery_codes'] ?? null,
                'csrf_token'               => get_csrf_token()
            ]];
        }

        if ($action === 'logout') {
            AuditLogger::log($project_root, 'logout', '', 'ok');
            AuthManager::logoutSession($project_root);
            return ['status' => 200, 'data' => [
                'success'    => true,
                'message'    => __t('api.msg_logged_out'),
                'csrf_token' => get_csrf_token()
            ]];
        }

        // ---------------------------------------------------------------------
        // Phase A.2 — Active Sessions Management & Remote Revocation
        // ---------------------------------------------------------------------

        if ($action === 'list_sessions') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $cur = AuthManager::getCurrentUser();
            $isAdmin = AuthManager::isAdminLoggedIn();
            $includeAll = $isAdmin && (!empty($in['all']) || !$cur);
            $sessions = SessionRegistry::listSessions($project_root, $cur ? (int)$cur['id'] : null, $includeAll);
            return ['status' => 200, 'data' => ['success' => true, 'sessions' => $sessions]];
        }

        if ($action === 'revoke_session') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $cur = AuthManager::getCurrentUser();
            $sid = (int)($in['session_id'] ?? $in['id'] ?? 0);
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($project_root);
            $sessRow = $store->selectOne('user_sessions', ['id' => $sid]);
            if ($sessRow && !empty($sessRow['user_id']) && !AuthManager::canManageTargetUser($project_root, (int)$sessRow['user_id'])) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $res = SessionRegistry::revokeSession($project_root, $sid, $cur ? (int)$cur['id'] : null, AuthManager::isAdminLoggedIn());
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'revoke_other_sessions') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $cur = AuthManager::getCurrentUser();
            $res = SessionRegistry::revokeOtherSessions($project_root, $cur ? (int)$cur['id'] : null);
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // Phase A.2 — OpenID Connect (OIDC) SSO Login
        // ---------------------------------------------------------------------

        if ($action === 'oidc_start') {
            $res = OidcProvider::beginLogin($project_root);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'oidc_complete') {
            $code = (string)($in['code'] ?? '');
            $state = (string)($in['state'] ?? '');
            $res = OidcProvider::completeCallback($project_root, $base_dir, $code, $state);
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // Phase A.2 — Public Self-Registration, Email Verification & Password Reset
        // ---------------------------------------------------------------------

        if ($action === 'get_auth_policy') {
            return ['status' => 200, 'data' => [
                'success' => true,
                'policy'  => AuthSettings::getPublicPolicy($project_root)
            ]];
        }

        if ($action === 'inspect_invite') {
            $token = (string)($in['token'] ?? $in['invite'] ?? '');
            $res = RegistrationService::inspectInvite($project_root, $token);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'register_account') {
            $res = RegistrationService::registerAccount($project_root, $base_dir, $in, $lang);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'verify_email') {
            $token = (string)($in['token'] ?? '');
            $res = RegistrationService::verifyEmailToken($project_root, $base_dir, $token);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'resend_verification') {
            $email = (string)($in['email'] ?? '');
            $res = RegistrationService::resendVerification($project_root, $email, $lang);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'request_password_reset') {
            $email = (string)($in['email'] ?? '');
            $res = RegistrationService::requestPasswordReset($project_root, $email, $lang);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'confirm_password_reset') {
            $token = (string)($in['token'] ?? '');
            $newPwd = (string)($in['password'] ?? $in['new_password'] ?? '');
            $res = RegistrationService::confirmPasswordReset($project_root, $token, $newPwd);
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // Phase A.2 — Self-Service 2FA Management (Authenticated Multi-User)
        // ---------------------------------------------------------------------

        if ($action === 'begin_2fa_setup') {
            $cur = AuthManager::getCurrentUser();
            if (!$cur) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'A multi-user account session is required to configure 2FA.']];
            }
            $rlKey = 'auth_2fa_mgmt_' . (int)$cur['id'] . '_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($rlKey, 10, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            $curPwd = isset($in['current_password']) ? (string)$in['current_password'] : (isset($in['password']) ? (string)$in['password'] : null);
            $curCode = isset($in['current_totp_code']) ? (string)$in['current_totp_code'] : (isset($in['totp_code']) ? (string)$in['totp_code'] : null);
            $res = TotpManager::beginSetup($project_root, (int)$cur['id'], $curPwd, $curCode);
            if (empty($res['success']) && in_array((int)($res['status'] ?? 0), [401, 403], true)) {
                RateLimiter::increment($rlKey);
            } elseif (!empty($res['success'])) {
                RateLimiter::reset($rlKey);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'confirm_2fa_setup') {
            $cur = AuthManager::getCurrentUser();
            if (!$cur) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'A multi-user account session is required to confirm 2FA.']];
            }
            $rlKey = 'auth_2fa_mgmt_' . (int)$cur['id'] . '_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($rlKey, 10, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            $code = trim((string)($in['totp_code'] ?? $in['code'] ?? ''));
            $res = TotpManager::confirmSetup($project_root, (int)$cur['id'], $code);
            if (!empty($res['success']) && !empty($res['user'])) {
                $_SESSION['atelier_user'] = $res['user'];
                RateLimiter::reset($rlKey);
            } elseif (empty($res['success'])) {
                RateLimiter::increment($rlKey);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'disable_2fa') {
            $cur = AuthManager::getCurrentUser();
            $targetId = isset($in['user_id']) ? (int)$in['user_id'] : ($cur ? (int)$cur['id'] : 0);
            $isAdmin = AuthManager::isAdminLoggedIn();
            if ($targetId <= 0) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $adminBypass = $isAdmin && (!$cur || (int)$cur['id'] !== $targetId);
            if (!$adminBypass && (!$cur || (int)$cur['id'] !== $targetId)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            // Security (AUD-2026-18): Regular admins may never disable 2FA on superadmin accounts
            if ($adminBypass && !AuthManager::canManageTargetUser($project_root, $targetId)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'Only a superadmin may modify 2FA on a superadmin account.']];
            }
            $rlKey = 'auth_2fa_mgmt_' . ($cur ? (int)$cur['id'] : 0) . '_' . RateLimiter::getClientIp();
            if (!$adminBypass && !RateLimiter::check($rlKey, 10, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            $pwd = isset($in['password']) ? (string)$in['password'] : null;
            $totpCode = isset($in['code']) ? (string)$in['code'] : (isset($in['totp_code']) ? (string)$in['totp_code'] : null);
            $res = TotpManager::disable($project_root, $targetId, $pwd, $adminBypass, $totpCode);
            if (!empty($res['success']) && $cur && (int)$cur['id'] === $targetId && !empty($res['user'])) {
                $_SESSION['atelier_user'] = $res['user'];
                RateLimiter::reset($rlKey);
            } elseif (!$adminBypass && empty($res['success'])) {
                RateLimiter::increment($rlKey);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'regenerate_recovery_codes') {
            $cur = AuthManager::getCurrentUser();
            if (!$cur) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $rlKey = 'auth_2fa_mgmt_' . (int)$cur['id'] . '_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($rlKey, 10, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            $pwd = (string)($in['password'] ?? '');
            $res = TotpManager::regenerateRecoveryCodes($project_root, (int)$cur['id'], $pwd);
            if (!empty($res['success'])) {
                RateLimiter::reset($rlKey);
            } else {
                RateLimiter::increment($rlKey);
            }
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // Phase A.2 — Admin Auth Policy, Email/SMTP, Invites & Approvals
        // ---------------------------------------------------------------------

        if ($action === 'get_auth_settings') {
            // Security (SEC-2026-C01): Global auth policy, OIDC config, SMTP settings & outbox are SuperAdmin-only
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $allUsers = UserManager::listUsers($project_root);
            $pendingUsers = array_values(array_filter($allUsers, function ($u) {
                return strtolower((string)($u['approval_status'] ?? 'approved')) === 'pending';
            }));
            return ['status' => 200, 'data' => [
                'success'       => true,
                'settings'      => AuthSettings::getForAdminUi($project_root),
                'policy'        => AuthSettings::getPublicPolicy($project_root),
                'invites'       => RegistrationService::listInvites($project_root),
                'pending_users' => $pendingUsers,
                'outbox'        => Mailer::listOutbox($project_root, 15, true)
            ]];
        }

        if ($action === 'save_auth_settings') {
            // Security (SEC-2026-C01): Prevent regular admins from hijacking OIDC/SMTP/auth policy
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $payload = $in['settings'] ?? $in;
            if (is_string($payload)) {
                $payload = @json_decode($payload, true) ?: [];
            }
            $res = AuthSettings::save($project_root, is_array($payload) ? $payload : []);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'send_test_email') {
            // Security (SEC-2026-C01): Mail transport testing & redacted outbox inspection are SuperAdmin-only
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $to = trim((string)($in['email'] ?? $in['to'] ?? ''));
            $cfg = AuthSettings::load($project_root);
            $res = Mailer::sendTemplate($project_root, $to, 'test', [
                'brand' => (string)($cfg['mail_from_name'] ?? 'Atelier by GallusTech'),
                'link'  => AuthSettings::resolvePublicBaseUrl($cfg) . '/'
            ], $lang);
            return ['status' => !empty($res['success']) ? 200 : 400, 'data' => array_merge($res, [
                'outbox' => Mailer::listOutbox($project_root, 15, true)
            ])];
        }

        if ($action === 'list_invites') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            return ['status' => 200, 'data' => [
                'success' => true,
                'invites' => RegistrationService::listInvites($project_root)
            ]];
        }

        if ($action === 'create_invite') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = RegistrationService::createInvite($project_root, $in, $lang);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'revoke_invite') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $id = (int)($in['invite_id'] ?? $in['id'] ?? 0);
            $res = RegistrationService::revokeInvite($project_root, $id);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'approve_user') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $uid = (int)($in['user_id'] ?? $in['id'] ?? 0);
            // Security (SEC-2026-C02): Regular admins may never target superadmin accounts
            if (!AuthManager::canManageTargetUser($project_root, $uid)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = RegistrationService::approveUser($project_root, $base_dir, $uid, $lang);
            return ['status' => $res['status'], 'data' => $res];
        }

        if ($action === 'reject_user') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $uid = (int)($in['user_id'] ?? $in['id'] ?? 0);
            // Security (SEC-2026-C02): Regular admins may never reject/disable superadmin accounts
            if (!AuthManager::canManageTargetUser($project_root, $uid)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = RegistrationService::rejectUser($project_root, $uid);
            return ['status' => $res['status'], 'data' => $res];
        }

        // ---------------------------------------------------------------------
        // Existing Password, Permissions & Autostart Administration
        // ---------------------------------------------------------------------

        if ($action === 'change_password') {
            // Security (AUD-2026-05): Legacy root password rotation is strictly superadmin-only
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            $curUser = AuthManager::getCurrentUser();
            $rlKey = 'auth_chgpwd_' . ($curUser ? (int)$curUser['id'] : 0) . '_' . RateLimiter::getClientIp();
            if (!RateLimiter::check($rlKey, 5, 900)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }

            $current_pass = (string)($_POST['current_password'] ?? $raw_body['current_password'] ?? '');
            $new_pass     = (string)($_POST['new_password'] ?? $raw_body['new_password'] ?? '');

            $authCfg = AuthSettings::load($project_root);
            $minLen = max(6, (int)($authCfg['min_password_length'] ?? 8));
            if ($new_pass === '' || strlen($new_pass) < $minLen) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => __t('api.err_pwd_short')]];
            }

            // Multi-user superadmin rotates their own DB password (never silently creates legacy .admin_password_hash)
            if ($curUser && !empty($curUser['id'])) {
                $dbUser = UserManager::findById($project_root, (int)$curUser['id']);
                $dbHash = (string)($dbUser['password_hash'] ?? '');
                if ($dbHash === '' || !password_verify($current_pass, $dbHash)) {
                    RateLimiter::increment($rlKey);
                    return ['status' => 401, 'data' => ['success' => false, 'error' => __t('api.err_current_pwd_invalid')]];
                }
                $upd = UserManager::updateUser($project_root, (int)$curUser['id'], ['password' => $new_pass], $base_dir);
                if (!empty($upd['success'])) {
                    RateLimiter::reset($rlKey);
                    SessionRegistry::revokeOtherSessions($project_root, (int)$curUser['id']);
                    return ['status' => 200, 'data' => ['success' => true, 'message' => __t('api.msg_pwd_updated')]];
                }
                return ['status' => (int)($upd['status'] ?? 500), 'data' => ['success' => false, 'error' => (string)($upd['error'] ?? __t('api.err_pwd_save'))]];
            }

            // Legacy root-only installation (.admin_password_hash)
            $admin_hash = AuthManager::getPasswordHash('', $base_dir);
            if ($admin_hash === '' || !password_verify($current_pass, $admin_hash)) {
                RateLimiter::increment($rlKey);
                return ['status' => 401, 'data' => ['success' => false, 'error' => __t('api.err_current_pwd_invalid')]];
            }

            if (AuthManager::updatePasswordHash($new_pass, $base_dir)) {
                RateLimiter::reset($rlKey);
                SessionRegistry::revokeOtherSessions($project_root, null);
                return ['status' => 200, 'data' => ['success' => true, 'message' => __t('api.msg_pwd_updated')]];
            }

            return ['status' => 500, 'data' => ['success' => false, 'error' => __t('api.err_pwd_save')]];
        }

        if ($action === 'get_permissions') {
            $perms = PermissionsManager::loadPermissions($project_root);
            $roles = PermissionsManager::loadRoleMatrices($project_root);
            $effective = PermissionsManager::resolveEffectivePermissions($project_root);
            return ['status' => 200, 'data' => [
                'success'     => true,
                'permissions' => $perms,
                'roles'       => $roles,
                'effective'   => $effective,
                'keys'        => array_keys(PermissionsManager::DEFAULT_PERMISSIONS),
                'is_admin'    => AuthManager::isAdminLoggedIn()
            ]];
        }

        if ($action === 'save_permissions') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            $roles_in = $raw_body['roles'] ?? $_POST['roles'] ?? null;
            if (is_string($roles_in)) {
                $roles_in = json_decode($roles_in, true);
            }
            if (is_array($roles_in)) {
                $new_perms = ['roles' => $roles_in];
            } else {
                $new_perms = $raw_body['permissions'] ?? $_POST['permissions'] ?? [];
                if (is_string($new_perms)) {
                    $new_perms = json_decode($new_perms, true);
                }
            }
            if (!is_array($new_perms)) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => __t('api.err_invalid_data')]];
            }

            if (PermissionsManager::savePermissions($project_root, $new_perms)) {
                return ['status' => 200, 'data' => [
                    'success'     => true,
                    'message'     => __t('api.msg_permissions_saved'),
                    'permissions' => PermissionsManager::loadPermissions($project_root),
                    'roles'       => PermissionsManager::loadRoleMatrices($project_root)
                ]];
            }

            return ['status' => 500, 'data' => ['success' => false, 'error' => __t('api.err_permissions_save')]];
        }

        if ($action === 'get_autostart_settings') {
            $config = get_autostart_config($project_root);
            return ['status' => 200, 'data' => ['success' => true, 'autostart' => $config]];
        }

        if ($action === 'save_autostart_settings') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }

            $raw_autostart = $raw_body['autostart'] ?? $raw_body['config'] ?? $_POST['autostart'] ?? $_POST['config'] ?? null;
            if (is_string($raw_autostart)) {
                $raw_autostart = json_decode($raw_autostart, true);
            }

            if (!is_array($raw_autostart)) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => __t('api.err_invalid_data')]];
            }

            $saved = ConfigStore::set('autostart', $raw_autostart, $project_root);
            if ($saved) {
                return ['status' => 200, 'data' => ['success' => true, 'autostart' => $raw_autostart, 'message' => __t('settings.autostart_saved')]];
            }

            return ['status' => 500, 'data' => ['success' => false, 'error' => __t('settings.autostart_save_error')]];
        }

        return null;
    }
}
