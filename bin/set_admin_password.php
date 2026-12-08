<?php
/**
 * Atelier by GallusTech - CLI Utility to Set / Change Admin Password Hash in config.php
 * Usage: php bin/set_admin_password.php [new_password]
 */

require_once dirname(__DIR__) . '/system/boot/bootstrap.php';
require_once dirname(__DIR__) . '/system/kernel/functions.php';

if (php_sapi_name() !== 'cli') {
    die("Error: This script must be executed from the command line (CLI) for security.\n");
}

$password = getenv('ATELIER_NEW_ADMIN_PASSWORD');
if (!is_string($password) || $password === '') {
    $password = $argv[1] ?? null;
}
if (($password === null || $password === '') && function_exists('posix_isatty') && !posix_isatty(STDIN)) {
    $stdinVal = @stream_get_contents(STDIN);
    if (is_string($stdinVal)) {
        $password = rtrim($stdinVal, "\r\n");
    }
}

if (empty($password)) {
    echo "Usage: ATELIER_NEW_ADMIN_PASSWORD='<secret>' php bin/set_admin_password.php\n";
    echo "   or: printf '%s\\n' '<secret>' | php bin/set_admin_password.php\n";
    echo "   or: php bin/set_admin_password.php <new_password>\n";
    exit(1);
}

if (strlen($password) < 8) {
    echo "Error: Password must be at least 8 characters long.\n";
    exit(1);
}

if (update_admin_password_in_config($password)) {
    echo "✅ Admin password hash updated successfully in config.php!\n";
} else {
    echo "❌ Error writing to config.php\n";
    exit(1);
}
