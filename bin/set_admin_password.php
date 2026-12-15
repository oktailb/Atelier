<?php
/**
 * Atelier by GallusTech - CLI Utility to Set / Change Admin Password Hash in config.php
 * Usage:
 *   ATELIER_NEW_ADMIN_PASSWORD='<secret>' php bin/set_admin_password.php
 *   printf '%s\n' '<secret>' | php bin/set_admin_password.php
 */

// SEC-2026-L06: Enforce CLI SAPI at line 1 BEFORE loading bootstrap/kernel
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die("Error: This script must be executed from the command line (CLI) for security.\n");
}

// SEC-2026-L06: Refuse password passed via CLI positional arguments (leaks to process list & shell history)
if (isset($argc) && $argc > 1) {
    fwrite(STDERR, "Error: Passing passwords as command-line arguments is forbidden (visible in ps/history).\n");
    fwrite(STDERR, "Usage: ATELIER_NEW_ADMIN_PASSWORD='<secret>' php bin/set_admin_password.php\n");
    fwrite(STDERR, "   or: printf '%s\\n' '<secret>' | php bin/set_admin_password.php\n");
    exit(1);
}

require_once dirname(__DIR__) . '/system/boot/bootstrap.php';
require_once dirname(__DIR__) . '/system/kernel/functions.php';

$password = getenv('ATELIER_NEW_ADMIN_PASSWORD');
if (!is_string($password) || $password === '') {
    $isInteractive = function_exists('posix_isatty') ? posix_isatty(STDIN) : false;
    if (!$isInteractive) {
        $stdinVal = @stream_get_contents(STDIN);
        if (is_string($stdinVal)) {
            $password = rtrim($stdinVal, "\r\n");
        }
    }
}

if (!is_string($password) || $password === '') {
    fwrite(STDERR, "Usage: ATELIER_NEW_ADMIN_PASSWORD='<secret>' php bin/set_admin_password.php\n");
    fwrite(STDERR, "   or: printf '%s\\n' '<secret>' | php bin/set_admin_password.php\n");
    exit(1);
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Error: Password must be at least 8 characters long.\n");
    exit(1);
}

$projectRoot = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
if (update_admin_password_in_config($password)) {
    \Atelier\Kernel\Auth\AuditLogger::log($projectRoot, 'admin_password_cli_updated', 'system', 'ok', [
        'sapi' => PHP_SAPI
    ]);
    echo "✅ Admin password hash updated successfully in config.php!\n";
} else {
    \Atelier\Kernel\Auth\AuditLogger::log($projectRoot, 'admin_password_cli_updated', 'system', 'error', [
        'sapi' => PHP_SAPI
    ]);
    fwrite(STDERR, "❌ Error writing to config.php\n");
    exit(1);
}
