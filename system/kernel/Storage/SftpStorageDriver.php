<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency SFTP Storage Driver (Phase B, Lot B.3)
 * Uses native PHP `ext-ssh2` (libssh2) — zero shell exec(), zero Composer dependencies.
 * Enforces:
 *   - Anti-SSRF host validation via UrlValidator
 *   - Mandatory SHA-256 host-key pinning (`host_fingerprint_sha256`, constant-time `hash_equals`)
 *   - Password OR encrypted SSH private key authentication (cleaned up in `finally`)
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Security\UrlValidator;

class SftpStorageDriver implements StorageDriverInterface {

    /** Hard ceiling for in-memory file reads (`readContent`), preventing OOM (SEC-2026-H06). */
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
    private $privateKey;
    /** @var string */
    private $passphrase;
    /** @var string */
    private $basePath;
    /** @var string */
    private $expectedFingerprint;
    /** @var bool */
    private $allowPrivateLan;
    /** @var bool */
    private $allowTofuProbe;
    /** @var int */
    private $maxReadBytes;

    public function __construct(array $config) {
        $this->host = trim((string)($config['host'] ?? ''));
        $port = (int)($config['port'] ?? 22);
        $this->port = ($port > 0 && $port <= 65535) ? $port : 22;
        $this->username = trim((string)($config['username'] ?? ''));
        $this->password = (string)($config['password'] ?? '');
        $this->privateKey = trim((string)($config['private_key'] ?? ''));
        $this->passphrase = (string)($config['passphrase'] ?? '');
        $bp = trim(str_replace('\\', '/', (string)($config['base_path'] ?? '/')), '/');
        $this->basePath = $bp !== '' ? ('/' . $bp) : '';
        $this->expectedFingerprint = self::normalizeFingerprint((string)($config['host_fingerprint_sha256'] ?? ''));
        $this->allowPrivateLan = !empty($config['allow_private_lan']);
        $this->allowTofuProbe = !empty($config['_allow_tofu_probe']);
        $cfgMax = isset($config['max_read_bytes']) ? (int)$config['max_read_bytes'] : self::MAX_READ_BYTES;
        $this->maxReadBytes = ($cfgMax > 0)
            ? max(1024, min(self::MAX_READ_BYTES, $cfgMax))
            : self::MAX_READ_BYTES;
    }

    public function getMaxReadBytes(): int {
        return $this->maxReadBytes;
    }

    public function getDriverName(): string {
        return 'sftp';
    }

    /**
     * Normalizes an SSH host-key SHA-256 fingerprint (strips `SHA256:`, colons, whitespace, lowercases).
     * Public & static for deterministic unit testing.
     */
    public static function normalizeFingerprint(string $fp): string {
        $clean = trim($fp);
        if (stripos($clean, 'sha256:') === 0) {
            $clean = substr($clean, 7);
        }
        $clean = preg_replace('/[:\s\-]+/', '', $clean);
        return strtolower((string)$clean);
    }

