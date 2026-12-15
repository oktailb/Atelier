<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency FTPS / FTP Storage Driver (Phase B, Lot B.3)
 * Uses native PHP `ext-ftp`. Explicit TLS (`ftp_ssl_connect`) is mandatory by default;
 * plain unencrypted FTP requires explicit administrator opt-in (`allow_insecure_ftp = true`).
 * Protected against SSRF via UrlValidator before opening any socket.
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Security\UrlValidator;

class FtpStorageDriver implements StorageDriverInterface {

    /** Hard ceiling for in-memory file reads (`readContent`), preventing OOM / disk exhaustion (SEC-2026-H05). */
    public const MAX_READ_BYTES = 67108864; // 64 MiB

    /** Maximum recursive directory deletion depth (prevents symlink loops). */
    private const MAX_DELETE_DEPTH = 20;

    /** @var string */
    private $host;
    /** @var int */
    private $port;
    /** @var string */
    private $username;
    /** @var string */
    private $password;
    /** @var string */
    private $basePath;
    /** @var string */
    private $tlsMode;
    /** @var bool */
    private $allowInsecureFtp;
    /** @var bool */
    private $allowPrivateLan;
    /** @var bool */
    private $passive;
    /** @var int */
    private $timeout;
    /** @var int */
    private $maxReadBytes;

    public function __construct(array $config) {
        $this->host = trim((string)($config['host'] ?? ''));
        $port = (int)($config['port'] ?? 21);
        $this->port = ($port > 0 && $port <= 65535) ? $port : 21;
        $this->username = (string)($config['username'] ?? 'anonymous');
        $this->password = (string)($config['password'] ?? '');
        $bp = trim(str_replace('\\', '/', (string)($config['base_path'] ?? '/')), '/');
        $this->basePath = $bp !== '' ? ('/' . $bp) : '';
        $tls = strtolower(trim((string)($config['tls_mode'] ?? 'explicit')));
        $this->tlsMode = in_array($tls, ['explicit', 'none'], true) ? $tls : 'explicit';
        $this->allowInsecureFtp = !empty($config['allow_insecure_ftp']);
        $this->allowPrivateLan = !empty($config['allow_private_lan']);
        $this->passive = !array_key_exists('passive', $config) || !empty($config['passive']);
        $this->timeout = max(5, min(60, (int)($config['timeout'] ?? 15)));
        $cfgMax = isset($config['max_read_bytes']) ? (int)$config['max_read_bytes'] : self::MAX_READ_BYTES;
        $this->maxReadBytes = ($cfgMax > 0)
            ? max(1024, min(self::MAX_READ_BYTES, $cfgMax))
            : self::MAX_READ_BYTES;
    }

    public function getMaxReadBytes(): int {
        return $this->maxReadBytes;
    }

