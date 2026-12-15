<?php
/**
 * Atelier by GallusTech - Authentication, Self-Registration, Email & 2FA Policy Settings
 * Persisted in `<storage>/auth_settings.json` with secure-by-default settings.
 * Sensitive credentials (`smtp_password`) are never leaked to the browser UI.
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Config\ConfigStore;

class AuthSettings {

    public const VALID_REGISTRATION_MODES = ['disabled', 'invite_only', 'approval', 'open'];
    public const VALID_TOTP_POLICIES      = ['disabled', 'optional', 'required_admins', 'required_all'];
    public const VALID_MAIL_DRIVERS       = ['outbox_log', 'php_mail', 'smtp'];
    public const VALID_SMTP_ENCRYPTIONS   = ['tls', 'ssl', 'none'];

    public static function defaults(): array {
        return [
            'registration_mode'          => 'disabled',
            'require_email_verification' => true,
            'allow_password_reset'       => true,
            'email_verify_ttl_hours'     => 24,
            'password_reset_ttl_minutes' => 60,
            'invite_ttl_days'            => 7,
            'min_password_length'        => 8,
            'allowed_email_domains'      => [],
            'blocked_email_domains'      => [],
            'default_quota_mb'           => 0,
            'default_group_ids'          => [],
            'totp_policy'                => 'optional',
            'totp_issuer'                => 'Atelier by GallusTech',
            'mail_driver'                => 'outbox_log',
            'smtp_host'                  => '',
            'smtp_port'                  => 587,
            'smtp_encryption'            => 'tls',
            'smtp_username'              => '',
            'smtp_password'              => '',
            'mail_from_email'            => 'noreply@localhost',
            'mail_from_name'             => 'Atelier by GallusTech',
            'public_base_url'            => '',
            'trusted_proxies'            => [],
            'oidc_enabled'               => false,
            'oidc_provider_name'         => 'SSO',
            'oidc_issuer_url'            => '',
            'oidc_client_id'             => '',
            'oidc_client_secret'         => '',
            'oidc_scopes'                => 'openid profile email',
            'oidc_auto_create'           => false
        ];
    }

    public static function getFilePath(string $baseOrRoot): string {
        $root = ConfigStore::resolveRoot($baseOrRoot);
        $storageDir = ConfigStore::getStorageDir($root);
        return $storageDir . '/auth_settings.json';
    }

    /**
     * Loads full internal settings (including smtp_password for server-side Mailer use only).
     */
    public static function load(string $baseOrRoot): array {
        $defaults = self::defaults();
        $path = self::getFilePath($baseOrRoot);
        if (!file_exists($path)) {
            return $defaults;
        }
        $raw = @file_get_contents($path);
        $decoded = @json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $merged = array_merge($defaults, $decoded);
        $root = ConfigStore::resolveRoot($baseOrRoot);
        foreach (['smtp_password', 'oidc_client_secret'] as $secretKey) {
            if (isset($merged[$secretKey]) && is_string($merged[$secretKey]) && strpos($merged[$secretKey], 'enc:') === 0) {
                $dec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($root, substr($merged[$secretKey], 4));
                $merged[$secretKey] = isset($dec['v']) ? (string)$dec['v'] : '';
            }
        }
        return $merged;
    }

    /**
     * Returns settings safe to expose to the Admin Settings UI (masks smtp_password).
     */
    public static function getForAdminUi(string $baseOrRoot): array {
        $cfg = self::load($baseOrRoot);
        $hasPwd = isset($cfg['smtp_password']) && (string)$cfg['smtp_password'] !== '';
        $hasOidcSecret = isset($cfg['oidc_client_secret']) && (string)$cfg['oidc_client_secret'] !== '';
        unset($cfg['smtp_password'], $cfg['oidc_client_secret']);
        $cfg['smtp_password_set'] = $hasPwd;
        $cfg['oidc_client_secret_set'] = $hasOidcSecret;
        return $cfg;
    }

    /**
     * Returns minimal public policy safe to inject into `window.ATELIER_AUTH_POLICY` for guests.
     */
    public static function getPublicPolicy(string $baseOrRoot): array {
        $cfg = self::load($baseOrRoot);
        return [
            'registration_mode'          => (string)$cfg['registration_mode'],
            'registration_enabled'       => $cfg['registration_mode'] !== 'disabled',
            'invite_required'            => $cfg['registration_mode'] === 'invite_only',
            'approval_required'          => $cfg['registration_mode'] === 'approval',
            'require_email_verification' => !empty($cfg['require_email_verification']),
            'allow_password_reset'       => !empty($cfg['allow_password_reset']),
            'min_password_length'        => max(6, (int)$cfg['min_password_length']),
            'totp_policy'                => (string)$cfg['totp_policy'],
            'totp_enabled'               => $cfg['totp_policy'] !== 'disabled',
            'oidc_enabled'               => !empty($cfg['oidc_enabled']) && !empty($cfg['oidc_issuer_url']) && !empty($cfg['oidc_client_id']),
            'oidc_provider_name'         => (string)($cfg['oidc_provider_name'] ?? 'SSO')
        ];
    }

    /**
     * Normalizes a list of domains (from array or comma/newline-separated string).
     *
     * @param mixed $raw
     */
    public static function normalizeDomainList($raw): array {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,;]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach ($raw as $item) {
            $d = ltrim(strtolower(trim((string)$item)), '@.');
            if ($d !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)) {
                $clean[$d] = true;
            }
        }
        return array_keys($clean);
    }

    /**
     * Validates and atomically persists updated auth settings.
     */
    public static function save(string $baseOrRoot, array $input): array {
        $current = self::load($baseOrRoot);
        $next = $current;

        if (isset($input['registration_mode'])) {
            $mode = strtolower(trim((string)$input['registration_mode']));
            if (in_array($mode, self::VALID_REGISTRATION_MODES, true)) {
                $next['registration_mode'] = $mode;
            }
        }
        if (array_key_exists('require_email_verification', $input)) {
            $next['require_email_verification'] = filter_var($input['require_email_verification'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('allow_password_reset', $input)) {
            $next['allow_password_reset'] = filter_var($input['allow_password_reset'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($input['email_verify_ttl_hours'])) {
            $next['email_verify_ttl_hours'] = max(1, min(168, (int)$input['email_verify_ttl_hours']));
        }
        if (isset($input['password_reset_ttl_minutes'])) {
            $next['password_reset_ttl_minutes'] = max(10, min(1440, (int)$input['password_reset_ttl_minutes']));
        }
        if (isset($input['invite_ttl_days'])) {
            $next['invite_ttl_days'] = max(1, min(90, (int)$input['invite_ttl_days']));
        }
        if (isset($input['min_password_length'])) {
            $next['min_password_length'] = max(6, min(64, (int)$input['min_password_length']));
        }
        if (array_key_exists('allowed_email_domains', $input)) {
            $next['allowed_email_domains'] = self::normalizeDomainList($input['allowed_email_domains']);
        }
        if (array_key_exists('blocked_email_domains', $input)) {
            $next['blocked_email_domains'] = self::normalizeDomainList($input['blocked_email_domains']);
        }
        if (isset($input['default_quota_mb'])) {
            $next['default_quota_mb'] = max(0, (int)$input['default_quota_mb']);
        }
        if (isset($input['default_group_ids']) && is_array($input['default_group_ids'])) {
            $next['default_group_ids'] = array_values(array_unique(array_filter(array_map('intval', $input['default_group_ids']), function ($v) {
                return $v > 0;
            })));
        }
        if (isset($input['totp_policy'])) {
            $pol = strtolower(trim((string)$input['totp_policy']));
            if (in_array($pol, self::VALID_TOTP_POLICIES, true)) {
                $next['totp_policy'] = $pol;
            }
        }
        if (isset($input['totp_issuer'])) {
            $issuer = trim(preg_replace('/[\r\n:]+/', ' ', (string)$input['totp_issuer']));
            if ($issuer !== '') {
                $next['totp_issuer'] = substr($issuer, 0, 60);
            }
        }
        if (isset($input['mail_driver'])) {
            $drv = strtolower(trim((string)$input['mail_driver']));
            if (in_array($drv, self::VALID_MAIL_DRIVERS, true)) {
                $next['mail_driver'] = $drv;
            }
        }
        if (isset($input['smtp_host'])) {
            $next['smtp_host'] = trim((string)$input['smtp_host']);
        }
        if (isset($input['smtp_port'])) {
            $next['smtp_port'] = max(1, min(65535, (int)$input['smtp_port']));
        }
        if (isset($input['smtp_encryption'])) {
            $enc = strtolower(trim((string)$input['smtp_encryption']));
            if (in_array($enc, self::VALID_SMTP_ENCRYPTIONS, true)) {
                $next['smtp_encryption'] = $enc;
            }
        }
        if (isset($input['smtp_username'])) {
            $next['smtp_username'] = trim((string)$input['smtp_username']);
        }
        // Preserve existing SMTP password unless explicitly changed or cleared
        if (!empty($input['clear_smtp_password'])) {
            $next['smtp_password'] = '';
        } elseif (isset($input['smtp_password']) && (string)$input['smtp_password'] !== '') {
            $next['smtp_password'] = (string)$input['smtp_password'];
        }
        if (isset($input['mail_from_email'])) {
            $from = trim((string)$input['mail_from_email']);
            if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL)) {
                $next['mail_from_email'] = $from;
            }
        }
        if (isset($input['mail_from_name'])) {
            $name = trim(preg_replace('/[\r\n]+/', ' ', (string)$input['mail_from_name']));
            if ($name !== '') {
                $next['mail_from_name'] = substr($name, 0, 80);
            }
        }
        if (isset($input['public_base_url'])) {
            $url = rtrim(trim((string)$input['public_base_url']), '/');
            if ($url === '' || preg_match('#^https?://[a-zA-Z0-9._:/-]+$#', $url)) {
                $next['public_base_url'] = $url;
            }
        }
        if (isset($input['trusted_proxies'])) {
            $rawProxies = is_string($input['trusted_proxies'])
                ? (preg_split('/[\s,;]+/', $input['trusted_proxies']) ?: [])
                : (is_array($input['trusted_proxies']) ? $input['trusted_proxies'] : []);
            $validProxies = [];
            foreach ($rawProxies as $p) {
                $p = trim((string)$p);
                if ($p === '') continue;
                if (filter_var($p, FILTER_VALIDATE_IP) !== false || preg_match('#^[0-9a-fA-F:.]+/\d{1,3}$#', $p)) {
                    $validProxies[$p] = true;
                }
            }
            $next['trusted_proxies'] = array_keys($validProxies);
        }
        if (array_key_exists('oidc_enabled', $input)) {
            $next['oidc_enabled'] = filter_var($input['oidc_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($input['oidc_provider_name'])) {
            $pn = trim((string)$input['oidc_provider_name']);
            if ($pn !== '') $next['oidc_provider_name'] = substr($pn, 0, 50);
        }
        if (isset($input['oidc_issuer_url'])) {
            $iu = rtrim(trim((string)$input['oidc_issuer_url']), '/');
            if ($iu === '' || preg_match('#^https?://[a-zA-Z0-9._:/-]+$#', $iu)) {
                $next['oidc_issuer_url'] = $iu;
            }
        }
        if (isset($input['oidc_client_id'])) {
            $next['oidc_client_id'] = trim((string)$input['oidc_client_id']);
        }
        if (!empty($input['clear_oidc_secret'])) {
            $next['oidc_client_secret'] = '';
        } elseif (isset($input['oidc_client_secret']) && (string)$input['oidc_client_secret'] !== '') {
            $next['oidc_client_secret'] = (string)$input['oidc_client_secret'];
        }
        if (isset($input['oidc_scopes'])) {
            $sc = trim((string)$input['oidc_scopes']);
            if ($sc !== '') $next['oidc_scopes'] = substr($sc, 0, 120);
        }
        if (array_key_exists('oidc_auto_create', $input)) {
            $next['oidc_auto_create'] = filter_var($input['oidc_auto_create'], FILTER_VALIDATE_BOOLEAN);
        }

        $path = self::getFilePath($baseOrRoot);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $root = ConfigStore::resolveRoot($baseOrRoot);
        $toStore = $next;
        foreach (['smtp_password', 'oidc_client_secret'] as $secretKey) {
            if (isset($toStore[$secretKey]) && is_string($toStore[$secretKey]) && $toStore[$secretKey] !== '') {
                $toStore[$secretKey] = 'enc:' . \Atelier\Kernel\Storage\CredentialVault::encryptJson($root, ['v' => $toStore[$secretKey]]);
            }
        }

        $json = json_encode($toStore, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $tmp = $path . '.tmp.' . getmypid();
        $ok = (@file_put_contents($tmp, $json, LOCK_EX) !== false) && (@rename($tmp, $path) || @file_put_contents($path, $json, LOCK_EX) !== false);
        if (file_exists($tmp)) {
            @unlink($tmp);
        }
        if (!$ok) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to persist auth settings.'];
        }
        @chmod($path, 0600);

        AuditLogger::log($baseOrRoot, 'auth_settings_update', 'storage/auth_settings.json', 'ok', [
            'registration_mode' => $next['registration_mode'],
            'totp_policy'       => $next['totp_policy'],
            'mail_driver'       => $next['mail_driver']
        ]);

        return [
            'success'  => true,
            'status'   => 200,
            'settings' => self::getForAdminUi($baseOrRoot),
            'policy'   => self::getPublicPolicy($baseOrRoot)
        ];
    }

    /**
     * Checks whether a given email address is allowed by allowed/blocked domain policies.
     */
    public static function isEmailDomainAllowed(string $email, array $cfg): bool {
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = strtolower(trim(substr($email, $at + 1)));
        if ($domain === '') {
            return false;
        }
        $blocked = is_array($cfg['blocked_email_domains'] ?? null) ? $cfg['blocked_email_domains'] : [];
        foreach ($blocked as $b) {
            $b = strtolower(trim((string)$b));
            if ($b !== '' && ($domain === $b || substr($domain, -(strlen($b) + 1)) === '.' . $b)) {
                return false;
            }
        }
        $allowed = is_array($cfg['allowed_email_domains'] ?? null) ? $cfg['allowed_email_domains'] : [];
        if (!empty($allowed)) {
            foreach ($allowed as $a) {
                $a = strtolower(trim((string)$a));
                if ($a !== '' && ($domain === $a || substr($domain, -(strlen($a) + 1)) === '.' . $a)) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    /**
     * Checks whether REMOTE_ADDR matches an explicitly configured trusted reverse proxy (IP or CIDR).
     * SEC-2026-L02: Supports optional $serverOverride for unit tests / ComplianceService evaluation.
     */
    public static function isTrustedProxy(array $cfg, ?array $serverOverride = null): bool {
        $srv = is_array($serverOverride) ? $serverOverride : $_SERVER;
        $remote = trim((string)($srv['REMOTE_ADDR'] ?? ''));
        if ($remote === '' || filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $proxies = is_array($cfg['trusted_proxies'] ?? null) ? $cfg['trusted_proxies'] : [];
        foreach ($proxies as $entry) {
            $entry = trim((string)$entry);
            if ($entry === '') continue;
            if ($entry === $remote) return true;
            if (strpos($entry, '/') !== false) {
                [$subnet, $bits] = explode('/', $entry, 2);
                $ipBin = @inet_pton($remote);
                $subBin = @inet_pton($subnet);
                if ($ipBin !== false && $subBin !== false && strlen($ipBin) === strlen($subBin)) {
                    $maxBits = strlen($ipBin) * 8;
                    $maskBits = max(0, min($maxBits, (int)$bits));
                    $fullBytes = intdiv($maskBits, 8);
                    $remBits = $maskBits % 8;
                    $match = ($fullBytes === 0 || substr($ipBin, 0, $fullBytes) === substr($subBin, 0, $fullBytes));
                    if ($match && $remBits > 0) {
                        $mask = (0xFF << (8 - $remBits)) & 0xFF;
                        $match = ((ord($ipBin[$fullBytes]) & $mask) === (ord($subBin[$fullBytes]) & $mask));
                    }
                    if ($match) return true;
                }
            }
        }
        return false;
    }

    /**
     * SEC-2026-L02: Determines whether the current HTTP request arrived over HTTPS.
     * Trusts `X-Forwarded-Proto: https` ONLY when REMOTE_ADDR matches configured `trusted_proxies`.
     */
    public static function isRequestHttps(?string $baseOrRoot = null, ?array $serverOverride = null): bool {
        $srv = is_array($serverOverride) ? $serverOverride : $_SERVER;
        if ((!empty($srv['HTTPS']) && strtolower((string)$srv['HTTPS']) !== 'off')
            || (isset($srv['SERVER_PORT']) && (int)$srv['SERVER_PORT'] === 443)) {
            return true;
        }
        if (isset($srv['HTTP_X_FORWARDED_PROTO']) && strtolower(trim((string)$srv['HTTP_X_FORWARDED_PROTO'])) === 'https') {
            $root = ($baseOrRoot !== null && $baseOrRoot !== '') ? $baseOrRoot : dirname(__DIR__, 3);
            $cfg = self::load($root);
            return self::isTrustedProxy($cfg, $srv);
        }
        return false;
    }

    /**
     * Resolves the public URL of this Atelier instance for building verification & reset links.
     * Prevents Host / X-Forwarded-Host header poisoning (SEC-AUD-06):
     *   1. Prefers explicitly configured `public_base_url`.
     *   2. Trusts X-Forwarded-* ONLY when REMOTE_ADDR is in `trusted_proxies`.
     *   3. Otherwise uses server-configured `SERVER_NAME` (falling back to validated HTTP_HOST only when unset).
     */
    public static function resolvePublicBaseUrl(array $cfg): string {
        if (!empty($cfg['public_base_url'])) {
            return rtrim((string)$cfg['public_base_url'], '/');
        }
        $trustedProxy = self::isTrustedProxy($cfg);
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($trustedProxy && isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https'))
            ? 'https'
            : 'http';

        $candidateHost = '';
        if ($trustedProxy && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $candidateHost = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
        } else {
            $serverName = trim((string)($_SERVER['SERVER_NAME'] ?? ''));
            if ($serverName !== '' && $serverName !== '_' && $serverName !== '0.0.0.0') {
                $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
                $candidateHost = $serverName;
                if ($port > 0 && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
                    $candidateHost .= ':' . $port;
                }
            } elseif (!empty($_SERVER['HTTP_HOST'])) {
                $candidateHost = trim((string)$_SERVER['HTTP_HOST']);
            }
        }

        if (!preg_match('/^(?:\[[0-9a-fA-F:]+\]|[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*)(?::\d{1,5})?$/', $candidateHost)) {
            $candidateHost = 'localhost';
        }

        $scriptDir = dirname(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        // Strip internal `/system/endpoints` suffix when triggered from API endpoint
        $scriptDir = preg_replace('#/system/endpoints/?$#', '', $scriptDir);
        $scriptDir = rtrim((string)$scriptDir, '/');
        return $scheme . '://' . $candidateHost . ($scriptDir !== '' && $scriptDir !== '.' ? $scriptDir : '');
    }

    /**
     * Checks whether the 2FA policy mandates 2FA for the given user role.
     */
    public static function isTotpRequiredForRole(string $role, array $cfg): bool {
        $pol = strtolower((string)($cfg['totp_policy'] ?? 'optional'));
        if ($pol === 'required_all') {
            return true;
        }
        if ($pol === 'required_admins') {
            return in_array(strtolower($role), ['admin', 'superadmin'], true);
        }
        return false;
    }
}
