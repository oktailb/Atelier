<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency Dropbox API v2 Driver (Phase B, Lot B.2)
 * Uses OAuth2 PKCE access_token / refresh_token with automatic silent renewal and chunked upload sessions.
 */

namespace Atelier\Kernel\Storage;

class DropboxStorageDriver implements StorageDriverInterface {

    private const RPC_BASE = 'https://api.dropboxapi.com/2';
    private const CONTENT_BASE = 'https://content.dropboxapi.com/2';
    private const TOKEN_URL = 'https://api.dropboxapi.com/oauth2/token';
    private const SIMPLE_UPLOAD_LIMIT = 8388608; // 8 MiB

    /** @var string */
    private $accessToken;
    /** @var string */
    private $refreshToken;
    /** @var string */
    private $clientId;
    /** @var string */
    private $clientSecret;
    /** @var int */
    private $expiresAt;
    /** @var string */
    private $rootPath;
    /** @var callable|null */
    private $onTokenRefresh;

    public function __construct(array $config, ?callable $onTokenRefresh = null) {
        $this->accessToken = (string)($config['access_token'] ?? '');
        $this->refreshToken = (string)($config['refresh_token'] ?? '');
        $this->clientId = (string)($config['client_id'] ?? '');
        $this->clientSecret = (string)($config['client_secret'] ?? '');
        $this->expiresAt = (int)($config['expires_at'] ?? 0);
        $rp = trim(str_replace('\\', '/', (string)($config['root_path'] ?? '')), '/');
        $this->rootPath = $rp !== '' ? ('/' . $rp) : '';
        $this->onTokenRefresh = $onTokenRefresh;
    }

