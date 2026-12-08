<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency OneDrive & SharePoint Microsoft Graph Driver (Phase B, Lot B.2)
 * Uses OAuth2 PKCE (Entra ID / Microsoft Identity v2.0) with silent refresh and Graph upload sessions (> 4 MiB).
 */

namespace Atelier\Kernel\Storage;

class OneDriveStorageDriver implements StorageDriverInterface {

    private const GRAPH_BASE = 'https://graph.microsoft.com/v1.0';
    private const SIMPLE_UPLOAD_LIMIT = 4194304; // 4 MiB

    /** @var string */
    private $accessToken;
    /** @var string */
    private $refreshToken;
    /** @var string */
    private $clientId;
    /** @var string */
    private $clientSecret;
    /** @var string */
    private $tenant;
    /** @var int */
    private $expiresAt;
    /** @var string */
    private $driveId;
    /** @var string */
    private $siteId;
    /** @var string */
    private $rootPath;
    /** @var callable|null */
    private $onTokenRefresh;

    public function __construct(array $config, ?callable $onTokenRefresh = null) {
        $this->accessToken = (string)($config['access_token'] ?? '');
        $this->refreshToken = (string)($config['refresh_token'] ?? '');
        $this->clientId = (string)($config['client_id'] ?? '');
        $this->clientSecret = (string)($config['client_secret'] ?? '');
        $t = trim((string)($config['tenant'] ?? 'common'));
        $this->tenant = preg_match('/^[a-zA-Z0-9._-]{1,128}$/', $t) ? $t : 'common';
        $this->expiresAt = (int)($config['expires_at'] ?? 0);
        $this->driveId = trim((string)($config['drive_id'] ?? ''));
        $this->siteId = trim((string)($config['site_id'] ?? ''));
        $this->rootPath = trim(str_replace('\\', '/', (string)($config['root_path'] ?? '')), '/');
        $this->onTokenRefresh = $onTokenRefresh;
    }

