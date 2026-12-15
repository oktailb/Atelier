<?php
/**
 * Atelier by GallusTech - Automated Schema Migrations, Maintenance Mode & Prod Health / Ops Notifications
 * Phase I — Lot 3
 *
 * Provides:
 *  - Versioned, idempotent, transactional schema migrations (`storage_schema_version` on SQLite & JSON)
 *    with automatic pre-migration snapshot creation and automatic snapshot rollback on failure.
 *  - Lightweight Maintenance Mode (`storage/maintenance.json`) locking mutating API writes during
 *    updates/restores with automatic TTL expiration and SuperAdmin escape hatch.
 *  - Consolidated Production Health diagnostics (`getProductionHealth`).
 *  - Optional Ops notifications via native `Mailer` (email) and anti-SSRF HMAC-SHA256 webhook.
 */

namespace Atelier\Kernel\Ops;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Backup\InstanceBackupService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Mail\Mailer;
use Atelier\Kernel\Security\UrlValidator;
use Atelier\Kernel\Storage\CredentialVault;
use Atelier\Kernel\SystemUpdateService;

class MaintenanceAndMigrationService {

    public const TARGET_SCHEMA_VERSION = 15;
    public const DEFAULT_MAINTENANCE_TTL = 600; // 10 minutes safety auto-expiry
    public const MAX_MAINTENANCE_TTL = 86400;   // 24 hours max

    /**
     * Actions that MUST remain allowed even while Maintenance Mode is active
     * so SuperAdmin can authenticate, monitor, apply/rollback updates, run migrations,
     * restore backups, and turn Maintenance Mode back off.
     */
    public const MAINTENANCE_BYPASS_ACTIONS = [
        'login',
        'verify_2fa_login',
        'logout',
        'get_maintenance_status',
        'get_prod_health',
        'set_maintenance_mode',
        'run_storage_migrations',
        'restore_instance_backup',
        'create_instance_backup',
        'list_instance_backups',
        'get_system_update_status',
        'save_system_update_settings',
        'apply_system_update',
        'rollback_system_update',
        'test_ops_notification'
    ];

