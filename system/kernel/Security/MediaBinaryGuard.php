<?php
/**
 * Atelier by GallusTech - Media Binary Security Guard (SEC-2026-H07)
 * Centralizes anti-SSRF, magic-byte validation, explicit coder prefixing, and resource-limit
 * enforcement for all external media binaries (FFmpeg, FFprobe, Imagick, ImageMagick CLI).
 */

namespace Atelier\Kernel\Security;

class MediaBinaryGuard {

    /** Strict allowlist of local video container extensions eligible for FFmpeg / FFprobe. */
    public const SAFE_VIDEO_EXTENSIONS = [
        'mp4', 'm4v', 'mov', 'webm', 'mkv', 'avi', 'ogv',
        '3gp', 'mpeg', 'mpg', 'wmv', 'flv', 'ts', 'm2ts'
    ];

    /** Maximum PDF size eligible for server-side page-0 ImageMagick thumbnail rendering (128 MiB). */
    public const MAX_PDF_THUMB_BYTES = 134217728;

    /** Strict allowlist of explicit ImageMagick coders permitted for server-side thumbnailing. */
    public const SAFE_IMAGEMAGICK_CODERS = ['pdf', 'jpeg', 'png', 'webp', 'gif', 'bmp'];

    /** Maximum pixel budget for server-side GD raster decoding (50 MP, prevents GD Pixel Flood OOM — SEC-2026-M07). */
    public const MAX_RASTER_PIXELS = 50000000;
    /** Maximum single-axis dimension for server-side GD raster decoding (16384 px). */
    public const MAX_RASTER_DIM = 16384;

    /**
     * Checks raster dimensions via getimagesize() BEFORE GD decodes a file into uncompressed RGBA RAM.
     */
    public static function isSafeRasterDimensions(
        string $absPath,
        int $maxPixels = self::MAX_RASTER_PIXELS,
        int $maxDim = self::MAX_RASTER_DIM
    ): bool {
        if (!self::isSafeLocalRegularFile($absPath)) {
            return false;
        }
        $info = @getimagesize($absPath);
        if (!is_array($info)) {
            return false;
        }
        $w = (int)$info[0];
        $h = (int)$info[1];
        if ($w < 1 || $h < 1 || $w > $maxDim || $h > $maxDim) {
            return false;
        }
        return ((float)$w * (float)$h) <= (float)$maxPixels;
    }

    /**
     * Checks raster dimensions via getimagesizefromstring() BEFORE GD decodes in-memory bytes.
     */
    public static function isSafeRasterBytes(
        string $rawBytes,
        int $maxPixels = self::MAX_RASTER_PIXELS,
        int $maxDim = self::MAX_RASTER_DIM
    ): bool {
        if ($rawBytes === '' || !function_exists('getimagesizefromstring')) {
            return false;
        }
        $info = @getimagesizefromstring($rawBytes);
        if (!is_array($info)) {
            return false;
        }
        $w = (int)$info[0];
        $h = (int)$info[1];
        if ($w < 1 || $h < 1 || $w > $maxDim || $h > $maxDim) {
            return false;
        }
        return ((float)$w * (float)$h) <= (float)$maxPixels;
    }

    /**
     * Validates that a file path is a safe local regular file (non-symlink, no NUL/leading-dash trick).
     */
    public static function isSafeLocalRegularFile(string $absPath): bool {
        if ($absPath === '' || strpos($absPath, "\0") !== false || $absPath[0] === '-') {
            return false;
        }
        return is_file($absPath) && !is_link($absPath) && is_readable($absPath);
    }

