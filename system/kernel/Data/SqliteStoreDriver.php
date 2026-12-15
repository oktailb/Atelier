<?php
/**
 * Atelier by GallusTech - SQLite WAL Store Driver (PDO_SQLITE)
 * Automatically runs versioned DDL migrations covering:
 * - users, groups, group_members (multi-user identity & RBAC)
 * - user_shares (folder mounts between users/groups, ready for E2EE wrapped keys)
 * - share_links (signed public/client links with expiry, password & quotas)
 * - acl_rules (fine-grained path ACLs complementing dotfiles)
 * - tags, item_tags (future tagging & classification engine)
 * - item_metadata, vault_keys (future classification & client-side E2EE cryptography)
 * - audit_logs (security & GDPR audit trail)
 */

namespace Atelier\Kernel\Data;

use PDO;

class SqliteStoreDriver implements AtelierStoreInterface {

    /** @var PDO */
    private $pdo;

    private const ALLOWED_TABLES = [
        'schema_migrations',
        'users',
        'groups',
        'group_members',
        'user_shares',
        'share_links',
        'acl_rules',
        'tags',
        'item_tags',
        'item_metadata',
        'vault_keys',
        'audit_logs',
        'auth_tokens',
        'user_sessions',
        'external_mounts',
        'file_index',
        'app_passwords',
        'background_jobs',
        'automation_rules',
        'automation_runs',
        'storage_meta',
        'calendars',
        'calendar_shares',
        'calendar_events',
        'share_proofing',
        'polls',
        'poll_responses'
    ];

    public function __construct(string $dbPath) {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $oldMask = @umask(0077);
        try {
            $this->pdo = new PDO('sqlite:' . $dbPath, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false
            ]);

            $this->pdo->exec('PRAGMA journal_mode = WAL;');
            $this->pdo->exec('PRAGMA synchronous = NORMAL;');
            $this->pdo->exec('PRAGMA foreign_keys = ON;');
            $this->pdo->exec('PRAGMA busy_timeout = 5000;');
        } finally {
            @umask($oldMask);
        }
        // SEC-2026-M15: Restrict SQLite database & WAL sidecar permissions to owner only (0600)
        if (is_file($dbPath)) @chmod($dbPath, 0600);
        if (is_file($dbPath . '-wal')) @chmod($dbPath . '-wal', 0600);
        if (is_file($dbPath . '-shm')) @chmod($dbPath . '-shm', 0600);

