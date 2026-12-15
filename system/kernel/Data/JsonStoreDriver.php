<?php
/**
 * Atelier by GallusTech - Atomic JSON Store Driver (Fallback when PDO_SQLITE is not loaded)
 * Mirrors the exact relational schema & semantics of SqliteStoreDriver using flock()-locked JSON tables
 * inside `storage/atelier_db/<table>.json`.
 */

namespace Atelier\Kernel\Data;

class JsonStoreDriver implements AtelierStoreInterface {

    /** @var string */
    private $dbDir;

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

    private const UNIQUE_COLUMNS = [
        'users'         => ['username'],
        'groups'        => ['name'],
        'share_links'   => ['token'],
        'polls'         => ['token'],
        'tags'          => ['slug'],
        'vault_keys'    => ['key_fingerprint'],
        'auth_tokens'   => ['token_hash'],
        'user_sessions' => ['session_token_hash'],
        'file_index'    => ['path']
    ];

    public function __construct(string $dbDir) {
        $this->dbDir = rtrim(str_replace('\\', '/', $dbDir), '/');
        if (!is_dir($this->dbDir)) {
            if (!@mkdir($this->dbDir, 0700, true) && !is_dir($this->dbDir)) {
                throw new \RuntimeException("Unable to create JSON store directory: {$this->dbDir}");
            }
        }
        @chmod($this->dbDir, 0700);
        $htaccess = $this->dbDir . '/.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n", LOCK_EX);
        }
    }

    public function getDriverName(): string {
        return 'json';
    }

    private function tablePath(string $table): string {
        if (!in_array($table, self::ALLOWED_TABLES, true)) {
            throw new \InvalidArgumentException("Unknown table: {$table}");
        }
        return $this->dbDir . '/' . $table . '.json';
    }

    /**
     * Reads and decodes a JSON table strictly (caller MUST hold at least LOCK_SH).
     * SEC-2026-H13: Fails closed with RuntimeException if an existing table file cannot be read
     * or contains empty/corrupted JSON (never silently returns empty rows).
     */
    private function readTable(string $table): array {
        $path = $this->tablePath($table);
        clearstatcache(true, $path);
        if (!file_exists($path)) {
            return ['next_id' => 1, 'rows' => []];
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException("JSON table '{$table}' exists but is not readable.");
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            throw new \RuntimeException("JSON table '{$table}' is empty or unreadable.");
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || !isset($decoded['rows']) || !is_array($decoded['rows'])) {
            throw new \RuntimeException("Corrupted JSON table '{$table}': " . json_last_error_msg());
        }
        return [
            'next_id' => isset($decoded['next_id']) && is_numeric($decoded['next_id']) ? max(1, (int)$decoded['next_id']) : 1,
            'rows'    => $decoded['rows']
        ];
    }

    /**
     * Atomically serializes and commits a JSON table with `0600` permissions (caller MUST hold LOCK_EX).
     * SEC-2026-H13: Throws RuntimeException if `json_encode()` fails (prevents 0-byte table wipe)
     * or if disk write/commit fails.
     */
    private function writeTable(string $table, array $payload): bool {
        $path = $this->tablePath($table);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException("Failed to JSON-encode table '{$table}': " . json_last_error_msg());
        }

        $tmp = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(6));
        $fh = @fopen($tmp, 'wb');
        if ($fh === false) {
            throw new \RuntimeException("Unable to open temporary file for JSON table '{$table}'.");
        }
        @chmod($tmp, 0600);
        $expectedLen = strlen($json);
        $written = @fwrite($fh, $json);
        $flushed = @fflush($fh);
        if (function_exists('fsync')) {
            @fsync($fh);
        }
        @fclose($fh);

        if ($written !== $expectedLen || !$flushed) {
            @unlink($tmp);
            throw new \RuntimeException("Incomplete write to temporary file for JSON table '{$table}'.");
        }

        if (!@rename($tmp, $path)) {
            // Windows fallback when destination is transiently inspected: rewrite in place under active LOCK_EX
            $directFh = @fopen($path, 'c+b');
            if ($directFh === false) {
                @unlink($tmp);
                throw new \RuntimeException("Failed to commit JSON table '{$table}'.");
            }
            @chmod($path, 0600);
            $okDirect = @ftruncate($directFh, 0)
                && @rewind($directFh)
                && (@fwrite($directFh, $json) === $expectedLen)
                && @fflush($directFh);
            if (function_exists('fsync')) {
                @fsync($directFh);
            }
            @fclose($directFh);
            @unlink($tmp);
            if (!$okDirect) {
                throw new \RuntimeException("Failed to commit fallback write for JSON table '{$table}'.");
            }
        }
        @chmod($path, 0600);
        return true;
    }

    private function matches(array $row, array $where): bool {
        foreach ($where as $col => $val) {
            $exists = array_key_exists($col, $row);
            $rowVal = $exists ? $row[$col] : null;
            if ($val === null) {
                if ($rowVal !== null) return false;
            } else {
                if ($rowVal === null) return false;
                if ((string)$rowVal !== (string)$val) return false;
            }
        }
        return true;
    }

    public function select(string $table, array $where = [], array $orderBy = [], ?int $limit = null): array {
        $tbl = $this->withTableLock($table, LOCK_SH, function () use ($table): array {
            return $this->readTable($table);
        });
        $rows = [];
        foreach ($tbl['rows'] as $row) {
            if ($this->matches($row, $where)) {
                $rows[] = $row;
            }
        }

        if (!empty($orderBy)) {
            usort($rows, function ($a, $b) use ($orderBy) {
                foreach ($orderBy as $col => $dir) {
                    $va = $a[$col] ?? null;
                    $vb = $b[$col] ?? null;
                    if ($va == $vb) continue;
                    $cmp = (is_numeric($va) && is_numeric($vb))
                        ? (($va < $vb) ? -1 : 1)
                        : strcmp((string)$va, (string)$vb);
                    return strtoupper((string)$dir) === 'DESC' ? -$cmp : $cmp;
                }
                return 0;
            });
        }

        if ($limit !== null && $limit > 0) {
            $rows = array_slice($rows, 0, $limit);
        }
        return $rows;
    }

    public function selectOne(string $table, array $where): ?array {
        $rows = $this->select($table, $where, [], 1);
        return $rows[0] ?? null;
    }

    /**
     * @return mixed
     */
    private function withTableLock(string $table, int $lockMode, callable $fn) {
        $lockPath = $this->tablePath($table) . '.lock';
        $fp = @fopen($lockPath, 'c+b');
        if ($fp === false) {
            throw new \RuntimeException("Unable to open lock file for JSON table '{$table}'.");
        }
        @chmod($lockPath, 0600);
        if (!@flock($fp, $lockMode)) {
            @fclose($fp);
            throw new \RuntimeException("Unable to acquire lock for JSON table '{$table}'.");
        }
        try {
            return $fn();
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    /**
     * @return int|string|false
     */
    public function insert(string $table, array $data) {
        return $this->withTableLock($table, LOCK_EX, function () use ($table, $data) {
            $tbl = $this->readTable($table);

            // Enforce declared UNIQUE constraints
            if (isset(self::UNIQUE_COLUMNS[$table])) {
                foreach (self::UNIQUE_COLUMNS[$table] as $uCol) {
                    if (isset($data[$uCol])) {
                        foreach ($tbl['rows'] as $existing) {
                            if (isset($existing[$uCol]) && (string)$existing[$uCol] === (string)$data[$uCol]) {
                                throw new \RuntimeException("UNIQUE constraint failed: {$table}.{$uCol}");
                            }
                        }
                    }
                }
            }

            if ($table !== 'item_metadata') {
                $id = $tbl['next_id']++;
                $data = array_merge(['id' => $id], $data);
            } else {
                $id = $data['item_path'] ?? '';
            }

            $tbl['rows'][] = $data;
            $this->writeTable($table, $tbl);
            return $id;
        });
    }

    public function upsert(string $table, string $pkColumn, array $data): bool {
        return (bool)$this->withTableLock($table, LOCK_EX, function () use ($table, $pkColumn, $data) {
            $tbl = $this->readTable($table);
            $pkVal = $data[$pkColumn] ?? null;
            $found = false;
            foreach ($tbl['rows'] as $i => $row) {
                if (isset($row[$pkColumn]) && (string)$row[$pkColumn] === (string)$pkVal) {
                    $tbl['rows'][$i] = array_merge($row, $data);
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $tbl['rows'][] = $data;
            }
            return $this->writeTable($table, $tbl);
        });
    }

    public function update(string $table, array $data, array $where): int {
        return (int)$this->withTableLock($table, LOCK_EX, function () use ($table, $data, $where) {
            $tbl = $this->readTable($table);
            $affected = 0;
            foreach ($tbl['rows'] as $i => $row) {
                if ($this->matches($row, $where)) {
                    $tbl['rows'][$i] = array_merge($row, $data);
                    $affected++;
                }
            }
            if ($affected > 0) {
                $this->writeTable($table, $tbl);
            }
            return $affected;
        });
    }

    public function delete(string $table, array $where): int {
        return (int)$this->withTableLock($table, LOCK_EX, function () use ($table, $where) {
            $tbl = $this->readTable($table);
            $kept = [];
            $deleted = 0;
            foreach ($tbl['rows'] as $row) {
                if ($this->matches($row, $where)) {
                    $deleted++;
                } else {
                    $kept[] = $row;
                }
            }
            if ($deleted > 0) {
                $tbl['rows'] = $kept;
                $this->writeTable($table, $tbl);
            }
            return $deleted;
        });
    }

    public function count(string $table, array $where = []): int {
        return count($this->select($table, $where));
    }
}