    /**
     * Canonical schema migration catalog mirrored across SQLite and JSON store drivers.
     */
    public const MIGRATION_CATALOG = [
        1 => 'atelier_phase1_multiuser_and_shares',
        2 => 'atelier_phase_a2_self_registration_and_2fa',
        3 => 'atelier_phase_a2_user_preferences',
        4 => 'atelier_phase_a2_user_permission_overrides',
        5 => 'atelier_phase_b_external_mounts_and_file_index',
        6 => 'atelier_phase_c_webdav_app_passwords_and_jobs',
        7 => 'atelier_phase_h_lot2_automations',
        8 => 'atelier_phase_i_lot3_storage_schema_tracking',
        9 => 'atelier_feat12_calendar',
        10 => 'atelier_feat12_calendar_enhancements',
        11 => 'atelier_feat12_calendar_polish',
        12 => 'atelier_user_avatar_path',
        13 => 'atelier_phase_d_delivery_gallery',
        14 => 'atelier_e2ee_zk_share_links',
        15 => 'atelier_feat13_polls_and_forms'
    ];

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', $projectRoot), '/');
    }

    public static function getMaintenanceFilePath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir(self::normalizeRoot($projectRoot));
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        return $storageDir . '/maintenance.json';
    }

    public static function getSchemaStateFilePath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir(self::normalizeRoot($projectRoot));
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        return $storageDir . '/schema_state.json';
    }

    public static function getMigrationLockPath(string $projectRoot): string {
        $cacheDir = ConfigStore::getStorageDir(self::normalizeRoot($projectRoot)) . '/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        return $cacheDir . '/schema_migration.lock';
    }

    // -------------------------------------------------------------------------
    // 1. MAINTENANCE MODE (Temporary Write Lock with TTL Auto-Expiry)
    // -------------------------------------------------------------------------

    public static function getMaintenanceStatus(string $projectRoot): array {
        $file = self::getMaintenanceFilePath($projectRoot);
        $inactive = [
            'active'     => false,
            'reason'     => '',
            'message'    => '',
            'started_at' => null,
            'expires_at' => null,
            'actor'      => ''
        ];
        if (!is_file($file)) {
            return $inactive;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? @json_decode($raw, true) : null;
        if (!is_array($data) || empty($data['active'])) {
            return $inactive;
        }
        $expiresAt = isset($data['expires_at']) ? (int)$data['expires_at'] : 0;
        if ($expiresAt > 0 && time() >= $expiresAt) {
            @unlink($file);
            return $inactive;
        }
        return [
            'active'     => true,
            'reason'     => (string)($data['reason'] ?? 'maintenance'),
            'message'    => (string)($data['message'] ?? ''),
            'started_at' => isset($data['started_at']) ? (int)$data['started_at'] : null,
            'expires_at' => $expiresAt > 0 ? $expiresAt : null,
            'actor'      => (string)($data['actor'] ?? 'system')
        ];
    }

    public static function enableMaintenance(
        string $projectRoot,
        string $reason = 'manual',
        string $message = '',
        int $ttlSeconds = self::DEFAULT_MAINTENANCE_TTL,
        string $actor = 'superadmin'
    ): array {
        $root = self::normalizeRoot($projectRoot);
        $cleanReason = preg_replace('/[^a-zA-Z0-9._-]/', '_', trim($reason));
        if ($cleanReason === '') $cleanReason = 'manual';
        $cleanMsg = mb_substr(trim($message), 0, 280);
        $ttl = max(30, min($ttlSeconds, self::MAX_MAINTENANCE_TTL));
        $now = time();

        $payload = [
            'active'     => true,
            'reason'     => $cleanReason,
            'message'    => $cleanMsg,
            'started_at' => $now,
            'expires_at' => $now + $ttl,
            'actor'      => mb_substr(trim($actor) ?: 'superadmin', 0, 64)
        ];

        $file = self::getMaintenanceFilePath($root);
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            return ['success' => false, 'status' => 500, 'error' => 'Unable to activate maintenance mode.'];
        }
        @chmod($file, 0600);
        AuditLogger::log($root, 'maintenance_enable', $cleanReason, 'ok', ['ttl' => $ttl, 'actor' => $payload['actor']]);
        return ['success' => true, 'status' => 200, 'maintenance' => $payload];
    }

    public static function disableMaintenance(string $projectRoot, string $actor = 'superadmin'): array {
        $root = self::normalizeRoot($projectRoot);
        $file = self::getMaintenanceFilePath($root);
        if (is_file($file)) {
            @unlink($file);
        }
        AuditLogger::log($root, 'maintenance_disable', 'storage/maintenance.json', 'ok', ['actor' => $actor]);
        return ['success' => true, 'status' => 200, 'maintenance' => self::getMaintenanceStatus($root)];
    }

    /**
     * Convenience check for non-API endpoints and CLI worker to detect active Maintenance Mode (SEC-2026-M14).
     */
    public static function isMaintenanceActive(string $projectRoot): bool {
        $status = self::getMaintenanceStatus($projectRoot);
        return !empty($status['active']);
    }

    /**
     * Checks whether a given API action should be blocked (503) by Maintenance Mode.
     */
    public static function isActionBlockedByMaintenance(string $action, string $projectRoot): bool {
        if (in_array($action, self::MAINTENANCE_BYPASS_ACTIONS, true)) {
            return false;
        }
        if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($action, $projectRoot)) {
            return false;
        }
        return self::isMaintenanceActive($projectRoot);
    }

    // -------------------------------------------------------------------------
    // 2. VERSIONED SCHEMA MIGRATIONS (`storage_schema_version`) + AUTO-ROLLBACK
    // -------------------------------------------------------------------------

    public static function loadSchemaState(string $projectRoot): array {
        $file = self::getSchemaStateFilePath($projectRoot);
        if (!is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        $dec = is_string($raw) ? @json_decode($raw, true) : null;
        return is_array($dec) ? $dec : [];
    }

    private static function persistSchemaState(string $projectRoot, array $state): void {
        $file = self::getSchemaStateFilePath($projectRoot);
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) !== false) {
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
            }
        }
    }

    public static function getMigrationStatus(string $projectRoot, ?string $forceDriver = null): array {
        $root = self::normalizeRoot($projectRoot);
        $store = AtelierStore::forRoot($root, $forceDriver);
        $driver = $store->getDriverName();

        $rows = [];
        try {
            $rows = $store->select('schema_migrations', [], ['version' => 'ASC']);
        } catch (\Throwable $e) {
            $rows = [];
        }

        $appliedMap = [];
        $history = [];
        foreach ($rows as $row) {
            $v = (int)($row['version'] ?? 0);
            if ($v <= 0) continue;
            $appliedMap[$v] = true;
            $history[] = [
                'version'    => $v,
                'name'       => (string)($row['name'] ?? ''),
                'applied_at' => (int)($row['applied_at'] ?? 0)
            ];
        }

        $pending = [];
        foreach (self::MIGRATION_CATALOG as $v => $name) {
            if (empty($appliedMap[$v])) {
                $pending[] = ['version' => $v, 'name' => $name];
            }
        }

        $currentVersion = empty($appliedMap) ? 0 : max(array_keys($appliedMap));
        $state = self::loadSchemaState($root);

        return [
            'driver'                 => $driver,
            'storage_schema_version' => $currentVersion,
            'target_schema_version'  => self::TARGET_SCHEMA_VERSION,
            'up_to_date'             => empty($pending) && $currentVersion >= self::TARGET_SCHEMA_VERSION,
            'pending_count'          => count($pending),
            'pending'                => $pending,
            'applied_count'          => count($history),
            'history'                => $history,
            'last_run_at'            => $state['last_run_at'] ?? null,
            'last_status'            => $state['last_status'] ?? 'idle',
            'last_error'             => $state['last_error'] ?? '',
            'last_snapshot'          => $state['last_snapshot'] ?? ''
        ];
    }

    /**
     * Executes pending versioned schema migrations idempotently and transactionally
     * on SQLite or JSON storage, creating a pre-flight backup snapshot first and
     * automatically restoring that snapshot if any migration step fails.
     */
    public static function runMigrations(
        string $projectRoot,
        bool $createSnapshot = true,
        ?string $forceDriver = null,
        ?callable $extraStepRunner = null
    ): array {
        $root = self::normalizeRoot($projectRoot);
        $lockFp = @fopen(self::getMigrationLockPath($root), 'c+');
        if (!$lockFp || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
            if ($lockFp) @fclose($lockFp);
            return ['success' => false, 'status' => 409, 'error' => 'A schema migration is already in progress.'];
        }

        $alreadyInMaintenance = !empty(self::getMaintenanceStatus($root)['active']);
        $snapshotName = '';
        $store = null;
        $pdo = null;

        try {
            $before = self::getMigrationStatus($root, $forceDriver);
            $needsWork = !$before['up_to_date'] || $extraStepRunner !== null;

            if (!$needsWork) {
                $state = [
                    'storage_schema_version' => $before['storage_schema_version'],
                    'target_schema_version'  => self::TARGET_SCHEMA_VERSION,
                    'driver'                 => $before['driver'],
                    'last_run_at'            => gmdate('c'),
                    'last_status'            => 'up_to_date',
                    'last_error'             => '',
                    'last_snapshot'          => (string)($before['last_snapshot'] ?? '')
                ];
                self::persistSchemaState($root, $state);
                return [
                    'success'         => true,
                    'status'          => 200,
                    'applied'         => [],
                    'already_current' => true,
                    'migration'       => self::getMigrationStatus($root, $forceDriver)
                ];
            }

            if (!$alreadyInMaintenance) {
                self::enableMaintenance($root, 'schema_migration', 'Schema migration in progress…', 300, 'migration_engine');
            }

            // Pre-flight snapshot for automatic rollback on failure
            if ($createSnapshot) {
                $snap = InstanceBackupService::createBackup($root, false, 'pre-migration');
                if (!empty($snap['success'])) {
                    $snapshotName = (string)($snap['backup']['filename'] ?? '');
                }
            }

            $store = AtelierStore::forRoot($root, $forceDriver);
            $driver = $store->getDriverName();
            $appliedNow = [];

            if ($driver === 'sqlite' && method_exists($store, 'getPdo')) {
                /** @var \PDO $pdo */
                $pdo = $store->getPdo();
                $pdo->beginTransaction();
                try {
                    $applied = [];
                    $stmt = $pdo->query("SELECT version FROM schema_migrations");
                    if ($stmt) {
                        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $v) {
                            $applied[(int)$v] = true;
                        }
                        $stmt->closeCursor();
                    }
                    $stmt = null;

                    // Ensure latest catalog version rows are recorded idempotently
                    foreach (self::MIGRATION_CATALOG as $ver => $name) {
                        if ($ver >= 8 && empty($applied[$ver])) {
                            $ins = $pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                            $ins->execute([$ver, $name, time()]);
                            $ins->closeCursor();
                            $ins = null;
                            $appliedNow[] = ['version' => $ver, 'name' => $name];
                        }
                    }

                    if ($extraStepRunner !== null) {
                        $extraStepRunner($store, $pdo);
                    }

                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            } else {
                // JSON fallback driver: record all catalog versions up to TARGET_SCHEMA_VERSION idempotently
                $existingRows = $store->select('schema_migrations');
                $existingMap = [];
                foreach ($existingRows as $r) {
                    $existingMap[(int)($r['version'] ?? 0)] = true;
                }
                foreach (self::MIGRATION_CATALOG as $v => $name) {
                    if (empty($existingMap[$v])) {
                        $store->insert('schema_migrations', [
                            'version'    => $v,
                            'name'       => $name,
                            'applied_at' => time()
                        ]);
                        $appliedNow[] = ['version' => $v, 'name' => $name];
                    }
                }
                if ($extraStepRunner !== null) {
                    $extraStepRunner($store, null);
                }
            }

            $after = self::getMigrationStatus($root, $forceDriver);
            self::persistSchemaState($root, [
                'storage_schema_version' => $after['storage_schema_version'],
                'target_schema_version'  => self::TARGET_SCHEMA_VERSION,
                'driver'                 => $after['driver'],
                'last_run_at'            => gmdate('c'),
                'last_status'            => 'ok',
                'last_error'             => '',
                'last_snapshot'          => $snapshotName
            ]);

            AuditLogger::log($root, 'schema_migration_run', 'v' . $after['storage_schema_version'], 'ok', [
                'driver'   => $after['driver'],
                'applied'  => count($appliedNow),
                'snapshot' => $snapshotName
            ]);

            return [
                'success'         => true,
                'status'          => 200,
                'applied'         => $appliedNow,
                'already_current' => false,
                'snapshot'        => $snapshotName,
                'migration'       => $after
            ];
        } catch (\Throwable $e) {
            $errMsg = $e->getMessage();
            // Drop exception reference immediately so any stack-trace args ($store/$pdo) release SQLite locks
            $e = null;
            $autoRestored = false;
            $restoreError = '';

            // Release local PDO/statement/store references so Windows/SQLite allows replacing atelier.sqlite cleanly
            $stmt = null;
            $ins = null;
            $pdo = null;
            $store = null;
            AtelierStore::resetCache();
            if (function_exists('gc_collect_cycles')) {
                @gc_collect_cycles();
            }

            if ($snapshotName !== '') {
                $rest = InstanceBackupService::restoreBackup($root, $snapshotName, false);
                $autoRestored = !empty($rest['success']);
                if (!$autoRestored) {
                    $restoreError = (string)($rest['error'] ?? 'unknown restore error');
                }
            }

            $afterFail = self::getMigrationStatus($root, $forceDriver);
            self::persistSchemaState($root, [
                'storage_schema_version' => $afterFail['storage_schema_version'],
                'target_schema_version'  => self::TARGET_SCHEMA_VERSION,
                'driver'                 => $afterFail['driver'],
                'last_run_at'            => gmdate('c'),
                'last_status'            => $autoRestored ? 'rolled_back' : 'failed',
                'last_error'             => substr($errMsg, 0, 400),
                'last_snapshot'          => $snapshotName
            ]);

            AuditLogger::log($root, 'schema_migration_failed', 'v' . $afterFail['storage_schema_version'], 'error', [
                'error'         => substr($errMsg, 0, 300),
                'auto_restored' => $autoRestored,
                'snapshot'      => $snapshotName
            ]);

            self::notifyOps($root, 'migration_failed', [
                'error'         => substr($errMsg, 0, 300),
                'auto_restored' => $autoRestored,
                'snapshot'      => $snapshotName
            ]);

            return [
                'success'       => false,
                'status'        => 500,
                'error'         => 'Schema migration failed: ' . $errMsg,
                'auto_restored' => $autoRestored,
                'restore_error' => $restoreError,
                'snapshot'      => $snapshotName,
                'migration'     => $afterFail
            ];
        } finally {
            if (!$alreadyInMaintenance) {
                self::disableMaintenance($root, 'migration_engine');
            }
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    // -------------------------------------------------------------------------
    // 3. PRODUCTION HEALTH DIAGNOSTICS
    // -------------------------------------------------------------------------

    public static function getProductionHealth(string $projectRoot): array {
        $root = self::normalizeRoot($projectRoot);
        $storageDir = ConfigStore::getStorageDir($root);
        $backupsDir = InstanceBackupService::getBackupsDir($root);
        $maintenance = self::getMaintenanceStatus($root);
        $migration = self::getMigrationStatus($root);
        $backups = InstanceBackupService::listBackups($root);

        // SEC-2026-L06: A full disk (0 bytes free) or failed disk_free_space() MUST report diskOk = false
        $diskFree = @disk_free_space($storageDir);
        $diskFreeBytes = ($diskFree !== false) ? (int)$diskFree : 0;
        $diskOk = ($diskFree !== false && $diskFreeBytes >= 100 * 1024 * 1024);

        $storageWritable = is_dir($storageDir) && is_writable($storageDir);
        $backupsWritable = is_dir($backupsDir) && is_writable($backupsDir);

        $sqliteWalOk = true;
        if ($migration['driver'] === 'sqlite') {
            try {
                $store = AtelierStore::forRoot($root);
                if (method_exists($store, 'getPdo')) {
                    $jm = strtolower((string)$store->getPdo()->query('PRAGMA journal_mode;')->fetchColumn());
                    $sqliteWalOk = ($jm === 'wal');
                }
            } catch (\Throwable $e) {
                $sqliteWalOk = false;
            }
        }

        $pendingJobs = 0;
        try {
            $store = AtelierStore::forRoot($root);
            $pendingJobs = $store->count('background_jobs', ['status' => 'pending']);
        } catch (\Throwable $e) {
            $pendingJobs = 0;
        }

        $opcacheEnabled = function_exists('opcache_get_status') && (bool)@ini_get('opcache.enable');
        $vaultReady = (getenv('ATELIER_VAULT_KEY') !== false && trim((string)getenv('ATELIER_VAULT_KEY')) !== '')
            || is_file($storageDir . '/.vault_master.key');

        $checks = [
            ['id' => 'storage_writable', 'ok' => $storageWritable],
            ['id' => 'backups_writable', 'ok' => $backupsWritable],
            ['id' => 'schema_current',   'ok' => !empty($migration['up_to_date'])],
            ['id' => 'sqlite_wal',       'ok' => $sqliteWalOk],
            ['id' => 'disk_free',        'ok' => $diskOk, 'free_bytes' => $diskFreeBytes],
            ['id' => 'opcache',          'ok' => $opcacheEnabled, 'advisory' => true],
            ['id' => 'vault_key',        'ok' => $vaultReady, 'advisory' => true]
        ];

        $hardFail = !$storageWritable || !$backupsWritable || !$diskOk || !$sqliteWalOk || empty($migration['up_to_date']);
        $overall = !empty($maintenance['active'])
            ? 'maintenance'
            : ($hardFail ? 'degraded' : 'healthy');

        return [
            'success'        => true,
            'status'         => 200,
            'overall'        => $overall,
            'checked_at'     => gmdate('c'),
            'php_version'    => PHP_VERSION,
            'maintenance'    => $maintenance,
            'migration'      => $migration,
            'checks'         => $checks,
            'pending_jobs'   => $pendingJobs,
            'backups_count'  => count($backups),
            'latest_backup'  => $backups[0] ?? null,
            'recent_backups' => array_slice($backups, 0, 8)
        ];
    }

    // -------------------------------------------------------------------------
    // 4. OPS NOTIFICATIONS (Email via Mailer + Anti-SSRF Signed Webhook)
    // -------------------------------------------------------------------------

    /**
     * Dispatches optional Ops notifications (Email and/or HTTPS Webhook) to the SuperAdmin
     * on release detection, update completion/rollback, migration failure, or explicit test.
     */
    public static function notifyOps(
        string $projectRoot,
        string $eventType,
        array $details = [],
        ?callable $httpFetcher = null,
        bool $force = false
    ): array {
        $root = self::normalizeRoot($projectRoot);
        $settings = SystemUpdateService::loadSettings($root);

        $email = trim((string)($settings['ops_notify_email'] ?? ''));
        $webhookUrl = trim((string)($settings['ops_webhook_url'] ?? ''));
        $onRelease = !empty($settings['ops_notify_on_release']);
        $onUpdate = !empty($settings['ops_notify_on_update']);

        if (!$force) {
            if ($eventType === 'release_detected' && !$onRelease) {
                return ['success' => true, 'skipped' => true, 'reason' => 'release_notifications_disabled'];
            }
            if (in_array($eventType, ['update_completed', 'update_failed', 'rollback_completed'], true) && !$onUpdate) {
                return ['success' => true, 'skipped' => true, 'reason' => 'update_notifications_disabled'];
            }
        }

        if ($email === '' && $webhookUrl === '') {
            return ['success' => true, 'skipped' => true, 'reason' => 'no_channel_configured'];
        }

        $titleMap = [
            'release_detected'   => '[Atelier Ops] Nouvelle mise à jour disponible',
            'update_completed'   => '[Atelier Ops] Mise à jour système appliquée',
            'update_failed'      => '[Atelier Ops] Échec de mise à jour système',
            'rollback_completed' => '[Atelier Ops] Rollback système effectué',
            'migration_failed'   => '[Atelier Ops] Alerte échec de migration schéma',
            'ops_test'           => '[Atelier Ops] Notification de test opérationnelle'
        ];
        $subject = $titleMap[$eventType] ?? ('[Atelier Ops] Événement : ' . $eventType);

        $lines = [
            $subject,
            'Date (UTC) : ' . gmdate('c'),
            'Événement  : ' . $eventType
        ];
        foreach ($details as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $valStr = is_bool($v) ? ($v ? 'oui' : 'non') : (string)$v;
                $lines[] = ucfirst(str_replace('_', ' ', (string)$k)) . ' : ' . $valStr;
            }
        }
        $textBody = implode("\n", $lines) . "\n";

        $results = [
            'success' => true,
            'event'   => $eventType,
            'email'   => null,
            'webhook' => null
        ];

        // 1. Email channel via native Mailer
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $results['email'] = Mailer::send($root, $email, $subject, $textBody);
        }

        // 2. Outbound Webhook channel (strict anti-SSRF + optional HMAC-SHA256 signature)
        if ($webhookUrl !== '') {
            $validated = UrlValidator::resolveAndValidateUrl($webhookUrl);
            if ($validated === null) {
                $results['webhook'] = [
                    'success'      => false,
                    'ssrf_blocked' => true,
                    'error'        => 'Ops webhook URL blocked by anti-SSRF policy (public HTTP/HTTPS required).'
                ];
            } else {
                $payloadArr = [
                    'source'     => 'atelier-ops',
                    'event'      => $eventType,
                    'subject'    => $subject,
                    'text'       => $textBody,
                    'details'    => $details,
                    'timestamp'  => gmdate('c')
                ];
                $payloadJson = json_encode($payloadArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $headers = [
                    'Content-Type: application/json',
                    'User-Agent: Atelier-OpsNotifier/1.0',
                    'X-Atelier-Event: ' . preg_replace('/[^a-zA-Z0-9._-]/', '', $eventType)
                ];
                if (!empty($settings['ops_webhook_secret_enc'])) {
                    $dec = CredentialVault::decryptJson($root, (string)$settings['ops_webhook_secret_enc']);
                    $secret = (string)($dec['secret'] ?? '');
                    if ($secret !== '') {
                        $sig = hash_hmac('sha256', (string)$payloadJson, $secret);
                        $headers[] = 'X-Atelier-Signature: sha256=' . $sig;
                    }
                }

                if ($httpFetcher !== null) {
                    $results['webhook'] = $httpFetcher($webhookUrl, $headers, $payloadJson);
                } else {
                    $resp = UrlValidator::safeCurlFetch($webhookUrl, [
                        'method'           => 'POST',
                        'headers'          => $headers,
                        'post_data'        => $payloadJson,
                        'connect_timeout'  => 4,
                        'timeout'          => 8,
                        'follow_redirects' => false,
                        'max_bytes'        => 65536
                    ]);
                    $results['webhook'] = [
                        'success'     => !empty($resp['success']) && (int)($resp['status_code'] ?? 0) >= 200 && (int)($resp['status_code'] ?? 0) < 300,
                        'status_code' => (int)($resp['status_code'] ?? 0),
                        'error'       => (string)($resp['error'] ?? '')
                    ];
                }
            }
        }

        $emailOk = ($results['email'] === null) || !empty($results['email']['success']);
        $hookOk = ($results['webhook'] === null) || !empty($results['webhook']['success']);
        $results['success'] = $emailOk && $hookOk;

        AuditLogger::log($root, 'ops_notification_sent', $eventType, $results['success'] ? 'ok' : 'error', [
            'email_sent'   => $results['email'] !== null ? !empty($results['email']['success']) : null,
            'webhook_sent' => $results['webhook'] !== null ? !empty($results['webhook']['success']) : null
        ]);

        return $results;
    }
}
