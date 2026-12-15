<?php
/**
 * Atelier by GallusTech - Standalone Archive Download Controller
 */

$project_root = dirname(dirname(__DIR__));
require_once $project_root . '/system/boot/bootstrap.php';
require_once $project_root . '/system/kernel/functions.php';

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\FS\ArchiveEngine;
use Atelier\Kernel\FS\PermissionsManager;
use Atelier\Kernel\Media\BinaryLocator;
use Atelier\Kernel\Security\PathValidator;

ensure_session_started();
AuthManager::revalidateActiveUser($project_root);

$format = strtolower($_GET['format'] ?? 'zip');
$req_dir = $_GET['dir'] ?? '';
$dir_target = PathValidator::sanitizeDirectory($req_dir, $real_base_dir);

if (!$dir_target || !is_dir($dir_target) || PathValidator::isPathIgnored($dir_target, $real_base_dir, $ignore_list)) {
    if (!PermissionsManager::hasPermission('can_download_archive', $real_base_dir)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        die("Accès refusé : Le téléchargement d'archives est désactivé.");
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    die("Dossier introuvable ou accès refusé.");
}

$rel_target = PathValidator::getRelativePath($dir_target, $real_base_dir);
if (!PermissionsManager::hasPermission('can_download_archive', $real_base_dir, $rel_target)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    die("Accès refusé : Le téléchargement d'archives est désactivé.");
}

if (!AuthManager::isDirAccessible($dir_target, $real_base_dir)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    die("Accès refusé : Ce dossier est protégé ou privé.");
}

// SEC-2026-M05: Enforce max_downloads quota on unlocked `read` share links for archive downloads
if (!\Atelier\Kernel\Auth\ShareManager::consumeUnlockedReadShareSlot($project_root, $real_base_dir, $rel_target)) {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    die("Quota de téléchargement atteint pour ce lien de partage.");
}

$available_formats = BinaryLocator::findArchiveBinaries();
if (!isset($available_formats[$format])) {
    $format = 'zip';
}

$tmp_dir = \Atelier\Kernel\Config\ConfigStore::getStorageDir($project_root) . '/cache/archives';
if (!is_dir($tmp_dir)) {
    @mkdir($tmp_dir, 0700, true);
}
if (!is_dir($tmp_dir) || !is_writable($tmp_dir)) {
    $tmp_dir = sys_get_temp_dir() . '/atelier_archives_' . substr(hash('sha256', $project_root), 0, 10);
    if (!is_dir($tmp_dir)) {
        @mkdir($tmp_dir, 0700, true);
    }
}

$ext_map = [
    'zip' => '.zip',
    '7z'  => '.7z',
    'tar' => '.tar.gz'
];
$mime_map = [
    'zip' => 'application/zip',
    '7z'  => 'application/x-7z-compressed',
    'tar' => 'application/gzip'
];

$file_ext = $ext_map[$format] ?? '.zip';
$mime_type = $mime_map[$format] ?? 'application/octet-stream';

$folder_name = ($dir_target === $real_base_dir) ? 'gallery' : basename($dir_target);
$folder_name_safe = preg_replace('/[^\w\.\-\s]/u', '_', $folder_name);
$archive_name = $folder_name_safe . '_' . date('Ymd_His') . $file_ext;
$archive_path = $tmp_dir . '/arc_' . bin2hex(random_bytes(8)) . $file_ext;

if (ArchiveEngine::createArchive($format, $dir_target, $archive_path, $real_base_dir, $ignore_list)) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime_type);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . rawurlencode($archive_name) . '"');
    header('Content-Length: ' . filesize($archive_path));
    header('Cache-Control: private, no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    readfile($archive_path);
    @unlink($archive_path);
    exit;
} else {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    die("Erreur serveur : Impossible de générer l'archive au format " . htmlspecialchars($format));
}
