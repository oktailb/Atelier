<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency Azure Blob Storage Driver (Phase B, Lot B.1)
 * Supports Shared Key (HMAC-SHA256) and SAS Token authentication over Azure Storage REST API
 * (`x-ms-version: 2023-11-03`), with anti-SSRF IP pinning (CURLOPT_RESOLVE) and chunked Block Blob uploads.
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Security\UrlValidator;

class AzureBlobStorageDriver implements StorageDriverInterface {

    public const API_VERSION = '2023-11-03';
    private const BLOCK_CHUNK_THRESHOLD = 4194304; // 4 MiB

    /** @var string */
    private $accountName;
    /** @var string */
    private $container;
    /** @var string */
    private $prefix;
    /** @var string */
    private $sharedKey;
    /** @var string */
    private $sasToken;
    /** @var string */
    private $endpoint;
    /** @var bool */
    private $allowPrivateLan;

    public function __construct(array $config) {
        $this->accountName = strtolower(trim((string)($config['account_name'] ?? '')));
        $this->container = strtolower(trim((string)($config['container'] ?? ''), '/ '));
        $this->prefix = trim(str_replace('\\', '/', (string)($config['prefix'] ?? '')), '/');
        $this->sharedKey = trim((string)($config['shared_key'] ?? ''));
        $this->sasToken = ltrim(trim((string)($config['sas_token'] ?? '')), '?');
        $this->endpoint = rtrim(trim((string)($config['endpoint'] ?? '')), '/');
        $this->allowPrivateLan = !empty($config['allow_private_lan']);
    }

