<?php
/**
 * Atelier by GallusTech - Security & Access Policies Configuration
 */

// Rate limiting parameters (IP based)
$rate_limits = [
    'login' => [
        'max_attempts'  => 5,
        'decay_seconds' => 900 // 15 minutes
    ],
    'upload' => [
        'max_attempts'  => 60,
        'decay_seconds' => 60
    ],
    'search' => [
        'max_attempts'  => 120,
        'decay_seconds' => 60
    ],
    'browser_proxy' => [
        'max_attempts'  => 30,
        'decay_seconds' => 60
    ],
    'tribune_upload' => [
        'max_attempts'  => 15,
        'decay_seconds' => 60
    ],
    'tribune_proxy' => [
        'max_attempts'  => 60,
        'decay_seconds' => 60
    ],
    'tribune_schedule' => [
        'max_attempts'  => 20,
        'decay_seconds' => 60
    ],
    'unlock_folder' => [
        'max_attempts'  => 5,
        'decay_seconds' => 900
    ]
];

// Dangerous file extensions strictly forbidden for upload / execution
// Synchronized with FormatRegistry::FORBIDDEN_UPLOAD_EXTENSIONS (AUD-2026-33)
$forbidden_upload_extensions = [
    'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht', 'shtml', 'inc',
    'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'css', 'html', 'htm', 'xhtml', 'mhtml', 'xml', 'xsl', 'xslt',
    'htaccess', 'htpasswd', 'sh', 'bash', 'zsh', 'bat', 'cmd', 'ps1', 'vbs', 'vbe', 'wsf', 'hta',
    'exe', 'dll', 'com', 'scr', 'msi', 'jar', 'war', 'py', 'pl', 'rb', 'cgi', 'asp', 'aspx', 'jsp', 'jspx',
    'hash', 'ini', 'sql', 'bak', 'env'
];

// Default permissions granted to guests (when not admin)
$default_guest_permissions = [
    'can_upload'           => false,
    'can_delete'           => false,
    'can_move'             => false,
    'can_comment'          => false,
    'can_create_folder'    => false,
    'can_download_archive'  => false,
    'can_download_item'     => false,
    'can_use_browser_proxy' => false
];
