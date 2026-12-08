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
     *
     * @return array{ok: bool, error: string}
     */
    public function validatePolicy(): array {
        if ($this->host === '' || preg_match('/[\r\n\s\/]/', $this->host)) {
            return ['ok' => false, 'error' => 'Valid SFTP hostname is required.'];
        }
        if ($this->username === '') {
            return ['ok' => false, 'error' => 'SFTP username is required.'];
        }
        $checkUrl = 'https://' . $this->host . ':' . $this->port . '/';
        $val = UrlValidator::validateExternalUrl($checkUrl, $this->allowPrivateLan);
        if (empty($val['ok'])) {
            return ['ok' => false, 'error' => 'SSRF protection blocked SFTP host: ' . (string)($val['error'] ?? 'invalid host')];
        }
        return ['ok' => true, 'error' => ''];
    }

    /**
     * Connects to the SFTP server, verifies pinned SHA-256 host key, and authenticates.
     *
     * @return array{ok: bool, sftp: mixed, session: mixed, error: string, code?: string, observed_fingerprint_sha256?: string}
     */
    private function connect(bool $allowTofuProbe = false): array {
        $pol = $this->validatePolicy();
        if (empty($pol['ok'])) {
            return ['ok' => false, 'sftp' => null, 'session' => null, 'error' => (string)$pol['error']];
        }
        if (!extension_loaded('ssh2') || !function_exists('ssh2_connect') || !function_exists('ssh2_sftp')) {
            return [
                'ok'      => false,
                'sftp'    => null,
                'session' => null,
                'error'   => 'PHP extension ext-ssh2 is not installed on this server.'
            ];
        }

        $session = @ssh2_connect($this->host, $this->port);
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
            return [
                'ok'                          => false,
                'sftp'                        => null,
                'session'                     => null,
                'code'                        => 'sftp_fingerprint_required',
                'observed_fingerprint_sha256' => $observed,
                'error'                       => $allowTofuProbe
                    ? 'Host-key fingerprint pinning required. Verify and pin SHA-256 fingerprint: ' . $observed
                    : 'SFTP connection refused: host_fingerprint_sha256 must be pinned before connecting.'
            ];
        }

        if (!self::verifyFingerprint($this->expectedFingerprint, $observed)) {
            return [
                'ok'                          => false,
                'sftp'                        => null,
                'session'                     => null,
                'code'                        => 'sftp_fingerprint_mismatch',
                'observed_fingerprint_sha256' => $observed,
                'error'                       => 'CRITICAL: SFTP host-key SHA-256 mismatch (possible MITM attack)! Observed: ' . $observed
            ];
        }

        $authed = false;
        if ($this->privateKey !== '' && function_exists('ssh2_auth_pubkey_file')) {
            $tmpPriv = tempnam(sys_get_temp_dir(), 'at_sftp_key_');
            $tmpPub = $tmpPriv ? ($tmpPriv . '.pub') : false;
            if ($tmpPriv && $tmpPub) {
                try {
                    @chmod($tmpPriv, 0600);
                    file_put_contents($tmpPriv, $this->privateKey . "\n");
                    // Derive public key if openssl supports PEM export, otherwise pass empty string if libssh2 supports it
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
        $c = $this->connect(false);
        if (empty($c['ok'])) {
            return null;
        }
        $uri = $this->sftpUri($c['sftp'], $this->buildRemotePath($relPath));
        $data = @file_get_contents($uri);
        return is_string($data) ? $data : null;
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
    private function deleteDirRecursive($sftp, string $remoteDir): bool {
        $uri = $this->sftpUri($sftp, $remoteDir);
        $dh = @opendir($uri);
        if ($dh) {
            try {
                while (($entry = readdir($dh)) !== false) {
                    if ($entry === '.' || $entry === '..') continue;
                    $child = rtrim($remoteDir, '/') . '/' . $entry;
                    if (!function_exists('ssh2_sftp_unlink') || !@ssh2_sftp_unlink($sftp, $child)) {
                        $this->deleteDirRecursive($sftp, $child);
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