    public function getDriverName(): string {
        return 'onedrive';
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid OneDrive path.');
            }
        }
        return implode('/', $parts);
    }

    private function fullRel(string $relPath): string {
        $rel = $this->normalizeRel($relPath);
        if ($this->rootPath === '') return $rel;
        return $rel === '' ? $this->rootPath : ($this->rootPath . '/' . $rel);
    }

    private function getDrivePrefix(): string {
        if ($this->driveId !== '') {
            return self::GRAPH_BASE . '/drives/' . rawurlencode($this->driveId);
        }
        if ($this->siteId !== '') {
            return self::GRAPH_BASE . '/sites/' . rawurlencode($this->siteId) . '/drive';
        }
        return self::GRAPH_BASE . '/me/drive';
    }

    /**
     * Builds the canonical Microsoft Graph item endpoint URL for OneDrive or SharePoint (unit-testable).
     */
    public function buildGraphItemUrl(string $relPath, string $suffix = ''): string {
        $prefix = $this->getDrivePrefix();
        $full = $this->fullRel($relPath);
        if ($full === '') {
            return $prefix . '/root' . $suffix;
        }
        $encoded = implode('/', array_map('rawurlencode', explode('/', $full)));
        return $prefix . '/root:/' . $encoded . ($suffix !== '' ? (':' . $suffix) : '');
    }

    private function ensureAccessToken(): bool {
        if ($this->accessToken !== '' && ($this->expiresAt === 0 || $this->expiresAt > time() + 90)) {
            return true;
        }
        if ($this->refreshToken === '' || $this->clientId === '') {
            return $this->accessToken !== '';
        }
        $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode($this->tenant) . '/oauth2/v2.0/token';
        $post = [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $this->refreshToken,
            'client_id'     => $this->clientId,
            'scope'         => 'offline_access Files.ReadWrite'
        ];
        if ($this->clientSecret !== '') {
            $post['client_secret'] = $this->clientSecret;
        }
        $ch = curl_init($tokenUrl);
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
                $this->expiresAt = time() + max(300, (int)($json['expires_in'] ?? 3600));
                if (!empty($json['refresh_token']) && is_string($json['refresh_token'])) {
                    $this->refreshToken = $json['refresh_token'];
                }
                if (is_callable($this->onTokenRefresh)) {
                    ($this->onTokenRefresh)($this->accessToken, $this->expiresAt, $this->refreshToken);
                }
                return true;
            }
        }
        return $this->accessToken !== '';
    }

    private function graphRequest(
        string $method,
        string $url,
        $body = null,
        string $contentType = 'application/json',
        array $extraHeaders = [],
        bool $followRedirects = false,
        int $timeout = 30
    ): array {
        if (!$this->ensureAccessToken()) {
            return ['status' => 401, 'body' => '', 'json' => null, 'error' => 'Missing OneDrive access token.'];
        }
        $headers = ['Authorization: Bearer ' . $this->accessToken];
        $payload = '';
        if (is_array($body)) {
            $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $headers[] = 'Content-Type: application/json';
        } elseif (is_string($body) && $body !== '') {
            $payload = $body;
            $headers[] = 'Content-Type: ' . $contentType;
        }
        foreach ($extraHeaders as $h) {
            $headers[] = $h;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $followRedirects);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        if ($payload !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $respBody = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body'   => is_string($respBody) ? $respBody : '',
            'json'   => is_string($respBody) ? @json_decode($respBody, true) : null,
            'error'  => $err
        ];
    }

    public function listDir(string $relPath = ''): array {
        $rel = $this->normalizeRel($relPath);
        $url = $this->buildGraphItemUrl($rel, '/children') . '?$top=200&$select=id,name,size,file,folder,lastModifiedDateTime';
        $directories = [];
        $files = [];
        $pages = 0;

        while ($url !== '' && $pages < 20) {
            $res = $this->graphRequest('GET', $url);
            if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
                break;
            }
            foreach ((array)($res['json']['value'] ?? []) as $item) {
                if (!is_array($item)) continue;
                $name = (string)($item['name'] ?? '');
                if ($name === '') continue;
                $childRel = $rel !== '' ? ($rel . '/' . $name) : $name;
                $mtime = !empty($item['lastModifiedDateTime']) ? (strtotime((string)$item['lastModifiedDateTime']) ?: time()) : time();
                if (isset($item['folder'])) {
                    $directories[] = ['name' => $name, 'path' => $childRel, 'mtime' => $mtime];
                } elseif (isset($item['file'])) {
                    $files[] = [
                        'name'  => $name,
                        'path'  => $childRel,
                        'size'  => (int)($item['size'] ?? 0),
                        'mtime' => $mtime,
                        'mime'  => (string)($item['file']['mimeType'] ?? 'application/octet-stream')
                    ];
                }
            }
            $next = (string)($res['json']['@odata.nextLink'] ?? '');
            $url = (strpos($next, self::GRAPH_BASE) === 0) ? $next : '';
            $pages++;
        }

        return ['directories' => $directories, 'files' => $files];
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => 'OneDrive', 'path' => '', 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        $res = $this->graphRequest('GET', $this->buildGraphItemUrl($rel));
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
            return null;
        }
        $item = $res['json'];
        $isDir = isset($item['folder']);
        $mtime = !empty($item['lastModifiedDateTime']) ? (strtotime((string)$item['lastModifiedDateTime']) ?: time()) : time();
        return [
            'name'   => (string)($item['name'] ?? basename($rel)),
            'path'   => $rel,
            'is_dir' => $isDir,
            'size'   => $isDir ? 0 : (int)($item['size'] ?? 0),
            'mtime'  => $mtime,
            'mime'   => $isDir ? 'inode/directory' : (string)($item['file']['mimeType'] ?? 'application/octet-stream')
        ];
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return null;
        // Graph `/content` returns a 302 pre-authenticated download URL on Microsoft CDN
        $res = $this->graphRequest('GET', $this->buildGraphItemUrl($rel, '/content'), null, 'application/octet-stream', [], true, 60);
        return ($res['status'] >= 200 && $res['status'] < 300) ? $res['body'] : null;
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $len = strlen($content);

        if ($len <= self::SIMPLE_UPLOAD_LIMIT) {
            $res = $this->graphRequest('PUT', $this->buildGraphItemUrl($rel, '/content'), $content, $mime, [], false, 60);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        // Chunked Graph upload session (3.2 MiB multiples of 320 KiB per Microsoft spec)
        $sess = $this->graphRequest('POST', $this->buildGraphItemUrl($rel, '/createUploadSession'), [
            'item' => ['@microsoft.graph.conflictBehavior' => 'replace']
        ]);
        if ($sess['status'] < 200 || $sess['status'] >= 300 || empty($sess['json']['uploadUrl'])) {
            return false;
        }
        $uploadUrl = (string)$sess['json']['uploadUrl'];
        $chunkSize = 3276800; // 10 * 320 KiB
        for ($off = 0; $off < $len; $off += $chunkSize) {
            $chunk = substr($content, $off, $chunkSize);
            $end = $off + strlen($chunk) - 1;
            $ch = curl_init($uploadUrl);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $chunk);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Length: ' . strlen($chunk),
                'Content-Range: bytes ' . $off . '-' . $end . '/' . $len
            ]);
            if (defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code < 200 || $code >= 300) {
                return false;
            }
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
        $res = $this->graphRequest('DELETE', $this->buildGraphItemUrl($rel));
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $parent = dirname($rel);
        $parentRel = ($parent === '.' || $parent === '/') ? '' : $parent;
        $name = basename($rel);
        $res = $this->graphRequest('POST', $this->buildGraphItemUrl($parentRel, '/children'), [
            'name'                              => $name,
            'folder'                            => new \stdClass(),
            '@microsoft.graph.conflictBehavior' => 'rename'
        ]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function move(string $srcRel, string $dstRel): bool {
        $s = $this->normalizeRel($srcRel);
        $d = $this->normalizeRel($dstRel);
        if ($s === '' || $d === '' || $s === $d) return false;
        $dstParent = dirname($d);
        $dstParentFull = $this->fullRel(($dstParent === '.' || $dstParent === '/') ? '' : $dstParent);
        $parentPath = $dstParentFull !== '' ? ('/drive/root:/' . $dstParentFull) : '/drive/root:';
        $res = $this->graphRequest('PATCH', $this->buildGraphItemUrl($s), [
            'name'            => basename($d),
            'parentReference' => ['path' => $parentPath]
        ]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function testConnection(): array {
        if ($this->accessToken === '' && $this->refreshToken === '') {
            return ['success' => false, 'message' => 'OneDrive / SharePoint OAuth2 credentials are missing.'];
        }
        $res = $this->graphRequest('GET', $this->getDrivePrefix(), null, 'application/json', [], false, 12);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['json'])) {
            $name = (string)($res['json']['name'] ?? 'OneDrive');
            $type = (string)($res['json']['driveType'] ?? 'personal');
            return ['success' => true, 'message' => 'OneDrive/SharePoint connected (' . $name . ' · ' . $type . ').'];
        }
        return ['success' => false, 'message' => 'Microsoft Graph returned HTTP ' . $res['status'] . ($res['error'] ? ' (' . $res['error'] . ')' : '')];
    }
}