    /**
     * Constant-time host-key verification against pinned SHA-256 fingerprint (unit-testable).
     */
    public static function verifyFingerprint(string $expected, string $observed): bool {
        $a = self::normalizeFingerprint($expected);
        $b = self::normalizeFingerprint($observed);
        if ($a === '' || $b === '') {
            return false;
        }
        return hash_equals($a, $b);
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid SFTP path.');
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
     * Validates host & SSRF policy before opening any TCP/SSH connection (unit-testable).
     * Resolves and pins a single validated IP address (`resolved_ip`) so `connect()` never
     * re-resolves DNS (anti-DNS-rebinding, SEC-2026-H06).
     *
     * @return array{ok: bool, error: string, resolved_ip?: string}
     */
    public function validatePolicy(): array {
        $rawHost = $this->host;
        if ($rawHost === '') {
            return ['ok' => false, 'error' => 'Valid SFTP hostname is required.'];
        }
        $cleanHost = $rawHost;
        if (strpos($rawHost, '[') !== false || strpos($rawHost, ']') !== false) {
            if (substr($rawHost, 0, 1) !== '[' || substr($rawHost, -1) !== ']') {
                return ['ok' => false, 'error' => 'Valid SFTP hostname is required.'];
            }
            $inner = substr($rawHost, 1, -1);
            if (filter_var($inner, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return ['ok' => false, 'error' => 'Valid SFTP IPv6 literal is required.'];
            }
            $cleanHost = $inner;
        }
        if ($cleanHost === '' || preg_match('/[\x00-\x20\x7f\/\\\\@?#]/', $cleanHost)) {
            return ['ok' => false, 'error' => 'Valid SFTP hostname is required.'];
        }
        if (strpos($cleanHost, ':') !== false && filter_var($cleanHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return ['ok' => false, 'error' => 'Valid SFTP hostname is required (do not embed port in host).'];
        }
        if ($this->username === '') {
            return ['ok' => false, 'error' => 'SFTP username is required.'];
        }
        $urlHost = (strpos($cleanHost, ':') !== false) ? ('[' . $cleanHost . ']') : $cleanHost;
        $checkUrl = 'https://' . $urlHost . ':' . $this->port . '/';
        $val = UrlValidator::validateExternalUrl($checkUrl, $this->allowPrivateLan);
        if (empty($val['ok'])) {
            return ['ok' => false, 'error' => 'SSRF protection blocked SFTP host: ' . (string)($val['error'] ?? 'invalid host')];
        }
        $resolvedIp = trim((string)($val['resolved_ip'] ?? ''));
        if ($resolvedIp === '' || filter_var($resolvedIp, FILTER_VALIDATE_IP) === false) {
            return ['ok' => false, 'error' => 'SSRF protection: unable to resolve a valid pinned IP for SFTP host.'];
        }
        return ['ok' => true, 'error' => '', 'resolved_ip' => $resolvedIp];
    }

    /**
     * Reads at most $maxBytes from an open binary stream in fixed-size chunks.
     * Returns null immediately if the stream exceeds $maxBytes (anti-OOM, SEC-2026-H06).
     * Public & static for deterministic unit testing.
     *
     * @param resource $stream
     */
    public static function readStreamBounded($stream, int $maxBytes): ?string {
        if (!is_resource($stream) || $maxBytes < 1) {
            return null;
        }
        $buf = '';
        $total = 0;
        while (!feof($stream)) {
            $remaining = ($maxBytes - $total) + 1;
            $chunkSize = min(65536, $remaining);
            $chunk = @fread($stream, $chunkSize);
            if ($chunk === false) {
                return null;
            }
            if ($chunk === '') {
                break;
            }
            $total += strlen($chunk);
            if ($total > $maxBytes) {
                return null;
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    /**
     * Connects to the SFTP server via the DNS-pinned IP, verifies pinned SHA-256 host key, and authenticates.
     *
     * @return array{ok: bool, sftp: mixed, session: mixed, error: string, code?: string, observed_fingerprint_sha256?: string}
     */
    private function connect(bool $allowTofuProbe = false): array {
        $pol = $this->validatePolicy();
        if (empty($pol['ok'])) {
            return ['ok' => false, 'sftp' => null, 'session' => null, 'error' => (string)$pol['error']];
        }
        $pinnedIp = trim((string)($pol['resolved_ip'] ?? ''));
        if ($pinnedIp === '' || filter_var($pinnedIp, FILTER_VALIDATE_IP) === false) {
            return ['ok' => false, 'sftp' => null, 'session' => null, 'error' => 'SSRF protection: failed to resolve a valid pinned IP for SFTP host.'];
        }

        // SEC-2026-H06: Prevent SSH fingerprint/port scanning oracle!
        // Only an explicit admin-authorized TOFU probe (`_allow_tofu_probe`) may connect without a pre-pinned fingerprint.
        $effectiveTofu = $allowTofuProbe && $this->allowTofuProbe;
        if ($this->expectedFingerprint === '' && !$effectiveTofu) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'code'    => 'sftp_fingerprint_required',
                'error'   => 'SFTP connection refused: host_fingerprint_sha256 must be pinned before connecting.'
            ];
        }

        if (!extension_loaded('ssh2') || !function_exists('ssh2_connect') || !function_exists('ssh2_sftp')) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'PHP extension ext-ssh2 is not installed on this server.'
            ];
        }

        // SEC-2026-H06: Connect directly to the validated pinned IP (prevents DNS rebinding TOCTOU)
        $session = @ssh2_connect($pinnedIp, $this->port);
        if (!$session) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'Could not connect to SSH/SFTP server ' . $this->host . ':' . $this->port . '.'
            ];
        }

        // Compute observed host-key SHA-256 fingerprint
        $sha256Flag = defined('SSH2_FINGERPRINT_SHA256') ? (int)constant('SSH2_FINGERPRINT_SHA256') : 4;
        $hexFlag = defined('SSH2_FINGERPRINT_HEX') ? (int)constant('SSH2_FINGERPRINT_HEX') : 0;
        $observedRaw = function_exists('ssh2_fingerprint')
            ? @ssh2_fingerprint($session, $sha256Flag | $hexFlag)
            : false;
        $observed = is_string($observedRaw) ? self::normalizeFingerprint($observedRaw) : '';

        if ($observed === '') {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'Failed to read SHA-256 SSH host-key fingerprint from remote server.'
            ];
        }

