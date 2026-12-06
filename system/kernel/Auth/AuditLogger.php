<?php
/**
 * Atelier by GallusTech - Security & GDPR Audit Logger
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\RateLimiter;

class AuditLogger {

    /**
     * Masks an IP address for privacy-preserving logging (zeros last IPv4 octet or IPv6 suffix).
     */
    public static function pseudonymizeIp(string $ip): string {
        $clean = trim($ip);
        if ($clean === '' || $clean === 'cli' || $clean === 'unknown') return $clean;
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $clean);
            $parts[3] = '0';
            return implode('.', $parts);
        }
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return 'ipv6:' . substr(hash('sha256', $clean), 0, 12);
        }
        return substr(hash('sha256', $clean), 0, 12);
    }

    /**
     * Redacts user filenames / subpaths under `users/<user>/...` when log pseudonymization is active.
     */
    public static function pseudonymizePath(string $path): string {
        $norm = trim(str_replace('\\', '/', $path), '/');
        if ($norm === '') return '';
        if ($norm === 'users' || strpos($norm, 'users/') === 0) {
            $parts = explode('/', $norm);
            $userToken = isset($parts[1]) && $parts[1] !== '' ? substr(hash('sha256', $parts[1]), 0, 8) : 'anon';
            return count($parts) > 2 ? ("users/{$userToken}/[redacted]") : ("users/{$userToken}");
        }
        return $path;
    }

    public static function log(
        string $baseOrRoot,
        string $action,
        string $targetPath = '',
        string $status = 'ok',
        array $details = []
    ): void {
        try {
            $root = ConfigStore::resolveRoot($baseOrRoot);
            $policy = CryptoPolicyService::getPolicy($root);
            $pseudo = !empty($policy['pseudonymize_logs']);

            $store = AtelierStore::forRoot($baseOrRoot);
            $user = AuthManager::getCurrentUser();
            $rawUsername = $user ? (string)$user['username'] : (AuthManager::isAdminLoggedIn() ? 'admin' : 'guest');
            $rawIp = RateLimiter::getClientIp();

            $loggedTarget = $pseudo ? self::pseudonymizePath($targetPath) : $targetPath;
            $loggedIp = $pseudo ? self::pseudonymizeIp($rawIp) : $rawIp;
            $loggedDetails = $details;
            if ($pseudo && !empty($loggedDetails)) {
                foreach ($loggedDetails as $k => $v) {
                    if (is_string($v) && (stripos((string)$k, 'path') !== false || stripos((string)$k, 'file') !== false || strpos($v, 'users/') === 0)) {
                        $loggedDetails[$k] = self::pseudonymizePath($v);
                    }
                }
            }

            $store->insert('audit_logs', [
                'user_id'      => $user ? (int)$user['id'] : null,
                'username'     => $rawUsername,
                'action'       => $action,
                'target_path'  => $loggedTarget,
                'ip_address'   => $loggedIp,
                'status'       => $status,
                'details_json' => json_encode($loggedDetails, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
                'created_at'   => time()
            ]);
        } catch (\Throwable $e) {
            // Never break user flow if audit logging fails
        }
    }

    public static function recent(string $baseOrRoot, int $limit = 50): array {
        $store = AtelierStore::forRoot($baseOrRoot);
        return $store->select('audit_logs', [], ['created_at' => 'DESC', 'id' => 'DESC'], max(1, min($limit, 200)));
    }
}
