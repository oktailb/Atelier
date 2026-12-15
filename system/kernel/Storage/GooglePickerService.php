<?php
/**
 * Atelier by GallusTech - Native Google Photos Picker API Service (Phase B, Lot B.5)
 * Implements the 2025+ Google Photos Picker API (`https://photospicker.googleapis.com/v1`):
 *   - Session creation (`POST /v1/sessions`) -> user picks items in official Google Picker UI
 *   - Session polling (`GET /v1/sessions/{id}`) -> waits for `mediaItemsSet = true`
 *   - Item listing (`GET /v1/mediaItems?sessionId=...`) -> fetches short-lived `baseUrl` (< 60 min)
 *   - Secure download & VFS import with strict Google host allowlist, anti-SSRF & E2EE guard
 */

namespace Atelier\Kernel\Storage;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\FS\CacheManager;
use Atelier\Kernel\FS\FileIndexManager;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\PathValidator;
use Atelier\Kernel\Security\UrlValidator;

class GooglePickerService {

    private const PICKER_API_BASE = 'https://photospicker.googleapis.com/v1';
    public const PICKER_SCOPE = 'https://www.googleapis.com/auth/photospicker.mediaitems.readonly';
    private const MAX_ITEMS_PER_IMPORT = 500;
    private const MAX_SINGLE_FILE_BYTES = 536870912; // 512 MiB