    public function getDriverName(): string {
        return 'dropbox';
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid Dropbox path.');
            }
        }
        return implode('/', $parts);
    }

    /**
     * Resolves an Atelier relative path to a canonical Dropbox API path (`""` for root or `"/sub/file"`).
     */
    public function buildDropboxPath(string $relPath): string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return $this->rootPath;
        return ($this->rootPath !== '' ? $this->rootPath : '') . '/' . $rel;
    }

    private function stripRootPath(string $dbxPath): string {
        $clean = '/' . ltrim(str_replace('\\', '/', $dbxPath), '/');
        if ($this->rootPath !== '' && stripos($clean, $this->rootPath . '/') === 0) {
            return ltrim(substr($clean, strlen($this->rootPath)), '/');
        }
        return ltrim($clean, '/');
    }

    private function ensureAccessToken(): bool {
        if ($this->accessToken !== '' && ($this->expiresAt === 0 || $this->expiresAt > time() + 90)) {
            return true;
        }
        if ($this->refreshToken === '' || $this->clientId === '') {
            return $this->accessToken !== '';
        }
        $post = [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $this->refreshToken,
            'client_id'     => $this->clientId
        ];
        if ($this->clientSecret !== '') {
            $post['client_secret'] = $this->clientSecret;
        }
        $ch = curl_init(self::TOKEN_URL);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && is_string($raw)) {
            $json = @json_decode($raw, true);
            if (is_array($json) && !empty($json['access_token'])) {
                $this->accessToken = (string)$json['access_token'];
                $this->expiresAt = time() + max(300, (int)($json['expires_in'] ?? 14400));
                if (is_callable($this->onTokenRefresh)) {
                    ($this->onTokenRefresh)($this->accessToken, $this->expiresAt);
                }
                return true;
            }
        }
        return $this->accessToken !== '';
    }

    private function rpcCall(string $endpoint, ?array $payload = null, int $timeout = 25): array {
        if (!$this->ensureAccessToken()) {
            return ['status' => 401, 'body' => '', 'json' => null, 'error' => 'Missing Dropbox access token.'];
        }
        $headers = [
            'Authorization: Bearer ' . $this->accessToken
        ];
        $bodyStr = '';
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $bodyStr = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        }
        $ch = curl_init(self::RPC_BASE . $endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyStr);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [
            'status' => $status,
            'body'   => is_string($body) ? $body : '',
            'json'   => is_string($body) ? @json_decode($body, true) : null,
            'error'  => $err
        ];
    }

    private function contentCall(string $endpoint, array $apiArg, string $binaryBody = '', int $timeout = 60): array {
        if (!$this->ensureAccessToken()) {
            return ['status' => 401, 'body' => '', 'json' => null, 'error' => 'Missing Dropbox access token.'];
        }
        $argJson = json_encode($apiArg, JSON_UNESCAPED_SLASHES) ?: '{}';
        $headers = [
            'Authorization: Bearer ' . $this->accessToken,
            'Dropbox-API-Arg: ' . $argJson
        ];
        if ($binaryBody !== '' || strpos($endpoint, 'upload') !== false) {
            $headers[] = 'Content-Type: application/octet-stream';
        }
        $body = '';
        $maxRespBytes = 64 * 1024 * 1024;
        $respTooLarge = false;
        $ch = curl_init(self::CONTENT_BASE . $endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $binaryBody);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($chRef, $chunk) use (&$body, &$respTooLarge, $maxRespBytes) {
            $len = strlen($chunk);
            if ((strlen($body) + $len) > $maxRespBytes) {
                $respTooLarge = true;
                return 0;
            }
            $body .= $chunk;
            return $len;
        });
        curl_exec($ch);
        $status = $respTooLarge ? 413 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = $respTooLarge ? 'Dropbox response exceeded 64 MB limit.' : curl_error($ch);
        curl_close($ch);
        if ($respTooLarge) {
            return ['status' => 413, 'body' => '', 'json' => null, 'error' => $err];
        }
        return [
            'status' => $status,
            'body'   => $body,
            'json'   => $body !== '' ? @json_decode($body, true) : null,
            'error'  => $err
        ];
    }

    public function listDir(string $relPath = ''): array {
        $dbxPath = $this->buildDropboxPath($relPath);
        $directories = [];
        $files = [];

        $res = $this->rpcCall('/files/list_folder', [
            'path'                                => $dbxPath,
            'recursive'                           => false,
            'include_deleted'                     => false,
            'include_non_downloadable_files'      => false
        ]);
        $pages = 0;
        while ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['json'])) {
            foreach ((array)($res['json']['entries'] ?? []) as $entry) {
                if (!is_array($entry)) continue;
                $tag = (string)($entry['.tag'] ?? '');
                $name = (string)($entry['name'] ?? '');
                $path = $this->stripRootPath((string)($entry['path_display'] ?? $entry['path_lower'] ?? $name));
                if ($name === '') continue;
                if ($tag === 'folder') {
                    $directories[] = ['name' => $name, 'path' => $path, 'mtime' => time()];
                } elseif ($tag === 'file') {
                    $mtime = !empty($entry['server_modified']) ? (strtotime((string)$entry['server_modified']) ?: time()) : time();
                    $files[] = [
                        'name'  => $name,
                        'path'  => $path,
                        'size'  => (int)($entry['size'] ?? 0),
                        'mtime' => $mtime,
                        'mime'  => 'application/octet-stream'
                    ];
                }
            }
            if (empty($res['json']['has_more']) || empty($res['json']['cursor']) || $pages >= 20) {
                break;
            }
            $res = $this->rpcCall('/files/list_folder/continue', ['cursor' => (string)$res['json']['cursor']]);
            $pages++;
        }

        return ['directories' => $directories, 'files' => $files];
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => 'Dropbox', 'path' => '', 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        $res = $this->rpcCall('/files/get_metadata', ['path' => $this->buildDropboxPath($rel)]);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
            return null;
        }
        $e = $res['json'];
        $isDir = (($e['.tag'] ?? '') === 'folder');
        $mtime = !empty($e['server_modified']) ? (strtotime((string)$e['server_modified']) ?: time()) : time();
        return [
            'name'   => (string)($e['name'] ?? basename($rel)),
            'path'   => $rel,
            'is_dir' => $isDir,
            'size'   => $isDir ? 0 : (int)($e['size'] ?? 0),
            'mtime'  => $mtime,
            'mime'   => $isDir ? 'inode/directory' : 'application/octet-stream'
        ];
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return null;
        $res = $this->contentCall('/files/download', ['path' => $this->buildDropboxPath($rel)], '', 60);
        return ($res['status'] >= 200 && $res['status'] < 300) ? $res['body'] : null;
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $destPath = $this->buildDropboxPath($rel);
        $len = strlen($content);

        if ($len <= self::SIMPLE_UPLOAD_LIMIT) {
            $res = $this->contentCall('/files/upload', [
                'path'       => $destPath,
                'mode'       => 'overwrite',
                'autorename' => false,
                'mute'       => true
            ], $content, 60);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        // Chunked upload session for files > 8 MiB
        $chunkSize = self::SIMPLE_UPLOAD_LIMIT;
        $first = substr($content, 0, $chunkSize);
        $start = $this->contentCall('/files/upload_session/start', ['close' => false], $first, 60);
        if ($start['status'] < 200 || $start['status'] >= 300 || empty($start['json']['session_id'])) {
            return false;
        }
        $sid = (string)$start['json']['session_id'];
        $offset = strlen($first);
        while ($offset < $len) {
            $chunk = substr($content, $offset, $chunkSize);
            $isLast = ($offset + strlen($chunk)) >= $len;
            if ($isLast) {
                $fin = $this->contentCall('/files/upload_session/finish', [
                    'cursor' => ['session_id' => $sid, 'offset' => $offset],
                    'commit' => ['path' => $destPath, 'mode' => 'overwrite', 'autorename' => false, 'mute' => true]
                ], $chunk, 60);
                return ($fin['status'] >= 200 && $fin['status'] < 300);
            }
            $app = $this->contentCall('/files/upload_session/append_v2', [
                'cursor' => ['session_id' => $sid, 'offset' => $offset],
                'close'  => false
            ], $chunk, 60);
            if ($app['status'] < 200 || $app['status'] >= 300) {
                return false;
            }
            $offset += strlen($chunk);
        }
        return true;
    }

    public function putFile(string $relPath, string $localTmpPath, string $mime = 'application/octet-stream'): bool {
        if (!is_file($localTmpPath) || !is_readable($localTmpPath)) return false;
        $bytes = @file_get_contents($localTmpPath);
        if ($bytes === false) return false;
        return $this->putContent($relPath, $bytes, $mime);
    }

    public function delete(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $res = $this->rpcCall('/files/delete_v2', ['path' => $this->buildDropboxPath($rel)]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $res = $this->rpcCall('/files/create_folder_v2', ['path' => $this->buildDropboxPath($rel), 'autorename' => false]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function move(string $srcRel, string $dstRel): bool {
        $s = $this->normalizeRel($srcRel);
        $d = $this->normalizeRel($dstRel);
        if ($s === '' || $d === '' || $s === $d) return false;
        $res = $this->rpcCall('/files/move_v2', [
            'from_path'                => $this->buildDropboxPath($s),
            'to_path'                  => $this->buildDropboxPath($d),
            'autorename'               => false,
            'allow_ownership_transfer' => false
        ]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function testConnection(): array {
        if ($this->accessToken === '' && $this->refreshToken === '') {
            return ['success' => false, 'message' => 'Dropbox OAuth2 credentials are missing.'];
        }
        $res = $this->rpcCall('/users/get_current_account', null, 12);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['json'])) {
            $email = (string)($res['json']['email'] ?? ($res['json']['name']['display_name'] ?? 'Dropbox'));
            return ['success' => true, 'message' => 'Dropbox connected (' . $email . ').'];
        }
        return ['success' => false, 'message' => 'Dropbox API returned HTTP ' . $res['status'] . ($res['error'] ? ' (' . $res['error'] . ')' : '')];
    }
}
