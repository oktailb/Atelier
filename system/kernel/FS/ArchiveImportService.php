<?php
/**
 * Atelier by GallusTech - Native Cloud Archive Importer (Phase B, Lot B.4)
 * Offline, zero-dependency importer for user data exports:
 *   - Google Takeout (Google Photos + *.json / *.supplemental-metadata.json sidecars)
 *   - Meta Data Export (Facebook / Instagram posts JSON + media/)
 *   - Apple Data & Privacy (iCloud Photos + Photo Details.csv)
 *   - Generic ZIP media archives
 *
 * Security invariants:
 *   - Strict Zip-Slip, symlink, hidden file, forbidden extension & double-extension blocking
 *   - SVG sanitization via SecurityManager::sanitizeSvgContent()
 *   - E2EE Zero-Knowledge guard: blocks server-side plaintext writes into `users/` when E2EE is active
 *   - Optional SHA-256 deduplication & total byte/file caps
 */

namespace Atelier\Kernel\FS;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\ShareManager;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Media\FormatRegistry;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\PathValidator;
use Atelier\Kernel\Security\SecurityManager;

class ArchiveImportService {

    public const FORMAT_GOOGLE_TAKEOUT = 'google_takeout';
    public const FORMAT_META           = 'meta';
    public const FORMAT_APPLE          = 'apple';
    public const FORMAT_GENERIC        = 'generic';

    private const MAX_SIDECAR_BYTES = 5242880; // 5 MiB max per metadata JSON/CSV file
    private const DEFAULT_MAX_FILES = 5000;
    private const DEFAULT_MAX_BYTES = 2147483648; // 2 GiB

    /**
     * Auto-detects the export archive format from its normalized entry names (unit-testable).
     *
     * @param string[] $entryNames
     */
    public static function detectArchiveFormat(array $entryNames): string {
        $takeoutScore = 0;
        $metaScore = 0;
        $appleScore = 0;

        foreach ($entryNames as $raw) {
            $p = ltrim(str_replace('\\', '/', (string)$raw), '/');
            $low = strtolower($p);
            if ($low === '') continue;

            if (strpos($low, 'takeout/') === 0 || strpos($low, 'google photos/') !== false || strpos($low, '.supplemental-metadata.json') !== false) {
                $takeoutScore += 2;
            } elseif (preg_match('#\.(jpe?g|png|heic|webp|mp4|mov|gif)\.json$#i', $low)) {
                $takeoutScore += 1;
            }

            if (
                strpos($low, 'your_instagram_activity/') !== false
                || strpos($low, 'your_facebook_activity/') !== false
                || strpos($low, 'media/posts/') !== false
                || preg_match('#(?:^|/)(?:posts_1|your_posts_\d+)\.json$#i', $low)
                || strpos($low, 'photos_and_videos/') !== false
            ) {
                $metaScore += 2;
            }

            if (
                strpos($low, 'icloud photos/') !== false
                || strpos($low, 'photo details.csv') !== false
                || strpos($low, 'apple media services/') !== false
            ) {
                $appleScore += 2;
            }
        }

        if ($takeoutScore > 0 && $takeoutScore >= $metaScore && $takeoutScore >= $appleScore) {
            return self::FORMAT_GOOGLE_TAKEOUT;
        }
        if ($metaScore > 0 && $metaScore >= $appleScore) {
            return self::FORMAT_META;
        }
        if ($appleScore > 0) {
            return self::FORMAT_APPLE;
        }
        return self::FORMAT_GENERIC;
    }

    /**
     * Parses a Google Takeout photo/video JSON sidecar (unit-testable).
     *
     * @return array{title: string, timestamp: int, description: string, lat: ?float, lng: ?float}|null
     */
    public static function parseGoogleTakeoutSidecar(string $json): ?array {
        $data = @json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $ts = 0;
        if (!empty($data['photoTakenTime']['timestamp'])) {
            $ts = (int)$data['photoTakenTime']['timestamp'];
        } elseif (!empty($data['creationTime']['timestamp'])) {
            $ts = (int)$data['creationTime']['timestamp'];
        }

        $lat = null;
        $lng = null;
        $geo = is_array($data['geoDataExif'] ?? null) ? $data['geoDataExif'] : (is_array($data['geoData'] ?? null) ? $data['geoData'] : null);
        if (is_array($geo)) {
            $gLat = isset($geo['latitude']) ? (float)$geo['latitude'] : 0.0;
            $gLng = isset($geo['longitude']) ? (float)$geo['longitude'] : 0.0;
            if (abs($gLat) > 0.00001 || abs($gLng) > 0.00001) {
                $lat = $gLat;
                $lng = $gLng;
            }
        }

        $desc = trim((string)($data['description'] ?? ''));
        $title = trim((string)($data['title'] ?? ''));

        if ($title === '' && $ts === 0 && $desc === '' && $lat === null) {
            return null;
        }

        return [
            'title'       => $title,
            'timestamp'   => $ts > 0 ? $ts : 0,
            'description' => $desc,
            'lat'         => $lat,
            'lng'         => $lng
        ];
    }

    /**
     * Decodes Meta's infamous UTF-8-encoded-as-Latin1 JSON strings (e.g. `\u00c3\u00a9` -> `é`).
     */
    public static function fixMetaMojibake(string $str): string {
        if ($str === '') return '';
        // Meta exports encode raw UTF-8 bytes as Latin-1 code points in JSON escapes
        if (preg_match('/[\xC2-\xF4][\x80-\xBF]/', $str)) {
            return $str;
        }
        if (function_exists('mb_convert_encoding') && preg_match('/[\x{00C0}-\x{00FF}][\x{0080}-\x{00BF}]/u', $str)) {
            $bytes = @mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8');
            if (is_string($bytes) && function_exists('mb_check_encoding') && mb_check_encoding($bytes, 'UTF-8')) {
                return $bytes;
            }
        }
        return $str;
    }

