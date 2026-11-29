<?php
namespace Atelier\Kernel\Security;

/**
 * Kernel Rate Limiter
 * IP-based rate limiting to protect against brute-force and spamming attacks.
 */
class RateLimiter {

    public static function getClientIp(): string {
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    private static function getStorageDir(): string {
        $projectRoot = dirname(__DIR__, 3);
        $preferred = $projectRoot . '/storage/cache/rate_limits';
        if (is_dir($preferred) && is_writable($preferred)) {
            return $preferred;
        }
        if (is_dir($projectRoot . '/storage') && is_writable($projectRoot . '/storage')) {
            if (!is_dir($preferred)) {
                @mkdir($preferred, 0700, true);
            }
            if (is_dir($preferred) && is_writable($preferred)) {
                $ht = $preferred . '/.htaccess';
                if (!file_exists($ht)) {
                    @file_put_contents($ht, "Deny from all\n", LOCK_EX);
                }
                return $preferred;
            }
        }
        $fallback = rtrim(sys_get_temp_dir(), '/\\') . '/atelier_limits_' . substr(hash('sha256', $projectRoot), 0, 12);
        if (!is_dir($fallback)) {
            @mkdir($fallback, 0700, true);
        }
        return $fallback;
    }

    public static function getStorageFile(string $key): string {
        $ip = self::getClientIp();
        $hash = hash('sha256', $ip . '_' . $key);
        return self::getStorageDir() . '/rl_' . $hash . '.json';
    }

    public static function getRateLimitFile(string $key): string {
        return self::getStorageFile($key);
    }

    public static function check(string $key, int $max_attempts = 5, int $decay_seconds = 900): bool {
        $file = self::getStorageFile($key);
        if (!file_exists($file)) {
            return true;
        }
        $fp = @fopen($file, 'rb');
        if (!$fp) {
            return true;
        }
        @flock($fp, LOCK_SH);
        $content = stream_get_contents($fp);
        @flock($fp, LOCK_UN);
        fclose($fp);

        if (!$content) return true;
        $data = @json_decode($content, true);
        if (!is_array($data)) return true;

        $now = time();
        if ($now - ($data['first_attempt'] ?? 0) > $decay_seconds) {
            @unlink($file);
            return true;
        }
        return ($data['attempts'] ?? 0) < $max_attempts;
    }

    public static function checkRateLimit(string $key, int $max_attempts = 5, int $decay_seconds = 900): bool {
        return self::check($key, $max_attempts, $decay_seconds);
    }

    public static function increment(string $key): void {
        $file = self::getStorageFile($key);
        $now = time();
        $fp = @fopen($file, 'c+b');
        if (!$fp) {
            return;
        }
        if (@flock($fp, LOCK_EX)) {
            rewind($fp);
            $content = stream_get_contents($fp);
            $data = ['attempts' => 1, 'first_attempt' => $now];
            if ($content) {
                $existing = @json_decode($content, true);
                if (is_array($existing)) {
                    $data['attempts'] = ((int)($existing['attempts'] ?? 0)) + 1;
                    $data['first_attempt'] = (int)($existing['first_attempt'] ?? $now);
                }
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
            @flock($fp, LOCK_UN);
        }
        fclose($fp);
        @chmod($file, 0600);
    }

    public static function incrementRateLimit(string $key): void {
        self::increment($key);
    }

    public static function reset(string $key): void {
        $file = self::getStorageFile($key);
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    public static function resetRateLimit(string $key): void {
        self::reset($key);
    }
}