    /**
     * Verifies extension, magic bytes, anti-playlist/markup signatures, and `finfo` MIME
     * before passing any file to FFmpeg or FFprobe (prevents HLS/concat/MVG SSRF, SEC-2026-H07).
     */
    public static function isSafeVideoFile(string $absPath): bool {
        if (!self::isSafeLocalRegularFile($absPath)) {
            return false;
        }
        $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
        if (!in_array($ext, self::SAFE_VIDEO_EXTENSIONS, true)) {
            return false;
        }
        $fh = @fopen($absPath, 'rb');
        if (!$fh) {
            return false;
        }
        $head = @fread($fh, 512);
        @fclose($fh);
        if (!is_string($head) || strlen($head) < 12) {
            return false;
        }

        // Never feed E2EE ATE2 envelopes to media decoders
        if (substr($head, 0, 4) === 'ATE2' && ord($head[4]) === 1) {
            return false;
        }

        // Explicitly reject HLS/M3U/concat/XML/SVG/HTML/PS/PDF/MVG text or playlist headers
        $headTrimLower = strtolower(ltrim($head, "\xEF\xBB\xBF \t\r\n"));
        $blockedPrefixes = [
            '#extm3u', 'ffconcat', '[playlist]', '<asx', '<?xml', '<!doctype',
            '<html', '<svg', '%!ps', '%pdf-', 'push graphic-context', 'viewbox'
        ];
        foreach ($blockedPrefixes as $pfx) {
            if (strpos($headTrimLower, $pfx) === 0) {
                return false;
            }
        }

        // Verify genuine binary video container magic bytes
        if (!self::hasValidVideoContainerMagic($head, $ext)) {
            return false;
        }

        // Cross-check with finfo when available (reject playlists/text/XML/SVG/PDF disguised with spoofed extensions)
        if (function_exists('finfo_open') && defined('FILEINFO_MIME_TYPE')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = strtolower(trim((string)@finfo_file($fi, $absPath)));
                @finfo_close($fi);
                if ($mime !== '') {
                    $allowedMimes = [
                        'application/octet-stream',
                        'application/mp4',
                        'application/ogg',
                        'application/vnd.rn-realmedia'
                    ];
                    if (strpos($mime, 'video/') !== 0 && !in_array($mime, $allowedMimes, true)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * Checks container-specific binary magic bytes for supported video formats.
     */
    private static function hasValidVideoContainerMagic(string $head, string $ext): bool {
        $len = strlen($head);
        // ISO BMFF (MP4 / M4V / MOV / 3GP): box type at offset 4..7
        if (in_array($ext, ['mp4', 'm4v', 'mov', '3gp'], true)) {
            if ($len < 8) return false;
            $box = substr($head, 4, 4);
            return in_array($box, ['ftyp', 'moov', 'mdat', 'wide', 'free', 'skip', 'pnot'], true);
        }
        // Matroska / WebM: EBML header 1A 45 DF A3
        if ($ext === 'mkv' || $ext === 'webm') {
            return substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
        }
        // AVI: RIFF....AVI 
        if ($ext === 'avi') {
            return $len >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'AVI ';
        }
        // Ogg video: OggS
        if ($ext === 'ogv') {
            return substr($head, 0, 4) === 'OggS';
        }
        // Flash Video: FLV\x01
        if ($ext === 'flv') {
            return substr($head, 0, 4) === "FLV\x01";
        }
        // ASF / WMV: 30 26 B2 75 8E 66 CF 11
        if ($ext === 'wmv') {
            return substr($head, 0, 8) === "\x30\x26\xB2\x75\x8E\x66\xCF\x11";
        }
        // MPEG-PS: 00 00 01 BA or 00 00 01 B3
        if ($ext === 'mpg' || $ext === 'mpeg') {
            $p4 = substr($head, 0, 4);
            return $p4 === "\x00\x00\x01\xBA" || $p4 === "\x00\x00\x01\xB3";
        }
        // MPEG-TS / M2TS: 0x47 sync byte every 188 bytes (or 192 bytes with 4-byte TP_extra_header)
        if ($ext === 'ts' || $ext === 'm2ts') {
            $ts188 = ($len >= 189 && ord($head[0]) === 0x47 && ord($head[188]) === 0x47);
            $ts192 = ($len >= 197 && ord($head[4]) === 0x47 && ord($head[196]) === 0x47);
            return $ts188 || $ts192;
        }
        return false;
    }

    /**
     * Verifies that a local `.pdf` file carries a real `%PDF-` magic header and safe MIME.
     */
    public static function isSafePdfFile(string $absPath): bool {
        if (!self::isSafeLocalRegularFile($absPath)) {
            return false;
        }
        $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return false;
        }
        $sz = @filesize($absPath);
        if (!is_int($sz) || $sz < 8 || $sz > self::MAX_PDF_THUMB_BYTES) {
            return false;
        }
        $fh = @fopen($absPath, 'rb');
        if (!$fh) {
            return false;
        }
        $head = @fread($fh, 1024);
        @fclose($fh);
        if (!is_string($head) || strlen($head) < 8) {
            return false;
        }
        if (substr($head, 0, 4) === 'ATE2' && ord($head[4]) === 1) {
            return false;
        }
        // Reject PostScript / SVG / MVG / HTML masquerading as PDF
        $trimmed = ltrim($head, "\xEF\xBB\xBF \t\r\n");
        if (strpos($trimmed, '%PDF-') !== 0) {
            return false;
        }
        if (function_exists('finfo_open') && defined('FILEINFO_MIME_TYPE')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = strtolower(trim((string)@finfo_file($fi, $absPath)));
                @finfo_close($fi);
                if ($mime !== '' && !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Resolves an explicit, validated ImageMagick coder prefix (`pdf`, `jpeg`, `png`, `webp`, `gif`, `bmp`)
     * matching BOTH the file extension and its binary magic bytes.
     * Returns null for videos, SVGs, MVG, MSL, PostScript, text, or spoofed files (blocks ImageMagick delegates).
     */
    public static function resolveSafeImageMagickCoder(string $absPath): ?string {
        if (!self::isSafeLocalRegularFile($absPath)) {
            return null;
        }
        // Reject ImageMagick frame-selector characters (`[` / `]`) and leading `@` indirection in path
        if (strpos($absPath, '[') !== false || strpos($absPath, ']') !== false || $absPath[0] === '@') {
            return null;
        }
        $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            return self::isSafePdfFile($absPath) ? 'pdf' : null;
        }
        $fh = @fopen($absPath, 'rb');
        if (!$fh) {
            return null;
        }
        $head = @fread($fh, 32);
        @fclose($fh);
        if (!is_string($head) || strlen($head) < 4) {
            return null;
        }
        if (($ext === 'jpg' || $ext === 'jpeg') && substr($head, 0, 3) === "\xFF\xD8\xFF") {
            return 'jpeg';
        }
        if ($ext === 'png' && strlen($head) >= 8 && substr($head, 0, 8) === "\x89PNG\r\n\x1A\n") {
            return 'png';
        }
        if ($ext === 'webp' && strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if ($ext === 'gif' && strlen($head) >= 6 && (substr($head, 0, 6) === 'GIF87a' || substr($head, 0, 6) === 'GIF89a')) {
            return 'gif';
        }
        if ($ext === 'bmp' && substr($head, 0, 2) === 'BM') {
            return 'bmp';
        }
        return null;
    }

    /**
     * Builds a hardened FFmpeg single-frame thumbnail command with `-protocol_whitelist file`
     * and `-nostdin` (returns null if the input fails video magic-byte validation).
     */
    public static function buildFfmpegFrameCmd(
        string $ffmpegBin,
        string $inputAbs,
        string $outputAbs,
        string $seek = '00:00:01',
        bool $fastSeek = true
    ): ?string {
        if ($ffmpegBin === '' || !self::isSafeVideoFile($inputAbs)) {
            return null;
        }
        if (!preg_match('/^\d{2}:\d{2}:\d{2}(?:\.\d{1,3})?$/', $seek)) {
            $seek = '00:00:01';
        }
        if ($fastSeek) {
            return sprintf(
                '%s -nostdin -y -protocol_whitelist file -ss %s -i %s -vframes 1 -f image2 -pix_fmt yuv420p -q:v 3 -vf "scale=360:-2" -threads 2 %s 2>&1',
                escapeshellarg($ffmpegBin),
                $seek,
                escapeshellarg($inputAbs),
                escapeshellarg($outputAbs)
            );
        }
        return sprintf(
            '%s -nostdin -y -protocol_whitelist file -i %s -ss %s -vframes 1 -f image2 -pix_fmt yuv420p -q:v 3 -vf "scale=360:-2" -threads 2 %s 2>&1',
            escapeshellarg($ffmpegBin),
            escapeshellarg($inputAbs),
            $seek,
            escapeshellarg($outputAbs)
        );
    }

    /**
     * Builds a hardened FFmpeg web-preview transcoding command with `-protocol_whitelist file`,
     * `-nostdin`, bounded duration (`-t 30`), and bounded threads.
     */
    public static function buildFfmpegPreviewCmd(string $ffmpegBin, string $inputAbs, string $outputAbs): ?string {
        if ($ffmpegBin === '' || !self::isSafeVideoFile($inputAbs)) {
            return null;
        }
        return sprintf(
            '%s -nostdin -y -protocol_whitelist file -i %s -t 30 -vf "scale=\'min(854,iw)\':-2" -c:v libx264 -preset fast -crf 28 -movflags +faststart -an -threads 2 %s 2>&1',
            escapeshellarg($ffmpegBin),
            escapeshellarg($inputAbs),
            escapeshellarg($outputAbs)
        );
    }

    /**
     * Builds a hardened FFprobe metadata inspection command with `-protocol_whitelist file`.
     */
    public static function buildFfprobeCmd(string $ffprobeBin, string $inputAbs): ?string {
        if ($ffprobeBin === '' || !self::isSafeVideoFile($inputAbs)) {
            return null;
        }
        return sprintf(
            '%s -v quiet -protocol_whitelist file -print_format json -show_format -show_streams %s 2>&1',
            escapeshellarg($ffprobeBin),
            escapeshellarg($inputAbs)
        );
    }

    /**
     * Builds a hardened ImageMagick CLI (`convert`/`magick`) thumbnail command with strict
     * `-limit` resource caps, explicit validated input coder prefix, `-strip`, and explicit `jpeg:` output.
     */
    public static function buildImageMagickConvertCmd(
        string $convertBin,
        string $inputAbs,
        string $outputAbs,
        int $thumbW = 360,
        int $thumbH = 360,
        int $thumbQ = 85
    ): ?string {
        if ($convertBin === '') {
            return null;
        }
        $coder = self::resolveSafeImageMagickCoder($inputAbs);
        if ($coder === null) {
            return null;
        }
        $w = max(32, min(2048, $thumbW));
        $h = max(32, min(2048, $thumbH));
        $q = max(30, min(95, $thumbQ));

        return sprintf(
            '%s -limit memory 128MiB -limit map 256MiB -limit disk 256MiB -limit area 64MP -limit width 8192 -limit height 8192 -limit time 15 -limit thread 2 %s -thumbnail %dx%d -strip -quality %d %s 2>&1',
            escapeshellarg($convertBin),
            escapeshellarg($coder . ':' . $inputAbs . '[0]'),
            $w,
            $h,
            $q,
            escapeshellarg('jpeg:' . $outputAbs)
        );
    }

    /**
     * Applies strict memory, map, disk, area, dimension, thread, and wall-time limits on PHP `Imagick`.
     */
    public static function applyImagickLimits(): void {
        if (!class_exists(\Imagick::class)) {
            return;
        }
        $limits = [
            'RESOURCETYPE_MEMORY' => 128 * 1024 * 1024,
            'RESOURCETYPE_MAP'    => 256 * 1024 * 1024,
            'RESOURCETYPE_DISK'   => 256 * 1024 * 1024,
            'RESOURCETYPE_AREA'   => 64 * 1024 * 1024,
            'RESOURCETYPE_WIDTH'  => 8192,
            'RESOURCETYPE_HEIGHT' => 8192,
            'RESOURCETYPE_TIME'   => 15,
            'RESOURCETYPE_THREAD' => 2
        ];
        foreach ($limits as $constName => $val) {
            $full = \Imagick::class . '::' . $constName;
            if (defined($full)) {
                @\Imagick::setResourceLimit((int)constant($full), $val);
            }
        }
    }
}