    /**
     * Parses Meta (Facebook/Instagram) posts JSON to extract per-media timestamp & caption (unit-testable).
     *
     * @return array<string, array{timestamp: int, description: string, lat: ?float, lng: ?float}>
     */
    public static function parseMetaPostsJson(string $json): array {
        $data = @json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        // Normalize top-level list vs wrapped object (`{"ig_posts": [...]}` or `{"posts_v2": [...]}`)
        $records = [];
        if (isset($data[0]) && is_array($data[0])) {
            $records = $data;
        } else {
            foreach ($data as $val) {
                if (is_array($val) && isset($val[0]) && is_array($val[0])) {
                    $records = array_merge($records, $val);
                }
            }
        }

        $map = [];
        foreach ($records as $post) {
            if (!is_array($post)) continue;
            $postTs = (int)($post['timestamp'] ?? $post['creation_timestamp'] ?? 0);
            $postCaption = self::fixMetaMojibake(trim((string)($post['title'] ?? '')));
            if ($postCaption === '' && !empty($post['data'][0]['post'])) {
                $postCaption = self::fixMetaMojibake(trim((string)$post['data'][0]['post']));
            }

            // Instagram format: `media: [ { uri, creation_timestamp, title } ]`
            if (!empty($post['media']) && is_array($post['media'])) {
                foreach ($post['media'] as $m) {
                    if (!is_array($m) || empty($m['uri'])) continue;
                    $uri = ltrim(str_replace('\\', '/', (string)$m['uri']), '/');
                    $mTs = (int)($m['creation_timestamp'] ?? $postTs);
                    $mCap = self::fixMetaMojibake(trim((string)($m['title'] ?? $postCaption)));
                    $map[strtolower($uri)] = [
                        'timestamp'   => $mTs > 0 ? $mTs : 0,
                        'description' => $mCap,
                        'lat'         => null,
                        'lng'         => null
                    ];
                }
            }

            // Facebook format: `attachments: [ { data: [ { media: { uri, creation_timestamp, description } } ] } ]`
            if (!empty($post['attachments']) && is_array($post['attachments'])) {
                foreach ($post['attachments'] as $att) {
                    if (!is_array($att) || empty($att['data']) || !is_array($att['data'])) continue;
                    foreach ($att['data'] as $attItem) {
                        $m = is_array($attItem['media'] ?? null) ? $attItem['media'] : null;
                        if (!$m || empty($m['uri'])) continue;
                        $uri = ltrim(str_replace('\\', '/', (string)$m['uri']), '/');
                        $mTs = (int)($m['creation_timestamp'] ?? $postTs);
                        $mCap = self::fixMetaMojibake(trim((string)($m['description'] ?? $m['title'] ?? $postCaption)));
                        $lat = null;
                        $lng = null;
                        $geo = $m['media_metadata']['photo_metadata']['exif_data'][0] ?? null;
                        if (is_array($geo) && isset($geo['latitude'], $geo['longitude'])) {
                            $lat = (float)$geo['latitude'];
                            $lng = (float)$geo['longitude'];
                        }
                        $map[strtolower($uri)] = [
                            'timestamp'   => $mTs > 0 ? $mTs : 0,
                            'description' => $mCap,
                            'lat'         => $lat,
                            'lng'         => $lng
                        ];
                    }
                }
            }
        }
        return $map;
    }

    /**
     * Parses Apple Data & Privacy `Photo Details.csv` into a metadata map keyed by lowercase filename.
     *
     * @return array<string, array{timestamp: int, description: string, lat: ?float, lng: ?float}>
     */
    public static function parseApplePhotoDetailsCsv(string $csv): array {
        $lines = preg_split('/\r\n|\r|\n/', trim($csv));
        if (!is_array($lines) || count($lines) < 2) {
            return [];
        }
        $headers = array_map(static fn($h) => strtolower(trim((string)$h)), str_getcsv((string)$lines[0], ',', '"', '\\'));
        $idxName = array_search('imgname', $headers, true);
        if ($idxName === false) $idxName = array_search('filename', $headers, true);
        if ($idxName === false) $idxName = array_search('name', $headers, true);
        if ($idxName === false) return [];

        $idxDate = array_search('originalcreationdate', $headers, true);
        if ($idxDate === false) $idxDate = array_search('creationdate', $headers, true);
        $idxDesc = array_search('caption', $headers, true);
        if ($idxDesc === false) $idxDesc = array_search('description', $headers, true);

        $map = [];
        $count = count($lines);
        for ($i = 1; $i < $count; $i++) {
            $row = str_getcsv((string)$lines[$i], ',', '"', '\\');
            $fn = isset($row[$idxName]) ? trim((string)$row[$idxName]) : '';
            if ($fn === '') continue;
            $ts = 0;
            if ($idxDate !== false && !empty($row[$idxDate])) {
                $parsed = @strtotime((string)$row[$idxDate]);
                if ($parsed !== false && $parsed > 0) {
                    $ts = (int)$parsed;
                }
            }
            $desc = ($idxDesc !== false && isset($row[$idxDesc])) ? trim((string)$row[$idxDesc]) : '';
            $map[strtolower($fn)] = [
                'timestamp'   => $ts,
                'description' => $desc,
                'lat'         => null,
                'lng'         => null
            ];
        }
        return $map;
    }

