<?php
/**
 * Atelier by GallusTech - First-Run Web Setup Wizard Engine (Phase C)
 *
 * Self-locking initial onboarding engine:
 *   - Active ONLY when NO legacy `.admin_password_hash` exists, NO `setup_completed` marker exists in `storage_meta`,
 *     AND ZERO admin/superadmin users exist (regardless of active status).
 *   - Provides PHP/storage environment diagnostics.
 *   - Creates the first SuperAdmin account + optional public base URL & registration policy.
 *   - Permanently self-locks (HTTP 403) the instant onboarding finishes or any admin row exists.
 */

namespace Atelier\Kernel\Setup;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthSettings;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;

class SetupWizard {

    /**
     * Returns true ONLY if the instance has no configured administrator yet.
     */
    public static function isSetupRequired(string $projectRoot): bool {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $storageDir = ConfigStore::getStorageDir($root);

        if (file_exists($root . '/.admin_password_hash')) {
            $rawRootHash = @file_get_contents($root . '/.admin_password_hash');
            if ($rawRootHash === false || trim($rawRootHash) !== '') {
                return false;
            }
        }
        if (file_exists($storageDir . '/.admin_password_hash')) {
            $rawStorageHash = @file_get_contents($storageDir . '/.admin_password_hash');
            if ($rawStorageHash === false || trim($rawStorageHash) !== '') {
                return false;
            }
        }

        try {
            $store = AtelierStore::forRoot($root);
            // Security (SEC-2026-C02): Persistent setup_completed marker permanently locks /setup
            $setupMeta = $store->selectOne('storage_meta', ['meta_key' => 'setup_completed']);
            if (is_array($setupMeta) && trim((string)($setupMeta['meta_value'] ?? '')) !== '') {
                return false;
            }
            // Security (SEC-2026-C02): Any admin/superadmin row (active or disabled) keeps /setup locked
            $users = $store->select('users', []);
            foreach ($users as $u) {
                $role = strtolower((string)($u['role'] ?? ''));
                if (in_array($role, ['superadmin', 'admin'], true)) {
                    return false;
                }
            }
        } catch (\Throwable $e) {
            // SEC-2026-H13: Always fail closed on any store/lock/JSON decode error so /setup can NEVER reopen
            return false;
        }

        return true;
    }

    /**
     * Collects PHP runtime, extension & directory writeability diagnostics.
     */
    public static function getEnvironmentDiagnostics(string $projectRoot): array {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $storageDir = ConfigStore::getStorageDir($root);
        $configDir = $root . '/config';
        $hasFfmpeg = false;
        if (function_exists('exec')) {
            @exec('ffmpeg -version 2>&1', $out, $code);
            $hasFfmpeg = ($code === 0);
        }

        $checks = [
            ['id' => 'php_version', 'label' => 'PHP >= 7.4 (' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '7.4.0', '>='), 'required' => true],
            ['id' => 'pdo_sqlite',  'label' => 'PDO SQLite', 'ok' => extension_loaded('pdo_sqlite'), 'required' => false],
            ['id' => 'gd',          'label' => 'GD Image Extension', 'ok' => extension_loaded('gd'), 'required' => false],
            ['id' => 'zip',         'label' => 'ZipArchive', 'ok' => class_exists('\ZipArchive'), 'required' => false],
            ['id' => 'curl',        'label' => 'cURL (Cloud / OAuth / OIDC)', 'ok' => extension_loaded('curl'), 'required' => false],
            ['id' => 'openssl',     'label' => 'OpenSSL (AES-256-GCM Vault)', 'ok' => extension_loaded('openssl'), 'required' => true],
            ['id' => 'exif',        'label' => 'EXIF Metadata', 'ok' => extension_loaded('exif'), 'required' => false],
            ['id' => 'ffmpeg',      'label' => 'FFmpeg CLI (Video Previews)', 'ok' => $hasFfmpeg, 'required' => false],
            ['id' => 'storage_rw',  'label' => 'storage/ writable', 'ok' => is_dir($storageDir) && is_writable($storageDir), 'required' => true],
            ['id' => 'config_rw',   'label' => 'config/ writable', 'ok' => is_dir($configDir) && is_writable($configDir), 'required' => false]
        ];

        $ready = true;
        foreach ($checks as $c) {
            if (!empty($c['required']) && empty($c['ok'])) {
                $ready = false;
            }
        }

        return [
            'ready'        => $ready,
            'php_version'  => PHP_VERSION,
            'store_driver' => extension_loaded('pdo_sqlite') ? 'sqlite' : 'json',
            'checks'       => $checks
        ];
    }

    /**
     * Completes initial instance onboarding by creating the first SuperAdmin account.
     * Strictly refuses execution (HTTP 403) if an admin already exists.
     */
    public static function completeSetup(string $projectRoot, string $mediaDir, array $input): array {
        $storageDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        $lockPath = $storageDir . '/.setup.lock';
        $lockFp = @fopen($lockPath, 'c+b');
        if ($lockFp === false || !@flock($lockFp, LOCK_EX)) {
            if ($lockFp !== false) {
                @fclose($lockFp);
            }
            return ['success' => false, 'status' => 500, 'error' => 'Unable to acquire setup lock.'];
        }
        @chmod($lockPath, 0600);

        try {
            if (!self::isSetupRequired($projectRoot)) {
                return ['success' => false, 'status' => 403, 'error' => 'Initial setup is already completed and locked.'];
            }

            $username = strtolower(trim((string)($input['username'] ?? 'admin')));
            $password = (string)($input['password'] ?? '');
            $displayName = trim((string)($input['display_name'] ?? 'Administrator'));
            $email = trim((string)($input['email'] ?? ''));
            $publicBaseUrl = trim((string)($input['public_base_url'] ?? ''));

            if (strlen($password) < 10) {
                return ['success' => false, 'status' => 400, 'error' => 'SuperAdmin password must be at least 10 characters.'];
            }

            $created = UserManager::createUser($projectRoot, $mediaDir, [
                'username'     => $username,
                'password'     => $password,
                'display_name' => $displayName !== '' ? $displayName : $username,
                'email'        => $email,
                'role'         => 'superadmin',
                'is_active'    => true
            ]);

            if (empty($created['success'])) {
                return $created;
            }

            // Security (SEC-2026-C02): Persist durable setup_completed marker in storage_meta
            $completedAt = time();
            AtelierStore::forRoot($projectRoot)->upsert('storage_meta', 'meta_key', [
                'meta_key'   => 'setup_completed',
                'meta_value' => (string)$completedAt,
                'updated_at' => $completedAt
            ]);

            if ($publicBaseUrl !== '' && preg_match('#^https?://#i', $publicBaseUrl)
                && !preg_match('/[\x00-\x1f\x7f]/', $publicBaseUrl)
                && filter_var($publicBaseUrl, FILTER_VALIDATE_URL) !== false) {
                AuthSettings::save($projectRoot, [
                    'public_base_url' => rtrim($publicBaseUrl, '/')
                ]);
            }

            // Initialize local gitignored config/config.php from config/config.example.php if not yet created
            $normRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
            $localCfg = $normRoot . '/config/config.php';
            $exampleCfg = $normRoot . '/config/config.example.php';
            if (!file_exists($localCfg) && is_file($exampleCfg) && is_writable($normRoot . '/config')) {
                @copy($exampleCfg, $localCfg);
            }

            AuditLogger::log($projectRoot, 'setup_wizard_complete', 'system', 'ok', [
                'superadmin' => $username
            ]);

            return [
                'success' => true,
                'status'  => 200,
                'user'    => $created['user'] ?? null
            ];
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }
}