    /**
     * Strictly validates that a media download URL belongs to official Google Photos hosts (anti-SSRF).
     * Public & static for deterministic unit testing.
     */
    public static function isAllowedGoogleMediaUrl(string $url): bool {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\r\n\x00]/', $trimmed)) {
            return false;
        }
        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && (int)$parts['port'] !== 443) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        return (bool)preg_match('/^(?:[a-z0-9-]+\.)?googleusercontent\.com$|^photospicker\.googleapis\.com$/i', $host);
    }

    /**
     * Validates a Google Picker session ID token.
     */
    public static function isValidSessionId(string $sessionId): bool {
        return (bool)preg_match('/^[a-zA-Z0-9._\-]{1,160}$/', trim($sessionId));
    }

    private static function apiRequest(string $method, string $url, string $accessToken, ?array $jsonBody = null, int $timeout = 20): array {
        if ($accessToken === '') {
            return ['status' => 401, 'json' => null, 'error' => 'Missing Google Photos Picker access token.'];
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'json' => null, 'error' => 'PHP cURL extension is required.'];
        }
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/json'
        ];
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        if ($jsonBody !== null) {
            $encoded = empty($jsonBody) ? '{}' : json_encode($jsonBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? @json_decode($raw, true) : null;
        return [
            'status' => $code,
            'json'   => is_array($decoded) ? $decoded : null,
            'error'  => $err
        ];
    }

    /**
     * Creates a new Google Photos Picker session.
     */
    public static function createSession(string $accessToken): array {
        $res = self::apiRequest('POST', self::PICKER_API_BASE . '/sessions', $accessToken, []);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['json']) && !empty($res['json']['id'])) {
            $j = $res['json'];
            return [
                'success'       => true,
                'status'        => 200,
                'session_id'    => (string)$j['id'],
                'picker_uri'    => (string)($j['pickerUri'] ?? ''),
                'polling_config'=> is_array($j['pollingConfig'] ?? null) ? $j['pollingConfig'] : [],
                'expire_time'   => (string)($j['expireTime'] ?? '')
            ];
        }
        $msg = is_array($res['json']) && !empty($res['json']['error']['message'])
            ? (string)$res['json']['error']['message']
            : ('Google Photos Picker session error (HTTP ' . $res['status'] . ').');
        return ['success' => false, 'status' => $res['status'] > 0 ? $res['status'] : 502, 'error' => $msg];
    }

    /**
     * Polls an active Google Photos Picker session for selection completion.
     */
    public static function pollSession(string $accessToken, string $sessionId): array {
        if (!self::isValidSessionId($sessionId)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid Google Picker session ID.'];
        }
        $res = self::apiRequest('GET', self::PICKER_API_BASE . '/sessions/' . rawurlencode($sessionId), $accessToken);
        if ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['json'])) {
            $j = $res['json'];
            return [
                'success'         => true,
                'status'          => 200,
                'session_id'      => (string)($j['id'] ?? $sessionId),
                'media_items_set' => !empty($j['mediaItemsSet']),
                'picker_uri'      => (string)($j['pickerUri'] ?? ''),
                'expire_time'     => (string)($j['expireTime'] ?? '')
            ];
        }
        $msg = is_array($res['json']) && !empty($res['json']['error']['message'])
            ? (string)$res['json']['error']['message']
            : ('Google Photos Picker poll error (HTTP ' . $res['status'] . ').');
        return ['success' => false, 'status' => $res['status'] > 0 ? $res['status'] : 502, 'error' => $msg];
    }

    /**
     * Lists media items picked by the user in a completed Picker session.
     */
    public static function listMediaItems(string $accessToken, string $sessionId, int $maxItems = 250): array {
        if (!self::isValidSessionId($sessionId)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid Google Picker session ID.', 'items' => []];
        }
        $items = [];
        $pageToken = '';
        $pages = 0;

        while ($pages < 10 && count($items) < $maxItems) {
            $pages++;
            $q = ['sessionId' => $sessionId, 'pageSize' => min(100, $maxItems - count($items))];
            if ($pageToken !== '') {
                $q['pageToken'] = $pageToken;
            }
            $res = self::apiRequest('GET', self::PICKER_API_BASE . '/mediaItems?' . http_build_query($q), $accessToken);
            if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['json'])) {
                return [
                    'success' => false,
                    'status'  => $res['status'] > 0 ? $res['status'] : 502,
                    'error'   => 'Failed to list selected Google Photos items.',
                    'items'   => $items
                ];
            }
            foreach (($res['json']['mediaItems'] ?? []) as $m) {
                if (!is_array($m)) continue;
                $mf = is_array($m['mediaFile'] ?? null) ? $m['mediaFile'] : [];
                $baseUrl = (string)($mf['baseUrl'] ?? '');
                if ($baseUrl === '' || !self::isAllowedGoogleMediaUrl($baseUrl)) {
                    continue;
                }
                $items[] = [
                    'id'         => (string)($m['id'] ?? ''),
                    'type'       => strtoupper((string)($m['type'] ?? 'PHOTO')),
                    'createTime' => (string)($m['createTime'] ?? ''),
                    'filename'   => (string)($mf['filename'] ?? ''),
                    'mimeType'   => (string)($mf['mimeType'] ?? 'image/jpeg'),
                    'baseUrl'    => $baseUrl
                ];
            }
            $pageToken = (string)($res['json']['nextPageToken'] ?? '');
            if ($pageToken === '') break;
        }

        return ['success' => true, 'status' => 200, 'items' => $items];
    }

    /**
     * Downloads selected Google Photos Picker items directly into an Atelier VFS folder.
     *
     * @param array<string, mixed> $options
     * @param callable|null $progressCb Optional callback `function(int $percent): void`
     */
    public static function importSelectedItems(
        string $projectRoot,
        string $mediaDir,
        string $targetRelDir,
        string $accessToken,
        array $items,
        array $mediaTypes = [],
        ?callable $progressCb = null,
        array $options = []
    ): array {
        if ($accessToken === '') {
            return ['success' => false, 'status' => 401, 'error' => 'Missing Google Photos Picker access token.'];
        }
        if (empty($items)) {
            return ['success' => false, 'status' => 400, 'error' => 'No selected items to import.'];
        }

        $enforceAcl = !array_key_exists('enforce_acl', $options) || !empty($options['enforce_acl']);
        $actorIsAdmin = array_key_exists('actor_is_admin', $options)
            ? !empty($options['actor_is_admin'])
            : \Atelier\Kernel\Auth\AuthManager::isAdminLoggedIn();
        $actorUserId = (isset($options['actor_user_id']) && $options['actor_user_id'] !== null && (int)$options['actor_user_id'] > 0)
            ? (int)$options['actor_user_id']
            : null;

        $targetRel = trim(str_replace('\\', '/', $targetRelDir), '/');
        if ($targetRel !== '' && (strpos($targetRel, '..') !== false || strpos($targetRel, "\0") !== false)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid target directory.'];
        }

        // Phase J Zero-Knowledge E2EE guard
        if ($targetRel === 'users' || stripos($targetRel, 'users/') === 0) {
            $cryptoPolicy = CryptoPolicyService::getPolicy($projectRoot);
            if (($cryptoPolicy['user_storage_mode'] ?? '') === CryptoPolicyService::MODE_E2EE_ENCRYPTED) {
                return [
                    'success' => false,
                    'status'  => 403,
                    'code'    => 'e2ee_server_import_blocked',
                    'error'   => 'Server-side Google Photos import into encrypted user spaces is blocked while E2EE mode is active.'
                ];
            }
        }

        $realMedia = realpath($mediaDir);
        if (!$realMedia) {
            return ['success' => false, 'status' => 500, 'error' => 'Media root directory not found.'];
        }
        $realMedia = rtrim(str_replace('\\', '/', $realMedia), '/');

        // SEC-2026-H08: Reject dot-directories (.templates/.private/.password) and enforce DotfileManager ACLs BEFORE mkdir()
        $targetCheck = \Atelier\Kernel\FS\ArchiveImportService::validateImportTargetDir(
            $projectRoot,
            $mediaDir,
            $targetRel,
            $enforceAcl,
            $actorIsAdmin,
            $actorUserId
        );
        if (empty($targetCheck['ok'])) {
            return ['success' => false, 'status' => (int)$targetCheck['status'], 'error' => (string)$targetCheck['error']];
        }
        $targetRel = (string)$targetCheck['target_rel'];
        $realSandbox = (string)$targetCheck['sandbox'];
        $destAbs = (string)$targetCheck['dest_abs'];
        if (!is_dir($destAbs) && !@mkdir($destAbs, 0755, true)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to create target import directory.'];
        }
        $realDest = realpath($destAbs);
        if (!$realDest) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to resolve target import directory.'];
        }
        $realDest = rtrim(str_replace('\\', '/', $realDest), '/');
        if ($realDest !== $realSandbox && strpos($realDest, $realSandbox . '/') !== 0) {
            return ['success' => false, 'status' => 403, 'error' => 'Target directory escapes media root.'];
        }

        // SEC-2026-M07: Enforce target home owner / actor disk quota on Google Photos imports
        $quotaRemainingBytes = null;
        if (!$actorIsAdmin) {
            $quotaOwner = null;
            if (preg_match('#^users/([^/]+)(?:/|$)#i', $targetRel, $qm)) {
                $quotaOwner = \Atelier\Kernel\Auth\UserManager::findByUsername($projectRoot, $qm[1]);
            }
            if (!$quotaOwner && $actorUserId !== null) {
                $quotaOwner = \Atelier\Kernel\Auth\UserManager::findById($projectRoot, $actorUserId);
            }
            if (!$quotaOwner) {
                $curUser = \Atelier\Kernel\Auth\AuthManager::getCurrentUser();
                if ($curUser) {
                    $quotaOwner = !empty($curUser['id']) ? (\Atelier\Kernel\Auth\UserManager::findById($projectRoot, (int)$curUser['id']) ?: $curUser) : $curUser;
                }
            }
            if (is_array($quotaOwner)) {
                $quota = \Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $quotaOwner);
                if (!empty($quota['is_limited'])) {
                    $quotaRemainingBytes = max(0, (int)$quota['quota_bytes'] - (int)$quota['used_bytes']);
                    if ($quotaRemainingBytes <= 0) {
                        return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded.'];
                    }
                }
            }
        }

        $slice = array_slice($items, 0, self::MAX_ITEMS_PER_IMPORT);
        $total = count($slice);
        $imported = [];
        $skipped = [];
        $totalBytes = 0;

        foreach ($slice as $idx => $item) {
            if ($progressCb !== null && $total > 0) {
                $progressCb(min(95, 10 + (int)round((($idx + 1) / $total) * 85)));
            }
            if (!is_array($item)) continue;
            $baseUrl = (string)($item['baseUrl'] ?? '');
            if (!self::isAllowedGoogleMediaUrl($baseUrl)) {
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'disallowed_host'];
                continue;
            }
            $isVideo = strtoupper((string)($item['type'] ?? 'PHOTO')) === 'VIDEO';
            $dlUrl = $baseUrl . ($isVideo ? '=dv' : '=d');

            $val = UrlValidator::validateExternalUrl($dlUrl, false);
            if (empty($val['ok'])) {
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'ssrf_blocked'];
                continue;
            }

            $safeName = self::sanitizeDownloadFilename(
                (string)($item['filename'] ?? ''),
                (string)($item['mimeType'] ?? ($isVideo ? 'video/mp4' : 'image/jpeg')),
                (string)($item['id'] ?? ('photo_' . $idx))
            );
            $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
            if ($ext === '' || FormatRegistry::isForbiddenExtension($ext) || FormatRegistry::hasForbiddenDoubleExtension($safeName)) {
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'forbidden_extension'];
                continue;
            }

            $outAbs = $realDest . '/' . $safeName;
            if (file_exists($outAbs)) {
                $stem = pathinfo($safeName, PATHINFO_FILENAME);
                $c = 1;
                while (file_exists($realDest . '/' . $stem . '_' . $c . '.' . $ext)) {
                    $c++;
                }
                $outAbs = $realDest . '/' . $stem . '_' . $c . '.' . $ext;
            }

            if (is_link($outAbs)) {
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'symlink_target_blocked'];
                continue;
            }

            $fp = @fopen($outAbs, 'wb');
            if (!$fp) {
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'write_open_failed'];
                continue;
            }

            $writtenBytes = 0;
            $sizeOverflow = false;
            $quotaOverflow = false;
            $fileByteCap = self::MAX_SINGLE_FILE_BYTES;
            if ($quotaRemainingBytes !== null) {
                $left = max(0, $quotaRemainingBytes - $totalBytes);
                if ($left <= 0) {
                    fclose($fp);
                    @unlink($outAbs);
                    $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'quota_exceeded'];
                    continue;
                }
                $fileByteCap = min($fileByteCap, $left);
            }
            $ch = curl_init($dlUrl);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
            if (defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }
            if (!empty($val['curl_resolve'])) {
                curl_setopt($ch, CURLOPT_RESOLVE, [$val['curl_resolve']]);
            }
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($chRef, $chunk) use ($fp, &$writtenBytes, &$sizeOverflow, &$quotaOverflow, $fileByteCap, $quotaRemainingBytes, $totalBytes) {
                $len = strlen($chunk);
                if (($writtenBytes + $len) > $fileByteCap) {
                    if ($quotaRemainingBytes !== null && ($totalBytes + $writtenBytes + $len) > $quotaRemainingBytes) {
                        $quotaOverflow = true;
                    } else {
                        $sizeOverflow = true;
                    }
                    return 0;
                }
                $w = fwrite($fp, $chunk);
                if ($w === false || $w !== $len) {
                    return 0;
                }
                $writtenBytes += $w;
                return $w;
            });
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);

            $sz = is_file($outAbs) ? (int)@filesize($outAbs) : 0;
            if ($quotaOverflow || $sizeOverflow || $code < 200 || $code >= 300 || $sz <= 0 || $sz > $fileByteCap) {
                @unlink($outAbs);
                $reason = $quotaOverflow ? 'quota_exceeded' : ($sizeOverflow ? 'file_too_large' : ('download_failed_http_' . $code));
                $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => $reason];
                continue;
            }
            if ($ext === 'svg') {
                if (!\Atelier\Kernel\Security\SecurityManager::sanitizeSvgContent($outAbs)) {
                    @unlink($outAbs);
                    $skipped[] = ['id' => (string)($item['id'] ?? ''), 'reason' => 'svg_sanitization_failed'];
                    continue;
                }
                $sz = (int)@filesize($outAbs);
            }

            if (!empty($item['createTime'])) {
                $ts = @strtotime((string)$item['createTime']);
                if ($ts !== false && $ts > 0) {
                    @touch($outAbs, (int)$ts);
                }
            }

            $totalBytes += $sz;
            $imported[] = PathValidator::getRelativePath($outAbs, $realMedia);
            FileIndexManager::upsertFile($projectRoot, $realMedia, $outAbs, $mediaTypes);
        }

        CacheManager::invalidateDirCache($realDest, $realMedia, '.thumbnails');
        AuditLogger::log($projectRoot, 'gphotos_picker_import', $targetRel !== '' ? $targetRel : '/', 'ok', [
            'imported_count' => count($imported),
            'skipped_count'  => count($skipped),
            'total_bytes'    => $totalBytes
        ]);

        if ($progressCb !== null) {
            $progressCb(100);
        }

        return [
            'success'        => true,
            'status'         => 200,
            'target_dir'     => $targetRel,
            'imported_count' => count($imported),
            'skipped_count'  => count($skipped),
            'total_bytes'    => $totalBytes,
            'imported'       => $imported,
            'skipped'        => $skipped
        ];
    }

    private static function sanitizeDownloadFilename(string $rawName, string $mimeType, string $fallbackId): string {
        $base = basename(str_replace('\\', '/', trim($rawName)));
        $base = (string)preg_replace('/[^a-zA-Z0-9._\-\s]/', '_', $base);
        $base = ltrim(trim($base), '.');
        if ($base === '' || strpos($base, '.') === false) {
            $extMap = [
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
                'image/webp'      => 'webp',
                'image/gif'       => 'gif',
                'image/heic'      => 'heic',
                'video/mp4'       => 'mp4',
                'video/quicktime' => 'mov',
                'video/webm'      => 'webm'
            ];
            $ext = $extMap[strtolower(trim($mimeType))] ?? 'jpg';
            $stem = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $fallbackId) ?: 'gphoto';
            return substr((string)$stem, 0, 64) . '.' . $ext;
        }
        return substr($base, 0, 120);
    }
}