    public function getDriverName(): string {
        return 'azure';
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid Azure blob path.');
            }
        }
        return implode('/', $parts);
    }

    private function fullBlobName(string $relPath): string {
        $rel = $this->normalizeRel($relPath);
        if ($this->prefix === '') return $rel;
        return $rel === '' ? $this->prefix : ($this->prefix . '/' . $rel);
    }

    private function encodeBlobPath(string $blobName): string {
        if ($blobName === '') return '';
        return '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($blobName, '/'))));
    }

    private function getBaseEndpoint(): string {
        if ($this->endpoint !== '') {
            return $this->endpoint;
        }
        if ($this->accountName === '' || !preg_match('/^[a-z0-9]{3,24}$/', $this->accountName)) {
            throw new \RuntimeException('Invalid Azure storage account name.');
        }
        return 'https://' . $this->accountName . '.blob.core.windows.net';
    }

    /**
     * Builds the Azure Storage SharedKey (HMAC-SHA256) Authorization header per REST API specification.
     */
    public static function buildSharedKeyHeader(
        string $accountName,
        string $sharedKeyB64,
        string $method,
        string $canonicalResourcePath,
        array $queryParams,
        array $headers,
        int $contentLength = 0,
        string $contentType = ''
    ): string {
        $keyBin = base64_decode($sharedKeyB64, true);
        if ($keyBin === false || $keyBin === '') {
            throw new \RuntimeException('Invalid base64 Azure Shared Key.');
        }

        $msHeaders = [];
        foreach ($headers as $k => $v) {
            $lk = strtolower(trim((string)$k));
            if (strpos($lk, 'x-ms-') === 0) {
                $msHeaders[$lk] = preg_replace('/\s+/', ' ', trim((string)$v));
            }
        }
        ksort($msHeaders, SORT_STRING);
        $canonHeaders = '';
        foreach ($msHeaders as $k => $v) {
            $canonHeaders .= $k . ':' . $v . "\n";
        }

        $canonResource = '/' . strtolower($accountName) . $canonicalResourcePath;
        if (!empty($queryParams)) {
            $lowerQ = [];
            foreach ($queryParams as $qk => $qv) {
                $lowerQ[strtolower((string)$qk)] = (string)$qv;
            }
            ksort($lowerQ, SORT_STRING);
            foreach ($lowerQ as $qk => $qv) {
                $canonResource .= "\n" . $qk . ':' . $qv;
            }
        }

        $clStr = $contentLength > 0 ? (string)$contentLength : '';
        $stringToSign = implode("\n", [
            strtoupper($method),
            '', // Content-Encoding
            '', // Content-Language
            $clStr, // Content-Length
            '', // Content-MD5
            $contentType, // Content-Type
            '', // Date (using x-ms-date)
            '', // If-Modified-Since
            '', // If-Match
            '', // If-None-Match
            '', // If-Unmodified-Since
            ''  // Range
        ]) . "\n" . $canonHeaders . $canonResource;

        $sig = base64_encode(hash_hmac('sha256', $stringToSign, $keyBin, true));
        return 'SharedKey ' . strtolower($accountName) . ':' . $sig;
    }

    private function request(
        string $method,
        string $blobName = '',
        array $queryParams = [],
        string $body = '',
        array $extraHeaders = [],
        string $contentType = '',
        int $timeout = 30
    ): array {
        if ($this->container === '' || !preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', $this->container)) {
            return ['status' => 0, 'headers' => [], 'body' => '', 'error' => 'Invalid Azure container name.'];
        }
        $base = $this->getBaseEndpoint();
        $resourcePath = '/' . rawurlencode($this->container) . $this->encodeBlobPath($blobName);

        $urlQuery = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
        if ($this->sasToken !== '') {
            $urlQuery = $urlQuery !== '' ? ($urlQuery . '&' . $this->sasToken) : $this->sasToken;
        }
        $url = $base . $resourcePath . ($urlQuery !== '' ? ('?' . $urlQuery) : '');

        $check = UrlValidator::validateExternalUrl($url, $this->allowPrivateLan);
        if (empty($check['valid'])) {
            throw new \RuntimeException($check['error'] ?? 'Blocked Azure endpoint URL.');
        }

        $headers = array_merge([
            'x-ms-date'    => gmdate('D, d M Y H:i:s') . ' GMT',
            'x-ms-version' => self::API_VERSION
        ], $extraHeaders);
        if ($contentType !== '') {
            $headers['Content-Type'] = $contentType;
        }

        $bodyLen = strlen($body);
        if ($this->sasToken === '' && $this->sharedKey !== '') {
            // Azurite / custom endpoints may include account in URL path; canonical resource still starts with /account/container
            $headers['Authorization'] = self::buildSharedKeyHeader(
                $this->accountName,
                $this->sharedKey,
                $method,
                $resourcePath,
                $queryParams,
                $headers,
                $bodyLen,
                $contentType
            );
        }

        $hdrList = [];
        foreach ($headers as $k => $v) {
            $hdrList[] = $k . ': ' . $v;
        }
        if ($method === 'PUT' && $bodyLen === 0) {
            $hdrList[] = 'Content-Length: 0';
        }

        $respHeaders = [];
        $respBody = '';
        $maxRespBytes = 64 * 1024 * 1024;
        $respTooLarge = false;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrList);
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if (!empty($check['curl_resolve']) && defined('CURLOPT_RESOLVE')) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$check['curl_resolve']]);
        }
        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        } elseif ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($chRef, $line) use (&$respHeaders) {
            $len = strlen($line);
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        });
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($chRef, $chunk) use (&$respBody, &$respTooLarge, $maxRespBytes) {
            $len = strlen($chunk);
            if ((strlen($respBody) + $len) > $maxRespBytes) {
                $respTooLarge = true;
                return 0;
            }
            $respBody .= $chunk;
            return $len;
        });

        curl_exec($ch);
        $status = $respTooLarge ? 413 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = $respTooLarge ? 'Azure Blob response exceeded 64 MB limit.' : curl_error($ch);
        if ($respTooLarge) {
            $respBody = '';
        }
        curl_close($ch);

        return [
            'status'  => $status,
            'headers' => $respHeaders,
            'body'    => is_string($respBody) ? $respBody : '',
            'error'   => $err
        ];
    }

    public function listDir(string $relPath = ''): array {
        $rel = $this->normalizeRel($relPath);
        $prefixKey = $this->fullBlobName($rel);
        $prefixWithSlash = $prefixKey !== '' ? ($prefixKey . '/') : '';

        $directories = [];
        $files = [];
        $seenDirs = [];
        $marker = '';
        $pages = 0;

        do {
            $query = [
                'restype'   => 'container',
                'comp'      => 'list',
                'delimiter' => '/',
                'maxresults'=> '500'
            ];
            if ($prefixWithSlash !== '') {
                $query['prefix'] = $prefixWithSlash;
            }
            if ($marker !== '') {
                $query['marker'] = $marker;
            }
            $res = $this->request('GET', '', $query);
            if ($res['status'] < 200 || $res['status'] >= 300 || $res['body'] === '') {
                break;
            }

            $prevLibxml = libxml_use_internal_errors(true);
            $xml = @simplexml_load_string($res['body'], 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);
            if (!$xml) break;

            $blobsNode = $xml->Blobs ?? null;
            if ($blobsNode) {
                foreach ($blobsNode->BlobPrefix ?? [] as $bp) {
                    $fullP = rtrim((string)$bp->Name, '/');
                    if ($this->prefix !== '' && strpos($fullP, $this->prefix . '/') === 0) {
                        $subRel = substr($fullP, strlen($this->prefix) + 1);
                    } else {
                        $subRel = $fullP;
                    }
                    $name = basename($subRel);
                    if ($name === '' || isset($seenDirs[$subRel])) continue;
                    $seenDirs[$subRel] = true;
                    $directories[] = ['name' => $name, 'path' => $subRel, 'mtime' => time()];
                }
                foreach ($blobsNode->Blob ?? [] as $blob) {
                    $fullN = (string)$blob->Name;
                    if ($fullN === '' || substr($fullN, -1) === '/' || basename($fullN) === '.keep') continue;
                    if ($this->prefix !== '' && strpos($fullN, $this->prefix . '/') === 0) {
                        $subRel = substr($fullN, strlen($this->prefix) + 1);
                    } else {
                        $subRel = $fullN;
                    }
                    $props = $blob->Properties ?? null;
                    $size = $props ? (int)($props->{'Content-Length'} ?? 0) : 0;
                    $lm = $props ? (string)($props->{'Last-Modified'} ?? '') : '';
                    $mime = $props ? (string)($props->{'Content-Type'} ?? 'application/octet-stream') : 'application/octet-stream';
                    $files[] = [
                        'name'  => basename($subRel),
                        'path'  => $subRel,
                        'size'  => $size,
                        'mtime' => $lm !== '' ? (strtotime($lm) ?: time()) : time(),
                        'mime'  => $mime ?: 'application/octet-stream'
                    ];
                }
            }

            $marker = trim((string)($xml->NextMarker ?? ''));
            $pages++;
        } while ($marker !== '' && $pages < 20);

        return ['directories' => $directories, 'files' => $files];
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => $this->container, 'path' => '', 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        $blob = $this->fullBlobName($rel);
        $res = $this->request('HEAD', $blob);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            $lm = (string)($res['headers']['last-modified'] ?? '');
            return [
                'name'   => basename($rel),
                'path'   => $rel,
                'is_dir' => false,
                'size'   => (int)($res['headers']['content-length'] ?? 0),
                'mtime'  => $lm !== '' ? (strtotime($lm) ?: time()) : time(),
                'mime'   => (string)($res['headers']['content-type'] ?? 'application/octet-stream')
            ];
        }
        // Check virtual directory prefix
        $probe = $this->request('GET', '', [
            'restype'    => 'container',
            'comp'       => 'list',
            'prefix'     => $blob . '/',
            'maxresults' => '1'
        ]);
        if ($probe['status'] >= 200 && $probe['status'] < 300 && strpos($probe['body'], '<Blob>') !== false) {
            return ['name' => basename($rel), 'path' => $rel, 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        return null;
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return null;
        $res = $this->request('GET', $this->fullBlobName($rel), [], '', [], '', 60);
        return ($res['status'] >= 200 && $res['status'] < 300) ? $res['body'] : null;
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $blob = $this->fullBlobName($rel);
        $len = strlen($content);

        if ($len <= self::BLOCK_CHUNK_THRESHOLD) {
            $res = $this->request('PUT', $blob, [], $content, ['x-ms-blob-type' => 'BlockBlob'], $mime, 60);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        // Chunked Put Block + Put Block List for larger payloads
        $blockIds = [];
        $chunkSize = self::BLOCK_CHUNK_THRESHOLD;
        $idx = 0;
        for ($off = 0; $off < $len; $off += $chunkSize) {
            $chunk = substr($content, $off, $chunkSize);
            $bid = base64_encode(sprintf('blk-%06d', $idx++));
            $st = $this->request('PUT', $blob, ['comp' => 'block', 'blockid' => $bid], $chunk, [], 'application/octet-stream', 60);
            if ($st['status'] < 200 || $st['status'] >= 300) {
                return false;
            }
            $blockIds[] = $bid;
        }
        $xml = '<?xml version="1.0" encoding="utf-8"?><BlockList>';
        foreach ($blockIds as $bid) {
            $xml .= '<Latest>' . htmlspecialchars($bid, ENT_XML1, 'UTF-8') . '</Latest>';
        }
        $xml .= '</BlockList>';
        $commit = $this->request('PUT', $blob, ['comp' => 'blocklist'], $xml, ['x-ms-blob-content-type' => $mime], 'application/xml', 60);
        return ($commit['status'] >= 200 && $commit['status'] < 300);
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
        $blob = $this->fullBlobName($rel);
        $res = $this->request('DELETE', $blob);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return true;
        }
        // Delete virtual folder contents if any
        $listed = $this->request('GET', '', ['restype' => 'container', 'comp' => 'list', 'prefix' => $blob . '/', 'maxresults' => '200']);
        if ($listed['status'] >= 200 && $listed['status'] < 300 && preg_match_all('#<Name>([^<]+)</Name>#', $listed['body'], $m)) {
            $ok = false;
            foreach ($m[1] as $childBlob) {
                $d = $this->request('DELETE', html_entity_decode($childBlob, ENT_XML1, 'UTF-8'));
                if ($d['status'] >= 200 && $d['status'] < 300) $ok = true;
            }
            return $ok;
        }
        return false;
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        return $this->putContent($rel . '/.keep', '', 'text/plain');
    }

    public function move(string $srcRel, string $dstRel): bool {
        $s = $this->normalizeRel($srcRel);
        $d = $this->normalizeRel($dstRel);
        if ($s === '' || $d === '' || $s === $d) return false;
        $srcBlob = $this->fullBlobName($s);
        $dstBlob = $this->fullBlobName($d);
        $srcUrl = $this->getBaseEndpoint() . '/' . rawurlencode($this->container) . $this->encodeBlobPath($srcBlob);
        if ($this->sasToken !== '') {
            $srcUrl .= '?' . $this->sasToken;
        }
        $copy = $this->request('PUT', $dstBlob, [], '', ['x-ms-copy-source' => $srcUrl]);
        if ($copy['status'] < 200 || $copy['status'] >= 300) {
            return false;
        }
        return $this->delete($s);
    }

    public function testConnection(): array {
        if ($this->container === '') {
            return ['success' => false, 'message' => 'Azure container name is required.'];
        }
        if ($this->sasToken === '' && ($this->accountName === '' || $this->sharedKey === '')) {
            return ['success' => false, 'message' => 'Provide either an Azure SAS Token or Account Name + Shared Key.'];
        }
        try {
            $res = $this->request('GET', '', ['restype' => 'container', 'comp' => 'list', 'maxresults' => '1'], '', [], '', 12);
            if ($res['status'] >= 200 && $res['status'] < 300) {
                return ['success' => true, 'message' => 'Azure Blob Storage connected (container: ' . $this->container . ').'];
            }
            return ['success' => false, 'message' => 'Azure Blob Storage returned HTTP ' . $res['status'] . ($res['error'] ? ' (' . $res['error'] . ')' : '')];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