    /**
     * Validates a cloud-importer destination directory (`target_dir`) against:
     *   - Control characters, drive letters, `..`, dot-directories (`.private`, `.password`, `.templates`, `.thumbnails`), `__MACOSX`
     *   - Symlinks along the existing path prefix
     *   - `DotfileManager::isDirAccessible()` on the nearest existing ancestor (and `private/` naming rule)
     *   - Headless worker isolation when `$actorUserId` is supplied without an HTTP session
     *
     * @return array{ok: bool, status: int, error: string, target_rel?: string, sandbox?: string, dest_abs?: string}
     */
    public static function validateImportTargetDir(
        string $projectRoot,
        string $mediaDir,
        string $targetRelDir,
        bool $enforceAcl = true,
        bool $actorIsAdmin = false,
        ?int $actorUserId = null
    ): array {
        $targetRel = trim(str_replace('\\', '/', $targetRelDir), '/');
        if ($targetRel !== '') {
            if (preg_match('/[\x00-\x1f\x7f]/', $targetRel) || preg_match('/^[a-zA-Z]:/', $targetRel)) {
                return ['ok' => false, 'status' => 400, 'error' => 'Invalid target directory.'];
            }
            foreach (explode('/', $targetRel) as $seg) {
                if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.' || strcasecmp($seg, '__MACOSX') === 0) {
                    return ['ok' => false, 'status' => 400, 'error' => 'Invalid target directory: hidden dot-directories and traversal segments are forbidden.'];
                }
            }
        }

        $vt = PathValidator::resolveVirtualTarget($targetRel, $mediaDir);
        if ($vt === null) {
            return ['ok' => false, 'status' => 403, 'error' => 'Target directory escapes media root.'];
        }
        $realSandbox = rtrim(str_replace('\\', '/', (string)$vt['sandbox']), '/');
        $destAbs = rtrim(str_replace('\\', '/', (string)$vt['abs']), '/');
        $isUsersNs = ($targetRel === 'users' || stripos($targetRel, 'users/') === 0);

        // Walk existing prefix from sandbox root to detect symlinks & find nearest existing ancestor
        $subRel = ($destAbs === $realSandbox) ? '' : ltrim(substr($destAbs, strlen($realSandbox)), '/');
        $cur = $realSandbox;
        $nearestExisting = $realSandbox;
        $existingChain = [$realSandbox];
        $nonExistingSegs = [];

        if ($subRel !== '') {
            foreach (explode('/', $subRel) as $seg) {
                if ($seg === '') continue;
                $cur .= '/' . $seg;
                if (is_link($cur)) {
                    return ['ok' => false, 'status' => 403, 'error' => 'Target directory cannot traverse a symbolic link.'];
                }
                if (file_exists($cur)) {
                    if (!is_dir($cur)) {
                        return ['ok' => false, 'status' => 400, 'error' => 'Target path conflicts with an existing file.'];
                    }
                    $realCur = realpath($cur);
                    if (!$realCur) {
                        return ['ok' => false, 'status' => 403, 'error' => 'Target directory escapes media root.'];
                    }
                    $realCurNorm = rtrim(str_replace('\\', '/', $realCur), '/');
                    if ($realCurNorm !== $realSandbox && strpos($realCurNorm, $realSandbox . '/') !== 0) {
                        return ['ok' => false, 'status' => 403, 'error' => 'Target directory escapes media root.'];
                    }
                    $nearestExisting = $realCurNorm;
                    $existingChain[] = $realCurNorm;
                } else {
                    $nonExistingSegs[] = $seg;
                }
            }
        }

        if ($enforceAcl && !$actorIsAdmin) {
            if ($actorUserId === null) {
                // Interactive HTTP / direct-call mode: evaluate live DotfileManager + ShareManager ACLs
                if (!AuthManager::isAdminLoggedIn()) {
                    if (!DotfileManager::isDirAccessible($nearestExisting, $mediaDir)) {
                        return ['ok' => false, 'status' => 403, 'error' => 'Access denied: target folder is private or password-protected.'];
                    }
                    if ($isUsersNs && !ShareManager::canWritePath($targetRel, $mediaDir)) {
                        return ['ok' => false, 'status' => 403, 'error' => 'Access denied on user space target directory.'];
                    }
                    foreach ($nonExistingSegs as $nSeg) {
                        if (strcasecmp($nSeg, 'private') === 0 && !ShareManager::canWritePath($targetRel, $mediaDir)) {
                            return ['ok' => false, 'status' => 403, 'error' => 'Access denied: cannot import into a restricted private folder.'];
                        }
                    }
                }
            } else {
                // Headless background worker mode (no HTTP session): verify home ownership or unlocked public space
                if ($isUsersNs) {
                    $ownerUser = UserManager::findById($projectRoot, $actorUserId);
                    $homeRel = (is_array($ownerUser) && !empty($ownerUser['home_dir']))
                        ? ShareManager::normalizeRelPath((string)$ownerUser['home_dir'])
                        : '';
                    if ($homeRel === '' || !ShareManager::isPathWithin($targetRel, $homeRel)) {
                        return ['ok' => false, 'status' => 403, 'error' => 'Access denied on user space target directory.'];
                    }
                } else {
                    foreach ($existingChain as $stepDir) {
                        if (file_exists($stepDir . '/.private')
                            || file_exists($stepDir . '/.password')
                            || ($stepDir !== $realSandbox && strcasecmp(basename($stepDir), 'private') === 0)) {
                            return ['ok' => false, 'status' => 403, 'error' => 'Access denied: target folder is private or password-protected.'];
                        }
                    }
                    foreach ($nonExistingSegs as $nSeg) {
                        if (strcasecmp($nSeg, 'private') === 0) {
                            return ['ok' => false, 'status' => 403, 'error' => 'Access denied: cannot import into a restricted private folder.'];
                        }
                    }
                }
            }
        }

