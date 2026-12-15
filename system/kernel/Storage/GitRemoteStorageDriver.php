<?php
/**
 * Atelier by GallusTech - Native Zero-Dependency Remote Git Repository Storage Driver (Phase B, Lot B.1)
 * Mounts a GitHub, GitLab, or Gitea/Forgejo repository branch as a VFS volume (`ext://<id>/...`)
 * over pure HTTPS REST API (zero `git` binary / zero `exec()`), with atomic commit writes and anti-SSRF.
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Security\UrlValidator;

class GitRemoteStorageDriver implements StorageDriverInterface {

    public const VALID_PROVIDERS = ['github', 'gitlab', 'gitea'];
    private const MAX_WRITE_BYTES = 26214400; // 25 MiB

    /** @var string */
    private $provider;
    /** @var string */
    private $apiBase;
    /** @var string */
    private $repo;
    /** @var string */
    private $branch;
    /** @var string */
    private $basePath;
    /** @var string */
    private $patToken;
    /** @var bool */
    private $allowPrivateLan;

    public function __construct(array $config) {
        $prov = strtolower(trim((string)($config['provider'] ?? 'github')));
        $this->provider = in_array($prov, self::VALID_PROVIDERS, true) ? $prov : 'github';
        $this->apiBase = rtrim(trim((string)($config['api_base'] ?? '')), '/');
        $owner = trim(str_replace('\\', '/', (string)($config['owner'] ?? '')), '/');
        $repoRaw = trim(str_replace('\\', '/', (string)($config['repo'] ?? '')), '/');
        $combinedRepo = ($owner !== '' && $repoRaw !== '' && strpos($repoRaw, '/') === false)
            ? ($owner . '/' . $repoRaw)
            : $repoRaw;
        $this->repo = self::sanitizeRepoSlug($combinedRepo, $this->provider);
        $this->branch = trim((string)($config['branch'] ?? 'main')) ?: 'main';
        $rawBasePath = (string)($config['base_path'] ?? '');
        $this->basePath = $rawBasePath !== '' ? $this->normalizeRel($rawBasePath) : '';
        $this->patToken = trim((string)($config['pat_token'] ?? ($config['bearer_token'] ?? '')));
        $this->allowPrivateLan = !empty($config['allow_private_lan']);
    }

    /**
     * Validates a Git repository slug (`owner/repo`, or nested `group/subgroup/repo` for GitLab)
     * and rejects any dot-segment (`..`, `.`), empty segment, control character, or unsafe character.
     */
    public static function sanitizeRepoSlug(string $repo, string $provider = 'github'): string {
        $clean = trim(str_replace('\\', '/', $repo), '/');
        if ($clean === '' || preg_match('/[\x00-\x1f\x7f]/', $clean)) {
            return '';
        }
        $parts = explode('/', $clean);
        $count = count($parts);
        if ($provider === 'gitlab') {
            if ($count < 2 || $count > 10) {
                return '';
            }
        } else {
            if ($count !== 2) {
                return '';
            }
        }
        foreach ($parts as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                return '';
            }
            if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/', $seg)) {
                return '';
            }
        }
        return implode('/', $parts);
    }

    public function getDriverName(): string {
        return 'git';
    }

    public function getEffectiveApiBase(): string {
        if ($this->apiBase !== '') {
            return $this->apiBase;
        }
        if ($this->provider === 'gitlab') return 'https://gitlab.com/api/v4';
        if ($this->provider === 'gitea') return 'https://codeberg.org/api/v1';
        return 'https://api.github.com';
    }

    private function normalizeRel(string $relPath): string {
        $clean = trim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === '.') return '';
        $parts = array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '.');
        foreach ($parts as $p) {
            if ($p === '..' || strpos($p, "\0") !== false) {
                throw new \InvalidArgumentException('Invalid Git repository path.');
            }
        }
        return implode('/', $parts);
    }

    private function fullRepoPath(string $relPath): string {
        $rel = $this->normalizeRel($relPath);
        if ($this->basePath === '') return $rel;
        return $rel === '' ? $this->basePath : ($this->basePath . '/' . $rel);
    }

    private function stripBasePath(string $repoPath): string {
        $clean = trim(str_replace('\\', '/', $repoPath), '/');
        if ($this->basePath !== '' && strpos($clean, $this->basePath . '/') === 0) {
            return substr($clean, strlen($this->basePath) + 1);
        }
        return $clean;
    }

    private function encodeSegments(string $path): string {
        if ($path === '') return '';
        return implode('/', array_map('rawurlencode', explode('/', trim($path, '/'))));
    }

    /**
     * Builds provider-specific REST URLs for repository inspection & file operations (unit-testable).
     */
    public function buildContentsUrl(string $relPath, bool $forListing = false): string {
        if ($this->repo === '') {
            throw new \InvalidArgumentException('Invalid Git repository slug.');
        }
        $base = $this->getEffectiveApiBase();
        $full = $this->fullRepoPath($relPath);
        $encBranch = rawurlencode($this->branch);

        if ($this->provider === 'gitlab') {
            $proj = rawurlencode($this->repo);
            if ($forListing) {
                $q = 'ref=' . $encBranch . '&per_page=100' . ($full !== '' ? ('&path=' . rawurlencode($full)) : '');
                return $base . '/projects/' . $proj . '/repository/tree?' . $q;
            }
            return $base . '/projects/' . $proj . '/repository/files/' . rawurlencode($full) . '?ref=' . $encBranch;
        }

        // GitHub & Gitea/Forgejo share the `/repos/{owner}/{repo}/contents/{path}` contract
        $repoClean = implode('/', array_map('rawurlencode', explode('/', $this->repo)));
        $pathPart = $full !== '' ? ('/' . $this->encodeSegments($full)) : '';
        return $base . '/repos/' . $repoClean . '/contents' . $pathPart . '?ref=' . $encBranch;
    }

    /**
     * Extracts a canonical origin key ("scheme://host:port") or null for invalid URLs.
     */
    private static function extractCanonicalOrigin(string $url): ?string {
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return null;
        }
        $p = @parse_url($url);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
            return null;
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $scheme = strtolower((string)$p['scheme']);
        if ($scheme !== 'https' && $scheme !== 'http') {
            return null;
        }
        $host = rtrim(strtolower(trim((string)$p['host'], '[]')), '.');
        if ($host === '') {
            return null;
        }
        $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return null;
        }
        return $scheme . '://' . $host . ':' . $port;
    }

    /**
     * Checks whether a remote URL shares the exact origin (scheme, host, port) with the configured API base.
     */
    public function isSameOriginAsApiBase(string $url): bool {
        $baseOrigin = self::extractCanonicalOrigin($this->getEffectiveApiBase());
        $targetOrigin = self::extractCanonicalOrigin($url);
        return ($baseOrigin !== null && $targetOrigin !== null && $baseOrigin === $targetOrigin);
    }

    /**
     * Validates a provider-supplied raw `download_url` before fetching it (SEC-2026-M06):
     * allows only same-origin URLs or official GitHub raw hosts when targeting api.github.com.
     */
    public function isAllowedDownloadUrl(string $downloadUrl): bool {
        $targetOrigin = self::extractCanonicalOrigin($downloadUrl);
        $baseOrigin = self::extractCanonicalOrigin($this->getEffectiveApiBase());
        if ($targetOrigin === null || $baseOrigin === null) {
            return false;
        }
        if ($targetOrigin === $baseOrigin) {
            return true;
        }
        if ($this->provider === 'github' && $baseOrigin === 'https://api.github.com:443') {
            return in_array($targetOrigin, [
                'https://raw.githubusercontent.com:443',
                'https://objects.githubusercontent.com:443'
            ], true);
        }
        return false;
    }

    private function apiRequest(string $method, string $url, ?array $jsonBody = null, array $extraHeaders = [], int $timeout = 25, bool $sendAuth = true): array {
        $check = UrlValidator::validateExternalUrl($url, $this->allowPrivateLan);
        if (empty($check['valid'])) {
            throw new \RuntimeException($check['error'] ?? 'Blocked Git API URL.');
        }

        $headers = [
            'User-Agent: Atelier-GallusTech-GitDriver/1.0',
            'Accept: application/json'
        ];
        if ($this->provider === 'github') {
            $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
        }
        if ($sendAuth && $this->patToken !== '') {
            if ($this->provider === 'gitlab') {
                $headers[] = 'PRIVATE-TOKEN: ' . $this->patToken;
            } elseif ($this->provider === 'gitea') {
                $headers[] = 'Authorization: token ' . $this->patToken;
            } else {
                $headers[] = 'Authorization: Bearer ' . $this->patToken;
            }
        }
        foreach ($extraHeaders as $h) {
            $headers[] = $h;
        }

        $payloadStr = '';
        if ($jsonBody !== null) {
            $payloadStr = json_encode($jsonBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $headers[] = 'Content-Type: application/json';
        }

        $body = '';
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
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if (!empty($check['curl_resolve']) && defined('CURLOPT_RESOLVE')) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$check['curl_resolve']]);
        }
        if ($payloadStr !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadStr);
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
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = $respTooLarge ? 'Remote response exceeded 64 MB limit.' : curl_error($ch);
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
        if ($this->repo === '' || strpos($this->repo, '/') === false) {
            return ['directories' => [], 'files' => []];
        }
        $url = $this->buildContentsUrl($relPath, true);
        $res = $this->apiRequest('GET', $url);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
            return ['directories' => [], 'files' => []];
        }

        $directories = [];
        $files = [];
        foreach ($res['json'] as $item) {
            if (!is_array($item)) continue;
            $type = strtolower((string)($item['type'] ?? ''));
            $name = (string)($item['name'] ?? '');
            $path = $this->stripBasePath((string)($item['path'] ?? $name));
            if ($name === '' || $name === '.gitkeep') continue;

            if ($type === 'dir' || $type === 'tree') {
                $directories[] = ['name' => $name, 'path' => $path, 'mtime' => time()];
            } elseif ($type === 'file' || $type === 'blob') {
                $files[] = [
                    'name'  => $name,
                    'path'  => $path,
                    'size'  => (int)($item['size'] ?? 0),
                    'mtime' => time(),
                    'mime'  => 'application/octet-stream'
                ];
            }
        }
        return ['directories' => $directories, 'files' => $files];
    }

    public function stat(string $relPath): ?array {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') {
            return ['name' => basename($this->repo) ?: 'git', 'path' => '', 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        $url = $this->buildContentsUrl($rel, false);
        $res = $this->apiRequest('GET', $url);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
            if ($this->provider === 'gitlab') {
                $tree = $this->apiRequest('GET', $this->buildContentsUrl($rel, true));
                if ($tree['status'] >= 200 && $tree['status'] < 300 && is_array($tree['json']) && !empty($tree['json'])) {
                    return ['name' => basename($rel), 'path' => $rel, 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
                }
            }
            return null;
        }
        $j = $res['json'];
        if (isset($j[0]) && is_array($j[0])) {
            return ['name' => basename($rel), 'path' => $rel, 'is_dir' => true, 'size' => 0, 'mtime' => time(), 'mime' => 'inode/directory'];
        }
        return [
            'name'   => (string)($j['file_name'] ?? $j['name'] ?? basename($rel)),
            'path'   => $rel,
            'is_dir' => (($j['type'] ?? '') === 'dir'),
            'size'   => (int)($j['size'] ?? 0),
            'mtime'  => time(),
            'mime'   => 'application/octet-stream',
            'sha'    => (string)($j['sha'] ?? $j['blob_id'] ?? '')
        ];
    }

    public function readContent(string $relPath): ?string {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return null;
        $url = $this->buildContentsUrl($rel, false);
        $res = $this->apiRequest('GET', $url);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
            return null;
        }
        $j = $res['json'];
        if (isset($j['content']) && is_string($j['content'])) {
            $decoded = base64_decode(str_replace(["\r", "\n"], '', $j['content']), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }
        // Fallback to raw endpoint for larger files (> 1 MB on GitHub/GitLab)
        if ($this->provider === 'gitlab') {
            $rawUrl = str_replace('?ref=', '/raw?ref=', $url);
            $raw = $this->apiRequest('GET', $rawUrl, null, ['Accept: application/octet-stream'], 45);
            return ($raw['status'] >= 200 && $raw['status'] < 300) ? $raw['body'] : null;
        }
        if ($this->provider === 'github' && !empty($j['download_url']) && is_string($j['download_url'])) {
            $dlUrl = trim($j['download_url']);
            // Security (SEC-2026-M06): Reject untrusted/cross-origin download_url targets and never leak PAT cross-origin
            if (!$this->isAllowedDownloadUrl($dlUrl)) {
                return null;
            }
            $sendAuth = $this->isSameOriginAsApiBase($dlUrl);
            $raw = $this->apiRequest('GET', $dlUrl, null, ['Accept: application/octet-stream'], 45, $sendAuth);
            return ($raw['status'] >= 200 && $raw['status'] < 300) ? $raw['body'] : null;
        }
        return null;
    }

    public function putContent(string $relPath, string $content, string $mime = 'application/octet-stream'): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '' || strlen($content) > self::MAX_WRITE_BYTES) return false;
        $existing = $this->stat($rel);
        $b64 = base64_encode($content);
        $msg = '[Atelier] ' . ($existing ? 'Update ' : 'Create ') . basename($rel);

        if ($this->provider === 'gitlab') {
            $base = $this->getEffectiveApiBase();
            $proj = rawurlencode($this->repo);
            $full = rawurlencode($this->fullRepoPath($rel));
            $url = $base . '/projects/' . $proj . '/repository/files/' . $full;
            $method = $existing ? 'PUT' : 'POST';
            $res = $this->apiRequest($method, $url, [
                'branch'         => $this->branch,
                'encoding'       => 'base64',
                'content'        => $b64,
                'commit_message' => $msg
            ]);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        // GitHub & Gitea
        $url = preg_replace('/\?ref=.*$/', '', $this->buildContentsUrl($rel, false));
        $payload = [
            'message' => $msg,
            'content' => $b64,
            'branch'  => $this->branch
        ];
        $method = 'PUT';
        if ($existing && !empty($existing['sha'])) {
            $payload['sha'] = $existing['sha'];
        } elseif ($this->provider === 'gitea') {
            $method = 'POST';
        }
        $res = $this->apiRequest($method, (string)$url, $payload);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function putFile(string $relPath, string $localTmpPath, string $mime = 'application/octet-stream'): bool {
        if (!is_file($localTmpPath) || !is_readable($localTmpPath)) return false;
        if ((int)@filesize($localTmpPath) > self::MAX_WRITE_BYTES) return false;
        $bytes = @file_get_contents($localTmpPath);
        if ($bytes === false) return false;
        return $this->putContent($relPath, $bytes, $mime);
    }

    public function delete(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        $existing = $this->stat($rel);
        if (!$existing) return false;
        $msg = '[Atelier] Delete ' . basename($rel);

        if ($this->provider === 'gitlab') {
            $base = $this->getEffectiveApiBase();
            $url = $base . '/projects/' . rawurlencode($this->repo) . '/repository/files/' . rawurlencode($this->fullRepoPath($rel));
            $res = $this->apiRequest('DELETE', $url, ['branch' => $this->branch, 'commit_message' => $msg]);
            return ($res['status'] >= 200 && $res['status'] < 300);
        }

        $url = preg_replace('/\?ref=.*$/', '', $this->buildContentsUrl($rel, false));
        $res = $this->apiRequest('DELETE', (string)$url, [
            'message' => $msg,
            'sha'     => (string)($existing['sha'] ?? ''),
            'branch'  => $this->branch
        ]);
        return ($res['status'] >= 200 && $res['status'] < 300);
    }

    public function mkdir(string $relPath): bool {
        $rel = $this->normalizeRel($relPath);
        if ($rel === '') return false;
        return $this->putContent($rel . '/.gitkeep', '', 'text/plain');
    }

    public function move(string $srcRel, string $dstRel): bool {
        $s = $this->normalizeRel($srcRel);
        $d = $this->normalizeRel($dstRel);
        if ($s === '' || $d === '' || $s === $d) return false;
        $bytes = $this->readContent($s);
        if ($bytes === null) return false;
        if (!$this->putContent($d, $bytes)) return false;
        return $this->delete($s);
    }

    public function testConnection(): array {
        if ($this->repo === '' || strpos($this->repo, '/') === false) {
            return ['success' => false, 'message' => 'Repository must be in owner/repo format.'];
        }
        try {
            $base = $this->getEffectiveApiBase();
            if ($this->provider === 'gitlab') {
                $url = $base . '/projects/' . rawurlencode($this->repo);
            } else {
                $repoClean = implode('/', array_map('rawurlencode', explode('/', $this->repo)));
                $url = $base . '/repos/' . $repoClean;
            }
            $res = $this->apiRequest('GET', $url, null, [], 12);
            if ($res['status'] >= 200 && $res['status'] < 300) {
                $fullName = is_array($res['json']) ? (string)($res['json']['full_name'] ?? $res['json']['path_with_namespace'] ?? $this->repo) : $this->repo;
                return ['success' => true, 'message' => 'Git (' . $this->provider . ') connected: ' . $fullName . ' @ ' . $this->branch];
            }
            return ['success' => false, 'message' => 'Git API returned HTTP ' . $res['status'] . ($res['error'] ? ' (' . $res['error'] . ')' : '')];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
