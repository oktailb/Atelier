<?php
/**
 * Atelier by GallusTech - Client Delivery Gallery & Proofing Engine (Phase D)
 * Powers streamlined `/s/<token>` client delivery portals for photographers, creatives & B2B studios:
 *   - 3 visual presentation layouts: `mosaic`, `polaroid`, `cinema`
 *   - Dynamic GD server-side watermarking (`diagonal`, `tiled`, `center`, `bottom_right`) with disk cache
 *   - Strict HD original protection (`allow_hd_download = 0` locks HD downloads & ZIPs until approved/paid)
 *   - Client proofing: favorites/selection, 1–5 star ratings, timestamped per-item comments & submission
 *   - Selective HD ZIP builder (favorites only or explicit selection) with download quota enforcement
 */

namespace Atelier\Kernel\Media;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\ShareManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\FS\ArchiveEngine;
use Atelier\Kernel\FS\DotfileManager;
use Atelier\Kernel\Security\PathValidator;

class DeliveryGalleryService {

    public const VALID_LAYOUTS = ['mosaic', 'polaroid', 'cinema'];
    public const VALID_WM_POSITIONS = ['diagonal', 'tiled', 'center', 'bottom_right'];
    private const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];
    private const VIDEO_EXTS = ['mp4', 'webm', 'mov', 'm4v'];

    /**
     * Looks up a share link by token and checks validity (not revoked, not expired).
     *
     * @return array{ok: bool, status: int, link?: array, error?: string}
     */
    public static function resolveLink(string $projectRoot, string $token): array {
        $cleanToken = preg_replace('/[^a-fA-F0-9]/', '', trim($token));
        if ($cleanToken === '' || strlen($cleanToken) < 12) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid share token.'];
        }
        $store = AtelierStore::forRoot($projectRoot);
        $link = $store->selectOne('share_links', ['token' => $cleanToken]);
        if (!$link || !empty($link['revoked_at'])) {
            return ['ok' => false, 'status' => 404, 'error' => 'Delivery gallery not found or revoked.'];
        }
        if (!empty($link['expires_at']) && (int)$link['expires_at'] < time()) {
            return ['ok' => false, 'status' => 410, 'error' => 'This delivery gallery link has expired.'];
        }
        // SEC-2026-H03: File-drop links are strictly blind upload-only and must never open as delivery galleries
        if (strtolower((string)($link['mode'] ?? '')) === 'drop') {
            return ['ok' => false, 'status' => 403, 'error' => 'File-drop links cannot be opened as delivery galleries.'];
        }
        return ['ok' => true, 'status' => 200, 'link' => $link];
    }

    /**
     * Checks whether the current session is allowed to view/interact with this link.
     */
    public static function isUnlockedForSession(array $link): bool {
        if (empty($link['password_hash'])) {
            return true;
        }
        if (AuthManager::isAdminLoggedIn()) {
            return true;
        }
        $curUser = AuthManager::getCurrentUser();
        if ($curUser && !empty($curUser['id']) && (int)$curUser['id'] === (int)($link['owner_user_id'] ?? -1)) {
            return true;
        }
        AuthManager::ensureSessionStarted();
        $unlocked = $_SESSION['atelier_unlocked_shares'] ?? [];
        $tok = (string)($link['token'] ?? '');
        return is_array($unlocked) && $tok !== '' && !empty($unlocked[$tok]);
    }

    /**
     * Checks whether a file on disk carries the 5-byte `ATE2\x01` Zero-Knowledge E2EE envelope magic.
     */
    public static function isFileAte2Encrypted(string $absPath): bool {
        if (!is_file($absPath) || !is_readable($absPath)) {
            return false;
        }
        $fh = @fopen($absPath, 'rb');
        if (!$fh) {
            return false;
        }
        $magic = @fread($fh, 5);
        @fclose($fh);
        return is_string($magic) && strlen($magic) === 5 && substr($magic, 0, 4) === 'ATE2' && ord($magic[4]) === 1;
    }

    /**
     * Classifies a file extension into a delivery UI category.
     */
    public static function classifyCategory(string $ext): string {
        $e = strtolower($ext);
        if (in_array($e, self::IMAGE_EXTS, true)) return 'image';
        if (in_array($e, self::VIDEO_EXTS, true)) return 'video';
        if (in_array($e, ['mp3', 'wav', 'flac', 'ogg', 'm4a', 'aac', 'opus'], true)) return 'audio';
        if ($e === 'pdf') return 'pdf';
        if (in_array($e, ['txt', 'md', 'markdown', 'json', 'csv', 'xml', 'log', 'yaml', 'yml', 'ini', 'toml'], true)) return 'text';
        return 'document';
    }

    /**
     * Safely resolves an item path inside a share link's target directory (or single file),
     * with strict anti-traversal confinement.
     *
     * @return array{abs: string, rel_item: string, ext: string}|null
     */
    public static function resolveItemInsideShare(string $mediaDir, array $link, string $itemRel): ?array {
        $targetRel = ShareManager::normalizeRelPath((string)($link['target_path'] ?? ''));
        if ($targetRel === '') return null;
        $isE2eeShare = !empty($link['e2ee_keyring']);

        $cleanItem = trim(str_replace('\\', '/', $itemRel), '/');
        if ($cleanItem === '' || strpos($cleanItem, '..') !== false || strpos($cleanItem, "\0") !== false) {
            return null;
        }
        foreach (explode('/', $cleanItem) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                return null;
            }
        }

        $rootAbs = PathValidator::sanitizeDirectory($targetRel, $mediaDir);
        if (!$rootAbs || !is_dir($rootAbs)) {
            // Support single-file share links as well
            $singleAbs = PathValidator::sanitizeFile($targetRel, $mediaDir);
            if (!$singleAbs || !is_file($singleAbs) || is_link($singleAbs)) {
                return null;
            }
            $realSingle = realpath($singleAbs);
            if (!$realSingle) return null;
            $realSingleNorm = str_replace('\\', '/', $realSingle);
            $bn = basename($realSingleNorm);
            if ($cleanItem !== $bn) {
                return null;
            }
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if ($ext === '' || ($ext === 'ate2' && !$isE2eeShare)
                || FormatRegistry::isForbiddenExtension($ext)
                || FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                return null;
            }
            return [
                'abs'      => $realSingleNorm,
                'rel_item' => $bn,
                'ext'      => $ext
            ];
        }
        $realRoot = realpath($rootAbs);
        if (!$realRoot) return null;
        $realRootNorm = rtrim(str_replace('\\', '/', $realRoot), '/');

        $candidate = $realRootNorm . '/' . $cleanItem;
        $realFile = realpath($candidate);
        if (!$realFile || !is_file($realFile) || is_link($candidate)) {
            return null;
        }
        $realFileNorm = str_replace('\\', '/', $realFile);
        if (strpos($realFileNorm, $realRootNorm . '/') !== 0) {
            return null;
        }

        $ext = strtolower(pathinfo($realFileNorm, PATHINFO_EXTENSION));
        if ($ext === '' || ($ext === 'ate2' && !$isE2eeShare)
            || FormatRegistry::isForbiddenExtension($ext)
            || FormatRegistry::hasForbiddenDoubleExtension(basename($realFileNorm))) {
            return null;
        }

        // SEC-2026-H09: Never expose files inside .private, .password, or implicit `private/` subfolders
        $dirCheck = rtrim(str_replace('\\', '/', dirname($realFileNorm)), '/');
        while (strlen($dirCheck) >= strlen($realRootNorm)) {
            $isShareRoot = (PHP_OS_FAMILY === 'Windows' || PHP_OS_FAMILY === 'Darwin')
                ? (strcasecmp($dirCheck, $realRootNorm) === 0)
                : ($dirCheck === $realRootNorm);
            if (!$isShareRoot && DotfileManager::isDirLocallyRestricted($dirCheck, $mediaDir)) {
                return null;
            }
            if ($isShareRoot) break;
            $parent = rtrim(str_replace('\\', '/', dirname($dirCheck)), '/');
            if ($parent === $dirCheck || $parent === '') break;
            $dirCheck = $parent;
        }

        return [
            'abs'      => $realFileNorm,
            'rel_item' => ltrim(substr($realFileNorm, strlen($realRootNorm)), '/'),
            'ext'      => $ext
        ];
    }

    /**
     * Lists all deliverable items inside the share link's folder (or single file), enriched with proofing state.
     * Supports both standard media/document galleries and Zero-Knowledge E2EE (`ATE2`) shares.
     */
    public static function listGalleryItems(
        string $projectRoot,
        string $mediaDir,
        array $link,
        array $ignoreList = []
    ): array {
        $targetRel = ShareManager::normalizeRelPath((string)($link['target_path'] ?? ''));
        $isE2eeShare = !empty($link['e2ee_keyring']);

        // Load proofing state for this share link
        $proofingMap = self::loadProofingMap($projectRoot, (int)$link['id']);
        $token = (string)$link['token'];
        $allowHd = !isset($link['allow_hd_download']) || !empty($link['allow_hd_download']);
        $hasWatermark = !$isE2eeShare && trim((string)($link['watermark_text'] ?? '')) !== '';
        $encTok = rawurlencode($token);

        $buildEntry = static function (string $abs, string $relItem) use (
            $proofingMap, $allowHd, $hasWatermark, $encTok, $isE2eeShare
        ): ?array {
            $bn = basename($abs);
            if ($bn === '' || $bn[0] === '.') return null;
            $ext = strtolower(pathinfo($bn, PATHINFO_EXTENSION));
            if ($ext === '' || FormatRegistry::isForbiddenExtension($ext) || FormatRegistry::hasForbiddenDoubleExtension($bn)) {
                return null;
            }
            if ($ext === 'ate2' && !$isE2eeShare) {
                return null;
            }
            $isEncrypted = self::isFileAte2Encrypted($abs);
            $category = self::classifyCategory($ext);
            if (!$isE2eeShare && !$isEncrypted && !in_array($category, ['image', 'video', 'audio', 'pdf', 'text', 'document'], true)) {
                return null;
            }

            $pf = $proofingMap[$relItem] ?? ['is_favorite' => false, 'rating' => 0, 'comments' => []];
            $w = 0;
            $h = 0;
            if (!$isEncrypted && $category === 'image' && function_exists('getimagesize')) {
                $sz = @getimagesize($abs);
                if (is_array($sz)) {
                    $w = (int)($sz[0] ?? 0);
                    $h = (int)($sz[1] ?? 0);
                }
            }

            $encItem = rawurlencode($relItem);
            return [
                'rel_item'     => $relItem,
                'name'         => $bn,
                'ext'          => $ext,
                'category'     => $isEncrypted ? ($ext === 'ate2' ? 'encrypted' : $category) : $category,
                'is_encrypted' => $isEncrypted,
                'size'         => (int)@filesize($abs),
                'mtime'        => (int)@filemtime($abs),
                'width'        => $w,
                'height'       => $h,
                'raw_url'      => ($isEncrypted || ($allowHd && !in_array($category, ['image', 'video'], true)))
                    ? "delivery.php?token={$encTok}&asset=raw&item={$encItem}"
                    : null,
                'thumb_url'    => (!$isEncrypted && $category === 'image')
                    ? "delivery.php?token={$encTok}&asset=thumb&item={$encItem}"
                    : null,
                'preview_url'  => (!$isEncrypted && in_array($category, ['image', 'video'], true))
                    ? "delivery.php?token={$encTok}&asset=preview&item={$encItem}"
                    : null,
                'download_url' => (!$isEncrypted && $allowHd)
                    ? "delivery.php?token={$encTok}&asset=hd&item={$encItem}"
                    : null,
                'watermarked'  => (!$isEncrypted && $category === 'image') && ($hasWatermark || !$allowHd),
                'is_favorite'  => !empty($pf['is_favorite']),
                'rating'       => (int)($pf['rating'] ?? 0),
                'comments'     => $pf['comments'] ?? []
            ];
        };

        $rootAbs = PathValidator::sanitizeDirectory($targetRel, $mediaDir);
        if (!$rootAbs || !is_dir($rootAbs)) {
            $singleAbs = PathValidator::sanitizeFile($targetRel, $mediaDir);
            if (!$singleAbs || !is_file($singleAbs) || is_link($singleAbs)) {
                return [];
            }
            $realSingle = realpath($singleAbs);
            if (!$realSingle) return [];
            $realSingleNorm = str_replace('\\', '/', $realSingle);
            $entry = $buildEntry($realSingleNorm, basename($realSingleNorm));
            return $entry !== null ? [$entry] : [];
        }
        $realRoot = realpath($rootAbs);
        if (!$realRoot) return [];
        $realRootNorm = rtrim(str_replace('\\', '/', $realRoot), '/');

        $items = [];
        $dirIter = new \RecursiveDirectoryIterator($realRootNorm, \FilesystemIterator::SKIP_DOTS);
        $filterIter = new \RecursiveCallbackFilterIterator($dirIter, static function (\SplFileInfo $cur) use ($ignoreList, $mediaDir): bool {
            if ($cur->isLink()) return false;
            $bn = $cur->getFilename();
            if ($bn === '' || $bn[0] === '.' || in_array($bn, $ignoreList, true)) {
                return false;
            }
            if ($cur->isDir()) {
                // SEC-2026-H09: Delegate to canonical DotfileManager check (.private, .password & implicit `private/`)
                if (DotfileManager::isDirLocallyRestricted($cur->getPathname(), $mediaDir)) {
                    return false;
                }
            }
            return true;
        });
        $iter = new \RecursiveIteratorIterator($filterIter, \RecursiveIteratorIterator::LEAVES_ONLY);

        foreach ($iter as $fi) {
            if (!$fi->isFile() || $fi->isLink()) continue;
            $abs = str_replace('\\', '/', $fi->getRealPath() ?: '');
            if ($abs === '' || strpos($abs, $realRootNorm . '/') !== 0) continue;
            $relItem = ltrim(substr($abs, strlen($realRootNorm)), '/');
            $entry = $buildEntry($abs, $relItem);
            if ($entry !== null) {
                $items[] = $entry;
            }
        }

        usort($items, static fn(array $a, array $b): int => strnatcasecmp($a['rel_item'], $b['rel_item']));
        return $items;
    }

    /**
     * Renders a resized, optionally watermarked JPEG preview using native PHP GD and caches it on disk.
     * Returns cached JPEG path or null if GD cannot process the image.
     */
    public static function renderPreviewImage(
        string $projectRoot,
        string $sourceAbsPath,
        string $watermarkText = '',
        int $opacity = 35,
        string $position = 'diagonal',
        int $maxWidth = 1400
    ): ?string {
        if (!extension_loaded('gd') || !function_exists('imagecreatefromstring') || !is_file($sourceAbsPath)) {
            return null;
        }
        $wm = trim($watermarkText);
        $opacity = max(10, min(90, $opacity));
        $position = in_array($position, self::VALID_WM_POSITIONS, true) ? $position : 'diagonal';
        $maxWidth = max(240, min(2200, $maxWidth));

        $mtime = (int)@filemtime($sourceAbsPath);
        $fsize = (int)@filesize($sourceAbsPath);
        $cacheDir = ConfigStore::getStorageDir($projectRoot) . '/.thumbnails/delivery';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheKey = hash('sha256', implode('|', [$sourceAbsPath, $mtime, $fsize, $wm, $opacity, $position, $maxWidth]));
        $cachePath = $cacheDir . '/wm_' . substr($cacheKey, 0, 32) . '.jpg';
        if (is_file($cachePath) && (int)@filesize($cachePath) > 0) {
            return $cachePath;
        }

        if (!\Atelier\Kernel\Security\MediaBinaryGuard::isSafeRasterDimensions($sourceAbsPath)) {
            return null;
        }
        $raw = @file_get_contents($sourceAbsPath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return null;
        }

        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw <= 0 || $sh <= 0) {
            if (PHP_VERSION_ID < 80000) { imagedestroy($src); }
            return null;
        }

        $scale = min(1.0, $maxWidth / max($sw, $sh));
        $dw = max(1, (int)round($sw * $scale));
        $dh = max(1, (int)round($sh * $scale));

        $dst = imagecreatetruecolor($dw, $dh);
        imagealphablending($dst, true);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $dw, $dh, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
        if (PHP_VERSION_ID < 80000) { imagedestroy($src); }

        if ($wm !== '') {
            self::applyWatermarkToGd($dst, $dw, $dh, $wm, $opacity, $position);
        }

        $ok = @imagejpeg($dst, $cachePath, 86);
        if (PHP_VERSION_ID < 80000) { imagedestroy($dst); }
        return $ok && is_file($cachePath) ? $cachePath : null;
    }

    /**
     * Draws a dynamic semi-transparent watermark (TTF if available, crisp GD fallback otherwise).
     *
     * @param mixed $img GD image resource / GdImage
     */
    private static function applyWatermarkToGd($img, int $w, int $h, string $text, int $opacityPct, string $position): void {
        // GD alpha: 0 = opaque, 127 = fully transparent
        $alpha = (int)round(127 - (($opacityPct / 100) * 115));
        $alpha = max(10, min(120, $alpha));
        $shadowAlpha = min(124, $alpha + 14);

        $fg = imagecolorallocatealpha($img, 255, 255, 255, $alpha);
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, $shadowAlpha);
        $ttf = self::findSystemTtfFont();

        if ($ttf !== null && function_exists('imagettftext')) {
            $fontSize = max(14, (int)round(min($w, $h) * ($position === 'bottom_right' ? 0.032 : 0.048)));
            $angle = ($position === 'diagonal' || $position === 'tiled') ? 28 : 0;
            $bbox = @imagettfbbox($fontSize, $angle, $ttf, $text);
            $tw = is_array($bbox) ? abs((int)$bbox[2] - (int)$bbox[0]) : ($fontSize * strlen($text));
            $th = is_array($bbox) ? abs((int)$bbox[7] - (int)$bbox[1]) : $fontSize;

            if ($position === 'tiled') {
                $stepX = max($tw + 90, (int)round($w / 3));
                $stepY = max($th + 90, (int)round($h / 3));
                for ($y = (int)round($stepY * 0.5); $y < $h + $th; $y += $stepY) {
                    for ($x = 24; $x < $w; $x += $stepX) {
                        @imagettftext($img, $fontSize, $angle, $x + 2, $y + 2, $shadow, $ttf, $text);
                        @imagettftext($img, $fontSize, $angle, $x, $y, $fg, $ttf, $text);
                    }
                }
            } elseif ($position === 'bottom_right') {
                $x = max(14, $w - $tw - 20);
                $y = max($th + 14, $h - 18);
                @imagettftext($img, $fontSize, 0, $x + 2, $y + 2, $shadow, $ttf, $text);
                @imagettftext($img, $fontSize, 0, $x, $y, $fg, $ttf, $text);
            } else {
                // center or diagonal
                $x = max(14, (int)round(($w - $tw) / 2));
                $y = max($th + 14, (int)round(($h + $th) / 2));
                @imagettftext($img, $fontSize, $angle, $x + 2, $y + 2, $shadow, $ttf, $text);
                @imagettftext($img, $fontSize, $angle, $x, $y, $fg, $ttf, $text);
            }
            return;
        }

        // Pure built-in GD bitmap font fallback (zero external font required)
        $font = 5;
        $ascii = function_exists('iconv') ? ((string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text) : $text;
        $tw = imagefontwidth($font) * strlen($ascii);
        $th = imagefontheight($font);

        if ($position === 'tiled' || $position === 'diagonal') {
            $stepX = max($tw + 70, (int)round($w / 3));
            $stepY = max($th + 70, (int)round($h / 3));
            for ($y = 24; $y < $h - $th; $y += $stepY) {
                for ($x = 24; $x < $w - 20; $x += $stepX) {
                    imagestring($img, $font, $x + 1, $y + 1, $ascii, $shadow);
                    imagestring($img, $font, $x, $y, $ascii, $fg);
                }
            }
        } elseif ($position === 'bottom_right') {
            $x = max(10, $w - $tw - 14);
            $y = max(10, $h - $th - 12);
            imagestring($img, $font, $x + 1, $y + 1, $ascii, $shadow);
            imagestring($img, $font, $x, $y, $ascii, $fg);
        } else {
            $x = max(10, (int)round(($w - $tw) / 2));
            $y = max(10, (int)round(($h - $th) / 2));
            imagestring($img, $font, $x + 1, $y + 1, $ascii, $shadow);
            imagestring($img, $font, $x, $y, $ascii, $fg);
        }
    }

    private static function findSystemTtfFont(): ?string {
        $candidates = [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            'C:/Windows/Fonts/arialbd.ttf',
            'C:/Windows/Fonts/arial.ttf',
            '/System/Library/Fonts/Helvetica.ttc'
        ];
        foreach ($candidates as $p) {
            if (is_file($p) && is_readable($p)) {
                return $p;
            }
        }
        return null;
    }

    /**
     * Loads aggregated proofing state keyed by `item_rel_path`.
     *
     * @return array<string, array{is_favorite: bool, rating: int, comments: array}>
     */
    public static function loadProofingMap(string $projectRoot, int $shareLinkId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $rows = $store->select('share_proofing', ['share_link_id' => $shareLinkId], ['created_at' => 'ASC']);
        $map = [];
        foreach ($rows as $r) {
            $item = (string)($r['item_rel_path'] ?? '');
            if ($item === '') continue;
            if (!isset($map[$item])) {
                $map[$item] = ['is_favorite' => false, 'rating' => 0, 'comments' => []];
            }
            $type = (string)($r['entry_type'] ?? 'favorite');
            if ($type === 'favorite' || $type === 'state') {
                $map[$item]['is_favorite'] = !empty($r['is_favorite']);
                $map[$item]['rating'] = (int)($r['rating'] ?? 0);
            } elseif ($type === 'comment' && trim((string)($r['comment'] ?? '')) !== '') {
                $map[$item]['comments'][] = [
                    'id'          => (int)$r['id'],
                    'client_name' => (string)($r['client_name'] ?? ''),
                    'comment'     => (string)$r['comment'],
                    'created_at'  => (int)($r['created_at'] ?? 0)
                ];
            }
        }
        return $map;
    }

    private static function assertProofingWritable(array $link): ?array {
        if (isset($link['allow_proofing']) && empty($link['allow_proofing'])) {
            return ['success' => false, 'status' => 403, 'error' => 'Client proofing is disabled for this gallery.'];
        }
        if (!empty($link['proofing_locked'])) {
            return ['success' => false, 'status' => 423, 'error' => 'Selection is locked after submission.'];
        }
        return null;
    }

    /**
     * Toggles favorite state or updates 0–5 star rating for a single gallery item.
     */
    public static function updateItemProofingState(
        string $projectRoot,
        string $mediaDir,
        array $link,
        string $itemRel,
        ?bool $isFavorite = null,
        ?int $rating = null,
        string $clientName = '',
        bool $toggleFavoriteIfNull = false
    ): array {
        $guard = self::assertProofingWritable($link);
        if ($guard !== null) return $guard;

        $resolved = self::resolveItemInsideShare($mediaDir, $link, $itemRel);
        if (!$resolved) {
            return ['success' => false, 'status' => 404, 'error' => 'Gallery item not found.'];
        }
        $canonItem = $resolved['rel_item'];
        $linkId = (int)$link['id'];
        $now = time();
        $cleanClient = mb_substr(trim($clientName), 0, 80, 'UTF-8');

        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('share_proofing', [
            'share_link_id' => $linkId,
            'item_rel_path' => $canonItem,
            'entry_type'    => 'state'
        ]);

        if ($isFavorite !== null) {
            $nextFav = $isFavorite ? 1 : 0;
        } elseif ($toggleFavoriteIfNull) {
            $nextFav = $existing ? (empty($existing['is_favorite']) ? 1 : 0) : 1;
        } else {
            $nextFav = $existing ? (int)($existing['is_favorite'] ?? 0) : 0;
        }
        $nextRating = $rating !== null
            ? max(0, min(5, $rating))
            : ($existing ? (int)($existing['rating'] ?? 0) : 0);

        if ($existing) {
            $store->update('share_proofing', [
                'is_favorite' => $nextFav,
                'rating'      => $nextRating,
                'client_name' => $cleanClient !== '' ? $cleanClient : (string)($existing['client_name'] ?? ''),
                'updated_at'  => $now
            ], ['id' => (int)$existing['id']]);
        } else {
            $store->insert('share_proofing', [
                'share_link_id' => $linkId,
                'item_rel_path' => $canonItem,
                'entry_type'    => 'state',
                'client_name'   => $cleanClient,
                'is_favorite'   => $nextFav,
                'rating'        => $nextRating,
                'comment'       => '',
                'created_at'    => $now,
                'updated_at'    => $now
            ]);
        }

        return [
            'success'     => true,
            'status'      => 200,
            'rel_item'    => $canonItem,
            'is_favorite' => (bool)$nextFav,
            'rating'      => $nextRating
        ];
    }

    /**
     * Adds a timestamped client comment on a gallery item.
     */
    public static function addItemComment(
        string $projectRoot,
        string $mediaDir,
        array $link,
        string $itemRel,
        string $commentText,
        string $clientName = ''
    ): array {
        $guard = self::assertProofingWritable($link);
        if ($guard !== null) return $guard;

        $resolved = self::resolveItemInsideShare($mediaDir, $link, $itemRel);
        if (!$resolved) {
            return ['success' => false, 'status' => 404, 'error' => 'Gallery item not found.'];
        }
        $cleanComment = mb_substr(trim($commentText), 0, 1000, 'UTF-8');
        if ($cleanComment === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Comment cannot be empty.'];
        }
        $cleanClient = mb_substr(trim($clientName), 0, 80, 'UTF-8') ?: 'Client';
        $now = time();

        $store = AtelierStore::forRoot($projectRoot);
        $id = $store->insert('share_proofing', [
            'share_link_id' => (int)$link['id'],
            'item_rel_path' => $resolved['rel_item'],
            'entry_type'    => 'comment',
            'client_name'   => $cleanClient,
            'is_favorite'   => 0,
            'rating'        => 0,
            'comment'       => $cleanComment,
            'created_at'    => $now,
            'updated_at'    => $now
        ]);

        return [
            'success' => true,
            'status'  => 200,
            'comment' => [
                'id'          => (int)$id,
                'rel_item'    => $resolved['rel_item'],
                'client_name' => $cleanClient,
                'comment'     => $cleanComment,
                'created_at'  => $now
            ]
        ];
    }

    /**
     * Records final client proofing selection submission (audit trail + optional lock).
     */
    public static function submitSelection(
        string $projectRoot,
        array $link,
        string $clientName = '',
        string $note = '',
        bool $lockSelection = false
    ): array {
        $guard = self::assertProofingWritable($link);
        if ($guard !== null) return $guard;

        $linkId = (int)$link['id'];
        $cleanClient = mb_substr(trim($clientName), 0, 80, 'UTF-8') ?: 'Client';
        $cleanNote = mb_substr(trim($note), 0, 1000, 'UTF-8');
        $now = time();
        $store = AtelierStore::forRoot($projectRoot);

        $store->insert('share_proofing', [
            'share_link_id' => $linkId,
            'item_rel_path' => '__submission__',
            'entry_type'    => 'submission',
            'client_name'   => $cleanClient,
            'is_favorite'   => 0,
            'rating'        => 0,
            'comment'       => $cleanNote,
            'created_at'    => $now,
            'updated_at'    => $now
        ]);

        if ($lockSelection) {
            $store->update('share_links', ['proofing_locked' => 1], ['id' => $linkId]);
        }

        $summary = self::getProofingSummary($projectRoot, $link);
        AuditLogger::log($projectRoot, 'delivery_proofing_submit', (string)$link['target_path'], 'ok', [
            'link_id'         => $linkId,
            'client_name'     => $cleanClient,
            'favorites_count' => $summary['favorites_count'],
            'comments_count'  => $summary['comments_count'],
            'locked'          => $lockSelection
        ]);

        return [
            'success'         => true,
            'status'          => 200,
            'submitted_at'    => $now,
            'locked'          => $lockSelection,
            'favorites_count' => $summary['favorites_count'],
            'comments_count'  => $summary['comments_count']
        ];
    }

    /**
     * Returns full proofing summary for the studio/owner (favorites, ratings, comments, Lightroom filter list).
     */
    public static function getProofingSummary(string $projectRoot, array $link): array {
        $linkId = (int)$link['id'];
        $store = AtelierStore::forRoot($projectRoot);
        $rows = $store->select('share_proofing', ['share_link_id' => $linkId], ['created_at' => 'ASC']);

        $favorites = [];
        $ratings = [];
        $comments = [];
        $submissions = [];

        foreach ($rows as $r) {
            $type = (string)($r['entry_type'] ?? 'state');
            $item = (string)($r['item_rel_path'] ?? '');
            if ($type === 'state' || $type === 'favorite') {
                if (!empty($r['is_favorite']) && $item !== '') {
                    $favorites[$item] = [
                        'rel_item'    => $item,
                        'name'        => basename($item),
                        'rating'      => (int)($r['rating'] ?? 0),
                        'client_name' => (string)($r['client_name'] ?? ''),
                        'updated_at'  => (int)($r['updated_at'] ?? 0)
                    ];
                }
                if ((int)($r['rating'] ?? 0) > 0 && $item !== '') {
                    $ratings[$item] = (int)$r['rating'];
                }
            } elseif ($type === 'comment' && trim((string)($r['comment'] ?? '')) !== '') {
                $comments[] = [
                    'id'          => (int)$r['id'],
                    'rel_item'    => $item,
                    'name'        => basename($item),
                    'client_name' => (string)($r['client_name'] ?? ''),
                    'comment'     => (string)$r['comment'],
                    'created_at'  => (int)($r['created_at'] ?? 0)
                ];
            } elseif ($type === 'submission') {
                $submissions[] = [
                    'id'          => (int)$r['id'],
                    'client_name' => (string)($r['client_name'] ?? ''),
                    'note'        => (string)($r['comment'] ?? ''),
                    'created_at'  => (int)($r['created_at'] ?? 0)
                ];
            }
        }

        $favList = array_values($favorites);
        $lightroomNames = array_map(static fn(array $f): string => $f['name'], $favList);

        return [
            'success'          => true,
            'status'           => 200,
            'link_id'          => $linkId,
            'label'            => (string)($link['label'] ?? ''),
            'target_path'      => (string)($link['target_path'] ?? ''),
            'allow_hd_download'=> !isset($link['allow_hd_download']) || !empty($link['allow_hd_download']),
            'proofing_locked'  => !empty($link['proofing_locked']),
            'watermark_text'   => (string)($link['watermark_text'] ?? ''),
            'delivery_layout'  => (string)($link['delivery_layout'] ?? 'mosaic'),
            'favorites_count'  => count($favList),
            'comments_count'   => count($comments),
            'favorites'        => $favList,
            'ratings'          => $ratings,
            'comments'         => $comments,
            'submissions'      => $submissions,
            'lightroom_filter' => implode(', ', $lightroomNames)
        ];
    }

    /**
     * Updates delivery settings for an existing share link (e.g. unlock HD download after payment).
     */
    public static function updateDeliverySettings(string $projectRoot, int $linkId, array $input): array {
        $store = AtelierStore::forRoot($projectRoot);
        $link = $store->selectOne('share_links', ['id' => $linkId]);
        if (!$link) {
            return ['success' => false, 'status' => 404, 'error' => 'Share link not found.'];
        }
        $isAdmin = AuthManager::isAdminLoggedIn();
        $user = AuthManager::getCurrentUser();
        if (!$isAdmin && (!$user || (int)$link['owner_user_id'] !== (int)$user['id'])) {
            return ['success' => false, 'status' => 403, 'error' => 'Not authorized to update this delivery gallery.'];
        }

        $patch = [];
        if (isset($input['delivery_layout'])) {
            $ly = strtolower(trim((string)$input['delivery_layout']));
            if (in_array($ly, self::VALID_LAYOUTS, true)) {
                $patch['delivery_layout'] = $ly;
            }
        }
        if (array_key_exists('watermark_text', $input)) {
            $wm = mb_substr(trim((string)$input['watermark_text']), 0, 120, 'UTF-8');
            $patch['watermark_text'] = $wm !== '' ? $wm : null;
        }
        if (isset($input['watermark_opacity'])) {
            $patch['watermark_opacity'] = max(10, min(90, (int)$input['watermark_opacity']));
        }
        if (isset($input['watermark_position'])) {
            $pos = strtolower(trim((string)$input['watermark_position']));
            if (in_array($pos, self::VALID_WM_POSITIONS, true)) {
                $patch['watermark_position'] = $pos;
            }
        }
        if (array_key_exists('allow_hd_download', $input)) {
            $patch['allow_hd_download'] = !empty($input['allow_hd_download']) ? 1 : 0;
        }
        if (array_key_exists('allow_zip', $input)) {
            $patch['allow_zip'] = !empty($input['allow_zip']) ? 1 : 0;
        }
        if (array_key_exists('allow_proofing', $input)) {
            $patch['allow_proofing'] = !empty($input['allow_proofing']) ? 1 : 0;
        }
        if (array_key_exists('proofing_locked', $input)) {
            $patch['proofing_locked'] = !empty($input['proofing_locked']) ? 1 : 0;
        }
        if (array_key_exists('client_message', $input)) {
            $patch['client_message'] = mb_substr(trim((string)$input['client_message']), 0, 1000, 'UTF-8');
        }

        if (!empty($patch)) {
            $store->update('share_links', $patch, ['id' => $linkId]);
            AuditLogger::log($projectRoot, 'delivery_settings_update', (string)$link['target_path'], 'ok', [
                'link_id' => $linkId,
                'fields'  => array_keys($patch)
            ]);
        }

        $updated = $store->selectOne('share_links', ['id' => $linkId]);
        if (is_array($updated)) {
            $updated['has_password'] = !empty($updated['password_hash']);
            unset($updated['password_hash']);
        }
        return ['success' => true, 'status' => 200, 'link' => $updated];
    }

    /**
     * Atomically checks & increments `download_count` under an exclusive file lock
     * when `max_downloads` is configured on a share link (AUD-2026-20).
     */
    public static function consumeDownloadSlot(string $projectRoot, array $link, bool $alwaysIncrement = false): bool {
        $maxDownloads = !empty($link['max_downloads']) ? (int)$link['max_downloads'] : 0;
        if ($maxDownloads <= 0 && !$alwaysIncrement) {
            return true;
        }
        $linkId = (int)($link['id'] ?? 0);
        if ($linkId <= 0) {
            return false;
        }
        $lockDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $fp = @fopen($lockDir . '/.share_dl.lock', 'c+');
        if ($fp) {
            @flock($fp, LOCK_EX);
        }
        try {
            $store = AtelierStore::forRoot($projectRoot);
            $fresh = $store->selectOne('share_links', ['id' => $linkId]);
            if (!$fresh || !empty($fresh['revoked_at'])) {
                return false;
            }
            $curCount = (int)($fresh['download_count'] ?? 0);
            $freshMax = !empty($fresh['max_downloads']) ? (int)$fresh['max_downloads'] : 0;
            if ($freshMax > 0 && $curCount >= $freshMax) {
                return false;
            }
            $store->update('share_links', ['download_count' => $curCount + 1], ['id' => $linkId]);
            return true;
        } finally {
            if ($fp) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    /**
     * Builds a temporary selective HD ZIP archive for the delivery gallery.
     * Enforces `allow_hd_download`, `allow_zip`, `max_downloads`, and strict containment inside `target_path`.
     *
     * @param string[] $selectedRelItems
     * @return array{success: bool, status: int, zip_path?: string, zip_name?: string, count?: int, code?: string, error?: string}
     */
    public static function buildSelectedZip(
        string $projectRoot,
        string $mediaDir,
        array $link,
        array $selectedRelItems = [],
        bool $favoritesOnly = false
    ): array {
        if (isset($link['allow_hd_download']) && empty($link['allow_hd_download'])) {
            return [
                'success' => false,
                'status'  => 403,
                'code'    => 'hd_download_locked',
                'error'   => 'HD original downloads are disabled on this proofing gallery.'
            ];
        }
        if (isset($link['allow_zip']) && empty($link['allow_zip'])) {
            return [
                'success' => false,
                'status'  => 403,
                'code'    => 'zip_download_disabled',
                'error'   => 'ZIP archive downloads are disabled on this gallery.'
            ];
        }
        if (!empty($link['max_downloads']) && (int)($link['download_count'] ?? 0) >= (int)$link['max_downloads']) {
            return [
                'success' => false,
                'status'  => 410,
                'code'    => 'download_limit_reached',
                'error'   => 'Download quota for this delivery gallery has been reached.'
            ];
        }
        if (!class_exists('\ZipArchive')) {
            return ['success' => false, 'status' => 500, 'error' => 'PHP ZipArchive extension is not available.'];
        }

        $toInclude = [];
        if (!empty($selectedRelItems)) {
            foreach ($selectedRelItems as $rel) {
                $res = self::resolveItemInsideShare($mediaDir, $link, (string)$rel);
                if ($res !== null) {
                    $toInclude[$res['rel_item']] = $res['abs'];
                }
            }
        } elseif ($favoritesOnly) {
            $summary = self::getProofingSummary($projectRoot, $link);
            foreach ($summary['favorites'] as $fav) {
                $res = self::resolveItemInsideShare($mediaDir, $link, (string)$fav['rel_item']);
                if ($res !== null) {
                    $toInclude[$res['rel_item']] = $res['abs'];
                }
            }
        } else {
            foreach (self::listGalleryItems($projectRoot, $mediaDir, $link) as $it) {
                $res = self::resolveItemInsideShare($mediaDir, $link, (string)$it['rel_item']);
                if ($res !== null) {
                    $toInclude[$res['rel_item']] = $res['abs'];
                }
            }
        }

        if (empty($toInclude)) {
            return ['success' => false, 'status' => 400, 'error' => 'No valid files selected for ZIP download.'];
        }

        // Security (AUD-2026-20): Cap aggregate uncompressed ZIP input bytes (2 GiB) to prevent disk exhaustion DoS
        $maxZipBytes = 2147483648;
        $accBytes = 0;
        foreach ($toInclude as $absPath) {
            $accBytes += max(0, (int)@filesize($absPath));
            if ($accBytes > $maxZipBytes) {
                return ['success' => false, 'status' => 413, 'error' => 'Selected archive exceeds the 2 GB synchronous download cap.'];
            }
        }

        if (!self::consumeDownloadSlot($projectRoot, $link, true)) {
            return [
                'success' => false,
                'status'  => 410,
                'code'    => 'download_limit_reached',
                'error'   => 'Download quota for this delivery gallery has been reached.'
            ];
        }

        $tmpDir = ConfigStore::getStorageDir($projectRoot) . '/cache/archives';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }
        $zipPath = $tmpDir . '/delivery_' . bin2hex(random_bytes(8)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to create ZIP archive.'];
        }
        foreach ($toInclude as $localRel => $absPath) {
            $zip->addFile($absPath, $localRel);
        }
        $zip->close();

        AuditLogger::log($projectRoot, 'delivery_zip_download', (string)$link['target_path'], 'ok', [
            'link_id'        => (int)$link['id'],
            'files_count'    => count($toInclude),
            'favorites_only' => $favoritesOnly
        ]);

        $safeLabel = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)($link['label'] ?? 'gallery')) ?: 'gallery';
        $suffix = $favoritesOnly ? '_selection' : '_hd';
        return [
            'success'  => true,
            'status'   => 200,
            'zip_path' => $zipPath,
            'zip_name' => substr((string)$safeLabel, 0, 50) . $suffix . '_' . date('Ymd') . '.zip',
            'count'    => count($toInclude)
        ];
    }
}