        if ($this->expectedFingerprint === '') {
            // Reachable only when $effectiveTofu === true (admin-only pre-mount TOFU workflow)
            return [
                'ok'                          => false,
                'sftp'                        => null,
                'session'                     => null,
                'code'                        => 'sftp_fingerprint_required',
                'observed_fingerprint_sha256' => $observed,
                'error'                       => 'Host-key fingerprint pinning required. Verify and pin SHA-256 fingerprint: ' . $observed
            ];
        }

        if (!self::verifyFingerprint($this->expectedFingerprint, $observed)) {
            $mismatchRes = [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'code'    => 'sftp_fingerprint_mismatch',
                'error'   => $effectiveTofu
                    ? ('CRITICAL: SFTP host-key SHA-256 mismatch (possible MITM attack)! Observed: ' . $observed)
                    : 'CRITICAL: SFTP host-key SHA-256 mismatch (possible MITM attack).'
            ];
            if ($effectiveTofu) {
                $mismatchRes['observed_fingerprint_sha256'] = $observed;
            }
            return $mismatchRes;
        }

        $authed = false;
        if ($this->privateKey !== '' && function_exists('ssh2_auth_pubkey_file')) {
            $oldUmask = umask(0077);
            $tmpPriv = tempnam(sys_get_temp_dir(), 'at_sftp_key_');
            $tmpPub = $tmpPriv ? ($tmpPriv . '.pub') : false;
            umask($oldUmask);
            if ($tmpPriv && $tmpPub) {
                try {
                    @chmod($tmpPriv, 0600);
                    file_put_contents($tmpPriv, $this->privateKey . "\n");
                    $pubContent = '';
                    $pkey = @openssl_pkey_get_private($this->privateKey, $this->passphrase);
                    if ($pkey) {
                        $details = @openssl_pkey_get_details($pkey);
                        if (is_array($details) && !empty($details['key'])) {
                            $pubContent = (string)$details['key'];
                        }
                    }
                    file_put_contents($tmpPub, $pubContent);
                    @chmod($tmpPub, 0600);
                    $authed = @ssh2_auth_pubkey_file(
                        $session,
                        $this->username,
                        $tmpPub,
                        $tmpPriv,
                        $this->passphrase !== '' ? $this->passphrase : null
                    );
                } finally {
                    $sz = @filesize($tmpPriv);
                    if (is_int($sz) && $sz > 0) {
                        @file_put_contents($tmpPriv, str_repeat("\0", $sz));
                    }
                    @unlink($tmpPriv);
                    @unlink($tmpPub);
                }
            }
        } elseif ($this->password !== '' && function_exists('ssh2_auth_password')) {
            $authed = @ssh2_auth_password($session, $this->username, $this->password);
        }