        $this->migrate();
    }

    public function getDriverName(): string {
        return 'sqlite';
    }

    public function getPdo(): PDO {
        return $this->pdo;
    }

    public function close(): void {
        unset($this->pdo);
    }

    private function assertIdentifier(string $name, bool $isTable = false): string {
        if ($isTable && !in_array($name, self::ALLOWED_TABLES, true)) {
            throw new \InvalidArgumentException("Unknown table: {$name}");
        }
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid SQL identifier: {$name}");
        }
        return $name;
    }

    private function migrate(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                applied_at INTEGER NOT NULL
            );
        ");

        $applied = [];
        $stmt = $this->pdo->query("SELECT version FROM schema_migrations");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $v) {
                $applied[(int)$v] = true;
            }
        }

        if (empty($applied[1])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS users (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        username TEXT NOT NULL UNIQUE,
                        display_name TEXT NOT NULL,
                        email TEXT DEFAULT '',
                        password_hash TEXT NOT NULL,
                        role TEXT NOT NULL DEFAULT 'user',
                        home_dir TEXT NOT NULL,
                        quota_bytes INTEGER NOT NULL DEFAULT 0,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        totp_secret TEXT DEFAULT NULL,
                        public_key TEXT DEFAULT NULL,
                        key_salt TEXT DEFAULT NULL,
                        preferences_json TEXT DEFAULT '{}',
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL,
                        last_login_at INTEGER DEFAULT NULL
                    );

                    CREATE TABLE IF NOT EXISTS groups (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        name TEXT NOT NULL UNIQUE,
                        display_name TEXT NOT NULL,
                        description TEXT DEFAULT '',
                        created_at INTEGER NOT NULL
                    );

                    CREATE TABLE IF NOT EXISTS group_members (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        group_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        role TEXT NOT NULL DEFAULT 'member',
                        added_at INTEGER NOT NULL,
                        UNIQUE(group_id, user_id),
                        FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
                        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                    );

                    CREATE TABLE IF NOT EXISTS user_shares (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        owner_user_id INTEGER NOT NULL,
                        source_path TEXT NOT NULL,
                        mount_name TEXT NOT NULL,
                        mount_icon TEXT NOT NULL DEFAULT '💽',
                        target_type TEXT NOT NULL DEFAULT 'user',
                        target_id INTEGER NOT NULL,
                        permission TEXT NOT NULL DEFAULT 'read',
                        show_on_desktop INTEGER NOT NULL DEFAULT 1,
                        crypto_wrapped_key TEXT DEFAULT NULL,
                        created_at INTEGER NOT NULL,
                        expires_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_user_shares_target ON user_shares(target_type, target_id);
                    CREATE INDEX IF NOT EXISTS idx_user_shares_owner ON user_shares(owner_user_id);

                    CREATE TABLE IF NOT EXISTS share_links (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        token TEXT NOT NULL UNIQUE,
                        owner_user_id INTEGER NOT NULL,
                        target_path TEXT NOT NULL,
                        label TEXT NOT NULL DEFAULT '',
                        mode TEXT NOT NULL DEFAULT 'read',
                        password_hash TEXT DEFAULT NULL,
                        expires_at INTEGER DEFAULT NULL,
                        max_downloads INTEGER DEFAULT NULL,
                        download_count INTEGER NOT NULL DEFAULT 0,
                        allow_zip INTEGER NOT NULL DEFAULT 1,
                        watermark_text TEXT DEFAULT NULL,
                        created_at INTEGER NOT NULL,
                        revoked_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_share_links_token ON share_links(token);

                    CREATE TABLE IF NOT EXISTS acl_rules (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        path TEXT NOT NULL,
                        subject_type TEXT NOT NULL,
                        subject_id INTEGER NOT NULL DEFAULT 0,
                        permission TEXT NOT NULL DEFAULT 'read',
                        inherit INTEGER NOT NULL DEFAULT 1,
                        created_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_acl_rules_path ON acl_rules(path);

                    CREATE TABLE IF NOT EXISTS tags (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        slug TEXT NOT NULL UNIQUE,
                        label TEXT NOT NULL,
                        color TEXT NOT NULL DEFAULT '#6366f1',
                        namespace TEXT NOT NULL DEFAULT 'general',
                        owner_user_id INTEGER DEFAULT NULL,
                        created_at INTEGER NOT NULL
                    );

                    CREATE TABLE IF NOT EXISTS item_tags (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        item_path TEXT NOT NULL,
                        tag_id INTEGER NOT NULL,
                        added_by_user_id INTEGER DEFAULT NULL,
                        confidence REAL NOT NULL DEFAULT 1.0,
                        created_at INTEGER NOT NULL,
                        UNIQUE(item_path, tag_id),
                        FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_item_tags_path ON item_tags(item_path);

                    CREATE TABLE IF NOT EXISTS item_metadata (
                        item_path TEXT PRIMARY KEY,
                        classification TEXT NOT NULL DEFAULT 'internal',
                        is_encrypted INTEGER NOT NULL DEFAULT 0,
                        crypto_algo TEXT DEFAULT NULL,
                        crypto_key_id TEXT DEFAULT NULL,
                        crypto_iv TEXT DEFAULT NULL,
                        crypto_meta_json TEXT DEFAULT NULL,
                        custom_json TEXT DEFAULT '{}',
                        updated_at INTEGER NOT NULL
                    );

                    CREATE TABLE IF NOT EXISTS vault_keys (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        owner_user_id INTEGER NOT NULL,
                        key_fingerprint TEXT NOT NULL UNIQUE,
                        algorithm TEXT NOT NULL DEFAULT 'AES-256-GCM',
                        wrapped_key TEXT NOT NULL,
                        kdf_params_json TEXT DEFAULT '{}',
                        created_at INTEGER NOT NULL,
                        rotated_at INTEGER DEFAULT NULL
                    );

                    CREATE TABLE IF NOT EXISTS audit_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER DEFAULT NULL,
                        username TEXT DEFAULT 'guest',
                        action TEXT NOT NULL,
                        target_path TEXT DEFAULT '',
                        ip_address TEXT DEFAULT '',
                        status TEXT NOT NULL DEFAULT 'ok',
                        details_json TEXT DEFAULT '{}',
                        created_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_audit_logs_time ON audit_logs(created_at DESC);
                ");

                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([1, 'initial_atelier_phase1_schema', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[2])) {
            $this->pdo->beginTransaction();
            try {
                // Inspect existing columns on users before ALTER TABLE
                $existingCols = [];
                $colStmt = $this->pdo->query("PRAGMA table_info(users)");
                if ($colStmt) {
                    foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $existingCols[(string)$c['name']] = true;
                    }
                }
                $alterCols = [
                    'email_verified_at'        => "ALTER TABLE users ADD COLUMN email_verified_at INTEGER DEFAULT NULL",
                    'approval_status'          => "ALTER TABLE users ADD COLUMN approval_status TEXT NOT NULL DEFAULT 'approved'",
                    'totp_confirmed_at'        => "ALTER TABLE users ADD COLUMN totp_confirmed_at INTEGER DEFAULT NULL",
                    'totp_recovery_codes_json' => "ALTER TABLE users ADD COLUMN totp_recovery_codes_json TEXT DEFAULT NULL",
                    'totp_last_step'           => "ALTER TABLE users ADD COLUMN totp_last_step INTEGER DEFAULT NULL"
                ];
                foreach ($alterCols as $colName => $sql) {
                    if (empty($existingCols[$colName])) {
                        $this->pdo->exec($sql);
                    }
                }

                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS auth_tokens (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER DEFAULT NULL,
                        token_hash TEXT NOT NULL UNIQUE,
                        type TEXT NOT NULL,
                        target_email TEXT DEFAULT '',
                        meta_json TEXT DEFAULT '{}',
                        expires_at INTEGER NOT NULL,
                        used_at INTEGER DEFAULT NULL,
                        created_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_auth_tokens_hash ON auth_tokens(token_hash);
                    CREATE INDEX IF NOT EXISTS idx_auth_tokens_type ON auth_tokens(type);
                ");

                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([2, 'atelier_phase_a2_self_registration_2fa', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[3])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS user_sessions (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        session_token_hash TEXT NOT NULL UNIQUE,
                        user_id INTEGER DEFAULT NULL,
                        username TEXT NOT NULL,
                        ip_address TEXT DEFAULT '',
                        user_agent TEXT DEFAULT '',
                        created_at INTEGER NOT NULL,
                        last_seen_at INTEGER NOT NULL,
                        revoked_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_user_sessions_user ON user_sessions(user_id);
                    CREATE INDEX IF NOT EXISTS idx_user_sessions_hash ON user_sessions(session_token_hash);
                ");
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([3, 'atelier_phase_a2_active_sessions', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[4])) {
            $this->pdo->beginTransaction();
            try {
                foreach (['users', 'groups'] as $tbl) {
                    $existingCols = [];
                    $colStmt = $this->pdo->query("PRAGMA table_info({$tbl})");
                    if ($colStmt) {
                        foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                            $existingCols[(string)$c['name']] = true;
                        }
                    }
                    if (empty($existingCols['permissions_json'])) {
                        $this->pdo->exec("ALTER TABLE {$tbl} ADD COLUMN permissions_json TEXT DEFAULT '{}'");
                    }
                }
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([4, 'atelier_role_group_user_permissions', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[5])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS external_mounts (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        owner_user_id INTEGER DEFAULT NULL,
                        target_type TEXT NOT NULL DEFAULT 'user',
                        target_id INTEGER NOT NULL DEFAULT 0,
                        driver TEXT NOT NULL,
                        mount_name TEXT NOT NULL,
                        mount_icon TEXT NOT NULL DEFAULT '☁️',
                        permission TEXT NOT NULL DEFAULT 'read',
                        show_on_desktop INTEGER NOT NULL DEFAULT 1,
                        config_enc TEXT NOT NULL DEFAULT '',
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_external_mounts_owner ON external_mounts(owner_user_id);

                    CREATE TABLE IF NOT EXISTS file_index (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        path TEXT NOT NULL UNIQUE,
                        parent_dir TEXT NOT NULL DEFAULT '',
                        name TEXT NOT NULL,
                        extension TEXT NOT NULL DEFAULT '',
                        category TEXT NOT NULL DEFAULT 'other',
                        size_bytes INTEGER NOT NULL DEFAULT 0,
                        mtime INTEGER NOT NULL DEFAULT 0,
                        has_gps INTEGER NOT NULL DEFAULT 0,
                        lat REAL DEFAULT NULL,
                        lng REAL DEFAULT NULL,
                        comment TEXT DEFAULT '',
                        tags_text TEXT DEFAULT '',
                        indexed_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_file_index_parent ON file_index(parent_dir);
                    CREATE INDEX IF NOT EXISTS idx_file_index_name ON file_index(name);
                    CREATE INDEX IF NOT EXISTS idx_file_index_cat ON file_index(category);
                ");
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([5, 'atelier_phase_b_external_mounts_and_file_index', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[6])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS app_passwords (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        label TEXT NOT NULL,
                        token_prefix TEXT NOT NULL,
                        secret_hash TEXT NOT NULL,
                        scope TEXT NOT NULL DEFAULT 'write',
                        created_at INTEGER NOT NULL,
                        last_used_at INTEGER DEFAULT NULL,
                        revoked_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_app_passwords_user ON app_passwords(user_id);
                    CREATE INDEX IF NOT EXISTS idx_app_passwords_prefix ON app_passwords(token_prefix);

                    CREATE TABLE IF NOT EXISTS background_jobs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        job_type TEXT NOT NULL,
                        owner_user_id INTEGER DEFAULT NULL,
                        status TEXT NOT NULL DEFAULT 'pending',
                        priority INTEGER NOT NULL DEFAULT 50,
                        payload_json TEXT NOT NULL DEFAULT '{}',
                        result_json TEXT DEFAULT NULL,
                        progress INTEGER NOT NULL DEFAULT 0,
                        attempts INTEGER NOT NULL DEFAULT 0,
                        max_attempts INTEGER NOT NULL DEFAULT 3,
                        last_error TEXT DEFAULT '',
                        created_at INTEGER NOT NULL,
                        started_at INTEGER DEFAULT NULL,
                        completed_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_bg_jobs_status ON background_jobs(status, priority, created_at);
                    CREATE INDEX IF NOT EXISTS idx_bg_jobs_owner ON background_jobs(owner_user_id);
                ");
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([6, 'atelier_phase_c_webdav_app_passwords_and_jobs', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[7])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS automation_rules (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        owner_user_id INTEGER DEFAULT NULL,
                        name TEXT NOT NULL,
                        enabled INTEGER NOT NULL DEFAULT 1,
                        trigger_type TEXT NOT NULL,
                        trigger_config_json TEXT NOT NULL DEFAULT '{}',
                        action_type TEXT NOT NULL,
                        action_config_json TEXT NOT NULL DEFAULT '{}',
                        ai_daily_quota INTEGER NOT NULL DEFAULT 20,
                        last_run_at INTEGER DEFAULT NULL,
                        last_status TEXT DEFAULT NULL,
                        run_count INTEGER NOT NULL DEFAULT 0,
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_automation_rules_trigger ON automation_rules(trigger_type, enabled);
                    CREATE INDEX IF NOT EXISTS idx_automation_rules_owner ON automation_rules(owner_user_id);

                    CREATE TABLE IF NOT EXISTS automation_runs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        rule_id INTEGER NOT NULL,
                        owner_user_id INTEGER DEFAULT NULL,
                        trigger_type TEXT NOT NULL,
                        target_path TEXT NOT NULL DEFAULT '',
                        depth INTEGER NOT NULL DEFAULT 0,
                        status TEXT NOT NULL DEFAULT 'queued',
                        summary TEXT NOT NULL DEFAULT '',
                        error_message TEXT NOT NULL DEFAULT '',
                        duration_ms INTEGER NOT NULL DEFAULT 0,
                        created_at INTEGER NOT NULL,
                        completed_at INTEGER DEFAULT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_automation_runs_rule ON automation_runs(rule_id, created_at);
                    CREATE INDEX IF NOT EXISTS idx_automation_runs_owner ON automation_runs(owner_user_id, created_at);
                ");
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([7, 'atelier_phase_h_automation_workflows', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[8])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS storage_meta (
                        meta_key TEXT PRIMARY KEY,
                        meta_value TEXT NOT NULL DEFAULT '',
                        updated_at INTEGER NOT NULL
                    );
                ");
                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '8', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([8, 'atelier_phase_i_lot3_storage_schema_tracking', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[9])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS calendars (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        owner_user_id INTEGER NOT NULL DEFAULT 0,
                        name TEXT NOT NULL,
                        color TEXT NOT NULL DEFAULT '#3b82f6',
                        description TEXT NOT NULL DEFAULT '',
                        timezone TEXT NOT NULL DEFAULT 'Europe/Paris',
                        is_default INTEGER NOT NULL DEFAULT 0,
                        feed_token TEXT NOT NULL DEFAULT '',
                        booking_enabled INTEGER NOT NULL DEFAULT 0,
                        booking_token TEXT NOT NULL DEFAULT '',
                        booking_config_json TEXT NOT NULL DEFAULT '{}',
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_calendars_owner ON calendars(owner_user_id);
                    CREATE INDEX IF NOT EXISTS idx_calendars_feed ON calendars(feed_token);
                    CREATE INDEX IF NOT EXISTS idx_calendars_booking ON calendars(booking_token);

                    CREATE TABLE IF NOT EXISTS calendar_shares (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        calendar_id INTEGER NOT NULL,
                        target_type TEXT NOT NULL DEFAULT 'user',
                        target_id INTEGER NOT NULL,
                        permission TEXT NOT NULL DEFAULT 'read',
                        created_at INTEGER NOT NULL,
                        FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_cal_shares_cal ON calendar_shares(calendar_id);
                    CREATE INDEX IF NOT EXISTS idx_cal_shares_target ON calendar_shares(target_type, target_id);

                    CREATE TABLE IF NOT EXISTS calendar_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        calendar_id INTEGER NOT NULL,
                        uid TEXT NOT NULL,
                        title TEXT NOT NULL,
                        description TEXT NOT NULL DEFAULT '',
                        location TEXT NOT NULL DEFAULT '',
                        start_ts INTEGER NOT NULL,
                        end_ts INTEGER NOT NULL,
                        all_day INTEGER NOT NULL DEFAULT 0,
                        rrule TEXT NOT NULL DEFAULT '',
                        reminder_minutes INTEGER NOT NULL DEFAULT 0,
                        reminder_sent_for_ts INTEGER NOT NULL DEFAULT 0,
                        attendees_json TEXT NOT NULL DEFAULT '[]',
                        vfs_path TEXT NOT NULL DEFAULT '',
                        created_by INTEGER NOT NULL DEFAULT 0,
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL,
                        FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_cal_events_cal ON calendar_events(calendar_id, start_ts);
                    CREATE INDEX IF NOT EXISTS idx_cal_events_range ON calendar_events(start_ts, end_ts);
                ");
                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '9', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([9, 'atelier_feat12_calendar', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[10])) {
            $this->pdo->beginTransaction();
            try {
                $existingCols = [];
                $colStmt = $this->pdo->query("PRAGMA table_info(calendar_events)");
                if ($colStmt) {
                    foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $existingCols[(string)$c['name']] = true;
                    }
                }
                $alterCols = [
                    'color'                 => "ALTER TABLE calendar_events ADD COLUMN color TEXT NOT NULL DEFAULT ''",
                    'automations_json'      => "ALTER TABLE calendar_events ADD COLUMN automations_json TEXT NOT NULL DEFAULT '[]'",
                    'automations_fired_json'=> "ALTER TABLE calendar_events ADD COLUMN automations_fired_json TEXT NOT NULL DEFAULT '{}'"
                ];
                foreach ($alterCols as $colName => $sql) {
                    if (empty($existingCols[$colName])) {
                        $this->pdo->exec($sql);
                    }
                }
                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '10', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([10, 'atelier_feat12_calendar_enhancements', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[11])) {
            $this->pdo->beginTransaction();
            try {
                $evCols = [];
                $st1 = $this->pdo->query("PRAGMA table_info(calendar_events)");
                if ($st1) {
                    foreach ($st1->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $evCols[(string)$c['name']] = true;
                    }
                }
                if (empty($evCols['exdates_json'])) {
                    $this->pdo->exec("ALTER TABLE calendar_events ADD COLUMN exdates_json TEXT NOT NULL DEFAULT '[]'");
                }

                $calCols = [];
                $st2 = $this->pdo->query("PRAGMA table_info(calendars)");
                if ($st2) {
                    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $calCols[(string)$c['name']] = true;
                    }
                }
                if (empty($calCols['source_url'])) {
                    $this->pdo->exec("ALTER TABLE calendars ADD COLUMN source_url TEXT NOT NULL DEFAULT ''");
                }
                if (empty($calCols['last_synced_at'])) {
                    $this->pdo->exec("ALTER TABLE calendars ADD COLUMN last_synced_at INTEGER NOT NULL DEFAULT 0");
                }

                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '11', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([11, 'atelier_feat12_calendar_polish', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[12])) {
            $this->pdo->beginTransaction();
            try {
                $uCols = [];
                $stU = $this->pdo->query("PRAGMA table_info(users)");
                if ($stU) {
                    foreach ($stU->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $uCols[(string)$c['name']] = true;
                    }
                }
                if (empty($uCols['avatar_path'])) {
                    $this->pdo->exec("ALTER TABLE users ADD COLUMN avatar_path TEXT DEFAULT NULL");
                }

                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '12', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([12, 'atelier_user_avatar_path', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[13])) {
            $this->pdo->beginTransaction();
            try {
                $slCols = [];
                $stSl = $this->pdo->query("PRAGMA table_info(share_links)");
                if ($stSl) {
                    foreach ($stSl->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $slCols[(string)$c['name']] = true;
                    }
                }
                $addShareCols = [
                    'delivery_layout'    => "ALTER TABLE share_links ADD COLUMN delivery_layout TEXT NOT NULL DEFAULT 'mosaic'",
                    'allow_proofing'     => "ALTER TABLE share_links ADD COLUMN allow_proofing INTEGER NOT NULL DEFAULT 1",
                    'allow_hd_download'  => "ALTER TABLE share_links ADD COLUMN allow_hd_download INTEGER NOT NULL DEFAULT 1",
                    'watermark_opacity'  => "ALTER TABLE share_links ADD COLUMN watermark_opacity INTEGER NOT NULL DEFAULT 35",
                    'watermark_position' => "ALTER TABLE share_links ADD COLUMN watermark_position TEXT NOT NULL DEFAULT 'diagonal'",
                    'client_message'     => "ALTER TABLE share_links ADD COLUMN client_message TEXT DEFAULT ''",
                    'proofing_locked'    => "ALTER TABLE share_links ADD COLUMN proofing_locked INTEGER NOT NULL DEFAULT 0"
                ];
                foreach ($addShareCols as $col => $sql) {
                    if (empty($slCols[$col])) {
                        $this->pdo->exec($sql);
                    }
                }

                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS share_proofing (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        share_link_id INTEGER NOT NULL,
                        item_rel_path TEXT NOT NULL,
                        entry_type TEXT NOT NULL DEFAULT 'favorite',
                        client_name TEXT NOT NULL DEFAULT '',
                        is_favorite INTEGER NOT NULL DEFAULT 0,
                        rating INTEGER NOT NULL DEFAULT 0,
                        comment TEXT NOT NULL DEFAULT '',
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL,
                        FOREIGN KEY (share_link_id) REFERENCES share_links(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_share_proofing_link ON share_proofing(share_link_id, item_rel_path);
                ");

                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '13', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([13, 'atelier_phase_d_delivery_gallery', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[14])) {
            $this->pdo->beginTransaction();
            try {
                $shareCols = [];
                $colStmt = $this->pdo->query("PRAGMA table_info(share_links)");
                if ($colStmt) {
                    foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $shareCols[(string)($c['name'] ?? '')] = true;
                    }
                }
                if (empty($shareCols['e2ee_keyring'])) {
                    $this->pdo->exec("ALTER TABLE share_links ADD COLUMN e2ee_keyring TEXT DEFAULT NULL");
                }

                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '14', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([14, 'atelier_e2ee_zk_share_links', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        if (empty($applied[15])) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS polls (
                        id TEXT PRIMARY KEY,
                        owner_user_id INTEGER NOT NULL DEFAULT 0,
                        owner_username TEXT NOT NULL DEFAULT '',
                        token TEXT NOT NULL UNIQUE,
                        kind TEXT NOT NULL DEFAULT 'date_poll',
                        title TEXT NOT NULL,
                        description TEXT NOT NULL DEFAULT '',
                        location TEXT NOT NULL DEFAULT '',
                        timezone TEXT NOT NULL DEFAULT 'Europe/Paris',
                        schema_json TEXT NOT NULL DEFAULT '[]',
                        settings_json TEXT NOT NULL DEFAULT '{}',
                        password_hash TEXT DEFAULT NULL,
                        expires_at INTEGER DEFAULT NULL,
                        max_responses INTEGER DEFAULT NULL,
                        status TEXT NOT NULL DEFAULT 'open',
                        calendar_event_id TEXT DEFAULT NULL,
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS idx_polls_owner ON polls(owner_user_id, updated_at);
                    CREATE INDEX IF NOT EXISTS idx_polls_token ON polls(token);

                    CREATE TABLE IF NOT EXISTS poll_responses (
                        id TEXT PRIMARY KEY,
                        poll_id TEXT NOT NULL,
                        respondent_user_id INTEGER DEFAULT NULL,
                        respondent_name TEXT NOT NULL DEFAULT '',
                        respondent_email TEXT NOT NULL DEFAULT '',
                        answers_json TEXT NOT NULL DEFAULT '{}',
                        comment TEXT NOT NULL DEFAULT '',
                        ip_hash TEXT NOT NULL DEFAULT '',
                        created_at INTEGER NOT NULL,
                        updated_at INTEGER NOT NULL,
                        FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_poll_responses_poll ON poll_responses(poll_id, created_at);
                ");

                $metaIns = $this->pdo->prepare("INSERT OR REPLACE INTO storage_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)");
                $metaIns->execute(['storage_schema_version', '15', time()]);

                $ins = $this->pdo->prepare("INSERT OR IGNORE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)");
                $ins->execute([15, 'atelier_feat13_polls_and_forms', time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }
    }

    private function buildWhere(array $where): array {
        if (empty($where)) {
            return ['', []];
        }
        $clauses = [];
        $values = [];
        foreach ($where as $col => $val) {
            $safeCol = $this->assertIdentifier((string)$col);
            if ($val === null) {
                $clauses[] = "{$safeCol} IS NULL";
            } else {
                $clauses[] = "{$safeCol} = ?";
                $values[] = $val;
            }
        }
        return [' WHERE ' . implode(' AND ', $clauses), $values];
    }

    public function select(string $table, array $where = [], array $orderBy = [], ?int $limit = null): array {
        $safeTable = $this->assertIdentifier($table, true);
        list($whereSql, $params) = $this->buildWhere($where);
        $orderSql = '';
        if (!empty($orderBy)) {
            $parts = [];
            foreach ($orderBy as $col => $dir) {
                $safeCol = $this->assertIdentifier((string)$col);
                $safeDir = strtoupper((string)$dir) === 'DESC' ? 'DESC' : 'ASC';
                $parts[] = "{$safeCol} {$safeDir}";
            }
            $orderSql = ' ORDER BY ' . implode(', ', $parts);
        }
        $limitSql = ($limit !== null && $limit > 0) ? (' LIMIT ' . (int)$limit) : '';
        $stmt = $this->pdo->prepare("SELECT * FROM {$safeTable}{$whereSql}{$orderSql}{$limitSql}");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function selectOne(string $table, array $where): ?array {
        $rows = $this->select($table, $where, [], 1);
        return $rows[0] ?? null;
    }

    /**
     * @return int|string|false
     */
    public function insert(string $table, array $data) {
        $safeTable = $this->assertIdentifier($table, true);
        $cols = [];
        $placeholders = [];
        $values = [];
        foreach ($data as $col => $val) {
            $cols[] = $this->assertIdentifier((string)$col);
            $placeholders[] = '?';
            $values[] = $val;
        }
        $sql = "INSERT INTO {$safeTable} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);
        $lastId = $this->pdo->lastInsertId();
        return is_numeric($lastId) ? (int)$lastId : $lastId;
    }

    public function upsert(string $table, string $pkColumn, array $data): bool {
        $safeTable = $this->assertIdentifier($table, true);
        $this->assertIdentifier($pkColumn);
        $cols = [];
        $placeholders = [];
        $values = [];
        foreach ($data as $col => $val) {
            $cols[] = $this->assertIdentifier((string)$col);
            $placeholders[] = '?';
            $values[] = $val;
        }
        $sql = "INSERT OR REPLACE INTO {$safeTable} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($values);
    }

    public function update(string $table, array $data, array $where): int {
        $safeTable = $this->assertIdentifier($table, true);
        if (empty($data)) return 0;
        $sets = [];
        $values = [];
        foreach ($data as $col => $val) {
            $sets[] = $this->assertIdentifier((string)$col) . ' = ?';
            $values[] = $val;
        }
        list($whereSql, $whereValues) = $this->buildWhere($where);
        $sql = "UPDATE {$safeTable} SET " . implode(', ', $sets) . $whereSql;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($values, $whereValues));
        return $stmt->rowCount();
    }

    public function delete(string $table, array $where): int {
        $safeTable = $this->assertIdentifier($table, true);
        list($whereSql, $whereValues) = $this->buildWhere($where);
        $stmt = $this->pdo->prepare("DELETE FROM {$safeTable}{$whereSql}");
        $stmt->execute($whereValues);
        return $stmt->rowCount();
    }

    public function count(string $table, array $where = []): int {
        $safeTable = $this->assertIdentifier($table, true);
        list($whereSql, $whereValues) = $this->buildWhere($where);
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$safeTable}{$whereSql}");
        $stmt->execute($whereValues);
        return (int)$stmt->fetchColumn();
    }
}
