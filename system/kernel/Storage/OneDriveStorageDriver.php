<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency OneDrive & SharePoint Microsoft Graph Driver (Phase B, Lot B.2)
 * Uses OAuth2 PKCE (Entra ID / Microsoft Identity v2.0) with silent refresh and Graph upload sessions (> 4 MiB).
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Security\UrlValidator;

class OneDriveStorageDriver implements StorageDriverInterface {

    private const GRAPH_BASE = 'https://graph.microsoft.com/v1.0';
    private const SIMPLE_UPLOAD_LIMIT = 4194304; // 4 MiB
    private const CHUNK_SIZE = 3276800; // 10 * 320 KiB per Microsoft Graph spec
    private const MAX_READ_BYTES = 67108864; // 64 MiB safety cap in RAM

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
        $rawDriveId = trim((string)($config['drive_id'] ?? ''));
        $rawSiteId = trim((string)($config['site_id'] ?? ''));
        $this->driveId = ($rawDriveId !== '' && !preg_match('/[\x00-\x1f\x7f\/\\\\]/', $rawDriveId) && $rawDriveId !== '..') ? $rawDriveId : '';
        $this->siteId = ($rawSiteId !== '' && !preg_match('/[\x00-\x1f\x7f\/\\\\]/', $rawSiteId) && $rawSiteId !== '..') ? $rawSiteId : '';
        $rawRoot = (string)($config['root_path'] ?? '');
        $this->rootPath = $rawRoot !== '' ? $this->normalizeRel($rawRoot) : '';
        $this->onTokenRefresh = $onTokenRefresh;
    }

    /**
     * Checks whether a hostname belongs to the strict Microsoft Graph / OneDrive / SharePoint allowlist.
     */
    public static function isTrustedMicrosoftHost(string $host, string $purpose = 'graph'): bool {
        $h = rtrim(strtolower(trim($host, '[]')), '.');
        if ($h === '' || filter_var($h, FILTER_VALIDATE_IP)) {
            return false;
        }
        $exactGraph = ['graph.microsoft.com', 'graph.microsoft.us', 'dod-graph.microsoft.us', 'microsoftgraph.chinacloudapi.cn'];
        $exactToken = ['login.microsoftonline.com', 'login.microsoftonline.us', 'login.chinacloudapi.cn'];
        if ($purpose === 'graph') {
            return in_array($h, $exactGraph, true);
        }
        if ($purpose === 'token') {
            return in_array($h, $exactToken, true);
        }
        $uploadSuffixes = [
            'graph.microsoft.com', 'graph.microsoft.us', 'dod-graph.microsoft.us', 'microsoftgraph.chinacloudapi.cn',
            'onedrive.com', 'sharepoint.com', 'sharepoint.us', 'sharepoint.de', 'sharepoint.cn',
            'sharepoint-df.com', 'live.com', 'svc.ms', 'microsoft.com', 'office.com', 'office365.com'
        ];
        $downloadSuffixes = array_merge($uploadSuffixes, [
            '1drv.com', 'livefilestore.com', 'storage.live.com', 'msecnd.net',
            'akamaized.net', 'office.net', 'blob.core.windows.net', 'cdn.office.net', 'sharepointonline.com'
        ]);
        $allowed = ($purpose === 'download') ? $downloadSuffixes : $uploadSuffixes;
        foreach ($allowed as $suffix) {
            if ($h === $suffix || substr($h, -strlen('.' . $suffix)) === '.' . $suffix) {
                return true;
            }
        }
        return false;
    }

    /**
     * Validates a Microsoft Graph / uploadUrl / CDN download URL against HTTPS-only,
     * host allowlist, and anti-SSRF DNS pinning (SEC-2026-M06).
     *
     * @return array{valid: bool, url: string, host: string, port: int, curl_resolve: string, error: string}
     */
    public static function validateMicrosoftUrl(string $url, string $purpose = 'graph', bool $resolveDns = true): array {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return ['valid' => false, 'url' => $url, 'host' => '', 'port' => 0, 'curl_resolve' => '', 'error' => 'Invalid URL.'];
        }
        $parts = @parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['valid' => false, 'url' => $url, 'host' => '', 'port' => 0, 'curl_resolve' => '', 'error' => 'Malformed URL.'];
        }
        if (strtolower((string)$parts['scheme']) !== 'https') {
            return ['valid' => false, 'url' => $url, 'host' => '', 'port' => 0, 'curl_resolve' => '', 'error' => 'HTTPS is required for OneDrive/SharePoint requests.'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['valid' => false, 'url' => $url, 'host' => '', 'port' => 0, 'curl_resolve' => '', 'error' => 'Embedded credentials are forbidden.'];
        }
        $port = isset($parts['port']) ? (int)$parts['port'] : 443;
        if ($port !== 443) {
            return ['valid' => false, 'url' => $url, 'host' => '', 'port' => $port, 'curl_resolve' => '', 'error' => 'Non-standard HTTPS port is forbidden.'];
        }
        $host = rtrim(strtolower(trim((string)$parts['host'], '[]')), '.');
        if (!self::isTrustedMicrosoftHost($host, $purpose)) {
            return ['valid' => false, 'url' => $url, 'host' => $host, 'port' => $port, 'curl_resolve' => '', 'error' => 'Untrusted OneDrive/SharePoint host: ' . $host];
        }
        if (!$resolveDns) {
            return ['valid' => true, 'url' => $url, 'host' => $host, 'port' => $port, 'curl_resolve' => '', 'error' => ''];
        }
        $ssrf = UrlValidator::validateExternalUrl($url, false);
        if (empty($ssrf['valid'])) {
            return ['valid' => false, 'url' => $url, 'host' => $host, 'port' => $port, 'curl_resolve' => '', 'error' => (string)($ssrf['error'] ?? 'Blocked by SSRF policy.')];
        }
        return [
            'valid'        => true,
            'url'          => $url,
            'host'         => $host,
            'port'         => $port,
            'curl_resolve' => (string)($ssrf['curl_resolve'] ?? ''),
            'error'        => ''
        ];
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
        $tokenCheck = self::validateMicrosoftUrl($tokenUrl, 'token');
        if (empty($tokenCheck['valid'])) {
            return $this->accessToken !== '';
        }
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
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        if (!empty($tokenCheck['curl_resolve']) && defined('CURLOPT_RESOLVE')) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$tokenCheck['curl_resolve']]);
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

        $currentUrl = $url;
        $currentMethod = strtoupper($method);
        $maxHops = $followRedirects ? 3 : 0;
        $initialParts = @parse_url($url) ?: [];
        $initialHost = rtrim(strtolower((string)($initialParts['host'] ?? '')), '.');

        for ($hop = 0; $hop <= $maxHops; $hop++) {
            $purpose = ($hop === 0) ? 'graph' : 'download';
            $check = self::validateMicrosoftUrl($currentUrl, $purpose);
            if (empty($check['valid'])) {
                return ['status' => 403, 'body' => '', 'json' => null, 'error' => $check['error']];
            }

            $isCrossOrigin = ($hop > 0 && $check['host'] !== $initialHost);
            $headers = [];
            if (!$isCrossOrigin) {
                $headers[] = 'Authorization: Bearer ' . $this->accessToken;
            }
            $payload = '';
            if ($hop === 0) {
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
            }

            $respBody = '';
            $respTooLarge = false;
            $location = '';
            $maxBytes = self::MAX_READ_BYTES;

            $ch = curl_init($currentUrl);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $currentMethod);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            // Security (SEC-2026-M06): Never enable CURLOPT_FOLLOWLOCATION; validate every hop manually with DNS pinning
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
            if (!empty($check['curl_resolve']) && defined('CURLOPT_RESOLVE')) {
                curl_setopt($ch, CURLOPT_RESOLVE, [$check['curl_resolve']]);
            }
            if ($payload !== '') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($chRef, $headerLine) use (&$location) {
                if (stripos($headerLine, 'Location:') === 0) {
                    $location = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            });
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($chRef, $chunk) use (&$respBody, &$respTooLarge, $maxBytes) {
                $len = strlen($chunk);
                if ((strlen($respBody) + $len) > $maxBytes) {
                    $respTooLarge = true;
                    return 0;
                }
                $respBody .= $chunk;
                return $len;
            });

            curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = $respTooLarge ? 'Remote response exceeded 64 MB limit.' : curl_error($ch);
            curl_close($ch);

            if ($respTooLarge) {
                return ['status' => 413, 'body' => '', 'json' => null, 'error' => $err];
            }

            if ($followRedirects && in_array($status, [301, 302, 303, 307, 308], true) && $location !== '' && $hop < $maxHops) {
                $resolvedNext = UrlValidator::resolveRedirectUrl($currentUrl, $location);
                if ($resolvedNext === null) {
                    return ['status' => 403, 'body' => '', 'json' => null, 'error' => 'Invalid redirect Location header.'];
                }
                $currentUrl = $resolvedNext;
                $currentMethod = 'GET';
                continue;
            }

            return [
                'status' => $status,
                'body'   => $respBody,
                'json'   => $respBody !== '' ? @json_decode($respBody, true) : null,
                'error'  => $err
            ];
        }

        return ['status' => 502, 'body' => '', 'json' => null, 'error' => 'Too many redirects.'];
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

    /**
     * Streams a readable PHP stream resource into a validated Microsoft Graph chunked upload session
     * without loading the full file into memory (SEC-2026-M06).
     *
     * @param resource $stream
     */
    private function uploadChunkedStream(string $rel, $stream, int $totalLen): bool {
        if ($totalLen <= 0) {
            return false;
        }
        $sess = $this->graphRequest('POST', $this->buildGraphItemUrl($rel, '/createUploadSession'), [
            'item' => ['@microsoft.graph.conflictBehavior' => 'replace']
        ]);
        if ($sess['status'] < 200 || $sess['status'] >= 300 || empty($sess['json']['uploadUrl']) || !is_string($sess['json']['uploadUrl'])) {
            return false;
        }
        $uploadUrl = trim($sess['json']['uploadUrl']);
        $urlCheck = self::validateMicrosoftUrl($uploadUrl, 'upload');
        if (empty($urlCheck['valid'])) {
            return false;
        }

        $off = 0;
        while ($off < $totalLen) {
            $toRead = min(self::CHUNK_SIZE, $totalLen - $off);
            $chunk = fread($stream, $toRead);
            if (!is_string($chunk) || $chunk === '') {
                return false;
            }
            $chunkLen = strlen($chunk);
            $end = $off + $chunkLen - 1;

            $ch = curl_init($uploadUrl);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $chunk);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Length: ' . $chunkLen,
                'Content-Range: bytes ' . $off . '-' . $end . '/' . $totalLen
            ]);
            if (defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }
            if (!empty($urlCheck['curl_resolve']) && defined('CURLOPT_RESOLVE')) {
                curl_setopt($ch, CURLOPT_RESOLVE, [$urlCheck['curl_resolve']]);
            }
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code < 200 || $code >= 300) {
                return false;
            }
            $off += $chunkLen;
        }
        return true;
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $len = strlen($content);

        if ($len <= self::SIMPLE_UPLOAD_LIMIT) {
            $res = $this->graphRequest('PUT', $this->buildGraphItemUrl($rel, '/content'), $content, $mime, [], false, 60);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        $tmp = @fopen('php://temp', 'r+b');
        if ($tmp === false) {
            return false;
        }
        fwrite($tmp, $content);
        rewind($tmp);
        try {
            return $this->uploadChunkedStream($rel, $tmp, $len);
        } finally {
            fclose($tmp);
        }
    }

    public function putFile(string $relPath, string $localTmpPath, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '' || !is_file($localTmpPath) || !is_readable($localTmpPath)) {
            return false;
        }
        $size = @filesize($localTmpPath);
        if ($size === false || $size < 0) {
            return false;
        }
        if ($size <= self::SIMPLE_UPLOAD_LIMIT) {
            $bytes = @file_get_contents($localTmpPath);
            if ($bytes === false) {
                return false;
            }
            return $this->putContent($rel, $bytes, $mime);
        }
        // Security (SEC-2026-M06): Stream files > 4 MiB in bounded 3.2 MiB chunks without full-file RAM buffering
        $fh = @fopen($localTmpPath, 'rb');
        if ($fh === false) {
            return false;
        }
        try {
            return $this->uploadChunkedStream($rel, $fh, (int)$size);
        } finally {
            fclose($fh);
        }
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