        if (!$authed) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'SFTP authentication failed for user ' . $this->username . '.'
            ];
        }

        $sftp = @ssh2_sftp($session);
        if (!$sftp) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'SSH authenticated, but failed to initialize SFTP subsystem.'
            ];
        }

        return ['ok' => true, 'sftp' => $sftp, 'session' => $session, 'error' => ''];
    }

    /**
     * @param mixed $sftp
     */
    private function sftpUri($sftp, string $remotePath): string {
        return 'ssh2.sftp://' . (int)$sftp . $remotePath;
    }

    public function listDir(string $relPath = ''): array {
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return ['directories' => [], 'files' => []];
        }
        $sftp = $c['sftp'];
        $rel = $this->normalizeRel($relPath);
        $remoteDir = $this->buildRemotePath($rel);
        $uri = $this->sftpUri($sftp, $remoteDir);
        $dh = @opendir($uri);
        if (!$dh) {
            return ['directories' => [], 'files' => []];
        }
        $dirs = [];
        $files = [];
        try {
            while (($entry = readdir($dh)) !== false) {
                if ($entry === '.' || $entry === '..') continue;
                $childRemote = rtrim($remoteDir, '/') . '/' . $entry;
                $st = function_exists('ssh2_sftp_stat') ? @ssh2_sftp_stat($sftp, $childRemote) : false;
                $mode = is_array($st) ? (int)($st['mode'] ?? 0) : 0;
                $isDir = ($mode & 0170000) === 0040000;
                $childPath = $rel !== '' ? ($rel . '/' . $entry) : $entry;
                $mtime = is_array($st) ? (int)($st['mtime'] ?? 0) : 0;
                if ($isDir) {
                    $dirs[] = ['name' => $entry, 'path' => $childPath, 'mtime' => $mtime];
                } else {
                    $files[] = [
                        'name'  => $entry,
                        'path'  => $childPath,
                        'size'  => is_array($st) ? (int)($st['size'] ?? 0) : 0,
                        'mtime' => $mtime,
                        'mime'  => 'application/octet-stream'
                    ];
                }
            }
        } finally {
            closedir($dh);
        }
        return ['directories' => $dirs, 'files' => $files];
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => '', 'path' => '', 'type' => 'dir', 'size' => 0, 'mtime' => 0];
        }
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return null;
        }
        $remote = $this->buildRemotePath($rel);
        $st = function_exists('ssh2_sftp_stat') ? @ssh2_sftp_stat($c['sftp'], $remote) : false;
        if (!is_array($st)) {
            return null;
        }
        $mode = (int)($st['mode'] ?? 0);
        $isDir = ($mode & 0170000) === 0040000;
        return [
            'name'  => basename($rel),
            'path'  => $rel,
            'type'  => $isDir ? 'dir' : 'file',
            'size'  => $isDir ? 0 : (int)($st['size'] ?? 0),
            'mtime' => (int)($st['mtime'] ?? 0)
        ];
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return null;
        }
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return null;
        }
        $remote = $this->buildRemotePath($rel);
        // Fast pre-check via SFTP stat (still enforced mid-stream below against lying servers/FIFOs)
        if (function_exists('ssh2_sftp_stat')) {
            $st = @ssh2_sftp_stat($c['sftp'], $remote);
            if (is_array($st) && isset($st['size']) && (int)$st['size'] > $this->maxReadBytes) {
                return null;
            }
        }
        $uri = $this->sftpUri($c['sftp'], $remote);
        $fp = @fopen($uri, 'rb');
        if (!$fp) {
            return null;
        }
        try {
            return self::readStreamBounded($fp, $this->maxReadBytes);
        } finally {
            fclose($fp);
        }
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return false;
        }
        $uri = $this->sftpUri($c['sftp'], $this->buildRemotePath($relPath));
        return @file_put_contents($uri, $content) !== false;
    }

    public function putFile(string $relPath, string $localTmpFile, string $mime = 'application/octet-stream'): bool {
        if (!is_file($localTmpFile)) {
            return false;
        }
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return false;
        }
        $src = @fopen($localTmpFile, 'rb');
        if (!$src) return false;
        $dst = @fopen($this->sftpUri($c['sftp'], $this->buildRemotePath($relPath)), 'wb');
        if (!$dst) {
            fclose($src);
            return false;
        }
        try {
            $copied = stream_copy_to_stream($src, $dst);
            return $copied !== false;
        } finally {
            fclose($src);
            fclose($dst);
        }
    }

    public function delete(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $c = $this->connect(false);
        if (empty($c['ok'])) return false;
        $sftp = $c['sftp'];
        $remote = $this->buildRemotePath($rel);
        if (function_exists('ssh2_sftp_unlink') && @ssh2_sftp_unlink($sftp, $remote)) {
            return true;
        }
        return $this->deleteDirRecursive($sftp, $remote);
    }

    /**
     * @param mixed $sftp
     */
    private function deleteDirRecursive($sftp, string $remoteDir, int $depth = 0): bool {
        if ($depth > self::MAX_DELETE_DEPTH) {
            return false;
        }
        $uri = $this->sftpUri($sftp, $remoteDir);
        $dh = @opendir($uri);
        if ($dh) {
            try {
                while (($entry = readdir($dh)) !== false) {
                    if ($entry === '.' || $entry === '..') continue;
                    $child = rtrim($remoteDir, '/') . '/' . $entry;
                    if (!function_exists('ssh2_sftp_unlink') || !@ssh2_sftp_unlink($sftp, $child)) {
                        $this->deleteDirRecursive($sftp, $child, $depth + 1);
                    }
                }
            } finally {
                closedir($dh);
            }
        }
        return function_exists('ssh2_sftp_rmdir') && @ssh2_sftp_rmdir($sftp, $remoteDir);
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return true;
        $c = $this->connect(false);
        if (empty($c['ok'])) return false;
        return function_exists('ssh2_sftp_mkdir')
            && @ssh2_sftp_mkdir($c['sftp'], $this->buildRemotePath($rel), 0755, true);
    }

    public function move(string $fromRel, string $toRel): bool {
        $from = $this->normalizeRel($fromRel);
        $to = $this->normalizeRel($toRel);
        if ($from === '' || $to === '') return false;
        $c = $this->connect(false);
        if (empty($c['ok'])) return false;
        return function_exists('ssh2_sftp_rename')
            && @ssh2_sftp_rename($c['sftp'], $this->buildRemotePath($from), $this->buildRemotePath($to));
    }

    public function testConnection(): array {
        $c = $this->connect(true);
        if (empty($c['ok'])) {
            $out = ['success' => false, 'message' => (string)$c['error']];
            if (!empty($c['code'])) {
                $out['code'] = (string)$c['code'];
            }
            if (!empty($c['observed_fingerprint_sha256'])) {
                $out['observed_fingerprint_sha256'] = (string)$c['observed_fingerprint_sha256'];
            }
            return $out;
        }
        $target = $this->buildRemotePath('');
        $st = function_exists('ssh2_sftp_stat') ? @ssh2_sftp_stat($c['sftp'], $target) : false;
        if (!is_array($st)) {
            return [
                'success' => false,
                'message' => 'SFTP authenticated (fingerprint verified), but base path not found: ' . $target
            ];
        }
        return [
            'success' => true,
            'message' => 'SFTP connection OK (' . $this->host . ':' . $this->port . ', SHA-256 host key verified).'
        ];
    }
}
