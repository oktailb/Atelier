<?php
/**
 * Atelier by GallusTech - Zero-Dependency OpenID Connect (OIDC) SSO Client (`OidcProvider`)
 * Supports standard OIDC Discovery (`/.well-known/openid-configuration`), Authorization Code + PKCE (S256),
 * `state` & `nonce` validation, ID Token / UserInfo claims extraction, and optional JIT account provisioning.
 * Compatible with Authentik, Keycloak, Authelia, Google, Okta, Azure AD / Entra ID, Zitadel, etc.
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Data\AtelierStore;

class OidcProvider {

    /**
     * Generates a PKCE-protected OIDC authorization redirect URL and stores state/verifier/nonce in session.
     */
    public static function beginLogin(string $projectRoot): array {
        $cfg = AuthSettings::load($projectRoot);
        if (empty($cfg['oidc_enabled'])) {
            return ['success' => false, 'status' => 403, 'error' => 'SSO / OIDC is disabled by the administrator.'];
        }

        $issuer = rtrim(trim((string)($cfg['oidc_issuer_url'] ?? '')), '/');
        $clientId = trim((string)($cfg['oidc_client_id'] ?? ''));
        if ($issuer === '' || $clientId === '') {
            return ['success' => false, 'status' => 400, 'error' => 'OIDC issuer URL and Client ID must be configured.'];
        }

        $discovery = self::fetchDiscovery($issuer);
        if (empty($discovery['authorization_endpoint']) || empty($discovery['token_endpoint']) || empty($discovery['jwks_uri'])) {
            return ['success' => false, 'status' => 502, 'error' => 'Unable to load OIDC discovery document (missing authorization_endpoint, token_endpoint, or jwks_uri).'];
        }
        if (!self::isValidHttpUrl((string)$discovery['authorization_endpoint'])
            || !self::isValidHttpUrl((string)$discovery['token_endpoint'])
            || !self::isValidHttpUrl((string)$discovery['jwks_uri'])) {
            return ['success' => false, 'status' => 502, 'error' => 'OIDC discovery endpoints must all use valid HTTPS URLs.'];
        }

        AuthManager::ensureSessionStarted();
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $redirectUri = AuthSettings::resolvePublicBaseUrl($cfg) . '/?oidc_callback=1';
        $scopes = trim((string)($cfg['oidc_scopes'] ?? 'openid profile email')) ?: 'openid profile email';

        $_SESSION['atelier_oidc_state'] = [
            'state'          => $state,
            'nonce'          => $nonce,
            'code_verifier'  => $verifier,
            'redirect_uri'   => $redirectUri,
            'token_endpoint' => (string)$discovery['token_endpoint'],
            'jwks_uri'       => (string)$discovery['jwks_uri'],
            'userinfo_ep'    => (string)($discovery['userinfo_endpoint'] ?? ''),
            'expires_at'     => time() + 600
        ];

        $authUrl = (string)$discovery['authorization_endpoint'] . '?' . http_build_query([
            'response_type'         => 'code',
            'client_id'             => $clientId,
            'redirect_uri'          => $redirectUri,
            'scope'                 => $scopes,
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256'
        ]);

        return [
            'success'  => true,
            'status'   => 200,
            'auth_url' => $authUrl
        ];
    }

    /**
     * Completes an OIDC callback (`code` + `state`), exchanges token with PKCE verifier,
     * cryptographically verifies the `id_token` JWS against `jwks_uri` (SEC-2026-H14),
     * enforces local MFA policies (`webauthn_policy` / `totp_policy` / enrolled TOTP),
     * and authenticates (or JIT-provisions) the Atelier account.
     *
     * @param array<string, mixed> $testHooks Internal PHP-only callbacks for unit testing (never exposed to HTTP).
     */
    public static function completeCallback(string $projectRoot, string $mediaDir, string $code, string $state, array $testHooks = []): array {
        AuthManager::ensureSessionStarted();
        $saved = $_SESSION['atelier_oidc_state'] ?? null;
        unset($_SESSION['atelier_oidc_state']);

        if (!is_array($saved) || (int)($saved['expires_at'] ?? 0) < time()) {
            return ['success' => false, 'status' => 400, 'error' => 'SSO login session expired. Please try again.'];
        }
        if ($code === '' || $state === '' || !hash_equals((string)($saved['state'] ?? ''), $state)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid OIDC state parameter.'];
        }

        $cfg = AuthSettings::load($projectRoot);
        $tokenEp = (string)($saved['token_endpoint'] ?? '');
        $jwksUri = (string)($saved['jwks_uri'] ?? '');
        if ($tokenEp === '' || $jwksUri === '') {
            return ['success' => false, 'status' => 502, 'error' => 'OIDC token or JWKS endpoint unavailable.'];
        }

        $postFields = [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => (string)$saved['redirect_uri'],
            'client_id'     => (string)($cfg['oidc_client_id'] ?? ''),
            'code_verifier' => (string)$saved['code_verifier']
        ];
        if (!empty($cfg['oidc_client_secret'])) {
            $postFields['client_secret'] = (string)$cfg['oidc_client_secret'];
        }

        $tokenFetcher = (isset($testHooks['token_fetcher']) && is_callable($testHooks['token_fetcher']))
            ? $testHooks['token_fetcher']
            : null;
        $tokenResp = $tokenFetcher !== null ? $tokenFetcher($tokenEp, $postFields) : self::httpJsonPost($tokenEp, $postFields);
        // Security (AUD-2026-24): Always require an OIDC id_token (prevents bypassing iss/aud/exp/nonce/JWS validation)
        if (!is_array($tokenResp) || empty($tokenResp['id_token']) || !is_string($tokenResp['id_token'])) {
            return ['success' => false, 'status' => 401, 'error' => 'OIDC token exchange failed or omitted required id_token.'];
        }

        // Security (SEC-2026-H14): Fetch JWKS from discovery `jwks_uri` and cryptographically verify the ID token JWS
        $jwksFetcher = (isset($testHooks['jwks_fetcher']) && is_callable($testHooks['jwks_fetcher']))
            ? $testHooks['jwks_fetcher']
            : null;
        $jwks = $jwksFetcher !== null ? $jwksFetcher($jwksUri) : self::httpJsonGet($jwksUri);
        if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
            AuditLogger::log($projectRoot, 'oidc_jwks_fetch_failed', $jwksUri, 'failed', []);
            return ['success' => false, 'status' => 502, 'error' => 'Unable to load OIDC JWKS signing keys from issuer.'];
        }

        $verified = self::verifyIdToken($tokenResp['id_token'], $jwks, [
            'issuer'    => rtrim(trim((string)($cfg['oidc_issuer_url'] ?? '')), '/'),
            'client_id' => trim((string)($cfg['oidc_client_id'] ?? '')),
            'nonce'     => (string)($saved['nonce'] ?? '')
        ]);
        if (empty($verified['verified']) || !is_array($verified['claims'] ?? null)) {
            AuditLogger::log($projectRoot, 'oidc_id_token_rejected', (string)($cfg['oidc_issuer_url'] ?? 'oidc'), 'blocked', [
                'code'   => (string)($verified['code'] ?? 'invalid_id_token'),
                'reason' => (string)($verified['error'] ?? '')
            ]);
            return ['success' => false, 'status' => 401, 'error' => (string)($verified['error'] ?? 'OIDC ID token cryptographic verification failed.')];
        }

        $claims = $verified['claims'];
        if (!empty($tokenResp['access_token']) && !empty($saved['userinfo_ep'])) {
            $cleanAccessTok = preg_replace('/[\r\n\0]+/', '', (string)$tokenResp['access_token']);
            $userinfoFetcher = (isset($testHooks['userinfo_fetcher']) && is_callable($testHooks['userinfo_fetcher']))
                ? $testHooks['userinfo_fetcher']
                : null;
            $ui = $userinfoFetcher !== null
                ? $userinfoFetcher((string)$saved['userinfo_ep'], $cleanAccessTok)
                : self::httpJsonGet((string)$saved['userinfo_ep'], ['Authorization: Bearer ' . $cleanAccessTok]);
            if (is_array($ui)) {
                // OIDC Core §5.3.4: UserInfo `sub` MUST match verified ID token `sub` if returned
                $idSub = (string)($claims['sub'] ?? '');
                $uiSub = isset($ui['sub']) ? (string)$ui['sub'] : '';
                if ($uiSub === '' || ($idSub !== '' && hash_equals($idSub, $uiSub))) {
                    // Never allow UserInfo to overwrite cryptographically verified token security claims
                    unset($ui['iss'], $ui['aud'], $ui['azp'], $ui['exp'], $ui['iat'], $ui['nbf'], $ui['nonce'], $ui['sub']);
                    $claims = array_merge($claims, $ui);
                }
            }
        }

        $resolved = self::resolveExistingUserFromClaims($projectRoot, $claims);
        if (!empty($resolved['blocked'])) {
            AuditLogger::log($projectRoot, 'oidc_login_blocked_superadmin', (string)($resolved['email'] ?? 'oidc'), 'denied', [
                'username' => (string)($resolved['blocked_username'] ?? ''),
                'reason'   => 'superadmin_email_autolink_forbidden'
            ]);
            return [
                'success' => false,
                'status'  => (int)($resolved['status'] ?? 403),
                'error'   => (string)($resolved['error'] ?? 'OIDC automatic linking onto SuperAdmin accounts is forbidden.')
            ];
        }

        $email = (string)$resolved['email'];
        $preferred = (string)$resolved['preferred'];
        $displayName = (string)$resolved['display_name'];
        $user = is_array($resolved['user']) ? $resolved['user'] : null;

        if (!$user) {
            if (empty($cfg['oidc_auto_create'])) {
                return ['success' => false, 'status' => 403, 'error' => 'No matching local account found and SSO auto-provisioning is disabled.'];
            }
            if ($email !== '' && !AuthSettings::isEmailDomainAllowed($email, $cfg)) {
                return ['success' => false, 'status' => 403, 'error' => 'Your SSO email domain is not allowed on this server.'];
            }
            $slug = UserManager::sanitizeUsername($preferred ?: ('sso_' . substr(hash('sha256', (string)($claims['sub'] ?? random_bytes(8))), 0, 8)));
            if (UserManager::findByUsername($projectRoot, $slug) !== null) {
                $slug .= '_' . random_int(100, 999);
            }
            $created = UserManager::createUser($projectRoot, $mediaDir, [
                'username'          => $slug,
                'display_name'      => $displayName !== '' ? $displayName : $slug,
                'email'             => $email,
                'password'          => bin2hex(random_bytes(24)),
                'role'              => 'user',
                'quota_bytes'       => max(0, (int)($cfg['default_quota_mb'] ?? 0)) * 1024 * 1024,
                'is_active'         => 1,
                'approval_status'   => 'approved',
                // SEC-2026-L03: Only mark email_verified_at when the IdP explicitly asserts email_verified === true
                'email_verified_at' => (($claims['email_verified'] ?? null) === true) ? time() : null,
                'create_home'       => true
            ]);
            if (empty($created['success'])) {
                return $created;
            }
            $user = UserManager::findById($projectRoot, (int)$created['user']['id']);
        }

        if (empty($user['is_active'])) {
            return ['success' => false, 'status' => 403, 'error' => 'Account is disabled.'];
        }

        // Security (SEC-2026-H14): Enforce local MFA policies (webauthn_policy, enrolled TOTP & totp_policy) on OIDC login
        $userRole = (string)($user['role'] ?? 'user');
        $webauthnRequired = WebAuthnService::isRequiredForRole($projectRoot, $userRole);
        $hasPasskey = $webauthnRequired ? WebAuthnService::hasEnrolledCredential($projectRoot, (int)$user['id']) : false;
        if ($webauthnRequired && $hasPasskey) {
            AuditLogger::log($projectRoot, 'oidc_login_webauthn_required', (string)($user['home_dir'] ?? ''), 'blocked', [
                'username' => (string)($user['username'] ?? ''),
                'role'     => $userRole
            ]);
            return [
                'success'           => false,
                'status'            => 403,
                'code'              => 'webauthn_required',
                'requires_webauthn' => true,
                'username'          => (string)($user['username'] ?? ''),
                'error'             => 'Passkey (FIDO2) authentication is required by instance hardening policy. Please sign in with your Passkey.'
            ];
        }

        $has2fa = TotpManager::isActiveForUser($user);
        $totpRequired = AuthSettings::isTotpRequiredForRole($userRole, $cfg);

        if ($has2fa) {
            AuthManager::ensureSessionStarted();
            $_SESSION['atelier_2fa_pending'] = [
                'user_id'    => (int)$user['id'],
                'mode'       => 'verify',
                'expires_at' => time() + 300
            ];
            AuditLogger::log($projectRoot, 'oidc_login_2fa_challenge', (string)($user['home_dir'] ?? ''), 'pending', [
                'username' => (string)($user['username'] ?? '')
            ]);
            return [
                'success'      => false,
                'status'       => 200,
                'requires_2fa' => true,
                'username'     => (string)($user['username'] ?? '')
            ];
        }

        if ($totpRequired && ($cfg['totp_policy'] ?? 'optional') !== 'disabled') {
            AuthManager::ensureSessionStarted();
            $_SESSION['atelier_2fa_pending'] = [
                'user_id'    => (int)$user['id'],
                'mode'       => 'setup',
                'expires_at' => time() + 600
            ];
            $setup = TotpManager::beginSetup($projectRoot, (int)$user['id']);
            AuditLogger::log($projectRoot, 'oidc_login_2fa_setup_required', (string)($user['home_dir'] ?? ''), 'pending', [
                'username' => (string)($user['username'] ?? '')
            ]);
            return [
                'success'            => false,
                'status'             => 200,
                'requires_2fa_setup' => true,
                'username'           => (string)($user['username'] ?? ''),
                'setup'              => $setup
            ];
        }

        $store = AtelierStore::forRoot($projectRoot);
        $now = time();
        $store->update('users', ['last_login_at' => $now], ['id' => (int)$user['id']]);
        $user['last_login_at'] = $now;

        $sanitized = UserManager::sanitizeUserForOutput($user);
        unset($_SESSION['atelier_2fa_pending']);
        AuthManager::loginUserSession($sanitized, $projectRoot);
        AuditLogger::log($projectRoot, 'oidc_login', $sanitized['home_dir'], 'ok', ['username' => $sanitized['username']]);

        return [
            'success'                      => true,
            'status'                       => 200,
            'user'                         => $sanitized,
            'is_admin'                     => AuthManager::isAdminLoggedIn(),
            'mounted_volumes'              => ShareManager::getMountedVolumesForCurrentUser($mediaDir),
            'webauthn_enrollment_required' => $webauthnRequired,
            'csrf_token'                   => get_csrf_token()
        ];
    }

    /**
     * Resolves an existing local account from verified OIDC claims while preventing
     * automatic privilege escalation onto SuperAdmin accounts (SEC-2026-C01 / SEC-AUD-15 / AUD-2026-24).
     */
    public static function resolveExistingUserFromClaims(string $projectRoot, array $claims): array {
        $email = strtolower(trim((string)($claims['email'] ?? '')));
        // Require explicit email_verified === true before linking an existing local account by email (SEC-AUD-15)
        $rawEv = $claims['email_verified'] ?? false;
        $emailVerified = ($rawEv === true || $rawEv === 1 || $rawEv === '1' || $rawEv === 'true');
        $preferred = (string)($claims['preferred_username'] ?? $claims['nickname'] ?? '');
        if ($preferred === '' && $email !== '') {
            $preferred = explode('@', $email)[0];
        }
        $displayName = trim((string)($claims['name'] ?? $preferred));

        $user = null;
        if ($email !== '' && $emailVerified) {
            $candidate = UserManager::findByEmail($projectRoot, $email);
            if (is_array($candidate)) {
                $candRole = strtolower((string)($candidate['role'] ?? 'user'));
                // Security (SEC-2026-C01): Never allow automatic OIDC email linking onto SuperAdmin accounts
                if ($candRole === 'superadmin') {
                    return [
                        'blocked'          => true,
                        'status'           => 403,
                        'error'            => 'OIDC automatic linking onto SuperAdmin accounts is forbidden. Sign in with local credentials or a Passkey.',
                        'blocked_username' => (string)($candidate['username'] ?? ''),
                        'user'             => null,
                        'email'            => $email,
                        'email_verified'   => $emailVerified,
                        'preferred'        => $preferred,
                        'display_name'     => $displayName
                    ];
                }
                $user = $candidate;
            }
        }

        if (!$user && $email === '' && $preferred !== '') {
            // Security (AUD-2026-24): Never auto-link OIDC by preferred_username alone onto admin/superadmin accounts
            $candidate = UserManager::findByUsername($projectRoot, $preferred);
            $candRole = strtolower((string)($candidate['role'] ?? 'user'));
            if ($candidate && empty($candidate['email']) && !in_array($candRole, ['admin', 'superadmin'], true)) {
                $user = $candidate;
            }
        }

        return [
            'blocked'          => false,
            'status'           => 200,
            'error'            => '',
            'blocked_username' => '',
            'user'             => $user,
            'email'            => $email,
            'email_verified'   => $emailVerified,
            'preferred'        => $preferred,
            'display_name'     => $displayName
        ];
    }

    /**
     * Allowed asymmetric JWS algorithms for OIDC ID Token verification (SEC-2026-H14).
     * Explicitly excludes `none` and all symmetric HMAC `HS*` algorithms.
     */
    private const ALLOWED_JWS_ALGS = ['RS256', 'RS384', 'RS512', 'ES256', 'ES384', 'ES512', 'EdDSA'];

    /**
     * Cryptographically verifies an OIDC ID Token JWS against a trusted JWKS keyset
     * and validates standard OIDC claims (`exp`, `nbf`, `iat`, `iss`, `aud`, `azp`, `nonce`, `sub`).
     *
     * @param array<string, mixed> $jwks
     * @param array<string, mixed> $expectations
     * @return array{verified: bool, code: string, error: string, alg?: string, claims?: array<string, mixed>}
     */
    public static function verifyIdToken(string $jwt, array $jwks, array $expectations = []): array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
            return ['verified' => false, 'code' => 'malformed_jwt', 'error' => 'Malformed OIDC ID token (3 non-empty JWS segments required).'];
        }

        $headerRaw = self::base64UrlDecode($parts[0]);
        $payloadRaw = self::base64UrlDecode($parts[1]);
        $sigRaw = self::base64UrlDecode($parts[2]);
        if ($headerRaw === null || $payloadRaw === null || $sigRaw === null || $sigRaw === '') {
            return ['verified' => false, 'code' => 'invalid_base64url', 'error' => 'Invalid base64url encoding in OIDC ID token.'];
        }

        $header = json_decode($headerRaw, true);
        $claims = json_decode($payloadRaw, true);
        if (!is_array($header) || !is_array($claims)) {
            return ['verified' => false, 'code' => 'invalid_json', 'error' => 'Invalid JSON in OIDC ID token header or payload.'];
        }

        // Reject embedded key injection headers (`jwk`, `jku`, `x5u`)
        if (isset($header['jwk']) || isset($header['jku']) || isset($header['x5u'])) {
            return ['verified' => false, 'code' => 'embedded_key_rejected', 'error' => 'OIDC ID token embedded key headers (jwk/jku/x5u) are forbidden.'];
        }

        $alg = isset($header['alg']) && is_string($header['alg']) ? trim($header['alg']) : '';
        if (!in_array($alg, self::ALLOWED_JWS_ALGS, true)) {
            return ['verified' => false, 'code' => 'disallowed_alg', 'error' => 'Unsupported or insecure OIDC JWT algorithm rejected (none/HS* forbidden).'];
        }

        $keys = is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [];
        if (empty($keys)) {
            return ['verified' => false, 'code' => 'empty_jwks', 'error' => 'No signing keys found in issuer JWKS.'];
        }

        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : '';
        $candidates = [];
        foreach ($keys as $jwk) {
            if (!is_array($jwk)) {
                continue;
            }
            if (isset($jwk['use']) && is_string($jwk['use']) && strtolower($jwk['use']) !== 'sig') {
                continue;
            }
            if (isset($jwk['alg']) && is_string($jwk['alg']) && $jwk['alg'] !== '' && $jwk['alg'] !== $alg) {
                continue;
            }
            if ($kid !== '') {
                $jwkKid = isset($jwk['kid']) && is_string($jwk['kid']) ? $jwk['kid'] : '';
                if ($jwkKid !== $kid) {
                    continue;
                }
            }
            $candidates[] = $jwk;
            if (count($candidates) >= 16) {
                break;
            }
        }

        if (empty($candidates)) {
            return ['verified' => false, 'code' => 'no_matching_jwk', 'error' => 'No matching signing key found in issuer JWKS for token kid/alg.'];
        }

        $signingInput = $parts[0] . '.' . $parts[1];
        $sigVerified = false;
        foreach ($candidates as $jwk) {
            if (self::verifyJwsSignatureWithJwk($signingInput, $sigRaw, $alg, $jwk)) {
                $sigVerified = true;
                break;
            }
        }
        if (!$sigVerified) {
            return ['verified' => false, 'code' => 'invalid_signature', 'error' => 'OIDC ID token cryptographic signature verification failed.'];
        }

        // Claims validation (strictly AFTER cryptographic signature succeeds)
        $now = isset($expectations['now']) ? (int)$expectations['now'] : time();
        if (!isset($claims['exp']) || !is_numeric($claims['exp']) || $now > ((int)$claims['exp'] + 60)) {
            return ['verified' => false, 'code' => 'token_expired', 'error' => 'OIDC ID token is missing or expired.'];
        }
        if (isset($claims['nbf']) && (!is_numeric($claims['nbf']) || ($now + 60) < (int)$claims['nbf'])) {
            return ['verified' => false, 'code' => 'token_not_yet_valid', 'error' => 'OIDC ID token is not yet valid (nbf).'];
        }
        if (isset($claims['iat']) && (!is_numeric($claims['iat']) || (int)$claims['iat'] > ($now + 300))) {
            return ['verified' => false, 'code' => 'token_future_iat', 'error' => 'OIDC ID token iat claim is in the future.'];
        }
        if (!isset($claims['sub']) || !is_string($claims['sub']) || trim($claims['sub']) === '') {
            return ['verified' => false, 'code' => 'missing_sub', 'error' => 'OIDC ID token is missing required sub claim.'];
        }

        $expectedIssuer = rtrim(trim((string)($expectations['issuer'] ?? '')), '/');
        if ($expectedIssuer !== '') {
            $tokenIssuer = rtrim(trim((string)($claims['iss'] ?? '')), '/');
            if ($tokenIssuer === '' || !hash_equals($expectedIssuer, $tokenIssuer)) {
                return ['verified' => false, 'code' => 'issuer_mismatch', 'error' => 'OIDC token issuer mismatch.'];
            }
        }

        $expectedClient = trim((string)($expectations['client_id'] ?? ''));
        if ($expectedClient !== '') {
            if (!isset($claims['aud'])) {
                return ['verified' => false, 'code' => 'audience_missing', 'error' => 'OIDC token audience missing.'];
            }
            $audList = is_array($claims['aud']) ? $claims['aud'] : [(string)$claims['aud']];
            $audMatch = false;
            foreach ($audList as $a) {
                if (is_string($a) && hash_equals($expectedClient, $a)) {
                    $audMatch = true;
                    break;
                }
            }
            if (!$audMatch) {
                return ['verified' => false, 'code' => 'audience_mismatch', 'error' => 'OIDC token audience mismatch.'];
            }
            if (is_array($claims['aud']) && count($claims['aud']) > 1 && isset($claims['azp'])) {
                if (!is_string($claims['azp']) || !hash_equals($expectedClient, $claims['azp'])) {
                    return ['verified' => false, 'code' => 'azp_mismatch', 'error' => 'OIDC token authorized party (azp) mismatch.'];
                }
            }
        }

        $expectedNonce = (string)($expectations['nonce'] ?? '');
        if ($expectedNonce !== '') {
            if (!isset($claims['nonce']) || !is_string($claims['nonce']) || !hash_equals($expectedNonce, $claims['nonce'])) {
                return ['verified' => false, 'code' => 'nonce_mismatch', 'error' => 'OIDC nonce missing or mismatch.'];
            }
        }

        return [
            'verified' => true,
            'code'     => 'ok',
            'error'    => '',
            'alg'      => $alg,
            'claims'   => $claims
        ];
    }

    /**
     * Verifies a single JWS signature against a candidate JWK (RSA, ECDSA P-256/P-384/P-521, Ed25519).
     *
     * @param array<string, mixed> $jwk
     */
    private static function verifyJwsSignatureWithJwk(string $signingInput, string $sigRaw, string $alg, array $jwk): bool {
        $kty = isset($jwk['kty']) && is_string($jwk['kty']) ? strtoupper($jwk['kty']) : '';

        if ($alg === 'EdDSA') {
            $crv = isset($jwk['crv']) && is_string($jwk['crv']) ? $jwk['crv'] : '';
            if ($kty !== 'OKP' || $crv !== 'Ed25519' || !function_exists('sodium_crypto_sign_verify_detached')) {
                return false;
            }
            $xBin = isset($jwk['x']) && is_string($jwk['x']) ? self::base64UrlDecode($jwk['x']) : null;
            if ($xBin === null || strlen($xBin) !== 32 || strlen($sigRaw) !== 64) {
                return false;
            }
            try {
                return sodium_crypto_sign_verify_detached($sigRaw, $signingInput, $xBin);
            } catch (\Throwable $e) {
                return false;
            }
        }

        if (!function_exists('openssl_verify') || !function_exists('openssl_pkey_get_public')) {
            return false;
        }

        if (in_array($alg, ['RS256', 'RS384', 'RS512'], true)) {
            if ($kty !== 'RSA') {
                return false;
            }
            $pem = self::rsaJwkToPem($jwk);
            if ($pem === null) {
                return false;
            }
            $pubKey = @openssl_pkey_get_public($pem);
            if ($pubKey === false) {
                return false;
            }
            $hashAlg = $alg === 'RS512' ? OPENSSL_ALGO_SHA512 : ($alg === 'RS384' ? OPENSSL_ALGO_SHA384 : OPENSSL_ALGO_SHA256);
            return @openssl_verify($signingInput, $sigRaw, $pubKey, $hashAlg) === 1;
        }

        if (in_array($alg, ['ES256', 'ES384', 'ES512'], true)) {
            if ($kty !== 'EC') {
                return false;
            }
            $curveMap = [
                'ES256' => ['crv' => 'P-256', 'len' => 32, 'oid' => "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07", 'hash' => OPENSSL_ALGO_SHA256],
                'ES384' => ['crv' => 'P-384', 'len' => 48, 'oid' => "\x06\x05\x2b\x81\x04\x00\x22",             'hash' => OPENSSL_ALGO_SHA384],
                'ES512' => ['crv' => 'P-521', 'len' => 66, 'oid' => "\x06\x05\x2b\x81\x04\x00\x23",             'hash' => OPENSSL_ALGO_SHA512],
            ];
            $spec = $curveMap[$alg];
            if (($jwk['crv'] ?? '') !== $spec['crv']) {
                return false;
            }
            $pem = self::ecJwkToPem($jwk, $spec['len'], $spec['oid']);
            if ($pem === null) {
                return false;
            }
            $derSig = self::ecdsaRawToDer($sigRaw, $spec['len']);
            if ($derSig === null) {
                return false;
            }
            $pubKey = @openssl_pkey_get_public($pem);
            if ($pubKey === false) {
                return false;
            }
            return @openssl_verify($signingInput, $derSig, $pubKey, $spec['hash']) === 1;
        }

        return false;
    }

    /**
     * Converts an RSA JWK (`n`, `e`) into a SubjectPublicKeyInfo PEM public key (requires >= 2048-bit modulus).
     *
     * @param array<string, mixed> $jwk
     */
    private static function rsaJwkToPem(array $jwk): ?string {
        $n = isset($jwk['n']) && is_string($jwk['n']) ? self::base64UrlDecode($jwk['n']) : null;
        $e = isset($jwk['e']) && is_string($jwk['e']) ? self::base64UrlDecode($jwk['e']) : null;
        if ($n === null || $e === null || strlen($n) < 256 || strlen($e) < 1) {
            return null;
        }
        $rsaPubKey = self::asn1Tag(0x30, self::asn1Integer($n) . self::asn1Integer($e));
        $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spki = self::asn1Tag(0x30, $algId . self::asn1Tag(0x03, "\x00" . $rsaPubKey));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Converts an EC JWK (`crv`, `x`, `y`) into a SubjectPublicKeyInfo PEM public key.
     *
     * @param array<string, mixed> $jwk
     */
    private static function ecJwkToPem(array $jwk, int $coordLen, string $curveOidDer): ?string {
        $x = isset($jwk['x']) && is_string($jwk['x']) ? self::base64UrlDecode($jwk['x']) : null;
        $y = isset($jwk['y']) && is_string($jwk['y']) ? self::base64UrlDecode($jwk['y']) : null;
        if ($x === null || $y === null || strlen($x) !== $coordLen || strlen($y) !== $coordLen) {
            return null;
        }
        $ecPoint = "\x04" . $x . $y;
        $algId = self::asn1Tag(0x30, "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01" . $curveOidDer);
        $spki = self::asn1Tag(0x30, $algId . self::asn1Tag(0x03, "\x00" . $ecPoint));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Converts a JWS IEEE P1363 ECDSA signature (`R || S`) to ASN.1 DER (`SEQUENCE(INTEGER R, INTEGER S)`).
     */
    private static function ecdsaRawToDer(string $rawSig, int $coordLen): ?string {
        if (strlen($rawSig) !== ($coordLen * 2)) {
            return null;
        }
        $r = substr($rawSig, 0, $coordLen);
        $s = substr($rawSig, $coordLen, $coordLen);
        if (ltrim($r, "\x00") === '' || ltrim($s, "\x00") === '') {
            return null;
        }
        return self::asn1Tag(0x30, self::asn1Integer($r) . self::asn1Integer($s));
    }

    private static function asn1Length(int $len): string {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = '';
        $tmp = $len;
        while ($tmp > 0) {
            $bytes = chr($tmp & 0xFF) . $bytes;
            $tmp >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function asn1Tag(int $tag, string $content): string {
        return chr($tag) . self::asn1Length(strlen($content)) . $content;
    }

    private static function asn1Integer(string $unsignedBytes): string {
        $trimmed = ltrim($unsignedBytes, "\x00");
        if ($trimmed === '') {
            $trimmed = "\x00";
        } elseif ((ord($trimmed[0]) & 0x80) !== 0) {
            $trimmed = "\x00" . $trimmed;
        }
        return self::asn1Tag(0x02, $trimmed);
    }

    private static function base64UrlDecode(string $input): ?string {
        if ($input === '' || preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $input) !== 1) {
            return null;
        }
        $b64 = strtr($input, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($b64, true);
        return is_string($decoded) ? $decoded : null;
    }

    /**
     * Unverified base64url JWT payload inspector (diagnostic/test helper only).
     * Authentication flows MUST ALWAYS use `verifyIdToken()` against issuer JWKS (SEC-2026-H14).
     */
    public static function decodeJwtPayload(string $jwt): array {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return [];
        }
        $raw = self::base64UrlDecode($parts[1]);
        if ($raw === null) {
            return [];
        }
        $decoded = @json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function fetchDiscovery(string $issuer): array {
        $url = rtrim($issuer, '/') . '/.well-known/openid-configuration';
        $data = self::httpJsonGet($url);
        return is_array($data) ? $data : [];
    }

    private static function isValidHttpUrl(string $url): bool {
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return false;
        }
        // Security (AUD-2026-24): Require HTTPS for OIDC issuer/token/userinfo endpoints
        if (!preg_match('#^https://#i', $url)) {
            return false;
        }
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private static function httpJsonGet(string $url, array $headers = []): ?array {
        if (!self::isValidHttpUrl($url)) {
            return null;
        }
        $res = \Atelier\Kernel\Security\UrlValidator::safeCurlFetch($url, [
            'method'           => 'GET',
            'headers'          => array_merge(['Accept: application/json'], $headers),
            'timeout'          => 10,
            'connect_timeout'  => 5,
            'follow_redirects' => false,
            'max_bytes'        => 512 * 1024
        ]);
        if (empty($res['success']) || !is_string($res['body'] ?? null)) {
            return null;
        }
        $decoded = @json_decode($res['body'], true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function httpJsonPost(string $url, array $fields): ?array {
        if (!self::isValidHttpUrl($url)) {
            return null;
        }
        $res = \Atelier\Kernel\Security\UrlValidator::safeCurlFetch($url, [
            'method'           => 'POST',
            'headers'          => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            'body'             => http_build_query($fields),
            'timeout'          => 10,
            'connect_timeout'  => 5,
            'follow_redirects' => false,
            'max_bytes'        => 512 * 1024
        ]);
        if (empty($res['success']) || !is_string($res['body'] ?? null)) {
            return null;
        }
        $decoded = @json_decode($res['body'], true);
        return is_array($decoded) ? $decoded : null;
    }
}