        return [
            'ok'         => true,
            'status'     => 200,
            'error'      => '',
            'target_rel' => $targetRel,
            'sandbox'    => $realSandbox,
            'dest_abs'   => $destAbs
        ];
    }

    /**
     * Imports a cloud export ZIP archive located inside the VFS into `$targetRelDir`.
     *
     * @param callable|null $progressCb Optional callback `function(int $percent): void`
     */
    public static function importArchive(
        string $projectRoot,
        string $mediaDir,
        string $archiveAbsPath,
        string $targetRelDir,
        array $options = [],
        ?callable $progressCb = null
    ): array {
        if (!class_exists('\ZipArchive')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP ZipArchive extension is not available.'];
        }
        if (!is_file($archiveAbsPath)) {
            return ['success' => false, 'status' => 404, 'error' => 'Source archive file not found.'];
        }

        $enforceAcl = !array_key_exists('enforce_acl', $options) || !empty($options['enforce_acl']);
        $actorIsAdmin = array_key_exists('actor_is_admin', $options)
            ? !empty($options['actor_is_admin'])
            : AuthManager::isAdminLoggedIn();
        $actorUserId = (isset($options['actor_user_id']) && $options['actor_user_id'] !== null && (int)$options['actor_user_id'] > 0)
            ? (int)$options['actor_user_id']
            : null;

        $targetRel = trim(str_replace('\\', '/', $targetRelDir), '/');
        if ($targetRel !== '' && (strpos($targetRel, '..') !== false || strpos($targetRel, "\0") !== false)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid target directory.'];
        }

        // Phase J Zero-Knowledge E2EE guard: never write plaintext server-side into `users/` when E2EE is active
        $isUsersTarget = ($targetRel === 'users' || stripos($targetRel, 'users/') === 0);
        if ($isUsersTarget) {
            $cryptoPolicy = CryptoPolicyService::getPolicy($projectRoot);
            if (($cryptoPolicy['user_storage_mode'] ?? '') === CryptoPolicyService::MODE_E2EE_ENCRYPTED) {
                return [
                    'success' => false,
                    'status'  => 403,
                    'code'    => 'e2ee_server_import_blocked',
                    'error'   => 'Server-side archive import into encrypted user spaces is blocked while E2EE mode is active. Import into a public/common folder or upload encrypted client-side.'
                ];
            }
        }

        $realMedia = realpath($mediaDir);
        if (!$realMedia) {
            return ['success' => false, 'status' => 500, 'error' => 'Media root directory not found.'];
        }
        $realMedia = rtrim(str_replace('\\', '/', $realMedia), '/');

        // SEC-2026-H08: Reject dot-directories (.templates/.private/.password) and enforce DotfileManager ACLs BEFORE mkdir()
        $targetCheck = self::validateImportTargetDir($projectRoot, $mediaDir, $targetRel, $enforceAcl, $actorIsAdmin, $actorUserId);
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

        // Resolve actor home abs path for headless worker ACL filtering
        $ownerHomeAbs = '';
        if ($actorUserId !== null && !$actorIsAdmin) {
            $ownerUser = UserManager::findById($projectRoot, $actorUserId);
            if (is_array($ownerUser) && !empty($ownerUser['home_dir'])) {
                $hVt = PathValidator::resolveVirtualTarget((string)$ownerUser['home_dir'], $mediaDir);
                if ($hVt !== null) {
                    $ownerHomeAbs = rtrim(str_replace('\\', '/', (string)$hVt['abs']), '/');
                }
            }
        }

        // SEC-2026-M07: Enforce target home owner / actor disk quota on archive imports (never bypassed by non-admins)
        $quotaRemainingBytes = null;
        if (!$actorIsAdmin) {
            $quotaOwner = null;
            if (preg_match('#^users/([^/]+)(?:/|$)#i', $targetRel, $qm)) {
                $quotaOwner = UserManager::findByUsername($projectRoot, $qm[1]);
            }
            if (!$quotaOwner && $actorUserId !== null) {
                $quotaOwner = UserManager::findById($projectRoot, $actorUserId);
            }
            if (!$quotaOwner) {
                $curUser = AuthManager::getCurrentUser();
                if ($curUser) {
                    $quotaOwner = !empty($curUser['id']) ? (UserManager::findById($projectRoot, (int)$curUser['id']) ?: $curUser) : $curUser;
                }
            }
            if (is_array($quotaOwner)) {
                $quota = UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $quotaOwner);
                if (!empty($quota['is_limited'])) {
                    $quotaRemainingBytes = max(0, (int)$quota['quota_bytes'] - (int)$quota['used_bytes']);
                    if ($quotaRemainingBytes <= 0) {
                        return ['success' => false, 'status' => 413, 'error' => 'Disk quota exceeded.'];
                    }
                }
            }
        }

        $zip = new \ZipArchive();
        if ($zip->open($archiveAbsPath) !== true) {
            return ['success' => false, 'status' => 400, 'error' => 'Failed to open ZIP archive (corrupted or unsupported).'];
        }

        $deduplicate = !array_key_exists('deduplicate', $options) || !empty($options['deduplicate']);
        $maxFiles = max(1, min(20000, (int)($options['max_files'] ?? self::DEFAULT_MAX_FILES)));
        $maxBytes = max(1048576, min(10737418240, (int)($options['max_bytes'] ?? self::DEFAULT_MAX_BYTES)));
        if ($quotaRemainingBytes !== null) {
            $maxBytes = min($maxBytes, $quotaRemainingBytes);
        }
        $mediaTypes = is_array($options['media_types'] ?? null) ? $options['media_types'] : [];
        $reqFormat = strtolower(trim((string)($options['format'] ?? 'auto')));

        $num = $zip->numFiles;
        $entryNames = [];
        for ($i = 0; $i < $num; $i++) {
            $n = $zip->getNameIndex($i);
            if (is_string($n)) $entryNames[] = $n;
        }

        $detectedFormat = in_array($reqFormat, [self::FORMAT_GOOGLE_TAKEOUT, self::FORMAT_META, self::FORMAT_APPLE, self::FORMAT_GENERIC], true)
            ? $reqFormat
            : self::detectArchiveFormat($entryNames);

        // Pass 1: Collect sidecar metadata from JSON / CSV entries (aggregate cap 50 MiB — AUD-2026-28)
        $takeoutSidecars = []; // keyed by lowercase dir + '/' + title
        $metaMap = [];         // keyed by lowercase relative uri
        $appleMap = [];        // keyed by lowercase filename
        $sidecarTotalBytes = 0;
        $maxSidecarTotalBytes = 50 * 1024 * 1024;

        for ($i = 0; $i < $num; $i++) {
            if ($sidecarTotalBytes >= $maxSidecarTotalBytes) break;
            $stat = $zip->statIndex($i);
            if (!is_array($stat) || empty($stat['name'])) continue;
            $rawName = ltrim(str_replace('\\', '/', (string)$stat['name']), '/');
            $declaredSize = (int)($stat['size'] ?? 0);
            if (substr($rawName, -1) === '/' || $declaredSize <= 0 || $declaredSize > self::MAX_SIDECAR_BYTES) continue;
            $remainingBudget = $maxSidecarTotalBytes - $sidecarTotalBytes;
            if ($remainingBudget <= 0 || $declaredSize > $remainingBudget) continue;
            $entryCap = min(self::MAX_SIDECAR_BYTES, $remainingBudget);
            $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));

            if ($detectedFormat === self::FORMAT_GOOGLE_TAKEOUT && $ext === 'json') {
                // SEC-2026-M07: Read sidecar via bounded getStream() (never unbounded getFromIndex() against Zip-Bombs)
                $rawJson = self::readBoundedZipEntry($zip, (string)$stat['name'], $entryCap);
                if (!is_string($rawJson)) continue;
                $sidecarTotalBytes += strlen($rawJson);
                if ($sidecarTotalBytes > $maxSidecarTotalBytes) break;
                $parsed = self::parseGoogleTakeoutSidecar($rawJson);
                if (!$parsed) continue;
                $dirKey = strtolower(trim(dirname($rawName), './'));
                if ($parsed['title'] !== '') {
                    $takeoutSidecars[$dirKey . '/' . strtolower($parsed['title'])] = $parsed;
                }
                // Also index by stripping `.supplemental-metadata.json` / `.json` from sidecar filename
                $base = basename($rawName);
                $stripped = preg_replace('/(?:\.supplemental-met[a-z\-]*)?\.json$/i', '', $base);
                if (is_string($stripped) && $stripped !== '') {
                    $takeoutSidecars[$dirKey . '/' . strtolower($stripped)] = $parsed;
                }
            } elseif ($detectedFormat === self::FORMAT_META && $ext === 'json') {
                $rawJson = self::readBoundedZipEntry($zip, (string)$stat['name'], $entryCap);
                if (is_string($rawJson)) {
                    $sidecarTotalBytes += strlen($rawJson);
                    if ($sidecarTotalBytes > $maxSidecarTotalBytes) break;
                    $metaMap = array_merge($metaMap, self::parseMetaPostsJson($rawJson));
                }
            } elseif ($detectedFormat === self::FORMAT_APPLE && $ext === 'csv') {
                $rawCsv = self::readBoundedZipEntry($zip, (string)$stat['name'], $entryCap);
                if (is_string($rawCsv)) {
                    $sidecarTotalBytes += strlen($rawCsv);
                    if ($sidecarTotalBytes > $maxSidecarTotalBytes) break;
                    $appleMap = array_merge($appleMap, self::parseApplePhotoDetailsCsv($rawCsv));
                }
            }
        }

        // Pre-hash existing accessible files in target directory for deduplication
        // SEC-2026-H08: Strictly exclude .private/.password/private/dot-dirs to prevent SHA-256 existence oracle!
        $seenHashes = [];
        if ($deduplicate) {
            $seenHashes = self::collectExistingHashes($realDest, $mediaDir, $enforceAcl, $actorIsAdmin, $actorUserId, $ownerHomeAbs);
        }

        $imported = [];
        $duplicates = 0;
        $skipped = [];
        $metadataRestored = 0;
        $totalBytes = 0;
        $commentsByDir = []; // absDir => [filename => commentText]

        try {
            for ($i = 0; $i < $num; $i++) {
                if ($progressCb !== null && $num > 0 && ($i % 25 === 0)) {
                    $progressCb(min(95, 10 + (int)round(($i / $num) * 85)));
                }

                $stat = $zip->statIndex($i);
                if (!is_array($stat) || empty($stat['name'])) continue;

                $rawName = str_replace('\\', '/', (string)$stat['name']);
                $normName = ltrim($rawName, '/');
                $normName = (string)preg_replace('#^\./+#', '', $normName);
                if ($normName === '' || substr($normName, -1) === '/') continue;

                // Reject control chars, drive letters, traversal, dotfiles & __MACOSX
                if (preg_match('/[\x00-\x1f\x7f]/', $normName) || preg_match('/^[a-zA-Z]:/', $normName)) {
                    $skipped[] = ['entry' => $normName, 'reason' => 'unsafe_path'];
                    continue;
                }
                $segments = explode('/', $normName);
                $badSeg = false;
                foreach ($segments as $seg) {
                    if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.' || $seg === '__MACOSX') {
                        $badSeg = true;
                        break;
                    }
                }
                if ($badSeg) {
                    $skipped[] = ['entry' => $normName, 'reason' => 'hidden_or_traversal'];
                    continue;
                }

                // Reject POSIX symlinks inside ZIP
                $opsys = 0;
                $attr = 0;
                if (method_exists($zip, 'getExternalAttributesIndex') && $zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                    if ((($attr >> 16) & 0xF000) === 0xA000) {
                        $skipped[] = ['entry' => $normName, 'reason' => 'symlink_blocked'];
                        continue;
                    }
                }

                $baseName = basename($normName);
                $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));

                // Skip cloud-export metadata sidecars & HTML indexes (already parsed above)
                if ($detectedFormat === self::FORMAT_GOOGLE_TAKEOUT && in_array($ext, ['json', 'html', 'htm'], true)) {
                    continue;
                }
                if ($detectedFormat === self::FORMAT_META && in_array($ext, ['json', 'html', 'htm', 'css', 'js'], true)) {
                    continue;
                }
                if ($detectedFormat === self::FORMAT_APPLE && $ext === 'csv' && stripos($baseName, 'details') !== false) {
                    continue;
                }

                if (!FormatRegistry::isAllowedWriteFilename($projectRoot, $baseName, $mediaTypes)) {
                    $skipped[] = ['entry' => $normName, 'reason' => 'forbidden_extension'];
                    continue;
                }

                if (count($imported) >= $maxFiles) {
                    $skipped[] = ['entry' => $normName, 'reason' => 'max_files_limit'];
                    continue;
                }

                // Compute clean target relative path inside `$realDest`
                $outRel = self::mapOutputRelativePath($detectedFormat, $normName);
                if ($outRel === '') {
                    $skipped[] = ['entry' => $normName, 'reason' => 'invalid_mapped_path'];
                    continue;
                }

                $inStream = $zip->getStream($stat['name']);
                if (!$inStream) {
                    $skipped[] = ['entry' => $normName, 'reason' => 'stream_read_failed'];
                    continue;
                }

                $tmpFile = tempnam(sys_get_temp_dir(), 'at_imp_');
                if (!$tmpFile) {
                    @fclose($inStream);
                    $skipped[] = ['entry' => $normName, 'reason' => 'tmp_create_failed'];
                    continue;
                }

                $entryBytes = 0;
                $limitExceeded = false;
                $hashCtx = hash_init('sha256');
                $tmpFp = @fopen($tmpFile, 'wb');
                if (!$tmpFp) {
                    @fclose($inStream);
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'tmp_open_failed'];
                    continue;
                }

                while (!feof($inStream)) {
                    $chunk = fread($inStream, 8192);
                    if ($chunk === false) break;
                    $len = strlen($chunk);
                    if ($len === 0) continue;
                    if (($totalBytes + $entryBytes + $len) > $maxBytes) {
                        $limitExceeded = true;
                        break;
                    }
                    fwrite($tmpFp, $chunk);
                    hash_update($hashCtx, $chunk);
                    $entryBytes += $len;
                }
                @fclose($inStream);
                @fclose($tmpFp);

                if ($limitExceeded) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'max_bytes_limit'];
                    continue;
                }

                $sha256 = hash_final($hashCtx);
                if ($deduplicate && isset($seenHashes[$sha256])) {
                    @unlink($tmpFile);
                    $duplicates++;
                    continue;
                }

                // SEC-2026-M08: Reject PHP/HTML/JS/executable/SVG-as-raster payloads detected via finfo magic bytes
                if (!FormatRegistry::validateFileMagicBytes($tmpFile, $ext, false)) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'invalid_magic_bytes'];
                    continue;
                }

                // Sanitize SVG in-place before moving to destination
                if ($ext === 'svg') {
                    if (!SecurityManager::sanitizeSvgContent($tmpFile)) {
                        @unlink($tmpFile);
                        $skipped[] = ['entry' => $normName, 'reason' => 'svg_sanitize_failed'];
                        continue;
                    }
                    clearstatcache(true, $tmpFile);
                    $entryBytes = (int)@filesize($tmpFile);
                }

                $outAbs = $realDest . '/' . $outRel;
                $outParent = dirname($outAbs);
                // SEC-2026-H08: Ensure ZIP entry subpaths cannot write into existing .private/.password/private/dot-dirs or symlinks
                $subDirRel = trim(str_replace('\\', '/', dirname($outRel)), '/.');
                if ($subDirRel !== '') {
                    $subBlocked = false;
                    $walkAbs = $realDest;
                    foreach (explode('/', $subDirRel) as $subSeg) {
                        if ($subSeg === '' || $subSeg === '.' || $subSeg === '..' || $subSeg[0] === '.') {
                            $subBlocked = true;
                            break;
                        }
                        $walkAbs .= '/' . $subSeg;
                        if (is_link($walkAbs)) {
                            $subBlocked = true;
                            break;
                        }
                        if ($enforceAcl && !$actorIsAdmin) {
                            if (is_dir($walkAbs)) {
                                $inOwnHome = ($ownerHomeAbs !== '' && ($walkAbs === $ownerHomeAbs || strpos($walkAbs, $ownerHomeAbs . '/') === 0));
                                $dirAllowed = ($actorUserId === null)
                                    ? DotfileManager::isDirAccessible($walkAbs, $mediaDir)
                                    : ($inOwnHome || (!file_exists($walkAbs . '/.private') && !file_exists($walkAbs . '/.password') && strcasecmp($subSeg, 'private') !== 0));
                                if (!$dirAllowed) {
                                    $subBlocked = true;
                                    break;
                                }
                            } elseif (strcasecmp($subSeg, 'private') === 0) {
                                $inOwnHome = ($ownerHomeAbs !== '' && ($walkAbs === $ownerHomeAbs || strpos($walkAbs, $ownerHomeAbs . '/') === 0));
                                if (!$inOwnHome && !($actorUserId === null && ShareManager::canWritePath($targetRel, $mediaDir))) {
                                    $subBlocked = true;
                                    break;
                                }
                            }
                        }
                    }
                    if ($subBlocked) {
                        @unlink($tmpFile);
                        $skipped[] = ['entry' => $normName, 'reason' => 'private_target_blocked'];
                        continue;
                    }
                }
                if (!is_dir($outParent) && !@mkdir($outParent, 0755, true)) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'mkdir_failed'];
                    continue;
                }
                $realParent = realpath($outParent);
                if (!$realParent) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'invalid_parent'];
                    continue;
                }
                $realParentNorm = rtrim(str_replace('\\', '/', $realParent), '/');
                if ($realParentNorm !== $realDest && strpos($realParentNorm, $realDest . '/') !== 0) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'zip_slip_blocked'];
                    continue;
                }

                // Avoid silently overwriting an existing non-duplicate file or symlink
                if (file_exists($outAbs) || is_link($outAbs)) {
                    $stem = pathinfo($baseName, PATHINFO_FILENAME);
                    $counter = 1;
                    while (file_exists($realParentNorm . '/' . $stem . '_' . $counter . '.' . $ext) || is_link($realParentNorm . '/' . $stem . '_' . $counter . '.' . $ext)) {
                        $counter++;
                    }
                    $outAbs = $realParentNorm . '/' . $stem . '_' . $counter . '.' . $ext;
                }
                if (is_link($outAbs)) {
                    @unlink($tmpFile);
                    $skipped[] = ['entry' => $normName, 'reason' => 'symlink_target_blocked'];
                    continue;
                }

                if (!@rename($tmpFile, $outAbs)) {
                    if (!@copy($tmpFile, $outAbs)) {
                        @unlink($tmpFile);
                        $skipped[] = ['entry' => $normName, 'reason' => 'write_failed'];
                        continue;
                    }
                    @unlink($tmpFile);
                }

                $seenHashes[$sha256] = true;
                $totalBytes += $entryBytes;

                // Resolve & apply restored metadata (timestamp, description, GPS)
                $meta = self::lookupEntryMetadata($detectedFormat, $normName, $takeoutSidecars, $metaMap, $appleMap);
                if (is_array($meta)) {
                    $applied = false;
                    if (!empty($meta['timestamp']) && (int)$meta['timestamp'] > 0) {
                        @touch($outAbs, (int)$meta['timestamp']);
                        $applied = true;
                    }
                    $commentParts = [];
                    if (!empty($meta['description'])) {
                        $commentParts[] = (string)$meta['description'];
                    }
                    if ($meta['lat'] !== null && $meta['lng'] !== null) {
                        $commentParts[] = sprintf('GPS: %.6f, %.6f', $meta['lat'], $meta['lng']);
                    }
                    if (!empty($commentParts)) {
                        $commentsByDir[$realParentNorm][basename($outAbs)] = implode("\n", $commentParts);
                        $applied = true;
                    }
                    if ($applied) {
                        $metadataRestored++;
                    }
                }

                $relImported = PathValidator::getRelativePath($outAbs, $realMedia);
                $imported[] = $relImported;
                FileIndexManager::upsertFile($projectRoot, $realMedia, $outAbs, $mediaTypes);
            }
        } finally {
            $zip->close();
        }

        // Persist restored descriptions/GPS into Atelier `.comments.json` per folder
        foreach ($commentsByDir as $dirPath => $entries) {
            $commentsFile = $dirPath . '/.comments.json';
            $existing = [];
            if (is_file($commentsFile)) {
                $dec = @json_decode((string)@file_get_contents($commentsFile), true);
                if (is_array($dec)) $existing = $dec;
            }
            $merged = array_merge($existing, $entries);
            @file_put_contents($commentsFile, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }

        CacheManager::invalidateDirCache($realDest, $realMedia, '.thumbnails');
        AuditLogger::log($projectRoot, 'cloud_archive_import', $targetRel !== '' ? $targetRel : '/', 'ok', [
            'format'            => $detectedFormat,
            'imported_count'    => count($imported),
            'duplicates'        => $duplicates,
            'skipped_count'     => count($skipped),
            'metadata_restored' => $metadataRestored,
            'total_bytes'       => $totalBytes
        ]);

        if ($progressCb !== null) {
            $progressCb(100);
        }

        return [
            'success'           => true,
            'status'            => 200,
            'format'            => $detectedFormat,
            'target_dir'        => $targetRel,
            'imported_count'    => count($imported),
            'duplicates'        => $duplicates,
            'skipped_count'     => count($skipped),
            'metadata_restored' => $metadataRestored,
            'total_bytes'       => $totalBytes,
            'imported'          => array_slice($imported, 0, 100),
            'skipped'           => array_slice($skipped, 0, 50)
        ];
    }

    private static function mapOutputRelativePath(string $format, string $normName): string {
        $mapped = $normName;
        if ($format === self::FORMAT_GOOGLE_TAKEOUT) {
            $mapped = (string)preg_replace('#^Takeout/Google Photos/#i', '', $mapped);
            $mapped = (string)preg_replace('#^Takeout/#i', '', $mapped);
        } elseif ($format === self::FORMAT_APPLE) {
            $mapped = (string)preg_replace('#^iCloud Photos/#i', '', $mapped);
        } elseif ($format === self::FORMAT_META) {
            $mapped = (string)preg_replace('#^(?:your_instagram_activity|your_facebook_activity)/#i', '', $mapped);
        }
        $mapped = trim(str_replace('\\', '/', $mapped), '/');
        if ($mapped === '' || strpos($mapped, '..') !== false) {
            return '';
        }
        return $mapped;
    }

    private static function lookupEntryMetadata(
        string $format,
        string $normName,
        array $takeoutSidecars,
        array $metaMap,
        array $appleMap
    ): ?array {
        if ($format === self::FORMAT_GOOGLE_TAKEOUT) {
            $dirKey = strtolower(trim(dirname($normName), './'));
            $baseKey = strtolower(basename($normName));
            if (isset($takeoutSidecars[$dirKey . '/' . $baseKey])) {
                return $takeoutSidecars[$dirKey . '/' . $baseKey];
            }
            // Google Takeout truncates long filenames at 46 chars for sidecars
            if (strlen($baseKey) > 46) {
                $trunc = substr($baseKey, 0, 46);
                if (isset($takeoutSidecars[$dirKey . '/' . $trunc])) {
                    return $takeoutSidecars[$dirKey . '/' . $trunc];
                }
            }
            return null;
        }
        if ($format === self::FORMAT_META) {
            $low = strtolower($normName);
            if (isset($metaMap[$low])) {
                return $metaMap[$low];
            }
            foreach ($metaMap as $uri => $meta) {
                if ($uri !== '' && substr($low, -strlen($uri)) === $uri) {
                    return $meta;
                }
            }
            return null;
        }
        if ($format === self::FORMAT_APPLE) {
            $baseKey = strtolower(basename($normName));
            return $appleMap[$baseKey] ?? null;
        }
        return null;
    }

    /**
     * Collects SHA-256 hashes of accessible existing files under $dirAbs for deduplication.
     * SEC-2026-H08: Prunes symlinks, hidden dot-directories (`.templates`, `.thumbnails`, `.private`, etc.),
     * and restricted `.private`/`.password`/`private/` subtrees so non-admins cannot use the `duplicates`
     * counter as a SHA-256 file existence oracle.
     *
     * @return array<string, bool>
     */
    private static function collectExistingHashes(
        string $dirAbs,
        string $mediaDir = '',
        bool $enforceAcl = true,
        bool $actorIsAdmin = false,
        ?int $actorUserId = null,
        string $ownerHomeAbs = ''
    ): array {
        $hashes = [];
        if (!is_dir($dirAbs)) return $hashes;
        try {
            $dirIter = new \RecursiveDirectoryIterator($dirAbs, \FilesystemIterator::SKIP_DOTS);
            $filter = new \RecursiveCallbackFilterIterator(
                $dirIter,
                static function (\SplFileInfo $current) use ($mediaDir, $enforceAcl, $actorIsAdmin, $actorUserId, $ownerHomeAbs): bool {
                    if ($current->isLink()) {
                        return false;
                    }
                    $bn = $current->getFilename();
                    if ($bn === '' || $bn[0] === '.') {
                        return false;
                    }
                    if ($current->isDir() && $enforceAcl && !$actorIsAdmin) {
                        $p = rtrim(str_replace('\\', '/', $current->getPathname()), '/');
                        if ($actorUserId === null && $mediaDir !== '') {
                            return DotfileManager::isDirAccessible($p, $mediaDir);
                        }
                        $inOwnHome = ($ownerHomeAbs !== '' && ($p === $ownerHomeAbs || strpos($p, $ownerHomeAbs . '/') === 0));
                        if (!$inOwnHome && (file_exists($p . '/.private') || file_exists($p . '/.password') || strcasecmp($bn, 'private') === 0 || strcasecmp($bn, 'users') === 0)) {
                            return false;
                        }
                    }
                    return true;
                }
            );
            $it = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY);
            $count = 0;
            foreach ($it as $fi) {
                if ($count >= 5000) break;
                if (!$fi->isFile() || $fi->isLink()) continue;
                $bn = $fi->getFilename();
                if ($bn === '' || $bn[0] === '.') continue;
                $h = @hash_file('sha256', $fi->getPathname());
                if (is_string($h)) {
                    $hashes[$h] = true;
                    $count++;
                }
            }
        } catch (\Throwable $e) {
            // Ignore unreadable subdirs during dedup scan
        }
        return $hashes;
    }

    /**
     * Streams a ZIP entry into memory with a strict decompressed-byte hard cap
     * (prevents Zip-Bomb OOM when uncompressed header `size` is spoofed — SEC-2026-M07).
     */
    public static function readBoundedZipEntry(\ZipArchive $zip, string $entryName, int $maxBytes): ?string {
        if ($maxBytes <= 0) {
            return null;
        }
        $stream = $zip->getStream($entryName);
        if (!$stream) {
            return null;
        }
        $buf = '';
        $total = 0;
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    return null;
                }
                $len = strlen($chunk);
                if ($len === 0) {
                    continue;
                }
                if (($total + $len) > $maxBytes) {
                    return null;
                }
                $buf .= $chunk;
                $total += $len;
            }
        } finally {
            @fclose($stream);
        }
        return $buf;
    }
}