    public function getDriverName(): string {
        return 'ftp';
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid FTP path.');
            }
        }
        return implode('/', $parts);
    }

    public function buildRemotePath(string $relPath): string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return $this->basePath !== '' ? $this->basePath : '/';
        }
        return ($this->basePath !== '' ? $this->basePath : '') . '/' . $rel;
    }

    /**
     * Validates host & security policy before opening a network socket (unit-testable).
     * Resolves and pins a single validated IP address (`resolved_ip`) so `connect()` never
     * re-resolves DNS (anti-DNS-rebinding, SEC-2026-H05).
     *
     * @return array{ok: bool, error: string, resolved_ip?: string}
     */
    public function validatePolicy(): array {
        $rawHost = $this->host;
        if ($rawHost === '') {
            return ['ok' => false, 'error' => 'Valid FTP hostname is required.'];
        }
        $cleanHost = $rawHost;
        if (strpos($rawHost, '[') !== false || strpos($rawHost, ']') !== false) {
            if (substr($rawHost, 0, 1) !== '[' || substr($rawHost, -1) !== ']') {
                return ['ok' => false, 'error' => 'Valid FTP hostname is required.'];
            }
            $inner = substr($rawHost, 1, -1);
            if (filter_var($inner, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return ['ok' => false, 'error' => 'Valid FTP IPv6 literal is required.'];
            }
            $cleanHost = $inner;
        }
        if ($cleanHost === '' || preg_match('/[\x00-\x20\x7f\/\\\\@?#]/', $cleanHost)) {
            return ['ok' => false, 'error' => 'Valid FTP hostname is required.'];
        }
        if (strpos($cleanHost, ':') !== false && filter_var($cleanHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return ['ok' => false, 'error' => 'Valid FTP hostname is required (do not embed port in host).'];
        }
        if ($this->tlsMode === 'none' && !$this->allowInsecureFtp) {
            return [
                'ok'    => false,
                'error' => 'Plain unencrypted FTP is blocked by default. Use Explicit FTPS (TLS) or enable admin opt-in.'
            ];
        }
        $urlHost = (strpos($cleanHost, ':') !== false) ? ('[' . $cleanHost . ']') : $cleanHost;
        $checkUrl = 'https://' . $urlHost . ':' . $this->port . '/';
        $val = UrlValidator::validateExternalUrl($checkUrl, $this->allowPrivateLan);
        if (empty($val['ok'])) {
            return ['ok' => false, 'error' => 'SSRF protection blocked FTP host: ' . (string)($val['error'] ?? 'invalid host')];
        }
        $resolvedIp = trim((string)($val['resolved_ip'] ?? ''));
        if ($resolvedIp === '' || filter_var($resolvedIp, FILTER_VALIDATE_IP) === false) {
            return ['ok' => false, 'error' => 'SSRF protection: unable to resolve a valid pinned IP for FTP host.'];
        }
        return ['ok' => true, 'error' => '', 'resolved_ip' => $resolvedIp];
    }

    /**
     * Parses a single line from `ftp_rawlist()` (Unix ls -l or DOS/IIS format).
     * Public & static for deterministic unit testing.
     *
     * @return array{name: string, type: string, size: int, mtime: int}|null
     */
    public static function parseRawListLine(string $line): ?array {
        $line = trim($line);
        if ($line === '' || stripos($line, 'total ') === 0) {
            return null;
        }
        // Unix format: drwxr-xr-x 2 user group 4096 Jan 05 14:22 dirname
        if (preg_match('/^([dl\-])[rwxstST\-]{9}\s+\d+\s+\S+\s+\S+\s+(\d+)\s+([A-Za-z]{3}\s+\d{1,2}\s+(?:\d{2}:\d{2}|\d{4}))\s+(.+)$/', $line, $m)) {
            $typeChar = $m[1];
            $name = trim($m[4]);
            if ($typeChar === 'l' && strpos($name, ' -> ') !== false) {
                $name = trim((string)substr($name, 0, (int)strpos($name, ' -> ')));
            }
            if ($name === '.' || $name === '..' || $name === '') {
                return null;
            }
            $ts = @strtotime($m[3]);
            return [
                'name'  => $name,
                'type'  => $typeChar === 'd' ? 'dir' : 'file',
                'size'  => $typeChar === 'd' ? 0 : (int)$m[2],
                'mtime' => $ts !== false ? (int)$ts : 0
            ];
        }
        // Windows / IIS format: 01-15-25  03:45PM       <DIR>          Photos
        if (preg_match('/^(\d{2}-\d{2}-\d{2,4}\s+\d{2}:\d{2}[AP]M)\s+(<DIR>|\d+)\s+(.+)$/i', $line, $m)) {
            $name = trim($m[3]);
            if ($name === '.' || $name === '..' || $name === '') {
                return null;
            }
            $isDir = strcasecmp($m[2], '<DIR>') === 0;
            $ts = @strtotime($m[1]);
            return [
                'name'  => $name,
                'type'  => $isDir ? 'dir' : 'file',
                'size'  => $isDir ? 0 : (int)$m[2],
                'mtime' => $ts !== false ? (int)$ts : 0
            ];
        }
        return null;
    }

    /**
     * Opens an authenticated FTPS/FTP connection pinned to the validated IP address
     * with `FTP_USEPASVADDRESS = false` enforced fail-closed (SEC-2026-H05).
     *
     * @return array{0: mixed, 1: string}
     */
    private function connect(): array {
        $pol = $this->validatePolicy();
        if (empty($pol['ok'])) {
            return [null, (string)$pol['error']];
        }
        $pinnedIp = trim((string)($pol['resolved_ip'] ?? ''));
        if ($pinnedIp === '' || filter_var($pinnedIp, FILTER_VALIDATE_IP) === false) {
            return [null, 'SSRF protection: failed to resolve a valid pinned IP address for FTP host.'];
        }
        if (!extension_loaded('ftp')) {
            return [null, 'PHP extension ext-ftp is not installed on this server.'];
        }

        // Connect strictly to the pinned IP (prevents DNS rebinding TOCTOU between validation and connect)
        if ($this->tlsMode === 'explicit') {
            if (!function_exists('ftp_ssl_connect')) {
                return [null, 'FTPS (ftp_ssl_connect) requires PHP ext-ftp compiled with OpenSSL support.'];
            }
            $conn = @ftp_ssl_connect($pinnedIp, $this->port, $this->timeout);
        } else {
            if (!function_exists('ftp_connect')) {
                return [null, 'PHP extension ext-ftp is not available.'];
            }
            $conn = @ftp_connect($pinnedIp, $this->port, $this->timeout);
        }

        if ($conn === false) {
            return [null, 'Could not connect to FTP(S) server ' . $this->host . ':' . $this->port . '.'];
        }

        if (!@ftp_login($conn, $this->username, $this->password)) {
            @ftp_close($conn);
            return [null, 'FTP(S) authentication failed for user ' . $this->username . '.'];
        }

        // SEC-2026-H05: Force PHP ext-ftp to ignore any IPv4 address injected by a remote server in `227 PASV`
        // and always open passive data sockets strictly to the control channel peer IP (fail-closed).
        @ftp_set_option($conn, FTP_USEPASVADDRESS, false);
        if (@ftp_get_option($conn, FTP_USEPASVADDRESS) !== false) {
            @ftp_close($conn);
            return [null, 'SSRF protection: unable to lock FTP passive data channel to control peer IP (FTP_USEPASVADDRESS=false).'];
        }

        if ($this->passive) {
            if (!@ftp_pasv($conn, true)) {
                @ftp_close($conn);
                return [null, 'Unable to enable FTP passive mode.'];
            }
        }
        return [$conn, ''];
    }

    /**
     * @param mixed $conn
     */
    private function disconnect($conn): void {
        if ($conn !== null && $conn !== false && function_exists('ftp_close')) {
            @ftp_close($conn);
        }
    }

    public function listDir(string $relPath = ''): array {
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return ['directories' => [], 'files' => []];
        }
        try {
            $rel = $this->normalizeRel($relPath);
            $remoteDir = $this->buildRemotePath($rel);
            $dirs = [];
            $files = [];

            if (function_exists('ftp_mlsd')) {
                $mlsd = @ftp_mlsd($conn, $remoteDir);
                if (is_array($mlsd)) {
                    foreach ($mlsd as $entry) {
                        $name = (string)($entry['name'] ?? '');
                        $type = strtolower((string)($entry['type'] ?? ''));
                        if ($name === '' || $name === '.' || $name === '..' || $type === 'cdir' || $type === 'pdir') {
                            continue;
                        }
                        $isDir = ($type === 'dir');
                        $mtime = 0;
                        if (!empty($entry['modify'])) {
                            $parsed = @\DateTime::createFromFormat('YmdHis', substr((string)$entry['modify'], 0, 14), new \DateTimeZone('UTC'));
                            if ($parsed) $mtime = $parsed->getTimestamp();
                        }
                        $childPath = $rel !== '' ? ($rel . '/' . $name) : $name;
                        if ($isDir) {
                            $dirs[] = ['name' => $name, 'path' => $childPath, 'mtime' => $mtime];
                        } else {
                            $files[] = [
                                'name'  => $name,
                                'path'  => $childPath,
                                'size'  => (int)($entry['size'] ?? 0),
                                'mtime' => $mtime,
                                'mime'  => 'application/octet-stream'
                            ];
                        }
                    }
                    return ['directories' => $dirs, 'files' => $files];
                }
            }

            $raw = @ftp_rawlist($conn, $remoteDir);
            if (is_array($raw)) {
                foreach ($raw as $line) {
                    $parsed = self::parseRawListLine((string)$line);
                    if (!$parsed) continue;
                    $childPath = $rel !== '' ? ($rel . '/' . $parsed['name']) : $parsed['name'];
                    if ($parsed['type'] === 'dir') {
                        $dirs[] = ['name' => $parsed['name'], 'path' => $childPath, 'mtime' => $parsed['mtime']];
                    } else {
                        $files[] = [
                            'name'  => $parsed['name'],
                            'path'  => $childPath,
                            'size'  => $parsed['size'],
                            'mtime' => $parsed['mtime'],
                            'mime'  => 'application/octet-stream'
                        ];
                    }
                }
            }
            return ['directories' => $dirs, 'files' => $files];
        } finally {
            $this->disconnect($conn);
        }
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => '', 'path' => '', 'type' => 'dir', 'size' => 0, 'mtime' => 0];
        }
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return null;
        }
        try {
            $remote = $this->buildRemotePath($rel);
            $size = @ftp_size($conn, $remote);
            if ($size >= 0) {
                $mtime = @ftp_mdtm($conn, $remote);
                return [
                    'name'  => basename($rel),
                    'path'  => $rel,
                    'type'  => 'file',
                    'size'  => (int)$size,
                    'mtime' => $mtime > 0 ? (int)$mtime : 0
                ];
            }
            // Check if directory by attempting ftp_chdir
            $pwd = @ftp_pwd($conn);
            if (@ftp_chdir($conn, $remote)) {
                if (is_string($pwd) && $pwd !== '') {
                    @ftp_chdir($conn, $pwd);
                }
                return [
                    'name'  => basename($rel),
                    'path'  => $rel,
                    'type'  => 'dir',
                    'size'  => 0,
                    'mtime' => 0
                ];
            }
            return null;
        } finally {
            $this->disconnect($conn);
        }
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return null;
        }
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return null;
        }
        $tmp = @fopen('php://temp/maxmemory:2097152', 'r+b');
        if (!$tmp) {
            $this->disconnect($conn);
            return null;
        }
        try {
            $remote = $this->buildRemotePath($rel);

            // Fast pre-check via FTP SIZE (still enforced mid-stream below against lying servers)
            $remoteSize = @ftp_size($conn, $remote);
            if ($remoteSize > $this->maxReadBytes) {
                return null;
            }

            // SEC-2026-H05: Stream transfer in chunks via ftp_nb_fget and abort immediately if bytes exceed maxReadBytes
            if (function_exists('ftp_nb_fget') && function_exists('ftp_nb_continue')) {
                $ret = @ftp_nb_fget($conn, $tmp, $remote, FTP_BINARY);
                while ($ret === FTP_MOREDATA) {
                    $written = @ftell($tmp);
                    if ($written === false || $written > $this->maxReadBytes) {
                        return null;
                    }
                    $ret = @ftp_nb_continue($conn);
                }
                if ($ret !== FTP_FINISHED) {
                    return null;
                }
            } else {
                if (!@ftp_fget($conn, $tmp, $remote, FTP_BINARY)) {
                    return null;
                }
            }

            $st = @fstat($tmp);
            if (is_array($st) && isset($st['size']) && (int)$st['size'] > $this->maxReadBytes) {
                return null;
            }

            rewind($tmp);
            $data = stream_get_contents($tmp, $this->maxReadBytes + 1);
            if (!is_string($data) || strlen($data) > $this->maxReadBytes) {
                return null;
            }
            return $data;
        } finally {
            fclose($tmp);
            $this->disconnect($conn);
        }
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return false;
        }
        $tmp = @fopen('php://temp', 'r+b');
        if (!$tmp) {
            $this->disconnect($conn);
            return false;
        }
        try {
            fwrite($tmp, $content);
            rewind($tmp);
            $remote = $this->buildRemotePath($relPath);
            return @ftp_fput($conn, $remote, $tmp, FTP_BINARY);
        } finally {
            fclose($tmp);
            $this->disconnect($conn);
        }
    }

    public function putFile(string $relPath, string $localTmpFile, string $mime = 'application/octet-stream'): bool {
        if (!is_file($localTmpFile)) {
            return false;
        }
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return false;
        }
        try {
            $remote = $this->buildRemotePath($relPath);
            return @ftp_put($conn, $remote, $localTmpFile, FTP_BINARY);
        } finally {
            $this->disconnect($conn);
        }
    }

    public function delete(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        [$conn, $err] = $this->connect();
        if (!$conn) return false;
        try {
            $remote = $this->buildRemotePath($rel);
            if (@ftp_delete($conn, $remote)) {
                return true;
            }
            return $this->deleteDirRecursive($conn, $remote);
        } finally {
            $this->disconnect($conn);
        }
    }

    /**
     * @param mixed $conn
     */
    private function deleteDirRecursive($conn, string $remoteDir, int $depth = 0): bool {
        if ($depth > self::MAX_DELETE_DEPTH) {
            return false;
        }
        $entries = @ftp_nlist($conn, $remoteDir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                $base = basename((string)$entry);
                if ($base === '.' || $base === '..' || $base === '') continue;
                $child = rtrim($remoteDir, '/') . '/' . $base;
                if (!@ftp_delete($conn, $child)) {
                    $this->deleteDirRecursive($conn, $child, $depth + 1);
                }
            }
        }
        return @ftp_rmdir($conn, $remoteDir);
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return true;
        [$conn, $err] = $this->connect();
        if (!$conn) return false;
        try {
            $remote = $this->buildRemotePath($rel);
            return @ftp_mkdir($conn, $remote) !== false;
        } finally {
            $this->disconnect($conn);
        }
    }

    public function move(string $fromRel, string $toRel): bool {
        $from = $this->normalizeRel($fromRel);
        $to = $this->normalizeRel($toRel);
        if ($from === '' || $to === '') return false;
        [$conn, $err] = $this->connect();
        if (!$conn) return false;
        try {
            return @ftp_rename($conn, $this->buildRemotePath($from), $this->buildRemotePath($to));
        } finally {
            $this->disconnect($conn);
        }
    }

    public function testConnection(): array {
        [$conn, $err] = $this->connect();
        if (!$conn) {
            return ['success' => false, 'message' => $err];
        }
        try {
            $target = $this->buildRemotePath('');
            $pwd = @ftp_pwd($conn);
            if ($target !== '/' && !@ftp_chdir($conn, $target)) {
                return [
                    'success' => false,
                    'message' => 'Connected to FTP(S) server, but base path not accessible: ' . $target
                ];
            }
            $modeLabel = $this->tlsMode === 'explicit' ? 'FTPS (Explicit TLS)' : 'FTP (Plaintext)';
            return [
                'success' => true,
                'message' => $modeLabel . ' connection OK (' . $this->host . ':' . $this->port . ', cwd=' . ($pwd ?: '/') . ').'
            ];
        } finally {
            $this->disconnect($conn);
        }
    }
}
