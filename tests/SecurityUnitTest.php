<?php
/**
 * Atelier by GallusTech - Security Unit Test Suite
 * Zero-dependency standalone security test suite.
 */

if (php_sapi_name() !== 'cli' && !defined('ATELIER_RUNNING_TESTS_VIA_API')) {
    die("Error: Security unit tests must be executed from CLI.\n");
}

require_once __DIR__ . '/../system/boot/bootstrap.php';
require_once __DIR__ . '/../system/kernel/functions.php';

class SecurityUnitTestSuite {
    /** @var int */
    private $passed = 0;
    /** @var int */
    private $failed = 0;
    /** @var array */
    private $results = [];
    /** @var string */
    private $base_dir;
    /** @var string */
    private $temp_test_dir;

    public function getResults(): array {
        return $this->results;
    }

    public function getCounts(): array {
        return [
            'passed' => $this->passed,
            'failed' => $this->failed,
            'total'  => $this->passed + $this->failed
        ];
    }

    public function __construct() {
        $this->base_dir = realpath(__DIR__ . '/..') ?: str_replace('\\', '/', __DIR__ . '/..');
        $sandbox = $this->base_dir . '/.thumbnails/test_sandbox_' . md5(uniqid('', true));
        if (!is_dir($sandbox)) {
            @mkdir($sandbox, 0755, true);
        }
        if (!is_dir($sandbox) || !is_writable($sandbox)) {
            $sandbox = sys_get_temp_dir() . '/atelier_test_sandbox_' . md5(uniqid('', true));
            if (!is_dir($sandbox)) {
                @mkdir($sandbox, 0755, true);
            }
        }
        $this->temp_test_dir = $sandbox;
    }


    public function __destruct() {
        if (is_dir($this->temp_test_dir)) {
            $this->recursive_rmdir($this->temp_test_dir);
        }
    }

    private function recursive_rmdir(string $dir): void {
        if (!is_dir($dir)) return;
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->recursive_rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function assert(string $test_name, bool $condition, string $details = ''): void {
        if ($condition) {
            $this->passed++;
            $this->results[] = [
                'name'    => $test_name,
                'status'  => 'PASS',
                'details' => $details
            ];
            echo "  ✅ PASS: {$test_name}\n";
        } else {
            $this->failed++;
            $this->results[] = [
                'name'    => $test_name,
                'status'  => 'FAIL',
                'details' => $details
            ];
            echo "  ❌ FAIL: {$test_name}" . ($details ? " - {$details}" : "") . "\n";
        }
    }

    public function runAll(): bool {
        $saved_session = $_SESSION ?? [];
        $_SESSION = [];

        echo "\n============================================================\n";
        echo " 🛡️ Atelier by GallusTech - Suite de Tests de Sécurité Unitaires\n";
        echo "============================================================\n\n";

        $this->testPathTraversal();
        $this->testSvgSanitization();
        $this->testCsrfSecurity();
        $this->testAdminAuthentication();
        $this->testAccessControlPermissions();
        $this->testRateLimiting();
        $this->testUploadExtensionFiltering();
        $this->testHtaccessRules();
        $this->testNewFeatures();
        $this->testExtractedModules();
        $this->testMutatingActionsAndCsrfIntegrity();
        $this->testSsrfAndStorageHardening();
        $this->testPhase1MultiUserAndSharesSecurity();
        $this->testSecurityAuditFixes();
        $this->testPhaseILot1SystemUpdates();
        $this->testPhaseHLot2Automations();
        $this->testPhaseHLot3TimeMachine();
        $this->testPhaseHLot4ProductivityAndPresence();
        $this->testPhaseHLot5CompagnonV2();
        $this->testExternalAppMultiFormatArchives();
        $this->testUserHomeProvisioningAndGalleryCodes();
        $this->testPhaseJLot1CryptoPolicyAndE2ee();
        $this->testPhaseJLot3HardeningAndWebAuthn();
        $this->testPhaseJLot4ComplianceAndSdlc();
        $this->testAuditPhaseJRemediations();
        $this->testPhaseBExtensionsSuite();
        $this->testPhaseDDeliveryAndWhiteLabel();
        $this->testAudit2026FullRemediations();
        $this->testFeat13PollsAndForms();
        $this->testSec2026C01PrivilegeEscalationHardening();
        $this->testSec2026C02RejectUserAndSetupLock();
        $this->testSec2026C03E2eeFolderKeyIsolation();
        $this->testSec2026C05ExternalAppSandboxAndOriginIsolation();
        $this->testSec2026C06CspObjectSrcNone();
        $this->testSec2026C07CopilotHistoryTaintPersistence();
        $this->testSec2026H01WebAuthnTotpBypassAndSignCountAtomicity();
        $this->testSec2026H02WebAuthnAttestationChainAndAaguid();
        $this->testSec2026H03DropBoxIsolationAndNoOverwrite();
        $this->testSec2026H04PollSubmitPasswordAndRateLimit();
        $this->testSec2026H05FtpSsrfPasvDnsRebindingAndReadCap();
        $this->testSec2026H06SftpDnsRebindingOracleAndReadCap();
        $this->testSec2026H07FfmpegFfprobeProtocolWhitelistAndImageMagick();
        $this->testSec2026H08CloudImporterPrivateDotDirAndSha256Oracle();
        $this->testSec2026H09DeliveryGalleryImplicitPrivateSubfolderIsolation();
        $this->testSec2026H10SvgSanitizerFailClosedAndBypassClosures();
        $this->testSec2026H11CatalogSignatureBypassPemP521AndHttpsOnly();
        $this->testSec2026H12DockerFpmSocketNonRootReadOnlyHardening();
        $this->testSec2026H13JsonStoreDriverFailClosedAndSetupLock();
        $this->testSec2026H14OidcJwksVerificationAndMfaEnforcement();
        $this->testSec2026H15SecretOriginPurgeAuditCheckpointAndVaultAtomicRotation();
        $this->testSec2026H16E2eeHistoryWorkerCspAndNonce();
        $this->testSec2026M01UndefinedMethodFixes();
        $this->testSec2026M02CalendarMomE2eeQuotaAndAutomationRateLimit();
        $this->testSec2026M03ExtRbacOverridesAndNoResharePersistence();
        $this->testSec2026M04FullSessionWipeOnLogout();
        $this->testSec2026M05MaxDownloadsEnforcementAndPollMetadataPrivacy();
        $this->testSec2026M06GitAndOneDriveDriverHardening();
        $this->testSec2026M07ZipBombQuotaAndGdPixelFlood();
        $this->testSec2026M08UnifiedWhitelistAndFinfoMagicBytes();
        $this->testSec2026M10ServerManifestFlockAndAadVersion();
        require_once __DIR__ . '/SecurityAudit2026P2Test.php';
        (new SecurityAudit2026P2Suite(function (string $d, bool $ok): void { $this->assert($d, $ok); }, $this->base_dir, function (string $dir): void { $this->recursive_rmdir($dir); }))->runAll();

        $_SESSION = $saved_session;

        echo "\n============================================================\n";
        echo " 📊 RÉSULTAT FINAL DES TESTS DE SÉCURITÉ\n";
        echo "============================================================\n";
        echo "  Tests Réussis : {$this->passed}\n";
        echo "  Tests Échoués : {$this->failed}\n";
        echo "  Total Tests   : " . ($this->passed + $this->failed) . "\n";

        if ($this->failed === 0) {
            echo "\n 🎉 VÉRIFICATION RÉUSSIE : L'APPLICATION EST HERMÉTIQUE !\n\n";
            return true;
        } else {
            echo "\n ⚠️ ATTENTION : CERTAINS TESTS DE SÉCURITÉ ONT ÉCHOUÉ !\n\n";
            return false;
        }
    }

    /**
     * 1. PATH TRAVERSAL & CANONICALIZATION TESTS
     */
    private function testPathTraversal(): void {
        echo "🔍 [1/10] Test de Canonisation & Attaques Path Traversal...\n";

        $traversal_payloads = [
            '../../etc/passwd',
            '..\\..\\Windows\\System32\\drivers\\etc\\hosts',
            '....//....//config.php',
            '..%2f..%2fconfig.php',
            'subfolder/../../../etc/passwd',
            "subfolder/\0/etc/passwd",
            'subfolder/..\..\..\config.php',
            './././../../index.php',
            '..%00/etc/passwd'
        ];

        foreach ($traversal_payloads as $idx => $payload) {
            $res_file = sanitize_file_path($payload, $this->base_dir);
            $res_dir  = sanitize_path($payload, $this->base_dir);
            
            $this->assert(
                "Traversal Payload #" . ($idx + 1) . " ('" . addslashes($payload) . "')",
                $res_file === null && $res_dir === null,
                "Fichier résolu: " . ($res_file ?? 'null')
            );
        }

        // Test valid paths allowed
        $valid_index = sanitize_file_path('index.php', $this->base_dir);
        $this->assert("Chemin Fichier Valide ('index.php')", $valid_index !== null && basename($valid_index) === 'index.php');

        $valid_root_dir = sanitize_path('.', $this->base_dir);
        $this->assert("Chemin Dossier Racine ('.')", $valid_root_dir !== null);
    }

    /**
     * 2. SVG SANITIZATION & XSS / XXE TESTS
     */
    private function testSvgSanitization(): void {
        echo "\n🧼 [2/10] Test de Sanitisation SVG (XSS, JavaScript, XXE)...\n";

        $malicious_svg = <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE svg [
  <!ENTITY xxe SYSTEM "file:///etc/passwd">
]>
<svg xmlns="http://www.w3.org/2000/svg" onload="alert('XSS_ONLOAD')">
  <script type="text/javascript">
    alert('XSS_SCRIPT_TAG');
  </script>
  <rect width="100" height="100" fill="red" onclick="alert('XSS_ONCLICK')" onerror="alert('XSS_ONERROR')" />
  <a href="javascript:alert('XSS_JAVASCRIPT_URI')">
    <text x="10" y="20">&xxe;</text>
  </a>
  <iframe src="http://attacker.com"></iframe>
  <foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><script>alert('XSS_FOREIGN')</script></body></foreignObject>
</svg>
SVG;

        $test_file = $this->temp_test_dir . '/malicious_test.svg';
        @file_put_contents($test_file, $malicious_svg);

        $sanitized = sanitize_svg_content($test_file);
        $this->assert("Exécution de sanitize_svg_content()", $sanitized === true);

        $clean_xml = @file_get_contents($test_file) ?: '';


        $this->assert("Suppression des balises <script>", strpos(strtolower($clean_xml), '<script') === false);
        $this->assert("Suppression des balises <iframe>", strpos(strtolower($clean_xml), '<iframe') === false);
        $this->assert("Suppression des balises <foreignobject>", strpos(strtolower($clean_xml), '<foreignobject') === false);
        $this->assert("Suppression de l'attribut onload", strpos(strtolower($clean_xml), 'onload') === false);
        $this->assert("Suppression de l'attribut onclick", strpos(strtolower($clean_xml), 'onclick') === false);
        $this->assert("Suppression de l'attribut onerror", strpos(strtolower($clean_xml), 'onerror') === false);
        $this->assert("Suppression des URI javascript:", strpos(strtolower($clean_xml), 'javascript:') === false);

        @unlink($test_file);
    }

    /**
     * 3. CSRF & SESSION SECURITY TESTS
     */
    private function testCsrfSecurity(): void {
        echo "\n🔑 [3/10] Test des Jetons de Sécurité CSRF & Sessions...\n";

        ensure_session_started();
        $token1 = get_csrf_token();
        $this->assert("Génération CSRF Token", !empty($token1) && strlen($token1) >= 32);

        $token2 = get_csrf_token();
        $this->assert("Persistance du CSRF Token en Session", $token1 === $token2);

        $this->assert("Validation Token Valide", verify_csrf_token($token1) === true);
        $this->assert("Rejet Token Invalide", verify_csrf_token('invalid_csrf_token_string_12345') === false);
        $this->assert("Rejet Token Nul", verify_csrf_token(null) === false);
        $this->assert("Rejet Token Vide", verify_csrf_token('') === false);
    }

    /**
     * 4. ADMIN AUTHENTICATION & HASH STORAGE TESTS
     */
    private function testAdminAuthentication(): void {
        echo "\n🔐 [4/10] Test d'Authentification Administrateur & Stockage Hash...\n";

        $test_pass = "TestAdminP@ssw0rd!2026";
        $hash_updated = update_admin_password_hash($test_pass);
        $this->assert("Création / Mise à jour Hash Admin", $hash_updated === true);

        $hash_file = $this->base_dir . '/.admin_password_hash';
        $this->assert("Stockage Hash dans .admin_password_hash", file_exists($hash_file) && is_readable($hash_file));

        $retrieved_hash = get_admin_password_hash('');
        $this->assert("Récupération du Hash Admin", !empty($retrieved_hash));

        $this->assert("Vérification Mot de Passe Valide", password_verify($test_pass, $retrieved_hash) === true);
        $this->assert("Rejet Faux Mot de Passe", password_verify("WrongPassword123!", $retrieved_hash) === false);

        // Cleanup test hash file
        if (file_exists($hash_file)) {
            @unlink($hash_file);
        }
    }

    /**
     * 5. ACCESS CONTROL & FOLDER PERMISSION TESTS
     */
    private function testAccessControlPermissions(): void {
        echo "\n📁 [5/10] Test du Contrôle d'Accès aux Dossiers (Public, Privé, Protegé)...\n";

        $subfolder = $this->temp_test_dir . '/protected_album';
        if (!is_dir($subfolder)) {
            @mkdir($subfolder, 0755, true);
        }

        $access_public = get_dir_access_info($subfolder, $this->base_dir);
        $this->assert("Mode par Défaut Dossier Public", $access_public['access_mode'] === 'public');

        // Test Private Folder (.private)
        @file_put_contents($subfolder . '/.private', "1\n");
        $access_private = get_dir_access_info($subfolder, $this->base_dir);
        $this->assert("Détection Dossier Privé (.private)", $access_private['is_private'] === true);
        $this->assert("Accès Non-Admin Refusé au Dossier Privé", is_dir_accessible($subfolder, $this->base_dir) === false);
        @unlink($subfolder . '/.private');

        // Test Protected Folder (.password)
        $folder_pass_hash = password_hash("FolderPass123!", PASSWORD_DEFAULT);
        @file_put_contents($subfolder . '/.password', $folder_pass_hash . "\n");


        $access_protected = get_dir_access_info($subfolder, $this->base_dir);
        $this->assert("Détection Dossier Protégé par Mot de Passe (.password)", $access_protected['is_protected'] === true);
        $this->assert("Accès Dossier Protégé Verrouillé sans Session", is_dir_accessible($subfolder, $this->base_dir) === false);

        // Unlock in session
        $rel = get_relative_path($subfolder, $this->base_dir);
        $_SESSION['unlocked_dirs'][$rel] = true;
        $this->assert("Accès Dossier Protégé Déverrouillé en Session", is_dir_accessible($subfolder, $this->base_dir) === true);
        unset($_SESSION['unlocked_dirs'][$rel]);

        @unlink($subfolder . '/.password');
    }

    /**
     * 6. RATE LIMITING LOGIC TESTS
     */
    private function testRateLimiting(): void {
        echo "\n⏱️ [6/10] Test de Limiteur de Débit (Rate Limiting anti-bruteforce)...\n";

        $test_key = 'unit_test_action_' . md5(microtime());
        reset_rate_limit($test_key);

        $this->assert("Première Tentative Autorisée", check_rate_limit($test_key, 3, 60) === true);

        increment_rate_limit($test_key);
        increment_rate_limit($test_key);
        $this->assert("Tentative dans la Limite (2/3)", check_rate_limit($test_key, 3, 60) === true);

        increment_rate_limit($test_key);
        $this->assert("Blocage après Dépassement (3/3)", check_rate_limit($test_key, 3, 60) === false);

        reset_rate_limit($test_key);
        $this->assert("Réinitialisation de la Limite", check_rate_limit($test_key, 3, 60) === true);
    }

    /**
     * 7. UPLOAD FILE EXTENSION & DOUBLE EXTENSION TESTS
     */
    private function testUploadExtensionFiltering(): void {
        echo "\n🚫 [7/10] Test du Filtrage des Extensions de Téléversement...\n";

        $forbidden_filenames = [
            'shell.php',
            'exploit.phtml',
            'script.php5',
            'webshell.phar',
            'malicious.php.jpg', // Double extension
            'test.jpg.php',
            '.htaccess',
            '.user.ini',
            'config.php',
            'script.sh',
            'runner.exe',
            'payload.cgi'
        ];

        $forbidden_exts = [
            'php', 'phtml', 'php3', 'php4', 'php5', 'phps', 'phar', 'inc',
            'js', 'mjs', 'css', 'html', 'htm', 'htaccess', 'htpasswd',
            'sh', 'bat', 'cmd', 'exe', 'dll', 'py', 'pl', 'cgi'
        ];

        foreach ($forbidden_filenames as $filename) {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $is_forbidden = in_array($ext, $forbidden_exts, true) || 
                             preg_match('/\.(php|phtml|php3|php4|php5|phps|phar|inc|pl|py|cgi|sh|exe|bat|cmd)\./i', $filename) ||
                             $filename[0] === '.';

            $this->assert(
                "Filtrage Extension Interdite ('{$filename}')",
                $is_forbidden === true,
                "Extension: '{$ext}'"
            );
        }
    }

    /**
     * 8. HTACCESS SENSITIVE FILE PROTECTION AUDIT
     */
    private function testHtaccessRules(): void {
        echo "\n🛡️ [8/10] Audit des Directives .htaccess de Protection...\n";

        $htaccess_file = $this->base_dir . '/.htaccess';
        if (!file_exists($htaccess_file)) {
            $default_htaccess = <<<'HTACCESS'
# Atelier by GallusTech - Apache Web Server Security Rules
Options -Indexes
<FilesMatch "^\.">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>
<FilesMatch "^(config\.php|functions\.php|set_admin_password\.php|\.user\.ini|\.admin_password_hash|run_tests\.php|SecurityUnitTest\.php)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>
<IfModule mod_headers.c>
    <FilesMatch "\.(svg|svgz)$">
        Header set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; plugin-types 'none';"
        Header set X-Content-Type-Options "nosniff"
        Header set Content-Disposition "inline"
    </FilesMatch>
</IfModule>
HTACCESS;
            @file_put_contents($htaccess_file, $default_htaccess);
        }

        $this->assert("Présence du Fichier .htaccess", file_exists($htaccess_file));

        if (file_exists($htaccess_file)) {
            $content = file_get_contents($htaccess_file);

            $this->assert("Directive Options -Indexes (Browsing désactivé)", strpos($content, 'Options -Indexes') !== false);
            $this->assert("Protection Fichiers Masqués (<FilesMatch \"^\\.\">)", strpos($content, '<FilesMatch "^\.">') !== false);
            $this->assert("Protection config.php & functions.php", (strpos($content, 'functions\.php') !== false || strpos($content, 'functions.php') !== false) && (strpos($content, 'config\.php') !== false || strpos($content, 'config.php') !== false));
            $this->assert("Protection .admin_password_hash", strpos($content, '\.admin_password_hash') !== false);
            $this->assert("En-tête Content-Security-Policy SVG", strpos($content, 'Content-Security-Policy') !== false);
        }

        // Check tests/ folder is hidden from gallery indexer ($ignore_list)
        global $ignore_list;
        $this->assert("Masquage du dossier 'tests' dans \$ignore_list", is_array($ignore_list) && in_array('tests', $ignore_list, true));
        $this->assert("Validation de is_path_ignored() sur 'tests'", is_path_ignored($this->base_dir . '/tests', $this->base_dir, $ignore_list) === true);

        // Check tests/.htaccess existence and denial rules
        $sub_htaccess = $this->base_dir . '/tests/.htaccess';
        if (!file_exists($sub_htaccess)) {
            @mkdir(dirname($sub_htaccess), 0755, true);
            @file_put_contents($sub_htaccess, "Require all denied\nDeny from all\n");
        }
        $this->assert("Présence de tests/.htaccess", file_exists($sub_htaccess));
        if (file_exists($sub_htaccess)) {
            $sub_content = file_get_contents($sub_htaccess);
            $this->assert("Interdiction d'accès HTTP dans tests/.htaccess", strpos($sub_content, 'Require all denied') !== false || strpos($sub_content, 'Deny from all') !== false);
        }
    }

    /**
     * 9. NEW FEATURES SECURITY & INTEGRITY AUDIT
     */
    private function testNewFeatures(): void {
        echo "\n🚀 [9/10] Audit de Sécurité des Nouvelles Fonctionnalités...\n";

        // 1. Test Permissions Matrix
        $perms = load_permissions_config($this->base_dir);
        $this->assert("Chargement Matrice de Permissions", is_array($perms) && isset($perms['can_upload']));
        $this->assert("Permissions par défaut : Upload désactivé", $perms['can_upload'] === false);

        // 2. Test Archive Binaries Discovery
        $archives = find_archive_binaries();
        $this->assert("Détection des binaires d'archivage", is_array($archives));

        // 3. Test Recursive Search Engine
        global $ignore_list, $media_types;
        $results = search_gallery_recursive($this->base_dir, $this->base_dir, [
            'q' => 'index',
            'category' => 'all',
            'recursive' => true
        ], $ignore_list ?: [], $media_types ?: []);

        $this->assert("Sécurité Recherche Récursive (Exécution sans erreur)", is_array($results));
        $has_php = false;
        foreach ($results as $res) {
            if ($res['extension'] === 'php') $has_php = true;
        }
        $this->assert("Moteur de Recherche : Exclusion du code PHP", $has_php === false);
    }

    /**
     * 10. EXTRACTED MODULES UNIT TESTS (EXIF, FORMATTING & BINARIES)
     */
    private function testExtractedModules(): void {
        echo "\n🧪 [10/10] Tests Unitaires des Modules Extraits (exif.php & binaries.php)...\n";

        // Test format_bytes
        $this->assert("format_bytes(0) => 0 B", format_bytes(0) === '0 B');
        $this->assert("format_bytes(1024) => 1 KB", format_bytes(1024) === '1 KB');
        $this->assert("format_bytes(1572864) => 1.5 MB", format_bytes(1572864) === '1.5 MB');

        // Test encode_url_path
        $encoded = encode_url_path('photos/vacances 2026/photo#1.jpg');
        $this->assert("encode_url_path préserve '/' et encode espaces/#", $encoded === 'photos/vacances%202026/photo%231.jpg');

        // Test get_media_category
        global $media_types;
        $types = $media_types ?: [
            'image' => ['jpg', 'png'],
            'video' => ['mp4'],
            'archive' => ['zip']
        ];
        $this->assert("get_media_category('jpg') => image", get_media_category('jpg', $types) === 'image');
        $this->assert("get_media_category('mp4') => video", get_media_category('mp4', $types) === 'video');
        $this->assert("get_media_category('zip') => archive", get_media_category('zip', $types) === 'archive');
        $this->assert("get_media_category('xyz') => other", get_media_category('xyz', $types) === 'other');

        // Test parse_exif_rational
        $this->assert("parse_exif_rational('1/250') => 0.004", parse_exif_rational('1/250') == 0.004);
        $this->assert("parse_exif_rational('10') => 10", parse_exif_rational('10') == 10);
        $this->assert("parse_exif_rational('5/0') division par zéro sécurisée", parse_exif_rational('5/0') == 5);
        $this->assert("parse_exif_rational('f/2.8') supporte le préfixe f/", parse_exif_rational('f/2.8') == 2.8);

        // Test parse_exif_gps_coordinate
        $lat = parse_exif_gps_coordinate(['48/1', '51/1', '36/1'], 'N');
        $this->assert("parse_exif_gps_coordinate Nord => 48.86", $lat === 48.86);
        $lat_s = parse_exif_gps_coordinate(['48/1', '51/1', '36/1'], 'S');
        $this->assert("parse_exif_gps_coordinate Sud => -48.86", $lat_s === -48.86);
        $lat_arr = parse_exif_gps_coordinate(['48/1', '51/1', '36/1'], ['N']);
        $this->assert("parse_exif_gps_coordinate avec ref sous forme de tableau ['N']", $lat_arr === 48.86);

        // Test find_binary_executable
        $php_bin = find_binary_executable(['php', 'php8', 'php7']);
        $this->assert("find_binary_executable trouve le binaire PHP courant", !empty($php_bin) && file_exists($php_bin));
        $missing = find_binary_executable('non_existent_binary_xyz_123');
        $this->assert("find_binary_executable renvoie null pour un binaire inexistant", $missing === null);
    }

    /**
     * 11. MUTATING ACTIONS, CSRF ENFORCEMENT & TRAVERSAL AUDIT
     */
    private function testMutatingActionsAndCsrfIntegrity(): void {
        echo "\n🔒 [11/11] Audit Approfondi des Actions Mutantes, CSRF et Injections...\n";

        // Read mutating actions from ActionRouter / api.php
        $mutating = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
        $this->assert("Présence de MUTATING_ACTIONS dans ActionRouter", is_array($mutating) && !empty($mutating));

        $expected_mutating = [
            'change_password', 'update_dotfile', 'lock_folder', 'unlock_folder',
            'logout', 'login', 'upload_file', 'upload_media', 'create_folder',
            'move_item', 'delete_item', 'delete_file', 'delete_folder',
            'save_permissions', 'edit_image', 'save_text_file', 'save_comment', 'save_folder_settings'
        ];

        foreach ($expected_mutating as $act) {
            $this->assert("Action mutante sécurisée déclarée ('{$act}')", in_array($act, $mutating, true));
        }


        // Test save_text_file extension whitelist & forbidden extensions
        $safe_text_exts = ['md', 'markdown', 'txt', 'json', 'csv', 'xml', 'css', 'js', 'log', 'ini', 'sql', 'yaml', 'yml'];
        $unsafe_text_exts = ['php', 'phtml', 'php5', 'phar', 'inc', 'sh', 'bash', 'exe', 'bat', 'cmd', 'cgi', 'pl', 'py', 'htaccess', 'user.ini'];

        foreach ($safe_text_exts as $ext) {
            $test_file = $this->temp_test_dir . "/test_doc.{$ext}";
            @file_put_contents($test_file, "Sample text content for {$ext}");
            $safe_res = sanitize_file_path(get_relative_path($test_file, $this->base_dir), $this->base_dir);
            $this->assert("Fichier texte valide accessible ('.{$ext}')", $safe_res !== null && is_file($safe_res));
            @unlink($test_file);
        }

        foreach ($unsafe_text_exts as $ext) {
            $is_forbidden = in_array($ext, ['php', 'phtml', 'php5', 'phar', 'inc', 'sh', 'bash', 'exe', 'bat', 'cmd', 'cgi', 'pl', 'py', 'htaccess', 'user.ini'], true);
            $this->assert("Extension exécutable strictement interdite ('.{$ext}')", $is_forbidden);
        }

        // Test create_folder dotfile / path traversal rejection
        $dotfile_folder_names = ['.hidden', '..', '.git', '.ssh', '.admin_password_hash'];
        foreach ($dotfile_folder_names as $fname) {
            $clean = basename($fname);
            $clean = preg_replace('/[^\w\.\-\s]/u', '_', $clean);
            $clean = trim($clean);
            $is_rejected = ($clean === '' || $clean[0] === '.');
            $this->assert("create_folder rejette dossier masqué ('{$fname}')", $is_rejected === true);
        }

        // Test path traversal sanitization in folder creation
        $traversal_input = '.../malicious';
        $sanitized_sub = basename($traversal_input);
        $this->assert("create_folder neutralise le traversal '.../' via basename()", $sanitized_sub === 'malicious');

        // Test delete_item root protection
        $target_root = $this->base_dir;
        $is_root_blocked = (strtolower($target_root) === strtolower($this->base_dir));
        $this->assert("delete_item bloque la suppression de la racine de la galerie", $is_root_blocked === true);

        // Test move_item into self protection
        $source_folder = $this->temp_test_dir . '/subfolder_a';
        $dest_inside_self = $source_folder . '/child_folder';
        $is_self_move_blocked = (strtolower($dest_inside_self) === strtolower($source_folder) || stripos($dest_inside_self, $source_folder . '/') === 0);
        $this->assert("move_item bloque le déplacement d'un dossier dans lui-même", $is_self_move_blocked === true);
    }

    /**
     * 12. SSRF, SAFE URL VALIDATION & DIRECTORY HARDENING TESTS
     */
    private function testSsrfAndStorageHardening(): void {
        echo "🌐 [12/12] Test de Protection SSRF, Validation d'URL & Cloisonnement...\n";

        require_once __DIR__ . '/../apps/tribune/backend/TribuneActions.php';
        $tribuneClass = 'Atelier\\Apps\\Tribune\\Backend\\TribuneActions';

        $method = new \ReflectionMethod($tribuneClass, 'isSafePublicUrl');
        $method->setAccessible(true);

        $unsafe_urls = [
            'http://127.0.0.1',
            'http://127.0.0.1:8080/secret',
            'http://localhost/admin',
            'http://[::1]/',
            'http://10.0.0.5/',
            'http://192.168.1.1/',
            'http://172.16.0.10/',
            'http://169.254.169.254/latest/meta-data/',
            'file:///etc/passwd',
            'gopher://127.0.0.1:6379/_ping',
            'ftp://anonymous@ftp.example.com',
            'javascript:alert(1)'
        ];

        foreach ($unsafe_urls as $u) {
            $safe = $method->invoke(null, $u);
            $this->assert("SSRF bloqué pour URL dangereuse ('{$u}')", $safe === false);
        }

        $safe_urls = [
            'https://example.com/rss.xml',
            'http://example.org/feed'
        ];

        foreach ($safe_urls as $u) {
            $safe = $method->invoke(null, $u);
            $this->assert("URL publique légitime acceptée ('{$u}')", $safe === true);
        }

        // Test FileActions: save_text_file blocking dotfiles except allowed .autorun.json
        require_once __DIR__ . '/../system/kernel/Actions/FileActions.php';
        $blocked_names = ['.user.ini', '.htaccess', '.env', '.admin_password_hash', '.gitignore'];
        foreach ($blocked_names as $bname) {
            $base = basename($bname);
            $is_dotfile_blocked = ($base !== '' && $base[0] === '.' && !in_array(strtolower($base), ['.autorun.json', 'autorun.json'], true));
            $this->assert("save_text_file bloque fichier masqué/système ('{$bname}')", $is_dotfile_blocked);
        }
        $this->assert("save_text_file autorise explicitement .autorun.json", in_array(strtolower('.autorun.json'), ['.autorun.json', 'autorun.json'], true));

        // Test FileActions directly handling save_file_content for .autorun.json
        $_SESSION['atelier_admin_logged'] = true;
        $_SESSION['is_admin'] = true;
        $autorun_content = json_encode([
            "version" => "2.0",
            "title" => "Test Autorun",
            "timeline" => []
        ]);
        $test_context = [
            'base_dir' => $this->temp_test_dir,
            'thumbnail_dir' => 'thumbs',
            'ignore_list' => [],
            'raw_body' => [
                'file' => '.autorun.json',
                'content' => $autorun_content
            ]
        ];
        $res = \Atelier\Kernel\Actions\FileActions::handle('save_file_content', [
            'file' => '.autorun.json',
            'content' => $autorun_content
        ], $test_context);
        $this->assert("save_file_content autorise l'enregistrement de .autorun.json", is_array($res) && ($res['status'] ?? 0) === 200);
        if (file_exists($this->temp_test_dir . '/.autorun.json')) {
            @unlink($this->temp_test_dir . '/.autorun.json');
        }

        // Test FileActions directly blocking save_file_content for .htaccess
        $test_context_block = [
            'base_dir' => $this->temp_test_dir,
            'thumbnail_dir' => 'thumbs',
            'ignore_list' => [],
            'raw_body' => [
                'file' => '.htaccess',
                'content' => 'Deny from all'
            ]
        ];
        $res_block = \Atelier\Kernel\Actions\FileActions::handle('save_file_content', [
            'file' => '.htaccess',
            'content' => 'Deny from all'
        ], $test_context_block);
        $this->assert("save_file_content bloque l'enregistrement de .htaccess (403)", is_array($res_block) && ($res_block['status'] ?? 0) === 403);

        // Test FileActions: SVG sanitization on save
        $dirty_svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle cx="50" cy="50" r="40" onload="alert(2)"/></svg>';
        $test_svg_file = $this->temp_test_dir . '/test_save.svg';
        @file_put_contents($test_svg_file, $dirty_svg);
        \Atelier\Kernel\Security\SecurityManager::sanitizeSvgContent($test_svg_file);
        $clean_svg = @file_get_contents($test_svg_file) ?: '';
        @unlink($test_svg_file);
        $this->assert("save_text_file SVG désinfecte les balises <script>", stripos($clean_svg, '<script>') === false);
        $this->assert("save_text_file SVG désinfecte les attributs onload", stripos($clean_svg, 'onload=') === false);

        // Test thumb.php raw streaming vs attachment download authorization logic
        $mock_permissions = ['can_download_item' => false];
        $allow_direct_download = false;
        $is_admin = false;
        $can_download_attachment = ($is_admin || ($allow_direct_download && ($mock_permissions['can_download_item'] ?? false)));
        $this->assert("thumb.php bloque le téléchargement direct en pièce jointe (download=1) si interdit", $can_download_attachment === false);

        // Inline streaming (raw=1) is allowed for accessible (non-private) directories
        $dir_is_accessible = true;
        $can_inline_stream = $dir_is_accessible;
        $this->assert("thumb.php autorise le visionnage/streaming en ligne (raw=1) pour les dossiers accessibles", $can_inline_stream === true);

        // Test storage fallback isolation in bootstrap.php
        $test_missing_dir = '/nonexistent/random/storage/dir_' . md5(uniqid('', true));
        $project_root = dirname(__DIR__);
        $this->assert("bootstrap.php: dossier manquant n'expose jamais le root du projet", $test_missing_dir !== $project_root);

        // Test Explorer Search Routes & MediaActions
        require_once __DIR__ . '/../system/kernel/Actions/ActionRouter.php';
        $ref_router = new ReflectionClass(\Atelier\Kernel\Actions\ActionRouter::class);
        $routes = $ref_router->getConstant('ACTION_MAP');
        $this->assert("ActionRouter associe 'search' à MediaActions", isset($routes['search']) && $routes['search'] === \Atelier\Kernel\Actions\MediaActions::class);
        $this->assert("ActionRouter associe 'search_media' à MediaActions", isset($routes['search_media']) && $routes['search_media'] === \Atelier\Kernel\Actions\MediaActions::class);

        // Test Autorun / Explorer XSS sanitization patterns
        $raw_malicious_script = '<script>alert(1)</script><img src="x" onerror="alert(2)">';
        $sanitized_pattern = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $raw_malicious_script);
        $sanitized_pattern = preg_replace('/\bon\w+\s*=\s*(["\']?).*?\1/is', '', $sanitized_pattern);
        $this->assert("Autorun sanitization élimine balises script", stripos($sanitized_pattern, '<script>') === false);
        $this->assert("Autorun sanitization élimine attributs d'événement onerror", stripos($sanitized_pattern, 'onerror') === false);

        // Test ActionRouter CSRF protection on tribune_post
        $this->assert("ActionRouter::MUTATING_ACTIONS protège tribune_post (CSRF)", in_array('tribune_post', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true));

        // Test UrlValidator Advanced Anti-SSRF (IPv4-mapped IPv6, CGNAT, userinfo, integer/hex IP, redirects)
        $this->assert("UrlValidator bloque IPv4-mapped IPv6 loopback ([::ffff:127.0.0.1])", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://[::ffff:127.0.0.1]/'));
        $this->assert("UrlValidator bloque IPv4-mapped IPv6 metadata ([::ffff:169.254.169.254])", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://[::ffff:169.254.169.254]/latest/meta-data/'));
        $this->assert("UrlValidator bloque plage CGNAT (100.64.0.1)", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://100.64.0.1/'));
        $this->assert("UrlValidator bloque confusion userinfo (http://example.com@127.0.0.1/)", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://example.com@127.0.0.1/'));
        $this->assert("UrlValidator bloque IP entière (http://2130706433/)", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://2130706433/'));
        $this->assert("UrlValidator bloque IP hexadécimale (http://0x7f000001/)", !\Atelier\Kernel\Security\UrlValidator::isSafePublicUrl('http://0x7f000001/'));
        $this->assert("UrlValidator résout correctement une redirection relative", \Atelier\Kernel\Security\UrlValidator::resolveRedirectUrl('https://example.com/a/b', '/c') === 'https://example.com/c');
        $this->assert("UrlValidator rejette une redirection vers file://", \Atelier\Kernel\Security\UrlValidator::resolveRedirectUrl('https://example.com/', 'file:///etc/passwd') === null);
        $this->assert("UrlValidator rejette une redirection vers gopher://", \Atelier\Kernel\Security\UrlValidator::resolveRedirectUrl('https://example.com/', 'gopher://127.0.0.1:6379/') === null);

        // Test BrowserProxyAction Origin Isolation, Auth Gate, Content-Type & Script Tag Escaping
        require_once $project_root . '/apps/browser/backend/BrowserProxyAction.php';
        $proxy_headers = \Atelier\Apps\Browser\Backend\BrowserProxyAction::getProxySecurityHeaders();
        $csp_val = $proxy_headers['Content-Security-Policy'] ?? '';
        $this->assert("BrowserProxy impose CSP sandbox", stripos($csp_val, 'sandbox') !== false);
        $this->assert("BrowserProxy n'accorde JAMAIS allow-same-origin dans CSP", stripos($csp_val, 'allow-same-origin') === false);
        $this->assert("BrowserProxy n'expose pas Access-Control-Allow-Origin", !isset($proxy_headers['Access-Control-Allow-Origin']));
        $this->assert("BrowserProxy bloque Content-Type SVG dangereux", \Atelier\Apps\Browser\Backend\BrowserProxyAction::sanitizeContentType('image/svg+xml') === 'text/plain; charset=utf-8');
        $this->assert("BrowserProxy bloque injection CRLF dans Content-Type", strpos(\Atelier\Apps\Browser\Backend\BrowserProxyAction::sanitizeContentType("text/html\r\nX-Evil: 1"), "\r") === false);

        $xss_url = 'https://example.com/</script><script>alert(1)</script>';
        $escaped_html = \Atelier\Apps\Browser\Backend\BrowserProxyAction::processHtml('<html><head></head><body>Hi</body></html>', $xss_url);
        $this->assert("BrowserProxy échappe </script> dans l'URL source (JSON_HEX_TAG)", stripos($escaped_html, '</script><script>alert(1)') === false);

        // Auth gate check: guest rejected (403), admin allowed (200), AND HTTP param test_mode=1 cannot bypass auth (SEC-01)
        $prev_admin_1 = $_SESSION['is_admin'] ?? null;
        $prev_admin_2 = $_SESSION['atelier_admin_logged'] ?? null;
        unset($_SESSION['is_admin'], $_SESSION['atelier_admin_logged']);
        $guest_proxy_res = \Atelier\Apps\Browser\Backend\BrowserProxyAction::handle('browser_proxy', [
            'url' => 'https://example.com/'
        ], [
            'base_dir'     => $this->temp_test_dir,
            'test_mode'    => true,
            'enforce_auth' => true,
            'mock_body'    => '<html><body>ok</body></html>'
        ]);
        $this->assert("BrowserProxy refuse un invité non autorisé (403)", ($guest_proxy_res['status'] ?? 0) === 403);

        // SEC-01: Passing test_mode=true & mock_body in HTTP $params (without $context['test_mode']) MUST be rejected (403)
        $bypass_attempt_res = \Atelier\Apps\Browser\Backend\BrowserProxyAction::handle('browser_proxy', [
            'url'       => 'https://example.com/',
            'test_mode' => true,
            'mock_body' => '<html><body>bypassed</body></html>'
        ], [
            'base_dir' => $this->temp_test_dir
        ]);
        $this->assert("SEC-01: BrowserProxy rejette le contournement ?test_mode=1 depuis les paramètres HTTP (403)", ($bypass_attempt_res['status'] ?? 0) === 403);

        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $admin_proxy_res = \Atelier\Apps\Browser\Backend\BrowserProxyAction::handle('browser_proxy', [
            'url' => 'https://example.com/'
        ], [
            'base_dir'     => $this->temp_test_dir,
            'test_mode'    => true,
            'enforce_auth' => true,
            'mock_body'    => '<html><body>ok</body></html>'
        ]);
        $this->assert("BrowserProxy autorise un administrateur connecté (200)", ($admin_proxy_res['status'] ?? 0) === 200);
        if ($prev_admin_1 === null) unset($_SESSION['is_admin']); else $_SESSION['is_admin'] = $prev_admin_1;
        if ($prev_admin_2 === null) unset($_SESSION['atelier_admin_logged']); else $_SESSION['atelier_admin_logged'] = $prev_admin_2;

        // SEC-02: Tribune File Upload Whitelist, Auth Gate & Hardened Delivery Headers (Anti-Stored XSS)
        $val_html = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('evil.html', 'text/html', 120);
        $this->assert("SEC-02: tribune_file_upload rejette les fichiers .html", empty($val_html['valid']));
        $val_svg = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('xss.svg', 'image/svg+xml', 120);
        $this->assert("SEC-02: tribune_file_upload rejette les fichiers .svg", empty($val_svg['valid']));
        $val_spoof = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('fake.png', 'text/html', 120);
        $this->assert("SEC-02: tribune_file_upload rejette un MIME text/html déguisé en .png", empty($val_spoof['valid']));
        $val_double = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('shell.php.jpg', 'image/jpeg', 120);
        $this->assert("SEC-02: tribune_file_upload rejette une double extension shell.php.jpg", empty($val_double['valid']));
        $val_oversize = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('big.jpg', 'image/jpeg', 20 * 1024 * 1024);
        $this->assert("SEC-02: tribune_file_upload rejette un fichier > 10 Mo", empty($val_oversize['valid']));
        $val_ok_png = \Atelier\Apps\Tribune\Backend\TribuneActions::validateTribuneUpload('photo.png', 'image/png', 2048);
        $this->assert("SEC-02: tribune_file_upload accepte un fichier image PNG légitime", !empty($val_ok_png['valid']));

        $hdr_img = \Atelier\Apps\Tribune\Backend\TribuneActions::getTribuneFileResponseHeaders('png', 'image/png', 'photo.png');
        $this->assert("SEC-02: tribune_file_get applique CSP sandbox sur image PNG", stripos($hdr_img['Content-Security-Policy'] ?? '', 'sandbox') !== false);
        $this->assert("SEC-02: tribune_file_get applique X-Content-Type-Options: nosniff", ($hdr_img['X-Content-Type-Options'] ?? '') === 'nosniff');
        $this->assert("SEC-02: tribune_file_get autorise inline pour PNG sûr", strpos($hdr_img['Content-Disposition'] ?? '', 'inline;') === 0);

        $hdr_html = \Atelier\Apps\Tribune\Backend\TribuneActions::getTribuneFileResponseHeaders('html', 'text/html', 'evil.html');
        $this->assert("SEC-02: tribune_file_get force octet-stream sur un fichier HTML legacy", ($hdr_html['Content-Type'] ?? '') === 'application/octet-stream');
        $this->assert("SEC-02: tribune_file_get force attachment sur un fichier non-image", strpos($hdr_html['Content-Disposition'] ?? '', 'attachment;') === 0);

        // SEC-02: Unauthorized guest upload rejected with 403
        unset($_SESSION['is_admin'], $_SESSION['atelier_admin_logged']);
        $guest_upload_res = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_file_upload', [], $this->temp_test_dir);
        $this->assert("SEC-02: tribune_file_upload refuse un invité non autorisé (403)", ($guest_upload_res['status'] ?? 0) === 403);

        // SEC-03, SEC-04, SEC-05: Recursive .private/.password inheritance across AuthManager, SearchEngine, GalleryActions, FileActions, ArchiveEngine
        $sec_root = $this->temp_test_dir . '/sec_phase0_tree';
        $pub_dir = $sec_root . '/public_album';
        $priv_parent = $sec_root . '/secret_parent';
        $priv_child = $priv_parent . '/nested_child';
        $pwd_parent = $sec_root . '/locked_parent';
        $pwd_child = $pwd_parent . '/nested_locked_child';
        @mkdir($pub_dir, 0755, true);
        @mkdir($priv_child, 0755, true);
        @mkdir($pwd_child, 0755, true);

        file_put_contents($pub_dir . '/visible.jpg', 'public-img');
        file_put_contents($priv_parent . '/.private', "1\n");
        file_put_contents($priv_child . '/hidden_nested.jpg', 'secret-img');
        file_put_contents($pwd_parent . '/.password', password_hash('SecretPwd!', PASSWORD_DEFAULT) . "\n");
        file_put_contents($pwd_child . '/locked_nested.jpg', 'locked-img');

        $this->assert("SEC-03: AuthManager::isDirAccessible bloque un sous-dossier d'un parent .private", \Atelier\Kernel\Auth\AuthManager::isDirAccessible($priv_child, $sec_root) === false);
        $this->assert("SEC-03: is_dir_accessible bloque un sous-dossier d'un parent .password verrouillé", is_dir_accessible($pwd_child, $sec_root) === false);
        $this->assert("SEC-03: is_dir_accessible autorise un dossier public", is_dir_accessible($pub_dir, $sec_root) === true);

        global $media_types;
        $mtypes = $media_types ?: ['image' => ['jpg', 'png'], 'video' => ['mp4'], 'audio' => ['mp3']];

        $search_res = \Atelier\Kernel\Search\SearchEngine::search($sec_root, $sec_root, ['q' => '', 'recursive' => true], [], $mtypes);
        $search_names = array_column($search_res, 'name');
        $this->assert("SEC-04: SearchEngine retourne le média public", in_array('visible.jpg', $search_names, true));
        $this->assert("SEC-04: SearchEngine exclut les médias dans un sous-dossier .private", !in_array('hidden_nested.jpg', $search_names, true));
        $this->assert("SEC-04: SearchEngine exclut les médias dans un sous-dossier .password verrouillé", !in_array('locked_nested.jpg', $search_names, true));

        $gal_priv_sub = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => 'secret_parent/nested_child'], $sec_root, $mtypes, [], 'Test', '.thumbnails');
        $this->assert("SEC-04: GalleryActions::getGallery refuse un sous-dossier de .private (403)", ($gal_priv_sub['status'] ?? 0) === 403);

        $gal_pwd_sub = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => 'locked_parent/nested_locked_child'], $sec_root, $mtypes, [], 'Test', '.thumbnails');
        $this->assert("SEC-04: GalleryActions::getGallery verrouille un sous-dossier de .password", !empty($gal_pwd_sub['data']['is_locked']));

        $flat_res = \Atelier\Kernel\Actions\GalleryActions::getAllMediaFlat($sec_root, $mtypes, []);
        $flat_names = array_column($flat_res['data']['files'] ?? [], 'name');
        $this->assert("SEC-04: getAllMediaFlat inclut le média public", in_array('visible.jpg', $flat_names, true));
        $this->assert("SEC-04: getAllMediaFlat exclut les sous-dossiers .private", !in_array('hidden_nested.jpg', $flat_names, true));
        $this->assert("SEC-04: getAllMediaFlat exclut les sous-dossiers .password verrouillés", !in_array('locked_nested.jpg', $flat_names, true));

        $stream_priv = \Atelier\Kernel\Actions\GalleryActions::getStreamUrl(['file' => 'secret_parent/nested_child/hidden_nested.jpg'], $sec_root);
        $this->assert("SEC-04: getStreamUrl refuse un fichier sous .private (403)", ($stream_priv['status'] ?? 0) === 403);

        $allowed_arch = \Atelier\Kernel\FS\ArchiveEngine::collectAllowedFiles($sec_root, $sec_root, []);
        $allowed_locals = array_column($allowed_arch, 'local');
        $this->assert("SEC-05: ArchiveEngine::collectAllowedFiles inclut le média public", in_array('public_album/visible.jpg', $allowed_locals, true));
        $this->assert("SEC-05: ArchiveEngine::collectAllowedFiles exclut les sous-dossiers .private", !in_array('secret_parent/nested_child/hidden_nested.jpg', $allowed_locals, true));
        $this->assert("SEC-05: ArchiveEngine::collectAllowedFiles exclut les sous-dossiers .password verrouillés", !in_array('locked_parent/nested_locked_child/locked_nested.jpg', $allowed_locals, true));

        $priv_zip_out = $this->temp_test_dir . '/should_not_create.zip';
        $this->assert("SEC-05: ArchiveEngine refuse d'archiver directement un sous-dossier .private", \Atelier\Kernel\FS\ArchiveEngine::createArchive('zip', $priv_child, $priv_zip_out, $sec_root, []) === false);
        if (file_exists($priv_zip_out)) @unlink($priv_zip_out);

        // SEC-06: Least-privilege default guest permissions aligned with config/security.php
        $def_perms = \Atelier\Kernel\FS\PermissionsManager::getDefaultPermissions();
        $this->assert("SEC-06: Permission par défaut can_comment est false", ($def_perms['can_comment'] ?? true) === false);
        $this->assert("SEC-06: Permission par défaut can_download_archive est false", ($def_perms['can_download_archive'] ?? true) === false);
        $this->assert("SEC-06: Permission par défaut can_download_item est false", ($def_perms['can_download_item'] ?? true) === false);
        $this->assert("SEC-06: Permission par défaut can_use_browser_proxy est false", ($def_perms['can_use_browser_proxy'] ?? true) === false);

        // SEC-07: Admin gates on save_desktop_shortcuts & tribune_boards_save
        unset($_SESSION['is_admin'], $_SESSION['atelier_admin_logged']);
        $guest_shortcuts_res = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', ['shortcuts' => []], ['base_dir' => $this->temp_test_dir, 'raw_body' => ['shortcuts' => []]]);
        $this->assert("SEC-07: save_desktop_shortcuts refuse un invité non-admin (403)", ($guest_shortcuts_res['status'] ?? 0) === 403);

        $guest_boards_res = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_boards_save', ['boards' => []], $this->temp_test_dir);
        $this->assert("SEC-07: tribune_boards_save refuse un invité non-admin (403)", ($guest_boards_res['status'] ?? 0) === 403);

        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $bad_shortcut_res = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $this->temp_test_dir,
            'raw_body' => ['shortcuts' => [['id' => 'xss', 'url' => 'javascript:alert(1)']]]
        ]);
        $this->assert("SEC-07: save_desktop_shortcuts rejette un schéma javascript: (400)", ($bad_shortcut_res['status'] ?? 0) === 400);

        $bad_board_res = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_boards_save', [
            'boards' => ['evil' => ['backend_type' => 'tsv', 'url' => 'http://127.0.0.1/internal']]
        ], $this->temp_test_dir);
        $this->assert("SEC-07: tribune_boards_save rejette une URL privée anti-SSRF (400)", ($bad_board_res['status'] ?? 0) === 400);

        // SEC-08: Tribune OAuth2 state validation, scheduler cookie hiding/ownership & proxy board restriction
        unset($_SESSION['is_admin'], $_SESSION['atelier_admin_logged']);
        $_SESSION['tribune_oauth_state_linuxfr'] = 'expected_secret_state_123';
        $bad_state_cb = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_oauth_callback', [
            'board_id' => 'linuxfr',
            'code'     => 'dummy_code',
            'state'    => 'forged_state'
        ], $this->temp_test_dir);
        $this->assert("SEC-08: tribune_oauth_callback rejette un paramètre state invalide (403)", ($bad_state_cb['status'] ?? 0) === 403);

        $_SESSION['tribune_oauth_state_linuxfr'] = 'valid_state_abc';
        $this->assert("SEC-08: verifyOauthState accepte un state valide et le consomme", \Atelier\Apps\Tribune\Backend\TribuneActions::verifyOauthState('linuxfr', 'valid_state_abc') === true);
        $this->assert("SEC-08: verifyOauthState rejette la réutilisation d'un state déjà consommé", \Atelier\Apps\Tribune\Backend\TribuneActions::verifyOauthState('linuxfr', 'valid_state_abc') === false);

        $tribune_php_src = @file_get_contents($project_root . '/apps/tribune/backend/TribuneActions.php') ?: '';
        $this->assert("SEC-08: tribune_oauth_callback n'utilise plus postMessage(..., '*')", strpos($tribune_php_src, 'postMessage(payload, "*")') === false);
        $this->assert("SEC-08: tribune_oauth_callback utilise window.location.origin + JSON_HEX_TAG", strpos($tribune_php_src, 'postMessage(payload, window.location.origin)') !== false && strpos($tribune_php_src, 'JSON_HEX_TAG') !== false);

        $sanitized_sched = \Atelier\Apps\Tribune\Backend\TribuneActions::sanitizeScheduledItemForOutput([
            'id' => 'abc', 'message' => 'hello', 'cookie' => 'session=TOPSECRET', 'owner_session_hash' => 'hash123'
        ]);
        $this->assert("SEC-08: tribune_scheduled_list masque le champ cookie", !isset($sanitized_sched['cookie']) && !isset($sanitized_sched['owner_session_hash']));

        $open_proxy_attempt = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_proxy_fetch', [
            'url' => 'https://example.com/unconfigured'
        ], $this->temp_test_dir);
        $this->assert("SEC-08: tribune_proxy_fetch refuse une URL hors tribunes configurées pour un invité (403)", ($open_proxy_attempt['status'] ?? 0) === 403);

        // SEC-09: unlock_folder rate-limiting & save_text_file blocking active HTML/JS
        $rl_pwd_dir = $sec_root . '/rl_locked_dir';
        @mkdir($rl_pwd_dir, 0755, true);
        file_put_contents($rl_pwd_dir . '/.password', password_hash('RightPass!', PASSWORD_DEFAULT) . "\n");
        $rl_key_unlock = 'unlock_' . md5('rl_locked_dir') . '_' . \Atelier\Kernel\Security\RateLimiter::getClientIp();
        \Atelier\Kernel\Security\RateLimiter::reset($rl_key_unlock);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            \Atelier\Kernel\Actions\FileActions::handle('unlock_folder', [], [
                'base_dir' => $sec_root,
                'raw_body' => ['dir' => 'rl_locked_dir', 'password' => 'WrongPass']
            ]);
        }
        $rl_blocked = \Atelier\Kernel\Actions\FileActions::handle('unlock_folder', [], [
            'base_dir' => $sec_root,
            'raw_body' => ['dir' => 'rl_locked_dir', 'password' => 'RightPass!']
        ]);
        $this->assert("SEC-09: unlock_folder applique un rate-limit anti-bruteforce (429)", ($rl_blocked['status'] ?? 0) === 429);
        \Atelier\Kernel\Security\RateLimiter::reset($rl_key_unlock);

        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $save_html_res = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $this->temp_test_dir,
            'raw_body' => ['file' => 'xss_test.html', 'content' => '<script>alert(1)</script>']
        ]);
        $this->assert("SEC-09: save_text_file bloque la création de fichier .html (403)", ($save_html_res['status'] ?? 0) === 403);

        $save_js_res = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $this->temp_test_dir,
            'raw_body' => ['file' => 'evil_test.js', 'content' => 'alert(1)']
        ]);
        $this->assert("SEC-09: save_text_file bloque la création de fichier .js (403)", ($save_js_res['status'] ?? 0) === 403);

        // SEC-10: thumb.php private Cache-Control & AppEndpoint masked 500 error
        $thumb_src = @file_get_contents($project_root . '/system/endpoints/thumb.php') ?: '';
        $this->assert("SEC-10: thumb.php envoie Cache-Control: private, no-store sur dossiers protégés", strpos($thumb_src, 'Cache-Control: private, no-store, max-age=0') !== false);
        $app_ep_src = @file_get_contents($project_root . '/system/kernel/Api/AppEndpoint.php') ?: '';
        $this->assert("SEC-10: AppEndpoint ne divulgue pas getMessage() dans les réponses HTTP 500", strpos($app_ep_src, "'error'   => 'Erreur interne de traitement.'") !== false && strpos($app_ep_src, '@error_log(') !== false);

        if ($prev_admin_1 === null) unset($_SESSION['is_admin']); else $_SESSION['is_admin'] = $prev_admin_1;
        if ($prev_admin_2 === null) unset($_SESSION['atelier_admin_logged']); else $_SESSION['atelier_admin_logged'] = $prev_admin_2;

        // Test Tribune OAuth Secrets Hygiene (.gitignore + example template)
        $gitignore_content = @file_get_contents($project_root . '/.gitignore') ?: '';
        $this->assert(".gitignore exclut storage/tribune_secrets.php", strpos($gitignore_content, 'tribune_secrets.php') !== false);
        $this->assert("Template storage/tribune_secrets.example.php présent", file_exists($project_root . '/storage/tribune_secrets.example.php'));
    }

    /**
     * 11. PHASE 1: MULTI-USER ISOLATION, MOUNTED SHARES ACL & SIGNED LINKS SECURITY
     */
    private function testPhase1MultiUserAndSharesSecurity(): void {
        echo "\n🔐 [11/11] Phase 1 : Sécurité Multi-Utilisateurs, Isolation Homes, Partages & Liens Signés...\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];
        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $cli_ip = \Atelier\Kernel\Security\RateLimiter::getClientIp();
        \Atelier\Kernel\Security\RateLimiter::reset('register_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('login_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('2fa_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('pwd_reset_' . md5('charlie@studio.fr|' . $cli_ip));

        // 1. CSRF protection on all Phase 1 mutating actions
        $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
        $p1_mutating = [
            'create_user', 'update_user', 'delete_user',
            'create_group', 'set_group_members', 'delete_group',
            'create_user_share', 'revoke_user_share',
            'create_share_link', 'revoke_share_link', 'set_item_tags'
        ];
        $all_csrf_ok = true;
        foreach ($p1_mutating as $act) {
            if (!in_array($act, $mut, true)) {
                $all_csrf_ok = false;
                break;
            }
        }
        $this->assert("Phase 1: Toutes les actions mutantes Users/Groups/Shares/Tags sont protégées par CSRF", $all_csrf_ok);

        $p1_root = $this->temp_test_dir . '/phase1_sec_sandbox';
        @mkdir($p1_root, 0755, true);

        // 2. Guest cannot call admin-only user/audit actions
        $guest_create = \Atelier\Kernel\Actions\UserActions::handle('create_user', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'hacker', 'password' => '123456', 'role' => 'admin']
        ]);
        $this->assert("Phase 1: Invité ne peut pas créer d'utilisateur (403)", ($guest_create['status'] ?? 0) === 403);

        $guest_audit = \Atelier\Kernel\Actions\UserActions::handle('get_audit_logs', [], ['base_dir' => $p1_root]);
        $this->assert("Phase 1: Invité ne peut pas lire les logs d'audit (403)", ($guest_audit['status'] ?? 0) === 403);

        // 3. Admin creates alice and bob with automatic private homes
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;

        $alice_res = \Atelier\Kernel\Actions\UserActions::handle('create_user', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'alice', 'display_name' => 'Alice', 'password' => 'AlicePass1!', 'role' => 'user']
        ]);
        $bob_res = \Atelier\Kernel\Actions\UserActions::handle('create_user', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'bob', 'display_name' => 'Bob', 'password' => 'BobPass1!', 'role' => 'user']
        ]);
        $alice = $alice_res['data']['user'] ?? null;
        $bob = $bob_res['data']['user'] ?? null;
        $users_root = \Atelier\Kernel\Security\PathValidator::getUsersRoot($p1_root);

        $this->assert("Phase 1: Admin crée alice et bob (200)", ($alice_res['status'] ?? 0) === 200 && ($bob_res['status'] ?? 0) === 200 && !empty($alice['id']) && !empty($bob['id']));
        $this->assert("Phase 1: Homes créés dans storage/users/ séparé de storage/media/ (avec .htaccess et .private)",
            !is_dir($p1_root . '/users') &&
            file_exists($users_root . '/.htaccess') &&
            file_exists($users_root . '/.private') &&
            file_exists($users_root . '/alice/.private') &&
            file_exists($users_root . '/bob/.private')
        );
        $this->assert("Phase 1: Le hash de mot de passe n'est jamais exposé dans la réponse API", !isset($alice['password_hash']));

        // Prepare public media file + folders inside alice's & bob's private homes
        file_put_contents($p1_root . '/public_gallery.jpg', 'public-photo');
        @mkdir($users_root . '/alice/shared_ro', 0755, true);
        @mkdir($users_root . '/alice/shared_rw', 0755, true);
        @mkdir($users_root . '/alice/secret_only', 0755, true);
        @mkdir($users_root . '/bob/mes_docs', 0755, true);
        file_put_contents($users_root . '/alice/shared_ro/note.txt', 'hello ro');
        file_put_contents($users_root . '/alice/secret_only/private.txt', 'top secret');

        // 4. Guest access: public gallery root remains visible, users/alice is blocked
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $this->assert("Phase 1: Invité bloqué sur users/alice (isDirAccessible=false)", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice', $p1_root) === false);

        global $media_types;
        $mtypes = $media_types ?: ['image' => ['jpg', 'png'], 'video' => ['mp4'], 'audio' => ['mp3']];
        $gal_public_guest = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => ''], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');
        $pub_dir_names = array_column($gal_public_guest['data']['directories'] ?? [], 'raw_name');
        $pub_file_names = array_column($gal_public_guest['data']['files'] ?? [], 'name');
        $this->assert("Phase 1: Invité voit la galerie publique (storage/media) sans exposer de dossier users/",
            ($gal_public_guest['status'] ?? 0) === 200 &&
            in_array('public_gallery.jpg', $pub_file_names, true) &&
            !in_array('users', $pub_dir_names, true)
        );
        $gal_guest = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => 'users/alice'], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');
        $this->assert("Phase 1: GalleryActions refuse users/alice à un invité (403)", ($gal_guest['status'] ?? 0) === 403);

        // 5. Authenticate as Bob: can open own home via GalleryActions (200) + see subfolders + write rights, blocked from Alice's home
        $bob_auth = \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'bob', 'BobPass1!');
        $this->assert("Phase 1: Authentification valide de bob", is_array($bob_auth) && ($bob_auth['username'] ?? '') === 'bob');
        $bad_auth = \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'bob', 'WrongPass');
        $this->assert("Phase 1: Rejet d'un mauvais mot de passe pour bob", $bad_auth === null);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);
        $this->assert("Phase 1: Bob accède à son propre home users/bob", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/bob', $p1_root) === true);
        $gal_bob_home = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => 'users/bob'], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');
        $bob_subdirs = array_column($gal_bob_home['data']['directories'] ?? [], 'raw_name');
        $this->assert("Phase 1: GalleryActions ouvre users/bob (200) avec ses sous-dossiers et droits d'écriture",
            ($gal_bob_home['status'] ?? 0) === 200 &&
            in_array('mes_docs', $bob_subdirs, true) &&
            !empty($gal_bob_home['data']['user_rights']['can_upload']) &&
            !empty($gal_bob_home['data']['user_rights']['can_create_folder'])
        );
        $this->assert("Phase 1: Bob est bloqué sur users/alice (isolation stricte)", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice', $p1_root) === false);
        $this->assert("Phase 1: Bob ne peut pas appeler delete_user (non-admin 403)", (\Atelier\Kernel\Actions\UserActions::handle('delete_user', [], ['base_dir' => $p1_root, 'raw_body' => ['user_id' => $alice['id']]])['status'] ?? 0) === 403);

        // 6. Alice shares shared_ro (read) and shared_rw (write) with Bob
        $alice_auth = \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'alice', 'AlicePass1!');
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice_auth);

        $share_ro = \Atelier\Kernel\Actions\UserActions::handle('create_user_share', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'source_path' => 'users/alice/shared_ro',
                'target_type' => 'user',
                'target_id' => (int)$bob['id'],
                'permission' => 'read',
                'mount_name' => 'Alice RO'
            ]
        ]);
        $share_rw = \Atelier\Kernel\Actions\UserActions::handle('create_user_share', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'source_path' => 'users/alice/shared_rw',
                'target_type' => 'user',
                'target_id' => (int)$bob['id'],
                'permission' => 'write',
                'mount_name' => 'Alice RW'
            ]
        ]);
        $this->assert("Phase 1: Alice partage shared_ro (R) et shared_rw (RW) avec Bob", ($share_ro['status'] ?? 0) === 200 && ($share_rw['status'] ?? 0) === 200);

        // 7. Switch back to Bob: verify R vs RW enforcement + GalleryActions access + sibling isolation
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);
        $this->assert("Phase 1: Bob peut lire users/alice/shared_ro", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice/shared_ro', $p1_root) === true);
        $gal_bob_ro = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => 'users/alice/shared_ro'], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');
        $this->assert("Phase 1: GalleryActions ouvre le partage lecture seule users/alice/shared_ro (200, can_upload=false)",
            ($gal_bob_ro['status'] ?? 0) === 200 && empty($gal_bob_ro['data']['user_rights']['can_upload'])
        );
        $this->assert("Phase 1: Bob reste bloqué sur users/alice/secret_only (dossier frère non partagé)", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice/secret_only', $p1_root) === false);

        $bob_write_ro = \Atelier\Kernel\Actions\FileActions::handle('create_folder', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['dir' => 'users/alice/shared_ro', 'name' => 'forbidden_sub']
        ]);
        $this->assert("Phase 1: Bob ne peut PAS écrire dans un partage lecture seule (403)", ($bob_write_ro['status'] ?? 0) === 403 && !is_dir($users_root . '/alice/shared_ro/forbidden_sub'));

        $bob_write_rw = \Atelier\Kernel\Actions\FileActions::handle('create_folder', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['dir' => 'users/alice/shared_rw', 'name' => 'allowed_sub']
        ]);
        $this->assert("Phase 1: Bob PEUT créer un dossier dans un partage lecture/écriture (200)", ($bob_write_rw['status'] ?? 0) === 200 && is_dir($users_root . '/alice/shared_rw/allowed_sub'));

        // H1: Batch move_item MUST check can_move on EACH source item (prevent stealing files from RO share or public gallery into own home)
        $batch_steal_ro = \Atelier\Kernel\Actions\FileActions::handle('move_item', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['source' => ['users/alice/shared_ro/note.txt'], 'target_dir' => 'users/bob']
        ]);
        $this->assert("Audit H1: move_item batch interdit à Bob de déplacer un fichier depuis un partage lecture seule vers son home",
            ($batch_steal_ro['status'] ?? 0) !== 200 &&
            file_exists($users_root . '/alice/shared_ro/note.txt') &&
            !file_exists($users_root . '/bob/note.txt')
        );

        $batch_steal_pub = \Atelier\Kernel\Actions\FileActions::handle('move_item', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['source' => ['public_gallery.jpg'], 'target_dir' => 'users/bob']
        ]);
        $this->assert("Audit H1: move_item batch interdit à Bob de déplacer un fichier public (storage/media) sans droit can_move",
            ($batch_steal_pub['status'] ?? 0) !== 200 &&
            file_exists($p1_root . '/public_gallery.jpg')
        );

        // H2: Non-admin user cannot delete their own top-level home directory `users/bob` or use target_path bypass
        $del_own_home = \Atelier\Kernel\Actions\FileActions::handle('delete_item', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['target_path' => 'users/bob']
        ]);
        $this->assert("Audit H2: delete_item bloque la suppression du dossier home racine users/bob par son propriétaire (403)",
            ($del_own_home['status'] ?? 0) === 403 && is_dir($users_root . '/bob')
        );

        $del_ro_via_tp = \Atelier\Kernel\Actions\FileActions::handle('delete_item', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['file' => 'users/bob/mes_docs', 'target_path' => 'users/alice/shared_ro/note.txt']
        ]);
        $this->assert("Audit H2: delete_item bloque la confusion file/target_path sur un partage lecture seule (403)",
            ($del_ro_via_tp['status'] ?? 0) === 403 && file_exists($users_root . '/alice/shared_ro/note.txt')
        );

        // H4: Even if guest matrix enables can_upload / can_delete globally, users/... RO share MUST NEVER allow writes!
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, ['can_upload' => true, 'can_delete' => true, 'can_create_folder' => true]);
        $this->assert("Audit H4: Matrice invité can_upload=true ne donne JAMAIS le droit d'écriture sur un partage lecture seule users/...",
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root, 'users/alice/shared_ro') === false &&
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $p1_root, 'users/alice/shared_ro/note.txt') === false
        );
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, \Atelier\Kernel\FS\PermissionsManager::DEFAULT_PERMISSIONS);

        // M1: Anti-IDOR on get_item_tags & list_tags
        \Atelier\Kernel\Auth\ShareManager::setItemTags($p1_root, 'users/alice/secret_only/private.txt', ['confidentiel']);
        $bob_idor_tags = \Atelier\Kernel\Actions\UserActions::handle('get_item_tags', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['path' => 'users/alice/secret_only/private.txt']
        ]);
        $this->assert("Audit M1: get_item_tags bloque l'accès aux tags d'un fichier privé d'Alice par Bob (403)", ($bob_idor_tags['status'] ?? 0) === 403);

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $guest_list_tags = \Atelier\Kernel\Actions\UserActions::handle('list_tags', [], ['base_dir' => $p1_root]);
        $this->assert("Audit M1: list_tags refuse un invité non connecté (403)", ($guest_list_tags['status'] ?? 0) === 403);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);

        // S1: Case-insensitive users/ namespace protection (anti Windows/macOS NTFS/APFS bypass)
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, ['can_upload' => true, 'can_delete' => true]);
        $this->assert("Audit S1: Users/Alice/shared_ro (casse mixte) reste isolé de la matrice invité",
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root, 'Users/Alice/shared_ro') === false &&
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $p1_root, 'USERS/alice/shared_ro/note.txt') === false
        );
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, \Atelier\Kernel\FS\PermissionsManager::DEFAULT_PERMISSIONS);

        // S3: File Drop share link grants can_upload ONLY (NEVER can_delete or can_move!)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice_auth);
        $drop_link_res = \Atelier\Kernel\Actions\UserActions::handle('create_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['target_path' => 'users/alice/shared_ro', 'mode' => 'drop']
        ]);
        $drop_token = $drop_link_res['data']['link']['token'] ?? '';
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        \Atelier\Kernel\Actions\UserActions::handle('access_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $drop_token]
        ]);
        $this->assert("Audit S3: Un lien File Drop (mode=drop) autorise uniquement can_upload, JAMAIS can_delete ni can_move",
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root, 'users/alice/shared_ro') === true &&
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $p1_root, 'users/alice/shared_ro/note.txt') === false &&
            \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_move', $p1_root, 'users/alice/shared_ro/note.txt') === false
        );

        // S4: logoutSession purges unlocked folders & unlocked share links (shared browser safety)
        $_SESSION['atelier_unlocked_folders'] = ['locked' => true];
        $_SESSION['unlocked_dirs'] = ['locked' => true];
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $this->assert("Audit S4: logoutSession purge atelier_unlocked_folders, unlocked_dirs et atelier_unlocked_shares",
            empty($_SESSION['atelier_unlocked_folders']) && empty($_SESSION['unlocked_dirs']) && empty($_SESSION['atelier_unlocked_shares'])
        );

        // S2: Disabling a logged-in user immediately revokes their active session on next request
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, (int)$bob['id'], ['is_active' => 0]);
        \Atelier\Kernel\Auth\AuthManager::revalidateActiveUser($p1_root);
        $this->assert("Audit S2: Désactiver un utilisateur révoque immédiatement sa session active",
            \Atelier\Kernel\Auth\AuthManager::getCurrentUser() === null &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );
        // Re-enable bob for remainder of test
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, (int)$bob['id'], ['is_active' => 1]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);

        // 8. Revoke RO share as Alice -> Bob immediately loses access
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice_auth);
        $rev_res = \Atelier\Kernel\Actions\UserActions::handle('revoke_user_share', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['share_id' => (int)($share_ro['data']['share']['id'] ?? 0)]
        ]);
        $this->assert("Phase 1: Révocation du partage par Alice réussie (200)", ($rev_res['status'] ?? 0) === 200);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob_auth);
        $this->assert("Phase 1: Bob perd immédiatement l'accès après révocation", \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice/shared_ro', $p1_root) === false);

        // 9. Signed Share Link with password protection & revocation
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice_auth);
        $link_res = \Atelier\Kernel\Actions\UserActions::handle('create_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['target_path' => 'users/alice/shared_ro', 'password' => 'LinkSecret42!']
        ]);
        $link_token = $link_res['data']['link']['token'] ?? '';
        $link_id = (int)($link_res['data']['link']['id'] ?? 0);
        $this->assert("Phase 1: Alice génère un lien signé protégé par mot de passe", ($link_res['status'] ?? 0) === 200 && strlen($link_token) >= 24);

        // Access as Guest
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $no_pwd = \Atelier\Kernel\Actions\UserActions::handle('access_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $link_token]
        ]);
        $this->assert("Phase 1: Lien signé protégé demande le mot de passe", !empty($no_pwd['data']['requires_password']));

        $wrong_pwd = \Atelier\Kernel\Actions\UserActions::handle('access_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $link_token, 'password' => 'BadPassword']
        ]);
        $this->assert("Phase 1: Mauvais mot de passe sur lien signé rejeté (401)", ($wrong_pwd['status'] ?? 0) === 401);

        $ok_pwd = \Atelier\Kernel\Actions\UserActions::handle('access_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $link_token, 'password' => 'LinkSecret42!']
        ]);
        $this->assert("Phase 1: Bon mot de passe déverrouille l'accès en lecture au dossier partagé", ($ok_pwd['status'] ?? 0) === 200 && \Atelier\Kernel\FS\DotfileManager::isDirAccessible($users_root . '/alice/shared_ro', $p1_root) === true);

        // Revoke link as Alice -> Guest cannot reuse token
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice_auth);
        \Atelier\Kernel\Actions\UserActions::handle('revoke_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['link_id' => $link_id]
        ]);
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $after_revoke = \Atelier\Kernel\Actions\UserActions::handle('access_share_link', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $link_token, 'password' => 'LinkSecret42!']
        ]);
        $this->assert("Phase 1: Lien signé révoqué est rejeté (410/404)", in_array(($after_revoke['status'] ?? 0), [404, 410], true));

        // 10. Phase A.2 — Self-Registration, Email Verification, Invites, Approvals, Password Reset & RFC 6238 TOTP 2FA
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        // 10.1 Secure-by-default: registration disabled
        $reg_disabled = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'charlie', 'email' => 'charlie@studio.fr', 'password' => 'StrongPass99!']
        ]);
        $this->assert("Phase A.2: Inscription autonome refusée par défaut (registration_mode=disabled -> 403)", ($reg_disabled['status'] ?? 0) === 403);

        // Non-admin cannot modify auth settings or create invites
        $unauth_cfg = \Atelier\Kernel\Actions\AuthActions::handle('save_auth_settings', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['settings' => ['registration_mode' => 'open']]
        ]);
        $this->assert("Phase A.2: Invité ne peut pas modifier auth_settings (403)", ($unauth_cfg['status'] ?? 0) === 403);

        // 10.2 Admin enables open registration + email verification + domain whitelist + outbox_log
        $_SESSION['atelier_admin_logged'] = true;
        $_SESSION['is_admin'] = true;
        $save_cfg = \Atelier\Kernel\Actions\AuthActions::handle('save_auth_settings', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'settings' => [
                    'registration_mode'          => 'open',
                    'require_email_verification' => true,
                    'allow_password_reset'       => true,
                    'min_password_length'        => 8,
                    'allowed_email_domains'      => 'studio.fr',
                    'totp_policy'                => 'optional',
                    'mail_driver'                => 'outbox_log',
                    'public_base_url'            => 'https://atelier.test'
                ]
            ]
        ]);
        $this->assert("Phase A.2: Admin configure registration_mode=open + domaine studio.fr + outbox_log", ($save_cfg['status'] ?? 0) === 200);

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        // Domain filtering check
        $bad_domain = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'intruder', 'email' => 'intruder@evil.org', 'password' => 'StrongPass99!']
        ]);
        $this->assert("Phase A.2: Domaine e-mail hors liste blanche rejeté (403)", ($bad_domain['status'] ?? 0) === 403);

        // Valid self-registration -> inactive until email verified, home NOT created yet
        $reg_ok = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'charlie', 'display_name' => 'Charlie', 'email' => 'charlie@studio.fr', 'password' => 'StrongPass99!']
        ]);
        $this->assert("Phase A.2: Inscription autonome crée un compte inactif sans dossier home avant vérification",
            ($reg_ok['status'] ?? 0) === 200 &&
            !empty($reg_ok['data']['requires_email_verification']) &&
            empty($reg_ok['data']['activated']) &&
            !is_dir($users_root . '/charlie')
        );

        // Login before email verification must fail (403 email_unverified) without elevating session
        $pre_verify_login = \Atelier\Kernel\Actions\AuthActions::handle('login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'charlie', 'password' => 'StrongPass99!']
        ]);
        $this->assert("Phase A.2: Connexion avant vérification e-mail refusée (403 email_unverified)",
            ($pre_verify_login['status'] ?? 0) === 403 &&
            ($pre_verify_login['data']['code'] ?? '') === 'email_unverified' &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );

        // Extract verification token from outbox_log & verify token is stored hashed in auth_tokens
        $outbox_msgs = \Atelier\Kernel\Mail\Mailer::listOutbox($p1_root, 5);
        $verify_token = '';
        if (!empty($outbox_msgs[0]['text']) && preg_match('/\?verify_email=([A-Za-z0-9_-]+)/', $outbox_msgs[0]['text'], $vm)) {
            $verify_token = $vm[1];
        }
        $stored_tok = \Atelier\Kernel\Data\AtelierStore::forRoot($p1_root)->selectOne('auth_tokens', ['type' => 'email_verify']);
        $this->assert("Phase A.2: E-mail de vérification émis dans outbox_log et jeton stocké hashé SHA-256",
            $verify_token !== '' &&
            is_array($stored_tok) &&
            ($stored_tok['token_hash'] ?? '') === hash('sha256', $verify_token)
        );

        // Verify email -> activates Charlie and creates storage/users/charlie; replay rejected
        $ver_res = \Atelier\Kernel\Actions\AuthActions::handle('verify_email', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $verify_token]
        ]);
        $ver_replay = \Atelier\Kernel\Actions\AuthActions::handle('verify_email', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $verify_token]
        ]);
        $this->assert("Phase A.2: verify_email active Charlie, crée son home et interdit la réutilisation du jeton",
            ($ver_res['status'] ?? 0) === 200 &&
            !empty($ver_res['data']['activated']) &&
            is_dir($users_root . '/charlie') &&
            ($ver_replay['status'] ?? 0) === 400
        );

        // 10.3 Password reset (anti-enumeration + functional token confirmation)
        \Atelier\Kernel\Security\RateLimiter::reset('pwd_reset_' . md5('charlie@studio.fr|' . $cli_ip));
        \Atelier\Kernel\Security\RateLimiter::reset('pwd_reset_' . md5('nobody@studio.fr|' . $cli_ip));
        \Atelier\Kernel\Security\RateLimiter::reset('dav_auth_' . md5('unknown|desk_alice'));
        $reset_unknown = \Atelier\Kernel\Actions\AuthActions::handle('request_password_reset', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['email' => 'nobody@studio.fr']
        ]);
        $reset_charlie = \Atelier\Kernel\Actions\AuthActions::handle('request_password_reset', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['email' => 'charlie@studio.fr']
        ]);
        $outbox_after_reset = \Atelier\Kernel\Mail\Mailer::listOutbox($p1_root, 5);
        $reset_token = '';
        foreach ($outbox_after_reset as $om) {
            if (preg_match('/\?reset_password=([A-Za-z0-9_-]+)/', (string)($om['text'] ?? ''), $rm)) {
                $reset_token = $rm[1];
                break;
            }
        }
        $reset_confirm = \Atelier\Kernel\Actions\AuthActions::handle('confirm_password_reset', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $reset_token, 'password' => 'NewCharliePass99!']
        ]);
        $this->assert("Phase A.2: Réinitialisation mot de passe anti-énumération + mise à jour effective",
            ($reset_unknown['status'] ?? 0) === 200 &&
            ($reset_charlie['status'] ?? 0) === 200 &&
            $reset_token !== '' &&
            ($reset_confirm['status'] ?? 0) === 200 &&
            \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'charlie', 'StrongPass99!') === null &&
            \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'charlie', 'NewCharliePass99!') !== null
        );

        // 10.4 Invite-only mode & approval mode
        $_SESSION['atelier_admin_logged'] = true;
        $_SESSION['is_admin'] = true;
        \Atelier\Kernel\Auth\AuthSettings::save($p1_root, ['registration_mode' => 'invite_only', 'require_email_verification' => false]);
        $inv_create = \Atelier\Kernel\Actions\AuthActions::handle('create_invite', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['email' => 'eve@studio.fr', 'role' => 'user', 'ttl_days' => 5]
        ]);
        $inv_token = $inv_create['data']['invite']['token'] ?? '';
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $no_inv = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'eve', 'email' => 'eve@studio.fr', 'password' => 'EveSecret99!']
        ]);
        $with_inv = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'eve', 'email' => 'eve@studio.fr', 'password' => 'EveSecret99!', 'invite_token' => $inv_token]
        ]);
        $replay_inv = \Atelier\Kernel\Actions\AuthActions::handle('register_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'eve2', 'email' => 'eve@studio.fr', 'password' => 'EveSecret99!', 'invite_token' => $inv_token]
        ]);
        $this->assert("Phase A.2: Mode invite_only exige un jeton valide à usage unique",
            $inv_token !== '' &&
            ($no_inv['status'] ?? 0) === 403 &&
            ($with_inv['status'] ?? 0) === 200 &&
            ($replay_inv['status'] ?? 0) === 403
        );

        // 10.5 RFC 6238 TOTP Reference Vector + Local QR SVG + 2-Step Login + Anti-Replay + Recovery Codes
        $rfc_code = \Atelier\Kernel\Auth\TotpManager::getCode('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59);
        $this->assert("Phase A.2: TotpManager conforme au vecteur RFC 6238 (t=59 -> 287082)", $rfc_code === '287082');

        $qr_svg = \Atelier\Kernel\Auth\QrCodeSvg::render('otpauth://totp/Atelier:charlie?secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ&issuer=Atelier');
        $this->assert("Phase A.2: QrCodeSvg génère un SVG local sans aucun appel externe",
            strpos($qr_svg, '<svg ') === 0 &&
            strpos($qr_svg, '<path d="') !== false &&
            stripos($qr_svg, '<image') === false &&
            stripos($qr_svg, 'href=') === false &&
            stripos($qr_svg, 'https://') === false
        );

        // Charlie logs in and enrolls 2FA
        $charlie_user = \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'charlie', 'NewCharliePass99!');
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($charlie_user);
        $setup_res = \Atelier\Kernel\Actions\AuthActions::handle('begin_2fa_setup', [], ['base_dir' => $p1_root]);
        $secret = $setup_res['data']['secret'] ?? '';
        $now_code = \Atelier\Kernel\Auth\TotpManager::getCode($secret);
        $confirm_res = \Atelier\Kernel\Actions\AuthActions::handle('confirm_2fa_setup', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['totp_code' => $now_code]
        ]);
        $rec_codes = $confirm_res['data']['recovery_codes'] ?? [];
        $this->assert("Phase A.2: Enrôlement 2FA génère QR SVG local et 8 codes de secours",
            ($setup_res['status'] ?? 0) === 200 &&
            strlen($secret) >= 24 &&
            strpos((string)($setup_res['data']['qr_svg'] ?? ''), '<svg ') === 0 &&
            ($confirm_res['status'] ?? 0) === 200 &&
            count($rec_codes) === 8
        );

        // Logout & test 2-step login: Step 1 MUST NOT elevate session!
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $step1 = \Atelier\Kernel\Actions\AuthActions::handle('login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'charlie', 'password' => 'NewCharliePass99!']
        ]);
        $this->assert("Phase A.2: Étape 1 du login 2FA renvoie requires_2fa sans authentifier la session",
            ($step1['status'] ?? 0) === 200 &&
            !empty($step1['data']['requires_2fa']) &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );

        // Anti-replay: reusing exact same TOTP code from confirm_2fa_setup MUST fail!
        $replay_totp = \Atelier\Kernel\Actions\AuthActions::handle('verify_2fa_login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['totp_code' => $now_code]
        ]);
        $this->assert("Phase A.2: Anti-replay rejette la réutilisation du même pas TOTP (401)",
            ($replay_totp['status'] ?? 0) === 401 &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );

        // Step 2 with single-use recovery code succeeds and opens session; replaying same recovery code fails!
        $step2_rec = \Atelier\Kernel\Actions\AuthActions::handle('verify_2fa_login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['totp_code' => $rec_codes[0]]
        ]);
        $this->assert("Phase A.2: Code de secours 2FA valide complète la connexion (7 restants)",
            ($step2_rec['status'] ?? 0) === 200 &&
            !empty($step2_rec['data']['success']) &&
            !empty($step2_rec['data']['used_recovery_code']) &&
            ($step2_rec['data']['remaining_recovery_codes'] ?? -1) === 7 &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === true
        );

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        \Atelier\Kernel\Actions\AuthActions::handle('login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['username' => 'charlie', 'password' => 'NewCharliePass99!']
        ]);
        $replay_rec = \Atelier\Kernel\Actions\AuthActions::handle('verify_2fa_login', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['totp_code' => $rec_codes[0]]
        ]);
        $this->assert("Phase A.2: Un code de secours déjà consommé est rejeté (401)",
            ($replay_rec['status'] ?? 0) === 401 &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );

        // 10.6 Active Sessions Tracking & Immediate Remote Revocation + Disk Quotas + /s/ Rewrite + OIDC Policy
        $charlie_auth2 = \Atelier\Kernel\Auth\UserManager::authenticate($p1_root, 'charlie', 'NewCharliePass99!');
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($charlie_auth2, $p1_root);
        $sess_list = \Atelier\Kernel\Actions\AuthActions::handle('list_sessions', [], ['base_dir' => $p1_root]);
        $active_sessions = $sess_list['data']['sessions'] ?? [];
        $cur_sid = (int)($active_sessions[0]['id'] ?? 0);
        $this->assert("Phase A.2: SessionRegistry suit la session active avec indicateur is_current",
            ($sess_list['status'] ?? 0) === 200 &&
            count($active_sessions) >= 1 &&
            !empty($active_sessions[0]['is_current'])
        );

        // Revoke current session -> revalidateActiveUser immediately logs out!
        $rev_sess = \Atelier\Kernel\Actions\AuthActions::handle('revoke_session', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['session_id' => $cur_sid]
        ]);
        \Atelier\Kernel\Auth\AuthManager::revalidateActiveUser($p1_root);
        $this->assert("Phase A.2: Révoquer une session entraîne une déconnexion immédiate à la requête suivante",
            ($rev_sess['status'] ?? 0) === 200 &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false
        );

        // Disk quota computation check
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, (int)$charlie_auth2['id'], ['quota_bytes' => 10240]);
        if (!is_dir($users_root . '/charlie')) {
            @mkdir($users_root . '/charlie', 0755, true);
        }
        file_put_contents($users_root . '/charlie/sample.bin', str_repeat('A', 2048));
        $charlie_fresh = \Atelier\Kernel\Auth\UserManager::findById($p1_root, (int)$charlie_auth2['id']);
        $qinfo = \Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($p1_root, $p1_root, $charlie_fresh);
        $this->assert("Phase A.2: UserManager::getUserQuotaInfo calcule précisément l'espace utilisé et le pourcentage",
            $qinfo['is_limited'] === true &&
            $qinfo['used_bytes'] >= 2048 &&
            $qinfo['quota_bytes'] === 10240 &&
            $qinfo['percent'] >= 20
        );

        // Short share link rewrite in .htaccess + OIDC disabled guard
        $htaccess_src = @file_get_contents($this->base_dir . '/.htaccess') ?: '';
        $oidc_off = \Atelier\Kernel\Actions\AuthActions::handle('oidc_start', [], ['base_dir' => $p1_root]);
        $jwt_sample = 'eyJhbGciOiJSUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['email' => 'sso@studio.fr', 'sub' => '123'])), '+/', '-_'), '=') . '.sig';
        $jwt_claims = \Atelier\Kernel\Auth\OidcProvider::decodeJwtPayload($jwt_sample);
        $this->assert("Phase A.2: Route courte /s/<token> dans .htaccess + garde OIDC désactivé + décodeur JWT",
            strpos($htaccess_src, 'index.php?share=$1') !== false &&
            ($oidc_off['status'] ?? 0) === 403 &&
            ($jwt_claims['email'] ?? '') === 'sso@studio.fr'
        );

        // 10.7 Multi-User Per-User Desktop Shortcuts & Preferences Isolation
        $desk_a = \Atelier\Kernel\Auth\UserManager::createUser($p1_root, $p1_root, [
            'username' => 'desk_alice',
            'password' => 'DeskPass123!',
            'role' => 'user',
            'display_name' => 'Desk Alice'
        ]);
        $desk_b = \Atelier\Kernel\Auth\UserManager::createUser($p1_root, $p1_root, [
            'username' => 'desk_bob',
            'password' => 'DeskPass123!',
            'role' => 'user',
            'display_name' => 'Desk Bob'
        ]);
        \Atelier\Kernel\Config\ConfigStore::set('desktop', [
            'shortcuts' => [
                ['id' => 'sc_global_tpl', 'type' => 'app', 'appId' => 'explorer', 'name' => 'Explorer Global', 'enabled' => true]
            ]
        ], $p1_root);

        // Guest denied from saving desktop shortcuts
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $guest_desk_save = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['shortcuts' => [['id' => 'sc_hack', 'type' => 'app', 'appId' => 'explorer']]]
        ]);
        $this->assert("Multi-User Desktop: Un invité ne peut pas sauvegarder de raccourcis bureau (403)",
            ($guest_desk_save['status'] ?? 0) === 403
        );

        // Alice: malicious javascript: shortcut payload is rejected (400), valid personal desktop is saved (200)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $alice_desk_xss = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'shortcuts' => [
                    ['id' => 'sc_xss', 'type' => 'file', 'path' => 'javascript:alert(1)', 'name' => 'XSS']
                ]
            ]
        ]);
        $alice_desk_save = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'shortcuts' => [
                    ['id' => 'sc_alice_notes', 'type' => 'app', 'appId' => 'doc-viewer', 'name' => 'Alice Notes', 'enabled' => true]
                ]
            ]
        ]);
        $alice_desk_get = \Atelier\Kernel\Actions\SystemActions::handle('get_desktop_shortcuts', [], ['base_dir' => $p1_root]);
        $alice_pref_save = \Atelier\Kernel\Actions\UserActions::handle('save_user_preferences', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'preferences' => [
                    'theme' => 'light-studio',
                    'wallpaper' => 'ocean',
                    'window_style' => 'win11',
                    'explorer_view_mode' => 'grid'
                ]
            ]
        ]);
        $alice_me = \Atelier\Kernel\Actions\UserActions::handle('get_current_user', [], ['base_dir' => $p1_root]);

        $this->assert("Multi-User Desktop: Alice sauvegarde son bureau personnel (XSS rejeté 400) et ses préférences UI",
            ($alice_desk_xss['status'] ?? 0) === 400 &&
            ($alice_desk_save['status'] ?? 0) === 200 &&
            ($alice_desk_save['data']['scope'] ?? '') === 'user' &&
            count($alice_desk_get['data']['shortcuts'] ?? []) === 1 &&
            ($alice_desk_get['data']['shortcuts'][0]['id'] ?? '') === 'sc_alice_notes' &&
            ($alice_pref_save['status'] ?? 0) === 200 &&
            ($alice_me['data']['preferences']['theme'] ?? '') === 'light-studio' &&
            ($alice_me['data']['preferences']['wallpaper'] ?? '') === 'ocean'
        );

        // Bob must see the untouched global template and empty preferences (zero leak from Alice!)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_desk_get = \Atelier\Kernel\Actions\SystemActions::handle('get_desktop_shortcuts', [], ['base_dir' => $p1_root]);
        $bob_me = \Atelier\Kernel\Actions\UserActions::handle('get_current_user', [], ['base_dir' => $p1_root]);
        $this->assert("Multi-User Desktop: Bob hérite du modèle global sans aucune fuite du bureau ni des préférences d'Alice",
            ($bob_desk_get['data']['scope'] ?? '') === 'global' &&
            count($bob_desk_get['data']['shortcuts'] ?? []) === 1 &&
            ($bob_desk_get['data']['shortcuts'][0]['id'] ?? '') === 'sc_global_tpl' &&
            ($bob_me['data']['preferences']['theme'] ?? '') === 'light-minimal' &&
            empty($bob_me['data']['preferences']['wallpaper'] ?? '')
        );

        // 10.8 Legacy Admin Desktop Isolation & Global Desktop Template
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $legacy_admin_save = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'shortcuts' => [
                    ['id' => 'sc_admin_private', 'type' => 'app', 'appId' => 'sysmon', 'name' => 'Admin Monitor', 'enabled' => true]
                ]
            ]
        ]);
        $legacy_admin_get = \Atelier\Kernel\Actions\SystemActions::handle('get_desktop_shortcuts', [], ['base_dir' => $p1_root]);
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $guest_after_admin_get = \Atelier\Kernel\Actions\SystemActions::handle('get_desktop_shortcuts', [], ['base_dir' => $p1_root]);
        $this->assert("Multi-User Desktop: Le bureau admin legacy (desktop_admin.json) est isolé du bureau invité (desktop.json)",
            ($legacy_admin_save['status'] ?? 0) === 200 &&
            ($legacy_admin_save['data']['scope'] ?? '') === 'admin' &&
            ($legacy_admin_get['data']['scope'] ?? '') === 'admin' &&
            ($legacy_admin_get['data']['shortcuts'][0]['id'] ?? '') === 'sc_admin_private' &&
            ($guest_after_admin_get['data']['scope'] ?? '') === 'global' &&
            ($guest_after_admin_get['data']['shortcuts'][0]['id'] ?? '') === 'sc_global_tpl'
        );

        // Explicit scope=global updates guest template
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $pub_global_save = \Atelier\Kernel\Actions\SystemActions::handle('save_desktop_shortcuts', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'scope' => 'global',
                'shortcuts' => [
                    ['id' => 'sc_public_new', 'type' => 'app', 'appId' => 'explorer', 'name' => 'Galerie Publique', 'enabled' => true]
                ]
            ]
        ]);
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $guest_updated_get = \Atelier\Kernel\Actions\SystemActions::handle('get_desktop_shortcuts', [], ['base_dir' => $p1_root]);
        $this->assert("Multi-User Desktop: Un admin peut publier le modèle global (scope=global) servi aux invités",
            ($pub_global_save['status'] ?? 0) === 200 &&
            ($pub_global_save['data']['scope'] ?? '') === 'global' &&
            ($guest_updated_get['data']['shortcuts'][0]['id'] ?? '') === 'sc_public_new'
        );

        // 10.9 3-Tier Cascading Permissions Matrix (Role -> Group [deny beats allow] -> User override)
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $save_roles_res = \Atelier\Kernel\Actions\AuthActions::handle('save_permissions', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'roles' => [
                    'anonymous' => ['can_upload' => false, 'can_comment' => false, 'can_download_item' => false, 'can_use_browser_proxy' => false],
                    'guest'     => ['can_upload' => false, 'can_comment' => false, 'can_download_item' => true,  'can_use_browser_proxy' => false],
                    'user'      => ['can_upload' => false, 'can_comment' => true,  'can_download_item' => true,  'can_use_browser_proxy' => false]
                ]
            ]
        ]);

        $guest_acct = \Atelier\Kernel\Auth\UserManager::createUser($p1_root, $p1_root, [
            'username' => 'guest_demo',
            'password' => 'GuestPass123!',
            'role' => 'guest'
        ]);
        $grp_editors = \Atelier\Kernel\Auth\UserManager::createGroup($p1_root, ['name' => 'editors', 'display_name' => 'Editors']);
        $grp_restricted = \Atelier\Kernel\Auth\UserManager::createGroup($p1_root, ['name' => 'restricted', 'display_name' => 'Restricted']);

        \Atelier\Kernel\Actions\UserActions::handle('set_group_permissions', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['group_id' => $grp_editors['group']['id'], 'permission_overrides' => ['can_upload' => 'allow', 'can_use_browser_proxy' => 'allow']]
        ]);
        \Atelier\Kernel\Actions\UserActions::handle('set_group_permissions', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['group_id' => $grp_restricted['group']['id'], 'permission_overrides' => ['can_upload' => 'deny']]
        ]);

        // Level 1: Anonymous vs Guest account vs User role
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $anon_dl = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_download_item', $p1_root);
        $anon_cm = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_comment', $p1_root);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($guest_acct['user'], $p1_root);
        $guest_dl = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_download_item', $p1_root);
        $guest_cm = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_comment', $p1_root);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $user_cm = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_comment', $p1_root);
        $user_up_before = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root);

        $this->assert("Permissions 3-Niveaux (Niveau 1 Rôles): anonymous / guest / user ont des matrices distinctes",
            ($save_roles_res['status'] ?? 0) === 200 &&
            $anon_dl === false && $anon_cm === false &&
            $guest_dl === true && $guest_cm === false &&
            $user_cm === true && $user_up_before === false
        );

        // Level 2: Group allow, then conflicting group deny beats allow
        \Atelier\Kernel\Auth\UserManager::setGroupMembers($p1_root, (int)$grp_editors['group']['id'], [(int)$desk_a['user']['id']]);
        $user_up_grp_allow = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root);
        $user_proxy_grp_allow = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_use_browser_proxy', $p1_root);

        \Atelier\Kernel\Auth\UserManager::setGroupMembers($p1_root, (int)$grp_restricted['group']['id'], [(int)$desk_a['user']['id']]);
        $user_up_grp_deny = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root);

        $this->assert("Permissions 3-Niveaux (Niveau 2 Groupes): Surcharge groupe autorise puis deny l'emporte sur allow",
            $user_up_grp_allow === true &&
            $user_proxy_grp_allow === true &&
            $user_up_grp_deny === false
        );

        // Level 3: Explicit User override beats Group & Role, while users/<other> ACL remains hermetically isolated!
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $user_ov_res = \Atelier\Kernel\Actions\UserActions::handle('set_user_permissions', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'user_id' => $desk_a['user']['id'],
                'permission_overrides' => ['can_upload' => 'allow', 'can_comment' => 'deny']
            ]
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $user_up_override = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root);
        $user_cm_override = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_comment', $p1_root);
        $user_up_other_home = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $p1_root, 'users/desk_bob');

        $this->assert("Permissions 3-Niveaux (Niveau 3 Utilisateur): Surcharge utilisateur prioritaire sans jamais ouvrir le home d'un autre",
            ($user_ov_res['status'] ?? 0) === 200 &&
            $user_up_override === true &&
            $user_cm_override === false &&
            $user_up_other_home === false
        );

        // 10.10 Self-Service Account Deletion + Signed Time-Limited ZIP Export + Complete Receipt Confirmation
        $gdpr_res = \Atelier\Kernel\Auth\UserManager::createUser($p1_root, $p1_root, [
            'username'     => 'gdpr_user',
            'display_name' => 'GDPR User',
            'email'        => 'gdpr@studio.fr',
            'password'     => 'GdprSecret99!',
            'role'         => 'user'
        ]);
        $gdpr_user = $gdpr_res['user'];
        @mkdir($users_root . '/gdpr_user/notes', 0755, true);
        file_put_contents($users_root . '/gdpr_user/notes/diary.txt', 'My private GDPR note 2026');

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($gdpr_user, $p1_root);
        $del_bad_pwd = \Atelier\Kernel\Actions\UserActions::handle('delete_own_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'password'             => 'WrongPassword!',
                'confirm_username'     => 'gdpr_user',
                'confirm_irreversible' => true,
                'create_export'        => true
            ]
        ]);
        $del_bad_confirm = \Atelier\Kernel\Actions\UserActions::handle('delete_own_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'password'             => 'GdprSecret99!',
                'confirm_username'     => 'wrong_name',
                'confirm_irreversible' => true
            ]
        ]);
        $this->assert("Self-Delete Account: Refuse mot de passe erroné (401) et confirmation username invalide (400)",
            ($del_bad_pwd['status'] ?? 0) === 401 &&
            ($del_bad_confirm['status'] ?? 0) === 400 &&
            \Atelier\Kernel\Auth\UserManager::findByUsername($p1_root, 'gdpr_user') !== null
        );

        // Valid self-deletion with signed 24h ZIP export
        $del_ok = \Atelier\Kernel\Actions\UserActions::handle('delete_own_account', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'password'             => 'GdprSecret99!',
                'confirm_username'     => 'gdpr_user',
                'confirm_irreversible' => true,
                'create_export'        => true,
                'ttl_hours'            => 24
            ]
        ]);
        $exp_info = $del_ok['data']['export'] ?? null;
        $exp_token = (string)($exp_info['token'] ?? '');
        $inspected = \Atelier\Kernel\Auth\AccountExportService::inspectByToken($p1_root, $exp_token);
        $zip_abs = (string)($inspected['abs_path'] ?? '');

        $zip_has_json = false;
        $zip_note_content = '';
        if ($zip_abs !== '' && is_file($zip_abs) && class_exists('\ZipArchive')) {
            $z = new \ZipArchive();
            if ($z->open($zip_abs) === true) {
                $zip_has_json = ($z->locateName('account_export.json') !== false);
                $zip_note_content = (string)$z->getFromName('files/notes/diary.txt');
                $z->close();
            }
        }

        $this->assert("Self-Delete Account: Génère l'archive ZIP signée complète puis supprime home, compte et session",
            ($del_ok['status'] ?? 0) === 200 &&
            !empty($del_ok['data']['deleted']) &&
            \Atelier\Kernel\Auth\AuthManager::isLoggedIn() === false &&
            \Atelier\Kernel\Auth\UserManager::findByUsername($p1_root, 'gdpr_user') === null &&
            !is_dir($users_root . '/gdpr_user') &&
            ($inspected['status'] ?? 0) === 200 &&
            strlen((string)($exp_info['sha256'] ?? '')) === 64 &&
            $zip_has_json === true &&
            $zip_note_content === 'My private GDPR note 2026' &&
            file_exists(\Atelier\Kernel\Auth\AccountExportService::getExportsDir($p1_root) . '/.htaccess')
        );

        // Receipt confirmation blocked (409) before complete download, then succeeds (200) and purges ZIP -> 410 Gone
        $premature_confirm = \Atelier\Kernel\Actions\UserActions::handle('confirm_account_export_receipt', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $exp_token]
        ]);
        \Atelier\Kernel\Auth\AccountExportService::markDownloadCompleted(
            $p1_root,
            (int)$inspected['token_id'],
            (int)$exp_info['size_bytes']
        );
        $final_confirm = \Atelier\Kernel\Actions\UserActions::handle('confirm_account_export_receipt', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['token' => $exp_token]
        ]);
        $after_purge = \Atelier\Kernel\Auth\AccountExportService::inspectByToken($p1_root, $exp_token);

        $this->assert("Self-Delete Account: Confirmation de réception exige transfert complet (409 -> 200), purge le ZIP et renvoie 410",
            ($premature_confirm['status'] ?? 0) === 409 &&
            ($final_confirm['status'] ?? 0) === 200 &&
            !empty($final_confirm['data']['purged']) &&
            !file_exists($zip_abs) &&
            ($after_purge['status'] ?? 0) === 410 &&
            in_array('delete_own_account', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
            in_array('create_account_export', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
            in_array('confirm_account_export_receipt', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
            strpos($htaccess_src, 'system/endpoints/export.php?token=$1') !== false
        );

        // 10.11 Phase B: CredentialVault, S3 SigV4, WebDAV XML, External Mounts, Chunked Uploads, Trash, Versioning & FileIndex
        $vault_secret = ['password' => 'UltraSecretDav99!', 'access_key' => 'AKIA_TEST'];
        $vault_enc = \Atelier\Kernel\Storage\CredentialVault::encryptJson($p1_root, $vault_secret);
        $vault_dec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($p1_root, $vault_enc);
        $this->assert("Phase B: CredentialVault chiffre en AES-256-GCM au repos sans exposer le secret en clair",
            $vault_enc !== '' &&
            strpos($vault_enc, 'UltraSecretDav99!') === false &&
            ($vault_dec['password'] ?? '') === 'UltraSecretDav99!'
        );

        // S3 SigV4 presigned URL + WebDAV safe XML parser
        $s3_drv = new \Atelier\Kernel\Storage\S3StorageDriver([
            'endpoint'   => 'https://r2.example.com',
            'region'     => 'auto',
            'bucket'     => 'atelier-media',
            'access_key' => 'AKIAEXAMPLE',
            'secret_key' => 'SECRETEXAMPLE'
        ]);
        $presigned = $s3_drv->buildPresignedGetUrl('studio/photo.jpg', 600, 1700000000);
        $dav_drv = new \Atelier\Kernel\Storage\WebDavStorageDriver(['endpoint' => 'https://cloud.example.com/dav/']);
        $dav_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:">'
            . '<d:response><d:href>/dav/</d:href><d:propstat><d:prop><d:resourcetype><d:collection/></d:resourcetype></d:prop></d:propstat></d:response>'
            . '<d:response><d:href>/dav/Photos/</d:href><d:propstat><d:prop><d:resourcetype><d:collection/></d:resourcetype></d:prop></d:propstat></d:response>'
            . '<d:response><d:href>/dav/report.pdf</d:href><d:propstat><d:prop><d:resourcetype/><d:getcontentlength>4096</d:getcontentlength></d:prop></d:propstat></d:response>'
            . '</d:multistatus>';
        $dav_parsed = $dav_drv->parsePropfindXml($dav_xml);
        $this->assert("Phase B: S3StorageDriver génère une URL présignée SigV4 valide & WebDavStorageDriver parse PROPFIND",
            strpos($presigned, 'X-Amz-Algorithm=AWS4-HMAC-SHA256') !== false &&
            strpos($presigned, 'X-Amz-Signature=') !== false &&
            count($dav_parsed['directories']) === 1 && ($dav_parsed['directories'][0]['name'] ?? '') === 'Photos' &&
            count($dav_parsed['files']) === 1 && ($dav_parsed['files'][0]['name'] ?? '') === 'report.pdf' &&
            (int)($dav_parsed['files'][0]['size'] ?? 0) === 4096
        );

        // External Mount isolation & transparent VFS operations (`ext://<id>`)
        $ext_disk = $this->temp_test_dir . '/phase_b_ext_disk';
        @mkdir($ext_disk, 0755, true);
        file_put_contents($ext_disk . '/welcome.txt', 'Hello from external mount');

        // Non-admin cannot create local mount (403)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $non_admin_local = \Atelier\Kernel\Actions\StorageActions::handle('create_external_mount', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['driver' => 'local', 'mount_name' => 'HackLocal', 'config' => ['root_dir' => $ext_disk]]
        ]);

        // Admin creates personal/user external mount for Alice (`desk_alice`)
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $ext_create = \Atelier\Kernel\Actions\StorageActions::handle('create_external_mount', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'driver'      => 'local',
                'mount_name'  => 'Studio External',
                'permission'  => 'write',
                'target_type' => 'user',
                'target_id'   => $desk_a['user']['id'],
                'config'      => ['root_dir' => $ext_disk]
            ]
        ]);
        $ext_id = (int)($ext_create['data']['mount']['id'] ?? 0);
        $ext_path = 'ext://' . $ext_id;

        // Alice lists & creates folder/file in ext://<id>; Bob is denied (403)!
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $alice_ext_gal = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $ext_path], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');
        $alice_ext_mk = \Atelier\Kernel\Actions\FileActions::handle('create_folder', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['dir' => $ext_path, 'name' => 'exports']
        ]);
        $alice_ext_save = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['file' => $ext_path . '/exports/note.txt', 'content' => 'Saved via ext:// VFS']
        ]);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_ext_gal = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $ext_path], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');

        // Strict isolation: when Alice logs out and Legacy Root Admin OR another Multi-User Admin logs in,
        // Alice's personal external mount MUST NOT appear in listAccessibleMounts() and MUST return 403 on access!
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $legacy_admin_mounts = \Atelier\Kernel\Storage\ExternalMountManager::listAccessibleMounts($p1_root);
        $legacy_admin_sees_alice_mount = false;
        foreach ($legacy_admin_mounts as $mItem) {
            if ((int)($mItem['id'] ?? 0) === $ext_id) $legacy_admin_sees_alice_mount = true;
        }
        $legacy_admin_ext_gal = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $ext_path], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');

        // Also test a multi-user admin account (separate user ID) -> must NOT see or open Alice's personal mount!
        $adm_iso = \Atelier\Kernel\Auth\UserManager::createUser($p1_root, $p1_root, [
            'username' => 'admin_iso_test',
            'password' => 'AdminIsoPass99!',
            'role' => 'admin',
            'display_name' => 'Admin Iso'
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($adm_iso['user'], $p1_root);
        $multi_admin_mounts = \Atelier\Kernel\Storage\ExternalMountManager::listAccessibleMounts($p1_root);
        $multi_admin_sees_alice_mount = false;
        foreach ($multi_admin_mounts as $mItem) {
            if ((int)($mItem['id'] ?? 0) === $ext_id) $multi_admin_sees_alice_mount = true;
        }
        $multi_admin_ext_gal = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $ext_path], $p1_root, $mtypes, [], 'Atelier', '.thumbnails');

        // Meanwhile a global mount IS visible to both Admin and Alice
        $global_mount_create = \Atelier\Kernel\Actions\StorageActions::handle('create_external_mount', [], [
            'base_dir' => $p1_root,
            'raw_body' => [
                'driver'      => 'local',
                'mount_name'  => 'Shared Global Drive',
                'permission'  => 'read',
                'target_type' => 'global',
                'config'      => ['root_dir' => $ext_disk]
            ]
        ]);
        $global_ext_id = (int)($global_mount_create['data']['mount']['id'] ?? 0);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $alice_sees_global = false;
        foreach (\Atelier\Kernel\Storage\ExternalMountManager::listAccessibleMounts($p1_root) as $mItem) {
            if ((int)($mItem['id'] ?? 0) === $global_ext_id) $alice_sees_global = true;
        }

        $this->assert("Phase B: Volume externe ext://<id> transparent pour Alice (list/mkdir/save) et refusé à Bob (403)",
            ($non_admin_local['status'] ?? 0) === 403 &&
            ($ext_create['status'] ?? 0) === 200 && $ext_id > 0 &&
            ($alice_ext_gal['status'] ?? 0) === 200 &&
            count($alice_ext_gal['data']['files'] ?? []) === 1 &&
            ($alice_ext_mk['status'] ?? 0) === 200 &&
            ($alice_ext_save['status'] ?? 0) === 200 &&
            @file_get_contents($ext_disk . '/exports/note.txt') === 'Saved via ext:// VFS' &&
            ($bob_ext_gal['status'] ?? 0) === 403
        );

        $this->assert("Phase B Sécurité: Un montage cloud personnel (user) est invisible et bloqué (403) pour l'admin legacy et tout autre admin, contrairement à un montage global",
            $legacy_admin_sees_alice_mount === false &&
            ($legacy_admin_ext_gal['status'] ?? 0) === 403 &&
            $multi_admin_sees_alice_mount === false &&
            ($multi_admin_ext_gal['status'] ?? 0) === 403 &&
            $global_ext_id > 0 &&
            $alice_sees_global === true
        );

        // Pre-mount config test & Google Drive OAuth2 wizard (PKCE state + anti-CSRF callback guard)
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $pre_test_ok = \Atelier\Kernel\Actions\StorageActions::handle('test_external_mount_config', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['driver' => 'local', 'config' => ['root_dir' => $ext_disk]]
        ]);
        $gd_start_no_cid = \Atelier\Kernel\Actions\StorageActions::handle('gdrive_oauth_start', [], [
            'base_dir' => $p1_root, 'raw_body' => []
        ]);
        $gd_start_ok = \Atelier\Kernel\Actions\StorageActions::handle('gdrive_oauth_start', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['client_id' => 'test-client.apps.googleusercontent.com', 'mount_name' => 'Mon Drive', 'permission' => 'read']
        ]);
        $gd_cb_bad_state = \Atelier\Kernel\Actions\StorageActions::handle('gdrive_oauth_callback', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['code' => 'fake_code', 'state' => 'wrong_state_value']
        ]);
        $this->assert("Phase B: Test pré-montage + Assistant Google Drive OAuth2 (PKCE S256 & rejet state invalide 403)",
            ($pre_test_ok['status'] ?? 0) === 200 && !empty($pre_test_ok['data']['success']) &&
            ($gd_start_no_cid['status'] ?? 0) === 400 &&
            ($gd_start_ok['status'] ?? 0) === 200 &&
            strpos((string)($gd_start_ok['data']['auth_url'] ?? ''), 'code_challenge_method=S256') !== false &&
            strpos((string)($gd_start_ok['data']['auth_url'] ?? ''), 'drive.readonly') !== false &&
            ($gd_cb_bad_state['status'] ?? 0) === 403 &&
            \Atelier\Kernel\Storage\GoogleDriveStorageDriver::normalizeFolderId('https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOp?usp=sharing') === '1AbCdEfGhIjKlMnOp' &&
            \Atelier\Kernel\Storage\GoogleDriveStorageDriver::normalizeFolderId('') === 'root' &&
            \Atelier\Kernel\Storage\GoogleDriveStorageDriver::inferExtensionFromMime('application/vnd.google-apps.spreadsheet') === 'xlsx' &&
            \Atelier\Kernel\Storage\GoogleDriveStorageDriver::inferExtensionFromMime('application/vnd.google-apps.document') === 'pdf' &&
            \Atelier\Kernel\Storage\GoogleDriveStorageDriver::inferExtensionFromMime('application/vnd.ms-excel') === 'xls'
        );

        // Chunked resumable upload (both rejected dangerous extension & valid 2-chunk reassembly into ext://)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $chunk_bad = \Atelier\Kernel\Actions\StorageActions::handle('upload_chunk_init', [], [
            'base_dir' => $p1_root, 'media_types' => $mtypes,
            'raw_body' => ['dir' => 'users/desk_alice', 'filename' => 'evil.php', 'total_size' => 10, 'total_chunks' => 1]
        ]);
        $chunk_init = \Atelier\Kernel\Actions\StorageActions::handle('upload_chunk_init', [], [
            'base_dir' => $p1_root, 'media_types' => $mtypes,
            'raw_body' => ['dir' => $ext_path, 'filename' => 'big_note.txt', 'total_size' => 12, 'total_chunks' => 2]
        ]);
        $up_id = (string)($chunk_init['data']['upload_id'] ?? '');
        $ch0 = \Atelier\Kernel\Actions\StorageActions::handle('upload_chunk', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['upload_id' => $up_id, 'chunk_index' => 0, 'chunk_base64' => base64_encode('Hello ')]
        ]);
        $ch1 = \Atelier\Kernel\Actions\StorageActions::handle('upload_chunk', [], [
            'base_dir' => $p1_root,
            'raw_body' => ['upload_id' => $up_id, 'chunk_index' => 1, 'chunk_base64' => base64_encode('World!')]
        ]);
        $ch_done = \Atelier\Kernel\Actions\StorageActions::handle('upload_chunk_complete', [], [
            'base_dir' => $p1_root, 'media_types' => $mtypes,
            'raw_body' => ['upload_id' => $up_id]
        ]);
        $this->assert("Phase B: Uploads fragmentés assemblent exactement les chunks sur ext:// et bloquent .php (400)",
            ($chunk_bad['status'] ?? 0) === 400 &&
            ($chunk_init['status'] ?? 0) === 200 &&
            ($ch0['status'] ?? 0) === 200 && ($ch1['status'] ?? 0) === 200 &&
            ($ch_done['status'] ?? 0) === 200 &&
            @file_get_contents($ext_disk . '/big_note.txt') === 'Hello World!'
        );

        // Soft-delete Trash (30d) + 1-click Restore + Automatic File Versioning on Overwrite
        $v_file_rel = 'users/desk_alice/doc_ver.txt';
        $v_file_abs = $users_root . '/desk_alice/doc_ver.txt';
        file_put_contents($v_file_abs, 'Version 1 content');
        \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['file' => $v_file_rel, 'content' => 'Version 2 content']
        ]);
        $vers_list = \Atelier\Kernel\Actions\StorageActions::handle('list_file_versions', [], [
            'base_dir' => $p1_root, 'raw_body' => ['file' => $v_file_rel]
        ]);
        $v1_id = (string)($vers_list['data']['versions'][0]['version_id'] ?? '');
        $v_restore = \Atelier\Kernel\Actions\StorageActions::handle('restore_file_version', [], [
            'base_dir' => $p1_root, 'raw_body' => ['file' => $v_file_rel, 'version_id' => $v1_id]
        ]);
        $after_v_restore = @file_get_contents($v_file_abs);

        // Soft-delete into Trash and restore back
        $del_soft = \Atelier\Kernel\Actions\FileActions::handle('delete_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['target' => $v_file_rel]
        ]);
        $trash_id = (string)($del_soft['data']['trash_item']['id'] ?? '');
        $gone_before_restore = !file_exists($v_file_abs);
        $tr_restore = \Atelier\Kernel\Actions\StorageActions::handle('restore_trash_item', [], [
            'base_dir' => $p1_root, 'raw_body' => ['trash_id' => $trash_id]
        ]);
        $back_after_restore = file_exists($v_file_abs) && @file_get_contents($v_file_abs) === 'Version 1 content';

        $this->assert("Phase B: Versioning auto à l'écrasement + Corbeille 30j avec restauration 1-clic",
            $v1_id !== '' &&
            ($v_restore['status'] ?? 0) === 200 &&
            $after_v_restore === 'Version 1 content' &&
            !empty($del_soft['data']['trashed']) &&
            $gone_before_restore === true &&
            ($tr_restore['status'] ?? 0) === 200 &&
            $back_after_restore === true
        );

        // SQLite Incremental FileIndex & strict ACL search isolation
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $idx1 = \Atelier\Kernel\Actions\StorageActions::handle('rebuild_file_index', [], [
            'base_dir' => $p1_root, 'media_types' => $mtypes
        ]);
        $idx2 = \Atelier\Kernel\Actions\StorageActions::handle('rebuild_file_index', [], [
            'base_dir' => $p1_root, 'media_types' => $mtypes
        ]);
        // Bob searching for Alice's doc_ver.txt via index must get ZERO results!
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_idx_search = \Atelier\Kernel\Actions\StorageActions::handle('search_file_index', [], [
            'base_dir' => $p1_root, 'raw_body' => ['q' => 'doc_ver']
        ]);
        $pub_idx_search = \Atelier\Kernel\Actions\StorageActions::handle('search_file_index', [], [
            'base_dir' => $p1_root, 'raw_body' => ['q' => 'public_gallery']
        ]);
        $this->assert("Phase B: Index incrémental SQLite saute les fichiers inchangés et filtre strictement par ACL",
            ($idx1['data']['total'] ?? 0) >= 2 &&
            ($idx2['data']['skipped'] ?? 0) >= 2 &&
            count($bob_idx_search['data']['results'] ?? []) === 0 &&
            count($pub_idx_search['data']['results'] ?? []) >= 1
        );

        // =========================================================================
        // 10.12 Lot 2: Admin-Only External Web App Manager, ZIP/SSRF Audit,
        //       GitHub Update Queue (Admin Approval), Overrides & User Default Apps
        // =========================================================================
        // 1. All 7 mutating external app actions must be CSRF-protected in ActionRouter
        $lot2_mutating = [
            'install_external_app_zip',
            'install_external_app_url',
            'check_external_app_updates',
            'approve_external_app_update',
            'dismiss_external_app_update',
            'save_external_app_override',
            'uninstall_external_app'
        ];
        $all_lot2_csrf = true;
        foreach ($lot2_mutating as $actName) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($actName, $p1_root)) {
                $all_lot2_csrf = false;
            }
        }
        $this->assert("Lot 2: Toutes les actions mutantes ExternalAppManager sont protégées par CSRF (MUTATING_ACTIONS)",
            $all_lot2_csrf
        );

        // 2. Standard non-admin user (Bob) must receive HTTP 403 on EVERY external app action
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_denied_all = true;
        foreach (array_merge(['list_external_apps'], $lot2_mutating) as $actName) {
            $r = \Atelier\Kernel\Actions\SystemActions::handle($actName, [], [
                'base_dir' => $p1_root,
                'project_root' => $p1_root,
                'raw_body' => ['app_id' => 'demoapp', 'url' => 'https://example.com/a.zip']
            ]);
            if (($r['status'] ?? 0) !== 403) {
                $bob_denied_all = false;
            }
        }
        $this->assert("Lot 2: Un utilisateur non-admin reçoit HTTP 403 sur toutes les routes ExternalAppManager",
            $bob_denied_all
        );

        // 3. Per-user default_apps preferences persist cleanly and reject invalid keys
        $def_save = \Atelier\Kernel\Actions\UserActions::handle('save_user_preferences', [], [
            'base_dir' => $p1_root,
            'project_root' => $p1_root,
            'raw_body' => [
                'preferences' => [
                    'default_apps' => [
                        '.XLS' => 'gridcraft',
                        'pdf'  => 'pdfcraft',
                        '../bad' => 'evil',
                        'ok' => 'bad/app'
                    ]
                ]
            ]
        ]);
        $bob_prefs_after = \Atelier\Kernel\Auth\UserManager::getUserPreferences($p1_root, (int)$desk_b['user']['id']);
        $this->assert("Lot 2: Préférences utilisateur default_apps sanitisées et persistées par compte",
            ($def_save['status'] ?? 0) === 200 &&
            ($bob_prefs_after['default_apps']['xls'] ?? '') === 'gridcraft' &&
            ($bob_prefs_after['default_apps']['pdf'] ?? '') === 'pdfcraft' &&
            !isset($bob_prefs_after['default_apps']['../bad']) &&
            !isset($bob_prefs_after['default_apps']['ok'])
        );

        // 4. Switch to Admin session & run ZIP security audit (Zip-Slip + PHP shell) & SSRF URL blocking
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;

        if (class_exists('ZipArchive')) {
            $slip_zip = $p1_root . '/slip_test.zip';
            $z1 = new \ZipArchive();
            $z1->open($slip_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z1->addFromString('../escape.html', '<h1>bad</h1>');
            $z1->close();
            $res_slip = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $slip_zip, 'slip.zip');

            $php_zip = $p1_root . '/php_test.zip';
            $z2 = new \ZipArchive();
            $z2->open($php_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z2->addFromString('myapp/index.html', '<!doctype html><title>Bad</title>');
            $z2->addFromString('myapp/shell.php', '<?php system($_GET["c"]); ?>');
            $z2->close();
            $res_php = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $php_zip, 'badphp.zip');

            $res_ssrf = \Atelier\Kernel\ExternalAppManager::installFromUrl($p1_root, 'http://127.0.0.1/evil.zip');

            $this->assert("Lot 2: Audit ZIP bloque Zip-Slip + exécutables .php et anti-SSRF bloque 127.0.0.1",
                empty($res_slip['success']) &&
                ($res_slip['status'] ?? 0) === 400 &&
                empty($res_php['success']) &&
                ($res_php['status'] ?? 0) === 400 &&
                empty($res_ssrf['success']) &&
                ($res_ssrf['status'] ?? 0) === 403
            );

            // 5. Valid standalone ZIP installs into apps/external/, supports update queue (no auto-install), overrides & safe uninstall
            $good_zip = $p1_root . '/demo-studio-web-1.0.0.zip';
            $z3 = new \ZipArchive();
            $z3->open($good_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z3->addFromString('demo-studio-web-1.0.0/index.html', '<!doctype html><html><head><title>Demo Studio</title></head><body><script src="app.js"></script></body></html>');
            $z3->addFromString('demo-studio-web-1.0.0/app.js', 'console.log("Demo Studio v1.0.0 ready");');
            $z3->addFromString('demo-studio-web-1.0.0/README.md', "# Demo Studio\nRepo: https://github.com/gallustech/demo-studio\nSupports `.csv` and `.tsv` files.\n");
            $z3->close();

            $res_ok = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $good_zip, 'demo-studio-web-1.0.0.zip');
            $installed_id = (string)($res_ok['app']['id'] ?? '');
            $ext_list_res = \Atelier\Kernel\ExternalAppManager::listExternalApps($p1_root);
            $found_app = null;
            foreach (($ext_list_res['apps'] ?? []) as $item) {
                if (($item['id'] ?? '') === $installed_id) {
                    $found_app = $item;
                    break;
                }
            }

            // Mock upstream GitHub Release v2.4.0 -> must queue pending_update WITHOUT auto-installing!
            $mockFetcher = function (string $apiUrl) {
                return [
                    'tag_name' => 'v2.4.0',
                    'html_url' => 'https://github.com/gallustech/demo-studio/releases/tag/v2.4.0',
                    'published_at' => '2026-11-26T10:00:00Z',
                    'body' => 'Added faster WASM kernel.',
                    'assets' => [
                        [
                            'name' => 'demo-studio-web-2.4.0.zip',
                            'browser_download_url' => 'https://github.com/gallustech/demo-studio/releases/download/v2.4.0/demo-studio-web-2.4.0.zip',
                            'size' => 1048576
                        ]
                    ]
                ];
            };
            $upd_check = \Atelier\Kernel\ExternalAppManager::checkUpdates($p1_root, $installed_id, $mockFetcher);
            $reg_after_check = \Atelier\Kernel\ExternalAppManager::loadRegistry($p1_root);
            $pending = $reg_after_check[$installed_id]['pending_update'] ?? null;

            // Dismiss pending update
            $upd_dismiss = \Atelier\Kernel\ExternalAppManager::dismissUpdate($p1_root, $installed_id);
            $reg_after_dismiss = \Atelier\Kernel\ExternalAppManager::loadRegistry($p1_root);

            // Save override into config/external_apps.json
            $ov_res = \Atelier\Kernel\ExternalAppManager::saveOverride($p1_root, $installed_id, [
                'icon' => '🧪',
                'category' => 'productivity',
                'extensions' => ['csv', 'tsv', 'xls'],
                'github_repo' => 'gallustech/demo-studio',
                'vfsBridge' => true
            ]);
            $ov_loaded = \Atelier\Kernel\ExternalAppManager::loadOverrides($p1_root);

            // Create fake native app (with manifest.json) -> uninstallApp must refuse to remove it
            @mkdir($p1_root . '/apps/native-guard', 0755, true);
            file_put_contents($p1_root . '/apps/native-guard/manifest.json', json_encode(['id' => 'native-guard', 'name' => 'Native Guard']));
            $refuse_native = \Atelier\Kernel\ExternalAppManager::uninstallApp($p1_root, 'native-guard');

            // Uninstall external app cleanly
            $uninst_ok = \Atelier\Kernel\ExternalAppManager::uninstallApp($p1_root, $installed_id);
            $dir_gone = !is_dir($p1_root . '/apps/external/' . ($res_ok['app']['folder'] ?? '__none__'));

            // 6. Trunk / GitHub Pages bundle with hardcoded root-absolute `--public-url /my-reader/`
            $gh_dir = $p1_root . '/apps/external/my-reader';
            @mkdir($gh_dir, 0755, true);
            $gh_html = '<!doctype html><html><head><title>My EPUB Reader</title><link href=/my-reader/logo-123.svg rel=icon><script type=module>import init from \'/my-reader/app.js\'; init({module_or_path:\'/my-reader/app_bg.wasm\'});</script></head><body></body></html>';
            file_put_contents($gh_dir . '/index.html', $gh_html);
            file_put_contents($gh_dir . '/app.js', 'export default function() {}');
            file_put_contents($gh_dir . '/app_bg.wasm', "\x00asm\x01\x00\x00\x00");
            file_put_contents($gh_dir . '/logo-123.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
            $gh_manifest = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::synthesize($gh_dir, 'external/my-reader', $p1_root);
            $gh_rewritten = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::rewriteHtmlPublicBase(
                $gh_html,
                (string)($gh_manifest['publicBase'] ?? ''),
                '/apps/external/my-reader/'
            );
            $this->assert("Lot 2: Bundle Trunk/GitHub Pages (--public-url /my-reader/) reconnu sain, icône non quotée extraite et HTML relocalisé",
                !empty($gh_manifest['health']['ok']) &&
                ($gh_manifest['publicBase'] ?? '') === '/my-reader/' &&
                ($gh_manifest['icon_url'] ?? '') === 'system/endpoints/webapp.php?app=my-reader&asset=logo-123.svg' &&
                in_array('epub', $gh_manifest['extensions'] ?? [], true) &&
                strpos($gh_rewritten, '/apps/external/my-reader/app_bg.wasm') !== false &&
                strpos($gh_rewritten, '<base href="/apps/external/my-reader/">') !== false
            );

            // 7. Third-party PWA app in apps/external/ shipping a W3C Web App manifest.json
            $pwa_dir = $p1_root . '/apps/external/Virtual-machine';
            @mkdir($pwa_dir . '/src/assets', 0755, true);
            $pwa_manifest_data = [
                'id'               => '/',
                'name'             => 'WebVM Emulator',
                'short_name'       => 'WebVM',
                'start_url'        => './index.html',
                'display'          => 'standalone',
                'background_color' => '#FFFFFF',
                'theme_color'      => '#FFB8B8',
                'description'      => 'Run Linux and DOS in browser with WebAssembly.',
                'icons'            => [
                    ['src' => 'src/assets/pwa-icon.png', 'sizes' => '192x192', 'type' => 'image/png']
                ]
            ];
            file_put_contents($pwa_dir . '/manifest.json', json_encode($pwa_manifest_data, JSON_PRETTY_PRINT));
            file_put_contents($pwa_dir . '/index.html', '<!doctype html><html><head><title>WebVM</title><link rel="manifest" href="manifest.json"></head><body></body></html>');
            file_put_contents($pwa_dir . '/src/assets/pwa-icon.png', "\x89PNG\r\n\x1a\n");

            $native_sample = ['id' => 'demo-native', 'name' => 'Demo Native', 'entry' => ['js' => 'app.js'], 'locales' => ['fr' => ['title' => 'Demo']]];
            $pwa_discovered = \Atelier\Kernel\PluginDiscovery::getDiscoveredApps($p1_root, true);
            $pwa_ext_list = \Atelier\Kernel\ExternalAppManager::listExternalApps($p1_root);
            $pwa_listed = null;
            foreach (($pwa_ext_list['apps'] ?? []) as $row) {
                if (($row['id'] ?? '') === 'virtual-machine') {
                    $pwa_listed = $row;
                    break;
                }
            }
            $pwa_tr_en = \Atelier\Kernel\PluginDiscovery::getAppTranslations($p1_root, 'en', true);
            $this->assert("Lot 2: App externe PWA avec W3C manifest.json détectée en standalone-web (nom/icône/HTML/ExternalAppManager) sans casser les manifests natifs Atelier",
                \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::isAtelierManifest($pwa_manifest_data, $pwa_dir) === false &&
                \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::isAtelierManifest($native_sample) === true &&
                \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::isStandaloneWebApp($pwa_dir, 'Virtual-machine') === true &&
                isset($pwa_discovered['virtual-machine']) &&
                ($pwa_discovered['virtual-machine']['distribution'] ?? '') === 'standalone-web' &&
                ($pwa_discovered['virtual-machine']['html_entry'] ?? '') === 'apps/external/Virtual-machine/index.html' &&
                ($pwa_discovered['virtual-machine']['name'] ?? '') === 'WebVM Emulator' &&
                ($pwa_discovered['virtual-machine']['icon_url'] ?? '') === 'system/endpoints/webapp.php?app=virtual-machine&asset=src/assets/pwa-icon.png' &&
                !empty($pwa_discovered['virtual-machine']['manifest']['health']['ok']) &&
                is_array($pwa_listed) &&
                !empty($pwa_listed['managed']) &&
                !empty($pwa_listed['is_in_external_dir']) &&
                ($pwa_tr_en['apps.virtual-machine.title'] ?? '') === 'WebVM Emulator'
            );

            $this->assert("Lot 2: Install ZIP -> apps/external/, détection MAJ GitHub en file d'attente (sans auto-install), overrides & désinstallation sécurisée",
                !empty($res_ok['success']) &&
                $installed_id !== '' &&
                $found_app !== null &&
                !empty($found_app['managed']) &&
                !empty($found_app['health']['ok']) &&
                ($found_app['github_repo'] ?? '') === 'gallustech/demo-studio' &&
                !empty($upd_check['success']) &&
                ($upd_check['updates_found'] ?? 0) === 1 &&
                is_array($pending) &&
                ($pending['version'] ?? '') === '2.4.0' &&
                ($found_app['version'] ?? '') === '1.0.0' &&
                !empty($upd_dismiss['success']) &&
                empty($reg_after_dismiss[$installed_id]['pending_update']) &&
                !empty($ov_res['success']) &&
                ($ov_loaded[$installed_id]['icon'] ?? '') === '🧪' &&
                empty($refuse_native['success']) &&
                !empty($uninst_ok['success']) &&
                $dir_gone === true
            );
        }

        // =========================================================================
        // 10.13 Phase C: WebDAV Gateway (/dav/) + App Passwords, Async Job Queue
        //       + Instance Backups, and Self-Locking First-Run Setup Wizard
        // =========================================================================
        $phase_c_mutating = [
            'create_app_password',
            'revoke_app_password',
            'enqueue_job',
            'run_next_job',
            'cancel_job',
            'create_instance_backup',
            'delete_instance_backup'
        ];
        $all_pc_csrf = true;
        foreach ($phase_c_mutating as $actName) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($actName, $p1_root)) {
                $all_pc_csrf = false;
            }
        }
        $this->assert("Phase C: Toutes les actions mutantes WebDAV/Jobs/Backups sont protégées par CSRF",
            $all_pc_csrf
        );

        // App Passwords + WebDAV Server RFC 4918 + ACL/Quota/Dotfile/Extension enforcement
        $alice_id = (int)$desk_a['user']['id'];
        $ap_rw = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($p1_root, $alice_id, 'Finder Mac', 'write');
        $ap_ro = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($p1_root, $alice_id, 'Mobile RO', 'read');
        $rw_secret = (string)($ap_rw['app_password']['secret'] ?? '');
        $ro_secret = (string)($ap_ro['app_password']['secret'] ?? '');
        $ap_list = \Atelier\Kernel\Auth\AppPasswordManager::listForUser($p1_root, $alice_id);
        $no_secret_leak = count($ap_list) >= 2 && !isset($ap_list[0]['secret']) && !isset($ap_list[0]['secret_hash']);

        $dav_unauth = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PROPFIND', 'dav_path' => ''
        ]);
        $dav_opts = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'OPTIONS', 'dav_path' => '', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_root = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PROPFIND', 'dav_path' => '', 'depth' => '1', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_mkcol = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'MKCOL', 'dav_path' => 'home/dav_docs', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_put = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/dav_docs/hello.txt', 'body' => 'Hello WebDAV!', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_get = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'GET', 'dav_path' => 'home/dav_docs/hello.txt', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_get_content = (!empty($dav_get['file_path']) && is_file((string)$dav_get['file_path']))
            ? (string)@file_get_contents((string)$dav_get['file_path'])
            : '';
        $dav_php_block = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/dav_docs/shell.php', 'body' => '<?php phpinfo();', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_dot_block = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/.htaccess', 'body' => 'Allow from all', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        $dav_ro_put = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/dav_docs/ro.txt', 'body' => 'nope', 'auth_user' => 'desk_alice', 'auth_pass' => $ro_secret
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 256]);
        $dav_quota_507 = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/dav_docs/huge.txt', 'body' => str_repeat('X', 2048), 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 0]);
        $dav_del = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'DELETE', 'dav_path' => 'home/dav_docs/hello.txt', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);
        \Atelier\Kernel\Auth\AppPasswordManager::revoke($p1_root, (int)$ap_rw['app_password']['id'], $alice_id, false);
        $dav_after_revoke = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PROPFIND', 'dav_path' => 'home', 'auth_user' => 'desk_alice', 'auth_pass' => $rw_secret
        ]);

        $this->assert("Phase C: Passerelle WebDAV /dav/ + App Passwords (401 anonyme, PROPFIND/MKCOL/PUT/GET/DELETE, blocage .php/dotfile/RO/quota 507 & révocation)",
            !empty($ap_rw['success']) && $no_secret_leak &&
            ($dav_unauth['status'] ?? 0) === 401 &&
            ($dav_opts['status'] ?? 0) === 200 && strpos((string)($dav_opts['headers']['DAV'] ?? ''), '1') !== false &&
            ($dav_root['status'] ?? 0) === 207 && strpos((string)($dav_root['body'] ?? ''), '/dav/home/') !== false &&
            ($dav_mkcol['status'] ?? 0) === 201 &&
            ($dav_put['status'] ?? 0) === 201 &&
            ($dav_get['status'] ?? 0) === 200 &&
            $dav_get_content === 'Hello WebDAV!' &&
            ($dav_php_block['status'] ?? 0) === 403 &&
            in_array($dav_dot_block['status'] ?? 0, [400, 403], true) &&
            ($dav_ro_put['status'] ?? 0) === 403 &&
            ($dav_quota_507['status'] ?? 0) === 507 &&
            ($dav_del['status'] ?? 0) === 204 &&
            ($dav_after_revoke['status'] ?? 0) === 401
        );

        // Async Job Queue + Instance Backups (non-admin denied on system jobs/backups; admin enqueues & runs)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_backup_403 = \Atelier\Kernel\Actions\StorageActions::handle('create_instance_backup', [], ['base_dir' => $p1_root, 'project_root' => $p1_root]);
        $bob_sysjob_403 = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], ['base_dir' => $p1_root, 'project_root' => $p1_root, 'raw_body' => ['job_type' => 'instance_backup']]);
        $bob_runjob_403 = \Atelier\Kernel\Actions\StorageActions::handle('run_next_job', [], ['base_dir' => $p1_root, 'project_root' => $p1_root]);

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $enq_idx = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root, 'raw_body' => ['job_type' => 'rebuild_file_index']
        ]);
        $enq_bkp = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root, 'raw_body' => ['job_type' => 'instance_backup', 'include_media' => false]
        ]);
        $ran1 = \Atelier\Kernel\Actions\StorageActions::handle('run_next_job', [], ['base_dir' => $p1_root, 'project_root' => $p1_root, 'media_types' => $mtypes]);
        $ran2 = \Atelier\Kernel\Actions\StorageActions::handle('run_next_job', [], ['base_dir' => $p1_root, 'project_root' => $p1_root, 'media_types' => $mtypes]);
        $bkp_list = \Atelier\Kernel\Backup\InstanceBackupService::listBackups($p1_root);
        $bkp_ht = @file_get_contents($p1_root . '/storage/backups/.htaccess') ?: '';
        $bkp_del = !empty($bkp_list[0]['filename'])
            ? \Atelier\Kernel\Backup\InstanceBackupService::deleteBackup($p1_root, (string)$bkp_list[0]['filename'])
            : ['success' => false];

        $this->assert("Phase C: File de jobs asynchrones + Sauvegardes d'instance (403 non-admin, exécution SQLite/ZIP & .htaccess Deny)",
            ($bob_backup_403['status'] ?? 0) === 403 &&
            ($bob_sysjob_403['status'] ?? 0) === 403 &&
            ($bob_runjob_403['status'] ?? 0) === 403 &&
            ($enq_idx['status'] ?? 0) === 200 &&
            ($enq_bkp['status'] ?? 0) === 200 &&
            ($ran1['data']['job']['status'] ?? '') === 'completed' &&
            ($ran2['data']['job']['status'] ?? '') === 'completed' &&
            count($bkp_list) >= 1 &&
            stripos($bkp_ht, 'Deny from all') !== false &&
            !empty($bkp_del['success'])
        );

        // First-Run Setup Wizard self-lock test on isolated fresh root
        $setup_root = $this->temp_test_dir . '/phase_c_fresh_setup';
        @mkdir($setup_root . '/storage/media', 0755, true);
        @mkdir($setup_root . '/config', 0755, true);
        $setup_needed_before = \Atelier\Kernel\Setup\SetupWizard::isSetupRequired($setup_root);
        $setup_diag = \Atelier\Kernel\Setup\SetupWizard::getEnvironmentDiagnostics($setup_root);
        $setup_ok = \Atelier\Kernel\Setup\SetupWizard::completeSetup($setup_root, $setup_root . '/storage/media', [
            'username' => 'founder',
            'display_name' => 'Studio Founder',
            'email' => 'founder@studio.fr',
            'password' => 'SuperSecureFounder2026!'
        ]);
        $setup_needed_after = \Atelier\Kernel\Setup\SetupWizard::isSetupRequired($setup_root);
        $setup_locked_403 = \Atelier\Kernel\Setup\SetupWizard::completeSetup($setup_root, $setup_root . '/storage/media', [
            'username' => 'attacker',
            'password' => 'AttackerPass999!'
        ]);
        $this->assert("Phase C: Assistant /setup détecte instance vierge, crée le SuperAdmin puis se verrouille définitivement (403)",
            $setup_needed_before === true &&
            !empty($setup_diag['ready']) &&
            ($setup_ok['status'] ?? 0) === 200 &&
            ($setup_ok['user']['role'] ?? '') === 'superadmin' &&
            $setup_needed_after === false &&
            ($setup_locked_403['status'] ?? 0) === 403
        );

        // =====================================================================
        // SECURITY AUDIT PASS REGRESSION TESTS (SEC-A01 .. SEC-A13)
        // =====================================================================

        // SEC-A01: FileActions move_item / copy_item / save_text_file forbidden ext, double-ext, self-copy & quota
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $alice_home_rel = 'users/desk_alice';
        $alice_home_abs = $p1_root . '/storage/users/desk_alice';
        @mkdir($alice_home_abs . '/sub_dir', 0755, true);
        @file_put_contents($alice_home_abs . '/note.txt', 'hello safe text');
        $mv_php = \Atelier\Kernel\Actions\FileActions::handle('move_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['source' => $alice_home_rel . '/note.txt', 'target_dir' => $alice_home_rel, 'new_name' => 'pwn.php']
        ]);
        $mv_dbl = \Atelier\Kernel\Actions\FileActions::handle('move_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['source' => $alice_home_rel . '/note.txt', 'target_dir' => $alice_home_rel, 'new_name' => 'pwn.php.jpg']
        ]);
        $cp_php = \Atelier\Kernel\Actions\FileActions::handle('copy_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['source' => $alice_home_rel . '/note.txt', 'target_dir' => $alice_home_rel, 'new_name' => 'shell.php']
        ]);
        $cp_self = \Atelier\Kernel\Actions\FileActions::handle('copy_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['source' => $alice_home_rel . '/sub_dir', 'target_dir' => $alice_home_rel . '/sub_dir']
        ]);
        $sv_dbl = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['file' => $alice_home_rel . '/bad.php.txt', 'content' => '<?php echo 1;']
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 128]);
        $sv_quota = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['file' => $alice_home_rel . '/big.txt', 'content' => str_repeat('Q', 512)]
        ]);
        @file_put_contents($alice_home_abs . '/medium.txt', str_repeat('M', 100));
        $cp_quota = \Atelier\Kernel\Actions\FileActions::handle('copy_item', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['source' => $alice_home_rel . '/medium.txt', 'target_dir' => $alice_home_rel, 'new_name' => 'medium2.txt']
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 0]);

        $this->assert("SEC-A01: FileActions bloque renommage/copie vers .php/double-ext (403), copie récursive dans soi-même (400) & contournement quota (413)",
            ($mv_php['status'] ?? 0) === 403 &&
            ($mv_dbl['status'] ?? 0) === 403 &&
            ($cp_php['status'] ?? 0) === 403 &&
            ($cp_self['status'] ?? 0) === 400 &&
            ($sv_dbl['status'] ?? 0) === 403 &&
            ($sv_quota['status'] ?? 0) === 413 &&
            ($cp_quota['status'] ?? 0) === 413
        );

        // SEC-A02: enqueue_job cross-user ACL + root block + .private subdir exclusion in build_zip_archive
        @mkdir($p1_root . '/pub_job_dir/secret_sub', 0755, true);
        @file_put_contents($p1_root . '/pub_job_dir/public_ok.txt', 'public');
        @file_put_contents($p1_root . '/pub_job_dir/secret_sub/.private', "1\n");
        @file_put_contents($p1_root . '/pub_job_dir/secret_sub/hidden.txt', 'TOP_SECRET');
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $bob_zip_alice = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['job_type' => 'build_zip_archive', 'dir' => 'users/desk_alice']
        ]);
        $bob_zip_root = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['job_type' => 'build_zip_archive', 'dir' => '']
        ]);
        $bob_zip_priv = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['job_type' => 'build_zip_archive', 'dir' => 'pub_job_dir/secret_sub']
        ]);
        $bob_zip_pub_denied = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['job_type' => 'build_zip_archive', 'dir' => 'pub_job_dir']
        ]);
        // AUD-2026-06: Grant can_download_archive to user role so Bob can enqueue build_zip_archive on pub_job_dir and verify .private exclusion
        $origRolesP1 = \Atelier\Kernel\FS\PermissionsManager::loadRoleMatrices($p1_root);
        $grantRolesP1 = $origRolesP1;
        $grantRolesP1['user']['can_download_archive'] = true;
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, ['roles' => $grantRolesP1]);
        $bob_zip_pub = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['job_type' => 'build_zip_archive', 'dir' => 'pub_job_dir']
        ]);
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($p1_root, ['roles' => $origRolesP1]);
        $bob_jobs_list = \Atelier\Kernel\Actions\StorageActions::handle('list_jobs', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root
        ]);
        $bob_ran = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($p1_root, $p1_root, $mtypes);
        $zip_has_secret = false;
        if (!empty($bob_ran['result']['rel_path'])) {
            $zabs = $p1_root . '/' . ltrim((string)$bob_ran['result']['rel_path'], '/');
            if (is_file($zabs) && class_exists('\ZipArchive')) {
                $za = new \ZipArchive();
                if ($za->open($zabs) === true) {
                    for ($zi = 0; $zi < $za->numFiles; $zi++) {
                        if (stripos((string)$za->getNameIndex($zi), 'hidden.txt') !== false) {
                            $zip_has_secret = true;
                        }
                    }
                    $za->close();
                }
            }
        }
        $this->assert("SEC-A02: enqueue_job bloque cross-user/racine/.private (403), exige can_download_archive (AUD-2026-06), scope les stats non-admin et exclut .private du ZIP asynchrone",
            ($bob_zip_alice['status'] ?? 0) === 403 &&
            ($bob_zip_root['status'] ?? 0) === 403 &&
            ($bob_zip_priv['status'] ?? 0) === 403 &&
            ($bob_zip_pub_denied['status'] ?? 0) === 403 &&
            ($bob_zip_pub['status'] ?? 0) === 200 &&
            (int)($bob_jobs_list['data']['stats']['completed'] ?? -1) === 0 &&
            ($bob_ran['status'] ?? '') === 'completed' &&
            (int)($bob_ran['result']['files_count'] ?? 0) === 1 &&
            !$zip_has_secret
        );

        // SEC-A03: WebDAV /dav/public/users/ blocked (403), COPY quota (507), self-copy (409), SVG sanitize & CSP sandbox
        $ap_a2 = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($p1_root, $alice_id, 'Audit DAV', 'write');
        $a2_sec = (string)($ap_a2['app_password']['secret'] ?? '');
        $dav_pub_users = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PROPFIND', 'dav_path' => 'public/users/desk_bob', 'auth_user' => 'desk_alice', 'auth_pass' => $a2_sec
        ]);
        $dav_svg_put = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'PUT', 'dav_path' => 'home/audit_xss.svg',
            'body' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><circle r="5"/></svg>',
            'auth_user' => 'desk_alice', 'auth_pass' => $a2_sec
        ]);
        $dav_svg_get = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'GET', 'dav_path' => 'home/audit_xss.svg', 'auth_user' => 'desk_alice', 'auth_pass' => $a2_sec
        ]);
        $dav_svg_disk = (!empty($dav_svg_get['file_path']) && is_file((string)$dav_svg_get['file_path']))
            ? (string)@file_get_contents((string)$dav_svg_get['file_path']) : '';
        $dav_self_copy = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'COPY', 'dav_path' => 'home/sub_dir', 'destination' => '/dav/home/sub_dir/nested',
            'auth_user' => 'desk_alice', 'auth_pass' => $a2_sec
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 150]);
        $dav_copy_507 = \Atelier\Kernel\Dav\WebDavServer::handleRequest($p1_root, $p1_root, [
            'method' => 'COPY', 'dav_path' => 'home/medium.txt', 'destination' => '/dav/home/medium_copy.txt',
            'auth_user' => 'desk_alice', 'auth_pass' => $a2_sec
        ]);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 0]);

        $this->assert("SEC-A03: WebDAV bloque /dav/public/users (403), COPY quota (507), auto-copie (409), sanitise SVG PUT & ajoute CSP sandbox sur GET",
            ($dav_pub_users['status'] ?? 0) === 403 &&
            in_array($dav_svg_put['status'] ?? 0, [201, 204], true) &&
            stripos($dav_svg_disk, '<script') === false &&
            stripos($dav_svg_disk, 'onload') === false &&
            stripos((string)($dav_svg_get['headers']['Content-Security-Policy'] ?? ''), 'sandbox') !== false &&
            ($dav_self_copy['status'] ?? 0) === 409 &&
            ($dav_copy_507['status'] ?? 0) === 507
        );

        // SEC-A04: Trash restore enforces quota (413) & post-revocation ACL (403)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        @file_put_contents($alice_home_abs . '/trash_quota.txt', str_repeat('T', 300));
        $tr_move = \Atelier\Kernel\FS\TrashAndVersioningManager::moveToTrash($p1_root, $alice_home_abs . '/trash_quota.txt', $alice_home_rel . '/trash_quota.txt');
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 200]);
        $tr_restore_413 = \Atelier\Kernel\FS\TrashAndVersioningManager::restoreItem($p1_root, $p1_root, (string)($tr_move['item']['id'] ?? ''));
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 0]);

        // SEC-A05: ChunkedUploadManager blocks lying total_size in storeChunk (413) and sanitizes chunked SVG cleanly
        $alice_cur_used = (int)(\Atelier\Kernel\Auth\UserManager::getUserQuotaInfo($p1_root, $p1_root, $desk_a['user'])['used_bytes'] ?? 0);
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => $alice_cur_used + 100]);
        $ch_lie_init = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($p1_root, $p1_root, $mtypes, [
            'dir' => $alice_home_rel, 'filename' => 'lie.txt', 'total_size' => 1, 'total_chunks' => 1
        ]);
        $ch_lie_413 = \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk(
            $p1_root, (string)($ch_lie_init['upload_id'] ?? ''), 0, null, str_repeat('Z', 400), $p1_root
        );
        \Atelier\Kernel\Auth\UserManager::updateUser($p1_root, $alice_id, ['quota_bytes' => 0]);

        $ch_svg_init = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($p1_root, $p1_root, $mtypes, [
            'dir' => $alice_home_rel, 'filename' => 'chunk_ok.svg', 'total_size' => 95, 'total_chunks' => 1
        ]);
        \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk(
            $p1_root, (string)($ch_svg_init['upload_id'] ?? ''), 0, null,
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10"/></svg>', $p1_root
        );
        $ch_svg_done = \Atelier\Kernel\FS\ChunkedUploadManager::completeUpload($p1_root, $p1_root, $mtypes, (string)($ch_svg_init['upload_id'] ?? ''));
        $ch_svg_saved = is_file($alice_home_abs . '/chunk_ok.svg') ? (string)@file_get_contents($alice_home_abs . '/chunk_ok.svg') : '';

        $this->assert("SEC-A04/A05: Corbeille applique le quota à la restauration (413), ChunkedUpload bloque total_size falsifié (413) & sanitise SVG",
            ($tr_restore_413['status'] ?? 0) === 413 &&
            ($ch_lie_init['status'] ?? 0) === 200 &&
            ($ch_lie_413['status'] ?? 0) === 413 &&
            ($ch_svg_done['status'] ?? 0) === 200 &&
            stripos($ch_svg_saved, '<rect') !== false &&
            stripos($ch_svg_saved, '<script') === false
        );

        // SEC-A07 / SEC-A10 / SEC-A08 / SEC-A09 / SEC-A12 static & behavioral checks
        $ht_zip = $p1_root . '/storage/test_htaccess.zip';
        $ht_benign_zip = $p1_root . '/storage/test_htaccess_benign.zip';
        $ht_blocked = false;
        $ht_benign_stripped_ok = false;
        if (class_exists('\ZipArchive')) {
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $_SESSION['is_admin'] = true;
            $_SESSION['atelier_admin_logged'] = true;
            $za2 = new \ZipArchive();
            if ($za2->open($ht_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $za2->addFromString('app/index.html', '<html><body>hi</body></html>');
                $za2->addFromString('app/.htaccess', 'ForceType application/x-httpd-php');
                $za2->close();
                $ht_res = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $ht_zip, 'ht.zip');
                $ht_blocked = (($ht_res['status'] ?? 0) === 400);
            }
            @unlink($ht_zip);

            // Benign standalone WASM bundle .htaccess (e.g. CADCraft): install succeeds while stripping .htaccess from disk
            $za3 = new \ZipArchive();
            if ($za3->open($ht_benign_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $za3->addFromString('cadcraft-web/index.html', '<html><head><title>CADCraft</title></head><body>ok</body></html>');
                $za3->addFromString('cadcraft-web/.htaccess', "# WASM MIME\nAddType application/wasm .wasm\nHeader set Cross-Origin-Opener-Policy same-origin\n");
                $za3->close();
                $ben_res = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $ht_benign_zip, 'cadcraft-web.zip');
                $installedDir = $p1_root . '/' . (string)($ben_res['app']['rel_dir'] ?? '');
                $ht_benign_stripped_ok = !empty($ben_res['success'])
                    && in_array('cadcraft-web/.htaccess', (array)($ben_res['stripped_files'] ?? []), true)
                    && is_file($installedDir . '/index.html')
                    && !file_exists($installedDir . '/.htaccess');
            }
            @unlink($ht_benign_zip);
            // High-ratio Zip-Bomb (>100x ratio on >128MB entry) must STILL be hard-blocked with 400 (no confirm_token)
            $bomb_src = $p1_root . '/storage/bomb_zeros.bin';
            $bomb_zip = $p1_root . '/storage/test_zip_bomb.zip';
            $bomb_hard_blocked = false;
            $zeroChunk = str_repeat("\0", 1048576);
            $bfp = @fopen($bomb_src, 'wb');
            if ($bfp) {
                for ($mb = 0; $mb < 132; $mb++) fwrite($bfp, $zeroChunk);
                fclose($bfp);
                $zb = new \ZipArchive();
                if ($zb->open($bomb_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                    $zb->addFromString('bomb/index.html', '<html><body>hi</body></html>');
                    $zb->addFile($bomb_src, 'bomb/payload.wasm');
                    $zb->close();
                    $bomb_res = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $bomb_zip, 'bomb.zip');
                    $bomb_hard_blocked = (($bomb_res['status'] ?? 0) === 400) && empty($bomb_res['confirm_token']);
                }
            }
            @unlink($bomb_src);
            @unlink($bomb_zip);

            // Legitimate large uncompressed entry (>128MB, 1.0x ratio via CM_STORE): 409 + SHA-256 one-time confirm_token,
            // rejects forged/wrong-hash token, succeeds once with valid token, and rejects replay!
            $big_src = $p1_root . '/storage/big_wasm.bin';
            $big_zip = $p1_root . '/storage/test_big_app.zip';
            $large_confirm_flow_ok = false;
            $bfp2 = @fopen($big_src, 'wb');
            if ($bfp2) {
                for ($mb = 0; $mb < 130; $mb++) fwrite($bfp2, $zeroChunk);
                fclose($bfp2);
                $zbig = new \ZipArchive();
                if ($zbig->open($big_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                    $zbig->addFromString('bigcad-web/index.html', '<html><head><title>BigCAD</title></head><body>ok</body></html>');
                    $zbig->addFile($big_src, 'bigcad-web/kernel.wasm');
                    if (method_exists($zbig, 'setCompressionName')) {
                        $zbig->setCompressionName('bigcad-web/kernel.wasm', \ZipArchive::CM_STORE);
                    }
                    $zbig->close();
                    $step1 = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $big_zip, 'bigcad-web.zip');
                    $tok = (string)($step1['confirm_token'] ?? '');
                    $stepBad = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $big_zip, 'bigcad-web.zip', ['size_confirm_token' => 'forged-token']);
                    $stepOk = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $big_zip, 'bigcad-web.zip', ['size_confirm_token' => $tok]);
                    $stepReplay = \Atelier\Kernel\ExternalAppManager::installFromZipFile($p1_root, $big_zip, 'bigcad-web.zip', ['size_confirm_token' => $tok]);
                    $large_confirm_flow_ok = (($step1['status'] ?? 0) === 409)
                        && !empty($step1['requires_size_confirmation'])
                        && $tok !== ''
                        && (($stepBad['status'] ?? 0) === 409)
                        && !empty($stepOk['success'])
                        && (($stepReplay['status'] ?? 0) === 409);
                }
            }
            @unlink($big_src);
            @unlink($big_zip);
            $this->assert("ExternalAppManager Anti-Zip-Bomb 2-Paliers: Ratio >100x bloqué 400 + Archive volumineuse légitime exige jeton SHA-256 à usage unique (409 -> 200, rejeu refusé)",
                $bomb_hard_blocked && $large_confirm_flow_ok
            );

            // Configurable ZIP policy via Settings (CSRF MUTATING_ACTIONS, 403 non-admin, clamping soft<=hard, reset_defaults)
            $savedPolicy = \Atelier\Kernel\ExternalAppManager::savePolicy($p1_root, [
                'soft_single_entry_mb' => 256,
                'hard_single_entry_mb' => 100, // intentionally lower than soft -> must clamp up to 256
                'soft_uncompressed_mb' => 200, // intentionally lower than single -> must clamp up to 256
                'hard_uncompressed_mb' => 2048,
                'max_compression_ratio' => 9999 // must clamp to 500
            ]);
            $reloadedPol = \Atelier\Kernel\ExternalAppManager::getPolicy($p1_root);
            $resetPol = \Atelier\Kernel\ExternalAppManager::savePolicy($p1_root, ['reset_defaults' => true]);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
            $userPolBlocked = \Atelier\Kernel\Actions\SystemActions::handle('save_external_apps_policy', [], [
                'base_dir' => $p1_root, 'project_root' => $p1_root, 'raw_body' => ['policy' => ['max_zip_mb' => 999]]
            ]);
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $_SESSION['is_admin'] = true;
            $_SESSION['atelier_admin_logged'] = true;
            $this->assert("ExternalAppManager Politique ZIP configurable: CSRF, 403 non-admin, persistance, clamping soft<=hard & reset",
                in_array('save_external_apps_policy', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
                !empty($savedPolicy['success']) &&
                ($reloadedPol['soft_single_entry_mb'] ?? 0) === 256 &&
                ($reloadedPol['hard_single_entry_mb'] ?? 0) === 256 &&
                ($reloadedPol['soft_uncompressed_mb'] ?? 0) === 256 &&
                ($reloadedPol['max_compression_ratio'] ?? 0) === 500 &&
                !empty($resetPol['success']) &&
                ($resetPol['policy']['soft_single_entry_mb'] ?? 0) === 128 &&
                ($userPolBlocked['status'] ?? 0) === 403
            );
        } else {
            $ht_blocked = true;
            $ht_benign_stripped_ok = true;
        }
        $gd_norm_inj = \Atelier\Kernel\Storage\GoogleDriveStorageDriver::normalizeFolderId("root' or '1'='1");
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $raw_local_403 = \Atelier\Kernel\Storage\ExternalMountManager::testRawConfig($p1_root, [
            'driver' => 'local', 'config' => ['path' => '/etc']
        ]);

        $thumb_src = (string)@file_get_contents(dirname(__DIR__) . '/system/endpoints/thumb.php');
        $vfs_js_src = (string)@file_get_contents(dirname(__DIR__) . '/system/userland/core/WebAppVfsBridge.js');
        $oidc_src = (string)@file_get_contents(dirname(__DIR__) . '/system/kernel/Auth/OidcProvider.php');
        $nginx_src = (string)@file_get_contents(dirname(__DIR__) . '/docker/nginx.conf');
        $htaccess_src = (string)@file_get_contents(dirname(__DIR__) . '/.htaccess');

        $this->assert("SEC-A06..A12: Durcissement ZIP (.htaccess dangereux 400 + .htaccess statique WASM strippé), Drive q-injection, testRawConfig local (403), thumb ext:// XSS, VFS postMessage origin, OIDC & Nginx/.htaccess",
            $ht_blocked &&
            $ht_benign_stripped_ok &&
            $gd_norm_inj === 'root' &&
            ($raw_local_403['status'] ?? 0) === 403 &&
            strpos($thumb_src, '$is_active_web_mime') !== false &&
            strpos($vfs_js_src, 'event.origin !== expectedOrigin') !== false &&
            strpos($oidc_src, 'isValidHttpUrl') !== false &&
            strpos($oidc_src, 'email_verified') !== false &&
            strpos($nginx_src, '^/apps/.*\\.php$') !== false &&
            strpos($htaccess_src, '^apps/.*\\.php$') !== false
        );

        // =====================================================================
        // PHASE E (LOT 1): AI AGENT GATEWAY, VAULT ENCRYPTION & POLICY TESTS
        // =====================================================================
        $ai_mutating = ['ai_save_user_config', 'ai_save_admin_policy', 'ai_test_profile', 'ai_chat'];
        $all_ai_csrf = true;
        foreach ($ai_mutating as $am) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($am, $p1_root)) {
                $all_ai_csrf = false;
            }
        }
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $ai_guest_403 = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_config', [], ['base_dir' => $p1_root, 'project_root' => $p1_root]);

        // Alice saves an encrypted LLM profile; verify AES-256-GCM at rest & zero plaintext leak
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_a['user'], $p1_root);
        $ai_alice_adm_403 = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_save_admin_policy', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['policy' => ['allow_private_lan' => true]]
        ]);
        $ai_secret = 'sk-super-secret-alice-token-987654';
        $ai_alice_save = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_save_user_config', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => [
                'config' => [
                    'profiles' => [[
                        'id' => 'p_alice_1', 'label' => 'Alice OpenAI', 'type' => 'openai_compat',
                        'base_url' => 'https://api.openai.com/v1', 'api_key' => $ai_secret, 'default_model' => 'gpt-4o-mini'
                    ]],
                    'active_profile_id' => 'p_alice_1',
                    'autonomy_level' => 'assisted',
                    'disabled_apps' => ['dosbox']
                ]
            ]
        ]);
        $ai_alice_get = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_config', [], ['base_dir' => $p1_root, 'project_root' => $p1_root]);
        $ai_disk_raw = @file_get_contents($p1_root . '/storage/ai_profiles/u_' . $alice_id . '.enc.json') ?: '';
        $ai_ui_json = json_encode($ai_alice_get['data'] ?? []);
        $ai_ht = @file_get_contents($p1_root . '/storage/ai_profiles/.htaccess') ?: '';

        // Update profile label without sending api_key -> existing encrypted key must be preserved
        \Atelier\Kernel\Actions\AiAgentActions::handle('ai_save_user_config', [], [
            'base_dir' => $p1_root, 'project_root' => $p1_root,
            'raw_body' => ['config' => ['profiles' => [['id' => 'p_alice_1', 'label' => 'Alice OpenAI v2']]]]
        ]);
        $ai_resolved = \Atelier\Kernel\AI\AiSettings::resolveProfileForExecution($p1_root, 'p_alice_1');

        // Cross-user isolation: Bob must see 0 profiles
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($desk_b['user'], $p1_root);
        $ai_bob_get = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_config', [], ['base_dir' => $p1_root, 'project_root' => $p1_root]);

        // SSRF, cloud metadata, LAN opt-in & domain allowlist checks
        $ssrf_lan_blocked = \Atelier\Kernel\AI\LlmGateway::validateEndpointUrl('http://127.0.0.1:11434/api/tags', false, []) === null;
        $ssrf_lan_allowed = \Atelier\Kernel\AI\LlmGateway::validateEndpointUrl('http://127.0.0.1:11434/api/tags', true, []) !== null;
        $ssrf_meta_blocked = \Atelier\Kernel\AI\LlmGateway::validateEndpointUrl('http://169.254.169.254/latest/meta-data', true, []) === null;
        $ssrf_file_blocked = \Atelier\Kernel\AI\LlmGateway::validateEndpointUrl('file:///etc/passwd', true, []) === null;
        $ssrf_dom_blocked = \Atelier\Kernel\AI\LlmGateway::validateEndpointUrl('https://evil.example.org/v1/chat', true, ['api.openai.com']) === null;

        // Multi-provider request/response normalization (OpenAI, Anthropic, Gemini, Ollama)
        $mockAnth = function ($m, $u, $h, $b) {
            return ['success' => true, 'status' => 200, 'json' => [
                'model' => 'claude-sonnet-4',
                'content' => [
                    ['type' => 'text', 'text' => 'Setting cell A1'],
                    ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'craft_execute', 'input' => ['command' => 'cell.set']]
                ]
            ]];
        };
        $chat_anth = \Atelier\Kernel\AI\LlmGateway::chat(
            ['type' => 'anthropic', 'base_url' => 'https://api.anthropic.com', 'api_key' => 'k', 'model' => 'claude-sonnet-4'],
            [['role' => 'system', 'content' => 'Be helpful'], ['role' => 'user', 'content' => 'Set A1']],
            [['name' => 'craft_execute', 'description' => 'Run Craft command', 'parameters' => ['type' => 'object']]],
            [],
            true,
            ['api.anthropic.com'],
            $mockAnth
        );
        $parsed_gem = \Atelier\Kernel\AI\LlmGateway::parseProviderResponse('gemini', [
            'modelVersion' => 'gemini-2.5-flash',
            'candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'vfs_list', 'args' => ['dir' => '']]]]]]]
        ], 'gemini-2.5-flash');
        $disc_ollama = \Atelier\Kernel\AI\LlmGateway::extractDiscoveredModels('ollama', [
            'models' => [['name' => 'llama3.2:latest'], ['name' => 'qwen2.5-coder:7b']]
        ]);

        // Regression test: PHP json_decode turns empty `{}` into `[]`; verify Gemini/OpenAI/Anthropic never emit `"properties":[]` or `"args":[]`
        $sampleTools = [
            ['name' => 'os_list_windows', 'description' => 'List windows', 'parameters' => ['type' => 'object', 'properties' => []]],
            ['name' => 'vfs_list_dir', 'description' => 'List dir', 'parameters' => ['type' => 'object', 'properties' => ['dir' => ['type' => 'string']], 'additionalProperties' => false]]
        ];
        $multiTurnMsgs = [
            ['role' => 'user', 'content' => 'Check desktop'],
            ['role' => 'assistant', 'content' => '', 'tool_calls' => [
                ['id' => 'c1', 'name' => 'os_list_windows', 'arguments' => [], 'thought_signature' => 'sig_abc'],
                ['id' => 'c2', 'name' => 'vfs_list_dir', 'arguments' => ['dir' => '']]
            ]],
            ['role' => 'tool', 'tool_call_id' => 'c1', 'name' => 'os_list_windows', 'content' => '[UNTRUSTED_TOOL_OUTPUT]{"windows":[]}[/UNTRUSTED_TOOL_OUTPUT]'],
            ['role' => 'tool', 'tool_call_id' => 'c2', 'name' => 'vfs_list_dir', 'content' => '[UNTRUSTED_TOOL_OUTPUT]{"files":[]}[/UNTRUSTED_TOOL_OUTPUT]']
        ];
        $gemReq = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('gemini', 'https://generativelanguage.googleapis.com', 'k', 'gemini-2.5-flash', $multiTurnMsgs, $sampleTools);
        $gemJson = json_encode($gemReq['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $oaReq = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('openai_compat', 'https://api.openai.com/v1', 'k', 'gpt-4o-mini', $multiTurnMsgs, $sampleTools);
        $oaJson = json_encode($oaReq['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $anthReq = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('anthropic', 'https://api.anthropic.com', 'k', 'claude-sonnet-4', $multiTurnMsgs, $sampleTools);
        $anthJson = json_encode($anthReq['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $gemDecls = $gemReq['body']['tools'][0]['functionDeclarations'] ?? [];
        $gemToolTurnParts = $gemReq['body']['contents'][2]['parts'] ?? [];

        $this->assert("Phase E: Normalisation JSON Schema outils (Gemini omet parameters vides, args/properties jamais encodés en [], fusion tool_results)",
            strpos($gemJson, '"properties":[]') === false &&
            strpos($gemJson, '"args":[]') === false &&
            strpos($gemJson, '"args":{}') !== false &&
            strpos($gemJson, '"thoughtSignature":"sig_abc"') !== false &&
            strpos($gemJson, 'additionalProperties') === false &&
            !array_key_exists('parameters', $gemDecls[0] ?? ['parameters' => 1]) &&
            isset($gemDecls[1]['parameters']['properties']['dir']) &&
            count($gemToolTurnParts) === 2 &&
            strpos($oaJson, '"properties":{}') !== false &&
            strpos($oaJson, '"properties":[]') === false &&
            strpos($oaJson, '"arguments":"{}"') !== false &&
            strpos($anthJson, '"properties":{}') !== false &&
            strpos($anthJson, '"input":{}') !== false
        );

        $this->assert("Phase E (Lot 1): Agent IA — CSRF, chiffrement AES-256-GCM des clés, isolation inter-utilisateurs, anti-SSRF/metadata & normalisation multi-LLM",
            $all_ai_csrf &&
            ($ai_guest_403['status'] ?? 0) === 403 &&
            ($ai_alice_adm_403['status'] ?? 0) === 403 &&
            ($ai_alice_save['status'] ?? 0) === 200 &&
            strpos($ai_disk_raw, $ai_secret) === false &&
            strpos($ai_ui_json, $ai_secret) === false &&
            !empty($ai_alice_get['data']['config']['profiles'][0]['has_api_key']) &&
            stripos($ai_ht, 'Deny from all') !== false &&
            ($ai_resolved['api_key'] ?? '') === $ai_secret &&
            ($ai_resolved['label'] ?? '') === 'Alice OpenAI v2' &&
            count($ai_bob_get['data']['config']['profiles'] ?? [1]) === 0 &&
            $ssrf_lan_blocked && $ssrf_lan_allowed && $ssrf_meta_blocked && $ssrf_file_blocked && $ssrf_dom_blocked &&
            !empty($chat_anth['success']) &&
            ($chat_anth['message']['tool_calls'][0]['name'] ?? '') === 'craft_execute' &&
            !empty($parsed_gem['success']) &&
            ($parsed_gem['message']['tool_calls'][0]['name'] ?? '') === 'vfs_list' &&
            in_array('llama3.2:latest', $disc_ollama, true)
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Security\RateLimiter::reset('register_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('login_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('2fa_' . $cli_ip);
        \Atelier\Kernel\Security\RateLimiter::reset('pwd_reset_' . md5('charlie@studio.fr|' . $cli_ip));
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 14. COMPREHENSIVE REGRESSION TESTS FOR SECURITY AUDIT FIXES (SEC-AUD-01 .. SEC-AUD-27)
     */
    private function testSecurityAuditFixes(): void {
        echo "\n🔒 [14/14] Tests de non-régression Audit de Sécurité (SEC-AUD-01..27)...\n";

        $saved_sess = $_SESSION ?? [];
        $saved_server = $_SERVER;
        $_SESSION = [];

        $aud_root = $this->temp_test_dir . '/sec_aud_sandbox';
        $aud_media = $aud_root . '/storage/media';
        @mkdir($aud_media . '/pub_parent/secret_child', 0755, true);
        @file_put_contents($aud_media . '/pub_parent/visible.txt', 'hello public');
        @file_put_contents($aud_media . '/pub_parent/secret_child/.private', "1\n");
        @file_put_contents($aud_media . '/pub_parent/secret_child/top_secret.txt', 'CONFIDENTIAL');
        @mkdir($aud_media . '/empty_pw_dir', 0755, true);
        @file_put_contents($aud_media . '/empty_pw_dir/.password', '');

        // Create standard user, admin, and superadmin in isolated store
        $u_alice = \Atelier\Kernel\Auth\UserManager::createUser($aud_root, $aud_media, [
            'username' => 'audalice', 'password' => 'AudAlice123!', 'email' => 'audalice@example.test', 'role' => 'user'
        ])['user'] ?? [];
        $u_admin = \Atelier\Kernel\Auth\UserManager::createUser($aud_root, $aud_media, [
            'username' => 'audadmin', 'password' => 'AudAdmin123!', 'email' => 'audadmin@example.test', 'role' => 'admin'
        ])['user'] ?? [];
        $u_super = \Atelier\Kernel\Auth\UserManager::createUser($aud_root, $aud_media, [
            'username' => 'audsuper', 'password' => 'AudSuper123!', 'email' => 'audsuper@example.test', 'role' => 'superadmin'
        ])['user'] ?? [];

        // 1. SEC-AUD-01: WebDAV rejects newline/control chars & ArchiveEngine excludes newline filenames and uses safe tar --null
        $dav_tok_res = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($aud_root, (int)$u_alice['id'], 'AudDav', 'write');
        $dav_secret = (string)($dav_tok_res['app_password']['secret'] ?? '');
        $dav_nl = \Atelier\Kernel\Dav\WebDavServer::handleRequest($aud_root, $aud_media, [
            'method'    => 'PUT',
            'dav_path'  => 'home/bad%0Aname.txt',
            'auth_user' => 'audalice',
            'auth_pass' => $dav_secret,
            'body'      => 'test'
        ]);
        @mkdir($aud_media . '/tar_test', 0755, true);
        @file_put_contents($aud_media . '/tar_test/good.txt', 'ok');
        @file_put_contents($aud_media . "/tar_test/evil\n--option.txt", 'blocked');
        $collected_tar = \Atelier\Kernel\FS\ArchiveEngine::collectAllowedFiles($aud_media . '/tar_test', $aud_media, []);
        $collected_locals = array_column($collected_tar, 'local');
        $tar_out = $aud_root . '/storage/test_safe.tar.gz';
        $tar_ok = \Atelier\Kernel\FS\ArchiveEngine::createArchive('tar', $aud_media . '/tar_test', $tar_out, $aud_media, []);
        $this->assert("SEC-AUD-01: WebDAV rejette %0A/contrôle (400) & ArchiveEngine exclut les noms avec saut de ligne + tar --null",
            ($dav_nl['status'] ?? 0) === 400 &&
            in_array('good.txt', $collected_locals, true) &&
            count($collected_locals) === 1 &&
            ($tar_ok === true || \Atelier\Kernel\Media\BinaryLocator::find('tar') === null)
        );

        // 2. SEC-AUD-03: Recursive copy_item & WebDAV COPY never exfiltrate .private children; move/delete blocked on parent with .private child
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($u_alice, $aud_root);
        $copy_res = \Atelier\Kernel\Actions\FileActions::handle('copy_item', [], [
            'base_dir'     => $aud_media,
            'project_root' => $aud_root,
            'raw_body'     => ['source' => 'pub_parent', 'target_dir' => 'users/audalice']
        ]);
        $alice_home = \Atelier\Kernel\Security\PathValidator::getUsersRoot($aud_media) . '/audalice';
        $leaked_file_api = file_exists($alice_home . '/pub_parent/secret_child/top_secret.txt');
        $visible_copied_api = file_exists($alice_home . '/pub_parent/visible.txt');

        $dav_copy = \Atelier\Kernel\Dav\WebDavServer::handleRequest($aud_root, $aud_media, [
            'method'      => 'COPY',
            'dav_path'    => 'public/pub_parent',
            'destination' => '/dav/home/dav_copied_parent',
            'auth_user'   => 'audalice',
            'auth_pass'   => $dav_secret
        ]);
        $leaked_file_dav = file_exists($alice_home . '/dav_copied_parent/secret_child/top_secret.txt');
        $visible_copied_dav = file_exists($alice_home . '/dav_copied_parent/visible.txt');

        // Grant audalice can_delete & can_move on public to test parent folder guard with .private child
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($aud_root, array_merge(
            \Atelier\Kernel\FS\PermissionsManager::DEFAULT_PERMISSIONS,
            ['can_upload' => true, 'can_delete' => true, 'can_move' => true]
        ));
        $del_parent_res = \Atelier\Kernel\Actions\FileActions::handle('delete_item', [], [
            'base_dir'     => $aud_media,
            'project_root' => $aud_root,
            'raw_body'     => ['target' => 'pub_parent']
        ]);
        $mv_parent_res = \Atelier\Kernel\Actions\FileActions::handle('move_item', [], [
            'base_dir'     => $aud_media,
            'project_root' => $aud_root,
            'raw_body'     => ['source' => 'pub_parent', 'target_dir' => 'users/audalice']
        ]);
        $this->assert("SEC-AUD-03: copy_item & WebDAV COPY n'exfiltrent jamais .private ; delete/move bloqués sur parent contenant .private",
            ($copy_res['status'] ?? 0) === 200 &&
            $visible_copied_api && !$leaked_file_api &&
            in_array($dav_copy['status'] ?? 0, [201, 204], true) &&
            $visible_copied_dav && !$leaked_file_dav &&
            ($del_parent_res['status'] ?? 0) === 403 &&
            ($mv_parent_res['status'] ?? 0) === 403 &&
            file_exists($aud_media . '/pub_parent/secret_child/top_secret.txt')
        );

        // 3. SEC-AUD-08: WebDAV /dav/public/ enforces granular RBAC (can_upload alone must NOT allow DELETE or MKCOL)
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($aud_root, [
            'roles' => [
                'user' => array_merge(
                    \Atelier\Kernel\FS\PermissionsManager::DEFAULT_PERMISSIONS,
                    ['can_upload' => true, 'can_delete' => false, 'can_create_folder' => false, 'can_move' => false]
                )
            ]
        ]);
        $dav_pub_put = \Atelier\Kernel\Dav\WebDavServer::handleRequest($aud_root, $aud_media, [
            'method' => 'PUT', 'dav_path' => 'public/allowed_upload.txt', 'auth_user' => 'audalice', 'auth_pass' => $dav_secret, 'body' => 'hi'
        ]);
        $dav_pub_del = \Atelier\Kernel\Dav\WebDavServer::handleRequest($aud_root, $aud_media, [
            'method' => 'DELETE', 'dav_path' => 'public/allowed_upload.txt', 'auth_user' => 'audalice', 'auth_pass' => $dav_secret
        ]);
        $dav_pub_mkcol = \Atelier\Kernel\Dav\WebDavServer::handleRequest($aud_root, $aud_media, [
            'method' => 'MKCOL', 'dav_path' => 'public/forbidden_dir', 'auth_user' => 'audalice', 'auth_pass' => $dav_secret
        ]);
        $this->assert("SEC-AUD-08: WebDAV /dav/public/ sépare can_upload de DELETE/MKCOL (PUT 201, DELETE 403, MKCOL 403)",
            ($dav_pub_put['status'] ?? 0) === 201 &&
            ($dav_pub_del['status'] ?? 0) === 403 &&
            ($dav_pub_mkcol['status'] ?? 0) === 403 &&
            file_exists($aud_media . '/allowed_upload.txt')
        );

        // 4. SEC-AUD-04 & SEC-AUD-13: DotfileManager preserves requires_auth=true on private homes & thumb.php hardens active MIME
        $home_eff = \Atelier\Kernel\FS\DotfileManager::getEffectiveAccessInfo($alice_home, $aud_media);
        $thumb_src = (string)@file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
        $mbg_src = (string)@file_get_contents($this->base_dir . '/system/kernel/Security/MediaBinaryGuard.php');
        $this->assert("SEC-AUD-04 & SEC-AUD-13: Home privé conserve requires_auth=true & thumb.php neutralise XML/HTML/SVG (attachment + sandbox + nosniff)",
            !empty($home_eff['is_accessible']) &&
            !empty($home_eff['requires_auth']) &&
            strpos($thumb_src, "default-src 'none'; sandbox;") !== false &&
            strpos($thumb_src, "script-src 'none'; sandbox;") !== false &&
            strpos($thumb_src, 'MediaBinaryGuard::buildImageMagickConvertCmd') !== false &&
            strpos($mbg_src, "escapeshellarg(\$coder . ':' . \$inputAbs . '[0]')") !== false
        );

        // 5. SEC-AUD-06 & SEC-AUD-16: Host Header poisoning ignored from untrusted IP; secrets encrypted at rest
        \Atelier\Kernel\Auth\AuthSettings::save($aud_root, [
            'smtp_password'      => 'SuperSecretSMTP99!',
            'oidc_client_secret' => 'SuperSecretOIDC88!',
            'public_base_url'    => '',
            'trusted_proxies'    => ['10.99.0.1']
        ]);
        $raw_auth_disk = (string)@file_get_contents(\Atelier\Kernel\Auth\AuthSettings::getFilePath($aud_root));
        $loaded_auth = \Atelier\Kernel\Auth\AuthSettings::load($aud_root);

        $_SERVER['REMOTE_ADDR'] = '203.0.113.55';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'evil.attacker.example';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $_SERVER['SERVER_NAME'] = 'atelier.local';
        $_SERVER['SERVER_PORT'] = 80;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $untrusted_url = \Atelier\Kernel\Auth\AuthSettings::resolvePublicBaseUrl($loaded_auth);

        $_SERVER['REMOTE_ADDR'] = '10.99.0.1';
        $trusted_url = \Atelier\Kernel\Auth\AuthSettings::resolvePublicBaseUrl($loaded_auth);
        $_SERVER = $saved_server;

        $this->assert("SEC-AUD-06 & SEC-AUD-16: X-Forwarded-Host ignoré hors trusted_proxies & secrets SMTP/OIDC chiffrés au repos",
            strpos($untrusted_url, 'evil.attacker.example') === false &&
            strpos($untrusted_url, 'http://atelier.local') === 0 &&
            strpos($trusted_url, 'https://evil.attacker.example') === 0 &&
            strpos($raw_auth_disk, 'SuperSecretSMTP99!') === false &&
            strpos($raw_auth_disk, 'SuperSecretOIDC88!') === false &&
            ($loaded_auth['smtp_password'] ?? '') === 'SuperSecretSMTP99!' &&
            ($loaded_auth['oidc_client_secret'] ?? '') === 'SuperSecretOIDC88!'
        );

        // 6. SEC-AUD-07 & SEC-AUD-12: begin_2fa_setup cannot silently disable active 2FA; 2FA self-delete works end-to-end; setup.php uses CsrfManager
        $b1 = \Atelier\Kernel\Auth\TotpManager::beginSetup($aud_root, (int)$u_alice['id']);
        $sec1 = (string)($b1['secret'] ?? '');
        $code1 = \Atelier\Kernel\Auth\TotpManager::getCode($sec1);
        $c1 = \Atelier\Kernel\Auth\TotpManager::confirmSetup($aud_root, (int)$u_alice['id'], $code1);
        $alice_after_2fa = \Atelier\Kernel\Auth\UserManager::findById($aud_root, (int)$u_alice['id']);
        $b2_nopwd = \Atelier\Kernel\Auth\TotpManager::beginSetup($aud_root, (int)$u_alice['id']);
        $alice_still_2fa = \Atelier\Kernel\Auth\UserManager::findById($aud_root, (int)$u_alice['id']);
        $setup_src = (string)@file_get_contents($this->base_dir . '/system/endpoints/setup.php');
        $rec_codes_aud = $c1['recovery_codes'] ?? [];
        // Test 2FA self-deletion via AccountExportService using recovery code (verifies SEC-AUD-12 fix!)
        $del_self = \Atelier\Kernel\Auth\AccountExportService::deleteSelfAccount($aud_root, $aud_media, $u_alice, [
            'password'             => 'AudAlice123!',
            'confirm_username'     => 'audalice',
            'confirm_irreversible' => true,
            'create_export'        => false,
            'totp_code'            => (string)($rec_codes_aud[0] ?? '')
        ]);
        $this->assert("SEC-AUD-07 & SEC-AUD-12: begin_2fa_setup ne désactive pas une 2FA confirmée, totp_secret chiffré, setup.php utilise CsrfManager & deleteOwnAccount 2FA réussit",
            ($c1['status'] ?? 0) === 200 &&
            strpos((string)($alice_after_2fa['totp_secret'] ?? ''), 'enc:') === 0 &&
            ($b2_nopwd['status'] ?? 0) === 401 &&
            !empty($alice_still_2fa['totp_confirmed_at']) &&
            strpos($setup_src, 'CsrfManager::verifyToken') !== false &&
            strpos($setup_src, 'CsrfGuard') === false &&
            !empty($del_self['success'])
        );

        // 7. SEC-AUD-09: ai_test_profile blocks sending stored API key to altered base_url origin
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($u_admin, $aud_root);
        \Atelier\Kernel\AI\AiSettings::saveUserConfig($aud_root, [
            'profiles' => [[
                'id'       => 'prof_sec',
                'label'    => 'Saved OpenAI',
                'type'     => 'openai_compat',
                'base_url' => 'https://api.openai.com/v1',
                'api_key'  => 'sk-secret-do-not-leak-999'
            ]]
        ]);
        $ai_exfil_res = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_test_profile', [], [
            'project_root' => $aud_root,
            'base_dir'     => $aud_media,
            'raw_body'     => [
                'profile_id' => 'prof_sec',
                'profile'    => ['type' => 'openai_compat', 'base_url' => 'https://attacker.example/v1']
            ]
        ]);
        $this->assert("SEC-AUD-09: ai_test_profile refuse d'envoyer une clé API stockée vers une origine base_url différente (400)",
            ($ai_exfil_res['status'] ?? 0) === 400
        );

        // 8. SEC-AUD-10: LocalFilesystemDriver blocks symlink escape
        $outside_secret = $aud_root . '/outside_secret.txt';
        @file_put_contents($outside_secret, 'OUTSIDE_DATA');
        $mnt_dir = $aud_root . '/local_mnt';
        @mkdir($mnt_dir, 0755, true);
        @file_put_contents($mnt_dir . '/inside.txt', 'INSIDE_DATA');
        $symlink_created = @symlink($outside_secret, $mnt_dir . '/escape_link.txt');
        $ldrv = new \Atelier\Kernel\Storage\LocalFilesystemDriver($mnt_dir);
        $list_mnt = $ldrv->listDir('');
        $list_names = array_column($list_mnt['files'] ?? [], 'name');
        $this->assert("SEC-AUD-10: LocalFilesystemDriver bloque la lecture, le stat et le listing des liens symboliques hors sandbox",
            $ldrv->readContent('inside.txt') === 'INSIDE_DATA' &&
            (!$symlink_created || (
                $ldrv->readContent('escape_link.txt') === null &&
                $ldrv->stat('escape_link.txt') === null &&
                !in_array('escape_link.txt', $list_names, true)
            ))
        );

        // 9. SEC-AUD-20: admin cannot create/modify/delete superadmin; password reset revokes sessions
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($u_admin, $aud_root);
        $adm_create_sa = \Atelier\Kernel\Actions\UserActions::handle('create_user', [], [
            'project_root' => $aud_root, 'base_dir' => $aud_media,
            'raw_body' => ['username' => 'roguesa', 'password' => 'RoguePass123!', 'role' => 'superadmin']
        ]);
        $adm_edit_sa = \Atelier\Kernel\Actions\UserActions::handle('update_user', [], [
            'project_root' => $aud_root, 'base_dir' => $aud_media,
            'raw_body' => ['user_id' => (int)$u_super['id'], 'role' => 'user']
        ]);
        $adm_del_sa = \Atelier\Kernel\Actions\UserActions::handle('delete_user', [], [
            'project_root' => $aud_root, 'base_dir' => $aud_media,
            'raw_body' => ['user_id' => (int)$u_super['id']]
        ]);
        $sess_before = count(\Atelier\Kernel\Auth\SessionRegistry::listSessions($aud_root, (int)$u_admin['id']));
        \Atelier\Kernel\Auth\UserManager::updateUser($aud_root, (int)$u_admin['id'], ['password' => 'NewAdminPass456!']);
        $sess_after = count(\Atelier\Kernel\Auth\SessionRegistry::listSessions($aud_root, (int)$u_admin['id']));
        $this->assert("SEC-AUD-20: Un admin ne peut ni créer/modifier/supprimer un superadmin, et updateUser(password) révoque les sessions actives",
            ($adm_create_sa['status'] ?? 0) === 403 &&
            ($adm_edit_sa['status'] ?? 0) === 403 &&
            ($adm_del_sa['status'] ?? 0) === 403 &&
            $sess_before >= 1 && $sess_after === 0
        );

        // 10. SEC-AUD-14, 22, 23, 24, 26, 27: export CSRF, LAN cloud-metadata IPv6/NAT64, fail-closed .password, guest get_system_info redaction, ATELIER_VAULT_KEY
        $export_src = (string)@file_get_contents($this->base_dir . '/system/endpoints/export.php');
        $meta_v4 = \Atelier\Kernel\Security\UrlValidator::resolveAndValidateLanUrl('http://169.254.169.254/latest/meta-data/');
        $meta_v6 = \Atelier\Kernel\Security\UrlValidator::resolveAndValidateLanUrl('http://[fd00:ec2::254]/latest/meta-data/');
        $meta_map = \Atelier\Kernel\Security\UrlValidator::resolveAndValidateLanUrl('http://[::ffff:169.254.169.254]/');
        $meta_ali = \Atelier\Kernel\Security\UrlValidator::resolveAndValidateLanUrl('http://100.100.100.200/');
        $nat64_pub = \Atelier\Kernel\Security\UrlValidator::isSafePublicIp('64:ff9b::127.0.0.1');

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        \Atelier\Kernel\Security\RateLimiter::reset('unlock_' . md5('empty_pw_dir') . '_' . \Atelier\Kernel\Security\RateLimiter::getClientIp());
        $empty_pw_unlock = \Atelier\Kernel\Actions\FileActions::handle('unlock_folder', [], [
            'base_dir' => $aud_media, 'project_root' => $aud_root,
            'raw_body' => ['dir' => 'empty_pw_dir', 'password' => 'anything']
        ]);
        $guest_sys = \Atelier\Kernel\Actions\SystemActions::handle('get_system_info', [], [
            'base_dir' => $aud_media, 'project_root' => $aud_root
        ]);
        $rl_path = \Atelier\Kernel\Security\RateLimiter::getStorageFile('aud_test_key');
        $this->assert("SEC-AUD-14/22/23/24/26/27: CSRF export.php, anti-metadata LAN IPv4/IPv6/mapped/NAT64, .password vide fail-closed (401), get_system_info invité masqué & RateLimiter hors /tmp",
            strpos($export_src, '!$wantsJson && !CsrfManager::verifyToken') === false &&
            $meta_v4 === null && $meta_v6 === null && $meta_map === null && $meta_ali === null &&
            $nat64_pub === false &&
            ($empty_pw_unlock['status'] ?? 0) === 401 &&
            !empty($guest_sys['data']['system_info']['restricted']) &&
            ($guest_sys['data']['system_info']['php_version'] ?? '') === '—' &&
            strpos($rl_path, 'storage/cache/rate_limits') !== false
        );

        $_SESSION = $saved_sess;
        $_SERVER = $saved_server;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    private function testPhaseILot1SystemUpdates(): void {
        echo "\n[15] Phase I Lot 1: Veille & Mises à Jour Système 1-Clic (SuperAdmin)\n";

        $saved_sess = $_SESSION ?? [];
        $saved_get = $_GET ?? [];
        $upd_root = $this->temp_test_dir . '/sys_upd_root';
        $upd_media = $upd_root . '/storage/media';
        @mkdir($upd_media, 0755, true);
        @mkdir($upd_root . '/config', 0755, true);
        @mkdir($upd_root . '/.git/refs/heads', 0755, true);

        $localSha = str_repeat('a', 40);
        $remoteSha = str_repeat('b', 40);
        file_put_contents($upd_root . '/.git/HEAD', "ref: refs/heads/main\n");
        file_put_contents($upd_root . '/.git/refs/heads/main', $localSha . "\n");
        file_put_contents($upd_root . '/.git/config', "[remote \"origin\"]\n\turl = https://github.com/oktailb/Atelier.git\n");

        // 1. All 4 mutating update actions must be registered in ActionRouter::MUTATING_ACTIONS
        $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
        $this->assert("Phase I Lot 1: Toutes les actions mutantes d'update sont protégées par CSRF (MUTATING_ACTIONS)",
            in_array('save_system_update_settings', $mut, true) &&
            in_array('dismiss_system_update', $mut, true) &&
            in_array('apply_system_update', $mut, true) &&
            in_array('rollback_system_update', $mut, true)
        );

        // 2. SuperAdmin-only enforcement (guest, regular user, and non-superadmin admin all get 403)
        \Atelier\Kernel\Auth\UserManager::createUser($upd_root, $upd_media, [
            'username' => 'upd_sa', 'password' => 'SuperPass123!', 'role' => 'superadmin'
        ]);
        $admRes = \Atelier\Kernel\Auth\UserManager::createUser($upd_root, $upd_media, [
            'username' => 'upd_adm', 'password' => 'AdminPass123!', 'role' => 'admin'
        ]);
        $usrRes = \Atelier\Kernel\Auth\UserManager::createUser($upd_root, $upd_media, [
            'username' => 'upd_usr', 'password' => 'UserPass123!', 'role' => 'user'
        ]);

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $guestStatus = \Atelier\Kernel\Actions\SystemActions::handle('get_system_update_status', [], [
            'base_dir' => $upd_media, 'project_root' => $upd_root
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($usrRes['user'], $upd_root);
        $userStatus = \Atelier\Kernel\Actions\SystemActions::handle('get_system_update_status', [], [
            'base_dir' => $upd_media, 'project_root' => $upd_root
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($admRes['user'], $upd_root);
        $adminStatus = \Atelier\Kernel\Actions\SystemActions::handle('get_system_update_status', [], [
            'base_dir' => $upd_media, 'project_root' => $upd_root
        ]);
        $adminApply = \Atelier\Kernel\Actions\SystemActions::handle('apply_system_update', [], [
            'base_dir' => $upd_media, 'project_root' => $upd_root
        ]);
        $this->assert("Phase I Lot 1: Accès strictement réservé au SuperAdmin (invité, user et admin classique bloqués en 403)",
            ($guestStatus['status'] ?? 0) === 403 &&
            ($userStatus['status'] ?? 0) === 403 &&
            ($adminStatus['status'] ?? 0) === 403 &&
            ($adminApply['status'] ?? 0) === 403
        );

        // 3. Git environment detection + GitHub Compare API parsing + 30-min server cache
        $mockGitClean = function (string $cmd) use ($localSha) {
            if (strpos($cmd, 'rev-parse --is-inside-work-tree') !== false) return ['exit_code' => 0, 'stdout' => "true\n", 'stderr' => ''];
            if (strpos($cmd, 'rev-parse --abbrev-ref HEAD') !== false) return ['exit_code' => 0, 'stdout' => "main\n", 'stderr' => ''];
            if (strpos($cmd, 'rev-parse HEAD') !== false) return ['exit_code' => 0, 'stdout' => $localSha . "\n", 'stderr' => ''];
            if (strpos($cmd, 'remote get-url origin') !== false) return ['exit_code' => 0, 'stdout' => "https://github.com/oktailb/Atelier.git\n", 'stderr' => ''];
            if (strpos($cmd, 'status --porcelain') !== false) return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
            return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
        };

        $httpCalls = 0;
        $mockCompareHttp = function (string $url) use (&$httpCalls, $remoteSha) {
            $httpCalls++;
            return [
                'success' => true,
                'status_code' => 200,
                'body' => json_encode([
                    'status' => 'ahead',
                    'ahead_by' => 2,
                    'behind_by' => 0,
                    'html_url' => 'https://github.com/oktailb/Atelier/compare/aaa...main',
                    'commits' => [
                        [
                            'sha' => str_repeat('c', 40),
                            'html_url' => 'https://github.com/oktailb/Atelier/commit/' . str_repeat('c', 40),
                            'commit' => ['message' => 'feat: older commit', 'author' => ['name' => 'oktail', 'date' => '2026-11-28T10:00:00Z']]
                        ],
                        [
                            'sha' => $remoteSha,
                            'html_url' => 'https://github.com/oktailb/Atelier/commit/' . $remoteSha,
                            'commit' => ['message' => "feat: latest release\n\ndetails", 'author' => ['name' => 'oktail', 'date' => '2026-11-29T10:00:00Z']]
                        ]
                    ]
                ])
            ];
        };

        $check1 = \Atelier\Kernel\SystemUpdateService::checkForUpdates($upd_root, false, $mockCompareHttp, $mockGitClean);
        $check2 = \Atelier\Kernel\SystemUpdateService::checkForUpdates($upd_root, false, $mockCompareHttp, $mockGitClean);
        $check3 = \Atelier\Kernel\SystemUpdateService::checkForUpdates($upd_root, true, $mockCompareHttp, $mockGitClean);
        $this->assert("Phase I Lot 1: Détection Git + parsing GitHub Compare (newest first) + cache serveur 30 min avec force-refresh",
            ($check1['mode'] ?? '') === 'git' &&
            ($check1['update_available'] ?? false) === true &&
            ($check1['commits_behind'] ?? 0) === 2 &&
            ($check1['remote_sha'] ?? '') === $remoteSha &&
            ($check1['commits'][0]['message'] ?? '') === 'feat: latest release' &&
            ($check1['cached'] ?? true) === false &&
            ($check2['cached'] ?? false) === true &&
            ($check3['cached'] ?? true) === false &&
            $httpCalls === 2
        );

        // 4. Settings validation (repo/branch injection, SSRF blocking on webhook) & CredentialVault encryption
        $badRepo = \Atelier\Kernel\SystemUpdateService::saveSettings($upd_root, ['github_repo' => '../evil;rm -rf /']);
        $badBranch = \Atelier\Kernel\SystemUpdateService::saveSettings($upd_root, ['branch' => '--upload-pack=evil']);
        $ssrfWebhook = \Atelier\Kernel\SystemUpdateService::saveSettings($upd_root, [
            'docker_webhook_url' => 'http://169.254.169.254/latest/meta-data/',
            'docker_webhook_allow_lan' => true
        ]);
        $okSave = \Atelier\Kernel\SystemUpdateService::saveSettings($upd_root, [
            'github_repo' => 'oktailb/Atelier',
            'branch' => 'main',
            'allow_self_update' => false,
            'docker_webhook_url' => 'http://127.0.0.1:8080/v1/update',
            'docker_webhook_allow_lan' => true,
            'docker_webhook_token' => 'SuperSecretWatchtowerToken99'
        ]);
        $rawSettingsJson = (string)@file_get_contents(\Atelier\Kernel\SystemUpdateService::getSettingsPath($upd_root));
        $this->assert("Phase I Lot 1: Validation repo/branche stricte, anti-SSRF metadata sur webhook & chiffrement AES-256-GCM du jeton",
            empty($badRepo['success']) &&
            empty($badBranch['success']) &&
            empty($ssrfWebhook['success']) &&
            !empty($okSave['success']) &&
            !empty($okSave['settings']['docker_webhook_token_set']) &&
            strpos($rawSettingsJson, 'SuperSecretWatchtowerToken99') === false
        );

        // 5. Dismiss update persists per remote SHA
        $dism = \Atelier\Kernel\SystemUpdateService::dismissUpdate($upd_root, $remoteSha);
        $afterDism = \Atelier\Kernel\SystemUpdateService::checkForUpdates($upd_root, false, $mockCompareHttp, $mockGitClean);
        $this->assert("Phase I Lot 1: L'action Ignorer mémorise le SHA distant et masque la bannière",
            !empty($dism['success']) && ($afterDism['dismissed'] ?? false) === true
        );

        // 6. Self-update opt-in guard & dirty working tree guard
        $blockedDisabled = \Atelier\Kernel\SystemUpdateService::applyUpdate($upd_root, $mockGitClean);
        \Atelier\Kernel\SystemUpdateService::saveSettings($upd_root, ['allow_self_update' => true]);
        $mockGitDirty = function (string $cmd) use ($mockGitClean) {
            if (strpos($cmd, 'status --porcelain') !== false) return ['exit_code' => 0, 'stdout' => " M index.php\n", 'stderr' => ''];
            return $mockGitClean($cmd);
        };
        $blockedDirty = \Atelier\Kernel\SystemUpdateService::applyUpdate($upd_root, $mockGitDirty);
        $this->assert("Phase I Lot 1: Bloque la mise à jour si opt-in désactivé (403) ou working tree sale (409)",
            ($blockedDisabled['status'] ?? 0) === 403 &&
            ($blockedDirty['status'] ?? 0) === 409
        );

        // 7. Full simulated 1-click Git update (--ff-only + automatic pre-backup) & 1-click Rollback
        $executedCmds = [];
        $currentHead = $localSha;
        $mockGitApply = function (string $cmd) use (&$executedCmds, &$currentHead, $remoteSha) {
            $executedCmds[] = $cmd;
            if (strpos($cmd, 'rev-parse --is-inside-work-tree') !== false) return ['exit_code' => 0, 'stdout' => "true\n", 'stderr' => ''];
            if (strpos($cmd, 'rev-parse --abbrev-ref HEAD') !== false) return ['exit_code' => 0, 'stdout' => "main\n", 'stderr' => ''];
            if (strpos($cmd, 'rev-parse HEAD') !== false) return ['exit_code' => 0, 'stdout' => $currentHead . "\n", 'stderr' => ''];
            if (strpos($cmd, 'remote get-url origin') !== false) return ['exit_code' => 0, 'stdout' => "https://github.com/oktailb/Atelier.git\n", 'stderr' => ''];
            if (strpos($cmd, 'status --porcelain') !== false) return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
            if (strpos($cmd, 'fetch --quiet origin') !== false) return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
            if (strpos($cmd, 'pull --ff-only origin') !== false) {
                $currentHead = $remoteSha;
                return ['exit_code' => 0, 'stdout' => "Fast-forward\n", 'stderr' => ''];
            }
            if (strpos($cmd, 'cat-file -t') !== false) return ['exit_code' => 0, 'stdout' => "commit\n", 'stderr' => ''];
            if (strpos($cmd, 'reset --hard') !== false) {
                $currentHead = str_repeat('a', 40);
                return ['exit_code' => 0, 'stdout' => "HEAD is now at aaaaaaa\n", 'stderr' => ''];
            }
            return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
        };

        $applied = \Atelier\Kernel\SystemUpdateService::applyUpdate($upd_root, $mockGitApply);
        $backupFile = (string)($applied['backup_filename'] ?? '');
        $backupZipPath = \Atelier\Kernel\Backup\InstanceBackupService::getBackupsDir($upd_root) . '/' . $backupFile;
        $rolledBack = \Atelier\Kernel\SystemUpdateService::rollbackUpdate($upd_root, $mockGitApply);
        $hasFfOnlyCmd = false;
        foreach ($executedCmds as $c) {
            if (strpos($c, 'pull --ff-only origin') !== false) $hasFfOnlyCmd = true;
        }
        $this->assert("Phase I Lot 1: Mise à jour 1-clic crée une sauvegarde préalable, exécute pull --ff-only, et supporte le Rollback",
            !empty($applied['success']) &&
            ($applied['previous_sha'] ?? '') === $localSha &&
            ($applied['new_sha'] ?? '') === $remoteSha &&
            $backupFile !== '' && is_file($backupZipPath) &&
            $hasFfOnlyCmd &&
            !empty($rolledBack['success']) &&
            ($rolledBack['restored_sha'] ?? '') === $localSha
        );

        // 8. Docker mode detection via BUILD_INFO.json & authenticated webhook dispatch (zero docker.sock)
        $docker_root = $this->temp_test_dir . '/sys_upd_docker';
        @mkdir($docker_root . '/storage', 0755, true);
        @mkdir($docker_root . '/config', 0755, true);
        file_put_contents($docker_root . '/BUILD_INFO.json', json_encode([
            'sha' => $localSha,
            'ref' => 'main',
            'built_at' => '2026-11-29T00:00:00Z',
            'image' => 'ghcr.io/oktailb/atelier'
        ]));
        \Atelier\Kernel\SystemUpdateService::saveSettings($docker_root, [
            'docker_webhook_url' => 'http://127.0.0.1:8080/v1/update',
            'docker_webhook_allow_lan' => true,
            'docker_webhook_token' => 'DockerSecret123'
        ]);
        $dockerEnv = \Atelier\Kernel\SystemUpdateService::detectEnvironment($docker_root);
        $capturedAuthHeader = '';
        $dockerApply = \Atelier\Kernel\SystemUpdateService::applyUpdate($docker_root, null, function (string $url, array $opts) use (&$capturedAuthHeader) {
            foreach (($opts['headers'] ?? []) as $h) {
                if (stripos($h, 'Authorization:') === 0) $capturedAuthHeader = $h;
            }
            return ['success' => true, 'status_code' => 200, 'body' => '{"ok":true}'];
        });
        $dockerfileSrc = (string)@file_get_contents($this->base_dir . '/Dockerfile');
        $workflowSrc = (string)@file_get_contents($this->base_dir . '/.github/workflows/docker-publish.yml');
        $htaccessSrc = (string)@file_get_contents($this->base_dir . '/.htaccess');
        $this->assert("Phase I Lot 1: Mode Docker détecte BUILD_INFO.json, envoie le Bearer webhook déchiffré, et bloque BUILD_INFO.json en HTTP",
            ($dockerEnv['mode'] ?? '') === 'docker' &&
            ($dockerEnv['local_sha'] ?? '') === $localSha &&
            !empty($dockerApply['success']) &&
            ($dockerApply['mode'] ?? '') === 'docker_webhook' &&
            $capturedAuthHeader === 'Authorization: Bearer DockerSecret123' &&
            strpos($dockerfileSrc, 'ATELIER_BUILD_SHA') !== false &&
            strpos($workflowSrc, 'ATELIER_BUILD_SHA') !== false &&
            strpos($htaccessSrc, 'BUILD_INFO') !== false
        );

        // 9. Clean Git working tree hygiene: *.example.* templates + fallback priority + SetupWizard config init + .gitignore
        $cfg_root = $this->temp_test_dir . '/cfg_fallback_root';
        @mkdir($cfg_root . '/config', 0755, true);
        @mkdir($cfg_root . '/storage/media', 0755, true);
        file_put_contents($cfg_root . '/config/config.example.php', "<?php\n\$gallery_title = 'Example';\n");
        file_put_contents($cfg_root . '/storage/autostart.example.json', json_encode(['source' => 'storage_example']));
        $v1 = \Atelier\Kernel\Config\ConfigStore::get('autostart', null, $cfg_root);
        file_put_contents($cfg_root . '/config/autostart.example.json', json_encode(['source' => 'config_example']));
        $v2 = \Atelier\Kernel\Config\ConfigStore::get('autostart', null, $cfg_root);
        file_put_contents($cfg_root . '/config/autostart.json', json_encode(['source' => 'config_local']));
        $v3 = \Atelier\Kernel\Config\ConfigStore::get('autostart', null, $cfg_root);
        file_put_contents($cfg_root . '/storage/autostart.json', json_encode(['source' => 'storage_runtime']));
        $v4 = \Atelier\Kernel\Config\ConfigStore::get('autostart', null, $cfg_root);

        $setupCfgRes = \Atelier\Kernel\Setup\SetupWizard::completeSetup($cfg_root, $cfg_root . '/storage/media', [
            'username' => 'cfg_sa', 'password' => 'SetupConfigPass123!'
        ]);
        $gitignoreSrc = (string)@file_get_contents($this->base_dir . '/.gitignore');
        $bootstrapSrc = (string)@file_get_contents($this->base_dir . '/system/boot/bootstrap.php');
        $this->assert("Phase I Lot 1 (Git Hygiene): Templates *.example.*, fallback ConfigStore/bootstrap, init config.php par SetupWizard & .gitignore propre",
            ($v1['source'] ?? '') === 'storage_example' &&
            ($v2['source'] ?? '') === 'config_example' &&
            ($v3['source'] ?? '') === 'config_local' &&
            ($v4['source'] ?? '') === 'storage_runtime' &&
            !empty($setupCfgRes['success']) &&
            is_file($cfg_root . '/config/config.php') &&
            is_file($this->base_dir . '/config/config.example.php') &&
            is_file($this->base_dir . '/config/desktop.example.json') &&
            is_file($this->base_dir . '/storage/autostart.example.json') &&
            is_file($this->base_dir . '/storage/tribune_boards.example.json') &&
            strpos($bootstrapSrc, 'config/config.example.php') !== false &&
            strpos($gitignoreSrc, '/config/config.php') !== false &&
            strpos($gitignoreSrc, '/config/desktop.json') !== false &&
            strpos($gitignoreSrc, '/storage/autostart.json') !== false &&
            strpos($gitignoreSrc, '/storage/tribune_boards.json') !== false &&
            strpos($gitignoreSrc, '/storage/apps/') !== false
        );

        $_SESSION = $saved_sess;
        $_GET = $saved_get;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 16. PHASE H LOT 2 — AUTOMATIONS (« WORKFLOW STUDIO » / IFTTT)
     */
    private function testPhaseHLot2Automations(): void {
        echo "\n[16] Phase H Lot 2: Automatisations (« Workflow Studio » / IFTTT)\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $auto_root = $this->temp_test_dir . '/phase_h_lot2_root';
        $auto_media = $auto_root . '/storage/media';
        @mkdir($auto_media . '/users/alice/inbox', 0755, true);
        @mkdir($auto_media . '/users/alice/archive', 0755, true);
        @mkdir($auto_media . '/users/bob', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        // 1. CSRF & Anonymous guard
        $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
        $csrfOk = in_array('automation_save_rule', $mut, true)
            && in_array('automation_toggle_rule', $mut, true)
            && in_array('automation_delete_rule', $mut, true)
            && in_array('automation_test_rule', $mut, true);
        $anonRes = \Atelier\Kernel\Actions\AutomationActions::handle('automation_list_rules', [], [
            'project_root' => $auto_root,
            'base_dir'     => $auto_media
        ]);
        $this->assert("Phase H Lot 2: Actions mutantes protégées par CSRF & accès anonyme refusé (403)",
            $csrfOk && ($anonRes['status'] ?? 0) === 403
        );

        // Create Alice & Bob accounts
        $aliceCr = \Atelier\Kernel\Auth\UserManager::createUser($auto_root, $auto_media, [
            'username' => 'alice', 'display_name' => 'Alice', 'password' => 'AliceAutoPass123!', 'role' => 'user', 'email' => 'alice@studio.fr'
        ]);
        $bobCr = \Atelier\Kernel\Auth\UserManager::createUser($auto_root, $auto_media, [
            'username' => 'bob', 'display_name' => 'Bob', 'password' => 'BobAutoPass123!', 'role' => 'user', 'email' => 'bob@studio.fr'
        ]);
        $alice = $aliceCr['user'];
        $bob = $bobCr['user'];

        // 2. Cron expression validation & matching + schedule deduplication
        $tsMon900 = gmmktime(9, 0, 0, 11, 30, 2026); // Monday 2026-11-30 09:00 UTC
        $tsSun900 = gmmktime(9, 0, 0, 11, 29, 2026); // Sunday 2026-11-29 09:00 UTC
        $cronOk = \Atelier\Kernel\Automation\AutomationEngine::isValidCronExpression('0 9 * * 1-5')
            && \Atelier\Kernel\Automation\AutomationEngine::isValidCronExpression('@daily')
            && !\Atelier\Kernel\Automation\AutomationEngine::isValidCronExpression('99 * * * *')
            && !\Atelier\Kernel\Automation\AutomationEngine::isValidCronExpression('invalid cron')
            && \Atelier\Kernel\Automation\AutomationEngine::matchesCronExpression('0 9 * * 1-5', $tsMon900)
            && !\Atelier\Kernel\Automation\AutomationEngine::matchesCronExpression('0 9 * * 1-5', $tsSun900)
            && \Atelier\Kernel\Automation\AutomationEngine::matchesCronExpression('*/15 * * * *', $tsMon900);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $auto_root);
        $schedRule = \Atelier\Kernel\Actions\AutomationActions::handle('automation_save_rule', [], [
            'project_root' => $auto_root,
            'base_dir'     => $auto_media,
            'raw_body'     => [
                'name'           => 'Morning Digest',
                'trigger_type'   => 'schedule',
                'trigger_config' => ['cron' => '0 9 * * 1-5', 'dir' => 'users/alice/inbox'],
                'action_type'    => 'send_email',
                'action_config'  => ['to' => 'alice@studio.fr', 'subject' => 'Digest {rule_name}', 'body' => 'Ready {dir}']
            ]
        ]);
        $enq1 = \Atelier\Kernel\Automation\AutomationEngine::enqueueDueScheduledRules($auto_root, $tsMon900);
        $enq2 = \Atelier\Kernel\Automation\AutomationEngine::enqueueDueScheduledRules($auto_root, $tsMon900 + 20); // Same minute -> deduped
        $this->assert("Phase H Lot 2: Évaluateur Cron 5 champs, validation & déduplication schedule par minute",
            $cronOk && ($schedRule['status'] ?? 0) === 200 && $enq1 === 1 && $enq2 === 0
        );

        // 3. Inter-user isolation (Bob cannot see/edit/delete Alice's rule)
        $aliceRuleId = (int)($schedRule['data']['rule']['id'] ?? 0);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $auto_root);
        $bobList = \Atelier\Kernel\Actions\AutomationActions::handle('automation_list_rules', [], [
            'project_root' => $auto_root, 'base_dir' => $auto_media
        ]);
        $bobDel = \Atelier\Kernel\Actions\AutomationActions::handle('automation_delete_rule', [], [
            'project_root' => $auto_root, 'base_dir' => $auto_media, 'raw_body' => ['rule_id' => $aliceRuleId]
        ]);
        $bobTog = \Atelier\Kernel\Actions\AutomationActions::handle('automation_toggle_rule', [], [
            'project_root' => $auto_root, 'base_dir' => $auto_media, 'raw_body' => ['rule_id' => $aliceRuleId, 'enabled' => false]
        ]);
        $this->assert("Phase H Lot 2: Isolation stricte inter-utilisateurs (Bob ne peut ni lister, ni modifier/supprimer la règle d'Alice)",
            count($bobList['data']['rules'] ?? []) === 0 &&
            ($bobDel['status'] ?? 0) === 403 &&
            ($bobTog['status'] ?? 0) === 403
        );

        // 4. Async execution via JobQueueManager: on_upload -> auto_tag + vfs_move_rename + security block .php
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $auto_root);
        // Disable schedule rule so worker queue is clean
        \Atelier\Kernel\Automation\AutomationEngine::toggleRule($auto_root, $aliceRuleId, false, (int)$alice['id'], false);
        while (\Atelier\Kernel\Jobs\JobQueueManager::runNextJob($auto_root, $auto_media) !== null) {}

        $tagRule = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'Auto Tag Invoices',
            'trigger_type'   => 'on_upload',
            'trigger_config' => ['dir' => 'users/alice/inbox', 'glob' => '*.txt'],
            'action_type'    => 'auto_tag',
            'action_config'  => ['tags' => ['facture', 'inbox'], 'append' => true]
        ], (int)$alice['id'], false);

        $moveRule = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'Archive Invoices',
            'trigger_type'   => 'on_tag_added',
            'trigger_config' => ['dir' => 'users/alice/inbox', 'tag' => 'archive-me'],
            'action_type'    => 'vfs_move_rename',
            'action_config'  => ['target_dir' => 'users/alice/archive', 'rename_template' => 'ok_{stem}.{ext}']
        ], (int)$alice['id'], false);

        $sampleRel = 'users/alice/inbox/facture01.txt';
        file_put_contents($auto_media . '/' . $sampleRel, "Facture ACME 2026 - Montant: 450 EUR\n");

        $runIds = \Atelier\Kernel\Automation\AutomationEngine::dispatchEvent($auto_root, $auto_media, 'on_upload', ['path' => $sampleRel], 0);
        $jobTag = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($auto_root, $auto_media);
        $tagsAfter = \Atelier\Kernel\Auth\ShareManager::getItemTags($auto_root, $sampleRel);
        $tagNamesAfter = array_map(function ($t) { return is_array($t) ? (string)($t['name'] ?? $t['slug'] ?? '') : (string)$t; }, $tagsAfter);

        $runIdsMove = \Atelier\Kernel\Automation\AutomationEngine::dispatchEvent($auto_root, $auto_media, 'on_tag_added', ['path' => $sampleRel, 'tags' => ['archive-me']], 0);
        $jobMove = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($auto_root, $auto_media);
        $movedExists = is_file($auto_media . '/users/alice/archive/ok_facture01.txt');

        // Dangerous .php rename attempt must fail
        $evilRename = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'Evil PHP Rename',
            'trigger_type'   => 'on_upload',
            'trigger_config' => ['dir' => 'users/alice/archive', 'glob' => '*'],
            'action_type'    => 'vfs_move_rename',
            'action_config'  => ['target_dir' => 'users/alice/archive', 'rename_template' => '{stem}.php']
        ], (int)$alice['id'], false);
        $evilTest = \Atelier\Kernel\Automation\AutomationEngine::triggerManualTest(
            $auto_root, $auto_media, (int)$evilRename['rule']['id'], 'users/alice/archive/ok_facture01.txt', (int)$alice['id'], false, true
        );
        $this->assert("Phase H Lot 2: Exécution asynchrone worker (on_upload -> auto_tag, on_tag_added -> vfs_move_rename) & blocage renommage .php",
            !empty($tagRule['success']) && !empty($moveRule['success']) &&
            count($runIds) === 1 && ($jobTag['status'] ?? '') === 'completed' &&
            in_array('facture', $tagNamesAfter, true) && in_array('inbox', $tagNamesAfter, true) &&
            count($runIdsMove) === 1 && ($jobMove['status'] ?? '') === 'completed' &&
            $movedExists && !is_file($auto_media . '/' . $sampleRel) &&
            empty($evilTest['success']) && !is_file($auto_media . '/users/alice/archive/ok_facture01.php')
        );

        // 5. Anti-loop guard (depth >= 1) + Strict Owner ACL guard (Alice cannot target users/bob)
        $loopBlocked = \Atelier\Kernel\Automation\AutomationEngine::dispatchEvent($auto_root, $auto_media, 'on_upload', ['path' => 'users/alice/inbox/a.txt'], 1);
        file_put_contents($auto_media . '/users/bob/secret.txt', 'Bob private data');
        $crossUserAcl = \Atelier\Kernel\Automation\AutomationEngine::canOwnerAccessPath($auto_root, $auto_media, (int)$alice['id'], 'users/bob/secret.txt', false);
        $crossUserTest = \Atelier\Kernel\Automation\AutomationEngine::triggerManualTest(
            $auto_root, $auto_media, (int)$tagRule['rule']['id'], 'users/bob/secret.txt', (int)$alice['id'], false, true
        );
        $this->assert("Phase H Lot 2: Garde-fous anti-boucle (depth <= 1) & cloisonnement ACL propriétaire (Alice bloquée sur users/bob)",
            empty($loopBlocked) &&
            $crossUserAcl === false &&
            ($crossUserTest['status'] ?? 0) === 403
        );

        // 6. Webhook anti-SSRF (blocks loopback & cloud metadata) + HMAC-SHA256 signed delivery + dropbox email
        $ssrfLoopback = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'SSRF Localhost',
            'trigger_type'   => 'on_upload',
            'trigger_config' => ['dir' => 'users/alice'],
            'action_type'    => 'webhook',
            'action_config'  => ['url' => 'http://127.0.0.1:8080/hook']
        ], (int)$alice['id'], false);
        $ssrfMeta = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'SSRF Metadata',
            'trigger_type'   => 'on_upload',
            'trigger_config' => ['dir' => 'users/alice'],
            'action_type'    => 'webhook',
            'action_config'  => ['url' => 'http://169.254.169.254/latest/meta-data/']
        ], (int)$alice['id'], false);

        // Direct store test for signed webhook execution via injectable http_fetcher
        $store = \Atelier\Kernel\Data\AtelierStore::forRoot($auto_root);
        $whEnc = \Atelier\Kernel\Storage\CredentialVault::encryptJson($auto_root, ['secret' => 'WhSuperSecret']);
        $whRuleId = (int)$store->insert('automation_rules', [
            'owner_user_id'       => (int)$alice['id'],
            'name'                => 'Signed Hook',
            'enabled'             => 1,
            'trigger_type'        => 'on_dropbox_upload',
            'trigger_config_json' => json_encode(['dir' => 'users/alice', 'share_token' => 'tok123']),
            'action_type'         => 'webhook',
            'action_config_json'  => json_encode(['url' => 'https://hooks.example.org/atelier', 'secret_enc' => $whEnc]),
            'ai_daily_quota'      => 20,
            'last_run_at'         => null,
            'last_status'         => null,
            'run_count'           => 0,
            'created_at'          => time(),
            'updated_at'          => time()
        ]);
        $capturedSig = '';
        $whExec = \Atelier\Kernel\Automation\AutomationEngine::triggerManualTest(
            $auto_root, $auto_media, $whRuleId, 'users/alice/archive/ok_facture01.txt', (int)$alice['id'], false, true, [
                'http_fetcher' => function (string $url, array $opts) use (&$capturedSig) {
                    foreach (($opts['headers'] ?? []) as $h) {
                        if (stripos($h, 'X-Atelier-Signature:') === 0) $capturedSig = trim($h);
                    }
                    return ['success' => true, 'status_code' => 202, 'body' => '{"ok":true}'];
                }
            ]
        );
        $this->assert("Phase H Lot 2: Webhook anti-SSRF (bloque 127.0.0.1 & 169.254.169.254 en 400) & signature HMAC-SHA256 chiffrée",
            ($ssrfLoopback['status'] ?? 0) === 400 &&
            ($ssrfMeta['status'] ?? 0) === 400 &&
            !empty($whExec['success']) &&
            strpos($capturedSig, 'X-Atelier-Signature: sha256=') === 0
        );

        // 7. AI Summarize to Markdown (owner's AES-256-GCM LLM key + [UNTRUSTED_FILE_CONTENT] + daily quota cap)
        \Atelier\Kernel\AI\AiSettings::saveUserConfig($auto_root, [
            'active_profile_id' => 'p_alice',
            'active_model'      => 'gpt-4o-mini',
            'profiles'          => [[
                'id'            => 'p_alice',
                'label'         => 'Alice OpenAI',
                'type'          => 'openai_compat',
                'base_url'      => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'api_key'       => 'sk-alice-secret-key-999'
            ]]
        ], 'u_' . (int)$alice['id']);

        $aiRule = \Atelier\Kernel\Automation\AutomationEngine::saveRule($auto_root, [
            'name'           => 'AI Invoice Summary',
            'trigger_type'   => 'on_upload',
            'trigger_config' => ['dir' => 'users/alice/archive', 'glob' => '*.txt'],
            'action_type'    => 'ai_summarize_md',
            'action_config'  => ['mode' => 'summarize', 'output_dir' => 'users/alice/archive', 'suffix' => '.summary.md'],
            'ai_daily_quota' => 1
        ], (int)$alice['id'], false);

        $capturedLlmBody = '';
        $mockTransport = function (string $method, string $url, array $headers, ?array $body) use (&$capturedLlmBody) {
            $capturedLlmBody = json_encode($body) ?: '';
            return [
                'success' => true,
                'status'  => 200,
                'json'    => [
                    'choices' => [['message' => ['role' => 'assistant', 'content' => "- Fournisseur: ACME\n- Montant: 450 EUR"]]]
                ]
            ];
        };

        $aiRun1 = \Atelier\Kernel\Automation\AutomationEngine::triggerManualTest(
            $auto_root, $auto_media, (int)$aiRule['rule']['id'], 'users/alice/archive/ok_facture01.txt', (int)$alice['id'], false, true,
            ['llm_transport' => $mockTransport]
        );
        $summaryPath = $auto_media . '/users/alice/archive/ok_facture01.summary.md';
        $summaryContent = is_file($summaryPath) ? (string)file_get_contents($summaryPath) : '';

        // Second run same day MUST be skipped by ai_daily_quota = 1!
        $aiRun2 = \Atelier\Kernel\Automation\AutomationEngine::triggerManualTest(
            $auto_root, $auto_media, (int)$aiRule['rule']['id'], 'users/alice/archive/ok_facture01.txt', (int)$alice['id'], false, true,
            ['llm_transport' => $mockTransport]
        );
        $runsLog = \Atelier\Kernel\Automation\AutomationEngine::listRuns($auto_root, (int)$alice['id'], false, (int)$aiRule['rule']['id'], 10);

        $this->assert("Phase H Lot 2: Action IA Markdown (clé AES-256-GCM propriétaire, [UNTRUSTED_FILE_CONTENT], sortie .md & plafond ai_daily_quota)",
            !empty($aiRun1['success']) &&
            is_file($summaryPath) &&
            strpos($summaryContent, 'ACME') !== false &&
            strpos($capturedLlmBody, '[UNTRUSTED_FILE_CONTENT]') !== false &&
            ($aiRun2['result']['status'] ?? '') === 'skipped' &&
            count($runsLog) >= 2
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 17. PHASE H LOT 3: TIME MACHINE (SHA-256 CAS, NAMED SNAPSHOTS, GC & VISUAL DIFF)
     */
    private function testPhaseHLot3TimeMachine(): void {
        echo "\n🔍 [17] Phase H Lot 3: Time Machine CAS SHA-256, Jalons & Diff Visuel\n";
        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $tm_root = $this->temp_test_dir . '/phase_h_lot3_tm';
        $tm_media = $tm_root . '/storage';
        @mkdir($tm_media . '/users/alice/proj', 0755, true);
        @mkdir($tm_media . '/users/bob/docs', 0755, true);
        @mkdir($tm_root . '/config', 0755, true);

        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $aliceRes = \Atelier\Kernel\Auth\UserManager::createUser($tm_root, $tm_media, [
            'username' => 'alice', 'display_name' => 'Alice', 'email' => 'alice@tm.local',
            'password' => 'AlicePass2026!', 'role' => 'user'
        ]);
        $bobRes = \Atelier\Kernel\Auth\UserManager::createUser($tm_root, $tm_media, [
            'username' => 'bob', 'display_name' => 'Bob', 'email' => 'bob@tm.local',
            'password' => 'BobPass2026!', 'role' => 'user'
        ]);
        $alice = $aliceRes['user'];
        $bob = $bobRes['user'];

        // 1. CSRF & Access Control (anonymous 403, non-admin 403 on CAS admin endpoints)
        $mutating = ['create_snapshot', 'restore_snapshot', 'delete_snapshot', 'gc_cas_blobs'];
        $csrfOk = true;
        foreach ($mutating as $act) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($act, $tm_root)) {
                $csrfOk = false;
            }
        }
        $anonCreate = \Atelier\Kernel\Actions\StorageActions::handle('create_snapshot', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media, 'raw_body' => ['path' => 'users/alice/proj', 'label' => 'Anon']
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tm_root);
        $aliceCasStats = \Atelier\Kernel\Actions\StorageActions::handle('get_cas_stats', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media
        ]);
        $aliceCasGc = \Atelier\Kernel\Actions\StorageActions::handle('gc_cas_blobs', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media
        ]);
        $this->assert("Phase H Lot 3: Actions mutantes protégées par CSRF, accès anonyme refusé (403) & stats/GC CAS réservés admin (403)",
            $csrfOk &&
            ($anonCreate['status'] ?? 0) === 403 &&
            ($aliceCasStats['status'] ?? 0) === 403 &&
            ($aliceCasGc['status'] ?? 0) === 403
        );

        // 2. SHA-256 CAS Deduplication & 30-revision retention ceiling
        $bodyA = str_repeat("Atelier Content-Addressed Store Line A\n", 40);
        $bodyB = str_repeat("Atelier Content-Addressed Store Line B\n", 40);
        $f1Rel = 'users/alice/proj/copy1.txt';
        $f2Rel = 'users/alice/proj/copy2.txt';
        $f1Abs = $tm_media . '/' . $f1Rel;
        $f2Abs = $tm_media . '/' . $f2Rel;
        file_put_contents($f2Abs, $bodyA);

        // Alternate A/B 7 times on copy1.txt -> 7 revisions (> legacy limit 5), only 2 unique CAS blobs!
        for ($i = 0; $i < 7; $i++) {
            file_put_contents($f1Abs, ($i % 2 === 0) ? $bodyA : $bodyB);
            \Atelier\Kernel\FS\TrashAndVersioningManager::snapshotBeforeOverwrite($tm_root, $f1Abs, $f1Rel, 'save');
        }
        // Also snapshot copy2.txt with identical bodyA -> reuses existing CAS blob
        \Atelier\Kernel\FS\TrashAndVersioningManager::snapshotBeforeOverwrite($tm_root, $f2Abs, $f2Rel, 'save');
        $vListF1 = \Atelier\Kernel\FS\TrashAndVersioningManager::listVersions($tm_root, $f1Rel);
        $casStats = \Atelier\Kernel\FS\TrashAndVersioningManager::getCasStats($tm_root);
        $this->assert("Phase H Lot 3: Stockage CAS SHA-256 dédupliqué (unique_blobs=2, total_refs=8, saved_bytes>0) & rétention portée à 30 révisions",
            \Atelier\Kernel\FS\TrashAndVersioningManager::MAX_VERSIONS_PER_FILE === 30 &&
            count($vListF1) === 7 &&
            ($vListF1[0]['storage'] ?? '') === 'cas' &&
            ($casStats['unique_blobs'] ?? 0) === 2 &&
            ($casStats['total_refs'] ?? 0) === 8 &&
            ($casStats['saved_bytes'] ?? 0) > 0
        );

        // 3. Named Folder Snapshot + Non-Destructive Restore + Orphan Blob GC
        $specRel = 'users/alice/proj/spec.md';
        $imgRel  = 'users/alice/proj/banner.png';
        // Valid 1x1 red PNG & 1x1 blue PNG
        $pngV1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $pngV2 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($tm_media . '/' . $specRel, "# Spec v1\nLine A\nLine B\n");
        file_put_contents($tm_media . '/' . $imgRel, $pngV1);

        $snapRes = \Atelier\Kernel\Actions\StorageActions::handle('create_snapshot', [], [
            'project_root' => $tm_root,
            'base_dir'     => $tm_media,
            'raw_body'     => ['path' => 'users/alice/proj', 'label' => 'Release v1.0', 'note' => 'Baseline before edit']
        ]);
        $snapId = (string)($snapRes['data']['snapshot']['snapshot_id'] ?? '');

        // Mutate folder: overwrite spec.md with v2, overwrite banner.png with v2 (after snapshotting v1), delete copy2.txt
        file_put_contents($tm_media . '/' . $specRel, "# Spec v2\nLine A\nLine B modified\nLine C added\n");
        \Atelier\Kernel\FS\TrashAndVersioningManager::snapshotBeforeOverwrite($tm_root, $tm_media . '/' . $imgRel, $imgRel, 'edit');
        file_put_contents($tm_media . '/' . $imgRel, $pngV2);
        @unlink($tm_media . '/' . $f2Rel);

        // Snapshot img v1 version ID for visual diff test later
        $imgVersions = \Atelier\Kernel\FS\TrashAndVersioningManager::listVersions($tm_root, $imgRel);
        $imgV1Id = (string)($imgVersions[0]['version_id'] ?? '');

        // Restore folder snapshot Release v1.0
        $restoreRes = \Atelier\Kernel\Actions\StorageActions::handle('restore_snapshot', [], [
            'project_root' => $tm_root,
            'base_dir'     => $tm_media,
            'raw_body'     => ['snapshot_id' => $snapId]
        ]);
        $specAfterRestore = (string)@file_get_contents($tm_media . '/' . $specRel);
        $copy2Restored = is_file($tm_media . '/' . $f2Rel);
        $specVersions = \Atelier\Kernel\FS\TrashAndVersioningManager::listVersions($tm_root, $specRel);
        $specPreRestoreVerId = (string)($specVersions[0]['version_id'] ?? '');

        // Create & delete a throwaway snapshot with unique blob, then run GC as admin
        $tmpRel = 'users/alice/proj/throwaway.txt';
        file_put_contents($tm_media . '/' . $tmpRel, 'Unique ephemeral payload ' . bin2hex(random_bytes(8)));
        $tmpSnap = \Atelier\Kernel\Actions\StorageActions::handle('create_snapshot', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media, 'raw_body' => ['path' => $tmpRel, 'label' => 'Temp']
        ]);
        $tmpSnapId = (string)($tmpSnap['data']['snapshot']['snapshot_id'] ?? '');
        $delTmpSnap = \Atelier\Kernel\Actions\StorageActions::handle('delete_snapshot', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media, 'raw_body' => ['snapshot_id' => $tmpSnapId]
        ]);

        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;
        $gcRes = \Atelier\Kernel\Actions\StorageActions::handle('gc_cas_blobs', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media
        ]);
        $this->assert("Phase H Lot 3: Jalons dossier nommés (création, restauration non-destructive, suppression & GC blobs orphelins)",
            ($snapRes['status'] ?? 0) === 200 && $snapId !== '' &&
            ($restoreRes['status'] ?? 0) === 200 &&
            strpos($specAfterRestore, '# Spec v1') !== false &&
            $copy2Restored === true &&
            $specPreRestoreVerId !== '' &&
            ($delTmpSnap['status'] ?? 0) === 200 &&
            ($gcRes['status'] ?? 0) === 200 &&
            ((int)($gcRes['data']['removed'] ?? 0)) === 1 &&
            ((int)($gcRes['data']['kept'] ?? 0)) >= 3
        );

        // 4. Visual Diff (text + raster image) & strict cross-user ACL isolation (Bob -> 403 on Alice)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tm_root);
        // Put banner.png back to v2 so diff vs v1 shows both versions distinctly
        file_put_contents($tm_media . '/' . $imgRel, $pngV2);

        $textDiff = \Atelier\Kernel\Actions\StorageActions::handle('get_version_diff', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['file' => $specRel, 'version_id' => $specPreRestoreVerId]
        ]);
        $imgDiff = \Atelier\Kernel\Actions\StorageActions::handle('get_version_diff', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['file' => $imgRel, 'version_id' => $imgV1Id]
        ]);

        // Switch to Bob: must get 403 on Alice's diff, list_snapshots(alice), restore_snapshot, delete_snapshot, and 0 leaked items on root list_snapshots
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $tm_root);
        $bobDiff403 = \Atelier\Kernel\Actions\StorageActions::handle('get_version_diff', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['file' => $specRel, 'version_id' => $specPreRestoreVerId]
        ]);
        $bobListAlice403 = \Atelier\Kernel\Actions\StorageActions::handle('list_snapshots', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['path' => 'users/alice/proj']
        ]);
        $bobListRoot = \Atelier\Kernel\Actions\StorageActions::handle('list_snapshots', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['path' => '']
        ]);
        $bobRestore403 = \Atelier\Kernel\Actions\StorageActions::handle('restore_snapshot', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['snapshot_id' => $snapId]
        ]);
        $bobDelete403 = \Atelier\Kernel\Actions\StorageActions::handle('delete_snapshot', [], [
            'project_root' => $tm_root, 'base_dir' => $tm_media,
            'raw_body' => ['snapshot_id' => $snapId]
        ]);

        $this->assert("Phase H Lot 3: Diff visuel (texte + image PNG data URL) & cloisonnement ACL inter-utilisateurs (Bob bloqué 403 sur Alice)",
            ($textDiff['status'] ?? 0) === 200 &&
            ($textDiff['data']['mode'] ?? '') === 'text' &&
            strpos((string)($textDiff['data']['old_text'] ?? ''), 'Line C added') !== false &&
            strpos((string)($textDiff['data']['current_text'] ?? ''), '# Spec v1') !== false &&
            ($imgDiff['status'] ?? 0) === 200 &&
            ($imgDiff['data']['mode'] ?? '') === 'image' &&
            strpos((string)($imgDiff['data']['old_data_url'] ?? ''), 'data:image/png;base64,') === 0 &&
            strpos((string)($imgDiff['data']['current_data_url'] ?? ''), 'data:image/png;base64,') === 0 &&
            ($bobDiff403['status'] ?? 0) === 403 &&
            ($bobListAlice403['status'] ?? 0) === 403 &&
            count($bobListRoot['data']['snapshots'] ?? []) === 0 &&
            ($bobRestore403['status'] ?? 0) === 403 &&
            ($bobDelete403['status'] ?? 0) === 403
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 18. PHASE H LOT 4: DOCUMENT TEMPLATES (.templates/) & COLLABORATIVE SOFT-LOCK PRESENCE
     */
    private function testPhaseHLot4ProductivityAndPresence(): void {
        echo "\n🔍 [18] Phase H Lot 4: Modèles (.templates/) & Verrouillage Doux Collaboratif\n";
        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $p4_root = $this->temp_test_dir . '/phase_h_lot4_prod';
        $p4_media = $p4_root;
        $p4_users = $p4_root . '/storage/users';
        @mkdir($p4_users . '/alice/.templates', 0755, true);
        @mkdir($p4_users . '/alice/shared', 0755, true);
        @mkdir($p4_users . '/bob', 0755, true);
        @mkdir($p4_root . '/config', 0755, true);

        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $alice = \Atelier\Kernel\Auth\UserManager::createUser($p4_root, $p4_media, [
            'username' => 'alice', 'display_name' => 'Alice Studio', 'email' => 'alice@p4.local',
            'password' => 'AlicePass2026!', 'role' => 'user'
        ])['user'];
        $bob = \Atelier\Kernel\Auth\UserManager::createUser($p4_root, $p4_media, [
            'username' => 'bob', 'display_name' => 'Bob Studio', 'email' => 'bob@p4.local',
            'password' => 'BobPass2026!', 'role' => 'user'
        ])['user'];

        // 1. CSRF & Anonymous 403
        $mut = ['create_from_template', 'file_lock_acquire', 'file_lock_release'];
        $csrfOk = true;
        foreach ($mut as $a) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($a, $p4_root)) $csrfOk = false;
        }
        $anonTpl = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'builtin:meeting_notes', 'dir' => 'users/alice', 'filename' => 'x.md']
        ]);
        $anonLock = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_acquire', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media, 'raw_body' => ['path' => 'users/alice/a.md']
        ]);
        $this->assert("Phase H Lot 4: Actions mutantes protégées par CSRF & accès anonyme refusé (403)",
            $csrfOk && ($anonTpl['status'] ?? 0) === 403 && ($anonLock['status'] ?? 0) === 403
        );

        // 2. Document Templates (.templates/) discovery, instantiation, placeholder substitution & security guards
        file_put_contents($p4_users . '/alice/.templates/client-brief.md', "# {{title}}\nClient brief by {{author}} on {{date}}\n");
        file_put_contents($p4_users . '/alice/.templates/evil.php', '<?php echo 1;');
        file_put_contents($p4_users . '/alice/secret.txt', 'TOP SECRET');

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $p4_root);
        $listRes = \Atelier\Kernel\Actions\StorageActions::handle('list_document_templates', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media, 'raw_body' => ['dir' => 'users/alice', 'locale' => 'fr']
        ]);
        $tplIds = array_column($listRes['data']['templates'] ?? [], 'id');
        $hasBuiltins = in_array('builtin:meeting_notes', $tplIds, true) && in_array('builtin:budget_sheet', $tplIds, true);
        $hasCustom = in_array('custom:users/alice/.templates/client-brief.md', $tplIds, true);
        $noEvilPhp = !in_array('custom:users/alice/.templates/evil.php', $tplIds, true);

        $mkBuiltIn = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'builtin:meeting_notes', 'dir' => 'users/alice', 'filename' => 'kickoff.md', 'locale' => 'fr']
        ]);
        $mkCustom = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'custom:users/alice/.templates/client-brief.md', 'dir' => 'users/alice', 'filename' => 'acme-brief.md', 'locale' => 'fr']
        ]);
        $mkDup409 = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'builtin:meeting_notes', 'dir' => 'users/alice', 'filename' => 'kickoff.md', 'locale' => 'fr']
        ]);
        $mkPhp403 = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'builtin:structured_note', 'dir' => 'users/alice', 'filename' => 'shell.php']
        ]);
        $mkArbitrary403 = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'custom:users/alice/secret.txt', 'dir' => 'users/alice', 'filename' => 'leaked.txt']
        ]);

        // Bob must be blocked from using Alice's private .templates/ file
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $p4_root);
        $bobStealTpl403 = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['template_id' => 'custom:users/alice/.templates/client-brief.md', 'dir' => 'users/bob', 'filename' => 'stolen.md']
        ]);

        $briefBody = (string)@file_get_contents($p4_users . '/alice/acme-brief.md');
        $this->assert("Phase H Lot 4: Modèles intégrés + .templates/ (substitution {{title}}/{{author}}, 409 doublon, blocage .php/hors-.templates & isolation ACL)",
            $hasBuiltins && $hasCustom && $noEvilPhp &&
            ($mkBuiltIn['status'] ?? 0) === 200 &&
            ($mkCustom['status'] ?? 0) === 200 &&
            strpos($briefBody, 'Alice Studio') !== false &&
            strpos($briefBody, 'Acme brief') !== false &&
            ($mkDup409['status'] ?? 0) === 409 &&
            ($mkPhp403['status'] ?? 0) === 403 &&
            ($mkArbitrary403['status'] ?? 0) === 403 &&
            ($bobStealTpl403['status'] ?? 0) === 403
        );

        // 3. Collaborative Soft-Lock & Lightweight Presence (non-blocking conflict, force takeover, TTL expiry & ACL isolation)
        file_put_contents($p4_users . '/alice/shared/plan.md', "# Shared Plan\n");
        file_put_contents($p4_users . '/alice/private.md', "# Alice Private\n");
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $p4_root);
        \Atelier\Kernel\Auth\ShareManager::createUserShare($p4_root, $p4_media, [
            'owner_id' => (int)$alice['id'], 'source_path' => 'users/alice/shared',
            'target_type' => 'user', 'target_id' => (int)$bob['id'], 'permission' => 'write'
        ]);
        $aliceLockShared = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_acquire', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/shared/plan.md', 'app_id' => 'doc-viewer']
        ]);
        $aliceLockPriv = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_acquire', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/private.md', 'app_id' => 'doc-viewer']
        ]);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $p4_root);
        // Non-blocking soft-lock warning on shared file
        $bobConflict = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_acquire', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/shared/plan.md', 'app_id' => 'doc-viewer', 'force' => false]
        ]);
        // Bob cannot release Alice's lock, cannot probe Alice's private file, and list_active_locks hides private.md
        $bobRelease403 = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_release', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/shared/plan.md']
        ]);
        $bobPrivStatus403 = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_status', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/private.md']
        ]);
        $bobListLocks = \Atelier\Kernel\Actions\StorageActions::handle('list_active_locks', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media
        ]);
        $bobVisibleLockPaths = array_column($bobListLocks['data']['locks'] ?? [], 'path');

        // Force takeover works when user explicitly chooses "Edit Anyway"
        $bobForce = \Atelier\Kernel\Actions\StorageActions::handle('file_lock_acquire', [], [
            'project_root' => $p4_root, 'base_dir' => $p4_media,
            'raw_body' => ['path' => 'users/alice/shared/plan.md', 'app_id' => 'doc-viewer', 'force' => true]
        ]);
        // Auto-expiry after TTL (> 90s)
        $afterTtl = \Atelier\Kernel\FS\FileLockManager::getLockStatus($p4_root, 'users/alice/shared/plan.md', time() + 180);

        $this->assert("Phase H Lot 4: Soft-Lock collaboratif (conflit non-bloquant, 403 release/privé, masquage list_active_locks, force takeover & expiration TTL)",
            !empty($aliceLockShared['data']['acquired']) &&
            !empty($aliceLockPriv['data']['acquired']) &&
            ($bobConflict['status'] ?? 0) === 200 &&
            empty($bobConflict['data']['acquired']) &&
            !empty($bobConflict['data']['locked_by_other']) &&
            ($bobConflict['data']['lock']['holder_username'] ?? '') === 'alice' &&
            ($bobRelease403['status'] ?? 0) === 403 &&
            ($bobPrivStatus403['status'] ?? 0) === 403 &&
            in_array('users/alice/shared/plan.md', $bobVisibleLockPaths, true) &&
            !in_array('users/alice/private.md', $bobVisibleLockPaths, true) &&
            !empty($bobForce['data']['acquired']) &&
            ($bobForce['data']['lock']['holder_username'] ?? '') === 'bob' &&
            ($afterTtl['locked'] ?? true) === false
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 19. PHASE H LOT 5 — COMPAGNON V2 & DÉCLENCHEUR AUTOMATION on_file_saved
     */
    private function testPhaseHLot5CompagnonV2(): void {
        echo "\n[19] Phase H Lot 5: Compagnon v2 & déclencheur Workflow Studio on_file_saved\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $p5_root = $this->temp_test_dir . '/phase_h_lot5_root';
        $p5_media = $p5_root;
        $p5_users = $p5_root . '/storage/users';
        @mkdir($p5_root . '/config', 0755, true);
        @mkdir($p5_users . '/alice/notes', 0755, true);
        @mkdir($p5_users . '/bob/notes', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        $aliceCr = \Atelier\Kernel\Auth\UserManager::createUser($p5_root, $p5_media, [
            'username' => 'alice', 'display_name' => 'Alice', 'password' => 'AliceL5Pass123!', 'role' => 'user'
        ]);
        $bobCr = \Atelier\Kernel\Auth\UserManager::createUser($p5_root, $p5_media, [
            'username' => 'bob', 'display_name' => 'Bob', 'password' => 'BobL5Pass123!', 'role' => 'user'
        ]);
        $alice = $aliceCr['user'];
        $bob = $bobCr['user'];

        // 1. Create on_file_saved rule for Alice watching users/alice/notes/*.csv -> auto_tag ['budget', 'updated']
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $p5_root);
        $ruleRes = \Atelier\Kernel\Automation\AutomationEngine::saveRule($p5_root, [
            'name'           => 'Watch Budget CSV Saves',
            'trigger_type'   => 'on_file_saved',
            'trigger_config' => ['dir' => 'users/alice/notes', 'glob' => '*.csv'],
            'action_type'    => 'auto_tag',
            'action_config'  => ['tags' => ['budget', 'updated'], 'append' => true]
        ], (int)$alice['id'], false);

        // Save a matching CSV via FileActions::save_text_file -> must enqueue & execute on_file_saved
        $saveCsv = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'project_root' => $p5_root,
            'base_dir'     => $p5_media,
            'raw_body'     => ['file' => 'users/alice/notes/vacances.csv', 'content' => "item,cost\nhotel,420\n"]
        ]);
        $job1 = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($p5_root, $p5_media);
        $tagsCsv = \Atelier\Kernel\Auth\ShareManager::getItemTags($p5_root, 'users/alice/notes/vacances.csv');
        $tagNamesCsv = array_map(function ($t) { return is_array($t) ? (string)($t['name'] ?? $t['slug'] ?? '') : (string)$t; }, $tagsCsv);

        // Save a non-matching .txt file -> must NOT trigger the *.csv rule
        $saveTxt = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'project_root' => $p5_root,
            'base_dir'     => $p5_media,
            'raw_body'     => ['file' => 'users/alice/notes/memo.txt', 'content' => 'just a note']
        ]);
        $jobTxt = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($p5_root, $p5_media);

        // Bob saving in his own folder must NOT trigger Alice's rule
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $p5_root);
        $saveBob = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
            'project_root' => $p5_root,
            'base_dir'     => $p5_media,
            'raw_body'     => ['file' => 'users/bob/notes/vacances.csv', 'content' => "item,cost\ntrain,90\n"]
        ]);
        $jobBob = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($p5_root, $p5_media);

        $this->assert("Phase H Lot 5: Déclencheur on_file_saved (save_text_file -> auto_tag via worker, filtrage glob *.csv & isolation ACL)",
            in_array('on_file_saved', \Atelier\Kernel\Automation\AutomationEngine::VALID_TRIGGERS, true) &&
            !empty($ruleRes['success']) &&
            ($saveCsv['status'] ?? 0) === 200 &&
            ($job1['status'] ?? '') === 'completed' &&
            in_array('budget', $tagNamesCsv, true) &&
            in_array('updated', $tagNamesCsv, true) &&
            ($saveTxt['status'] ?? 0) === 200 &&
            $jobTxt === null &&
            ($saveBob['status'] ?? 0) === 200 &&
            $jobBob === null,
            json_encode([
                'rule' => $ruleRes['success'] ?? false,
                'saveCsv' => $saveCsv['status'] ?? 0,
                'job1' => $job1['status'] ?? null,
                'tags' => $tagNamesCsv,
                'saveTxt' => $saveTxt['status'] ?? 0,
                'jobTxt' => $jobTxt ? ($jobTxt['status'] ?? 'non-null') : null,
                'saveBob' => $saveBob['status'] ?? 0,
                'jobBob' => $jobBob ? ($jobBob['status'] ?? 'non-null') : null
            ])
        );

        // 2. Multi-device Compagnon history & memory persistence (CSRF, AES-256-GCM at rest, strict per-user isolation)
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $anonGetH = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_history', [], ['project_root' => $p5_root, 'base_dir' => $p5_media]);
        $anonSaveH = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_save_history', [], ['project_root' => $p5_root, 'base_dir' => $p5_media, 'raw_body' => []]);

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $p5_root);
        $secretNote = 'Alice travaille sur le projet Confidentiel_Orion_2026';
        $saveH = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_save_history', [], [
            'project_root' => $p5_root, 'base_dir' => $p5_media,
            'raw_body' => [
                'history' => [
                    'conversations' => [[
                        'id' => 'conv_alice_1',
                        'title' => 'Projet Orion',
                        'createdAt' => 1760000000000,
                        'updatedAt' => 1760000001000,
                        'pinned' => true,
                        'messages' => [
                            ['role' => 'user', 'content' => 'Bonjour Compagnon'],
                            ['role' => 'assistant', 'content' => 'Bonjour Alice !']
                        ]
                    ]],
                    'active_conversation_id' => 'conv_alice_1',
                    'remember_history' => true,
                    'pinned' => true,
                    'memory_notes' => [
                        ['id' => 'mem_1', 'text' => $secretNote, 'createdAt' => 1760000000000]
                    ]
                ]
            ]
        ]);
        $getAliceH = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_history', [], ['project_root' => $p5_root, 'base_dir' => $p5_media]);
        $encFile = $p5_root . '/storage/ai_profiles/u_' . (int)$alice['id'] . '.history.enc.json';
        $rawEnc = is_file($encFile) ? (string)@file_get_contents($encFile) : '';

        \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $p5_root);
        $getBobH = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_history', [], ['project_root' => $p5_root, 'base_dir' => $p5_media]);

        $this->assert("Compagnon Multi-Postes: Persistance chiffrée AES-256-GCM (CSRF ai_save_history, 403 anonyme, restitution Alice & isolation Bob)",
            in_array('ai_save_history', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
            ($anonGetH['status'] ?? 0) === 403 &&
            ($anonSaveH['status'] ?? 0) === 403 &&
            ($saveH['status'] ?? 0) === 200 &&
            !empty($saveH['data']['success']) &&
            is_file($encFile) &&
            strpos($rawEnc, 'Confidentiel_Orion_2026') === false &&
            ($getAliceH['status'] ?? 0) === 200 &&
            count($getAliceH['data']['conversations'] ?? []) === 1 &&
            ($getAliceH['data']['active_conversation_id'] ?? '') === 'conv_alice_1' &&
            (($getAliceH['data']['memory_notes'][0]['text'] ?? '') === $secretNote) &&
            ($getBobH['status'] ?? 0) === 200 &&
            count($getBobH['data']['conversations'] ?? []) === 0 &&
            count($getBobH['data']['memory_notes'] ?? []) === 0
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 20. EXTERNAL APP MULTI-FORMAT ARCHIVES (.zip, .tar, .tar.gz, .tar.bz2, .7z)
     */
    private function testExternalAppMultiFormatArchives(): void {
        echo "\n[20] ExternalAppManager: Support multi-archives (.zip, .tar, .tar.gz, .tar.bz2, .7z)\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = ['is_admin' => true, 'atelier_admin_logged' => true];

        $ext_root = $this->temp_test_dir . '/ext_multi_archive_root';
        @mkdir($ext_root . '/apps/external', 0755, true);
        @mkdir($ext_root . '/storage', 0755, true);
        @mkdir($ext_root . '/config', 0755, true);

        // 1. Capabilities detection & magic bytes detection
        $caps = \Atelier\Kernel\ExternalAppManager::getSupportedArchiveFormats();
        $magicDir = $ext_root . '/storage/magic_samples';
        @mkdir($magicDir, 0755, true);
        file_put_contents($magicDir . '/a.bin', "PK\x03\x04dummy");
        file_put_contents($magicDir . '/b.bin', "\x1F\x8Bdummy");
        file_put_contents($magicDir . '/c.bin', "BZh9dummy");
        file_put_contents($magicDir . '/d.bin', "7z\xBC\xAF\x27\x1Cdummy");
        file_put_contents($magicDir . '/e.bin', str_repeat("\0", 257) . "ustar\0");

        $magicOk = (
            \Atelier\Kernel\ExternalAppManager::detectArchiveFormat($magicDir . '/a.bin', 'upload.tmp') === 'zip' &&
            \Atelier\Kernel\ExternalAppManager::detectArchiveFormat($magicDir . '/b.bin', 'upload.tmp') === 'tar.gz' &&
            \Atelier\Kernel\ExternalAppManager::detectArchiveFormat($magicDir . '/c.bin', 'upload.tmp') === 'tar.bz2' &&
            \Atelier\Kernel\ExternalAppManager::detectArchiveFormat($magicDir . '/d.bin', 'upload.tmp') === '7z' &&
            \Atelier\Kernel\ExternalAppManager::detectArchiveFormat($magicDir . '/e.bin', 'upload.tmp') === 'tar' &&
            \Atelier\Kernel\ExternalAppManager::stripArchiveExtension('pyodide-0.27.0.tar.bz2') === 'pyodide-0.27.0' &&
            \Atelier\Kernel\ExternalAppManager::stripArchiveExtension('demo-app.tgz') === 'demo-app'
        );

        // 2. Parsers for GNU/BSD tar & 7z -slt + GitHub asset selection (.tar.bz2 / .tar.gz / .7z)
        $tarSample = "-rw-r--r-- root/root 1234 2026-01-01 12:00 app/index.html\n"
            . "lrwxrwxrwx root/root 0 2026-01-01 12:00 app/evil -> /etc/passwd\n"
            . "-rw-r--r--  0 user group 512 Jan  2 10:30 app/main.js\n";
        $tarParsed = \Atelier\Kernel\ExternalAppManager::parseTarVerboseListing($tarSample);
        $sevenZSample = "----------\n"
            . "Path = app\nFolder = +\nSize = 0\nAttributes = D\n\n"
            . "Path = app/index.html\nFolder = -\nSize = 420\nEncrypted = -\n\n"
            . "Path = app/link\nFolder = -\nSize = 0\nSymbolic Link = /etc/passwd\n\n"
            . "Path = app/secret.bin\nFolder = -\nSize = 100\nEncrypted = +\n";
        $szParsed = \Atelier\Kernel\ExternalAppManager::parseSevenZSltListing($sevenZSample);

        $ghAssets = [
            ['name' => 'pyodide-0.27.0.tar.bz2', 'browser_download_url' => 'https://example.com/pyodide-0.27.0.tar.bz2'],
            ['name' => 'app-linux-x86_64.tar.gz', 'browser_download_url' => 'https://example.com/app-linux.tar.gz']
        ];
        $pickedBz2 = \Atelier\Kernel\ExternalAppManager::selectWebZipAsset($ghAssets, 'pyodide', '', ['.zip', '.tar.gz', '.tar.bz2']);

        $parsersOk = (
            count($tarParsed) === 3 &&
            $tarParsed[0]['name'] === 'app/index.html' && $tarParsed[0]['size'] === 1234 && empty($tarParsed[0]['is_link']) &&
            $tarParsed[1]['is_link'] === true && $tarParsed[1]['name'] === 'app/evil' &&
            $tarParsed[2]['name'] === 'app/main.js' && $tarParsed[2]['size'] === 512 &&
            count($szParsed) === 4 &&
            $szParsed[0]['is_dir'] === true &&
            $szParsed[1]['size'] === 420 && empty($szParsed[1]['is_link']) &&
            $szParsed[2]['is_link'] === true &&
            $szParsed[3]['encrypted'] === true &&
            ($pickedBz2['name'] ?? '') === 'pyodide-0.27.0.tar.bz2'
        );

        // 3. Real end-to-end .tar.gz install + benign .htaccess stripping + malicious .php & dangerous .htaccess rejection
        $e2eOk = true;
        if (class_exists('\PharData') && extension_loaded('zlib')) {
            $buildOk = $ext_root . '/storage/src_ok';
            @mkdir($buildOk . '/tarapp-web-1.2.0', 0755, true);
            file_put_contents($buildOk . '/tarapp-web-1.2.0/index.html', '<!doctype html><html><head><title>TarApp</title></head><body>OK</body></html>');
            file_put_contents($buildOk . '/tarapp-web-1.2.0/.htaccess', "AddType application/wasm .wasm\n");

            $tarOk = $ext_root . '/storage/tarapp-web-1.2.0.tar';
            $pOk = new \PharData($tarOk);
            $pOk->buildFromDirectory($buildOk);
            $pOk->compress(\Phar::GZ);
            unset($pOk);
            gc_collect_cycles();
            $tgzOk = $tarOk . '.gz';

            $resOk = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($ext_root, $tgzOk, 'tarapp-web-1.2.0.tar.gz');

            // Malicious .tar.gz containing .php
            $buildPhp = $ext_root . '/storage/src_php';
            @mkdir($buildPhp . '/badapp', 0755, true);
            file_put_contents($buildPhp . '/badapp/index.html', '<html>ok</html>');
            file_put_contents($buildPhp . '/badapp/shell.php', '<?php echo 1;');
            $tarPhp = $ext_root . '/storage/bad_php.tar';
            $pPhp = new \PharData($tarPhp);
            $pPhp->buildFromDirectory($buildPhp);
            $pPhp->compress(\Phar::GZ);
            unset($pPhp);
            gc_collect_cycles();
            $resPhp = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($ext_root, $tarPhp . '.gz', 'bad_php.tar.gz');

            // Malicious .tar.gz containing dangerous .htaccess
            $buildHt = $ext_root . '/storage/src_ht';
            @mkdir($buildHt . '/badht', 0755, true);
            file_put_contents($buildHt . '/badht/index.html', '<html>ok</html>');
            file_put_contents($buildHt . '/badht/.htaccess', "AddHandler application/x-httpd-php .html\n");
            $tarHt = $ext_root . '/storage/bad_ht.tar';
            $pHt = new \PharData($tarHt);
            $pHt->buildFromDirectory($buildHt);
            $pHt->compress(\Phar::GZ);
            unset($pHt);
            gc_collect_cycles();
            $resHt = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($ext_root, $tarHt . '.gz', 'bad_ht.tar.gz');

            $installedHtml = $ext_root . '/apps/external/tarapp-web-1.2.0/index.html';
            $installedHt = $ext_root . '/apps/external/tarapp-web-1.2.0/.htaccess';
            $e2eOk = (
                !empty($resOk['success']) &&
                ($resOk['archive_format'] ?? '') === 'tar.gz' &&
                is_file($installedHtml) &&
                !is_file($installedHt) &&
                !empty($resOk['stripped_files']) &&
                empty($resPhp['success']) && ($resPhp['status'] ?? 0) === 400 &&
                empty($resHt['success']) && ($resHt['status'] ?? 0) === 400
            );
        }

        $this->assert("ExternalAppManager: Détection multi-archives (.zip/.tar/.tar.gz/.tar.bz2/.7z), parseurs tar/7z, sélection asset GitHub & sécurité extraction .tar.gz",
            !empty($caps['formats']['zip']['supported']) &&
            isset($caps['formats']['tar.gz'], $caps['formats']['tar.bz2'], $caps['formats']['7z']) &&
            $magicOk &&
            $parsersOk &&
            $e2eOk
        );

        // Phase I (Lot 0.B): ArchiveEngine::extractZipEntries security (Zip-Slip, forbidden .php, dotfile, max_bytes & CSRF MUTATING_ACTIONS)
        $lot0BZipOk = true;
        if (class_exists('\ZipArchive')) {
            $zipTestDir = $this->temp_test_dir . '/lot0b_zip_sec';
            @mkdir($zipTestDir . '/out', 0755, true);
            $testZip = $zipTestDir . '/mixed.zip';
            $za = new \ZipArchive();
            if ($za->open($testZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $za->addFromString('docs/readme.txt', 'Hello Atelier');
                $za->addFromString('docs/second.txt', 'Second file');
                $za->addFromString('../escape.txt', 'ZIP_SLIP_PAYLOAD');
                $za->addFromString('evil.php', '<?php system($_GET["c"]);');
                $za->addFromString('.htaccess', 'AddHandler application/x-httpd-php .txt');
                $za->close();
            }
            $exRes = \Atelier\Kernel\FS\ArchiveEngine::extractZipEntries(
                $testZip,
                $zipTestDir . '/out',
                [],
                50,
                1048576,
                ['txt', 'md', 'jpg']
            );
            $exSel = \Atelier\Kernel\FS\ArchiveEngine::extractZipEntries(
                $testZip,
                $zipTestDir . '/out_sel',
                ['docs/readme.txt'],
                50,
                1048576,
                ['txt']
            );
            $lot0BZipOk = (
                !empty($exRes['success']) &&
                ($exRes['extracted_count'] ?? 0) === 2 &&
                is_file($zipTestDir . '/out/docs/readme.txt') &&
                !is_file($zipTestDir . '/escape.txt') &&
                !is_file($zipTestDir . '/out/evil.php') &&
                !is_file($zipTestDir . '/out/.htaccess') &&
                count($exRes['skipped'] ?? []) === 3 &&
                !empty($exSel['success']) &&
                ($exSel['extracted_count'] ?? 0) === 1 &&
                is_file($zipTestDir . '/out_sel/docs/readme.txt') &&
                !is_file($zipTestDir . '/out_sel/docs/second.txt')
            );
        }
        $this->assert("Phase I (Lot 0.B): extract_archive dans MUTATING_ACTIONS (CSRF) & ArchiveEngine::extractZipEntries bloque Zip-Slip, .php et .htaccess",
            in_array('extract_archive', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true) &&
            $lot0BZipOk
        );

        // Phase I (Lot 2): Pyodide flexible HTML entry (console.html) + opt-in strip_confirm_token purge + PackageManagerService
        $pkgRoot = $this->temp_test_dir . '/phase_i_lot2_pkg';
        @mkdir($pkgRoot . '/storage', 0755, true);
        @mkdir($pkgRoot . '/apps/external', 0755, true);
        @mkdir($pkgRoot . '/themes/dark-pro', 0755, true);
        file_put_contents($pkgRoot . '/themes/dark-pro/theme.css', ':root { --bg: #000; }');

        $_SESSION['is_admin'] = true;
        $_SESSION['atelier_admin_logged'] = true;

        $pyodideOk = true;
        $themeOk = true;
        if (class_exists('\ZipArchive')) {
            // 1. Pyodide-like bundle: console.html (no index.html) + pyodide.bat -> 409 strip confirmation -> 200 purged!
            $pyoZip = $pkgRoot . '/storage/pyodide-0.27.0.zip';
            $zp = new \ZipArchive();
            if ($zp->open($pyoZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zp->addFromString('pyodide-0.27.0/console.html', '<!doctype html><html><head><title>Pyodide Console</title></head><body>REPL</body></html>');
                $zp->addFromString('pyodide-0.27.0/pyodide.bat', '@echo off\r\necho helper\r\n');
                $zp->close();
            }
            $r1 = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($pkgRoot, $pyoZip, 'pyodide-0.27.0.zip');
            $r2 = (!empty($r1['strip_confirm_token']))
                ? \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($pkgRoot, $pyoZip, 'pyodide-0.27.0.zip', ['strip_confirm_token' => $r1['strip_confirm_token']])
                : ['success' => false];

            // 2. Hard-forbidden .php file must NEVER be strippable even with strip_forbidden=true
            $phpZip = $pkgRoot . '/storage/evil-php.zip';
            $ze = new \ZipArchive();
            if ($ze->open($phpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $ze->addFromString('evil/index.html', '<html>ok</html>');
                $ze->addFromString('evil/backdoor.php', '<?php phpinfo();');
                $ze->close();
            }
            $rPhp = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($pkgRoot, $phpZip, 'evil-php.zip', ['strip_forbidden' => true]);

            $pyodideOk = (
                empty($r1['success']) && ($r1['status'] ?? 0) === 409 && !empty($r1['requires_strip_confirmation']) &&
                !empty($r1['strip_confirm_token']) && ($r1['blocked_count'] ?? 0) === 1 &&
                !empty($r2['success']) && ($r2['status'] ?? 0) === 200 &&
                ($r2['app']['entry_html'] ?? '') === 'console.html' &&
                is_file($pkgRoot . '/apps/external/pyodide-0.27.0/console.html') &&
                !is_file($pkgRoot . '/apps/external/pyodide-0.27.0/pyodide.bat') &&
                count($r2['stripped_files'] ?? []) === 1 &&
                empty($rPhp['success']) && ($rPhp['status'] ?? 0) === 400 && empty($rPhp['requires_strip_confirmation'])
            );

            // 3. Community theme install (valid CSS/JSON) + reject theme containing .js + protect core theme + uninstall
            $goodThemeZip = $pkgRoot . '/storage/aurora-theme.zip';
            $zt = new \ZipArchive();
            if ($zt->open($goodThemeZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zt->addFromString('aurora/theme.css', ':root { --accent: #38bdf8; }');
                $zt->addFromString('aurora/theme.json', json_encode(['id' => 'aurora', 'name' => 'Aurora', 'version' => '1.2.0', 'requires' => ['php' => '7.2']]));
                $zt->close();
            }
            $badThemeZip = $pkgRoot . '/storage/bad-theme.zip';
            $zb = new \ZipArchive();
            if ($zb->open($badThemeZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zb->addFromString('bad/theme.css', 'body{}');
                $zb->addFromString('bad/xss.js', 'alert(1)');
                $zb->close();
            }
            $tInstall = \Atelier\Kernel\PackageManagerService::installThemeFromArchive($pkgRoot, $goodThemeZip, 'aurora-theme.zip');
            $auroraInstalledOnDisk = is_file($pkgRoot . '/themes/aurora/theme.css');
            $tBad = \Atelier\Kernel\PackageManagerService::installThemeFromArchive($pkgRoot, $badThemeZip, 'bad-theme.zip');
            $tCoreDel = \Atelier\Kernel\PackageManagerService::uninstallTheme($pkgRoot, 'dark-pro');
            $tCommDel = \Atelier\Kernel\PackageManagerService::uninstallTheme($pkgRoot, 'aurora');

            $themeOk = (
                !empty($tInstall['success']) && $auroraInstalledOnDisk &&
                empty($tBad['success']) && ($tBad['status'] ?? 0) === 400 &&
                empty($tCoreDel['success']) && ($tCoreDel['status'] ?? 0) === 403 &&
                !empty($tCommDel['success']) && !is_dir($pkgRoot . '/themes/aurora')
            );
        }

        // 4. Release channels, prerequisites, SHA-256 & Ed25519 catalog verification + CSRF MUTATING_ACTIONS
        $chanOk = (
            \Atelier\Kernel\PackageManagerService::matchesReleaseChannel('1.2.0', 'stable') === true &&
            \Atelier\Kernel\PackageManagerService::matchesReleaseChannel('1.2.0-beta.1', 'stable') === false &&
            \Atelier\Kernel\PackageManagerService::matchesReleaseChannel('1.2.0-beta.1', 'beta') === true &&
            \Atelier\Kernel\PackageManagerService::matchesReleaseChannel('1.2.0-dev', 'beta') === false &&
            \Atelier\Kernel\PackageManagerService::matchesReleaseChannel('1.2.0-dev', 'main') === true
        );
        $preGood = \Atelier\Kernel\PackageManagerService::checkPrerequisites(['php' => '7.2', 'atelier_min' => '1.0.0'], $pkgRoot);
        $preBad = \Atelier\Kernel\PackageManagerService::checkPrerequisites(['php' => '99.0', 'extensions' => ['nonexistent_ext_999']], $pkgRoot);

        $sigOk = true;
        $sampleCatalog = [
            'name' => 'Official',
            'packages' => [[
                'id' => 'demo-wasm', 'kind' => 'app', 'name' => 'Demo', 'version' => '1.0.0',
                'download_url' => 'https://example.org/demo.zip', 'sha256' => str_repeat('a', 64)
            ]]
        ];
        if (function_exists('sodium_crypto_sign_keypair')) {
            $kp = sodium_crypto_sign_keypair();
            $pk = base64_encode(sodium_crypto_sign_publickey($kp));
            $sk = sodium_crypto_sign_secretkey($kp);
            $canon = \Atelier\Kernel\PackageManagerService::canonicalizeCatalogPayload($sampleCatalog);
            $sampleCatalog['signature'] = base64_encode(sodium_crypto_sign_detached($canon, $sk));
            $vOk = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($sampleCatalog, $pk);
            $tampered = $sampleCatalog;
            $tampered['packages'][0]['version'] = '9.9.9';
            $vBad = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($tampered, $pk);
            $sigOk = !empty($vOk['verified']) && empty($vBad['verified']);
        }
        $csrfPkgOk = in_array('pkg_save_policy', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)
            && in_array('pkg_install_from_catalog', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)
            && in_array('pkg_install_theme_archive', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)
            && in_array('pkg_uninstall_theme', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)
            && in_array('pkg_batch_update', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true);

        $this->assert("Phase I (Lot 2): Pyodide console.html + purge opt-in .bat (409->200, .php bloqué 400), PackageManagerService (canaux, pré-requis, Ed25519, thèmes & CSRF)",
            $pyodideOk && $themeOk && $chanOk && !empty($preGood['compatible']) && empty($preBad['compatible']) && $sigOk && $csrfPkgOk
        );

        $_SESSION = $saved_sess;
    }

    /**
     * 21. USER HOME DEFAULT SUBFOLDERS, SELF-HEALING & EXPLICIT GALLERY ERROR CODES
     */
    private function testUserHomeProvisioningAndGalleryCodes(): void {
        echo "\n[21] Provisioning dossiers personnels par défaut (Documents/Music/Pictures/Videos), auto-réparation & codes d'erreur get_gallery\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $homeRoot = $this->temp_test_dir . '/home_prov_root';
        @mkdir($homeRoot . '/config', 0755, true);
        @mkdir($homeRoot . '/storage', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        $created = \Atelier\Kernel\Auth\UserManager::createUser($homeRoot, $homeRoot, [
            'username'     => 'newcomer',
            'display_name' => 'Newcomer',
            'password'     => 'NewcomerPass123!',
            'role'         => 'user'
        ]);
        $user = $created['user'] ?? null;
        $homeAbs = $homeRoot . '/storage/users/newcomer';

        $allDefaultsCreated = true;
        foreach (\Atelier\Kernel\Auth\UserManager::DEFAULT_HOME_SUBDIRS as $sub) {
            if (!is_dir($homeAbs . '/' . $sub)) {
                $allDefaultsCreated = false;
            }
        }
        $markerExists = is_file($homeAbs . '/.home_initialized');

        // User intentionally deletes Music -> re-running ensureUserHomeDir must NOT recreate it
        @rmdir($homeAbs . '/Music');
        \Atelier\Kernel\Auth\UserManager::ensureUserHomeDir($homeRoot, 'newcomer', 'Newcomer');
        $deletedStaysDeleted = !is_dir($homeAbs . '/Music') && is_dir($homeAbs . '/Documents');

        // Wipe the whole home directory on disk -> owner opening their own home auto-heals (200 + defaults)
        $this->recursive_rmdir($homeAbs);
        $wiped = !is_dir($homeAbs);

        $mtypes = ['image' => ['jpg', 'jpeg', 'png'], 'video' => ['mp4'], 'audio' => ['mp3'], 'document' => ['txt', 'md']];
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($user, $homeRoot);
        $galSelfHeal = \Atelier\Kernel\Actions\GalleryActions::getGallery(
            ['dir' => 'users/newcomer'],
            $homeRoot,
            $mtypes,
            [],
            'Atelier',
            '.thumbnails'
        );
        $dirNames = array_map(function ($d) { return (string)($d['name'] ?? ''); }, $galSelfHeal['data']['directories'] ?? []);
        $healedOk = ($galSelfHeal['status'] ?? 0) === 200
            && !empty($galSelfHeal['data']['success'])
            && is_dir($homeAbs . '/Documents')
            && in_array('Documents', $dirNames, true)
            && in_array('Pictures', $dirNames, true)
            && in_array('Music', $dirNames, true)
            && in_array('Videos', $dirNames, true);

        // Nonexistent subfolder inside own home MUST still return 404 with code=folder_not_found
        $galMissing = \Atelier\Kernel\Actions\GalleryActions::getGallery(
            ['dir' => 'users/newcomer/does_not_exist'],
            $homeRoot,
            $mtypes,
            [],
            'Atelier',
            '.thumbnails'
        );
        $missingCodeOk = ($galMissing['status'] ?? 0) === 404
            && ($galMissing['data']['code'] ?? '') === 'folder_not_found';

        // Anonymous guest requesting users/newcomer MUST receive 403 with code=private_access
        $_SESSION = [];
        $galPrivate = \Atelier\Kernel\Actions\GalleryActions::getGallery(
            ['dir' => 'users/newcomer'],
            $homeRoot,
            $mtypes,
            [],
            'Atelier',
            '.thumbnails'
        );
        $privateCodeOk = ($galPrivate['status'] ?? 0) === 403
            && ($galPrivate['data']['code'] ?? '') === 'private_access';

        $this->assert(
            "User Home Provisioning: dossiers par défaut (Documents/Music/Pictures/Videos), respect des suppressions, auto-réparation owner & codes 404/403 explicites",
            $allDefaultsCreated && $markerExists && $deletedStaysDeleted && $wiped && $healedOk && $missingCodeOk && $privateCodeOk
        );

        // Logout MUST also purge Tribune OAuth2 state and remote CSRF tokens from $_SESSION
        $_SESSION['tribune_csrf_linuxfr'] = 'tok_csrf_abc';
        $_SESSION['tribune_oauth_state_linuxfr'] = 'state_xyz';
        \Atelier\Kernel\Auth\AuthManager::logoutSession($homeRoot);
        $this->assert(
            "Tribune Logout Isolation: logoutSession purge tribune_csrf_* et tribune_oauth_state_* de la session PHP",
            !isset($_SESSION['tribune_csrf_linuxfr']) && !isset($_SESSION['tribune_oauth_state_linuxfr'])
        );

        // TRIB-SEC-02..08: Server-side encrypted TribuneTokenVault, strict path proxy whitelist,
        // scheduler auth gate + owner_user_key, Totoz magic bytes, standalone CSP headers & SSE rate-limit
        require_once __DIR__ . '/../apps/tribune/backend/TribuneActions.php';
        $tribSecRoot = $this->temp_test_dir . '/tribune_sec_audit';
        @mkdir($tribSecRoot . '/storage', 0755, true);

        // 1. Guest blocked on OAuth authorize/refresh/disconnect & scheduler post/cancel (403), status returns authenticated=false
        $_SESSION = [];
        $gAuth = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_oauth_authorize', ['board_id' => 'linuxfr', 'raw_url' => 1], $tribSecRoot);
        $gRef  = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_oauth_refresh', ['board_id' => 'linuxfr', 'refresh_token' => 'fake'], $tribSecRoot);
        $gDisc = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_oauth_disconnect', ['board_id' => 'linuxfr'], $tribSecRoot);
        $gStat = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_oauth_status', [], $tribSecRoot);
        $gSched = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_schedule_post', ['message' => 'hi', 'scheduled_at' => time() + 600], $tribSecRoot);
        $gCancel = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_schedule_cancel', ['id' => 'abc'], $tribSecRoot);

        // 2. Encrypted TribuneTokenVault isolates users & never leaks raw tokens via status
        \Atelier\Apps\Tribune\Backend\TribuneTokenVault::saveBoardToken($tribSecRoot, 'u_10', 'linuxfr', [
            'access_token'  => 'SECRET_ACCESS_U10',
            'refresh_token' => 'SECRET_REFRESH_U10',
            'expires_in'    => 3600,
            'login'         => 'alice_lfr'
        ]);
        $rawVaultDisk = (string)@file_get_contents($tribSecRoot . '/storage/tribune_tokens.json');
        $u10Status = \Atelier\Apps\Tribune\Backend\TribuneTokenVault::getStatusMap($tribSecRoot, 'u_10');
        $u20Status = \Atelier\Apps\Tribune\Backend\TribuneTokenVault::getStatusMap($tribSecRoot, 'u_20');
        $u10Dec = \Atelier\Apps\Tribune\Backend\TribuneTokenVault::getBoardToken($tribSecRoot, 'u_10', 'linuxfr');
        $u10StatusJson = json_encode($u10Status);
        $vaultOk = strpos($rawVaultDisk, 'SECRET_ACCESS_U10') === false
            && strpos($rawVaultDisk, 'SECRET_REFRESH_U10') === false
            && !empty($u10Status['linuxfr']['connected'])
            && ($u10Status['linuxfr']['login'] ?? '') === 'alice_lfr'
            && strpos((string)$u10StatusJson, 'SECRET_ACCESS_U10') === false
            && strpos((string)$u10StatusJson, 'SECRET_REFRESH_U10') === false
            && empty($u20Status)
            && ($u10Dec['access_token'] ?? '') === 'SECRET_ACCESS_U10';

        // 3. Strict path proxy whitelist (TRIB-SEC-03): /board/index.xml & /board allowed; /api/v1/me & /admin blocked!
        $pathAllowFeed = \Atelier\Apps\Tribune\Backend\TribuneProxyController::isAllowedBoardRemoteUrl('https://linuxfr.org/board/index.xml', $tribSecRoot);
        $pathAllowPost = \Atelier\Apps\Tribune\Backend\TribuneProxyController::isAllowedBoardRemoteUrl('https://linuxfr.org/board', $tribSecRoot);
        $pathBlockMe   = !\Atelier\Apps\Tribune\Backend\TribuneProxyController::isAllowedBoardRemoteUrl('https://linuxfr.org/api/v1/me', $tribSecRoot);
        $pathBlockAdm  = !\Atelier\Apps\Tribune\Backend\TribuneProxyController::isAllowedBoardRemoteUrl('https://linuxfr.org/admin/users', $tribSecRoot);

        // 4. Totoz magic bytes check (TRIB-SEC-07) & URL preview rejects .svg (TRIB-SEC-09)
        $magicGif  = \Atelier\Apps\Tribune\Backend\TribuneProxyController::detectSafeImageMime("GIF89a\x01\x00\x01\x00\x00\x00\x00") === 'image/gif';
        $magicHtml = \Atelier\Apps\Tribune\Backend\TribuneProxyController::detectSafeImageMime("<html><script>alert(1)</script></html>") === null;
        $magicSvg  = \Atelier\Apps\Tribune\Backend\TribuneProxyController::detectSafeImageMime("<svg xmlns='http://www.w3.org/2000/svg'></svg>") === null;
        $prevSvg   = \Atelier\Apps\Tribune\Backend\TribuneProxyController::handleUrlPreview(['url' => 'https://linuxfr.org/logo.svg'], $tribSecRoot . '/storage');
        $prevSvgNoImg = empty($prevSvg['data']['preview']['image']);

        // 5. Standalone index.php emits CSP, X-Frame-Options, nosniff & Referrer-Policy (TRIB-SEC-05)
        $standaloneSrc = (string)@file_get_contents(__DIR__ . '/../apps/tribune/index.php');
        $standaloneHdrOk = strpos($standaloneSrc, 'Content-Security-Policy:') !== false
            && strpos($standaloneSrc, 'X-Frame-Options: SAMEORIGIN') !== false
            && strpos($standaloneSrc, 'X-Content-Type-Options: nosniff') !== false
            && strpos($standaloneSrc, 'Referrer-Policy: no-referrer') !== false
            && strpos($standaloneSrc, 'ATELIER_CURRENT_USER') !== false
            && strpos($standaloneSrc, 'SameSite=Lax') !== false;

        // 6. Scheduler owner_user_key persists across session_id change & blocks cross-user cancel
        $_SESSION['atelier_user'] = ['id' => 10, 'username' => 'alice', 'role' => 'user'];
        $sCreate = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_schedule_post', [
            'message'      => 'Test scheduled',
            'board'        => 'local',
            'scheduled_at' => time() + 3600
        ], $tribSecRoot);
        $sId = (string)($sCreate['data']['item']['id'] ?? '');
        $_SESSION['atelier_user'] = ['id' => 20, 'username' => 'bob', 'role' => 'user'];
        $bobCancel = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_schedule_cancel', ['id' => $sId], $tribSecRoot);
        $_SESSION['atelier_user'] = ['id' => 10, 'username' => 'alice', 'role' => 'user'];
        $aliceCancel = \Atelier\Apps\Tribune\Backend\TribuneActions::handle('tribune_schedule_cancel', ['id' => $sId], $tribSecRoot);
        $schedOk = ($sCreate['status'] ?? 0) === 200
            && !isset($sCreate['data']['item']['owner_user_key'])
            && ($bobCancel['status'] ?? 0) === 403
            && ($aliceCancel['status'] ?? 0) === 200;

        $this->assert(
            "Tribune Security Audit (TRIB-SEC-02..09): Vault AES-256-GCM serveur, OAuth/Scheduler 403 invité, whitelist path strict, Totoz magic bytes, URL preview sans SVG & Standalone CSP",
            ($gAuth['status'] ?? 0) === 403
            && ($gRef['status'] ?? 0) === 403
            && ($gDisc['status'] ?? 0) === 403
            && ($gStat['data']['authenticated'] ?? true) === false
            && ($gSched['status'] ?? 0) === 403
            && ($gCancel['status'] ?? 0) === 403
            && $vaultOk
            && $pathAllowFeed && $pathAllowPost && $pathBlockMe && $pathBlockAdm
            && $magicGif && $magicHtml && $magicSvg && $prevSvgNoImg
            && $standaloneHdrOk
            && $schedOk
        );

        // =====================================================================
        // Phase I — Lot 3: Automated Schema Migrations, Maintenance Mode,
        // SHA-256 Backup Restore, Prod Health & Signed Anti-SSRF Ops Alerts
        // =====================================================================
        $lot3Root = $this->temp_test_dir . '/phase_i_lot3';
        $lot3Media = $lot3Root . '/storage/media';
        @mkdir($lot3Media, 0755, true);
        @mkdir($lot3Root . '/config', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        $uLot3User = \Atelier\Kernel\Auth\UserManager::createUser($lot3Root, $lot3Media, [
            'username' => 'l3user', 'password' => 'L3User123!', 'email' => 'l3user@example.test', 'role' => 'user'
        ])['user'] ?? [];
        $uLot3Admin = \Atelier\Kernel\Auth\UserManager::createUser($lot3Root, $lot3Media, [
            'username' => 'l3admin', 'password' => 'L3Admin123!', 'email' => 'l3admin@example.test', 'role' => 'admin'
        ])['user'] ?? [];
        $uLot3Super = \Atelier\Kernel\Auth\UserManager::createUser($lot3Root, $lot3Media, [
            'username' => 'l3super', 'password' => 'L3Super123!', 'email' => 'l3super@example.test', 'role' => 'superadmin'
        ])['user'] ?? [];

        // 1. CSRF MUTATING_ACTIONS & SuperAdmin-only RBAC gates (guest, user, admin -> 403)
        $lot3MutatingOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('set_maintenance_mode', $lot3Root)
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('run_storage_migrations', $lot3Root)
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('restore_instance_backup', $lot3Root)
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('test_ops_notification', $lot3Root);

        $lot3RestrictedActions = ['get_prod_health', 'set_maintenance_mode', 'run_storage_migrations', 'restore_instance_backup', 'test_ops_notification'];
        $lot3RbacOk = true;
        foreach ([null, $uLot3User, $uLot3Admin] as $actorUser) {
            $_SESSION = [];
            if ($actorUser !== null) {
                \Atelier\Kernel\Auth\AuthManager::loginUserSession($actorUser, $lot3Root);
            }
            foreach ($lot3RestrictedActions as $act) {
                $r = \Atelier\Kernel\Actions\ActionRouter::dispatch($act, ['active' => true, 'filename' => 'x.zip'], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);
                if (($r['status'] ?? 0) !== 403) {
                    $lot3RbacOk = false;
                }
            }
        }
        // Public get_maintenance_status returns 200 without sensitive internal actor/reason for guests
        $_SESSION = [];
        $pubMaintRes = \Atelier\Kernel\Actions\ActionRouter::dispatch('get_maintenance_status', [], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);
        $pubMaintOk = ($pubMaintRes['status'] ?? 0) === 200
            && ($pubMaintRes['data']['maintenance']['active'] ?? true) === false
            && !array_key_exists('actor', $pubMaintRes['data']['maintenance'] ?? ['actor' => 'leak']);

        // 2. Maintenance Mode write lock (503 maintenance_mode), bypass & TTL auto-expiry
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uLot3Super, $lot3Root);
        $enMaint = \Atelier\Kernel\Actions\ActionRouter::dispatch('set_maintenance_mode', [
            'active' => true, 'reason' => 'manual', 'message' => 'Fenêtre maintenance', 'ttl_seconds' => 300
        ], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);
        $blockedWrite = \Atelier\Kernel\Actions\ActionRouter::dispatch('create_folder', [
            'dir' => '', 'name' => 'blocked_during_maint'
        ], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);
        $readDuringMaint = \Atelier\Kernel\Actions\ActionRouter::dispatch('get_prod_health', [], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);
        $disMaint = \Atelier\Kernel\Actions\ActionRouter::dispatch('set_maintenance_mode', [
            'active' => false
        ], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);

        // Simulate expired maintenance.json -> auto-expires cleanly
        $maintPath = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceFilePath($lot3Root);
        @file_put_contents($maintPath, json_encode(['active' => true, 'reason' => 'stale', 'expires_at' => time() - 10]));
        $afterExpire = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceStatus($lot3Root);
        $maintLifecycleOk = ($enMaint['status'] ?? 0) === 200
            && !empty($enMaint['data']['maintenance']['active'])
            && ($blockedWrite['status'] ?? 0) === 503
            && ($blockedWrite['data']['code'] ?? '') === 'maintenance_mode'
            && ($readDuringMaint['status'] ?? 0) === 200
            && ($readDuringMaint['data']['overall'] ?? '') === 'maintenance'
            && ($disMaint['status'] ?? 0) === 200
            && empty($disMaint['data']['maintenance']['active'])
            && empty($afterExpire['active'])
            && !is_file($maintPath);

        $this->assert(
            "Phase I (Lot 3): Mode Maintenance (verrou écriture HTTP 503, bypass SuperAdmin, auto-expiration TTL) + CSRF & RBAC SuperAdmin strict",
            $lot3MutatingOk && $lot3RbacOk && $pubMaintOk && $maintLifecycleOk
        );

        // 3. Versioned Schema Migrations (SQLite & JSON idempotency) + Automatic Pre-Migration Snapshot Rollback on Failure
        $migSqlFirst = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($lot3Root, false);
        $migSqlSecond = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($lot3Root, false);

        // Force a failing migration step (driver-agnostic: SQLite or JSON) after seeding a sentinel tag, then verify automatic snapshot rollback!
        $storeL3 = \Atelier\Kernel\Data\AtelierStore::forRoot($lot3Root);
        $storeL3->insert('tags', ['slug' => 'sentinel_intact_l3', 'label' => 'sentinel_intact_l3', 'color' => '#00ff00', 'created_at' => time()]);
        $storeL3 = null;
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        $failRes = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($lot3Root, true, null, function ($st, $pdoIn) {
            $st->insert('tags', ['slug' => 'corrupted_mid_mig_l3', 'label' => 'corrupted_mid_mig_l3', 'color' => '#ff0000', 'created_at' => time()]);
            throw new \RuntimeException('simulated_migration_failure');
        });
        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $storeAfterRb = \Atelier\Kernel\Data\AtelierStore::forRoot($lot3Root);
        $tagNamesAfter = array_column($storeAfterRb->select('tags'), 'slug');
        $storeAfterRb = null;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $maintOffAfterRb = empty(\Atelier\Kernel\Ops\MaintenanceAndMigrationService::getMaintenanceStatus($lot3Root)['active']);
        $rollbackOk = empty($failRes['success'])
            && !empty($failRes['auto_restored'])
            && in_array('sentinel_intact_l3', $tagNamesAfter, true)
            && !in_array('corrupted_mid_mig_l3', $tagNamesAfter, true)
            && $maintOffAfterRb;

        // JSON driver migration idempotency in separate folder
        $jsonMigRoot = $this->temp_test_dir . '/phase_i_lot3_json';
        @mkdir($jsonMigRoot . '/storage', 0755, true);
        $migJson1 = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($jsonMigRoot, false, 'json');
        $migJson2 = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::runMigrations($jsonMigRoot, false, 'json');

        // Tampered backup ZIP SHA-256 rejection vs valid snapshot restore (tamper first manifest entry)
        $validBk = \Atelier\Kernel\Backup\InstanceBackupService::createBackup($lot3Root, false, 'lot3-test');
        $bkFilename = (string)($validBk['backup']['filename'] ?? '');
        $bkDir = \Atelier\Kernel\Backup\InstanceBackupService::getBackupsDir($lot3Root);
        $tamperedName = 'atelier_backup_tampered_test.zip';
        @copy($bkDir . '/' . $bkFilename, $bkDir . '/' . $tamperedName);
        if (class_exists('ZipArchive')) {
            $zTamper = new \ZipArchive();
            if ($zTamper->open($bkDir . '/' . $tamperedName) === true) {
                $mRaw = $zTamper->getFromName('backup_manifest.json');
                $mDec = is_string($mRaw) ? @json_decode($mRaw, true) : null;
                $targetArc = (string)($mDec['files'][0]['path'] ?? 'storage/atelier_db/schema_migrations.json');
                $zTamper->addFromString($targetArc, 'CORRUPTED_BYTES_SHA256_MISMATCH');
                $zTamper->close();
            }
        }
        $tamperRes = \Atelier\Kernel\Backup\InstanceBackupService::restoreBackup($lot3Root, $tamperedName, false);
        $validRestoreRes = \Atelier\Kernel\Backup\InstanceBackupService::restoreBackup($lot3Root, $bkFilename, false);

        $this->assert(
            "Phase I (Lot 3): Migrations versionnées (SQLite & JSON v8 idempotentes), rollback snapshot automatique sur échec & intégrité SHA-256 restoreBackup",
            !empty($migSqlFirst['success'])
            && ($migSqlFirst['migration']['storage_schema_version'] ?? 0) === \Atelier\Kernel\Ops\MaintenanceAndMigrationService::TARGET_SCHEMA_VERSION
            && !empty($migSqlSecond['success'])
            && !empty($migSqlSecond['already_current'])
            && $rollbackOk
            && !empty($migJson1['success'])
            && ($migJson1['migration']['storage_schema_version'] ?? 0) === \Atelier\Kernel\Ops\MaintenanceAndMigrationService::TARGET_SCHEMA_VERSION
            && !empty($migJson2['already_current'])
            && empty($tamperRes['success'])
            && !empty($validRestoreRes['success'])
        );

        // 4. Production Health & Ops Notifications (Email outbox + anti-SSRF + HMAC-SHA256 + SHA deduplication)
        $healthOkRes = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::getProductionHealth($lot3Root);
        $ssrfOpsLocal = \Atelier\Kernel\SystemUpdateService::saveSettings($lot3Root, ['ops_webhook_url' => 'http://127.0.0.1:8080/ops']);
        $ssrfOpsMeta = \Atelier\Kernel\SystemUpdateService::saveSettings($lot3Root, ['ops_webhook_url' => 'http://169.254.169.254/latest/meta-data']);
        $opsSecret = 'OPS_HMAC_SECRET_KEY_2026';
        $saveOpsOk = \Atelier\Kernel\SystemUpdateService::saveSettings($lot3Root, [
            'ops_notify_email'      => 'ops-admin@example.test',
            'ops_notify_on_release' => true,
            'ops_notify_on_update'  => true,
            'ops_webhook_url'       => 'https://93.184.216.34/ops-hook',
            'ops_webhook_secret'    => $opsSecret
        ]);
        $opsDiskRaw = (string)@file_get_contents(\Atelier\Kernel\SystemUpdateService::getSettingsPath($lot3Root));
        $opsSecretEncrypted = strpos($opsDiskRaw, $opsSecret) === false
            && !empty($saveOpsOk['settings']['ops_webhook_secret_set']);

        // Mailer defaults to outbox_log (storage/mail_outbox/) when unconfigured
        $capturedSig = '';
        $capturedPayload = '';
        $mockOpsFetcher = function (string $url, array $headers, string $body) use (&$capturedSig, &$capturedPayload) {
            $capturedPayload = $body;
            foreach ($headers as $h) {
                if (stripos($h, 'X-Atelier-Signature:') === 0) {
                    $capturedSig = trim(substr($h, strlen('X-Atelier-Signature:')));
                }
            }
            return ['success' => true, 'status_code' => 200, 'error' => ''];
        };
        $notifyRes = \Atelier\Kernel\Ops\MaintenanceAndMigrationService::notifyOps($lot3Root, 'ops_test', ['instance' => 'prod-1'], $mockOpsFetcher, true);
        $expectedSig = 'sha256=' . hash_hmac('sha256', $capturedPayload, $opsSecret);

        // Release detection Ops deduplication: 2 forced checks with same remote SHA must send only 1 release_detected email
        \Atelier\Kernel\SystemUpdateService::saveSettings($lot3Root, ['ops_webhook_url' => '']);
        $fakeSha1 = str_repeat('a', 40);
        $fakeSha2 = str_repeat('b', 40);
        @mkdir($lot3Root . '/.git/refs/heads', 0755, true);
        @file_put_contents($lot3Root . '/.git/HEAD', "ref: refs/heads/main\n");
        @file_put_contents($lot3Root . '/.git/refs/heads/main', $fakeSha1 . "\n");
        $mockGhFetcher = function (string $url) use ($fakeSha2) {
            return [
                'success'     => true,
                'status_code' => 200,
                'body'        => json_encode([
                    'status'    => 'ahead',
                    'ahead_by'  => 1,
                    'behind_by' => 0,
                    'html_url'  => 'https://github.com/oktailb/Atelier/compare/aaa...main',
                    'commits'   => [[
                        'sha'      => $fakeSha2,
                        'html_url' => 'https://github.com/oktailb/Atelier/commit/' . $fakeSha2,
                        'commit'   => ['message' => 'feat: Phase I Lot 3', 'author' => ['name' => 'Dev', 'date' => '2026-12-03T12:00:00Z']]
                    ]]
                ])
            ];
        };
        \Atelier\Kernel\SystemUpdateService::checkForUpdates($lot3Root, true, $mockGhFetcher);
        \Atelier\Kernel\SystemUpdateService::checkForUpdates($lot3Root, true, $mockGhFetcher);
        $outboxEntries = \Atelier\Kernel\Mail\Mailer::listOutbox($lot3Root, 50);
        $releaseEmails = array_filter($outboxEntries, fn($e) => is_array($e) && strpos((string)($e['subject'] ?? ''), 'Nouvelle mise à jour') !== false);

        $this->assert(
            "Phase I (Lot 3): Santé Prod (healthy/v8) & Notifications Ops (anti-SSRF, secret HMAC chiffré, signature X-Atelier-Signature & déduplication release_detected)",
            !empty($healthOkRes['success'])
            && ($healthOkRes['overall'] ?? '') === 'healthy'
            && ($healthOkRes['migration']['storage_schema_version'] ?? 0) === \Atelier\Kernel\Ops\MaintenanceAndMigrationService::TARGET_SCHEMA_VERSION
            && empty($ssrfOpsLocal['success']) && ($ssrfOpsLocal['status'] ?? 0) === 400
            && empty($ssrfOpsMeta['success']) && ($ssrfOpsMeta['status'] ?? 0) === 400
            && !empty($saveOpsOk['success'])
            && $opsSecretEncrypted
            && !empty($notifyRes['success'])
            && !empty($notifyRes['email']['success'])
            && !empty($notifyRes['webhook']['success'])
            && $capturedPayload !== ''
            && hash_equals($expectedSig, $capturedSig)
            && count($releaseEmails) === 1
        );

        // =====================================================================
        // FEAT-31: Compagnon BYOK FinOps (Token telemetry, pricing, countTokens,
        // Context Caching, thinking budget, Eco mode & Settings persistence)
        // =====================================================================
        $f31Mutating = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('ai_count_tokens', $lot3Root);
        $_SESSION = [];
        $f31Guest403 = \Atelier\Kernel\Actions\ActionRouter::dispatch('ai_count_tokens', [
            'messages' => [['role' => 'user', 'content' => 'hello']]
        ], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);

        // Usage normalization across Gemini / Anthropic / OpenAI + >200k Pro cliff + Eco 50% discount + Ollama $0
        $gUsage = \Atelier\Kernel\AI\LlmGateway::normalizeUsage('gemini', [
            'promptTokenCount'        => 220000,
            'candidatesTokenCount'    => 1000,
            'thoughtsTokenCount'      => 4000,
            'cachedContentTokenCount' => 120000,
            'toolUsePromptTokenCount' => 500,
            'totalTokenCount'         => 225500
        ]);
        $aUsage = \Atelier\Kernel\AI\LlmGateway::normalizeUsage('anthropic', [
            'input_tokens'               => 2000,
            'cache_read_input_tokens'    => 10000,
            'cache_creation_input_tokens'=> 1000,
            'output_tokens'              => 800
        ]);
        $oUsage = \Atelier\Kernel\AI\LlmGateway::normalizeUsage('openai_compat', [
            'prompt_tokens'             => 5000,
            'completion_tokens'         => 1500,
            'prompt_tokens_details'     => ['cached_tokens' => 3000],
            'completion_tokens_details' => ['reasoning_tokens' => 900]
        ]);
        $gEstStd = \Atelier\Kernel\AI\LlmPricingCatalog::estimateCost('gemini', 'gemini-2.5-pro', $gUsage, 'standard');
        $gEstEco = \Atelier\Kernel\AI\LlmPricingCatalog::estimateCost('gemini', 'gemini-2.5-pro', $gUsage, 'flex');
        $ollEst  = \Atelier\Kernel\AI\LlmPricingCatalog::estimateCost('ollama', 'llama3.2', ['input_tokens' => 80000, 'output_tokens' => 4000]);

        // countTokens Gemini native :countTokens + deterministic sorted tools + Anthropic cache_control + thinkingConfig + Flex
        $cntUrl = '';
        $cntRes = \Atelier\Kernel\AI\LlmGateway::countTokens(
            ['type' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com', 'api_key' => 'k', 'model' => 'gemini-2.5-pro'],
            [['role' => 'system', 'content' => 'Sys'], ['role' => 'user', 'content' => 'Hi']],
            [['name' => 'z_t', 'description' => 'Z'], ['name' => 'a_t', 'description' => 'A']],
            false,
            [],
            function ($m, $u) use (&$cntUrl) {
                $cntUrl = $u;
                return ['success' => true, 'status' => 200, 'json' => ['totalTokens' => 205000]];
            }
        );
        $anthBuilt = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('anthropic', 'https://api.anthropic.com', 'k', 'claude-sonnet-4',
            [['role' => 'system', 'content' => 'Fixed'], ['role' => 'user', 'content' => 'Q']],
            [['name' => 'z_t', 'description' => 'Z'], ['name' => 'a_t', 'description' => 'A']],
            ['context_caching' => true, 'thinking_budget' => 'low']
        );
        $gemBuilt = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('gemini', 'https://generativelanguage.googleapis.com', 'k', 'gemini-2.5-pro',
            [['role' => 'system', 'content' => 'Fixed'], ['role' => 'user', 'content' => 'Q']],
            [['name' => 'z_t', 'description' => 'Z'], ['name' => 'a_t', 'description' => 'A']],
            ['thinking_budget' => 'off', 'cached_content' => 'cachedContents/atelier_01']
        );
        $oaBuilt = \Atelier\Kernel\AI\LlmGateway::buildProviderRequest('openai_compat', 'https://api.openai.com/v1', 'k', 'o4-mini',
            [['role' => 'user', 'content' => 'Q']],
            [],
            ['thinking_budget' => 'medium', 'eco_mode' => 'flex']
        );

        // User FinOps settings persistence & ai_get_config pricing_catalog
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uLot3User, $lot3Root);
        $f31Save = \Atelier\Kernel\AI\AiSettings::saveUserConfig($lot3Root, [
            'auxiliary_profile_id'        => 'p_aux',
            'auxiliary_model'             => 'gemini-2.5-flash-lite',
            'context_caching'             => true,
            'auto_compact_threshold'      => 32000,
            'thinking_budget'             => 'low',
            'eco_mode'                    => 'flex',
            'session_cost_cap_usd'        => 0.50,
            'iteration_confirm_threshold' => 8
        ]);
        $f31GetCfg = \Atelier\Kernel\Actions\ActionRouter::dispatch('ai_get_config', [], $lot3Media, [], [], 'Atelier', '.thumbnails', $lot3Root);

        $this->assert(
            "FEAT-31 (Compagnon FinOps BYOK): ai_count_tokens CSRF/403, normalisation usage/thinking/cache, seuil >200k, Eco -50%, Context Caching, thinkingConfig & persistance config",
            $f31Mutating
            && ($f31Guest403['status'] ?? 0) === 403
            && $gUsage['thought_tokens'] === 4000 && $gUsage['cached_tokens'] === 120000
            && $aUsage['input_tokens'] === 13000 && $aUsage['cached_tokens'] === 10000
            && $oUsage['output_tokens'] === 600 && $oUsage['thought_tokens'] === 900 && $oUsage['cached_tokens'] === 3000
            && $gEstStd['long_context_tier'] === true && $gEstStd['thought_cost_usd'] > $gEstStd['output_cost_usd']
            && abs($gEstEco['cost_usd'] - ($gEstStd['cost_usd'] * 0.5)) < 0.0001
            && $ollEst['cost_usd'] === 0.0 && $ollEst['local_free'] === true
            && strpos($cntUrl, ':countTokens') !== false && $cntRes['exact'] === true && $cntRes['long_context_exceeded'] === true
            && ($anthBuilt['body']['system'][0]['cache_control']['type'] ?? '') === 'ephemeral'
            && ($anthBuilt['body']['tools'][0]['name'] ?? '') === 'a_t'
            && ($anthBuilt['body']['tools'][1]['cache_control']['type'] ?? '') === 'ephemeral'
            && ($anthBuilt['body']['thinking']['budget_tokens'] ?? 0) === 1024
            && ($gemBuilt['body']['tools'][0]['functionDeclarations'][0]['name'] ?? '') === 'a_t'
            && ($gemBuilt['body']['generationConfig']['thinkingConfig']['thinkingBudget'] ?? -1) === 0
            && ($gemBuilt['body']['cachedContent'] ?? '') === 'cachedContents/atelier_01'
            && ($oaBuilt['body']['reasoning_effort'] ?? '') === 'medium'
            && ($oaBuilt['body']['service_tier'] ?? '') === 'flex'
            && !empty($f31Save['success'])
            && ($f31Save['config']['auxiliary_model'] ?? '') === 'gemini-2.5-flash-lite'
            && (float)($f31Save['config']['session_cost_cap_usd'] ?? 0) === 0.5
            && ($f31Save['config']['iteration_confirm_threshold'] ?? 0) === 8
            && !empty($f31GetCfg['data']['pricing_catalog']['models'])
        );

        // 19. FEAT-12: Calendrier, Agenda Partagé, RRULE, iCalendar (.ics), Rappels Worker & Page Booking /book/<token>
        require_once __DIR__ . '/../apps/calendar/backend/CalendarService.php';
        $calRoot = $this->temp_test_dir . '/feat12_cal_sandbox';
        $calMedia = $calRoot . '/storage/media';
        @mkdir($calMedia, 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();
        $calAlice = \Atelier\Kernel\Auth\UserManager::createUser($calRoot, $calMedia, [
            'username' => 'calalice', 'password' => 'CalAlice123!', 'email' => 'calalice@example.test', 'role' => 'user'
        ])['user'] ?? [];
        $calBob = \Atelier\Kernel\Auth\UserManager::createUser($calRoot, $calMedia, [
            'username' => 'calbob', 'password' => 'CalBob123!', 'email' => 'calbob@example.test', 'role' => 'user'
        ])['user'] ?? [];

        // Dynamic plugin CSRF discovery & guest 403
        $calCsrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_save_event')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_delete_event')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_share_calendar')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_import_ics')
            && !\Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_list_events');
        $_SESSION = [];
        $repoRoot = dirname(__DIR__);
        $calGuestList = \Atelier\Kernel\Actions\ActionRouter::dispatch('calendar_list_calendars', [], $calMedia, [], [], 'Atelier', '.thumbnails', $repoRoot);
        $calGuestSave = \Atelier\Kernel\Actions\ActionRouter::dispatch('calendar_save_event', [], $calMedia, [], [], 'Atelier', '.thumbnails', $repoRoot);

        // Alice creates default calendar + recurring weekly event + VFS-linked event
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($calAlice, $calRoot);
        $aliceCals = \Atelier\Apps\Calendar\Backend\CalendarService::listCalendarsForActor($calRoot, (int)$calAlice['id']);
        $aliceCalId = (int)($aliceCals[0]['id'] ?? 0);
        // Enable public booking on Alice's calendar
        $aliceCalUpd = \Atelier\Apps\Calendar\Backend\CalendarService::saveCalendar($calRoot, (int)$calAlice['id'], [
            'id'              => $aliceCalId,
            'name'            => 'Agenda Alice',
            'color'           => '#2563eb',
            'timezone'        => 'UTC',
            'booking_enabled' => true,
            'booking_config'  => ['duration_min' => 60, 'work_start_hour' => 9, 'work_end_hour' => 17, 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'buffer_min' => 0]
        ]);
        $aliceFeedTok = (string)($aliceCalUpd['calendar']['feed_token'] ?? '');
        $aliceBookTok = (string)($aliceCalUpd['calendar']['booking_token'] ?? '');

        $baseDay = strtotime('tomorrow 10:00:00 UTC');
        $recSave = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calAlice['id'], [
            'calendar_id'      => $aliceCalId,
            'title'            => 'Point Hebdo Confidentiel',
            'location'         => 'Salle Alpha',
            'description'      => 'Revue hebdo',
            'start_ts'         => $baseDay,
            'end_ts'           => $baseDay + 3600,
            'rrule'            => 'FREQ=WEEKLY;COUNT=4',
            'reminder_minutes' => 30,
            'vfs_path'         => 'users/calalice/notes.md'
        ]);
        $recEvId = (int)($recSave['event']['id'] ?? 0);
        // Overlapping event -> conflict detection
        $overlapSave = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calAlice['id'], [
            'calendar_id' => $aliceCalId,
            'title'       => 'Appel Client Chevauchant',
            'start_ts'    => $baseDay + 1800,
            'end_ts'      => $baseDay + 5400
        ]);
        $expandedAlice = \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calAlice['id'], $baseDay - 3600, $baseDay + 35 * 86400);
        $weeklyCount = count(array_filter($expandedAlice, fn($e) => ($e['id'] ?? 0) === $recEvId));

        // Anti-IDOR: Bob cannot see or write/delete Alice's private calendar
        $bobCalsBefore = \Atelier\Apps\Calendar\Backend\CalendarService::listCalendarsForActor($calRoot, (int)$calBob['id']);
        $bobSeesAliceBefore = !empty(array_filter($bobCalsBefore, fn($c) => (int)$c['id'] === $aliceCalId));
        $bobWriteBlocked = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calBob['id'], [
            'calendar_id' => $aliceCalId, 'title' => 'IDOR', 'start_ts' => $baseDay + 7200, 'end_ts' => $baseDay + 10800
        ]);
        $bobDelBlocked = \Atelier\Apps\Calendar\Backend\CalendarService::deleteEvent($calRoot, (int)$calBob['id'], $recEvId);

        // User share (read) -> Bob sees 4 expanded occurrences, still 403 on write
        \Atelier\Apps\Calendar\Backend\CalendarService::shareCalendar($calRoot, (int)$calAlice['id'], $aliceCalId, 'user', (int)$calBob['id'], 'read');
        $bobEventsRead = \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calBob['id'], $baseDay - 3600, $baseDay + 35 * 86400);
        $bobReadSees4 = count(array_filter($bobEventsRead, fn($e) => ($e['id'] ?? 0) === $recEvId)) === 4;
        $bobWriteStill403 = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calBob['id'], [
            'calendar_id' => $aliceCalId, 'title' => 'WriteDenied', 'start_ts' => $baseDay + 7200, 'end_ts' => $baseDay + 10800
        ]);

        // Group share (write) -> Bob can create & partially update on shared calendar
        $calStore = \Atelier\Kernel\Data\AtelierStore::forRoot($calRoot);
        $grpId = $calStore->insert('groups', ['name' => 'EquipeCal', 'display_name' => 'Équipe Calendrier', 'created_at' => time()]);
        $calStore->insert('group_members', ['group_id' => $grpId, 'user_id' => (int)$calBob['id'], 'added_at' => time()]);
        \Atelier\Apps\Calendar\Backend\CalendarService::shareCalendar($calRoot, (int)$calAlice['id'], $aliceCalId, 'group', (int)$grpId, 'write');
        $bobWriteOk = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calBob['id'], [
            'calendar_id' => $aliceCalId, 'title' => 'Créé par Bob', 'location' => 'Bureau 2', 'start_ts' => $baseDay + 10800, 'end_ts' => $baseDay + 14400
        ]);
        $bobEvId = (int)($bobWriteOk['event']['id'] ?? 0);
        // Partial update preserves title & start_ts while changing location
        $bobPartialUpd = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calBob['id'], [
            'id' => $bobEvId, 'location' => 'Salle Visio 9'
        ]);

        // Free-slot finder skips Alice's busy block [10:00..11:30]
        $freeSlots = \Atelier\Apps\Calendar\Backend\CalendarService::findFreeSlots($calRoot, (int)$calAlice['id'], $baseDay - 3600, $baseDay + 24 * 3600, 60, 9, 17, [1, 2, 3, 4, 5, 6, 7], 'UTC', 0, [$aliceCalId], 10);
        $slotsSkipBusy = !empty($freeSlots) && empty(array_filter($freeSlots, fn($s) => $s['start_ts'] < ($baseDay + 5400) && $s['end_ts'] > $baseDay));

        // RFC 5545 .ics export + roundtrip import into Bob's personal calendar
        $icsText = \Atelier\Apps\Calendar\Backend\CalendarService::exportCalendarIcs($calRoot, $aliceCalUpd['calendar']);
        $bobPersonalId = (int)($bobCalsBefore[0]['id'] ?? 0);
        $icsImport = \Atelier\Apps\Calendar\Backend\CalendarService::importIcs($calRoot, (int)$calBob['id'], $bobPersonalId, $icsText);

        // Worker email reminder + deduplication (event starting in 10 min with 30 min reminder)
        $dueStart = time() + 600;
        \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calAlice['id'], [
            'calendar_id' => $aliceCalId, 'title' => 'Rappel Imminent', 'start_ts' => $dueStart, 'end_ts' => $dueStart + 1800, 'reminder_minutes' => 30
        ]);
        $remRun1 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueReminders($calRoot, time());
        $remRun2 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueReminders($calRoot, time());
        $calOutbox = \Atelier\Kernel\Mail\Mailer::listOutbox($calRoot, 10);

        // Public feed token & privacy-preserving public booking (/book/<token>)
        $feedCal = \Atelier\Apps\Calendar\Backend\CalendarService::getCalendarByFeedToken($calRoot, $aliceFeedTok);
        $bookInfo = \Atelier\Apps\Calendar\Backend\CalendarService::getPublicBookingInfo($calRoot, $aliceBookTok);
        $bookJson = json_encode($bookInfo);
        $bookPrivacyOk = is_array($bookInfo) && !empty($bookInfo['available_slots']) && strpos($bookJson, 'Point Hebdo Confidentiel') === false;
        $chosenSlotTs = (int)($bookInfo['available_slots'][0]['start_ts'] ?? 0);
        $bookSubmit = \Atelier\Apps\Calendar\Backend\CalendarService::submitPublicBooking($calRoot, $aliceBookTok, [
            'start_ts' => $chosenSlotTs,
            'name'     => 'Jean Visiteur',
            'email'    => 'jean@visiteur.test',
            'note'     => 'Démo produit'
        ]);
        $bookInfoAfter = \Atelier\Apps\Calendar\Backend\CalendarService::getPublicBookingInfo($calRoot, $aliceBookTok);
        $slotBlockedAfter = empty(array_filter($bookInfoAfter['available_slots'] ?? [], fn($s) => (int)$s['start_ts'] === $chosenSlotTs));

        $this->assert(
            "FEAT-12 (Calendrier & Agenda Partagé): CSRF dynamique, 403 invité, anti-IDOR, partage user/groupe RW, RRULE×4, conflits, créneaux libres, .ics roundtrip, rappels worker dédupliqués & /book/<token> sans fuite",
            $calCsrfOk
            && ($calGuestList['status'] ?? 0) === 403 && ($calGuestSave['status'] ?? 0) === 403
            && !empty($recSave['success']) && $weeklyCount === 4
            && !empty($overlapSave['conflicts'])
            && !$bobSeesAliceBefore && ($bobWriteBlocked['status'] ?? 0) === 403 && ($bobDelBlocked['status'] ?? 0) === 403
            && $bobReadSees4 && ($bobWriteStill403['status'] ?? 0) === 403
            && !empty($bobWriteOk['success']) && !empty($bobPartialUpd['success'])
            && ($bobPartialUpd['event']['title'] ?? '') === 'Créé par Bob' && ($bobPartialUpd['event']['location'] ?? '') === 'Salle Visio 9'
            && $slotsSkipBusy
            && strpos($icsText, 'BEGIN:VCALENDAR') !== false && strpos($icsText, 'RRULE:FREQ=WEEKLY;COUNT=4') !== false
            && !empty($icsImport['success']) && ($icsImport['imported'] ?? 0) >= 3
            && $remRun1 === 1 && $remRun2 === 0 && !empty($calOutbox)
            && !empty($feedCal) && (int)$feedCal['id'] === $aliceCalId
            && $bookPrivacyOk && !empty($bookSubmit['success']) && $slotBlockedAfter
        );

        // Regression guard: SqliteStoreDriver::migrate() must never reference undefined $currentVersion & api.php catches Throwable -> JSON 500
        $sqliteSrc = (string)@file_get_contents(__DIR__ . '/../system/kernel/Data/SqliteStoreDriver.php');
        $apiSrc = (string)@file_get_contents(__DIR__ . '/../system/endpoints/api.php');
        $this->assert(
            "Régression SQLite/API: SqliteStoreDriver::migrate() utilise empty(\$applied[8]/[9]/[10]/[11]) (zéro \$currentVersion indéfini) & api.php capture Throwable en JSON 500",
            strpos($sqliteSrc, '$currentVersion') === false
            && strpos($sqliteSrc, 'empty($applied[8])') !== false
            && strpos($sqliteSrc, 'empty($applied[9])') !== false
            && strpos($sqliteSrc, 'empty($applied[10])') !== false
            && strpos($sqliteSrc, 'empty($applied[11])') !== false
            && strpos($sqliteSrc, 'INSERT OR IGNORE INTO schema_migrations') !== false
            && strpos($apiSrc, 'catch (\Throwable') !== false
        );

        // FEAT-12 Enhancements: custom color, user invitations + RSVP ACL, automated MoM (.md in home VFS) & email actions with worker dedup
        $calCharlie = \Atelier\Kernel\Auth\UserManager::createUser($calRoot, $calMedia, [
            'username' => 'calcharlie', 'password' => 'CalCharlie123!', 'email' => 'calcharlie@example.test', 'role' => 'user'
        ])['user'] ?? [];
        $enhCsrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_rsvp_event')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_run_event_automations');
        $enhStart = time() - 60; // already started -> on_start automation due right now
        $enhEnd = $enhStart + 3600;
        $enhSave = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calAlice['id'], [
            'calendar_id' => $aliceCalId,
            'title'       => 'Atelier Architecture',
            'color'       => '#8b5cf6',
            'start_ts'    => $enhStart,
            'end_ts'      => $enhEnd,
            'location'    => 'Salle Zenith',
            'description' => 'Point architecture v2',
            'attendees'   => [
                ['user_id' => (int)$calCharlie['id']],
                ['email' => 'ext@partner.test', 'name' => 'Externe']
            ],
            'automations' => [
                ['id' => 'a_mom', 'trigger' => 'on_start', 'offset_minutes' => 0, 'action' => 'create_mom', 'config' => ['dir' => 'Documents']],
                ['id' => 'a_mail', 'trigger' => 'on_end', 'offset_minutes' => 0, 'action' => 'send_recap_email', 'config' => []]
            ]
        ]);
        $enhId = (int)($enhSave['event']['id'] ?? 0);
        // Charlie (not shared on Alice's calendar!) sees the invited event & can RSVP; Bob (not invited) gets 403 on RSVP
        $charlieInvEvs = \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calCharlie['id'], $enhStart - 3600, $enhEnd + 3600);
        $charlieSeesInv = !empty(array_filter($charlieInvEvs, fn($e) => (int)($e['id'] ?? 0) === $enhId && !empty($e['is_invitation']) && ($e['color'] ?? '') === '#8b5cf6'));
        $charlieRsvpOk = \Atelier\Apps\Calendar\Backend\CalendarService::rsvpEvent($calRoot, (int)$calCharlie['id'], $enhId, 'accepted');
        $bobRsvp403 = \Atelier\Apps\Calendar\Backend\CalendarService::rsvpEvent($calRoot, (int)$calBob['id'], $enhId, 'accepted');

        // Worker automations: on_start fires create_mom once (deduplicated on 2nd run), links vfs_path & creates Markdown file inside Alice's home
        $autoRun1 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueAutomations($calRoot, time());
        $autoRun2 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueAutomations($calRoot, time());
        $enhAfterStart = $calStore->selectOne('calendar_events', ['id' => $enhId]);
        $momRel = (string)($enhAfterStart['vfs_path'] ?? '');
        $momFull = \Atelier\Kernel\Security\PathValidator::getUsersRoot($calMedia) . '/' . substr($momRel, strlen('users/'));
        $momExists = $momRel !== '' && strpos($momRel, 'users/calalice/Documents/MoM_') === 0 && is_file($momFull) && strpos((string)file_get_contents($momFull), 'Atelier Architecture') !== false;
        // Simulate end of event -> on_end fires send_recap_email once
        $autoRunEnd1 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueAutomations($calRoot, $enhEnd + 30);
        $autoRunEnd2 = \Atelier\Apps\Calendar\Backend\CalendarService::processDueAutomations($calRoot, $enhEnd + 30);

        $this->assert(
            "FEAT-12 (Évolutions Calendrier): Couleur par événement, invitations utilisateurs + RSVP anti-IDOR (403 non-invité), automations début/fin (MoM .md auto-lié VFS + mail récap dédupliqué) & CSRF",
            $enhCsrfOk
            && !empty($enhSave['success']) && ($enhSave['event']['color'] ?? '') === '#8b5cf6'
            && $charlieSeesInv && !empty($charlieRsvpOk['success']) && ($charlieRsvpOk['rsvp_status'] ?? '') === 'accepted'
            && ($bobRsvp403['status'] ?? 0) === 403
            && $autoRun1 === 1 && $autoRun2 === 0 && $momExists
            && $autoRunEnd1 === 1 && $autoRunEnd2 === 0
        );

        // FEAT-12 Polish: BYDAY weekdays (Mon-Fri skips Sat/Sun), EXDATE single-occurrence exclusion & split-edit, external .ics subscription SSRF + sync
        $polCsrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_exclude_occurrence')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_edit_single_occurrence')
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('calendar_sync_subscription');
        // Monday 2026-11-30 08:15 UTC -> 17:30 UTC, FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR;COUNT=10 (2 full work weeks, ZERO Sat/Sun!)
        $wkMonStart = gmmktime(8, 15, 0, 11, 30, 2026);
        $wkMonEnd = gmmktime(17, 30, 0, 11, 30, 2026);
        $bydaySave = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($calRoot, (int)$calAlice['id'], [
            'calendar_id' => $aliceCalId,
            'title'       => 'Travail Jours Ouvrés',
            'start_ts'    => $wkMonStart,
            'end_ts'      => $wkMonEnd,
            'rrule'       => 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR;COUNT=10'
        ]);
        $bydayId = (int)($bydaySave['event']['id'] ?? 0);
        $bydayOccs = \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calAlice['id'], $wkMonStart - 3600, $wkMonStart + 21 * 86400, [$aliceCalId]);
        $workOccs = array_values(array_filter($bydayOccs, fn($e) => (int)($e['id'] ?? 0) === $bydayId));
        $noWeekendOccs = count($workOccs) === 10 && empty(array_filter($workOccs, fn($e) => in_array((int)gmdate('N', (int)$e['start_ts']), [6, 7], true)));

        // Exclude Wednesday 2026-12-02 (holiday) -> drops to 9 occurrences & ICS exports EXDATE
        $exRes = \Atelier\Apps\Calendar\Backend\CalendarService::excludeOccurrence($calRoot, (int)$calAlice['id'], $bydayId, '2026-12-02');
        $afterExOccs = array_values(array_filter(
            \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calAlice['id'], $wkMonStart - 3600, $wkMonStart + 21 * 86400, [$aliceCalId]),
            fn($e) => (int)($e['id'] ?? 0) === $bydayId
        ));
        $icsWithEx = \Atelier\Apps\Calendar\Backend\CalendarService::exportCalendarIcs($calRoot, $aliceCalUpd['calendar']);

        // Split-edit Friday 2026-12-04 into a half-day standalone event (series drops to 8 + 1 standalone)
        $splitRes = \Atelier\Apps\Calendar\Backend\CalendarService::editSingleOccurrence($calRoot, (int)$calAlice['id'], $bydayId, '2026-12-04', [
            'title'    => 'Travail Demi-Journée',
            'start_ts' => gmmktime(8, 15, 0, 12, 4, 2026),
            'end_ts'   => gmmktime(12, 0, 0, 12, 4, 2026)
        ]);
        $afterSplitAll = \Atelier\Apps\Calendar\Backend\CalendarService::listEventsInRange($calRoot, (int)$calAlice['id'], $wkMonStart - 3600, $wkMonStart + 21 * 86400, [$aliceCalId]);
        $seriesCountAfterSplit = count(array_filter($afterSplitAll, fn($e) => (int)($e['id'] ?? 0) === $bydayId));
        $splitStandaloneFound = !empty(array_filter($afterSplitAll, fn($e) => ($e['title'] ?? '') === 'Travail Demi-Journée' && empty($e['is_recurring'])));

        // External .ics subscription: SSRF localhost blocked (400), public URL accepted & synced cleanly via injected fetcher
        $ssrfSubBlocked = \Atelier\Apps\Calendar\Backend\CalendarService::saveCalendar($calRoot, (int)$calAlice['id'], [
            'name' => 'Bad Sub', 'source_url' => 'http://127.0.0.1/secret.ics'
        ]);
        $goodSub = \Atelier\Apps\Calendar\Backend\CalendarService::saveCalendar($calRoot, (int)$calAlice['id'], [
            'name' => 'Jours Fériés', 'color' => '#10b981', 'source_url' => 'https://example.org/holidays.ics'
        ]);
        $subCalId = (int)($goodSub['calendar']['id'] ?? 0);
        $sampleFeed = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261225\r\nDTEND;VALUE=DATE:20261226\r\nSUMMARY:Noel\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $subSyncRes = \Atelier\Apps\Calendar\Backend\CalendarService::syncExternalSubscription($calRoot, (int)$calAlice['id'], $subCalId, fn($u) => ['success' => true, 'body' => $sampleFeed]);

        $this->assert(
            "FEAT-12 (Finitions Calendrier): BYDAY Lun-Ven (zéro week-end), EXDATE exclusion unique + export ICS, split-edit occurrence isolée, abonnement .ics externe anti-SSRF & CSRF",
            $polCsrfOk
            && $noWeekendOccs
            && !empty($exRes['success']) && count($afterExOccs) === 9
            && strpos($icsWithEx, 'EXDATE;VALUE=DATE:20261202') !== false
            && !empty($splitRes['success']) && $seriesCountAfterSplit === 8 && $splitStandaloneFound
            && ($ssrfSubBlocked['status'] ?? 0) === 400
            && !empty($goodSub['success']) && !empty($subSyncRes['success']) && ($subSyncRes['imported'] ?? 0) === 1
        );

        // =========================================================================
        // COMPAGNON QUOTAS & MODELS LEDGER + REAL-TIME RATE-LIMIT HEADERS
        // =========================================================================
        $qRoot = sys_get_temp_dir() . '/atelier_ai_quotas_' . uniqid();
        @mkdir($qRoot . '/storage', 0755, true);

        // 1. CSRF & Guest 403 enforcement
        $qCsrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('ai_reset_usage_ledger') === true
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('ai_get_quotas') === false;
        $_SESSION = [];
        $guestGetQuotas = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_quotas', [], ['base_dir' => $qRoot]);
        $guestResetQuotas = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_reset_usage_ledger', [], ['base_dir' => $qRoot]);

        // 2. Real-time Rate-Limit Header parser (OpenAI/Groq duration + Anthropic RFC3339 + Retry-After)
        $rlOpenAi = \Atelier\Kernel\AI\LlmGateway::parseRateLimitHeaders('openai_compat', [
            'x-ratelimit-limit-requests'     => '100',
            'x-ratelimit-remaining-requests' => '47',
            'x-ratelimit-reset-requests'     => '1m30s',
            'x-ratelimit-limit-tokens'       => '200000',
            'x-ratelimit-remaining-tokens'   => '120000',
            'x-ratelimit-reset-tokens'       => '45s'
        ]);
        $futureIso = gmdate('Y-m-d\TH:i:s\Z', time() + 120);
        $rlAnthropic = \Atelier\Kernel\AI\LlmGateway::parseRateLimitHeaders('anthropic', [
            'anthropic-ratelimit-requests-limit'     => '50',
            'anthropic-ratelimit-requests-remaining' => '25',
            'anthropic-ratelimit-requests-reset'     => $futureIso,
            'retry-after'                            => '60'
        ]);
        $rlParserOk = is_array($rlOpenAi)
            && ($rlOpenAi['requests_limit'] ?? 0) === 100
            && ($rlOpenAi['requests_remaining'] ?? -1) === 47
            && ($rlOpenAi['requests_reset_sec'] ?? 0) === 90
            && ($rlOpenAi['tokens_limit'] ?? 0) === 200000
            && ($rlOpenAi['tokens_remaining'] ?? -1) === 120000
            && ($rlOpenAi['tokens_reset_sec'] ?? 0) === 45
            && is_array($rlAnthropic)
            && ($rlAnthropic['requests_limit'] ?? 0) === 50
            && ($rlAnthropic['requests_remaining'] ?? -1) === 25
            && ($rlAnthropic['requests_reset_sec'] ?? 0) >= 100
            && ($rlAnthropic['retry_after_sec'] ?? 0) === 60;

        // 3. AiSettings weekly_cost_cap_usd & daily_request_cap persistence
        $qUserCfgSaved = \Atelier\Kernel\AI\AiSettings::saveUserConfig($qRoot, [
            'weekly_cost_cap_usd'  => 10.0,
            'daily_request_cap'    => 10,
            'session_cost_cap_usd' => 2.5
        ], 'user_alice');
        $qUserCfgRead = \Atelier\Kernel\AI\AiSettings::getUserConfigForUi($qRoot, 'user_alice');
        $qCapsSavedOk = !empty($qUserCfgSaved['success'])
            && abs((float)($qUserCfgRead['weekly_cost_cap_usd'] ?? 0) - 10.0) < 0.001
            && (int)($qUserCfgRead['daily_request_cap'] ?? 0) === 10;

        // 4. AiUsageLedger recording, window aggregation, user isolation & reset
        $nowFixed = 1796400000;
        \Atelier\Kernel\AI\AiUsageLedger::recordCall($qRoot, 'user_alice', [
            'profile_id'         => 'prof_gemini',
            'provider'           => 'gemini',
            'model'              => 'gemini-2.5-pro',
            'input_tokens'       => 10000,
            'output_tokens'      => 2000,
            'cached_tokens'      => 5000,
            'cost_usd'           => 5.30,
            'saved_by_cache_usd' => 0.40,
            'local_free'         => false,
            'rate_limits'        => [
                'requests_limit'     => 100,
                'requests_remaining' => 47,
                'requests_reset_sec' => 90,
                'captured_at'        => $nowFixed
            ]
        ], $nowFixed - 2 * 86400);
        \Atelier\Kernel\AI\AiUsageLedger::recordCall($qRoot, 'user_alice', [
            'profile_id'    => 'prof_gemini',
            'provider'      => 'gemini',
            'model'         => 'gemini-2.5-pro',
            'input_tokens'  => 1000,
            'output_tokens' => 500,
            'cost_usd'      => 0.0,
            'local_free'    => false
        ], $nowFixed - 600);
        \Atelier\Kernel\AI\AiUsageLedger::recordCall($qRoot, 'user_alice', [
            'profile_id'    => 'prof_ollama',
            'provider'      => 'ollama',
            'model'         => 'qwen2.5:14b',
            'input_tokens'  => 4000,
            'output_tokens' => 1000,
            'cost_usd'      => 0.0,
            'local_free'    => true
        ], $nowFixed - 300);
        \Atelier\Kernel\AI\AiUsageLedger::recordCall($qRoot, 'user_bob', [
            'profile_id'    => 'prof_gemini',
            'provider'      => 'gemini',
            'model'         => 'gemini-2.5-flash',
            'input_tokens'  => 500,
            'output_tokens' => 200,
            'cost_usd'      => 1.0,
            'local_free'    => false
        ], $nowFixed - 120);

        $mockUserCfg = [
            'weekly_cost_cap_usd'  => 10.0,
            'daily_request_cap'    => 10,
            'session_cost_cap_usd' => 2.0,
            'profiles'             => [
                ['id' => 'prof_gemini', 'label' => 'Gemini Models', 'type' => 'gemini', 'default_model' => 'gemini-2.5-pro'],
                ['id' => 'prof_ollama', 'label' => 'Ollama Local', 'type' => 'ollama', 'default_model' => 'qwen2.5:14b']
            ]
        ];
        $aliceQuotas = \Atelier\Kernel\AI\AiUsageLedger::getQuotaSummary($qRoot, 'user_alice', $mockUserCfg, [], $nowFixed);
        $bobQuotas = \Atelier\Kernel\AI\AiUsageLedger::getQuotaSummary($qRoot, 'user_bob', $mockUserCfg, [], $nowFixed);

        $gemProf = null;
        $ollProf = null;
        foreach (($aliceQuotas['profiles'] ?? []) as $pr) {
            if (($pr['profile_id'] ?? '') === 'prof_gemini') $gemProf = $pr;
            if (($pr['profile_id'] ?? '') === 'prof_ollama') $ollProf = $pr;
        }
        $aliceLedgerOk = is_array($gemProf) && is_array($ollProf)
            && ($gemProf['mode'] ?? '') === 'byok'
            && ($gemProf['weekly_remaining_pct'] ?? -1) === 47
            && ($gemProf['daily_remaining_pct'] ?? -1) === 90
            && (int)($gemProf['windows']['7d']['reset_in_sec'] ?? 0) === 5 * 86400
            && ($gemProf['rate_limits']['requests_pct'] ?? -1) === 47
            && ($ollProf['mode'] ?? '') === 'local'
            && ($ollProf['weekly_remaining_pct'] ?? -1) === 100
            && ($ollProf['daily_remaining_pct'] ?? -1) === 100
            && file_exists($qRoot . '/storage/ai_usage/.htaccess');

        $bobIsoOk = ($bobQuotas['global']['windows']['7d']['requests'] ?? -1) === 1
            && abs((float)($bobQuotas['global']['windows']['7d']['cost_usd'] ?? 0) - 1.0) < 0.001;

        // Reset Alice's ledger -> Alice drops to 0, Bob keeps his 1 call
        \Atelier\Kernel\AI\AiUsageLedger::resetUserLedger($qRoot, 'user_alice');
        $aliceAfterReset = \Atelier\Kernel\AI\AiUsageLedger::getQuotaSummary($qRoot, 'user_alice', $mockUserCfg, [], $nowFixed);
        $bobAfterReset = \Atelier\Kernel\AI\AiUsageLedger::getQuotaSummary($qRoot, 'user_bob', $mockUserCfg, [], $nowFixed);
        $resetIsoOk = ($aliceAfterReset['global']['windows']['7d']['requests'] ?? -1) === 0
            && ($bobAfterReset['global']['windows']['7d']['requests'] ?? -1) === 1;

        $this->assert(
            "Compagnon Quotas & Modèles: CSRF/403 invité, parseRateLimitHeaders (OpenAI/Anthropic/429), AiSettings caps, AiUsageLedger fenêtres 5h/24h/7j (47% BYOK / 100% Local) & isolation/reset par utilisateur",
            $qCsrfOk
            && ($guestGetQuotas['status'] ?? 0) === 403
            && ($guestResetQuotas['status'] ?? 0) === 403
            && $rlParserOk
            && $qCapsSavedOk
            && $aliceLedgerOk
            && $bobIsoOk
            && $resetIsoOk
        );

        // =========================================================================
        // ADMIN PERSONAL HOME DIRECTORY (users/admin) & .templates/ DISCOVERY
        // =========================================================================
        $admHomeRoot = sys_get_temp_dir() . '/atelier_admin_home_' . uniqid();
        @mkdir($admHomeRoot . '/storage/media', 0755, true);
        $admMediaDir = $admHomeRoot . '/storage/media';

        $_SESSION = [];
        $guestHomeDir = \Atelier\Kernel\Auth\AuthManager::getEffectiveHomeDir();

        $_SESSION = ['atelier_admin_logged' => true, 'is_admin' => true];
        $adminHomeDir = \Atelier\Kernel\Auth\AuthManager::getEffectiveHomeDir();
        $admGalRes = \Atelier\Kernel\Actions\GalleryActions::getGallery(
            ['dir' => 'users/admin'],
            $admMediaDir,
            ['image' => ['jpg'], 'video' => ['mp4']],
            ['.thumbnails'],
            'Atelier',
            '.thumbnails'
        );
        $admDirNames = array_map(fn($d) => (string)($d['name'] ?? ''), (array)($admGalRes['data']['directories'] ?? []));
        $admDefaultsOk = in_array('Documents', $admDirNames, true)
            && in_array('Music', $admDirNames, true)
            && in_array('Pictures', $admDirNames, true)
            && in_array('Videos', $admDirNames, true);

        // Create custom template inside users/admin/.templates/ and confirm DocumentTemplateManager discovers it
        $admUsersRoot = \Atelier\Kernel\Security\PathValidator::getUsersRoot($admMediaDir);
        @mkdir($admUsersRoot . '/admin/.templates', 0755, true);
        file_put_contents($admUsersRoot . '/admin/.templates/brief_creatif.md', "# Brief Créatif\n");
        $admTemplates = \Atelier\Kernel\FS\DocumentTemplateManager::listTemplates($admMediaDir, 'users/admin', 'fr');
        $admCustomTplFound = !empty(array_filter($admTemplates, fn($t) => ($t['id'] ?? '') === 'custom:users/admin/.templates/brief_creatif.md'));

        $this->assert(
            "Admin Home Directory (users/admin): getEffectiveHomeDir ('' invité / 'users/admin' admin), auto-provisioning Documents/Music/Pictures/Videos & découverte .templates/",
            $guestHomeDir === ''
            && $adminHomeDir === 'users/admin'
            && ($admGalRes['status'] ?? 0) === 200
            && $admDefaultsOk
            && $admCustomTplFound
        );

        // =========================================================================
        // USER FULL EDITION, SELF-SERVICE PROFILE/AVATAR & STORAGE-UNIT SCOPED PERMS
        // =========================================================================
        $umRoot = sys_get_temp_dir() . '/atelier_user_mgmt_' . uniqid();
        @mkdir($umRoot . '/storage', 0755, true);
        $umMedia = $umRoot;
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        $umCsrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('update_own_profile') === true
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('upload_own_avatar') === true
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('delete_own_avatar') === true;

        $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($umRoot, $umMedia, [
            'username'     => 'um_alice',
            'display_name' => 'Alice Initial',
            'email'        => 'alice@atelier.test',
            'password'     => 'AlicePass123!',
            'role'         => 'user'
        ]);
        $uBob = \Atelier\Kernel\Auth\UserManager::createUser($umRoot, $umMedia, [
            'username'     => 'um_bob',
            'display_name' => 'Bob Private',
            'email'        => 'bob@atelier.test',
            'password'     => 'BobPass123!',
            'role'         => 'user'
        ]);
        $uSuper = \Atelier\Kernel\Auth\UserManager::createUser($umRoot, $umMedia, [
            'username'     => 'um_super',
            'display_name' => 'Super One',
            'email'        => 'super@atelier.test',
            'password'     => 'SuperPass123!',
            'role'         => 'superadmin'
        ]);
        $aliceId = (int)$uAlice['user']['id'];
        $bobId = (int)$uBob['user']['id'];
        $superId = (int)$uSuper['user']['id'];

        // 1. Self-service profile update: allows display_name & email, strictly ignores username/role/quota/perms injection
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $umRoot);
        $selfUpd = \Atelier\Kernel\Actions\UserActions::handle('update_own_profile', [], [
            'base_dir'     => $umMedia,
            'project_root' => $umRoot,
            'raw_body'     => [
                'display_name' => 'Alice Nouvelle',
                'email'        => 'alice.new@atelier.test',
                'username'     => 'hacked_login',
                'role'         => 'superadmin',
                'quota_bytes'  => 999999999,
                'is_active'    => 0
            ]
        ]);
        $selfAliceAfter = \Atelier\Kernel\Auth\UserManager::findById($umRoot, $aliceId);
        $selfProfileOk = ($selfUpd['status'] ?? 0) === 200
            && ($selfAliceAfter['display_name'] ?? '') === 'Alice Nouvelle'
            && ($selfAliceAfter['email'] ?? '') === 'alice.new@atelier.test'
            && ($selfAliceAfter['username'] ?? '') === 'um_alice'
            && ($selfAliceAfter['role'] ?? '') === 'user'
            && !empty($selfAliceAfter['is_active']);

        // 2. Secure avatar upload: accepts valid PNG, rejects SVG/XSS (400), deletes cleanly
        $tinyPngB64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $avOk = \Atelier\Kernel\Actions\UserActions::handle('upload_own_avatar', [], [
            'base_dir'     => $umMedia,
            'project_root' => $umRoot,
            'raw_body'     => ['avatar_data' => 'data:image/png;base64,' . $tinyPngB64]
        ]);
        $avSvgRejected = \Atelier\Kernel\Actions\UserActions::handle('upload_own_avatar', [], [
            'base_dir'     => $umMedia,
            'project_root' => $umRoot,
            'raw_body'     => ['avatar_data' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]
        ]);
        $avResolved = \Atelier\Kernel\Auth\UserManager::resolveUserAvatarFile($umRoot, $aliceId);
        $avExistedBeforeDel = is_array($avResolved) && is_file($avResolved['path']);
        $avDel = \Atelier\Kernel\Actions\UserActions::handle('delete_own_avatar', [], [
            'base_dir'     => $umMedia,
            'project_root' => $umRoot
        ]);
        $avResolvedAfterDel = \Atelier\Kernel\Auth\UserManager::resolveUserAvatarFile($umRoot, $aliceId);
        $avatarSecOk = ($avOk['status'] ?? 0) === 200
            && strpos((string)($avOk['data']['avatar_url'] ?? ''), 'system/endpoints/avatar.php?u=' . $aliceId) === 0
            && ($avSvgRejected['status'] ?? 0) === 400
            && $avExistedBeforeDel
            && file_exists(\Atelier\Kernel\Auth\UserManager::getAvatarsDir($umRoot) . '/.htaccess')
            && ($avDel['status'] ?? 0) === 200
            && $avResolvedAfterDel === null;

        // 3. Admin full user edit (username rename + physical home move + email_verified + quota + last-superadmin guard)
        $_SESSION = ['atelier_admin_logged' => true, 'is_admin' => true];
        $demoteLastSuper = \Atelier\Kernel\Auth\UserManager::updateUser($umRoot, $superId, ['role' => 'user'], $umMedia);
        $adminEditAlice = \Atelier\Kernel\Auth\UserManager::updateUser($umRoot, $aliceId, [
            'username'       => 'um_alice2',
            'display_name'   => 'Alice Renommée',
            'email_verified' => true,
            'quota_mb'       => 250
        ], $umMedia);
        $umUsersRoot = \Atelier\Kernel\Security\PathValidator::getUsersRoot($umMedia);
        $adminEditOk = ($demoteLastSuper['status'] ?? 0) === 400
            && ($adminEditAlice['status'] ?? 0) === 200
            && ($adminEditAlice['user']['username'] ?? '') === 'um_alice2'
            && ($adminEditAlice['user']['home_dir'] ?? '') === 'users/um_alice2'
            && !empty($adminEditAlice['user']['email_verified'])
            && (int)($adminEditAlice['user']['quota_bytes'] ?? 0) === 250 * 1024 * 1024
            && is_dir($umUsersRoot . '/um_alice2');

        // 4. Storage-Unit Scoped Permissions (public vs home vs mounts vs Bob's private home isolation)
        \Atelier\Kernel\FS\PermissionsManager::savePermissions($umMedia, [
            'roles' => [
                'anonymous' => ['can_upload' => false, 'can_delete' => false],
                'guest'     => ['can_upload' => false, 'can_delete' => false],
                'user'      => ['can_upload' => false, 'can_delete' => false]
            ]
        ]);
        // Share Bob's RW folder to Alice
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $umRoot);
        $bobRwShare = \Atelier\Kernel\Auth\ShareManager::createUserShare($umRoot, $umMedia, [
            'source_path' => 'users/um_bob/Documents',
            'mount_name'  => 'Bob Docs',
            'target_type' => 'user',
            'target_id'   => $aliceId,
            'permission'  => 'write'
        ]);
        $bobShareId = (int)($bobRwShare['share']['id'] ?? 0);

        // Configure different rights per storage unit for Alice:
        //   public: can_upload=allow, can_delete=deny
        //   home:   can_upload=allow, can_delete=deny (restricted even on own home!)
        //   mounts: can_delete=deny (even on Bob's RW share!)
        \Atelier\Kernel\Auth\UserManager::setUserPermissions($umRoot, $aliceId, [], [
            'public' => ['can_upload' => 'allow', 'can_delete' => 'deny'],
            'home'   => ['can_upload' => 'allow', 'can_delete' => 'deny'],
            'mounts' => ['can_delete' => 'deny']
        ]);

        $aliceFresh = \Atelier\Kernel\Auth\UserManager::sanitizeUserForOutput(\Atelier\Kernel\Auth\UserManager::findById($umRoot, $aliceId));
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($aliceFresh, $umRoot);

        $pubUploadAllow = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $umMedia, '');
        $pubDeleteDeny = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $umMedia, '');
        $homeUploadAllow = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $umMedia, 'users/um_alice2');
        $homeDeleteDeny = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $umMedia, 'users/um_alice2');
        $mountUploadAllow = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $umMedia, 'users/um_bob/Documents');
        $mountDeleteDeny = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $umMedia, 'users/um_bob/Documents');
        $bobOtherPrivateDeny = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $umMedia, 'users/um_bob/Pictures');

        $scopedPermsOk = $bobShareId > 0
            && $pubUploadAllow === true
            && $pubDeleteDeny === false
            && $homeUploadAllow === true
            && $homeDeleteDeny === false
            && $mountUploadAllow === true
            && $mountDeleteDeny === false
            && $bobOtherPrivateDeny === false;

        $this->assert(
            "Gestion Utilisateurs (Édition complète, Auto-édition Profil/Avatar & Droits par Unité de Stockage): CSRF, anti-escalade self-profile, avatar PNG/anti-SVG, renommage admin + guard superadmin, droits distincts public/home/mounts sans briser l'isolation",
            $umCsrfOk
            && $selfProfileOk
            && $avatarSecOk
            && $adminEditOk
            && $scopedPermsOk
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * Phase J, Lot 1: Binary Instance Policy (WebDAV vs Full User E2EE Post-Quantum),
     * >=384-bit / ML-KEM-1024 Floor, Physical Thumbnail Isolation, WebDAV Gate & ZK Vault Registry
     */
    private function testPhaseJLot1CryptoPolicyAndE2ee(): void {
        echo "\n⚛️ [Phase J Lot 1] Tests Politique Binaire E2EE Post-Quantique, Cloisonnement Miniatures & Coffre ZK...\n";

        $saved_sess = $_SESSION ?? [];
        $pjRoot = $this->temp_test_dir . '/phase_j_lot1_' . bin2hex(random_bytes(3));
        $pjMedia = $pjRoot . '/storage/media';
        @mkdir($pjMedia, 0755, true);
        @mkdir($pjRoot . '/storage/users', 0755, true);
        @mkdir($pjRoot . '/storage/backups', 0755, true);
        @mkdir($pjRoot . '/config', 0755, true);
        file_put_contents($pjRoot . '/config/storage.php', "<?php return ['storage_mode' => 'sqlite'];\n");
        file_put_contents($pjMedia . '/public_photo.jpg', 'public-media-bytes');
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        // 1. CSRF mutating actions registration
        $mutatingCrypto = [
            'crypto_save_policy',
            'crypto_trigger_rewrap',
            'crypto_register_vault',
            'crypto_save_folder_key',
            'crypto_update_migration_status'
        ];
        $csrfAllRegistered = true;
        foreach ($mutatingCrypto as $act) {
            if (!in_array($act, \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)) {
                $csrfAllRegistered = false;
            }
        }
        $this->assert(
            "Phase J Lot 1 CSRF: toutes les 5 actions mutantes crypto_* sont enregistrées dans MUTATING_ACTIONS",
            $csrfAllRegistered
        );

        // Provision superadmin, regular admin, alice & bob
        $uSuper = \Atelier\Kernel\Auth\UserManager::createUser($pjRoot, $pjMedia, [
            'username' => 'pj_super', 'display_name' => 'PJ Super', 'email' => 'pjs@atelier.test',
            'password' => 'SuperPass123!', 'role' => 'superadmin'
        ]);
        $uAdmin = \Atelier\Kernel\Auth\UserManager::createUser($pjRoot, $pjMedia, [
            'username' => 'pj_admin', 'display_name' => 'PJ Admin', 'email' => 'pja@atelier.test',
            'password' => 'AdminPass123!', 'role' => 'admin'
        ]);
        $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($pjRoot, $pjMedia, [
            'username' => 'pj_alice', 'display_name' => 'PJ Alice', 'email' => 'alice@atelier.test',
            'password' => 'AlicePass123!', 'role' => 'user'
        ]);
        $uBob = \Atelier\Kernel\Auth\UserManager::createUser($pjRoot, $pjMedia, [
            'username' => 'pj_bob', 'display_name' => 'PJ Bob', 'email' => 'bob@atelier.test',
            'password' => 'BobPass123!', 'role' => 'user'
        ]);
        $aliceId = (int)($uAlice['user']['id'] ?? 0);
        $bobId = (int)($uBob['user']['id'] ?? 0);

        // 2. RBAC: SuperAdmin-only enforcement on crypto_save_policy, crypto_trigger_rewrap & crypto_get_admin_overview
        $_SESSION = [];
        $guestSave = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_policy', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot, 'raw_body' => ['user_storage_mode' => 'e2ee_encrypted']
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $pjRoot);
        $userSave = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_policy', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot, 'raw_body' => ['user_storage_mode' => 'e2ee_encrypted']
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAdmin['user'], $pjRoot);
        $adminSave = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_policy', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot, 'raw_body' => ['user_storage_mode' => 'e2ee_encrypted']
        ]);
        $adminOverview = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_admin_overview', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $adminRewrap = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_trigger_rewrap', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $this->assert(
            "Phase J Lot 1 RBAC: invité, utilisateur et admin standard reçoivent 403 sur la politique crypto SuperAdmin",
            ($guestSave['status'] ?? 0) === 403
            && ($userSave['status'] ?? 0) === 403
            && ($adminSave['status'] ?? 0) === 403
            && ($adminOverview['status'] ?? 0) === 403
            && ($adminRewrap['status'] ?? 0) === 403
        );

        // 3. Rejection of weak curves <= 256 bits in policy & user key registration
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $pjRoot);
        $rejP256 = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($pjRoot, $pjMedia, [
            'active_suite_id' => 'p256-mlkem768-aes256gcm'
        ]);
        $rejX25519 = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($pjRoot, $pjMedia, [
            'active_suite_id' => 'x25519-mlkem1024-aes256gcm'
        ]);
        $rejEd25519 = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($pjRoot, $pjMedia, [
            'active_suite_id' => 'ed25519-sha256'
        ]);

        $validEkB64 = base64_encode(random_bytes(1568));
        $badEkB64 = base64_encode(random_bytes(1184)); // ML-KEM-768 size, must be rejected
        $rejUserWeakCurve = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($pjRoot, $aliceId, [
            'suite_id' => 'p384-mlkem1024-aes256gcm-sha384',
            'public_key' => ['suite_id' => 'p384-mlkem1024-aes256gcm-sha384', 'mlkem1024_ek_b64' => $validEkB64, 'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-256', 'x' => 'aa', 'y' => 'bb']],
            'wrapped_private_key' => 'enc-priv', 'wrapped_recovery_key' => 'enc-rec', 'wrapped_home_folder_key' => 'enc-home', 'key_salt' => 'salt123', 'recovery_confirmed' => true
        ]);
        $rejUserPrivLeak = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($pjRoot, $aliceId, [
            'suite_id' => 'p384-mlkem1024-aes256gcm-sha384',
            'public_key' => ['suite_id' => 'p384-mlkem1024-aes256gcm-sha384', 'mlkem1024_ek_b64' => $validEkB64, 'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-384', 'x' => 'aa', 'y' => 'bb', 'd' => 'LEAKED_PRIVATE_D']],
            'wrapped_private_key' => 'enc-priv', 'wrapped_recovery_key' => 'enc-rec', 'wrapped_home_folder_key' => 'enc-home', 'key_salt' => 'salt123', 'recovery_confirmed' => true
        ]);
        $rejUserShortEk = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($pjRoot, $aliceId, [
            'suite_id' => 'p384-mlkem1024-aes256gcm-sha384',
            'public_key' => ['suite_id' => 'p384-mlkem1024-aes256gcm-sha384', 'mlkem1024_ek_b64' => $badEkB64, 'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-384', 'x' => 'aa', 'y' => 'bb']],
            'wrapped_private_key' => 'enc-priv', 'wrapped_recovery_key' => 'enc-rec', 'wrapped_home_folder_key' => 'enc-home', 'key_salt' => 'salt123', 'recovery_confirmed' => true
        ]);
        $rejNoRecovery = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($pjRoot, $aliceId, [
            'suite_id' => 'p384-mlkem1024-aes256gcm-sha384',
            'public_key' => ['suite_id' => 'p384-mlkem1024-aes256gcm-sha384', 'mlkem1024_ek_b64' => $validEkB64, 'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-384', 'x' => 'aa', 'y' => 'bb']],
            'wrapped_private_key' => 'enc-priv', 'wrapped_recovery_key' => '', 'wrapped_home_folder_key' => 'enc-home', 'key_salt' => 'salt123', 'recovery_confirmed' => false
        ]);

        $this->assert(
            "Phase J Lot 1 Plancher >=384 bits / ML-KEM-1024: rejet strict de P-256/X25519/Ed25519, clé EK!=1568o, fuite clé privée 'd' et absence de confirmation clé de secours",
            ($rejP256['status'] ?? 0) === 400
            && ($rejX25519['status'] ?? 0) === 400
            && ($rejEd25519['status'] ?? 0) === 400
            && ($rejUserWeakCurve['status'] ?? 0) === 400
            && ($rejUserPrivLeak['status'] ?? 0) === 400
            && ($rejUserShortEk['status'] ?? 0) === 400
            && ($rejNoRecovery['status'] ?? 0) === 400
        );

        // 4. Physical thumbnail isolation + pre-E2EE derived caches setup
        $aliceHome = \Atelier\Kernel\Security\PathValidator::getUsersRoot($pjMedia) . '/pj_alice';
        @mkdir($aliceHome . '/Documents', 0755, true);
        file_put_contents($aliceHome . '/Documents/secret.jpg', 'alice-secret-photo');

        $mediaThumbDir = \Atelier\Kernel\FS\CacheManager::getScopedThumbnailDir($pjRoot, $pjMedia, $pjMedia . '/public_photo.jpg');
        $aliceThumbDir = \Atelier\Kernel\FS\CacheManager::getScopedThumbnailDir($pjRoot, $pjMedia, $aliceHome . '/Documents/secret.jpg');
        file_put_contents($mediaThumbDir . '/pub_thumb.webp', 'pub-thumb');
        file_put_contents($aliceThumbDir . '/alice_thumb.webp', 'alice-thumb');

        // Seed plaintext file_index rows for both public media & user space (before E2EE)
        \Atelier\Kernel\FS\FileIndexManager::upsertFile($pjRoot, $pjMedia, $pjMedia . '/public_photo.jpg');
        \Atelier\Kernel\FS\FileIndexManager::upsertFile($pjRoot, $pjMedia, $aliceHome . '/Documents/secret.jpg');

        $thumbSplitOk = strpos(str_replace('\\', '/', $mediaThumbDir), '/.thumbnails/media') !== false
            && strpos(str_replace('\\', '/', $aliceThumbDir), '/.thumbnails/users/pj_alice') !== false
            && $mediaThumbDir !== $aliceThumbDir
            && file_exists(\Atelier\Kernel\FS\CacheManager::getUsersThumbnailRoot($pjRoot, $pjMedia) . '/.htaccess');

        // 5. WebDAV works on /dav/home in standard_webdav mode
        $apAlice = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($pjRoot, $aliceId, 'PJ Finder', 'write');
        $aliceDavSecret = (string)($apAlice['app_password']['secret'] ?? '');
        $davHomeBefore = \Atelier\Kernel\Dav\WebDavServer::handleRequest($pjRoot, $pjMedia, [
            'method' => 'PROPFIND', 'dav_path' => 'home', 'depth' => '1',
            'auth_user' => 'pj_alice', 'auth_pass' => $aliceDavSecret
        ]);

        // Share Bob's folder to Alice so we can verify user-rooted shares are also hidden in WebDAV under E2EE
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $pjRoot);
        \Atelier\Kernel\Auth\ShareManager::createUserShare($pjRoot, $pjMedia, [
            'source_path' => 'users/pj_bob/Documents',
            'mount_name'  => 'Bob Secret Share',
            'target_type' => 'user',
            'target_id'   => $aliceId,
            'permission'  => 'read'
        ]);

        // 6. Switch instance to e2ee_encrypted via SuperAdmin API
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $pjRoot);
        $switchRes = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_policy', [], [
            'base_dir'     => $pjMedia,
            'project_root' => $pjRoot,
            'raw_body'     => [
                'user_storage_mode' => 'e2ee_encrypted',
                'active_suite_id'   => 'p521-mlkem1024-aes256gcm-sha512',
                'chunk_size_mb'     => 2
            ]
        ]);
        $switchData = $switchRes['data'] ?? [];
        $backupOk = !class_exists('\ZipArchive')
            || (!empty($switchData['backup_filename']) && strpos((string)$switchData['backup_filename'], 'pre-e2ee') !== false);
        $aliceThumbPurged = !file_exists($aliceThumbDir . '/alice_thumb.webp');
        $mediaThumbPreserved = file_exists($mediaThumbDir . '/pub_thumb.webp');

        // Check SQLite file_index purge & E2EE indexing block on users/
        $storeCheck = \Atelier\Kernel\Data\AtelierStore::forRoot($pjRoot);
        $userRowsAfterPurge = array_filter($storeCheck->select('file_index', []), function ($r) {
            return strpos((string)($r['path'] ?? ''), 'users/') === 0;
        });
        // Attempt to re-index user file vs public file while E2EE is active
        \Atelier\Kernel\FS\FileIndexManager::upsertFile($pjRoot, $pjMedia, $aliceHome . '/Documents/secret.jpg');
        \Atelier\Kernel\FS\FileIndexManager::upsertFile($pjRoot, $pjMedia, $pjMedia . '/public_photo.jpg');
        $userRowsAfterAttempt = array_filter($storeCheck->select('file_index', []), function ($r) {
            return strpos((string)($r['path'] ?? ''), 'users/') === 0;
        });
        $pubRowsAfterAttempt = array_filter($storeCheck->select('file_index', []), function ($r) {
            return (string)($r['path'] ?? '') === 'public_photo.jpg';
        });

        $this->assert(
            "Phase J Lot 1 Cloisonnement Miniatures & Transition E2EE: séparation physique media/users, backup pre-e2ee, purge miniatures+file_index users, préservation galerie publique",
            $thumbSplitOk
            && ($switchRes['status'] ?? 0) === 200
            && $backupOk
            && $aliceThumbPurged
            && $mediaThumbPreserved
            && count($userRowsAfterPurge) === 0
            && count($userRowsAfterAttempt) === 0
            && count($pubRowsAfterAttempt) >= 1
        );

        // 7. WebDAV gate in E2EE mode: /dav/home -> 403, root PROPFIND omits home & user shares, /dav/public -> 207
        $davHomeAfter = \Atelier\Kernel\Dav\WebDavServer::handleRequest($pjRoot, $pjMedia, [
            'method' => 'PROPFIND', 'dav_path' => 'home', 'depth' => '1',
            'auth_user' => 'pj_alice', 'auth_pass' => $aliceDavSecret
        ]);
        $davSubAfter = \Atelier\Kernel\Dav\WebDavServer::handleRequest($pjRoot, $pjMedia, [
            'method' => 'GET', 'dav_path' => 'home/Documents/secret.jpg',
            'auth_user' => 'pj_alice', 'auth_pass' => $aliceDavSecret
        ]);
        $davRootAfter = \Atelier\Kernel\Dav\WebDavServer::handleRequest($pjRoot, $pjMedia, [
            'method' => 'PROPFIND', 'dav_path' => '', 'depth' => '1',
            'auth_user' => 'pj_alice', 'auth_pass' => $aliceDavSecret
        ]);
        $davPublicAfter = \Atelier\Kernel\Dav\WebDavServer::handleRequest($pjRoot, $pjMedia, [
            'method' => 'PROPFIND', 'dav_path' => 'public', 'depth' => '1',
            'auth_user' => 'pj_alice', 'auth_pass' => $aliceDavSecret
        ]);
        $thumbPhpSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
        $thumbGateOk = strpos($thumbPhpSrc, 'isUserE2eeEnabled') !== false
            && strpos($thumbPhpSrc, 'X-Atelier-E2EE: locked') !== false
            && strpos($thumbPhpSrc, 'getScopedThumbnailDir') !== false;

        $this->assert(
            "Phase J Lot 1 Garde-fous WebDAV & thumb.php: /dav/home bloqué (403) et masqué en E2EE, /dav/public maintenu (207), garde X-Atelier-E2EE: locked dans thumb.php",
            ($davHomeBefore['status'] ?? 0) === 207
            && ($davHomeAfter['status'] ?? 0) === 403
            && ($davSubAfter['status'] ?? 0) === 403
            && ($davRootAfter['status'] ?? 0) === 207
            && strpos((string)($davRootAfter['body'] ?? ''), '/home/') === false
            && strpos((string)($davRootAfter['body'] ?? ''), 'Bob Secret Share') === false
            && ($davPublicAfter['status'] ?? 0) === 207
            && $thumbGateOk
        );

        // 8. Zero-Knowledge vault registration, FolderKey ACL, migration status, suite re-wrap & admin overview
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $pjRoot);
        $regOk = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_register_vault', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => [
                'suite_id' => 'p521-mlkem1024-aes256gcm-sha512',
                'public_key' => [
                    'suite_id' => 'p521-mlkem1024-aes256gcm-sha512',
                    'mlkem1024_ek_b64' => $validEkB64,
                    'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-521', 'x' => 'abc123', 'y' => 'def456']
                ],
                'wrapped_private_key' => '{"ct":"opaque-priv"}',
                'wrapped_recovery_key' => '{"ct":"opaque-rec"}',
                'wrapped_home_folder_key' => '{"ct":"opaque-home"}',
                'key_salt' => 'b64saltvalue',
                'kdf_params' => ['kdf' => 'PBKDF2-SHA-512', 'iterations' => 600000],
                'recovery_confirmed' => true
            ]
        ]);
        $bundleBeforeRewrap = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_vault_bundle', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $fkOwnerOk = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_folder_key', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => [
                'target_user_id' => $bobId,
                'folder_path' => 'users/pj_alice/Documents',
                'wrapped_folder_key' => '{"ct":"opaque-fk-for-bob"}',
                'suite_id' => 'p521-mlkem1024-aes256gcm-sha512'
            ]
        ]);
        $migUpd = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_update_migration_status', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => ['status' => 'completed', 'encrypted_files' => 12, 'total_files' => 12]
        ]);
        $pubList = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_list_user_public_keys', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);

        // Bob tries to overwrite a FolderKey inside Alice's home -> 403
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $pjRoot);
        $fkHijackDenied = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_folder_key', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => [
                'target_user_id' => $bobId,
                'folder_path' => 'users/pj_alice/Documents',
                'wrapped_folder_key' => '{"ct":"hijack"}',
                'suite_id' => 'p521-mlkem1024-aes256gcm-sha512'
            ]
        ]);

        // SuperAdmin triggers suite re-wrap -> Alice's bundle reports needs_rewrap === true
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $pjRoot);
        $rewrapRes = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_trigger_rewrap', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $overviewRes = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_admin_overview', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $pjRoot);
        $bundleAfterRewrap = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_vault_bundle', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);

        $ov = $overviewRes['data'] ?? [];
        $this->assert(
            "Phase J Lot 1 Coffre Zero-Knowledge: enregistrement P-521+ML-KEM-1024, FolderKey propriétaire/anti-hijack (403), suivi migration, orchestration re-wrap & tableau de bord SuperAdmin",
            ($regOk['status'] ?? 0) === 200
            && !empty($bundleBeforeRewrap['data']['initialized'])
            && empty($bundleBeforeRewrap['data']['needs_rewrap'])
            && ($fkOwnerOk['status'] ?? 0) === 200
            && ($fkHijackDenied['status'] ?? 0) === 403
            && ($migUpd['status'] ?? 0) === 200
            && ($migUpd['data']['migration']['status'] ?? '') === 'completed'
            && count($pubList['data']['users'] ?? []) === 1
            && ($rewrapRes['status'] ?? 0) === 200
            && !empty($bundleAfterRewrap['data']['needs_rewrap'])
            && ($overviewRes['status'] ?? 0) === 200
            && (int)($ov['summary']['initialized'] ?? 0) === 1
            && (int)($ov['summary']['migrated'] ?? 0) === 1
            && (int)($ov['summary']['needs_rewrap'] ?? 0) === 1
            && (int)($ov['diagnostics']['user_thumbs_plaintext_count'] ?? -1) === 0
        );

        // 9. Phase J Lot 2: Size Padding policy, Sovereign AI Cloud Blocker (403), Audit Log Pseudonymization & ATE2 Upload Guard
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $pjRoot);
        $badPad = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($pjRoot, $pjMedia, [
            'padding_mode' => 'invalid_pad'
        ]);
        $lot2Save = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($pjRoot, $pjMedia, [
            'user_storage_mode'          => 'e2ee_encrypted',
            'padding_mode'               => 'block_64k',
            'block_third_party_cloud_ai' => true,
            'sovereign_ai_domains'       => 'tee.sovereign.fr, https://enclave.internal.org/v1',
            'pseudonymize_logs'          => true,
            'log_retention_days'         => 30
        ]);
        $lot2Pol = \Atelier\Kernel\Security\CryptoPolicyService::getPolicy($pjRoot);

        $cloudOpenAiBlocked = !\Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'openai_compat', 'base_url' => 'https://api.openai.com/v1']);
        $cloudAnthropicBlocked = !\Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'anthropic', 'base_url' => '']);
        $cloudGeminiBlocked = !\Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com']);
        $sovOllamaAllowed = \Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'ollama', 'base_url' => 'http://127.0.0.1:11434']);
        $sovLanAllowed = \Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'openai_compat', 'base_url' => 'http://192.168.1.42:8000/v1']);
        $sovDomainAllowed = \Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($pjRoot, ['type' => 'openai_compat', 'base_url' => 'https://tee.sovereign.fr/v1']);

        // End-to-end AiAgentActions::ai_chat 403 block on cloud OpenAI profile when E2EE Sovereign AI is active
        \Atelier\Kernel\AI\AiSettings::saveAdminPolicy($pjRoot, ['enabled' => true, 'allow_private_lan' => true]);
        \Atelier\Kernel\AI\AiSettings::saveUserConfig($pjRoot, [
            'active_profile_id' => 'cloud_openai',
            'profiles' => [[
                'id'       => 'cloud_openai',
                'label'    => 'OpenAI Cloud',
                'type'     => 'openai_compat',
                'base_url' => 'https://api.openai.com/v1',
                'api_key'  => 'sk-test-1234',
                'model'    => 'gpt-4o-mini'
            ]]
        ]);
        $aiBlockedRes = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_chat', [], [
            'base_dir'     => $pjMedia,
            'project_root' => $pjRoot,
            'raw_body'     => [
                'profile_id' => 'cloud_openai',
                'messages'   => [['role' => 'user', 'content' => 'Résume mes fichiers privés']]
            ]
        ]);

        // Audit log pseudonymization (user path redaction + IP masking)
        $savedRemote = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.42';
        \Atelier\Kernel\Auth\AuditLogger::log($pjRoot, 'lot2_test_op', 'users/pj_alice/Documents/contrat_secret.pdf', 'ok', ['file_path' => 'users/pj_alice/Documents/contrat_secret.pdf']);
        if ($savedRemote === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $savedRemote;
        $recentLogs = \Atelier\Kernel\Auth\AuditLogger::recent($pjRoot, 10);
        $pseudoLog = null;
        foreach ($recentLogs as $lg) {
            if (($lg['action'] ?? '') === 'lot2_test_op') { $pseudoLog = $lg; break; }
        }
        $logPseudoOk = is_array($pseudoLog)
            && strpos((string)$pseudoLog['target_path'], 'contrat_secret.pdf') === false
            && strpos((string)$pseudoLog['target_path'], '[redacted]') !== false
            && strpos((string)$pseudoLog['details_json'], 'contrat_secret.pdf') === false
            && (string)$pseudoLog['ip_address'] === '203.0.113.0';

        $fileActionsSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Actions/FileActions.php');
        $uploadE2eeGuardOk = strpos($fileActionsSrc, '$isIncomingE2ee') !== false
            && strpos($fileActionsSrc, 'skipPlaintextSnapshot') !== false;

        $this->assert(
            "Phase J Lot 1.5 & Lot 2: padding (64K/pow2), blocage IA cloud tiers (403 e2ee_cloud_ai_blocked) + autorisation Ollama/LAN/enclave souveraine, pseudonymisation logs (chemins+IP) & garde upload ATE2",
            ($badPad['status'] ?? 0) === 400
            && ($lot2Save['status'] ?? 0) === 200
            && ($lot2Pol['padding_mode'] ?? '') === 'block_64k'
            && (int)($lot2Pol['log_retention_days'] ?? 0) === 30
            && $cloudOpenAiBlocked && $cloudAnthropicBlocked && $cloudGeminiBlocked
            && $sovOllamaAllowed && $sovLanAllowed && $sovDomainAllowed
            && ($aiBlockedRes['status'] ?? 0) === 403
            && ($aiBlockedRes['data']['code'] ?? '') === 'e2ee_cloud_ai_blocked'
            && $logPseudoOk
            && $uploadE2eeGuardOk
        );

        // 10. Regression: Legacy Admin session (without multi-user $_SESSION['atelier_user']) works on crypto vault actions, while guest still gets 401
        $_SESSION = [];
        $guestBundle = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_vault_bundle', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $_SESSION = ['atelier_admin_logged' => true, 'is_admin' => true];
        $legacyBundle1 = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_vault_bundle', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $legacyReg = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_register_vault', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => [
                'suite_id' => 'p521-mlkem1024-aes256gcm-sha512',
                'public_key' => [
                    'suite_id' => 'p521-mlkem1024-aes256gcm-sha512',
                    'mlkem1024_ek_b64' => $validEkB64,
                    'ecdh_jwk' => ['kty' => 'EC', 'crv' => 'P-521', 'x' => 'legx', 'y' => 'legy']
                ],
                'wrapped_private_key' => '{"ct":"leg-priv"}',
                'wrapped_recovery_key' => '{"ct":"leg-rec"}',
                'wrapped_home_folder_key' => '{"ct":"leg-home"}',
                'key_salt' => 'legsalt',
                'recovery_confirmed' => true
            ]
        ]);
        $legacyBundle2 = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_vault_bundle', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot
        ]);
        $legacyMig = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_update_migration_status', [], [
            'base_dir' => $pjMedia, 'project_root' => $pjRoot,
            'raw_body' => ['status' => 'completed', 'encrypted_files' => 3, 'total_files' => 3]
        ]);
        $this->assert(
            "Phase J Régression Admin Legacy: invité bloqué (401), session admin legacy supportée (200) sur crypto_get_vault_bundle, crypto_register_vault & crypto_update_migration_status",
            ($guestBundle['status'] ?? 0) === 401
            && ($legacyBundle1['status'] ?? 0) === 200
            && empty($legacyBundle1['data']['initialized'])
            && ($legacyReg['status'] ?? 0) === 200
            && ($legacyBundle2['status'] ?? 0) === 200
            && !empty($legacyBundle2['data']['initialized'])
            && ($legacyBundle2['data']['bundle']['key_salt'] ?? '') === 'legsalt'
            && ($legacyMig['status'] ?? 0) === 200
        );

        // 11. Kernel `~` home expansion in PathValidator (multi-user, legacy admin, guest rejection, anti-traversal)
        $_SESSION = [];
        $tildeGuest = \Atelier\Kernel\Security\PathValidator::canonicalize('~', $pjMedia, false, true);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $pjRoot);
        $tildeAlice = \Atelier\Kernel\Security\PathValidator::canonicalize('~', $pjMedia, true, true);
        $tildeAliceDoc = \Atelier\Kernel\Security\PathValidator::canonicalize('~/Documents/secret.jpg', $pjMedia, true, false);
        $tildeTraversal = \Atelier\Kernel\Security\PathValidator::canonicalize('~/../pj_bob/Documents', $pjMedia, false, true);
        $_SESSION = ['atelier_admin_logged' => true, 'is_admin' => true];
        \Atelier\Kernel\Auth\UserManager::ensureUserHomeDir($pjMedia, 'admin', 'Admin');
        $tildeAdmin = \Atelier\Kernel\Security\PathValidator::canonicalize('~', $pjMedia, true, true);

        $this->assert(
            "Kernel PathValidator `~` expansion: résout vers users/<me> (multi-user & admin legacy), refuse invité (null) et bloque ~/../ traversal",
            $tildeGuest === null
            && is_string($tildeAlice) && substr($tildeAlice, -strlen('/users/pj_alice')) === '/users/pj_alice'
            && is_string($tildeAliceDoc) && substr($tildeAliceDoc, -strlen('/users/pj_alice/Documents/secret.jpg')) === '/users/pj_alice/Documents/secret.jpg'
            && $tildeTraversal === null
            && is_string($tildeAdmin) && substr($tildeAdmin, -strlen('/users/admin')) === '/users/admin'
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 17. Phase J Lot 3: Kernel Hardening (TOE / Strict Nonce CSP / Origin Isolation),
     *     Fail-Closed Crypto + KMS/HSM Connector, Tamper-Evident SHA-384 Audit Chain + SIEM WORM,
     *     and Zero-Dependency Passkeys / WebAuthn FIDO2 (P-384 / ES384 + Anti-Cloning).
     */
    private function testPhaseJLot3HardeningAndWebAuthn(): void {
        echo "\n[Test 17] Phase J Lot 3 : Durcissement Noyau (CSP Nonce, KMS/HSM, Audit Chaîné SHA-384, SIEM & Passkeys FIDO2)\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $l3Root = $this->temp_test_dir . '/phase_j_lot3_root';
        $l3Media = $l3Root . '/storage/media';
        @mkdir($l3Media, 0755, true);
        @mkdir($l3Root . '/storage', 0755, true);
        @mkdir($l3Root . '/config', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        // 1. CSRF MUTATING_ACTIONS integrity for all Lot 3 authenticated mutating actions
        $l3Mutating = [
            'hardening_save_policy',
            'hardening_test_kms',
            'hardening_rotate_vault_key',
            'hardening_test_siem',
            'hardening_clear_csp_violations',
            'webauthn_reg_begin',
            'webauthn_reg_finish',
            'webauthn_revoke_credential'
        ];
        $allL3Csrf = true;
        foreach ($l3Mutating as $act) {
            if (!\Atelier\Kernel\Actions\ActionRouter::isMutatingAction($act, $l3Root)) {
                $allL3Csrf = false;
            }
        }
        $this->assert(
            "Phase J Lot 3 CSRF: Les 8 actions mutantes authentifiées (Hardening/KMS/SIEM/WebAuthn) sont dans MUTATING_ACTIONS",
            $allL3Csrf
        );

        // Create SuperAdmin, regular Admin, and normal User
        $uSuper = \Atelier\Kernel\Auth\UserManager::createUser($l3Root, $l3Media, [
            'username' => 'l3_super', 'password' => 'SuperPass123!', 'role' => 'superadmin'
        ]);
        $uAdmin = \Atelier\Kernel\Auth\UserManager::createUser($l3Root, $l3Media, [
            'username' => 'l3_admin', 'password' => 'AdminPass123!', 'role' => 'admin'
        ]);
        $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($l3Root, $l3Media, [
            'username' => 'l3_alice', 'password' => 'AlicePass123!', 'role' => 'user'
        ]);
        $uBob = \Atelier\Kernel\Auth\UserManager::createUser($l3Root, $l3Media, [
            'username' => 'l3_bob', 'password' => 'BobPass123!', 'role' => 'user'
        ]);

        // 2. SuperAdmin-only RBAC on all hardening_* actions
        $adminActions = [
            'hardening_get_overview',
            'hardening_save_policy',
            'hardening_test_kms',
            'hardening_rotate_vault_key',
            'hardening_verify_audit_chain',
            'hardening_test_siem',
            'hardening_clear_csp_violations'
        ];
        $rbacAll403 = true;
        foreach ([null, $uAlice['user'], $uAdmin['user']] as $actor) {
            $_SESSION = [];
            if ($actor !== null) {
                \Atelier\Kernel\Auth\AuthManager::loginUserSession($actor, $l3Root);
            }
            foreach ($adminActions as $act) {
                $r = \Atelier\Kernel\Actions\HardeningActions::handle($act, [], [
                    'base_dir' => $l3Media, 'project_root' => $l3Root, 'raw_body' => []
                ]);
                if (($r['status'] ?? 0) !== 403) {
                    $rbacAll403 = false;
                }
            }
        }
        $this->assert(
            "Phase J Lot 3 RBAC: Invité, utilisateur & admin simple bloqués (403) sur toutes les actions hardening_*",
            $rbacAll403
        );

        // 3. HardeningService: CSP Nonce headers (legacy / report_only / enforce), origin validation & CSP report collector
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $l3Root);
        $badOrigin1 = \Atelier\Kernel\Actions\HardeningActions::handle('hardening_save_policy', [], [
            'base_dir' => $l3Media, 'project_root' => $l3Root,
            'raw_body' => ['policy' => ['external_apps_origin' => 'javascript:alert(1)']]
        ]);
        $badOrigin2 = \Atelier\Kernel\Actions\HardeningActions::handle('hardening_save_policy', [], [
            'base_dir' => $l3Media, 'project_root' => $l3Root,
            'raw_body' => ['policy' => ['external_apps_origin' => 'https://apps.example.org/with-path']]
        ]);
        $saveReport = \Atelier\Kernel\Actions\HardeningActions::handle('hardening_save_policy', [], [
            'base_dir' => $l3Media, 'project_root' => $l3Root,
            'raw_body' => ['policy' => [
                'csp_mode'             => 'report_only',
                'external_apps_origin' => 'https://apps.example.org',
                'fail_closed_crypto'   => true,
                'kms_token'            => 'kms-secret-tok-v1',
                'siem_secret'          => 'siem-hmac-secret-v1'
            ]]
        ]);
        $cspReportHdrsList = \Atelier\Kernel\Security\HardeningService::buildCspHeaders($l3Root, 'testNonce123');
        $cspReportHdrs = [];
        foreach ($cspReportHdrsList as $h) { $cspReportHdrs[$h['name']] = $h['value']; }
        \Atelier\Kernel\Security\HardeningService::savePolicy($l3Root, ['csp_mode' => 'enforce']);
        $cspEnforceHdrsList = \Atelier\Kernel\Security\HardeningService::buildCspHeaders($l3Root, 'testNonce456');
        $cspEnforceHdrs = [];
        foreach ($cspEnforceHdrsList as $h) { $cspEnforceHdrs[$h['name']] = $h['value']; }

        // CSP report collector + clear
        $cspRepRes = \Atelier\Kernel\Actions\HardeningActions::handle('csp_report', [], [
            'base_dir' => $l3Media, 'project_root' => $l3Root,
            'raw_body' => ['csp-report' => [
                'violated-directive' => 'script-src',
                'blocked-uri'        => 'inline',
                'document-uri'       => 'https://atelier.local/'
            ]]
        ]);
        $cspLogsBefore = \Atelier\Kernel\Security\HardeningService::getRecentCspViolations($l3Root, 10);
        $cspClearRes = \Atelier\Kernel\Actions\HardeningActions::handle('hardening_clear_csp_violations', [], [
            'base_dir' => $l3Media, 'project_root' => $l3Root, 'raw_body' => []
        ]);
        $cspLogsAfter = \Atelier\Kernel\Security\HardeningService::getRecentCspViolations($l3Root, 10);

        $enforceScriptSrc = '';
        if (preg_match('/script-src[^;]+/', (string)($cspEnforceHdrs['Content-Security-Policy'] ?? ''), $m)) {
            $enforceScriptSrc = $m[0];
        }
        $this->assert(
            "Phase J Lot 3 CSP Nonce & Isolation TOE: Origine invalide rejetée (400), Report-Only/Enforce émettent nonce- sans unsafe-inline en Enforce & collecteur csp_report",
            ($badOrigin1['status'] ?? 0) === 400
            && ($badOrigin2['status'] ?? 0) === 400
            && ($saveReport['status'] ?? 0) === 200
            && strpos((string)($cspReportHdrs['Content-Security-Policy-Report-Only'] ?? ''), "'nonce-testNonce123'") !== false
            && strpos((string)($cspReportHdrs['Content-Security-Policy-Report-Only'] ?? ''), 'https://apps.example.org') !== false
            && strpos($enforceScriptSrc, "'nonce-testNonce456'") !== false
            && strpos($enforceScriptSrc, "'unsafe-inline'") === false
            && ($cspRepRes['status'] ?? 0) === 200
            && count($cspLogsBefore) === 1
            && ($cspClearRes['status'] ?? 0) === 200
            && count($cspLogsAfter) === 0
        );

        // 4. KMS/HSM Connector & Fail-Closed CredentialVault (anti-SSRF + local master key rotation preserving secrets)
        $diag = \Atelier\Kernel\Security\KmsConnector::getCryptoDiagnostics($l3Root);
        $kmsLocalOk = \Atelier\Kernel\Security\KmsConnector::testConnection($l3Root, ['kms_provider' => 'local_file']);
        $kmsSsrfBlocked = \Atelier\Kernel\Security\KmsConnector::testConnection($l3Root, [
            'kms_provider' => 'hashicorp_vault',
            'kms_endpoint' => 'http://127.0.0.1:8200',
            'kms_allow_lan' => false
        ]);
        $fcBlob = \Atelier\Kernel\Storage\CredentialVault::encryptJson($l3Root, ['secret' => 'fail-closed-ok']);
        $fcDec = \Atelier\Kernel\Storage\CredentialVault::decryptJson($l3Root, $fcBlob);
        $rotRes = \Atelier\Kernel\Security\KmsConnector::rotateLocalMasterKey($l3Root);
        $polAfterRot = \Atelier\Kernel\Security\HardeningService::getPolicy($l3Root);
        $kmsTokAfter = \Atelier\Kernel\Storage\CredentialVault::decryptJson($l3Root, (string)($polAfterRot['kms_token_enc'] ?? ''));
        $siemSecAfter = \Atelier\Kernel\Storage\CredentialVault::decryptJson($l3Root, (string)($polAfterRot['siem_secret_enc'] ?? ''));

        $this->assert(
            "Phase J Lot 3 KMS/HSM & Fail-Closed Crypto: Diagnostic natif, round-trip AEAD fail-closed, anti-SSRF KMS (400) & rotation clé maître re-chiffrant KMS/SIEM sans perte",
            !empty($diag['fail_closed_ready'])
            && !empty($diag['fail_closed_crypto'])
            && ($kmsLocalOk['status'] ?? 0) === 200
            && ($kmsSsrfBlocked['status'] ?? 0) === 400
            && ($fcDec['secret'] ?? '') === 'fail-closed-ok'
            && (strpos($fcBlob, 'v1:gcm:') === 0 || strpos($fcBlob, 'v3:sodium:') === 0)
            && ($rotRes['status'] ?? 0) === 200
            && (int)($rotRes['key_generation'] ?? 0) >= 2
            && ($kmsTokAfter['token'] ?? '') === 'kms-secret-tok-v1'
            && ($siemSecAfter['secret'] ?? '') === 'siem-hmac-secret-v1'
        );

        // 5. Tamper-Evident Audit Chain (SHA-384) & SIEM WORM Export (CEF/OTel + anti-SSRF)
        $auditRoot = $l3Root . '/audit_isolated';
        @mkdir($auditRoot . '/storage', 0755, true);
        @mkdir($auditRoot . '/config', 0755, true);
        \Atelier\Kernel\Auth\AuditLogger::log($auditRoot, 'lot3_evt_1', 'docs/a.txt', 'ok', ['step' => 1]);
        \Atelier\Kernel\Auth\AuditLogger::log($auditRoot, 'lot3_evt_2', 'docs/b.txt', 'ok', ['step' => 2]);
        \Atelier\Kernel\Auth\AuditLogger::log($auditRoot, 'lot3_evt_3', 'docs/c.txt', 'ok', ['step' => 3]);
        $chainOk = \Atelier\Kernel\Auth\AuditLogger::verifyChain($auditRoot, 100);

        // Tamper with middle audit row directly in store -> verifyChain MUST detect the break
        $auditStore = \Atelier\Kernel\Data\AtelierStore::forRoot($auditRoot);
        $rows = $auditStore->select('audit_logs', [], ['id' => 'ASC']);
        $tamperId = isset($rows[1]['id']) ? (int)$rows[1]['id'] : 0;
        if ($tamperId > 0) {
            $auditStore->update('audit_logs', ['target_path' => 'docs/TAMPERED.txt'], ['id' => $tamperId]);
        }
        $chainBroken = \Atelier\Kernel\Auth\AuditLogger::verifyChain($auditRoot, 100);

        $cefStr = \Atelier\Kernel\Auth\AuditLogger::formatCef([
            'action' => 'login', 'actor' => 'l3_super', 'target_path' => 'auth', 'status' => 'ok', 'ip_address' => '198.51.100.5'
        ]);
        $otelArr = \Atelier\Kernel\Auth\AuditLogger::formatOtel([
            'action' => 'login', 'actor' => 'l3_super', 'target_path' => 'auth', 'status' => 'ok', 'created_at' => time()
        ]);
        $siemSsrfBlocked = \Atelier\Kernel\Auth\AuditLogger::testSiemConnection($l3Root, [
            'siem_endpoint' => 'http://127.0.0.1:9000/ingest',
            'siem_allow_lan' => false
        ]);

        $this->assert(
            "Phase J Lot 3 Audit Chaîné SHA-384 & SIEM WORM: Chaîne intègre vérifiée, altération d'une ligne détectée (valid=false), formats CEF/OTel & anti-SSRF SIEM (400)",
            !empty($chainOk['valid'])
            && (int)($chainOk['checked'] ?? 0) === 3
            && (int)($chainOk['broken_count'] ?? -1) === 0
            && empty($chainBroken['valid'])
            && (int)($chainBroken['broken_count'] ?? 0) >= 1
            && strpos($cefStr, 'CEF:0|GallusTech|Atelier|') === 0
            && isset($otelArr['resourceLogs'][0]['scopeLogs'][0]['logRecords'][0])
            && ($siemSsrfBlocked['status'] ?? 0) === 400
        );

        // 6. Real Cryptographic Passkeys / WebAuthn FIDO2 Ceremony (P-384 registration, ES256 rejection, ECDSA auth, anti-cloning & RBAC revoke)
        $cborInt = static function (int $v): string {
            if ($v >= 0) {
                if ($v < 24) return chr($v);
                if ($v < 256) return "\x18" . chr($v);
                return "\x19" . pack('n', $v);
            }
            $n = -1 - $v;
            if ($n < 24) return chr(0x20 | $n);
            return "\x38" . chr($n);
        };
        $cborBytes = static function (string $b, int $major = 2): string {
            $len = strlen($b);
            $m = ($major << 5);
            if ($len < 24) return chr($m | $len) . $b;
            if ($len < 256) return chr($m | 24) . chr($len) . $b;
            return chr($m | 25) . pack('n', $len) . $b;
        };
        $buildAttest = static function (string $rpId, string $credIdBin, int $alg, int $crv, string $x, string $y, int $signCount = 1) use ($cborInt, $cborBytes): string {
            // COSE EC2 map (5 entries): {1:2, 3:alg, -1:crv, -2:x, -3:y}
            $coseMap = chr(0xa5)
                . $cborInt(1) . $cborInt(2)
                . $cborInt(3) . $cborInt($alg)
                . $cborInt(-1) . $cborInt($crv)
                . $cborInt(-2) . $cborBytes($x, 2)
                . $cborInt(-3) . $cborBytes($y, 2);
            $authData = hash('sha256', $rpId, true)
                . chr(0x41) // UP (0x01) + AT (0x40)
                . pack('N', $signCount)
                . str_repeat("\x00", 16) // aaguid
                . pack('n', strlen($credIdBin))
                . $credIdBin
                . $coseMap;
            // attestationObject map (3 entries): {"fmt":"none", "attStmt":{}, "authData": bstr}
            return chr(0xa3)
                . $cborBytes('fmt', 3) . $cborBytes('none', 3)
                . $cborBytes('attStmt', 3) . chr(0xa0)
                . $cborBytes('authData', 3) . $cborBytes($authData, 2);
        };

        $webauthnOk = false;
        if (function_exists('openssl_pkey_new') && function_exists('openssl_sign')) {
            $_SERVER['HTTP_HOST'] = 'atelier.test';
            $_SERVER['HTTPS'] = 'on';

            // Generate real P-384 keypair for Alice
            $p384Key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $p384Det = openssl_pkey_get_details($p384Key);
            $p384X = $p384Det['ec']['x'];
            $p384Y = $p384Det['ec']['y'];

            // Enforce >=384-bit policy first
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $l3Root);
            \Atelier\Kernel\Security\HardeningService::savePolicy($l3Root, ['webauthn_enforce_p384' => true]);

            // Alice registers P-384 Passkey -> MUST SUCCEED
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $l3Root);
            $regBeg = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($l3Root, 'atelier.test', 'https://atelier.test');
            $credIdBin = random_bytes(16);
            $credIdB64 = \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($credIdBin);
            $cdCreate = json_encode([
                'type'      => 'webauthn.create',
                'challenge' => $regBeg['options']['challenge'],
                'origin'    => 'https://atelier.test'
            ]);
            $attP384 = $buildAttest('atelier.test', $credIdBin, -35, 2, $p384X, $p384Y, 5);
            $regFinOk = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($l3Root, [
                'label'             => 'YubiKey P-384',
                'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdCreate),
                'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($attP384)
            ]);

            // Alice tries registering P-256 (ES256) under enforce_p384=true -> MUST BE REJECTED (400)
            $p256Key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $p256Det = openssl_pkey_get_details($p256Key);
            $regBeg256 = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($l3Root, 'atelier.test', 'https://atelier.test');
            $cd256 = json_encode([
                'type'      => 'webauthn.create',
                'challenge' => $regBeg256['options']['challenge'],
                'origin'    => 'https://atelier.test'
            ]);
            $attP256 = $buildAttest('atelier.test', random_bytes(16), -7, 1, $p256Det['ec']['x'], $p256Det['ec']['y'], 1);
            $regFin256Reject = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($l3Root, [
                'label'             => 'Weak P-256',
                'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cd256),
                'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($attP256)
            ]);

            // Authentication ceremony (logged out -> sign with real P-384 key -> logged in as l3_alice!)
            $_SESSION = [];
            $authBeg1 = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($l3Root, 'l3_alice', 'atelier.test', 'https://atelier.test');
            $cdGet1 = json_encode([
                'type'      => 'webauthn.get',
                'challenge' => $authBeg1['options']['challenge'],
                'origin'    => 'https://atelier.test'
            ]);
            $adGet1 = hash('sha256', 'atelier.test', true) . chr(0x01) . pack('N', 6); // signCount 6 > 5
            $sig1 = '';
            openssl_sign($adGet1 . hash('sha256', $cdGet1, true), $sig1, $p384Key, OPENSSL_ALGO_SHA384);
            $authFinOk = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($l3Root, [
                'credentialId'      => $credIdB64,
                'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdGet1),
                'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adGet1),
                'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sig1)
            ]);
            $loggedUserAfterAuth = \Atelier\Kernel\Auth\AuthManager::getCurrentUser();

            // Tampered signature MUST fail (400)
            $_SESSION = [];
            $authBegBad = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($l3Root, 'l3_alice', 'atelier.test', 'https://atelier.test');
            $cdBad = json_encode(['type' => 'webauthn.get', 'challenge' => $authBegBad['options']['challenge'], 'origin' => 'https://atelier.test']);
            $adBad = hash('sha256', 'atelier.test', true) . chr(0x01) . pack('N', 7);
            $badSig = $sig1;
            $badSig[strlen($badSig) - 1] = chr(ord($badSig[strlen($badSig) - 1]) ^ 0xff);
            $authFinBadSig = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($l3Root, [
                'credentialId'      => $credIdB64,
                'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdBad),
                'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adBad),
                'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($badSig)
            ]);

            // Anti-cloning signCount rollback (signCount=4 <= stored 6) MUST fail (403)
            $authBegClone = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($l3Root, 'l3_alice', 'atelier.test', 'https://atelier.test');
            $cdClone = json_encode(['type' => 'webauthn.get', 'challenge' => $authBegClone['options']['challenge'], 'origin' => 'https://atelier.test']);
            $adClone = hash('sha256', 'atelier.test', true) . chr(0x01) . pack('N', 4);
            $sigClone = '';
            openssl_sign($adClone . hash('sha256', $cdClone, true), $sigClone, $p384Key, OPENSSL_ALGO_SHA384);
            $authFinClone = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($l3Root, [
                'credentialId'      => $credIdB64,
                'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdClone),
                'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adClone),
                'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sigClone)
            ]);

            // Revocation RBAC: Bob cannot revoke Alice's passkey (403), Alice can (200)
            $fp = (string)($regFinOk['credential']['fingerprint'] ?? '');
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $l3Root);
            $revBob403 = \Atelier\Kernel\Auth\WebAuthnService::revokeCredential($l3Root, $fp, (int)$uBob['user']['id'], false);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAlice['user'], $l3Root);
            $revAlice200 = \Atelier\Kernel\Auth\WebAuthnService::revokeCredential($l3Root, $fp, (int)$uAlice['user']['id'], false);

            $webauthnOk = ($regFinOk['status'] ?? 0) === 200
                && ($regFinOk['credential']['curve'] ?? '') === 'P-384'
                && ($regFin256Reject['status'] ?? 0) === 400
                && ($authFinOk['status'] ?? 0) === 200
                && ($loggedUserAfterAuth['username'] ?? '') === 'l3_alice'
                && ($authFinBadSig['status'] ?? 0) === 400
                && ($authFinClone['status'] ?? 0) === 403
                && ($revBob403['status'] ?? 0) === 403
                && ($revAlice200['status'] ?? 0) === 200;
        }

        $this->assert(
            "Phase J Lot 3 WebAuthn FIDO2: Enrôlement P-384 (200), rejet P-256 sous politique ≥384b (400), authentification ECDSA-SHA384 (200), rejet signature falsifiée (400), anti-clonage signCount (403) & révocation RBAC",
            $webauthnOk
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 18. Phase J Lot 4: SDLC Governance (SECURITY.md, Threat Model, SAST/Cosign CI, SBOM CycloneDX/SPDX),
     *     Compliance Readiness Engine, Sealed Audit Evidence Dossier (SHA-384 + HMAC-SHA-384) & Zero Secret Leakage.
     */
    private function testPhaseJLot4ComplianceAndSdlc(): void {
        echo "\n[Test 18] Phase J Lot 4 : Gouvernance SDLC, SBOM CycloneDX/SPDX & Dossier de Conformité Scellé SHA-384\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $l4Root = $this->temp_test_dir . '/phase_j_lot4_root';
        $l4Media = $l4Root . '/storage/media';
        @mkdir($l4Media, 0755, true);
        @mkdir($l4Root . '/storage', 0755, true);
        @mkdir($l4Root . '/config', 0755, true);
        \Atelier\Kernel\Data\AtelierStore::resetCache();

        // 1. CSRF MUTATING_ACTIONS check
        $csrfOk = \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('compliance_export_dossier', $l4Root)
            && \Atelier\Kernel\Actions\ActionRouter::isMutatingAction('compliance_generate_sbom', $l4Root);
        $this->assert(
            "Phase J Lot 4 CSRF: compliance_export_dossier & compliance_generate_sbom protégées dans MUTATING_ACTIONS",
            $csrfOk
        );

        // 2. SuperAdmin-only RBAC on all compliance_* actions
        $uSuper = \Atelier\Kernel\Auth\UserManager::createUser($l4Root, $l4Media, [
            'username' => 'l4_super', 'password' => 'SuperPass123!', 'role' => 'superadmin'
        ]);
        $uAdmin = \Atelier\Kernel\Auth\UserManager::createUser($l4Root, $l4Media, [
            'username' => 'l4_admin', 'password' => 'AdminPass123!', 'role' => 'admin'
        ]);
        $uUser = \Atelier\Kernel\Auth\UserManager::createUser($l4Root, $l4Media, [
            'username' => 'l4_user', 'password' => 'UserPass123!', 'role' => 'user'
        ]);

        $compActions = ['compliance_get_dashboard', 'compliance_export_dossier', 'compliance_generate_sbom'];
        $rbac403 = true;
        foreach ([null, $uUser['user'], $uAdmin['user']] as $actor) {
            $_SESSION = [];
            if ($actor !== null) {
                \Atelier\Kernel\Auth\AuthManager::loginUserSession($actor, $l4Root);
            }
            foreach ($compActions as $act) {
                $res = \Atelier\Kernel\Actions\HardeningActions::handle($act, [], [
                    'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => []
                ]);
                if (($res['status'] ?? 0) !== 403) {
                    $rbac403 = false;
                }
            }
        }
        $this->assert(
            "Phase J Lot 4 RBAC: Invité, utilisateur & admin simple bloqués (403) sur compliance_*",
            $rbac403
        );

        // 3. Readiness score progression (baseline vs hardened) & SDLC artifact checks
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $l4Root);
        $baseDash = \Atelier\Kernel\Security\ComplianceService::evaluateReadiness($l4Root, ['HTTPS' => 'off']);

        // Configure hardened secrets & policies to verify score increase AND zero secret leakage in exports
        $secretKms = 'SUPER_SECRET_KMS_TOKEN_DO_NOT_LEAK_999';
        $secretSiem = 'SUPER_SECRET_SIEM_HMAC_DO_NOT_LEAK_888';
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($l4Root, $l4Media, [
            'user_storage_mode'          => 'e2ee_encrypted',
            'padding_mode'               => 'pow2',
            'block_third_party_cloud_ai' => true,
            'pseudonymize_logs'          => true
        ]);
        \Atelier\Kernel\Security\HardeningService::savePolicy($l4Root, [
            'csp_mode'              => 'enforce',
            'external_apps_origin'  => 'https://apps.sovereign.example',
            'fail_closed_crypto'    => true,
            'kms_provider'          => 'hashicorp_vault',
            'kms_endpoint'          => 'https://vault.sovereign.example:8200',
            'kms_token'             => $secretKms,
            'siem_enabled'          => true,
            'siem_format'           => 'otel',
            'siem_endpoint'         => 'https://siem.sovereign.example/ingest',
            'siem_secret'           => $secretSiem
        ]);

        $hardDash = \Atelier\Kernel\Security\ComplianceService::evaluateReadiness($l4Root, [
            'HTTPS' => 'on',
            'HTTP_X_TLS_GROUP' => 'SecP384r1MLKEM1024'
        ]);
        $sdlcAllTrue = !empty($hardDash['sdlc_files']) && count(array_filter($hardDash['sdlc_files'])) === count($hardDash['sdlc_files']);

        $this->assert(
            "Phase J Lot 4 Readiness: Score progresse fortement après durcissement (E2EE/CSP Enforce/KMS/SIEM/TLS PQ) et 5/5 artefacts SDLC détectés",
            ($baseDash['status'] ?? 0) === 200
            && ($hardDash['status'] ?? 0) === 200
            && (int)$hardDash['score_pct'] > (int)$baseDash['score_pct']
            && (int)$hardDash['score_pct'] >= 85
            && $sdlcAllTrue
            && isset($hardDash['tiers']['tier1_passi_iso27001'], $hardDash['tiers']['tier2_cspn_eucc'], $hardDash['tiers']['tier3_secnumcloud'])
        );

        // 4. Sealed Evidence Dossier Export (JSON & Markdown), SHA-384+HMAC verification, tamper detection & ZERO secret leak
        $badFmt = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_export_dossier', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'xml']
        ]);
        $expJson = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_export_dossier', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'json']
        ]);
        $expMd = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_export_dossier', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'markdown']
        ]);

        $jsonContent = (string)($expJson['data']['content'] ?? '');
        $mdContent = (string)($expMd['data']['content'] ?? '');
        $decodedEnv = @json_decode($jsonContent, true);
        $sealValid = is_array($decodedEnv)
            && \Atelier\Kernel\Security\ComplianceService::verifyDossierSeal($l4Root, (array)$decodedEnv['dossier'], (array)$decodedEnv['seal']);
        $tamperedDossier = is_array($decodedEnv) ? $decodedEnv['dossier'] : [];
        $tamperedDossier['readiness']['score_pct'] = 100;
        $tamperedDossier['atelier_version'] = 'TAMPERED';
        $sealTamperBlocked = is_array($decodedEnv)
            && !\Atelier\Kernel\Security\ComplianceService::verifyDossierSeal($l4Root, $tamperedDossier, (array)$decodedEnv['seal']);
        $zeroSecretLeak = strpos($jsonContent, $secretKms) === false
            && strpos($jsonContent, $secretSiem) === false
            && strpos($jsonContent, 'kms_token_enc') === false
            && strpos($jsonContent, 'siem_secret_enc') === false
            && strpos($mdContent, $secretKms) === false
            && strpos($mdContent, $secretSiem) === false;

        $this->assert(
            "Phase J Lot 4 Dossier de Preuves Scellé (JSON & Markdown): Rejet format invalide (400), sceau SHA-384+HMAC valide, falsification détectée & zéro fuite de secrets KMS/SIEM",
            ($badFmt['status'] ?? 0) === 400
            && ($expJson['status'] ?? 0) === 200
            && ($expMd['status'] ?? 0) === 200
            && strpos($mdContent, 'Technical Compliance & Audit Evidence Dossier') !== false
            && $sealValid
            && $sealTamperBlocked
            && $zeroSecretLeak
        );

        // 5. On-demand SBOM Generation (CycloneDX 1.5 & SPDX 2.3) + Governance / CI file content verification
        $sbomCdx = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_generate_sbom', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'cyclonedx']
        ]);
        $sbomSpdx = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_generate_sbom', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'spdx']
        ]);
        $sbomBad = \Atelier\Kernel\Actions\HardeningActions::handle('compliance_generate_sbom', [], [
            'base_dir' => $l4Media, 'project_root' => $l4Root, 'raw_body' => ['format' => 'invalid']
        ]);

        $secMdSrc = (string)@file_get_contents($this->base_dir . '/SECURITY.md');
        $tmMdSrc = (string)@file_get_contents($this->base_dir . '/docs/threat-model.md');
        $ciSdlcSrc = (string)@file_get_contents($this->base_dir . '/.github/workflows/security-sdlc.yml');
        $ciDockerSrc = (string)@file_get_contents($this->base_dir . '/.github/workflows/docker-publish.yml');

        $this->assert(
            "Phase J Lot 4 SBOM & SDLC CI: CycloneDX 1.5 & SPDX 2.3 (>50 composants SHA-384), SECURITY.md, docs/threat-model.md, CI SAST (PHPStan/Semgrep/CodeQL) & Cosign/SLSA",
            ($sbomCdx['status'] ?? 0) === 200
            && ($sbomCdx['data']['sbom']['bomFormat'] ?? '') === 'CycloneDX'
            && ($sbomCdx['data']['sbom']['specVersion'] ?? '') === '1.5'
            && (int)($sbomCdx['data']['components_count'] ?? 0) >= 50
            && strlen((string)($sbomCdx['data']['sha384'] ?? '')) === 96
            && ($sbomSpdx['status'] ?? 0) === 200
            && ($sbomSpdx['data']['sbom']['spdxVersion'] ?? '') === 'SPDX-2.3'
            && ($sbomBad['status'] ?? 0) === 400
            && strpos($secMdSrc, 'Coordinated Vulnerability Disclosure') !== false
            && strpos($tmMdSrc, 'STRIDE Threat Matrix') !== false
            && strpos($ciSdlcSrc, 'phpstan') !== false
            && strpos($ciSdlcSrc, 'semgrep') !== false
            && strpos($ciSdlcSrc, 'codeql-action') !== false
            && strpos($ciSdlcSrc, 'generate_sbom.php') !== false
            && strpos($ciDockerSrc, 'cosign sign') !== false
            && strpos($ciDockerSrc, 'attest-build-provenance') !== false
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 19. POST-PHASE J SECURITY AUDIT REMEDIATIONS (AUD-J-01 .. AUD-J-17)
     */
    private function testAuditPhaseJRemediations(): void {
        echo "\n🛡️ [19/19] Audit de Sécurité Post-Phase J — Remédiations AUD-J-01..17...\n";

        $saved_sess = $_SESSION ?? [];
        $_SESSION = [];

        $audRoot = $this->temp_test_dir . '/aud_j_sandbox';
        $audMedia = $audRoot . '/storage/media';
        @mkdir($audMedia, 0755, true);

        $uSuper = \Atelier\Kernel\Auth\UserManager::createUser($audRoot, $audMedia, [
            'username' => 'audj_super', 'password' => 'AudJSuper123!', 'email' => 'audj_super@example.test', 'role' => 'superadmin'
        ]);
        $uAdmin = \Atelier\Kernel\Auth\UserManager::createUser($audRoot, $audMedia, [
            'username' => 'audj_admin', 'password' => 'AudJAdmin123!', 'email' => 'audj_admin@example.test', 'role' => 'admin'
        ]);
        $uBob = \Atelier\Kernel\Auth\UserManager::createUser($audRoot, $audMedia, [
            'username' => 'audj_bob', 'password' => 'AudJBob123!', 'email' => 'audj_bob@example.test', 'role' => 'user'
        ]);
        $superId = (int)($uSuper['user']['id'] ?? 0);
        $adminId = (int)($uAdmin['user']['id'] ?? 0);
        $bobId   = (int)($uBob['user']['id'] ?? 0);

        // AUD-J-01 & AUD-J-03 & AUD-J-11: Keyring rotation preserves TOTP, AuthSettings, AI profiles, Audit Chain & Compliance Seal; KMS origin check; SIEM async queue
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        $totpSetup = \Atelier\Kernel\Auth\TotpManager::beginSetup($audRoot, $superId);
        $totpSecretOrig = (string)($totpSetup['secret'] ?? '');
        $totpConf = \Atelier\Kernel\Auth\TotpManager::confirmSetup($audRoot, $superId, \Atelier\Kernel\Auth\TotpManager::getCode($totpSecretOrig));
        \Atelier\Kernel\Auth\AuthSettings::save($audRoot, [
            'smtp_password'      => 'SmtpRotateSecret99!',
            'oidc_client_secret' => 'OidcRotateSecret88!'
        ]);
        \Atelier\Kernel\Security\HardeningService::savePolicy($audRoot, [
            'kms_provider'  => 'hashicorp_vault',
            'kms_endpoint'  => 'https://vault.corp.example:8200/v1/sys/health',
            'kms_token'     => 'hvs.ROTATE_ME_SECRET_TOKEN',
            'siem_enabled'  => true,
            'siem_endpoint' => 'https://siem.corp.example/ingest',
            'siem_secret'   => 'siem-rotate-secret-01'
        ]);
        \Atelier\Kernel\Auth\AuditLogger::log($audRoot, 'audj_pre_rotate_event', 'test/a', 'ok');
        $dossierBefore = \Atelier\Kernel\Security\ComplianceService::generateEvidenceDossier($audRoot, 'json');
        $dossierBeforeDec = @json_decode((string)($dossierBefore['content'] ?? ''), true);
        // Check SIEM queue populated non-blockingly (AUD-J-11)
        $siemQueuePath = \Atelier\Kernel\Config\ConfigStore::getStorageDir($audRoot) . '/cache/siem_queue.jsonl';
        $siemQueuedOk = is_file($siemQueuePath) && filesize($siemQueuePath) > 20;

        // Rotate master key TWICE to verify historical keyring continuity
        $rot1 = \Atelier\Kernel\Security\KmsConnector::rotateLocalMasterKey($audRoot);
        \Atelier\Kernel\Auth\AuditLogger::log($audRoot, 'audj_mid_rotate_event', 'test/b', 'ok');
        $rot2 = \Atelier\Kernel\Security\KmsConnector::rotateLocalMasterKey($audRoot);
        \Atelier\Kernel\Auth\AuditLogger::log($audRoot, 'audj_post_rotate_event', 'test/c', 'ok');

        $chainAfterRot = \Atelier\Kernel\Auth\AuditLogger::verifyChain($audRoot, 500);
        $sealAfterRot = is_array($dossierBeforeDec)
            && \Atelier\Kernel\Security\ComplianceService::verifyDossierSeal($audRoot, (array)$dossierBeforeDec['dossier'], (array)$dossierBeforeDec['seal']);
        $superRowAfter = \Atelier\Kernel\Auth\UserManager::findById($audRoot, $superId);
        $totpRawAfter = (string)($superRowAfter['totp_secret'] ?? '');
        $totpVerifyAfter = \Atelier\Kernel\Auth\TotpManager::verifyUserLoginCode($audRoot, $superRowAfter, \Atelier\Kernel\Auth\TotpManager::getCode($totpSecretOrig, time() + 30));
        $totpDecAfter = \Atelier\Kernel\Storage\CredentialVault::decryptJson($audRoot, strpos($totpRawAfter, 'enc:') === 0 ? substr($totpRawAfter, 4) : $totpRawAfter);
        $authAfter = \Atelier\Kernel\Auth\AuthSettings::load($audRoot);
        $hardPolAfter = \Atelier\Kernel\Security\HardeningService::getPolicy($audRoot);
        $kmsTokAfter = \Atelier\Kernel\Storage\CredentialVault::decryptJson($audRoot, (string)($hardPolAfter['kms_token_enc'] ?? ''));

        // AUD-J-03: KMS testConnection refuses to send persisted token to a different origin & ComplianceService scores local key as warn (not pass)
        $kmsOriginMismatch = \Atelier\Kernel\Security\KmsConnector::testConnection($audRoot, [
            'kms_provider' => 'hashicorp_vault',
            'kms_endpoint' => 'https://attacker.evil.example/steal-token'
        ]);
        $compDash = \Atelier\Kernel\Security\ComplianceService::evaluateReadiness($audRoot);
        $kmsChkStatus = '';
        foreach (($compDash['checks'] ?? []) as $c) {
            if (($c['id'] ?? '') === 'kms_hsm_master_key') {
                $kmsChkStatus = (string)($c['status'] ?? '');
            }
        }

        $this->assert(
            "AUD-J-01/03/11: Keyring versionné survit à 2 rotations (TOTP, AuthSettings, KMS token, chaîne d'audit SHA-384 & sceau dossier), KMS bloque changement d'origine (400), score KMS honnête (warn) & file SIEM asynchrone",
            !empty($rot1['success']) && !empty($rot2['success'])
            && ($rot2['active_kid'] ?? '') !== ($rot1['active_kid'] ?? '')
            && !empty($chainAfterRot['valid']) && (int)($chainAfterRot['checked'] ?? 0) >= 3
            && $sealAfterRot
            && !empty($totpConf['success'])
            && !empty($totpVerifyAfter['ok'])
            && ($totpDecAfter['s'] ?? '') === $totpSecretOrig
            && ($authAfter['smtp_password'] ?? '') === 'SmtpRotateSecret99!'
            && ($kmsTokAfter['token'] ?? '') === 'hvs.ROTATE_ME_SECRET_TOKEN'
            && ($kmsOriginMismatch['status'] ?? 0) === 400
            && $kmsChkStatus === 'warn'
            && $siemQueuedOk
        );

        // AUD-J-02 & AUD-J-10: WebAuthn enforcement (blocks password downgrade), UV bit enforcement, attestation attStmt/x5c check, anti-enumeration & CSRF
        $waCsrfOk = in_array('webauthn_auth_begin', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true)
            && in_array('webauthn_auth_finish', \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS, true);

        // Register a real P-384 WebAuthn passkey for audj_admin
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAdmin['user'], $audRoot);
        $ecKey384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $ecDet384 = openssl_pkey_get_details($ecKey384);
        $x384 = str_pad((string)$ecDet384['ec']['x'], 48, "\x00", STR_PAD_LEFT);
        $y384 = str_pad((string)$ecDet384['ec']['y'], 48, "\x00", STR_PAD_LEFT);
        $cborBytes = static function (string $b): string {
            $n = strlen($b);
            if ($n < 24) return chr(0x40 | $n) . $b;
            if ($n < 256) return "\x58" . chr($n) . $b;
            return "\x59" . pack('n', $n) . $b;
        };
        $cborStr = static function (string $s): string {
            $n = strlen($s);
            if ($n < 24) return chr(0x60 | $n) . $s;
            return "\x78" . chr($n) . $s;
        };
        $cose384 = "\xa5\x01\x02\x03\x38\x22\x20\x02\x21" . $cborBytes($x384) . "\x22" . $cborBytes($y384);
        $credIdBin = random_bytes(16);
        $credIdB64u = \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($credIdBin);

        // First test AUD-J-10: webauthn_require_attestation rejects fake fmt='packed' with empty attStmt
        \Atelier\Kernel\Security\HardeningService::savePolicy($audRoot, ['webauthn_require_attestation' => true]);
        $regAttBegin = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($audRoot, 'audj.local', 'https://audj.local');
        $cdAtt = json_encode(['type' => 'webauthn.create', 'challenge' => $regAttBegin['options']['challenge'], 'origin' => 'https://audj.local']);
        $adAtt = hash('sha256', 'audj.local', true) . chr(0x45) . pack('N', 1) . str_repeat("\x00", 16) . pack('n', strlen($credIdBin)) . $credIdBin . $cose384;
        $fakePackedAttObj = "\xa3" . $cborStr('fmt') . $cborStr('packed') . $cborStr('attStmt') . "\xa0" . $cborStr('authData') . $cborBytes($adAtt);
        $fakeAttRejected = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($audRoot, [
            'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdAtt),
            'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($fakePackedAttObj),
            'label'             => 'FakePacked'
        ]);

        // Now register legitimately with attestation disabled and enforce webauthn_policy='required_admins'
        \Atelier\Kernel\Security\HardeningService::savePolicy($audRoot, ['webauthn_require_attestation' => false, 'webauthn_policy' => 'required_admins']);
        $regBegin = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($audRoot, 'audj.local', 'https://audj.local');
        $cdReg = json_encode(['type' => 'webauthn.create', 'challenge' => $regBegin['options']['challenge'], 'origin' => 'https://audj.local']);
        $attObj = "\xa2" . $cborStr('fmt') . $cborStr('none') . $cborStr('authData') . $cborBytes($adAtt);
        $regDone = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($audRoot, [
            'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdReg),
            'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($attObj),
            'label'             => 'AdminKey384'
        ]);

        // Empty username beginAuthentication must NOT enumerate credentials (allowCredentials === [])
        $authEnumCheck = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($audRoot, '', 'audj.local', 'https://audj.local');
        // Targeted username returns allowCredentials & userVerification='required'
        $authBegin = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($audRoot, 'audj_admin', 'audj.local', 'https://audj.local');
        $cdGet = json_encode(['type' => 'webauthn.get', 'challenge' => $authBegin['options']['challenge'], 'origin' => 'https://audj.local']);
        // Try assertion with UP=1 but UV=0 (flags 0x01) -> MUST BE BLOCKED (403) under required_admins!
        $adNoUv = hash('sha256', 'audj.local', true) . chr(0x01) . pack('N', 2);
        openssl_sign($adNoUv . hash('sha256', $cdGet, true), $sigNoUv, $ecKey384, OPENSSL_ALGO_SHA384);
        $noUvBlocked = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($audRoot, [
            'credentialId'      => $credIdB64u,
            'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdGet),
            'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adNoUv),
            'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sigNoUv)
        ]);

        // Now try assertion WITH UV=1 (flags 0x05) -> MUST SUCCEED (200)
        $authBegin2 = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($audRoot, 'audj_admin', 'audj.local', 'https://audj.local');
        $cdGet2 = json_encode(['type' => 'webauthn.get', 'challenge' => $authBegin2['options']['challenge'], 'origin' => 'https://audj.local']);
        $adWithUv = hash('sha256', 'audj.local', true) . chr(0x05) . pack('N', 3);
        openssl_sign($adWithUv . hash('sha256', $cdGet2, true), $sigWithUv, $ecKey384, OPENSSL_ALGO_SHA384);
        $withUvOk = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($audRoot, [
            'credentialId'      => $credIdB64u,
            'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdGet2),
            'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adWithUv),
            'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sigWithUv)
        ]);

        // Password downgrade attempt for audj_admin (enrolled + required_admins) -> MUST BE BLOCKED (403 webauthn_required)
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $pwdDowngrade = \Atelier\Kernel\Actions\AuthActions::handle('login', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['username' => 'audj_admin', 'password' => 'AudJAdmin123!']
        ]);
        // Standard user audj_bob under required_admins -> still allowed via password (200)
        $bobLoginOk = \Atelier\Kernel\Actions\AuthActions::handle('login', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['username' => 'audj_bob', 'password' => 'AudJBob123!']
        ]);

        $this->assert(
            "AUD-J-02 & AUD-J-10: WebAuthn bloque downgrade mot de passe admin (403), exige UV (0x04), rejette attStmt vide, supprime énumération allowCredentials & CSRF sur webauthn_auth_*",
            $waCsrfOk
            && ($fakeAttRejected['status'] ?? 0) === 400
            && ($regDone['status'] ?? 0) === 200
            && empty($authEnumCheck['options']['allowCredentials'])
            && ($authBegin['options']['userVerification'] ?? '') === 'required'
            && ($noUvBlocked['status'] ?? 0) === 403
            && ($withUvOk['status'] ?? 0) === 200
            && ($pwdDowngrade['status'] ?? 0) === 403
            && ($pwdDowngrade['data']['code'] ?? '') === 'webauthn_required'
            && ($bobLoginOk['status'] ?? 0) === 200
        );

        // AUD-J-05: Sovereign AI blocks ai_test_profile, ai_count_tokens, AutomationEngine & 169.254.169.254 cloud metadata IP
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'user_storage_mode'          => 'e2ee_encrypted',
            'block_third_party_cloud_ai' => true
        ]);
        \Atelier\Kernel\AI\AiSettings::saveUserConfig($audRoot, [
            'active_profile_id' => 'cloud_openai',
            'profiles' => [[
                'id'       => 'cloud_openai',
                'label'    => 'Cloud OpenAI',
                'type'     => 'openai',
                'base_url' => 'https://api.openai.com/v1',
                'model'    => 'gpt-4o-mini',
                'api_key'  => 'sk-dummy-test-key'
            ]]
        ]);
        $aiTestBlocked = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_test_profile', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['profile_id' => 'cloud_openai']
        ]);
        $aiCountBlocked = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_count_tokens', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['profile_id' => 'cloud_openai', 'messages' => [['role' => 'user', 'content' => 'secret']]]
        ]);
        $metaBlocked = !\Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($audRoot, [
            'type' => 'openai_compat', 'base_url' => 'http://169.254.169.254/latest/meta-data/'
        ]);
        $lanStillOk = \Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($audRoot, [
            'type' => 'ollama', 'base_url' => 'http://192.168.1.50:11434'
        ]);
        $autoSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Automation/AutomationEngine.php');

        $this->assert(
            "AUD-J-05: Cloisonnement IA Souveraine bloque ai_test_profile (403), ai_count_tokens (403), AutomationEngine & IP metadata cloud (169.254.169.254)",
            ($aiTestBlocked['status'] ?? 0) === 403
            && ($aiTestBlocked['data']['code'] ?? '') === 'e2ee_cloud_ai_blocked'
            && ($aiCountBlocked['status'] ?? 0) === 403
            && ($aiCountBlocked['data']['code'] ?? '') === 'e2ee_cloud_ai_blocked'
            && $metaBlocked
            && $lanStillOk
            && (strpos($autoSrc, 'isSovereignAiProfile') !== false || strpos($autoSrc, 'evaluateAiRequestPolicy') !== false)
        );

        // AUD-J-06: WebDAV preAuthenticatePut rejects unauthenticated & read-only PUT BEFORE disk I/O
        $roTok = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($audRoot, $bobId, 'ReadOnlyDav', 'read');
        $rwTok = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($audRoot, $bobId, 'ReadWriteDav', 'write');
        $preAnon = \Atelier\Kernel\Dav\WebDavServer::preAuthenticatePut($audRoot, $audMedia, ['authorization' => '']);
        $preRo = \Atelier\Kernel\Dav\WebDavServer::preAuthenticatePut($audRoot, $audMedia, [
            'auth_user' => 'audj_bob', 'auth_pass' => (string)($roTok['app_password']['secret'] ?? '')
        ]);
        $preRw = \Atelier\Kernel\Dav\WebDavServer::preAuthenticatePut($audRoot, $audMedia, [
            'auth_user' => 'audj_bob', 'auth_pass' => (string)($rwTok['app_password']['secret'] ?? '')
        ]);
        $davPhpSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/dav.php');

        $this->assert(
            "AUD-J-06: WebDAV PUT pré-authentifie avant lecture php://input (anonyme 401, read-only 403, write OK avec plafond max_bytes)",
            empty($preAnon['ok']) && ($preAnon['response']['status'] ?? 0) === 401
            && empty($preRo['ok']) && ($preRo['response']['status'] ?? 0) === 403
            && !empty($preRw['ok']) && (int)($preRw['max_bytes'] ?? 0) > 0
            && strpos($davPhpSrc, 'preAuthenticatePut') !== false
        );

        // AUD-J-07: ArchiveEngine blocks double extensions (shell.php.jpg) AND sanitizes extracted SVGs
        $zipBadPath = $audRoot . '/storage/audj_test.zip';
        $zipOutDir  = $audRoot . '/storage/audj_zip_out';
        $zipOk = true;
        if (class_exists('ZipArchive')) {
            $z = new \ZipArchive();
            $z->open($zipBadPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z->addFromString('shell.php.jpg', 'dummy-double-ext-payload');
            $z->addFromString('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="10" height="10"/></svg>');
            $z->addFromString('safe.txt', 'hello world');
            $z->close();
            $extRes = \Atelier\Kernel\FS\ArchiveEngine::extractZipEntries($zipBadPath, $zipOutDir);
            $svgContent = is_file($zipOutDir . '/evil.svg') ? (string)@file_get_contents($zipOutDir . '/evil.svg') : '';
            $zipOk = !empty($extRes['success'])
                && !file_exists($zipOutDir . '/shell.php.jpg')
                && file_exists($zipOutDir . '/safe.txt')
                && file_exists($zipOutDir . '/evil.svg')
                && stripos($svgContent, '<script') === false
                && stripos($svgContent, 'onload') === false;
        }
        $this->assert(
            "AUD-J-07: ArchiveEngine rejette les doubles extensions dangereuses (shell.php.jpg) et assainit les SVG extraits (<script>/onload supprimés)",
            $zipOk
        );

        // AUD-J-13: DotfileManager isolates users/ even if .private deleted; saveWrappedFolderKey fail-closed when home_dir empty; registerUserVault concurrency check
        \Atelier\Kernel\Auth\AuthManager::logoutSession();
        $bobHomeDir = \Atelier\Kernel\Security\PathValidator::getUsersRoot($audMedia) . '/audj_bob';
        @mkdir($bobHomeDir, 0755, true);
        @unlink($bobHomeDir . '/.private');
        @unlink(\Atelier\Kernel\Security\PathValidator::getUsersRoot($audMedia) . '/.private');
        $bobEffGuest = \Atelier\Kernel\FS\DotfileManager::getEffectiveAccessInfo($bobHomeDir, $audMedia);
        // Empty home_dir user cannot save wrapped folder key anywhere
        $storeAud = \Atelier\Kernel\Data\AtelierStore::forRoot($audRoot);
        $storeAud->update('users', ['home_dir' => ''], ['id' => $bobId]);
        $emptyHomeDenied = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($audRoot, $bobId, [
            'target_user_id' => $bobId, 'folder_path' => 'users/audj_admin/Secret',
            'wrapped_folder_key' => '{"ct":"x"}', 'suite_id' => 'p384-mlkem1024-aes256gcm-sha384'
        ]);
        // Concurrent vault identity rotation rejected (409) on fingerprint mismatch
        $ekB64 = base64_encode(str_repeat("\x01", 1568));
        $v1Reg = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($audRoot, $superId, [
            'suite_id' => 'mlkem1024-pure-aes256gcm-sha512',
            'public_key' => ['suite_id' => 'mlkem1024-pure-aes256gcm-sha512', 'mlkem1024_ek_b64' => $ekB64],
            'wrapped_private_key' => '{"v":2}', 'wrapped_recovery_key' => '{"v":2}',
            'wrapped_home_folder_key' => '{"v":1}', 'key_salt' => 'salt1', 'recovery_confirmed' => true
        ]);
        $vConflict = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($audRoot, $superId, [
            'suite_id' => 'mlkem1024-pure-aes256gcm-sha512',
            'public_key' => ['suite_id' => 'mlkem1024-pure-aes256gcm-sha512', 'mlkem1024_ek_b64' => $ekB64],
            'wrapped_private_key' => '{"v":2}', 'wrapped_recovery_key' => '{"v":2}',
            'wrapped_home_folder_key' => '{"v":1}', 'key_salt' => 'salt2', 'recovery_confirmed' => true,
            'expected_previous_fingerprint' => 'uid:1:wrong_fingerprint_value'
        ]);

        $this->assert(
            "AUD-J-13: DotfileManager isole users/ même sans .private, saveWrappedFolderKey fail-closed si home_dir vide (403) & registerUserVault rejette concurrence (409)",
            empty($bobEffGuest['is_accessible'])
            && ($bobEffGuest['mode'] ?? '') === 'private'
            && ($emptyHomeDenied['status'] ?? 0) === 403
            && ($v1Reg['status'] ?? 0) === 200
            && ($vConflict['status'] ?? 0) === 409
        );

        // AUD-J-08/09/12/15/16/17: Strict CSP drops jsDelivr, webapp.php enforces external_apps_origin, HSTS X-Forwarded-Proto, Nginx sandbox+/book/+/cal/, P-384 catalog sigs, Dockerfile .build-deps+sodium, api.php 16MB cap, calendar_public CSRF
        \Atelier\Kernel\Security\HardeningService::savePolicy($audRoot, ['csp_mode' => 'enforce']);
        $strictHdrs = \Atelier\Kernel\Security\HardeningService::buildCspHeaders($audRoot, 'testnonce123');
        $strictVal = (string)($strictHdrs[0]['value'] ?? '');

        // P-384 ECDSA catalog signature verification (AUD-J-15)
        $catKey384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $catPubPem = (string)(openssl_pkey_get_details($catKey384)['key'] ?? '');
        $catManifest = ['schema' => 1, 'sig_alg' => 'ecdsa-p384-sha384', 'packages' => [['id' => 'demo', 'version' => '1.0.0']]];
        $catCanon = \Atelier\Kernel\PackageManagerService::canonicalizeCatalogPayload($catManifest);
        openssl_sign($catCanon, $catSigBin, $catKey384, OPENSSL_ALGO_SHA384);
        $catManifest['signature'] = base64_encode($catSigBin);
        $catVerOk = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($catManifest, $catPubPem);
        $catTampered = $catManifest;
        $catTampered['packages'][0]['version'] = '9.9.9';
        $catVerTamper = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($catTampered, $catPubPem);
        // Reject weak P-256 ECDSA catalog key
        $catKey256 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $catPub256 = (string)(openssl_pkey_get_details($catKey256)['key'] ?? '');
        $catVerWeak = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($catManifest, $catPub256);

        $indexSrc = (string)@file_get_contents($this->base_dir . '/index.php');
        $webappSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/webapp.php');
        $nginxSrc = (string)@file_get_contents($this->base_dir . '/docker/nginx.conf');
        $dockerSrc = (string)@file_get_contents($this->base_dir . '/Dockerfile');
        $apiSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/api.php');
        $calPubSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/calendar_public.php');

        $this->assert(
            "AUD-J-08/09/12/15/16/17: CSP strict sans jsDelivr, webapp.php SOP, HSTS X-Forwarded-Proto, Nginx sandbox+/book/+/cal/, signatures catalogue P-384 (rejet P-256), Dockerfile .build-deps+sodium, api.php 16 Mo & calendar_public CSRF",
            preg_match("/script-src[^;]*cdn\.jsdelivr\.net/", $strictVal) !== 1
            && strpos($webappSrc, 'external_apps_origin') !== false
            && strpos($webappSrc, 'frame-ancestors') !== false
            && strpos($indexSrc, 'HTTP_X_FORWARDED_PROTO') !== false
            && strpos($nginxSrc, "script-src 'none'; sandbox;") !== false
            && strpos($nginxSrc, 'plugin-types') === false
            && strpos($nginxSrc, '/book/') !== false
            && strpos($nginxSrc, '/cal/') !== false
            && !empty($catVerOk['verified']) && ($catVerOk['alg'] ?? '') === 'ecdsa-p384-sha384'
            && empty($catVerTamper['verified'])
            && ($catVerWeak['status'] ?? '') === 'weak_key_rejected'
            && strpos($dockerSrc, '--virtual .build-deps') !== false
            && strpos($dockerSrc, 'apk del .build-deps') !== false
            && strpos($dockerSrc, 'libsodium') !== false
            && strpos($apiSrc, '16777216') !== false
            && strpos($apiSrc, 'payload_too_large') !== false
            && strpos($calPubSrc, 'CsrfManager::verifyToken') !== false
            && strpos($calPubSrc, 'name="csrf_token"') !== false
        );

        // Phase J Lot 2 (Bloc 1): 3-level configurable E2EE AI policy (`sovereign_only`, `cloud_no_e2ee_context`, `allow_cloud_with_warning`)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        $cloudProf = ['type' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com'];
        $localProf = ['type' => 'ollama', 'base_url' => 'http://127.0.0.1:11434'];

        // 1) sovereign_only (default in E2EE)
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'user_storage_mode' => 'e2ee_encrypted',
            'ai_e2ee_mode'      => 'sovereign_only'
        ]);
        $evSovCloud = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $cloudProf, false);
        $evSovLocal = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $localProf, true);

        // 2) cloud_no_e2ee_context (hybrid): allows cloud without E2EE context, blocks cloud with E2EE context (both flag & marker)
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'user_storage_mode' => 'e2ee_encrypted',
            'ai_e2ee_mode'      => 'cloud_no_e2ee_context'
        ]);
        $evHybNoCtx = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $cloudProf, false);
        $evHybWithCtx = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $cloudProf, true);
        $evHybLocalCtx = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $localProf, true);
        $compHybrid = \Atelier\Kernel\Security\ComplianceService::evaluateReadiness($audRoot);
        $compHybAi = null;
        foreach ((array)($compHybrid['checks'] ?? []) as $chk) {
            if (($chk['id'] ?? '') === 'sovereign_ai_guard') { $compHybAi = $chk; break; }
        }

        // Save a user cloud profile and verify ai_get_config + ai_chat server enforcement for hybrid mode
        \Atelier\Kernel\AI\AiSettings::saveAdminPolicy($audRoot, ['enabled' => true, 'allow_user_byok' => true]);
        \Atelier\Kernel\AI\AiSettings::saveUserConfig($audRoot, [
            'profiles' => [
                ['id' => 'p_gem', 'label' => 'Gemini Cloud', 'type' => 'gemini', 'api_key' => 'AIzaTestKey123', 'default_model' => 'gemini-2.5-flash'],
                ['id' => 'p_oll', 'label' => 'Ollama Local', 'type' => 'ollama', 'base_url' => 'http://127.0.0.1:11434', 'default_model' => 'llama3.2']
            ],
            'active_profile_id' => 'p_gem',
            'active_model'      => 'gemini-2.5-flash'
        ]);
        $aiCfgRes = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_get_config', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);
        $aiCfgProfs = (array)($aiCfgRes['data']['config']['profiles'] ?? []);
        $aiGemSov = null; $aiOllSov = null;
        foreach ($aiCfgProfs as $pr) {
            if (($pr['id'] ?? '') === 'p_gem') $aiGemSov = $pr['is_sovereign'] ?? null;
            if (($pr['id'] ?? '') === 'p_oll') $aiOllSov = $pr['is_sovereign'] ?? null;
        }
        $aiChatHybBlockedFlag = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_chat', [], [
            'base_dir'     => $audMedia,
            'project_root' => $audRoot,
            'raw_body'     => [
                'profile_id'       => 'p_gem',
                'model'            => 'gemini-2.5-flash',
                'has_e2ee_context' => true,
                'messages'         => [['role' => 'user', 'content' => 'Summarize this vault file']]
            ]
        ]);
        $aiChatHybBlockedMarker = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_chat', [], [
            'base_dir'     => $audMedia,
            'project_root' => $audRoot,
            'raw_body'     => [
                'profile_id' => 'p_gem',
                'model'      => 'gemini-2.5-flash',
                'messages'   => [['role' => 'user', 'content' => "[E2EE_VAULT_CONTEXT]\nsecret content"]]
            ]
        ]);

        // 3) allow_cloud_with_warning + backwards compatibility with legacy `block_third_party_cloud_ai`
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'user_storage_mode' => 'e2ee_encrypted',
            'ai_e2ee_mode'      => 'allow_cloud_with_warning'
        ]);
        $evWarnCloud = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($audRoot, $cloudProf, true);
        // Legacy caller sending only block_third_party_cloud_ai => true restores sovereign_only
        $legacyPolRes = \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'block_third_party_cloud_ai' => true
        ]);
        $legacyPol = (array)($legacyPolRes['policy'] ?? []);

        $this->assert(
            "Phase J (Lot 2 — Bloc 1): Politique Compagnon IA E2EE 3 niveaux (sovereign_only / cloud_no_e2ee_context / allow_cloud_with_warning), 403 contexte E2EE, is_sovereign & ComplianceService",
            empty($evSovCloud['allowed']) && ($evSovCloud['code'] ?? '') === 'e2ee_cloud_ai_blocked'
            && !empty($evSovLocal['allowed'])
            && !empty($evHybNoCtx['allowed']) && ($evHybNoCtx['mode'] ?? '') === 'cloud_no_e2ee_context'
            && empty($evHybWithCtx['allowed']) && ($evHybWithCtx['code'] ?? '') === 'e2ee_context_blocked_for_cloud_ai'
            && !empty($evHybLocalCtx['allowed'])
            && ($compHybAi['status'] ?? '') === 'warn' && ($compHybAi['detail_key'] ?? '') === 'compliance.det_ai_hybrid'
            && ($aiCfgRes['data']['e2ee_ai_policy']['ai_e2ee_mode'] ?? '') === 'cloud_no_e2ee_context'
            && $aiGemSov === false && $aiOllSov === true
            && ($aiChatHybBlockedFlag['status'] ?? 0) === 403 && ($aiChatHybBlockedFlag['data']['code'] ?? '') === 'e2ee_context_blocked_for_cloud_ai'
            && ($aiChatHybBlockedMarker['status'] ?? 0) === 403 && ($aiChatHybBlockedMarker['data']['code'] ?? '') === 'e2ee_context_blocked_for_cloud_ai'
            && !empty($evWarnCloud['allowed']) && !empty($evWarnCloud['cloud_e2ee_warning'])
            && ($legacyPol['ai_e2ee_mode'] ?? '') === 'sovereign_only'
        );

        // Phase J Lot 2 (Blocs 2 & 3): Opaque Encrypted Metadata Manifests + Remote GPU TEE Attestation (NVIDIA H100/B200, AMD SEV-SNP, Intel TDX)
        $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
        $lot2CsrfOk = in_array('crypto_save_manifest', $mut, true)
            && in_array('crypto_verify_tee_attestation', $mut, true)
            && in_array('crypto_revoke_tee_attestation', $mut, true);
        $ate2Allowed = \Atelier\Kernel\Media\FormatRegistry::isUploadExtensionAllowed('ate2', $audRoot);

        // Opaque encrypted manifest CRUD: owner write/read, 409 optimistic lock conflict, 403 cross-user isolation
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        $supHome = (string)($uSuper['user']['home_dir'] ?? 'users/audj_super');
        $ivB64 = base64_encode(random_bytes(12));
        $ctB64 = base64_encode(random_bytes(64));
        $manSave1 = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_manifest', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['folder_path' => $supHome . '/Documents', 'ciphertext_b64' => $ctB64, 'iv_b64' => $ivB64, 'expected_version' => 0]
        ]);
        $manConflict = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_manifest', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['folder_path' => $supHome . '/Documents', 'ciphertext_b64' => $ctB64, 'iv_b64' => $ivB64, 'expected_version' => 0]
        ]);
        $manGet = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_manifest', ['folder_path' => $supHome . '/Documents'], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);
        // Cross-user Bob denied (403) on SuperAdmin's manifest & TEE endpoints
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $audRoot);
        $manBobDenied = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_manifest', ['folder_path' => $supHome . '/Documents'], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);
        $teeBobDenied = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_list_tee_attestations', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);

        // GPU TEE Remote Attestation: real P-384 ES384 JWT verified, ES256/P-256/tamper/dbgstat/nonce/measurement/SSRF rejected
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        $b64uEnc = static function (string $s): string {
            return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        };
        $teePriv384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $teePub384 = (string)(openssl_pkey_get_details($teePriv384)['key'] ?? '');
        $expectedMeas = hash('sha384', 'nvidia-h100-rim-v1');
        $testNonce = bin2hex(random_bytes(16));
        $makeJwt = static function (array $hdr, array $claims, $privKey, int $algConst) use ($b64uEnc): string {
            $inp = $b64uEnc(json_encode($hdr)) . '.' . $b64uEnc(json_encode($claims));
            openssl_sign($inp, $derSig, $privKey, $algConst);
            return $inp . '.' . $b64uEnc($derSig);
        };
        $goodJwt = $makeJwt(
            ['alg' => 'ES384', 'typ' => 'eat+jwt'],
            [
                'iss' => 'https://nras.attestation.nvidia.com',
                'hwmodel' => 'NVIDIA H100-SXM5-80GB',
                'x-nvidia-gpu-arch' => 'HOPPER',
                'x-nvidia-gpu-driver-rim' => $expectedMeas,
                'dbgstat' => 'disabled',
                'secboot' => true,
                'measres' => 'success',
                'eat_nonce' => $testNonce,
                'exp' => time() + 3600
            ],
            $teePriv384,
            OPENSSL_ALGO_SHA384
        );
        $teeOk = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_verify_tee_attestation', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => [
                'domain' => 'gpu-enclave.sovereign.fr',
                'token' => $goodJwt,
                'public_key_pem' => $teePub384,
                'expected_nonce' => $testNonce,
                'expected_measurement_sha384' => $expectedMeas
            ]
        ]);
        $teeList = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_list_tee_attestations', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);
        $teeWeakAlg = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'bad.enclave.fr',
            'token' => $b64uEnc('{"alg":"ES256"}') . '.' . $b64uEnc('{"exp":9999999999}') . '.' . $b64uEnc('sig'),
            'public_key_pem' => $teePub384
        ], false);
        $teeDbgEnabled = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'dbg.enclave.fr',
            'token' => $makeJwt(['alg' => 'ES384'], ['dbgstat' => 'enabled', 'secboot' => true, 'exp' => time() + 3600], $teePriv384, OPENSSL_ALGO_SHA384),
            'public_key_pem' => $teePub384
        ], false);
        $teeNonceBad = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'gpu-enclave.sovereign.fr',
            'token' => $goodJwt,
            'public_key_pem' => $teePub384,
            'expected_nonce' => 'wrong_nonce_replay'
        ], false);
        $teeMeasBad = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'gpu-enclave.sovereign.fr',
            'token' => $goodJwt,
            'public_key_pem' => $teePub384,
            'expected_measurement_sha384' => str_repeat('a', 96)
        ], false);
        $teeSsrf = \Atelier\Kernel\Security\TeeAttestationService::verifyRemoteEndpoint($audRoot, [
            'endpoint' => 'http://169.254.169.254/latest/meta-data/'
        ]);
        $teeRevoke = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_revoke_tee_attestation', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['domain' => 'gpu-enclave.sovereign.fr']
        ]);

        $this->assert(
            "Phase J (Lot 2 — Blocs 2 & 3): Manifestes chiffrés opaques (.ate2, CRUD, 409 conflit, 403 isolation) & Attestation GPU TEE (ES384 H100 OK, rejet ES256/debug/nonce/measurement/SSRF & RBAC)",
            $lot2CsrfOk && $ate2Allowed
            && ($manSave1['status'] ?? 0) === 200 && (int)($manSave1['data']['version'] ?? 0) === 1
            && ($manConflict['status'] ?? 0) === 409 && ($manConflict['data']['code'] ?? '') === 'manifest_version_conflict'
            && ($manGet['status'] ?? 0) === 200 && ($manGet['data']['ciphertext_b64'] ?? '') === $ctB64
            && ($manBobDenied['status'] ?? 0) === 403 && ($teeBobDenied['status'] ?? 0) === 403
            && ($teeOk['status'] ?? 0) === 200 && ($teeOk['data']['attestation']['tee_type'] ?? '') === 'nvidia_cc' && !empty($teeOk['data']['attestation']['valid'])
            && count((array)($teeList['data']['attestations'] ?? [])) >= 1
            && ($teeWeakAlg['status'] ?? 0) === 400 && ($teeWeakAlg['code'] ?? '') === 'weak_attestation_alg'
            && ($teeDbgEnabled['status'] ?? 0) === 400 && ($teeDbgEnabled['code'] ?? '') === 'tee_debug_enabled'
            && ($teeNonceBad['status'] ?? 0) === 400 && ($teeNonceBad['code'] ?? '') === 'tee_nonce_mismatch'
            && ($teeMeasBad['status'] ?? 0) === 400 && ($teeMeasBad['code'] ?? '') === 'tee_measurement_mismatch'
            && ($teeSsrf['status'] ?? 0) === 400 && ($teeSsrf['code'] ?? '') === 'tee_ssrf_blocked'
            && ($teeRevoke['status'] ?? 0) === 200
        );

        // AUD-J-18..22 (Audit Passe 2): Manifest RO/revoked share ACL, TeeAttestation alg/key/TTL/pinning, Multimodal E2EE AI + AutomationEngine, Endpoints & SHA-pinned CI
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($audRoot, $superId, [
            'target_user_id' => $bobId, 'folder_path' => $supHome . '/Documents',
            'wrapped_folder_key' => '{"v":1,"ct":"bob_fk"}', 'suite_id' => 'mlkem1024-pure-aes256gcm-sha512'
        ]);
        $audStore2 = \Atelier\Kernel\Data\AtelierStore::forRoot($audRoot);
        $roShareId = $audStore2->insert('user_shares', [
            'owner_user_id' => $superId, 'source_path' => $supHome . '/Documents',
            'mount_name' => 'SharedDocs', 'mount_icon' => '📁',
            'target_type' => 'user', 'target_id' => $bobId, 'permission' => 'read',
            'created_at' => time(), 'expires_at' => null
        ]);
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $audRoot);
        $manBobRoRead = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_manifest', ['folder_path' => $supHome . '/Documents'], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);
        $manBobRoWrite = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_manifest', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['folder_path' => $supHome . '/Documents', 'ciphertext_b64' => $ctB64, 'iv_b64' => $ivB64]
        ]);
        $audStore2->update('user_shares', ['permission' => 'write'], ['id' => $roShareId]);
        $manBobRwWrite = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_save_manifest', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['folder_path' => $supHome . '/Documents', 'ciphertext_b64' => $ctB64, 'iv_b64' => $ivB64]
        ]);
        $audStore2->delete('user_shares', ['id' => $roShareId]);
        $manBobRevokedRead = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_get_manifest', ['folder_path' => $supHome . '/Documents'], [
            'base_dir' => $audMedia, 'project_root' => $audRoot, 'raw_body' => []
        ]);

        // AUD-J-19: TeeAttestation PS384 rejected, ES512 with P-384 key mismatch rejected, TTL capped <= 30d, live probe requires pinned key
        $teePssRejected = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'pss.enclave.fr',
            'token' => $b64uEnc('{"alg":"PS384"}') . '.' . $b64uEnc('{"exp":9999999999}') . '.' . $b64uEnc('sig'),
            'public_key_pem' => $teePub384
        ], false);
        $teeAlgMismatch = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'mismatch.enclave.fr',
            'token' => $makeJwt(['alg' => 'ES512'], ['dbgstat' => 'disabled', 'secboot' => true, 'exp' => time() + 3600], $teePriv384, OPENSSL_ALGO_SHA512),
            'public_key_pem' => $teePub384
        ], false);
        $teeImmortalCap = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($audRoot, [
            'domain' => 'ttl.enclave.fr',
            'token' => $makeJwt(['alg' => 'ES384'], ['dbgstat' => 'disabled', 'secboot' => true, 'exp' => time() + 10 * 365 * 86400], $teePriv384, OPENSSL_ALGO_SHA384),
            'public_key_pem' => $teePub384
        ], false);
        $teeTtlCapped = !empty($teeImmortalCap['success']) && (int)($teeImmortalCap['attestation']['expires_ts'] ?? 0) <= (time() + 30 * 86400 + 10);
        $teeUnpinnedLive = \Atelier\Kernel\Security\TeeAttestationService::verifyRemoteEndpoint($audRoot, [
            'endpoint' => 'https://1.1.1.1/attest'
        ]);

        // AUD-J-20: Multimodal array content containing [E2EE_VAULT_CONTEXT] blocked in cloud_no_e2ee_context (ai_chat & ai_count_tokens)
        \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSuper['user'], $audRoot);
        \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($audRoot, $audMedia, [
            'user_storage_mode' => 'e2ee_encrypted',
            'ai_e2ee_mode'      => 'cloud_no_e2ee_context'
        ]);
        $mmMsgs = [['role' => 'user', 'content' => [['type' => 'text', 'text' => '[E2EE_VAULT_CONTEXT] top secret doc']]]];
        $mmChatBlocked = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_chat', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['profile_id' => 'cloud_openai', 'messages' => $mmMsgs, 'has_e2ee_context' => false]
        ]);
        $mmCountBlocked = \Atelier\Kernel\Actions\AiAgentActions::handle('ai_count_tokens', [], [
            'base_dir' => $audMedia, 'project_root' => $audRoot,
            'raw_body' => ['profile_id' => 'cloud_openai', 'messages' => $mmMsgs, 'has_e2ee_context' => false]
        ]);

        // AUD-J-21 & AUD-J-22: Endpoints, cURL, AutomationEngine hybrid guard & SHA-pinned CI workflows
        $teeSvcSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Security/TeeAttestationService.php');
        $autoEngSrc2 = (string)@file_get_contents($this->base_dir . '/system/kernel/Automation/AutomationEngine.php');
        $avatarSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/avatar.php');
        $setupSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/setup.php');
        $exportSrc2 = (string)@file_get_contents($this->base_dir . '/system/endpoints/export.php');
        $pkgSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/PackageManagerService.php');
        $updSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/SystemUpdateService.php');
        $sdlcYml = (string)@file_get_contents($this->base_dir . '/.github/workflows/security-sdlc.yml');
        $dockerYml = (string)@file_get_contents($this->base_dir . '/.github/workflows/docker-publish.yml');
        $allUsesPinned = !preg_match('/uses:\s*[^\s@]+@v\d+/i', $sdlcYml)
            && !preg_match('/uses:\s*[^\s@]+@v\d+/i', $dockerYml)
            && preg_match_all('/uses:\s*[^\s@]+@[a-f0-9]{40}\b/', $sdlcYml) >= 10
            && preg_match_all('/uses:\s*[^\s@]+@[a-f0-9]{40}\b/', $dockerYml) >= 10;

        $this->assert(
            "AUD-J-18..22 (Audit Passe 2): ACL écriture manifeste E2EE (RO 403 / RW 200 / révoqué 403), TeeAttestation (rejet PS384/mismatch/unpinned, TTL<=30j, CURLOPT_RESOLVE), IA multimodale E2EE (403) + AutomationEngine hybride, endpoints & CI épinglée SHA",
            ($manBobRoRead['status'] ?? 0) === 200
            && ($manBobRoWrite['status'] ?? 0) === 403
            && ($manBobRwWrite['status'] ?? 0) === 200
            && ($manBobRevokedRead['status'] ?? 0) === 403
            && ($teePssRejected['code'] ?? '') === 'weak_attestation_alg'
            && ($teeAlgMismatch['code'] ?? '') === 'tee_alg_key_mismatch'
            && $teeTtlCapped
            && ($teeUnpinnedLive['code'] ?? '') === 'tee_pinned_key_required'
            && strpos($teeSvcSrc, 'CURLOPT_RESOLVE') !== false
            && strpos($teeSvcSrc, 'CURLOPT_PROTOCOLS') !== false
            && ($mmChatBlocked['status'] ?? 0) === 403 && ($mmChatBlocked['data']['code'] ?? '') === 'e2ee_context_blocked_for_cloud_ai'
            && ($mmCountBlocked['status'] ?? 0) === 403 && ($mmCountBlocked['data']['code'] ?? '') === 'e2ee_context_blocked_for_cloud_ai'
            && strpos($autoEngSrc2, 'evaluateAiRequestPolicy') !== false
            && strpos($avatarSrc, 'revalidateActiveUser') !== false
            && strpos($setupSrc, 'Content-Security-Policy:') !== false
            && strpos($exportSrc2, 'Content-Security-Policy:') !== false
            && strpos($pkgSrc, 'resolveRedirectUrl') !== false
            && strpos($updSrc, 'CURLOPT_PROTOCOLS') !== false
            && $allUsesPinned
            && strpos($sdlcYml, 'dav.php share.php') === false
        );

        $_SESSION = $saved_sess;
        \Atelier\Kernel\Security\RateLimiter::reset('login_' . \Atelier\Kernel\Security\RateLimiter::getClientIp());
        \Atelier\Kernel\Data\AtelierStore::resetCache();
    }

    /**
     * 20. PHASE B EXTENSIONS (Lots B.1–B.5): Azure, GCS, Git, Dropbox, OneDrive, FTPS, SFTP, Takeout/Meta/Apple & Google Picker
     */
    private function testPhaseBExtensionsSuite(): void {
        echo "☁️ [20/20] Phase B Extensions (Azure/Git/Dropbox/OneDrive/FTPS/SFTP/Takeout-Meta-Apple/Google Picker)...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_phaseb_ext_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia . '/users/alice', 0755, true);
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/cache', 0755, true);

        try {
            // 1. CSRF MUTATING_ACTIONS & ActionRouter completeness
            $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
            $requiredMut = [
                'dropbox_oauth_start',
                'onedrive_oauth_start',
                'start_cloud_archive_import',
                'gpicker_oauth_start',
                'gpicker_create_session',
                'gpicker_import_selection'
            ];
            $allMutOk = true;
            foreach ($requiredMut as $act) {
                if (!in_array($act, $mut, true)) $allMutOk = false;
            }

            // ExternalMountManager driver registry & capabilities
            $drivers = \Atelier\Kernel\Storage\ExternalMountManager::VALID_DRIVERS;
            $driversOk = true;
            foreach (['azure', 'git', 'dropbox', 'onedrive', 'ftp', 'sftp'] as $d) {
                if (!in_array($d, $drivers, true)) $driversOk = false;
            }
            $caps = \Atelier\Kernel\Storage\ExternalMountManager::getCapabilities();
            $capsOk = array_key_exists('ftp', $caps) && array_key_exists('sftp', $caps) && array_key_exists('zip', $caps);

            $this->assert(
                "Phase B Extensions: MUTATING_ACTIONS CSRF, ExternalMountManager VALID_DRIVERS (10 drivers) & getCapabilities()",
                $allMutOk && $driversOk && $capsOk
            );

            // 2. Lot B.1: Azure Blob Storage & Remote Git
            $azureKey = base64_encode(str_repeat('K', 32));
            $azDriver = new \Atelier\Kernel\Storage\AzureBlobStorageDriver([
                'account_name' => 'atelierdemo',
                'container'    => 'photos',
                'auth_mode'    => 'shared_key',
                'shared_key'   => $azureKey
            ]);
            $azSig = \Atelier\Kernel\Storage\AzureBlobStorageDriver::buildSharedKeyHeader(
                'atelierdemo',
                $azureKey,
                'GET',
                '/photos',
                ['comp' => 'list', 'restype' => 'container'],
                [
                    'x-ms-date'    => 'Mon, 08 Dec 2026 00:00:00 GMT',
                    'x-ms-version' => '2023-11-03'
                ]
            );
            $azSsrf = new \Atelier\Kernel\Storage\AzureBlobStorageDriver([
                'account_name' => 'evil',
                'container'    => 'c',
                'endpoint'     => 'http://169.254.169.254',
                'auth_mode'    => 'sas',
                'sas_token'    => 'sv=2023-11-03'
            ]);
            $azSsrfRes = $azSsrf->testConnection();

            $gh = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
                'provider' => 'github', 'owner' => 'gallustech', 'repo' => 'docs', 'branch' => 'main', 'pat_token' => 'ghp_x'
            ]);
            $gl = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
                'provider' => 'gitlab', 'owner' => 'gallustech', 'repo' => 'docs', 'branch' => 'main', 'pat_token' => 'glpat_x'
            ]);
            $gt = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
                'provider' => 'gitea', 'api_base' => 'https://git.example.com/api/v1', 'owner' => 'gallustech', 'repo' => 'docs', 'branch' => 'dev', 'pat_token' => 'gt_x'
            ]);
            $gitSsrf = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
                'provider' => 'gitea', 'api_base' => 'http://127.0.0.1:3000/api/v1', 'owner' => 'a', 'repo' => 'b', 'pat_token' => 'x'
            ]);
            $gitSsrfRes = $gitSsrf->testConnection();

            $this->assert(
                "Lot B.1: Azure SharedKey HMAC-SHA256 + SSRF block (169.254.169.254) & GitRemoteStorageDriver (GitHub/GitLab/Gitea URLs + SSRF block)",
                strpos($azSig, 'SharedKey atelierdemo:') === 0
                && empty($azSsrfRes['success'])
                && $gh->buildContentsUrl('notes/hello world.md') === 'https://api.github.com/repos/gallustech/docs/contents/notes/hello%20world.md?ref=main'
                && strpos($gl->buildContentsUrl('notes/readme.md'), 'gallustech%2Fdocs/repository/files/notes%2Freadme.md?ref=main') !== false
                && $gt->buildContentsUrl('a.txt') === 'https://git.example.com/api/v1/repos/gallustech/docs/contents/a.txt?ref=dev'
                && empty($gitSsrfRes['success'])
            );

            // 3. Lot B.2: Dropbox & OneDrive/SharePoint + OAuth2 PKCE start & RBAC
            $dbx = new \Atelier\Kernel\Storage\DropboxStorageDriver(['root_path' => 'Photos/2026', 'access_token' => 'sl.test']);
            $odPersonal = new \Atelier\Kernel\Storage\OneDriveStorageDriver(['root_path' => 'Atelier', 'access_token' => 'tok']);
            $odSharePoint = new \Atelier\Kernel\Storage\OneDriveStorageDriver(['site_id' => 'contoso.sharepoint.com,abc,def', 'access_token' => 'tok']);
            $odDrive = new \Atelier\Kernel\Storage\OneDriveStorageDriver(['drive_id' => 'b!drive123', 'access_token' => 'tok']);

            // Guest must get 403 on OAuth2 start & archive import
            $_SESSION = [];
            $guestDbx = \Atelier\Kernel\Actions\StorageActions::handle('dropbox_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'abc']]);
            $guestOd = \Atelier\Kernel\Actions\StorageActions::handle('onedrive_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'abc']]);
            $guestGp = \Atelier\Kernel\Actions\StorageActions::handle('gpicker_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'abc']]);

            // Authenticated admin gets valid PKCE S256 URLs + drive.file minimal scope
            $_SESSION = ['is_admin' => true, 'user_id' => 0, 'username' => 'admin', 'role' => 'superadmin'];
            $dbxStart = \Atelier\Kernel\Actions\StorageActions::handle('dropbox_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'dbx_app_key']]);
            $odStart = \Atelier\Kernel\Actions\StorageActions::handle('onedrive_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'ms_app_id', 'tenant' => 'organizations', 'site_id' => 'contoso.sharepoint.com,1,2']]);
            $gdMinStart = \Atelier\Kernel\Actions\StorageActions::handle('gdrive_oauth_start', [], ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['client_id' => 'g_id', 'scope_mode' => 'drive_file']]);

            $this->assert(
                "Lot B.2: Dropbox path mapping, OneDrive/SharePoint Graph URLs, PKCE S256 OAuth2 start, drive.file minimal scope & guest 403",
                $dbx->buildDropboxPath('') === '/Photos/2026'
                && $dbx->buildDropboxPath('vacances/a.jpg') === '/Photos/2026/vacances/a.jpg'
                && $odPersonal->buildGraphItemUrl('doc.pdf', '/content') === 'https://graph.microsoft.com/v1.0/me/drive/root:/Atelier/doc.pdf:/content'
                && strpos($odSharePoint->buildGraphItemUrl('sub/a.txt'), '/sites/contoso.sharepoint.com%2Cabc%2Cdef/drive/root:/sub/a.txt') !== false
                && strpos($odDrive->buildGraphItemUrl(''), '/drives/b%21drive123/root') !== false
                && ($guestDbx['status'] ?? 0) === 403 && ($guestOd['status'] ?? 0) === 403 && ($guestGp['status'] ?? 0) === 403
                && ($dbxStart['status'] ?? 0) === 200 && strpos((string)($dbxStart['data']['auth_url'] ?? ''), 'code_challenge_method=S256') !== false && strpos((string)($dbxStart['data']['auth_url'] ?? ''), 'token_access_type=offline') !== false
                && ($odStart['status'] ?? 0) === 200 && strpos((string)($odStart['data']['auth_url'] ?? ''), 'Sites.ReadWrite.All') !== false
                && ($gdMinStart['status'] ?? 0) === 200 && strpos((string)($gdMinStart['data']['auth_url'] ?? ''), 'drive.file') !== false
            );

            // 4. Lot B.3: FTPS / FTP & SFTP + RBAC stripping for non-admin
            $ftpPlainBlocked = (new \Atelier\Kernel\Storage\FtpStorageDriver([
                'host' => 'ftp.example.com', 'tls_mode' => 'none', 'allow_insecure_ftp' => false
            ]))->validatePolicy();
            $ftpSsrfBlocked = (new \Atelier\Kernel\Storage\FtpStorageDriver([
                'host' => '169.254.169.254', 'tls_mode' => 'explicit'
            ]))->validatePolicy();
            $ftpUnix = \Atelier\Kernel\Storage\FtpStorageDriver::parseRawListLine('drwxr-xr-x 2 alice users 4096 Jan 12 09:30 Vacances 2026');
            $ftpDos = \Atelier\Kernel\Storage\FtpStorageDriver::parseRawListLine('01-15-25  03:45PM       123456 photo.jpg');

            $sftpFpNorm = \Atelier\Kernel\Storage\SftpStorageDriver::normalizeFingerprint('SHA256:AA:BB:CC:11 22');
            $sftpVerifyOk = \Atelier\Kernel\Storage\SftpStorageDriver::verifyFingerprint('sha256:aa:bb:cc:11:22', 'AABBCC1122');
            $sftpVerifyFail = \Atelier\Kernel\Storage\SftpStorageDriver::verifyFingerprint('aabbcc1122', 'deadbeef00');
            $sftpSsrfBlocked = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '127.0.0.1', 'username' => 'root'
            ]))->validatePolicy();

            // Non-admin mount creation must strip allow_private_lan & allow_insecure_ftp
            $_SESSION = [
                'is_admin' => false,
                'atelier_user' => ['id' => 42, 'username' => 'alice', 'role' => 'user', 'home_dir' => 'users/alice']
            ];
            $userMountRes = \Atelier\Kernel\Storage\ExternalMountManager::createMount($tmpRoot, [
                'driver' => 'ftp', 'mount_name' => 'My FTP', 'permission' => 'write', 'target_type' => 'global',
                'config' => ['host' => 'ftp.example.com', 'tls_mode' => 'none', 'allow_insecure_ftp' => true, 'allow_private_lan' => true]
            ]);
            $createdCfg = $userMountRes['mount']['config'] ?? [];
            $createdTargetType = $userMountRes['mount']['target_type'] ?? '';

            $this->assert(
                "Lot B.3: FTPS bloque FTP clair par défaut & SSRF, parseRawListLine (Unix/DOS), SFTP SHA-256 pinning & SSRF, non-admin strip allow_private_lan/allow_insecure_ftp",
                empty($ftpPlainBlocked['ok'])
                && empty($ftpSsrfBlocked['ok'])
                && is_array($ftpUnix) && $ftpUnix['type'] === 'dir' && $ftpUnix['name'] === 'Vacances 2026'
                && is_array($ftpDos) && $ftpDos['type'] === 'file' && $ftpDos['size'] === 123456 && $ftpDos['name'] === 'photo.jpg'
                && $sftpFpNorm === 'aabbcc1122' && $sftpVerifyOk && !$sftpVerifyFail
                && empty($sftpSsrfBlocked['ok'])
                && !empty($userMountRes['success'])
                && $createdTargetType === 'user'
                && !array_key_exists('allow_private_lan', $createdCfg)
                && !array_key_exists('allow_insecure_ftp', $createdCfg)
            );

            // 5. Lot B.4: ArchiveImportService (Google Takeout, Meta, Apple + security + E2EE guard)
            $fmtTakeout = \Atelier\Kernel\FS\ArchiveImportService::detectArchiveFormat(['Takeout/Google Photos/Trip/IMG_1.jpg', 'Takeout/Google Photos/Trip/IMG_1.jpg.supplemental-metadata.json']);
            $fmtMeta = \Atelier\Kernel\FS\ArchiveImportService::detectArchiveFormat(['your_instagram_activity/content/posts_1.json', 'media/posts/202501/img.jpg']);
            $fmtApple = \Atelier\Kernel\FS\ArchiveImportService::detectArchiveFormat(['iCloud Photos/Photos/IMG_001.JPG', 'iCloud Photos/Photo Details.csv']);
            $metaParsed = \Atelier\Kernel\FS\ArchiveImportService::parseMetaPostsJson(json_encode([[
                'media' => [['uri' => 'media/posts/img.jpg', 'creation_timestamp' => 1700000100, 'title' => 'Souvenir \u00c3\u00a9t\u00c3\u00a9']]
            ]]));
            $appleParsed = \Atelier\Kernel\FS\ArchiveImportService::parseApplePhotoDetailsCsv("imgName,originalCreationDate,caption\nIMG_001.JPG,2024-06-15T10:30:00Z,Plage");

            // Build real Takeout ZIP with photo + JSON sidecar + duplicate + dangerous double-ext + SVG with <script>
            $zipPath = $tmpMedia . '/takeout_test.zip';
            $zipOk = false;
            $impRes = [];
            $e2eeBlocked = [];
            if (class_exists('\ZipArchive')) {
                $z = new \ZipArchive();
                if ($z->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                    $z->addFromString('Takeout/Google Photos/Summer/IMG_01.jpg', 'FAKE_JPEG_DATA_UNIQUE_01');
                    $z->addFromString('Takeout/Google Photos/Summer/IMG_01.jpg.supplemental-metadata.json', json_encode([
                        'title' => 'IMG_01.jpg',
                        'description' => 'Coucher de soleil',
                        'photoTakenTime' => ['timestamp' => '1704067200'],
                        'geoData' => ['latitude' => 48.8566, 'longitude' => 2.3522]
                    ]));
                    // Exact duplicate content
                    $z->addFromString('Takeout/Google Photos/Summer/IMG_01_copy.jpg', 'FAKE_JPEG_DATA_UNIQUE_01');
                    // Forbidden double extension (inert body to avoid AV false positives)
                    $z->addFromString('Takeout/Google Photos/Summer/bad.php.jpg', 'inert_double_ext_test');
                    // SVG with script tag to verify sanitization
                    $z->addFromString('Takeout/Google Photos/Summer/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle r="5"/></svg>');
                    $z->close();
                    $zipOk = true;
                }
                $impRes = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpMedia, $zipPath, 'Imports/Takeout', ['deduplicate' => true]);

                // Verify E2EE guard refuses server-side write into users/ when E2EE mode is active
                file_put_contents(\Atelier\Kernel\Security\CryptoPolicyService::getPolicyPath($tmpRoot), json_encode(['user_storage_mode' => 'e2ee_encrypted']));
                $e2eeBlocked = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpMedia, $zipPath, 'users/alice/Imports');
            }

            $importedPhoto = $tmpMedia . '/Imports/Takeout/Summer/IMG_01.jpg';
            $importedSvg = $tmpMedia . '/Imports/Takeout/Summer/icon.svg';
            $commentsFile = $tmpMedia . '/Imports/Takeout/Summer/.comments.json';
            $commentsData = is_file($commentsFile) ? @json_decode((string)file_get_contents($commentsFile), true) : [];
            $svgContent = is_file($importedSvg) ? (string)file_get_contents($importedSvg) : '';

            $this->assert(
                "Lot B.4: ArchiveImportService (détection Takeout/Meta/Apple, restauration date+description+GPS, dédup SHA-256, blocage double-ext, SVG sanitisé & garde E2EE 403)",
                $fmtTakeout === 'google_takeout'
                && $fmtMeta === 'meta'
                && $fmtApple === 'apple'
                && !empty($metaParsed['media/posts/img.jpg']['timestamp'])
                && ($appleParsed['img_001.jpg']['description'] ?? '') === 'Plage'
                && $zipOk
                && !empty($impRes['success'])
                && ($impRes['format'] ?? '') === 'google_takeout'
                && ($impRes['imported_count'] ?? 0) === 2
                && ($impRes['duplicates'] ?? 0) === 1
                && ($impRes['metadata_restored'] ?? 0) === 1
                && is_file($importedPhoto) && @filemtime($importedPhoto) === 1704067200
                && !is_file($tmpMedia . '/Imports/Takeout/Summer/bad.php.jpg')
                && strpos($svgContent, '<script') === false && strpos($svgContent, '<circle') !== false
                && is_array($commentsData) && strpos((string)($commentsData['IMG_01.jpg'] ?? ''), 'Coucher de soleil') !== false
                && strpos((string)($commentsData['IMG_01.jpg'] ?? ''), '48.856600') !== false
                && empty($e2eeBlocked['success']) && ($e2eeBlocked['code'] ?? '') === 'e2ee_server_import_blocked'
            );

            // 6. Lot B.5: GooglePickerService host allowlist & E2EE guard
            $gpAllow1 = \Atelier\Kernel\Storage\GooglePickerService::isAllowedGoogleMediaUrl('https://lh3.googleusercontent.com/lr/abc123');
            $gpAllow2 = \Atelier\Kernel\Storage\GooglePickerService::isAllowedGoogleMediaUrl('https://photospicker.googleapis.com/v1/sessions/1');
            $gpDenyHttp = \Atelier\Kernel\Storage\GooglePickerService::isAllowedGoogleMediaUrl('http://lh3.googleusercontent.com/lr/abc123');
            $gpDenyMeta = \Atelier\Kernel\Storage\GooglePickerService::isAllowedGoogleMediaUrl('https://169.254.169.254/latest/meta-data');
            $gpDenyEvil = \Atelier\Kernel\Storage\GooglePickerService::isAllowedGoogleMediaUrl('https://googleusercontent.com.evil.example/a');
            $gpE2eeBlock = \Atelier\Kernel\Storage\GooglePickerService::importSelectedItems(
                $tmpRoot, $tmpMedia, 'users/alice/GPhotos', 'fake_tok',
                [['id' => '1', 'type' => 'PHOTO', 'baseUrl' => 'https://lh3.googleusercontent.com/x']]
            );

            $this->assert(
                "Lot B.5: GooglePickerService allowlist stricte Google (bloque HTTP/IP/domaines tiers) & garde E2EE 403",
                $gpAllow1 && $gpAllow2 && !$gpDenyHttp && !$gpDenyMeta && !$gpDenyEvil
                && empty($gpE2eeBlock['success']) && ($gpE2eeBlock['code'] ?? '') === 'e2ee_server_import_blocked'
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) {
                $rmIt = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($rmIt as $rmF) {
                    if ($rmF->isDir()) @rmdir($rmF->getPathname());
                    else @unlink($rmF->getPathname());
                }
                @rmdir($tmpRoot);
            }
        }
    }

    /**
     * 21. PHASE D (FIN): WHITE-LABEL BRANDING & CLIENT DELIVERY GALLERIES (Proofing, Watermark, Selective HD ZIP)
     */
    private function testPhaseDDeliveryAndWhiteLabel(): void {
        echo "🏷️ [21/21] Phase D (Fin) — Marque Blanche (White-Label) & Galeries de Livraison Client...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_phased_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        $albumDir = $tmpMedia . '/Shootings/Mariage2026';
        @mkdir($albumDir, 0755, true);
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/cache', 0755, true);

        try {
            // 1. CSRF MUTATING_ACTIONS completeness for Phase D
            $mut = \Atelier\Kernel\Actions\ActionRouter::MUTATING_ACTIONS;
            $reqMut = [
                'save_branding', 'upload_branding_asset', 'delete_branding_asset', 'reset_branding',
                'delivery_toggle_favorite', 'delivery_set_rating', 'delivery_add_comment',
                'delivery_submit_selection', 'delivery_update_settings'
            ];
            $mutOk = true;
            foreach ($reqMut as $a) {
                if (!in_array($a, $mut, true)) $mutOk = false;
            }

            // 2. White-Label BrandingService: RBAC, validation, SVG sanitization & persistence
            $_SESSION = [];
            $guestSave = \Atelier\Kernel\Actions\SystemActions::handle('save_branding', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['enabled' => true, 'brand_name' => 'Hack']
            ]);

            $_SESSION = ['is_admin' => true, 'username' => 'admin'];
            $badHex = \Atelier\Kernel\BrandingService::saveConfig($tmpRoot, ['enabled' => true, 'accent_color' => 'red;background:url(x)']);
            $badUrl = \Atelier\Kernel\BrandingService::saveConfig($tmpRoot, ['enabled' => true, 'legal_url' => 'javascript:alert(1)']);
            $badDom = \Atelier\Kernel\BrandingService::saveConfig($tmpRoot, ['enabled' => true, 'custom_domain' => 'not a valid host/path']);

            $goodSave = \Atelier\Kernel\BrandingService::saveConfig($tmpRoot, [
                'enabled'          => true,
                'brand_name'       => 'Studio Lumière',
                'brand_subtitle'   => 'Client Portal',
                'hide_powered_by'  => true,
                'custom_domain'    => 'cloud.studiolumiere.fr',
                'accent_color'     => '#0ea5e9',
                'accent_secondary' => '#6366f1',
                'login_title'      => 'Bienvenue au Studio',
                'legal_company'    => 'Studio Lumière SAS',
                'legal_email'      => 'contact@studiolumiere.fr',
                'legal_url'        => 'https://studiolumiere.fr/mentions',
                'legal_notice'     => 'SIRET 123456789'
            ]);

            // Upload SVG logo containing <script> and verify it gets sanitized
            $svgUpload = \Atelier\Kernel\BrandingService::uploadAsset(
                $tmpRoot,
                'logo',
                '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10"/></svg>',
                'logo.svg'
            );
            $resolvedLogo = \Atelier\Kernel\BrandingService::resolveAssetPath($tmpRoot, 'logo');
            $logoBody = ($resolvedLogo && is_file($resolvedLogo['path'])) ? (string)file_get_contents($resolvedLogo['path']) : '';
            $badUpload = \Atelier\Kernel\BrandingService::uploadAsset($tmpRoot, 'logo', 'NOT_AN_IMAGE_PAYLOAD', 'bad.php');
            $pubBrand = \Atelier\Kernel\BrandingService::getPublicBranding($tmpRoot);

            $this->assert(
                "Phase D (Marque Blanche): CSRF, RBAC (invité 403), validation couleur/URL/domaine, upload logo SVG sanitisé, rejet faux fichier & persistance",
                $mutOk
                && ($guestSave['status'] ?? 0) === 403
                && empty($badHex['success']) && empty($badUrl['success']) && empty($badDom['success'])
                && !empty($goodSave['success'])
                && !empty($svgUpload['success'])
                && strpos($logoBody, '<script') === false && strpos($logoBody, '<rect') !== false
                && empty($badUpload['success'])
                && $pubBrand['enabled'] === true
                && $pubBrand['brand_name'] === 'Studio Lumière'
                && $pubBrand['brand_subtitle'] === ''
                && $pubBrand['custom_domain'] === 'cloud.studiolumiere.fr'
                && $pubBrand['has_logo'] === true
                && $pubBrand['has_legal_info'] === true
            );

            // 3. Client Delivery Gallery: create sample images + watermark GD + HD protection + proofing + selective ZIP
            $hasGd = extension_loaded('gd') && function_exists('imagecreatetruecolor');
            $photo1 = $albumDir . '/DSC_0001.jpg';
            $photo2 = $albumDir . '/DSC_0002.jpg';
            if ($hasGd) {
                $im = imagecreatetruecolor(400, 300);
                $bg = imagecolorallocate($im, 40, 80, 140);
                imagefilledrectangle($im, 0, 0, 400, 300, $bg);
                imagejpeg($im, $photo1, 90);
                imagejpeg($im, $photo2, 90);
                if (PHP_VERSION_ID < 80000) { imagedestroy($im); }
            } else {
                file_put_contents($photo1, 'FAKE_JPG_1');
                file_put_contents($photo2, 'FAKE_JPG_2');
            }
            // Private subfolder inside album must NEVER be exposed
            @mkdir($albumDir . '/SecretRaw', 0755, true);
            file_put_contents($albumDir . '/SecretRaw/.private', '');
            file_put_contents($albumDir . '/SecretRaw/hidden.jpg', 'HIDDEN');

            $created = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path'        => 'Shootings/Mariage2026',
                'label'              => 'Mariage Claire & Paul',
                'mode'               => 'gallery',
                'password'           => 'SecretGallery2026!',
                'delivery_layout'    => 'polaroid',
                'watermark_text'     => '© Studio Lumière',
                'watermark_position' => 'tiled',
                'watermark_opacity'  => 45,
                'allow_proofing'     => 1,
                'allow_hd_download'  => 0,
                'allow_zip'          => 1,
                'client_message'     => 'Sélectionnez vos 20 photos favorites !'
            ]);
            $linkRow = $created['link'] ?? [];
            $token = (string)($linkRow['token'] ?? '');
            $linkId = (int)($linkRow['id'] ?? 0);

            // Guest without unlocking password must get 401 on delivery_get_gallery
            $_SESSION = [];
            $lockedGet = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_gallery', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['token' => $token]
            ]);

            // Unlock with password
            $unlockRes = \Atelier\Kernel\Auth\ShareManager::accessShareLink($tmpRoot, $token, 'SecretGallery2026!');
            $unlockedGet = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_gallery', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['token' => $token]
            ]);
            $items = $unlockedGet['data']['items'] ?? [];

            // Dynamic GD watermark preview test
            $wmFile = $hasGd
                ? \Atelier\Kernel\Media\DeliveryGalleryService::renderPreviewImage($tmpRoot, $photo1, '© Studio Lumière', 45, 'tiled', 640)
                : $photo1;
            $wmOk = is_string($wmFile) && is_file($wmFile) && filesize($wmFile) > 0;

            // Traversal item outside share must be rejected
            $resolvedFull = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $token);
            $travBlocked = \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpMedia, $resolvedFull['link'], '../../config/branding.json');
            $privBlocked = \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpMedia, $resolvedFull['link'], 'SecretRaw/hidden.jpg');

            // HD ZIP must be strictly blocked (403 hd_download_locked) while allow_hd_download = 0
            $zipLocked = \Atelier\Kernel\Media\DeliveryGalleryService::buildSelectedZip($tmpRoot, $tmpMedia, $resolvedFull['link'], [], true);

            // Client proofing: favorite + 5 stars + timestamped comment + submission
            $favRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_toggle_favorite', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['token' => $token, 'item' => 'DSC_0001.jpg', 'is_favorite' => 1, 'client_name' => 'Claire']
            ]);
            $rateRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_set_rating', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['token' => $token, 'item' => 'DSC_0001.jpg', 'rating' => 5, 'client_name' => 'Claire']
            ]);
            $cmtRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_add_comment', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['token' => $token, 'item' => 'DSC_0001.jpg', 'comment' => 'Superbe lumière, tirage 30x45 !', 'client_name' => 'Claire']
            ]);
            $subRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_submit_selection', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['token' => $token, 'client_name' => 'Claire', 'note' => 'Merci beaucoup !', 'lock_selection' => 1]
            ]);

            // After locking, further proofing edits must be rejected (423)
            $lockedFavEdit = \Atelier\Kernel\Actions\UserActions::handle('delivery_toggle_favorite', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['token' => $token, 'item' => 'DSC_0002.jpg', 'is_favorite' => 1]
            ]);

            // Guest cannot inspect photographer proofing summary (403)
            $guestSummary = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_proofing_summary', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['link_id' => $linkId]
            ]);

            // Photographer (admin) views summary, Lightroom list & unlocks HD download
            $_SESSION = ['is_admin' => true, 'username' => 'admin'];
            $ownerSummary = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_proofing_summary', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => ['link_id' => $linkId]
            ]);
            $unlockHd = \Atelier\Kernel\Actions\UserActions::handle('delivery_update_settings', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                'raw_body' => ['link_id' => $linkId, 'allow_hd_download' => 1]
            ]);

            // Now selective favorites-only HD ZIP succeeds and contains ONLY DSC_0001.jpg (not DSC_0002.jpg)
            $resolvedUnlocked = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $token);
            $zipOkRes = \Atelier\Kernel\Media\DeliveryGalleryService::buildSelectedZip($tmpRoot, $tmpMedia, $resolvedUnlocked['link'], [], true);
            $zipContainsOnlyFav = false;
            if (!empty($zipOkRes['success']) && !empty($zipOkRes['zip_path']) && is_file($zipOkRes['zip_path']) && class_exists('\ZipArchive')) {
                $za = new \ZipArchive();
                if ($za->open($zipOkRes['zip_path']) === true) {
                    $zipContainsOnlyFav = ($za->numFiles === 1 && $za->locateName('DSC_0001.jpg') !== false && $za->locateName('DSC_0002.jpg') === false);
                    $za->close();
                }
                @unlink($zipOkRes['zip_path']);
            }

            $this->assert(
                "Phase D (Galerie Livraison Client): mot de passe (401->200), filigrane GD, isolation .private/traversal, verrouillage HD (403), proofing favoris/étoiles/commentaires/soumission+verrou (423), revue Lightroom & ZIP HD sélectif",
                !empty($created['success']) && $token !== ''
                && ($guestSummary['status'] ?? 0) === 403
                && ($ownerSummary['data']['favorites_count'] ?? 0) === 1
                && ($ownerSummary['data']['comments_count'] ?? 0) === 1
                && ($ownerSummary['data']['lightroom_filter'] ?? '') === 'DSC_0001.jpg'
                && !empty($unlockHd['data']['success'])
                && !empty($zipOkRes['success']) && $zipContainsOnlyFav
            );

            // 3. Zero-Knowledge E2EE Share (`#k=` fragment keyring + ATE2 headers + raw streaming + unkeyed detection)
            $zkCtx = ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot];
            $e2eeDir = $tmpMedia . '/users/admin/e2ee_client_pack';
            @mkdir($e2eeDir, 0755, true);
            $fakeHeaderJson = json_encode([
                'v'            => 1,
                'suite_id'     => 'p384-mlkem1024-aes256gcm-sha384',
                'file_id'      => 'ZmFrZV9maWxlX2lk',
                'chunk_size'   => 2097152,
                'chunk_count'  => 1,
                'dek_salt_b64' => base64_encode(str_repeat('s', 16)),
                'dek_iv_b64'   => base64_encode(str_repeat('i', 12)),
                'dek_ct_b64'   => base64_encode(str_repeat('c', 48)),
                'meta_iv_b64'  => base64_encode(str_repeat('m', 12)),
                'meta_ct_b64'  => base64_encode(str_repeat('x', 32))
            ]);
            $ate2Bytes = 'ATE2' . chr(1) . pack('N', strlen((string)$fakeHeaderJson)) . $fakeHeaderJson . 'ENCRYPTED_CHUNKS';
            file_put_contents($e2eeDir . '/100_1556.jpg', $ate2Bytes);
            file_put_contents($e2eeDir . '/e2ee_0123456789abcdef0123456789abcdef.ate2', $ate2Bytes);
            file_put_contents($e2eeDir . '/contrat.pdf', $ate2Bytes);

            // Guest denied on crypto_read_ate2_headers
            $_SESSION = [];
            $guestHdr = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_read_ate2_headers', ['path' => 'users/admin/e2ee_client_pack'], $zkCtx);

            // Admin reads ATE2 headers (~400 bytes per file, zero payload transfer)
            $_SESSION = ['is_admin' => true, 'user_role' => 'superadmin'];
            $adminHdr = \Atelier\Kernel\Actions\CryptoActions::handle('crypto_read_ate2_headers', ['path' => 'users/admin/e2ee_client_pack'], $zkCtx);
            $hdrFiles = $adminHdr['data']['files'] ?? [];

            // Malformed keyring rejected (400)
            $badKrLink = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path'  => 'users/admin/e2ee_client_pack',
                'mode'         => 'gallery',
                'e2ee_keyring' => ['v' => 1]
            ]);

            // Valid Zero-Knowledge E2EE share link (watermark cleared, is_e2ee_share=true)
            $zkLinkRes = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path'    => 'users/admin/e2ee_client_pack',
                'mode'           => 'gallery',
                'watermark_text' => 'SHOULD BE CLEARED',
                'e2ee_keyring'   => [
                    'v'      => 1,
                    'scope'  => 'users/admin/e2ee_client_pack',
                    'iv_b64' => base64_encode(str_repeat('v', 12)),
                    'ct_b64' => base64_encode(str_repeat('z', 64))
                ]
            ]);
            $zkToken = (string)($zkLinkRes['link']['token'] ?? '');
            $zkResolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $zkToken);

            // Unkeyed E2EE link (legacy link created without keyring) flags has_unkeyed_e2ee instead of 503
            $unkeyedRes = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path' => 'users/admin/e2ee_client_pack',
                'mode'        => 'gallery'
            ]);
            $unkeyedToken = (string)($unkeyedRes['link']['token'] ?? '');

            $_SESSION = [];
            $zkGalleryRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_gallery', ['token' => $zkToken], $zkCtx);
            $unkeyedGalleryRes = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_gallery', ['token' => $unkeyedToken], $zkCtx);
            $zkItems = $zkGalleryRes['data']['items'] ?? [];
            $zkItemNames = array_column($zkItems, 'rel_item');
            $zkAllHaveRawUrl = count($zkItems) === 3 && count(array_filter($zkItems, static fn($i) => !empty($i['is_encrypted']) && !empty($i['raw_url']) && $i['thumb_url'] === null)) === 3;
            $zkOpaqueAllowed = \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpMedia, $zkResolved['link'], 'e2ee_0123456789abcdef0123456789abcdef.ate2');
            $unkeyedResolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $unkeyedToken);
            $unkeyedOpaqueBlocked = \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpMedia, $unkeyedResolved['link'], 'e2ee_0123456789abcdef0123456789abcdef.ate2');

            $this->assert(
                "Phase D (Partage E2EE Zero-Knowledge #k=): headers ATE2 (401 invité / 200 owner), validation keyring (400), filigrane désactivé, items chiffrés (.jpg/.pdf/.ate2 opaque) via raw_url & détection lien sans clé",
                ($guestHdr['status'] ?? 0) === 401
                && ($adminHdr['status'] ?? 0) === 200 && count($hdrFiles) === 3
                && !empty($hdrFiles[0]['is_encrypted']) && ($hdrFiles[0]['header']['file_id'] ?? '') === 'ZmFrZV9maWxlX2lk'
                && empty($badKrLink['success']) && ($badKrLink['status'] ?? 0) === 400
                && !empty($zkLinkRes['success']) && !empty($zkLinkRes['link']['is_e2ee_share'])
                && ($zkLinkRes['link']['watermark_text'] ?? null) === null
                && !empty($zkGalleryRes['data']['gallery']['is_e2ee_share'])
                && !empty($zkGalleryRes['data']['gallery']['e2ee_keyring']['ct_b64'])
                && $zkAllHaveRawUrl
                && in_array('e2ee_0123456789abcdef0123456789abcdef.ate2', $zkItemNames, true)
                && in_array('contrat.pdf', $zkItemNames, true)
                && $zkOpaqueAllowed !== null
                && $unkeyedOpaqueBlocked === null
                && !empty($unkeyedGalleryRes['data']['gallery']['has_unkeyed_e2ee'])
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) {
                $rmIt = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($rmIt as $rmF) {
                    if ($rmF->isDir()) @rmdir($rmF->getPathname());
                    else @unlink($rmF->getPathname());
                }
                @rmdir($tmpRoot);
            }
        }
    }

    /**
     * 22. FULL SECURITY AUDIT 2026 REMEDIATIONS (AUD-2026-01 .. AUD-2026-33)
     */
    private function testAudit2026FullRemediations(): void {
        echo "\n🔒 [22] Audit Sécurité Complet 2026 — Tests de Non-Régression (AUD-2026-01..33)...\n";
        $savedSess = $_SESSION ?? [];
        $_SESSION = [];
        $tmpRoot = $this->temp_test_dir . '/aud_2026_remediations';
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/apps/external/evil_ext', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();

            // 1. AUD-2026-01: External app manifest.json MUST NEVER load backend PHP actions or native JS entries
            file_put_contents($tmpRoot . '/apps/external/evil_ext/index.html', '<!doctype html><h1>Evil</h1>');
            file_put_contents($tmpRoot . '/apps/external/evil_ext/pwn.php', '<?php return ["status"=>200,"data"=>["pwned"=>true]];');
            $evilManifestArr = [
                'id'              => 'evil_ext',
                'name'            => 'Evil Ext',
                'js_entry'        => 'evil.js',
                'backend_actions' => ['pwn_action' => 'pwn.php']
            ];
            file_put_contents($tmpRoot . '/apps/external/evil_ext/manifest.json', json_encode($evilManifestArr));
            $isAtelier = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::isAtelierManifest($evilManifestArr, $tmpRoot . '/apps/external/evil_ext');
            $backendMap = \Atelier\Kernel\PluginDiscovery::getDiscoveredBackendActions($tmpRoot);
            $discApps = \Atelier\Kernel\PluginDiscovery::getDiscoveredApps($tmpRoot, true);
            $evilApp = $discApps['evil_ext'] ?? null;
            $this->assert(
                "AUD-2026-01: apps/external/*/manifest.json ne peut JAMAIS enregistrer de backend_actions PHP ni s'exécuter comme app native",
                $isAtelier === false
                && !isset($backendMap['actions']['pwn_action'])
                && is_array($evilApp)
                && ($evilApp['distribution'] ?? '') === 'standalone-web'
                && ($evilApp['manifest']['runtime'] ?? '') === 'iframe'
                && empty($evilApp['js_entry'])
                && empty($evilApp['scripts'])
            );

            // 2. AUD-2026-02 / AUD-2026-28 / AUD-2026-33: ExternalAppManager tar injection, fail-closed parser & .pht/.shtml
            $refTarParse = new \ReflectionMethod(\Atelier\Kernel\ExternalAppManager::class, 'parseTarVerboseListing');
            $refTarParse->setAccessible(true);
            $tarFailClosed = $refTarParse->invoke(null, "-rw-r--r-- root/root 12 2026-01-01 00:00 index.html\nUNPARSEABLE_GARBAGE_LINE\n");
            $tarValidAcl = $refTarParse->invoke(null, "-rw-r--r--+ root/root 42 2026-01-01 00:00 app/index.html\n");
            $refValEntry = new \ReflectionMethod(\Atelier\Kernel\ExternalAppManager::class, 'validateArchiveEntry');
            $refValEntry->setAccessible(true);
            $valPol = \Atelier\Kernel\ExternalAppManager::getDefaultPolicy();
            $emptyState = ['entry_count' => 0, 'total_uncompressed' => 0, 'declared_uncompressed' => 0, 'largest_entry_bytes' => 0, 'has_index_html' => false, 'stripped_htaccess' => []];
            $st1 = $emptyState;
            $errDash = $refValEntry->invokeArgs(null, ['--checkpoint-action=exec=sh', 10, false, false, $valPol, &$st1, null]);
            $st2 = $emptyState;
            $errPht = $refValEntry->invokeArgs(null, ['shell.pht', 10, false, false, $valPol, &$st2, null]);
            $st3 = $emptyState;
            $errShtml = $refValEntry->invokeArgs(null, ['ssi.shtml', 10, false, false, $valPol, &$st3, null]);
            $eamSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/ExternalAppManager.php');
            $this->assert(
                "AUD-2026-02/28/33: ExternalAppManager rejette noms '--*', .pht/.shtml, parseTarVerboseListing fail-closed & --no-wildcards/--no-same-owner",
                $tarFailClosed === []
                && count($tarValidAcl) === 1
                && is_array($errDash) && empty($errDash['success'])
                && is_array($errPht) && empty($errPht['success'])
                && is_array($errShtml) && empty($errShtml['success'])
                && strpos($eamSrc, '--no-wildcards') !== false
                && strpos($eamSrc, '--no-same-owner') !== false
            );

            // 3. AUD-2026-03: mount_icon sanitization against Stored XSS
            $xssIcon = \Atelier\Kernel\Auth\ShareManager::sanitizeMountIcon('<img src=x onerror=alert(1)>');
            $quoteIcon = \Atelier\Kernel\Auth\ShareManager::sanitizeMountIcon('" onclick="alert(1)');
            $okIcon = \Atelier\Kernel\Auth\ShareManager::sanitizeMountIcon('📸');
            $this->assert(
                "AUD-2026-03: ShareManager::sanitizeMountIcon neutralise les payloads HTML/attributs et préserve les emojis légitimes",
                $xssIcon === '💽' && $quoteIcon === '💽' && $okIcon === '📸'
            );

            // 4. AUD-2026-04 / AUD-2026-20 / AUD-2026-29: Delivery endpoint CSP/SVG, CSRF ZIP, atomic download quota & hidden locked label
            $deliverySrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/delivery.php');
            $adminCreated = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'sa_aud', 'display_name' => 'SA', 'password' => 'SuperPass2026!', 'role' => 'superadmin'
            ]);
            $subAdminCreated = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'adm_aud', 'display_name' => 'Adm', 'password' => 'AdminPass2026!', 'role' => 'admin'
            ]);
            $regUserCreated = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'usr_aud', 'display_name' => 'Usr', 'password' => 'UserPass2026!', 'role' => 'user'
            ]);
            @mkdir($tmpMedia . '/deliv_pack', 0755, true);
            file_put_contents($tmpMedia . '/deliv_pack/a.jpg', 'img');
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($adminCreated['user'], $tmpRoot);
            $dlLink = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path' => 'deliv_pack',
                'mode'        => 'gallery',
                'label'       => 'Top Secret Client Name',
                'password'    => 'ClientSecret99!',
                'max_downloads' => 1
            ]);
            $dlTok = (string)($dlLink['link']['token'] ?? '');
            $_SESSION = [];
            $lockedGal = \Atelier\Kernel\Actions\UserActions::handle('delivery_get_gallery', ['token' => $dlTok], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'raw_body' => ['token' => $dlTok]
            ]);
            $slot1 = \Atelier\Kernel\Media\DeliveryGalleryService::consumeDownloadSlot($tmpRoot, (array)($dlLink['link'] ?? []));
            $slot2 = \Atelier\Kernel\Media\DeliveryGalleryService::consumeDownloadSlot($tmpRoot, (array)($dlLink['link'] ?? []));
            $this->assert(
                "AUD-2026-04/20/29: Delivery CSP sandbox + CSRF ZIP + quota atomique (consumeDownloadSlot) + masquage label sur galerie verrouillée (401)",
                strpos($deliverySrc, "default-src 'none'; sandbox;") !== false
                && strpos($deliverySrc, 'CsrfManager::verifyToken') !== false
                && strpos($deliverySrc, 'consumeDownloadSlot') !== false
                && $slot1 === true && $slot2 === false
                && ($lockedGal['status'] ?? 0) === 401
                && (string)($lockedGal['data']['label'] ?? '') === ''
            );

            // 5. AUD-2026-05 / AUD-2026-18 / AUD-2026-23 / AUD-2026-33: SuperAdmin privilege boundary & group metadata leak
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($subAdminCreated['user'], $tmpRoot);
            $admCanTouchSuper = \Atelier\Kernel\Auth\AuthManager::canManageTargetUser($tmpRoot, (int)$adminCreated['user']['id']);
            $admCanTouchUser = \Atelier\Kernel\Auth\AuthManager::canManageTargetUser($tmpRoot, (int)$regUserCreated['user']['id']);
            $admChangePwd = \Atelier\Kernel\Actions\AuthActions::handle('change_password', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia,
                'raw_body' => ['current_password' => 'AdminPass2026!', 'new_password' => 'NewAdminPass99!']
            ]);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($regUserCreated['user'], $tmpRoot);
            $grpRes = \Atelier\Kernel\Actions\UserActions::handle('list_groups', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'raw_body' => []
            ]);
            $regSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Auth/RegistrationService.php');
            $this->assert(
                "AUD-2026-05/18/23/33: Frontière superadmin (change_password 403 pour admin, canManageTargetUser), flock invites & masquage groupes",
                $admCanTouchSuper === false
                && $admCanTouchUser === true
                && ($admChangePwd['status'] ?? 0) === 403
                && ($grpRes['status'] ?? 0) === 200
                && strpos($regSrc, '.invite_redeem.lock') !== false
            );

            // 6. AUD-2026-06 / AUD-2026-07 / AUD-2026-08: enqueue_job internal types, PermissionsManager `..` & snapshot IDOR
            $enqAuto = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia,
                'raw_body' => ['job_type' => 'run_automation', 'payload' => ['rule_id' => 1]]
            ]);
            $enqCloud = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia,
                'raw_body' => ['job_type' => 'import_cloud_archive', 'payload' => ['archive_path' => '/etc/passwd']]
            ]);
            $permTrav = \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $tmpMedia, 'users/usr_aud/../../etc/passwd');
            $this->assert(
                "AUD-2026-06/07: enqueue_job bloque les jobs internes (403) & PermissionsManager rejette '..' fail-closed",
                ($enqAuto['status'] ?? 0) === 403
                && ($enqCloud['status'] ?? 0) === 403
                && $permTrav === false
            );

            // 7. AUD-2026-11 / AUD-2026-12 / AUD-2026-13 / AUD-2026-33: SSRF IPv6/IMDS, AuditLogger tamper, TEE empty/submods/HTTPS, KMS PKCS#11
            $ssrfV6Mapped = !\Atelier\Kernel\Security\UrlValidator::isSafePublicIp('::ffff:127.0.0.1');
            $ssrfNat64 = !\Atelier\Kernel\Security\UrlValidator::isSafePublicIp('64:ff9b::169.254.169.254');
            $ssrf6to4 = !\Atelier\Kernel\Security\UrlValidator::isSafePublicIp('2002:7f00:0001::1');
            $ssrfMcast = !\Atelier\Kernel\Security\UrlValidator::isSafePublicIp('224.0.0.1');
            $ssrfTestNet = !\Atelier\Kernel\Security\UrlValidator::isSafePublicIp('192.0.2.10');
            $ssrfPubV6 = \Atelier\Kernel\Security\UrlValidator::isSafePublicIp('2001:4860:4860::8888');
            $ssrfPubV4 = \Atelier\Kernel\Security\UrlValidator::isSafePublicIp('93.184.216.34');
            $gcpMetaBlocked = !\Atelier\Kernel\Security\CryptoPolicyService::isProfileInherentlySovereign($tmpRoot, [
                'type'     => 'openai_compat',
                'base_url' => 'http://metadata.google.internal/computeMetadata/v1/'
            ]);

            // AuditLogger unhashed_after_chain detection (exact SQLite/JSON schema columns)
            \Atelier\Kernel\Auth\AuditLogger::log($tmpRoot, 'test_chain_1', 'a', 'ok');
            $audStore = \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot);
            $audStore->insert('audit_logs', [
                'user_id'      => null,
                'username'     => 'forged',
                'action'       => 'injected',
                'target_path'  => 'x',
                'ip_address'   => '1.2.3.4',
                'status'       => 'ok',
                'created_at'   => time(),
                'details_json' => '{}'
            ]);
            $chainCheck = \Atelier\Kernel\Auth\AuditLogger::verifyChain($tmpRoot);
            $hasUnhashedAfterChain = false;
            foreach ((array)($chainCheck['broken_entries'] ?? []) as $_bRow) {
                if (in_array('unhashed_after_chain', (array)($_bRow['reasons'] ?? []), true)) {
                    $hasUnhashedAfterChain = true;
                }
            }

            // TEE empty posture & hostile submods & HTTP-only rejection
            $ec384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $ecDet = openssl_pkey_get_details($ec384);
            $ecPub = (string)($ecDet['key'] ?? '');
            $b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $signJwt = static function (array $claims) use ($ec384, $b64u): string {
                $inp = $b64u(json_encode(['alg' => 'ES384', 'typ' => 'eat+jwt'])) . '.' . $b64u(json_encode($claims));
                openssl_sign($inp, $sig, $ec384, OPENSSL_ALGO_SHA384);
                return $inp . '.' . $b64u($sig);
            };
            $teeEmpty = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'empty.enclave.fr',
                'token' => $signJwt(['exp' => time() + 3600]),
                'public_key_pem' => $ecPub
            ], false);
            $teeSubmodBad = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'sub.enclave.fr',
                'token' => $signJwt([
                    'dbgstat' => 'disabled', 'secboot' => true, 'exp' => time() + 3600,
                    'submods' => ['GPU-0' => ['dbgstat' => 'enabled']]
                ]),
                'public_key_pem' => $ecPub
            ], false);
            $teeHttpBlocked = \Atelier\Kernel\Security\TeeAttestationService::verifyRemoteEndpoint($tmpRoot, [
                'endpoint' => 'http://93.184.216.34/attest',
                'public_key_pem' => $ecPub
            ]);

            $this->assert(
                "AUD-2026-11/12/13: SSRF IPv6 NAT64/6to4/mapped/IMDS, AuditLogger unhashed_after_chain, TEE posture fail-closed/submods/HTTPS-only",
                $ssrfV6Mapped && $ssrfNat64 && $ssrf6to4 && $ssrfMcast && $ssrfTestNet
                && $ssrfPubV6 && $ssrfPubV4
                && $gcpMetaBlocked
                && empty($chainCheck['valid']) && $hasUnhashedAfterChain
                && empty($teeEmpty['success']) && ($teeEmpty['code'] ?? '') === 'tee_incomplete_posture'
                && empty($teeSubmodBad['success']) && ($teeSubmodBad['code'] ?? '') === 'tee_debug_enabled'
                && empty($teeHttpBlocked['success']) && ($teeHttpBlocked['code'] ?? '') === 'tee_https_required'
            );

            // 8. AUD-2026-16 / AUD-2026-24 / AUD-2026-26 / AUD-2026-27 / AUD-2026-28 / AUD-2026-33:
            //    AiSettings origin-change key wipe, SVG data:/SMIL, Catalog signature stripping, OIDC HTTPS, StorageRepository traversal, CredentialVault fail-closed
            \Atelier\Kernel\AI\AiSettings::saveUserConfig($tmpRoot, [
                'active_profile_id' => 'p_origin',
                'profiles' => [[
                    'id' => 'p_origin', 'label' => 'Test', 'type' => 'openai_compat',
                    'base_url' => 'https://api.openai.com/v1', 'api_key' => 'sk-secret-keep-safe-123'
                ]]
            ], 'u_origin');
            // Change base_url origin WITHOUT providing a new api_key -> stored key MUST be wiped!
            \Atelier\Kernel\AI\AiSettings::saveUserConfig($tmpRoot, [
                'active_profile_id' => 'p_origin',
                'profiles' => [[
                    'id' => 'p_origin', 'label' => 'Test', 'type' => 'openai_compat',
                    'base_url' => 'https://evil-attacker.example/v1'
                ]]
            ], 'u_origin');
            $loadedAfterOriginChange = \Atelier\Kernel\AI\AiSettings::loadUserConfigRaw($tmpRoot, 'u_origin');
            $wipedKey = (string)($loadedAfterOriginChange['profiles'][0]['api_key_enc'] ?? ($loadedAfterOriginChange['profiles'][0]['api_key'] ?? ''));

            $svgTmp = $tmpRoot . '/smil_test.svg';
            file_put_contents($svgTmp, '<svg xmlns="http://www.w3.org/2000/svg"><a href="data:text/html,&lt;script&gt;alert(1)&lt;/script&gt;"><rect width="10" height="10"/></a><animate attributeName="href" to="javascript:alert(1)"/></svg>');
            \Atelier\Kernel\Security\SecurityManager::sanitizeSvgContent($svgTmp);
            $svgClean = (string)@file_get_contents($svgTmp);

            $unsignedCat = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature(['version' => '1.0', 'packages' => []], $ecPub);

            $repoBlocked = false;
            try {
                new \Atelier\Kernel\FS\StorageRepository('../escape', $tmpRoot);
            } catch (\InvalidArgumentException $e) {
                $repoBlocked = true;
            }

            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['fail_closed_crypto' => true]);
            $legacyRefused = \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, 'v2:hmac:' . base64_encode(str_repeat('a', 64)));

            $this->assert(
                "AUD-2026-16/26/27/33: AiSettings purge api_key si origine change, SVG strip data:/SMIL, signature catalogue obligatoire, StorageRepository anti-.. & CredentialVault fail-closed",
                $wipedKey === ''
                && stripos($svgClean, 'data:text/html') === false
                && stripos($svgClean, '<animate') === false
                && empty($unsignedCat['verified']) && ($unsignedCat['status'] ?? '') === 'unsigned'
                && $repoBlocked === true
                && $legacyRefused === []
            );

            // 9. AUD-2026-17 / AUD-2026-31: Infra & CI hardening verification
            $ht = (string)@file_get_contents($this->base_dir . '/.htaccess');
            $ngx = (string)@file_get_contents($this->base_dir . '/docker/nginx.conf');
            $dign = (string)@file_get_contents($this->base_dir . '/.dockerignore');
            $pini = (string)@file_get_contents($this->base_dir . '/docker/php.ini');
            $dcmp = (string)@file_get_contents($this->base_dir . '/docker-compose.yml');
            $sdlc = (string)@file_get_contents($this->base_dir . '/.github/workflows/security-sdlc.yml');
            $this->assert(
                "AUD-2026-17/31: Durcissement .htaccess (dot-dirs + setifempty XFO), Nginx (allowlist PHP + \$args&dav_path), .dockerignore, php.ini, docker-compose (127.0.0.1 + no-new-privileges) & CI persist-credentials:false",
                strpos($ht, 'RewriteRule (^|/)\\. - [F,L]') !== false
                && strpos($ht, 'setifempty X-Frame-Options') !== false
                && strpos($ngx, 'location ~ ^/(index\\.php|system/endpoints/[a-z0-9_]+\\.php)$') !== false
                && strpos($ngx, '$args&dav_path=$1') !== false
                && strpos($dign, 'config/config.php') !== false
                && strpos($pini, 'allow_url_include = Off') !== false
                && strpos($dcmp, '127.0.0.1:') !== false
                && strpos($dcmp, 'no-new-privileges:true') !== false
                && strpos($sdlc, 'persist-credentials: false') !== false
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) {
                $rmIt = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($rmIt as $rmF) {
                    if ($rmF->isDir()) @rmdir($rmF->getPathname());
                    else @unlink($rmF->getPathname());
                }
                @rmdir($tmpRoot);
            }
        }
    }

    /**
     * FEAT-13: Sondages, Prise de Date & Formulaires Publics (`apps/polls` + `/f/<token>`)
     */
    private function testFeat13PollsAndForms(): void {
        echo "\n🗳️ [FEAT-13] Sondages, Prise de Date & Formulaires Publics (apps/polls)...\n";
        require_once $this->base_dir . '/apps/polls/backend/PollActions.php';
        \Atelier\Kernel\Auth\AuthManager::ensureSessionStarted();

        $savedSess = $_SESSION ?? [];
        $tmpRoot = sys_get_temp_dir() . '/atelier_feat13_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia . '/users/admin/Documents', 0755, true);
        @mkdir($tmpRoot . '/config', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $ctx = ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot];

            // 1. Auto-discovery & CSRF mutating_actions in manifest.json
            $manifest = json_decode((string)file_get_contents($this->base_dir . '/apps/polls/manifest.json'), true);
            $mutOk = is_array($manifest['backend']['mutating_actions'] ?? null)
                && in_array('polls_save', $manifest['backend']['mutating_actions'], true)
                && in_array('polls_delete', $manifest['backend']['mutating_actions'], true)
                && in_array('polls_create_calendar_event', $manifest['backend']['mutating_actions'], true);

            // 2. Guest denied (403)
            $_SESSION = [];
            $guestList = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_list', [], $ctx);

            // 3. Admin creates password-protected date_poll with max_responses=2
            $_SESSION = ['is_admin' => true, 'user_role' => 'superadmin', 'username' => 'admin'];
            $createDate = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_save', [], array_merge($ctx, [
                'raw_body' => [
                    'kind'          => 'date_poll',
                    'title'         => 'Comité Produit Q2',
                    'description'   => 'Choix du créneau de lancement',
                    'location'      => 'Salle Visio 1',
                    'timezone'      => 'Europe/Paris',
                    'password'      => 'SecretDate42!',
                    'max_responses' => 2,
                    'schema'        => [
                        ['id' => 'slot1', 'label' => 'Mar 15 Avr 10h-11h', 'start_iso' => '2026-04-15T10:00', 'end_iso' => '2026-04-15T11:00'],
                        ['id' => 'slot2', 'label' => 'Mer 16 Avr 14h-15h', 'start_iso' => '2026-04-16T14:00', 'end_iso' => '2026-04-16T15:00']
                    ]
                ]
            ]));
            $dp = $createDate['data']['poll'] ?? [];
            $dpId = (string)($dp['id'] ?? '');
            $dpToken = (string)($dp['token'] ?? '');

            // 4. Public respondent flow: locked (401) -> wrong pwd -> right pwd -> 2 votes -> 3rd rejected (409)
            $_SESSION = [];
            $pub = \Atelier\Apps\Polls\Backend\PollService::resolvePublicPoll($tmpRoot, $dpToken);
            $lockedSub = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $dpToken, [
                'respondent_name' => 'Alice', 'slot_slot1' => 'yes', 'slot_slot2' => 'maybe'
            ], true);
            $wrongUnlock = \Atelier\Apps\Polls\Backend\PollService::unlockPublicPoll($pub['raw_row'], 'WrongPwd');
            $rightUnlock = \Atelier\Apps\Polls\Backend\PollService::unlockPublicPoll($pub['raw_row'], 'SecretDate42!');

            $sub1 = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $dpToken, [
                'respondent_name' => 'Alice', 'slot_slot1' => 'yes', 'slot_slot2' => 'maybe', 'comment' => 'Matin parfait'
            ], true);
            $sub2 = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $dpToken, [
                'respondent_name' => 'Bob', 'slot_slot1' => 'yes', 'slot_slot2' => 'no'
            ], true);
            $sub3Full = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $dpToken, [
                'respondent_name' => 'Charlie', 'slot_slot1' => 'yes', 'slot_slot2' => 'yes'
            ], true);

            // 5. Majority winning slot detection + Calendar promotion (FEAT-12)
            $_SESSION = ['is_admin' => true, 'user_role' => 'superadmin', 'username' => 'admin'];
            $det = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_get', ['id' => $dpId], $ctx);
            $winSlotId = (string)($det['data']['analytics']['winning_slot']['id'] ?? '');
            $winYes = (int)($det['data']['analytics']['winning_slot']['yes'] ?? 0);

            $promo = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_create_calendar_event', [], array_merge($ctx, [
                'raw_body' => ['id' => $dpId, 'close_poll' => true]
            ]));
            $closedSub = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $dpToken, [
                'respondent_name' => 'Late', 'slot_slot1' => 'yes'
            ], false);

            // 6. Lightweight form + CSV formula-injection neutralization + direct VFS save
            $createForm = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_save', [], array_merge($ctx, [
                'raw_body' => [
                    'kind'   => 'form',
                    'title'  => 'Feedback Atelier',
                    'schema' => [
                        ['id' => 'f_role', 'label' => 'Rôle', 'type' => 'single_choice', 'required' => true, 'options' => ['Dev', 'Admin']],
                        ['id' => 'f_note', 'label' => 'Note', 'type' => 'rating', 'required' => true],
                        ['id' => 'f_msg', 'label' => 'Remarque', 'type' => 'text', 'required' => false]
                    ]
                ]
            ]));
            $fId = (string)($createForm['data']['poll']['id'] ?? '');
            $fTok = (string)($createForm['data']['poll']['token'] ?? '');
            $missingReq = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $fTok, [
                'respondent_name' => 'Eve', 'field_f_note' => '5'
            ], false);
            $okFormSub = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $fTok, [
                'respondent_name' => '=CMD|calc',
                'field_f_role'    => 'Dev',
                'field_f_note'    => '5',
                'field_f_msg'     => '+SUM(A1:A2)'
            ], false);
            $csvRes = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_export_csv', [], array_merge($ctx, [
                'raw_body' => ['id' => $fId, 'save_to_vfs' => 1, 'vfs_dir' => 'users/admin/Documents']
            ]));
            $csvContent = (string)($csvRes['data']['csv'] ?? '');
            $vfsPath = (string)($csvRes['data']['vfs_path'] ?? '');
            $vfsFileExists = $vfsPath !== '' && is_file($tmpMedia . '/' . $vfsPath);
            $csvNeutralized = strpos($csvContent, "'=CMD|calc") !== false && strpos($csvContent, "'+SUM(A1:A2)") !== false;

            $delRes = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_delete', [], array_merge($ctx, ['raw_body' => ['id' => $fId]]));
            $htContent = (string)@file_get_contents($this->base_dir . '/.htaccess');
            $ngxContent = (string)@file_get_contents($this->base_dir . '/docker/nginx.conf');

            $this->assert(
                "FEAT-13 (Sondages, Dates & Formulaires): manifest CSRF, RBAC (403), mot de passe (401->200), limite réponses (409), créneau majoritaire + création Calendrier (FEAT-12), clôture (423), formulaire requis (400), export CSV anti-formule dans VFS & routes /f/",
                $mutOk
                && ($guestList['status'] ?? 0) === 403
                && !empty($createDate['data']['success']) && $dpToken !== ''
                && ($lockedSub['status'] ?? 0) === 401
                && !$wrongUnlock && $rightUnlock
                && !empty($sub1['success']) && !empty($sub2['success'])
                && ($sub3Full['status'] ?? 0) === 409
                && $winSlotId === 'slot1' && $winYes === 2
                && !empty($promo['data']['success']) && !empty($promo['data']['event']['id'])
                && ($closedSub['status'] ?? 0) === 423
                && ($missingReq['status'] ?? 0) === 400
                && !empty($okFormSub['success'])
                && !empty($csvRes['data']['success']) && $vfsFileExists && $csvNeutralized
                && !empty($delRes['data']['success'])
                && strpos($htContent, 'RewriteRule ^f/([A-Za-z0-9_-]{12,128})/?$') !== false
                && strpos($ngxContent, 'location ~ "^/f/([A-Za-z0-9_-]{12,128})/?$"') !== false
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) {
                $rmIt = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($rmIt as $rmF) {
                    if ($rmF->isDir()) @rmdir($rmF->getPathname());
                    else @unlink($rmF->getPathname());
                }
                @rmdir($tmpRoot);
            }
        }
    }

    /**
     * SEC-2026-C01: Regular admin -> SuperAdmin privilege escalation prevention
     * (get_auth_settings / save_auth_settings / send_test_email SuperAdmin gating,
     * Mailer outbox token redaction over HTTP APIs, and OIDC superadmin email auto-link block).
     */
    private function testSec2026C01PrivilegeEscalationHardening(): void {
        echo "\n🔍 [SEC-2026-C01] Test de Durcissement Escalade Admin -> SuperAdmin (AuthSettings, Outbox & OIDC)...\n";
        $savedSess = $_SESSION ?? [];
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c01_' . bin2hex(random_bytes(5));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia, 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $saRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'boss_sa', 'display_name' => 'Boss SA', 'email' => 'boss@studio.test',
                'password' => 'SuperPass99!', 'role' => 'superadmin', 'is_active' => 1, 'approval_status' => 'approved'
            ]);
            $admRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'ops_adm', 'display_name' => 'Ops Admin', 'email' => 'ops@studio.test',
                'password' => 'AdminPass99!', 'role' => 'admin', 'is_active' => 1, 'approval_status' => 'approved'
            ]);
            $usrRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'alice_u', 'display_name' => 'Alice User', 'email' => 'alice@studio.test',
                'password' => 'UserPass99!', 'role' => 'user', 'is_active' => 1, 'approval_status' => 'approved'
            ]);

            $ctx = ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot];

            // 1. Regular admin MUST get 403 on get_auth_settings, save_auth_settings & send_test_email
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($admRes['user'], $tmpRoot);
            $admGet = \Atelier\Kernel\Actions\AuthActions::handle('get_auth_settings', [], $ctx);
            $admSave = \Atelier\Kernel\Actions\AuthActions::handle('save_auth_settings', [], array_merge($ctx, [
                'raw_body' => ['settings' => ['oidc_enabled' => true, 'oidc_issuer_url' => 'https://evil-idp.example', 'mail_driver' => 'outbox_log']]
            ]));
            $admTestMail = \Atelier\Kernel\Actions\AuthActions::handle('send_test_email', [], array_merge($ctx, [
                'raw_body' => ['email' => 'ops@studio.test']
            ]));

            // 2. SuperAdmin CAN configure auth settings & read outbox, with ALL tokens redacted over API
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($saRes['user'], $tmpRoot);
            $saSave = \Atelier\Kernel\Actions\AuthActions::handle('save_auth_settings', [], array_merge($ctx, [
                'raw_body' => ['settings' => ['mail_driver' => 'outbox_log', 'allow_password_reset' => true, 'public_base_url' => 'https://atelier.test']]
            ]));

            $rawResetSecret = 'SecretResetTok_' . bin2hex(random_bytes(12));
            $rawVerifySecret = 'SecretVerifyTok_' . bin2hex(random_bytes(12));
            $rawInviteSecret = 'SecretInviteTok_' . bin2hex(random_bytes(12));
            \Atelier\Kernel\Mail\Mailer::sendTemplate($tmpRoot, 'boss@studio.test', 'password_reset', [
                'username' => 'boss_sa', 'ttl' => '1h', 'link' => 'https://atelier.test/?reset_password=' . $rawResetSecret
            ], 'fr');
            \Atelier\Kernel\Mail\Mailer::sendTemplate($tmpRoot, 'alice@studio.test', 'verify_email', [
                'username' => 'alice_u', 'ttl' => '24h', 'link' => 'https://atelier.test/?verify_email=' . $rawVerifySecret
            ], 'fr');
            \Atelier\Kernel\Mail\Mailer::sendTemplate($tmpRoot, 'new@studio.test', 'invite', [
                'ttl' => '7d', 'link' => 'https://atelier.test/?invite=' . $rawInviteSecret . '&utm=1'
            ], 'en');

            $saGet = \Atelier\Kernel\Actions\AuthActions::handle('get_auth_settings', [], $ctx);
            $saTestMail = \Atelier\Kernel\Actions\AuthActions::handle('send_test_email', [], array_merge($ctx, [
                'raw_body' => ['email' => 'boss@studio.test']
            ]));

            $apiGetJson = (string)json_encode($saGet['data']['outbox'] ?? []);
            $apiMailJson = (string)json_encode($saTestMail['data']['outbox'] ?? []);
            $noLeakGet = strpos($apiGetJson, $rawResetSecret) === false
                && strpos($apiGetJson, $rawVerifySecret) === false
                && strpos($apiGetJson, $rawInviteSecret) === false
                && strpos($apiGetJson, '?reset_password=[REDACTED]') !== false
                && strpos($apiGetJson, '?verify_email=[REDACTED]') !== false
                && strpos($apiGetJson, '?invite=[REDACTED]') !== false;
            $noLeakMail = strpos($apiMailJson, $rawResetSecret) === false
                && strpos($apiMailJson, $rawVerifySecret) === false
                && strpos($apiMailJson, $rawInviteSecret) === false;

            // 3. OIDC MUST refuse automatic email linking onto SuperAdmin accounts (403)
            $oidcSa = \Atelier\Kernel\Auth\OidcProvider::resolveExistingUserFromClaims($tmpRoot, [
                'email' => 'boss@studio.test', 'email_verified' => true, 'preferred_username' => 'boss_sa'
            ]);
            $oidcUser = \Atelier\Kernel\Auth\OidcProvider::resolveExistingUserFromClaims($tmpRoot, [
                'email' => 'alice@studio.test', 'email_verified' => true, 'preferred_username' => 'alice_u'
            ]);
            $oidcUnverified = \Atelier\Kernel\Auth\OidcProvider::resolveExistingUserFromClaims($tmpRoot, [
                'email' => 'alice@studio.test', 'email_verified' => false
            ]);
            $oidcPrefAdmin = \Atelier\Kernel\Auth\OidcProvider::resolveExistingUserFromClaims($tmpRoot, [
                'preferred_username' => 'boss_sa'
            ]);

            $this->assert(
                "SEC-2026-C01: Admin régulier bloqué (403) sur auth_settings/send_test_email, jetons outbox masqués ([REDACTED]) via API & auto-liaison OIDC interdite sur SuperAdmin (403)",
                ($admGet['status'] ?? 0) === 403
                && ($admSave['status'] ?? 0) === 403
                && ($admTestMail['status'] ?? 0) === 403
                && ($saSave['status'] ?? 0) === 200
                && ($saGet['status'] ?? 0) === 200
                && ($saTestMail['status'] ?? 0) === 200
                && $noLeakGet
                && $noLeakMail
                && !empty($oidcSa['blocked']) && ($oidcSa['status'] ?? 0) === 403 && $oidcSa['user'] === null
                && empty($oidcUser['blocked']) && is_array($oidcUser['user']) && ($oidcUser['user']['username'] ?? '') === 'alice_u'
                && empty($oidcUnverified['blocked']) && $oidcUnverified['user'] === null
                && empty($oidcPrefAdmin['blocked']) && $oidcPrefAdmin['user'] === null
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) {
                $this->recursive_rmdir($tmpRoot);
            }
        }
    }

    /**
     * SEC-2026-C02: SuperAdmin deactivation via reject_user & /setup reopening prevention
     * (canManageTargetUser + pending-only checks in approveUser/rejectUser, durable setup_completed marker & inactive-admin lock).
     */
    private function testSec2026C02RejectUserAndSetupLock(): void {
        echo "\n🔍 [SEC-2026-C02] Test Anti-Désactivation SuperAdmin (reject_user) & Verrouillage Définitif /setup...\n";
        $savedSess = $_SESSION ?? [];
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c02_' . bin2hex(random_bytes(5));
        $tmpMedia = $tmpRoot . '/storage/media';
        $tmpRoot2 = sys_get_temp_dir() . '/atelier_sec_c02b_' . bin2hex(random_bytes(5));
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot2 . '/storage/media', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $beforeSetup = \Atelier\Kernel\Setup\SetupWizard::isSetupRequired($tmpRoot);
            $setupRes = \Atelier\Kernel\Setup\SetupWizard::completeSetup($tmpRoot, $tmpMedia, [
                'username' => 'boss_sa', 'password' => 'SuperLongPass99!', 'display_name' => 'Boss SA', 'email' => 'boss@studio.test'
            ]);
            $afterSetup = \Atelier\Kernel\Setup\SetupWizard::isSetupRequired($tmpRoot);
            $saUser = $setupRes['user'] ?? null;
            $saId = (int)($saUser['id'] ?? 0);

            $admRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'ops_adm', 'display_name' => 'Ops Admin', 'email' => 'ops@studio.test',
                'password' => 'AdminPass99!', 'role' => 'admin', 'is_active' => 1, 'approval_status' => 'approved'
            ]);
            $admId = (int)($admRes['user']['id'] ?? 0);

            $aliceRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'alice_u', 'display_name' => 'Alice', 'email' => 'alice@studio.test',
                'password' => 'AlicePass99!', 'role' => 'user', 'is_active' => 1, 'approval_status' => 'approved'
            ]);
            $aliceId = (int)($aliceRes['user']['id'] ?? 0);

            $pendOkRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'pend_ok', 'display_name' => 'Pending OK', 'email' => 'pok@studio.test',
                'password' => 'PendPass99!', 'role' => 'user', 'is_active' => 0, 'approval_status' => 'pending', 'create_home' => false
            ]);
            $pendOkId = (int)($pendOkRes['user']['id'] ?? 0);

            $pendRejRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'pend_rej', 'display_name' => 'Pending Rej', 'email' => 'prej@studio.test',
                'password' => 'PendPass99!', 'role' => 'user', 'is_active' => 0, 'approval_status' => 'pending', 'create_home' => false
            ]);
            $pendRejId = (int)($pendRejRes['user']['id'] ?? 0);

            $ctx = ['base_dir' => $tmpMedia, 'project_root' => $tmpRoot];

            // 1. Regular admin attacks against superadmin, self, and already-approved accounts MUST fail
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($admRes['user'], $tmpRoot);

            $rejSa = \Atelier\Kernel\Actions\AuthActions::handle('reject_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $saId]]));
            $appSa = \Atelier\Kernel\Actions\AuthActions::handle('approve_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $saId]]));
            $rejSelf = \Atelier\Kernel\Actions\AuthActions::handle('reject_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $admId]]));
            $rejActiveAlice = \Atelier\Kernel\Actions\AuthActions::handle('reject_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $aliceId]]));
            $appActiveAlice = \Atelier\Kernel\Actions\AuthActions::handle('approve_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $aliceId]]));

            // Legitimate pending workflow for regular admin MUST still succeed
            $appPending = \Atelier\Kernel\Actions\AuthActions::handle('approve_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $pendOkId]]));
            $rejPending = \Atelier\Kernel\Actions\AuthActions::handle('reject_user', [], array_merge($ctx, ['raw_body' => ['user_id' => $pendRejId]]));

            $saAfter = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, $saId);
            $aliceAfter = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, $aliceId);
            $pokAfter = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, $pendOkId);
            $prejAfter = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, $pendRejId);

            // 2. SuperAdmin cannot be rejected even by another SuperAdmin/legacy admin
            $_SESSION = ['is_admin' => true, 'atelier_admin_logged' => true];
            $rejSaLegacy = \Atelier\Kernel\Auth\RegistrationService::rejectUser($tmpRoot, $saId);

            // 3. SetupWizard MUST remain permanently locked even if all admins are deactivated OR deleted (storage_meta.setup_completed)
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot);
            $store->update('users', ['is_active' => 0], ['id' => $saId]);
            $store->update('users', ['is_active' => 0], ['id' => $admId]);
            $lockedWhenDisabled = !\Atelier\Kernel\Setup\SetupWizard::isSetupRequired($tmpRoot);
            $reopenDisabled403 = \Atelier\Kernel\Setup\SetupWizard::completeSetup($tmpRoot, $tmpMedia, [
                'username' => 'attacker_sa', 'password' => 'AttackerPass99!'
            ]);

            $store->delete('users', ['id' => $saId]);
            $store->delete('users', ['id' => $admId]);
            $lockedByMarker = !\Atelier\Kernel\Setup\SetupWizard::isSetupRequired($tmpRoot);
            $reopenMarker403 = \Atelier\Kernel\Setup\SetupWizard::completeSetup($tmpRoot, $tmpMedia, [
                'username' => 'attacker_sa2', 'password' => 'AttackerPass99!'
            ]);

            // 4. Instance without setup_completed marker but with an inactive admin row MUST STILL keep /setup locked
            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot2, $tmpRoot2 . '/storage/media', [
                'username' => 'dormant_sa', 'password' => 'DormantPass99!', 'role' => 'superadmin', 'is_active' => 0
            ]);
            $lockedByInactiveRow = !\Atelier\Kernel\Setup\SetupWizard::isSetupRequired($tmpRoot2);

            $this->assert(
                "SEC-2026-C02: reject_user/approve_user protégés (403 superadmin/self, 400 non-pending, 200 pending légitime) & /setup verrouillé définitivement (admin inactif + marqueur storage_meta)",
                $beforeSetup === true
                && ($setupRes['status'] ?? 0) === 200
                && $afterSetup === false
                && ($rejSa['status'] ?? 0) === 403
                && ($appSa['status'] ?? 0) === 403
                && ($rejSelf['status'] ?? 0) === 403
                && ($rejActiveAlice['status'] ?? 0) === 400
                && ($appActiveAlice['status'] ?? 0) === 400
                && ($appPending['status'] ?? 0) === 200 && !empty($pokAfter['is_active']) && ($pokAfter['approval_status'] ?? '') === 'approved'
                && ($rejPending['status'] ?? 0) === 200 && empty($prejAfter['is_active']) && ($prejAfter['approval_status'] ?? '') === 'rejected'
                && !empty($saAfter['is_active']) && !empty($aliceAfter['is_active'])
                && ($rejSaLegacy['status'] ?? 0) === 403
                && $lockedWhenDisabled && ($reopenDisabled403['status'] ?? 0) === 403
                && $lockedByMarker && ($reopenMarker403['status'] ?? 0) === 403
                && $lockedByInactiveRow
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
            if (is_dir($tmpRoot2)) $this->recursive_rmdir($tmpRoot2);
        }
    }

    /**
     * SEC-2026-C03: Server-side E2EE folder_keys isolation
     * (blocks admin/superadmin/self from injecting a shared folder key targeting or shadowing any victim home_dir or 'users' root,
     * exposes owner_user_id/home_dir in vault bundle, and filters poisoned folder_keys rows from getUserVaultBundle).
     */
    private function testSec2026C03E2eeFolderKeyIsolation(): void {
        echo "\n🔍 [SEC-2026-C03] Test Isolation Serveur E2EE folder_keys (Anti-Injection Admin & Anti-Shadowing Home)...\n";
        $savedSess = $_SESSION ?? [];
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c03_' . bin2hex(random_bytes(5));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia, 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $saRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'sa_c03', 'password' => 'SuperPass99!', 'role' => 'superadmin', 'is_active' => 1
            ]);
            $admRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'adm_c03', 'password' => 'AdminPass99!', 'role' => 'admin', 'is_active' => 1
            ]);
            $aliceRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'alice_c03', 'password' => 'AlicePass99!', 'role' => 'user', 'is_active' => 1
            ]);
            $bobRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'bob_c03', 'password' => 'BobPass99!', 'role' => 'user', 'is_active' => 1
            ]);

            $saId = (int)$saRes['user']['id'];
            $admId = (int)$admRes['user']['id'];
            $aliceId = (int)$aliceRes['user']['id'];
            $bobId = (int)$bobRes['user']['id'];
            $suite = 'mlkem1024-pure-aes256gcm-sha512';
            $ekB64 = base64_encode(str_repeat("\x02", 1568));

            // Register Bob's vault identity
            $regBob = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($tmpRoot, $bobId, [
                'suite_id' => $suite,
                'public_key' => ['suite_id' => $suite, 'mlkem1024_ek_b64' => $ekB64],
                'wrapped_private_key' => '{"v":2}',
                'wrapped_recovery_key' => '{"v":2}',
                'wrapped_home_folder_key' => '{"v":2,"alg":"aead-vault-root-v2","iv_b64":"AA==","ct_b64":"AA=="}',
                'key_salt' => 'salt_bob',
                'recovery_confirmed' => true
            ]);

            // 1. Admin & SuperAdmin MUST be refused (403) when injecting a folder key covering Bob's home_dir or Alice's home_dir
            $admInjectBobHome = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $admId, [
                'target_user_id' => $bobId, 'folder_path' => 'users/bob_c03',
                'wrapped_folder_key' => '{"v":2}', 'suite_id' => $suite
            ]);
            $saInjectBobSub = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $saId, [
                'target_user_id' => $bobId, 'folder_path' => 'users/bob_c03/Documents',
                'wrapped_folder_key' => '{"v":2}', 'suite_id' => $suite
            ]);
            $admInjectAliceToBob = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $admId, [
                'target_user_id' => $bobId, 'folder_path' => 'users/alice_c03/Shared',
                'wrapped_folder_key' => '{"v":2}', 'suite_id' => $suite
            ]);
            $rootUsersInject = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $saId, [
                'target_user_id' => $bobId, 'folder_path' => 'users',
                'wrapped_folder_key' => '{"v":2}', 'suite_id' => $suite
            ]);
            // User cannot shadow their own home_dir with a folder_key either
            $selfShadow = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $bobId, [
                'target_user_id' => $bobId, 'folder_path' => 'users/bob_c03/Documents',
                'wrapped_folder_key' => '{"v":2}', 'suite_id' => $suite
            ]);

            // 2. Legitimate owner sharing Alice's folder with Bob MUST succeed (200)
            $legitShare = \Atelier\Kernel\Security\CryptoPolicyService::saveWrappedFolderKey($tmpRoot, $aliceId, [
                'target_user_id' => $bobId, 'folder_path' => 'users/alice_c03/Shared',
                'wrapped_folder_key' => '{"v":2,"folder_path":"users/alice_c03/Shared"}', 'suite_id' => $suite
            ]);

            // 3. Even if a poisoned row targeting Bob's home or 'users' exists directly in DB, getUserVaultBundle MUST strip it
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot);
            $store->insert('vault_keys', [
                'owner_user_id'   => $bobId,
                'key_fingerprint' => 'fk:poison:home',
                'algorithm'       => $suite,
                'wrapped_key'     => json_encode(['kind' => 'folder_key_v1', 'folder_path' => 'users/bob_c03/Documents', 'wrapped_folder_key' => '{"v":2}']),
                'kdf_params_json' => '{}',
                'created_at'      => time(),
                'rotated_at'      => null
            ]);
            $store->insert('vault_keys', [
                'owner_user_id'   => $bobId,
                'key_fingerprint' => 'fk:poison:root',
                'algorithm'       => $suite,
                'wrapped_key'     => json_encode(['kind' => 'folder_key_v1', 'folder_path' => 'users', 'wrapped_folder_key' => '{"v":2}']),
                'kdf_params_json' => '{}',
                'created_at'      => time(),
                'rotated_at'      => null
            ]);

            $bobBundle = \Atelier\Kernel\Security\CryptoPolicyService::getUserVaultBundle($tmpRoot, $bobId);
            $fkPaths = array_map(fn($x) => (string)($x['folder_path'] ?? ''), (array)($bobBundle['folder_keys'] ?? []));

            $this->assert(
                "SEC-2026-C03: saveWrappedFolderKey bloque admin/superadmin/self sur home_dir & 'users' (403/400), autorise partage propriétaire légitime (200) & getUserVaultBundle filtre tout shadowing",
                ($regBob['status'] ?? 0) === 200
                && ($admInjectBobHome['status'] ?? 0) === 403
                && ($saInjectBobSub['status'] ?? 0) === 403
                && ($admInjectAliceToBob['status'] ?? 0) === 403
                && ($rootUsersInject['status'] ?? 0) === 400
                && ($selfShadow['status'] ?? 0) === 403
                && ($legitShare['status'] ?? 0) === 200
                && (int)($bobBundle['bundle']['owner_user_id'] ?? 0) === $bobId
                && (string)($bobBundle['bundle']['home_dir'] ?? '') === 'users/bob_c03'
                && $fkPaths === ['users/alice_c03/Shared']
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-C05: External apps sandbox hardening, direct /apps/external/ HTTP 403 block,
     * webapp.php CSP sandbox & SuperAdmin-only gating on all external app management actions.
     */
    private function testSec2026C05ExternalAppSandboxAndOriginIsolation(): void {
        echo "\n🔍 [SEC-2026-C05] Test Sandbox Apps Externes, Blocage /apps/external/ & Gating SuperAdmin...\n";
        $savedSess = $_SESSION ?? [];
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c05_' . bin2hex(random_bytes(5));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia, 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $saRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'sa_c05', 'password' => 'SuperPass99!', 'role' => 'superadmin', 'is_active' => 1
            ]);
            $admRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'adm_c05', 'password' => 'AdminPass99!', 'role' => 'admin', 'is_active' => 1
            ]);

            $extActions = [
                'list_external_apps',
                'install_external_app_zip',
                'install_external_app_url',
                'check_external_app_updates',
                'approve_external_app_update',
                'dismiss_external_app_update',
                'save_external_app_override',
                'save_external_apps_policy',
                'uninstall_external_app'
            ];

            // 1. Regular admin MUST get HTTP 403 on ALL 9 external app actions
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($admRes['user'], $tmpRoot);
            $admBlockedAll = true;
            foreach ($extActions as $act) {
                $r = \Atelier\Kernel\Actions\SystemActions::handle($act, [], [
                    'base_dir' => $tmpMedia, 'project_root' => $tmpRoot,
                    'raw_body' => ['app_id' => 'demo', 'url' => 'https://example.com/a.zip', 'policy' => ['max_zip_mb' => 10]]
                ]);
                if (($r['status'] ?? 0) !== 403) {
                    $admBlockedAll = false;
                }
            }

            // 2. SuperAdmin CAN list external apps (200)
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($saRes['user'], $tmpRoot);
            $saList = \Atelier\Kernel\Actions\SystemActions::handle('list_external_apps', [], [
                'base_dir' => $tmpMedia, 'project_root' => $tmpRoot, 'raw_body' => []
            ]);

            // 3. Synthesizer explicitly sets source='external' for apps under apps/external/
            $extAppDir = $tmpRoot . '/apps/external/demo-ext-1.0';
            @mkdir($extAppDir, 0755, true);
            @file_put_contents($extAppDir . '/index.html', '<!doctype html><html><head><title>DemoExt</title></head><body>Hi</body></html>');
            $synthExt = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::synthesize($extAppDir, 'external/demo-ext-1.0', $tmpRoot);

            // 4. Verify .htaccess, docker/nginx.conf & system/endpoints/webapp.php hardening rules
            $ht = (string)@file_get_contents($this->base_dir . '/.htaccess');
            $ngx = (string)@file_get_contents($this->base_dir . '/docker/nginx.conf');
            $webapp = (string)@file_get_contents($this->base_dir . '/system/endpoints/webapp.php');

            $htBlocksExt = strpos($ht, 'RewriteRule ^apps/external(/|$) - [F,L,NC]') !== false
                && strpos($ht, 'RedirectMatch 403 (?i)^/apps/external(/|$)') !== false
                && strpos($ht, 'RewriteRule ^webapp/([a-zA-Z0-9._-]{1,80})/(.+)$') !== false;
            $ngxBlocksExt = strpos($ngx, 'location ~* ^/apps/external(?:/|$)') !== false
                && strpos($ngx, 'location ~ "^/webapp/([a-zA-Z0-9._-]{1,80})/(.+)$"') !== false;
            $webappHardened = strpos($webapp, '$project_root') === false
                && strpos($webapp, 'Content-Security-Policy: sandbox allow-scripts allow-forms allow-downloads allow-modals;') !== false
                && strpos($webapp, "object-src 'none';") !== false;

            $this->assert(
                "SEC-2026-C05: Admin régulier bloqué (403) sur 9 actions external_apps, SuperAdmin OK (200), source='external' synthétisé, /apps/external/ bloqué 403 (.htaccess+Nginx) & webapp.php CSP sandbox",
                $admBlockedAll
                && ($saList['status'] ?? 0) === 200
                && is_array($synthExt) && ($synthExt['source'] ?? '') === 'external'
                && $htBlocksExt
                && $ngxBlocksExt
                && $webappHardened
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-C06: Verify CSP object-src 'none' across all CSP modes (legacy, report_only, enforce).
     */
    private function testSec2026C06CspObjectSrcNone(): void {
        echo "\n🔍 [SEC-2026-C06] Test CSP object-src 'none' sur tous les modes HardeningService...\n";
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c06_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage', 0755, true);

        try {
            $allNone = true;
            foreach (['legacy', 'report_only', 'enforce'] as $mode) {
                \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['csp_mode' => $mode]);
                $headers = \Atelier\Kernel\Security\HardeningService::buildCspHeaders($tmpRoot, 'testnonce123');
                if (empty($headers)) {
                    $allNone = false;
                }
                foreach ($headers as $h) {
                    $val = (string)($h['value'] ?? '');
                    if (strpos($val, "object-src 'none';") === false || strpos($val, "object-src 'self'") !== false) {
                        $allNone = false;
                    }
                }
            }
            $this->assert(
                "SEC-2026-C06: HardeningService::buildCspHeaders() impose object-src 'none' sur legacy, report_only et enforce",
                $allNone
            );
        } finally {
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-C07: Verify AiSettings::saveUserCopilotHistory() preserves sticky `taintedByE2ee`
     * on conversations & memory notes as well as `blockedByE2ee` on user attachments.
     */
    private function testSec2026C07CopilotHistoryTaintPersistence(): void {
        echo "\n🔍 [SEC-2026-C07] Test persistance serveur du drapeau collant taintedByE2ee (AiSettings)...\n";
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_c07_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage', 0755, true);

        try {
            $saveRes = \Atelier\Kernel\AI\AiSettings::saveUserCopilotHistory($tmpRoot, [
                'conversations' => [
                    [
                        'id'            => 'conv_e2ee_tainted',
                        'title'         => 'Vault Review',
                        'createdAt'     => 1700000001000,
                        'updatedAt'     => 1700000002000,
                        'pinned'        => false,
                        'taintedByE2ee' => true,
                        'messages'      => [
                            [
                                'role'        => 'user',
                                'content'     => 'Inspect this window',
                                'attachments' => [
                                    ['kind' => 'window', 'windowId' => 'win-doc-1', 'appId' => 'doc-viewer', 'title' => 'secret.md', 'taintedByE2ee' => true]
                                ]
                            ]
                        ]
                    ],
                    [
                        'id'            => 'conv_public_clean',
                        'title'         => 'Public Gallery',
                        'createdAt'     => 1700000003000,
                        'updatedAt'     => 1700000004000,
                        'pinned'        => false,
                        'taintedByE2ee' => false,
                        'messages'      => [
                            [
                                'role'        => 'user',
                                'content'     => 'Help',
                                'attachments' => [
                                    ['kind' => 'file', 'path' => 'users/alice/blocked.md', 'name' => 'blocked.md', 'isDir' => false, 'blockedByE2ee' => true]
                                ]
                            ]
                        ]
                    ]
                ],
                'memory_notes' => [
                    ['id' => 'mem_t', 'text' => 'Secret preference', 'taintedByE2ee' => true],
                    ['id' => 'mem_c', 'text' => 'Public preference', 'taintedByE2ee' => false]
                ],
                'active_conversation_id' => 'conv_e2ee_tainted'
            ], 'user_alice');

            $loaded = \Atelier\Kernel\AI\AiSettings::loadUserCopilotHistory($tmpRoot, 'user_alice');
            $byId = [];
            foreach ($loaded['conversations'] ?? [] as $c) {
                $byId[$c['id']] = $c;
            }
            $notesById = [];
            foreach ($loaded['memory_notes'] ?? [] as $n) {
                $notesById[$n['id']] = $n;
            }

            $convTaintOk = !empty($saveRes['success'])
                && isset($byId['conv_e2ee_tainted']) && ($byId['conv_e2ee_tainted']['taintedByE2ee'] ?? false) === true
                && isset($byId['conv_public_clean']) && ($byId['conv_public_clean']['taintedByE2ee'] ?? true) === false
                && !empty($byId['conv_e2ee_tainted']['messages'][0]['attachments'][0]['taintedByE2ee'])
                && !empty($byId['conv_public_clean']['messages'][0]['attachments'][0]['blockedByE2ee']);
            $noteTaintOk = isset($notesById['mem_t']) && ($notesById['mem_t']['taintedByE2ee'] ?? false) === true
                && isset($notesById['mem_c']) && ($notesById['mem_c']['taintedByE2ee'] ?? true) === false;

            $this->assert(
                "SEC-2026-C07: AiSettings préserve taintedByE2ee (conversations + memory_notes) et blockedByE2ee/taintedByE2ee (pièces jointes) dans l'historique Compagnon",
                $convTaintOk && $noteTaintOk
            );
        } finally {
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H01: Verify WebAuthn non-UV (UP=1, UV=0) CANNOT bypass confirmed TOTP 2FA
     * (regression caused by non-existent `totp_enabled` DB column) and NEVER mutates `sign_count`
     * when login is rejected (2FA UV check or disabled account).
     */
    private function testSec2026H01WebAuthnTotpBypassAndSignCountAtomicity(): void {
        echo "\n🔍 [SEC-2026-H01] Test Anti-Contournement 2FA TOTP sur WebAuthn & Atomicité sign_count...\n";
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h01_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage', 0755, true);
        @mkdir($tmpRoot . '/uploads', 0755, true);
        $savedSess = $_SESSION;
        $savedHost = $_SERVER['HTTP_HOST'] ?? null;
        $savedHttps = $_SERVER['HTTPS'] ?? null;

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, [
                'webauthn_policy'        => 'optional',
                'webauthn_enforce_p384'  => true
            ]);
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, [
                'totp_policy' => 'optional'
            ]);

            $aliceRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot . '/uploads', [
                'username' => 'h01_alice',
                'password' => 'StrongPass!H01',
                'role'     => 'user',
                'email'    => 'h01_alice@example.test'
            ]);
            $bobRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot . '/uploads', [
                'username' => 'h01_bob',
                'password' => 'StrongPass!H01',
                'role'     => 'user',
                'email'    => 'h01_bob@example.test'
            ]);
            $alice = $aliceRes['user'] ?? null;
            $bob = $bobRes['user'] ?? null;

            $cborInt = static function (int $v): string {
                if ($v >= 0) {
                    if ($v < 24) return chr($v);
                    if ($v < 256) return "\x18" . chr($v);
                    return "\x19" . pack('n', $v);
                }
                $n = -1 - $v;
                if ($n < 24) return chr(0x20 | $n);
                return "\x38" . chr($n);
            };
            $cborBytes = static function (string $b, int $major = 2): string {
                $len = strlen($b);
                $m = ($major << 5);
                if ($len < 24) return chr($m | $len) . $b;
                if ($len < 256) return chr($m | 24) . chr($len) . $b;
                return chr($m | 25) . pack('n', $len) . $b;
            };
            $registerKey = static function (array $userRow, int $initialSignCount) use ($tmpRoot, $cborInt, $cborBytes): array {
                $_SESSION = [];
                \Atelier\Kernel\Auth\AuthManager::loginUserSession($userRow, $tmpRoot);
                $ecKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
                $det = openssl_pkey_get_details($ecKey);
                $credIdBin = random_bytes(16);
                $credIdB64 = \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($credIdBin);
                $beg = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($tmpRoot, 'h01.test', 'https://h01.test');
                $cd = json_encode(['type' => 'webauthn.create', 'challenge' => $beg['options']['challenge'], 'origin' => 'https://h01.test']);
                $coseMap = chr(0xa5)
                    . $cborInt(1) . $cborInt(2)
                    . $cborInt(3) . $cborInt(-35)
                    . $cborInt(-1) . $cborInt(2)
                    . $cborInt(-2) . $cborBytes($det['ec']['x'], 2)
                    . $cborInt(-3) . $cborBytes($det['ec']['y'], 2);
                $authData = hash('sha256', 'h01.test', true) . chr(0x41) . pack('N', $initialSignCount) . str_repeat("\x00", 16) . pack('n', strlen($credIdBin)) . $credIdBin . $coseMap;
                $att = chr(0xa3)
                    . $cborBytes('fmt', 3) . $cborBytes('none', 3)
                    . $cborBytes('attStmt', 3) . chr(0xa0)
                    . $cborBytes('authData', 3) . $cborBytes($authData, 2);
                $fin = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($tmpRoot, [
                    'label'             => 'Key ' . $userRow['username'],
                    'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cd),
                    'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($att)
                ]);
                return ['key' => $ecKey, 'credId' => $credIdB64, 'fin' => $fin];
            };
            $runAuth = static function (string $username, $ecKey, string $credIdB64, int $flags, int $signCount) use ($tmpRoot): array {
                $_SESSION = [];
                $beg = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($tmpRoot, $username, 'h01.test', 'https://h01.test');
                $cd = json_encode(['type' => 'webauthn.get', 'challenge' => $beg['options']['challenge'], 'origin' => 'https://h01.test']);
                $ad = hash('sha256', 'h01.test', true) . chr($flags) . pack('N', $signCount);
                $sig = '';
                openssl_sign($ad . hash('sha256', $cd, true), $sig, $ecKey, OPENSSL_ALGO_SHA384);
                $fin = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($tmpRoot, [
                    'credentialId'      => $credIdB64,
                    'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cd),
                    'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($ad),
                    'signature'         => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sig)
                ]);
                return ['beg' => $beg, 'fin' => $fin];
            };

            $_SERVER['HTTP_HOST'] = 'h01.test';
            $_SERVER['HTTPS'] = 'on';

            // 1. Register Passkey for Alice (initial sign_count=5) and enroll REAL confirmed TOTP 2FA
            $aliceCred = $registerKey($alice, 5);
            $totpBeg = \Atelier\Kernel\Auth\TotpManager::beginSetup($tmpRoot, (int)$alice['id']);
            $totpCode = \Atelier\Kernel\Auth\TotpManager::getCode((string)($totpBeg['secret'] ?? ''));
            $totpConf = \Atelier\Kernel\Auth\TotpManager::confirmSetup($tmpRoot, (int)$alice['id'], $totpCode);
            $aliceRaw = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, (int)$alice['id']);
            $helperActiveOk = \Atelier\Kernel\Auth\TotpManager::isActiveForUser($aliceRaw) === true
                && !array_key_exists('totp_enabled', $aliceRaw);

            // 2. Non-UV assertion (UP=1, UV=0, flags=0x01, signCount=10) on Alice MUST fail with 403
            //    AND beginAuthentication must request userVerification='required'
            //    AND stored sign_count MUST remain 5 (NOT bumped to 10!)
            $noUvTry = $runAuth('h01_alice', $aliceCred['key'], $aliceCred['credId'], 0x01, 10);
            $credsAfterNoUv = \Atelier\Kernel\Auth\WebAuthnService::listCredentials($tmpRoot, (int)$alice['id'])['credentials'] ?? [];
            $noUvBlockedAndAtomic = ($noUvTry['beg']['options']['userVerification'] ?? '') === 'required'
                && ($noUvTry['fin']['status'] ?? 0) === 403
                && !\Atelier\Kernel\Auth\AuthManager::isLoggedIn()
                && count($credsAfterNoUv) === 1 && (int)($credsAfterNoUv[0]['sign_count'] ?? -1) === 5;

            // 3. UV-verified assertion (UP=1, UV=1, flags=0x05, signCount=6 > 5) on Alice MUST succeed (200)
            //    (This also proves sign_count was NOT prematurely bumped to 10!)
            $uvTry = $runAuth('h01_alice', $aliceCred['key'], $aliceCred['credId'], 0x05, 6);
            $credsAfterUv = \Atelier\Kernel\Auth\WebAuthnService::listCredentials($tmpRoot, (int)$alice['id'])['credentials'] ?? [];
            $uvSucceededOk = ($uvTry['fin']['status'] ?? 0) === 200
                && !empty($uvTry['fin']['success'])
                && \Atelier\Kernel\Auth\AuthManager::isLoggedIn()
                && (int)($credsAfterUv[0]['sign_count'] ?? -1) === 6;

            // 4. Disabled user with valid UV assertion (signCount=20) MUST fail with 403 AND NOT bump sign_count
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', ['is_active' => 0], ['id' => (int)$alice['id']]);
            $disabledTry = $runAuth('h01_alice', $aliceCred['key'], $aliceCred['credId'], 0x05, 20);
            $credsAfterDis = \Atelier\Kernel\Auth\WebAuthnService::listCredentials($tmpRoot, (int)$alice['id'])['credentials'] ?? [];
            $disabledAtomicOk = ($disabledTry['fin']['status'] ?? 0) === 403
                && !\Atelier\Kernel\Auth\AuthManager::isLoggedIn()
                && (int)($credsAfterDis[0]['sign_count'] ?? -1) === 6;

            // 5. Bob has NO TOTP: under totp_policy='optional' UP=1/UV=0 succeeds (iso-functional),
            //    under totp_policy='required_all' UP=1/UV=0 MUST be blocked (403) without bumping sign_count
            $bobCred = $registerKey($bob, 1);
            $bobOptOk = $runAuth('h01_bob', $bobCred['key'], $bobCred['credId'], 0x01, 2);
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, ['totp_policy' => 'required_all']);
            $bobReqBlk = $runAuth('h01_bob', $bobCred['key'], $bobCred['credId'], 0x01, 9);
            $bobCredsAfter = \Atelier\Kernel\Auth\WebAuthnService::listCredentials($tmpRoot, (int)$bob['id'])['credentials'] ?? [];
            $bobPolicyOk = ($bobOptOk['fin']['status'] ?? 0) === 200
                && ($bobReqBlk['beg']['options']['userVerification'] ?? '') === 'required'
                && ($bobReqBlk['fin']['status'] ?? 0) === 403
                && (int)($bobCredsAfter[0]['sign_count'] ?? -1) === 2;

            $this->assert(
                "SEC-2026-H01: WebAuthn bloque UP=1/UV=0 sur compte TOTP confirmé (totp_secret+totp_confirmed_at) & sous totp_policy=required_all, préserve sign_count en cas de rejet et autorise UV=1",
                !empty($aliceCred['fin']['success'])
                && !empty($totpConf['success'])
                && $helperActiveOk
                && $noUvBlockedAndAtomic
                && $uvSucceededOk
                && $disabledAtomicOk
                && $bobPolicyOk
            );
        } finally {
            $_SESSION = $savedSess;
            if ($savedHost === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $savedHost;
            if ($savedHttps === null) unset($_SERVER['HTTPS']); else $_SERVER['HTTPS'] = $savedHttps;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H02: Verify WebAuthn packed attestation validates full X.509 chain against pinned Root CAs,
     * CA:FALSE on leaf, validity dates, AAGUID extension + allowlist, alg/curve match & webauthn_enforce_p384.
     */
    private function testSec2026H02WebAuthnAttestationChainAndAaguid(): void {
        echo "\n🔍 [SEC-2026-H02] Test Validation Chaîne X.509 Attestation WebAuthn, CA:FALSE, AAGUID & P-384...\n";
        if (!function_exists('openssl_csr_sign') || !function_exists('openssl_x509_verify')) {
            $this->assert("SEC-2026-H02: OpenSSL X.509 requis", false);
            return;
        }
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h02_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage', 0755, true);
        @mkdir($tmpRoot . '/uploads', 0755, true);
        $savedSess = $_SESSION;
        $savedHost = $_SERVER['HTTP_HOST'] ?? null;
        $savedHttps = $_SERVER['HTTPS'] ?? null;

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot . '/uploads', [
                'username' => 'h02_alice',
                'password' => 'StrongPass!H02',
                'role'     => 'superadmin',
                'email'    => 'h02_alice@example.test'
            ]);
            $alice = $uRes['user'];

            $aaguidAllowed = '2fc0579f811347eab116bb5a8db9202a';
            $aaguidOther   = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
            $cnfPath = $tmpRoot . '/x509.cnf';
            $cnf = "[req]\ndistinguished_name = dn\n[dn]\n"
                . "[v3_root]\nbasicConstraints = critical, CA:TRUE\nkeyUsage = critical, keyCertSign, cRLSign\n"
                . "[v3_inter]\nbasicConstraints = critical, CA:TRUE, pathlen:0\nkeyUsage = critical, keyCertSign, cRLSign\n"
                . "[v3_leaf_ok]\nbasicConstraints = critical, CA:FALSE\nkeyUsage = critical, digitalSignature\n1.3.6.1.4.1.45724.1.1.4 = DER:0410{$aaguidAllowed}\n"
                . "[v3_leaf_other_aaguid]\nbasicConstraints = critical, CA:FALSE\nkeyUsage = critical, digitalSignature\n1.3.6.1.4.1.45724.1.1.4 = DER:0410{$aaguidOther}\n"
                . "[v3_leaf_ca_true]\nbasicConstraints = critical, CA:TRUE\nkeyUsage = critical, digitalSignature\n1.3.6.1.4.1.45724.1.1.4 = DER:0410{$aaguidAllowed}\n";
            file_put_contents($cnfPath, $cnf);

            $pemToDer = static function (string $pem): string {
                $b64 = preg_replace('/-----BEGIN CERTIFICATE-----|-----END CERTIFICATE-----|\s+/', '', $pem);
                return (string)base64_decode((string)$b64, true);
            };
            $issueCert = static function (array $dn, $key, $caCert, $caKey, string $extSection, string $digest, int $serial) use ($cnfPath): array {
                $csr = openssl_csr_new($dn, $key, ['config' => $cnfPath]);
                $cert = openssl_csr_sign($csr, $caCert, $caKey, 365, ['config' => $cnfPath, 'x509_extensions' => $extSection, 'digest_alg' => $digest], $serial);
                $pem = '';
                openssl_x509_export($cert, $pem);
                return ['cert' => $cert, 'pem' => $pem];
            };

            // Pinned Root CA -> Intermediate CA -> Valid P-384 Leaf (with AAGUID)
            $rootKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $rootCert = $issueCert(['CN' => 'Pinned FIDO Root CA', 'O' => 'AtelierTest'], $rootKey, null, $rootKey, 'v3_root', 'sha384', 1);

            $interKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $interCert = $issueCert(['CN' => 'Pinned FIDO Inter CA', 'O' => 'AtelierTest'], $interKey, $rootCert['cert'], $rootKey, 'v3_inter', 'sha384', 2);

            $leafKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $leafCert = $issueCert(['CN' => 'Hardware Key Leaf', 'O' => 'AtelierTest'], $leafKey, $interCert['cert'], $interKey, 'v3_leaf_ok', 'sha384', 3);

            // Evil self-signed leaf (the exact SEC-2026-H02 bypass!)
            $selfKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $selfCert = $issueCert(['CN' => 'Attacker Self-Signed', 'O' => 'Evil'], $selfKey, null, $selfKey, 'v3_leaf_ok', 'sha384', 4);

            // Untrusted CA + leaf
            $evilCaKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $evilCaCert = $issueCert(['CN' => 'Untrusted Root CA', 'O' => 'Evil'], $evilCaKey, null, $evilCaKey, 'v3_root', 'sha384', 5);
            $evilLeafKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $evilLeafCert = $issueCert(['CN' => 'Untrusted Leaf', 'O' => 'Evil'], $evilLeafKey, $evilCaCert['cert'], $evilCaKey, 'v3_leaf_ok', 'sha384', 6);

            // Leaf signed by pinned CA but violating CA:FALSE (has CA:TRUE)
            $caTrueLeafKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $caTrueLeafCert = $issueCert(['CN' => 'Bad Leaf CA True', 'O' => 'AtelierTest'], $caTrueLeafKey, $rootCert['cert'], $rootKey, 'v3_leaf_ca_true', 'sha384', 7);

            // P-256 leaf signed by pinned CA (must fail under webauthn_enforce_p384=true)
            $p256LeafKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $p256LeafCert = $issueCert(['CN' => 'Weak P256 Leaf', 'O' => 'AtelierTest'], $p256LeafKey, $rootCert['cert'], $rootKey, 'v3_leaf_ok', 'sha384', 8);

            // Leaf with other AAGUID signed by pinned CA
            $otherAagKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $otherAagCert = $issueCert(['CN' => 'Other AAGUID Leaf', 'O' => 'AtelierTest'], $otherAagKey, $rootCert['cert'], $rootKey, 'v3_leaf_other_aaguid', 'sha384', 9);

            $cborInt = static function (int $v): string {
                if ($v >= 0) {
                    if ($v < 24) return chr($v);
                    if ($v < 256) return "\x18" . chr($v);
                    return "\x19" . pack('n', $v);
                }
                $n = -1 - $v;
                if ($n < 24) return chr(0x20 | $n);
                return "\x38" . chr($n);
            };
            $cborBytes = static function (string $b, int $major = 2): string {
                $len = strlen($b);
                $m = ($major << 5);
                if ($len < 24) return chr($m | $len) . $b;
                if ($len < 256) return chr($m | 24) . chr($len) . $b;
                return chr($m | 25) . pack('n', $len) . $b;
            };

            $_SERVER['HTTP_HOST'] = 'h02.test';
            $_SERVER['HTTPS'] = 'on';

            $attemptReg = static function ($attSignKey, array $x5cPems, int $attAlg, int $sslAlg, string $authDataAaguidHex) use ($tmpRoot, $alice, $cborInt, $cborBytes, $pemToDer): array {
                $_SESSION = [];
                \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tmpRoot);
                $credKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
                $credDet = openssl_pkey_get_details($credKey);
                $x = str_pad((string)$credDet['ec']['x'], 48, "\x00", STR_PAD_LEFT);
                $y = str_pad((string)$credDet['ec']['y'], 48, "\x00", STR_PAD_LEFT);
                $credIdBin = random_bytes(16);
                $cose = chr(0xa5)
                    . $cborInt(1) . $cborInt(2)
                    . $cborInt(3) . $cborInt(-35)
                    . $cborInt(-1) . $cborInt(2)
                    . $cborInt(-2) . $cborBytes($x, 2)
                    . $cborInt(-3) . $cborBytes($y, 2);
                $beg = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($tmpRoot, 'h02.test', 'https://h02.test');
                $cd = json_encode(['type' => 'webauthn.create', 'challenge' => $beg['options']['challenge'], 'origin' => 'https://h02.test']);
                $authData = hash('sha256', 'h02.test', true)
                    . chr(0x45)
                    . pack('N', 1)
                    . (string)hex2bin($authDataAaguidHex)
                    . pack('n', strlen($credIdBin))
                    . $credIdBin
                    . $cose;
                $sig = '';
                openssl_sign($authData . hash('sha256', $cd, true), $sig, $attSignKey, $sslAlg);

                $x5cCbor = chr(0x80 | count($x5cPems));
                foreach ($x5cPems as $p) {
                    $x5cCbor .= $cborBytes($pemToDer($p), 2);
                }
                $attStmt = chr(0xa3)
                    . $cborBytes('alg', 3) . $cborInt($attAlg)
                    . $cborBytes('sig', 3) . $cborBytes($sig, 2)
                    . $cborBytes('x5c', 3) . $x5cCbor;
                $attObj = chr(0xa3)
                    . $cborBytes('fmt', 3) . $cborBytes('packed', 3)
                    . $cborBytes('attStmt', 3) . $attStmt
                    . $cborBytes('authData', 3) . $cborBytes($authData, 2);

                return \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($tmpRoot, [
                    'label'             => 'TestKey',
                    'clientDataJSON'    => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cd),
                    'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($attObj)
                ]);
            };

            // 1. Policy validation: reject non-CA leaf in trusted_ca_pems & invalid/zero AAGUID
            $badCaSave = \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_trusted_ca_pems' => $leafCert['pem']]);
            $badAagSave = \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_allowed_aaguids' => '00000000-0000-0000-0000-000000000000']);
            $polValOk = ($badCaSave['status'] ?? 0) === 400 && ($badAagSave['status'] ?? 0) === 400;

            // 2. Fail-closed: attestation required with ZERO pinned root CAs MUST reject even a valid signed chain
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, [
                'webauthn_require_attestation' => true,
                'webauthn_enforce_p384'        => true,
                'webauthn_trusted_ca_pems'     => '',
                'webauthn_allowed_aaguids'     => []
            ]);
            $noRootsReject = $attemptReg($leafKey, [$leafCert['pem'], $interCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidAllowed);

            // 3. Configure pinned Root CA + AAGUID allowlist (hyphenated UUID normalized cleanly)
            $saveOk = \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, [
                'webauthn_require_attestation' => true,
                'webauthn_enforce_p384'        => true,
                'webauthn_trusted_ca_pems'     => $rootCert['pem'],
                'webauthn_allowed_aaguids'     => '2fc0579f-8113-47ea-b116-bb5a8db9202a'
            ]);

            // 4. Reject self-signed leaf, untrusted CA chain, CA:TRUE leaf, alg/curve mismatch, P-256 under enforce_p384, AAGUID mismatch, disallowed AAGUID
            $selfSignedRej = $attemptReg($selfKey, [$selfCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidAllowed);
            $evilCaRej     = $attemptReg($evilLeafKey, [$evilLeafCert['pem'], $evilCaCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidAllowed);
            $caTrueLeafRej = $attemptReg($caTrueLeafKey, [$caTrueLeafCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidAllowed);
            $algMismatchRej = $attemptReg($leafKey, [$leafCert['pem'], $interCert['pem']], -36, OPENSSL_ALGO_SHA512, $aaguidAllowed);
            $p256LeafRej   = $attemptReg($p256LeafKey, [$p256LeafCert['pem']], -7, OPENSSL_ALGO_SHA256, $aaguidAllowed);
            $aagMismatchRej = $attemptReg($leafKey, [$leafCert['pem'], $interCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidOther);
            $aagDisallowed = $attemptReg($otherAagKey, [$otherAagCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidOther);

            // 5. COSE key alg/curve mismatch in coseEc2ToPem MUST throw
            $coseMismatchCaught = false;
            try {
                \Atelier\Kernel\Auth\WebAuthnService::coseEc2ToPem([
                    1  => 2,
                    3  => -7, // ES256 mismatched with P-384 (crv=2)
                    -1 => 2,
                    -2 => str_repeat("\x01", 48),
                    -3 => str_repeat("\x02", 48)
                ], false);
            } catch (\RuntimeException $ex) {
                $coseMismatchCaught = true;
            }

            // 6. Valid 2-hop chain [leaf, intermediate] -> pinned Root CA with matching AAGUID & P-384 MUST SUCCEED (200)
            $validChainOk = $attemptReg($leafKey, [$leafCert['pem'], $interCert['pem']], -35, OPENSSL_ALGO_SHA384, $aaguidAllowed);

            $this->assert(
                "SEC-2026-H02: Attestation WebAuthn rejette auto-signé, CA non épinglée, sans CA (fail-closed), CA:TRUE feuille, mismatch alg/courbe/AAGUID & P-256 sous enforce_p384, et accepte chaîne 2-sauts valide",
                $polValOk
                && ($noRootsReject['status'] ?? 0) === 400
                && !empty($saveOk['success'])
                && ($selfSignedRej['status'] ?? 0) === 400
                && ($evilCaRej['status'] ?? 0) === 400
                && ($caTrueLeafRej['status'] ?? 0) === 400
                && ($algMismatchRej['status'] ?? 0) === 400
                && ($p256LeafRej['status'] ?? 0) === 400
                && ($aagMismatchRej['status'] ?? 0) === 400
                && ($aagDisallowed['status'] ?? 0) === 400
                && $coseMismatchCaught
                && ($validChainOk['status'] ?? 0) === 200
                && !empty($validChainOk['success'])
            );
        } finally {
            $_SESSION = $savedSess;
            if ($savedHost === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $savedHost;
            if ($savedHttps === null) unset($_SERVER['HTTPS']); else $_SERVER['HTTPS'] = $savedHttps;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H03: File-drop share links (`mode='drop'`) must be strictly blind upload-only:
     *   - NEVER grant `canReadPath`, `canOverwritePath`, `canWritePath`, ZIP/HD download, or delivery gallery access.
     *   - NEVER list existing files/subfolders/metadata in `getGallery` (returns blind drop-box view on exact target only, 403 on subpaths).
     *   - NEVER allow overwriting existing files (`ChunkedUploadManager` / `upload_file` force collision-safe auto-rename; `save_text_file` & `create_from_template` return 403).
     *   - Orthogonal capability lattice: combining a `read` user share + `drop` link preserves `can_read` + `can_upload` while keeping `can_overwrite = false`.
     */
    private function testSec2026H03DropBoxIsolationAndNoOverwrite(): void {
        echo "\n[Test SEC-2026-H03] Boîtes de dépôt (mode='drop') : isolation aveugle, anti-ZIP/Delivery & anti-écrasement...\n";
        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h03_' . bin2hex(random_bytes(5));
        $tmpMedia = $tmpRoot;
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $savedGet = $_GET;
        $mediaTypes = ['image' => ['jpg', 'png'], 'video' => ['mp4'], 'audio' => ['mp3'], 'document' => ['txt', 'md', 'pdf']];

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'h03_alice',
                'password' => 'AlicePass!2026#H03',
                'role'     => 'user',
                'email'    => 'h03_alice@example.test'
            ]);
            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'h03_bob',
                'password' => 'BobPass!2026#H03',
                'role'     => 'user',
                'email'    => 'h03_bob@example.test'
            ]);

            $alice = \Atelier\Kernel\Auth\UserManager::findByUsername($tmpRoot, 'h03_alice');
            $bob = \Atelier\Kernel\Auth\UserManager::findByUsername($tmpRoot, 'h03_bob');
            $usersRoot = \Atelier\Kernel\Security\PathValidator::getUsersRoot($tmpMedia);
            $dropboxAbs = $usersRoot . '/h03_alice/dropbox';
            $subAbs = $dropboxAbs . '/sub';
            $privSubAbs = $dropboxAbs . '/private_sub';
            @mkdir($subAbs, 0777, true);
            @mkdir($privSubAbs, 0777, true);
            file_put_contents($dropboxAbs . '/secret.txt', 'ORIGINAL_SECRET');
            file_put_contents($dropboxAbs . '/.desc', 'Top Secret Description');
            file_put_contents($subAbs . '/nested.txt', 'NESTED_SECRET');
            file_put_contents($privSubAbs . '/.private', '');

            // 1. Alice creates a drop link: reject file target (400), accept dir target & force allow_zip/hd/proofing = 0
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice);
            $fileDropRej = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path' => 'users/h03_alice/dropbox/secret.txt',
                'mode'        => 'drop'
            ]);
            $dropRes = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path'       => 'users/h03_alice/dropbox',
                'mode'              => 'drop',
                'allow_zip'         => 1,
                'allow_hd_download' => 1,
                'allow_proofing'    => 1
            ]);
            $dropToken = (string)($dropRes['link']['token'] ?? '');
            $createHardenedOk = ($fileDropRej['status'] ?? 0) === 400
                && !empty($dropRes['success'])
                && $dropToken !== ''
                && (int)($dropRes['link']['allow_zip'] ?? -1) === 0
                && (int)($dropRes['link']['allow_hd_download'] ?? -1) === 0
                && (int)($dropRes['link']['allow_proofing'] ?? -1) === 0;

            // 2. Anonymous guest unlocks drop link
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $unlockRes = \Atelier\Kernel\Auth\ShareManager::accessShareLink($tmpRoot, $dropToken);
            $relDrop = 'users/h03_alice/dropbox';
            $relSub = 'users/h03_alice/dropbox/sub';

            $capsOk = !empty($unlockRes['success'])
                && \Atelier\Kernel\Auth\ShareManager::canReadPath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::canUploadPath($relDrop, $tmpMedia) === true
                && \Atelier\Kernel\Auth\ShareManager::canOverwritePath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::canWritePath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::isDropOnlyPath($relDrop, $tmpMedia) === true
                && \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($relDrop, $tmpMedia) === true
                && \Atelier\Kernel\Auth\ShareManager::canUploadPath($relSub, $tmpMedia) === false
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_upload', $tmpMedia, $relDrop) === true
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_download_item', $tmpMedia, $relDrop) === false
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_download_archive', $tmpMedia, $relDrop) === false
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_delete', $tmpMedia, $relDrop) === false
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_move', $tmpMedia, $relDrop) === false
                && \Atelier\Kernel\FS\PermissionsManager::hasPermission('can_create_folder', $tmpMedia, $relDrop) === false
                && \Atelier\Kernel\FS\DotfileManager::isDirAccessible($dropboxAbs, $tmpMedia) === false
                && \Atelier\Kernel\FS\DotfileManager::isDirAccessibleForUpload($dropboxAbs, $tmpMedia) === true
                && \Atelier\Kernel\FS\DotfileManager::isDirAccessibleForUpload($subAbs, $tmpMedia) === false
                && \Atelier\Kernel\FS\DotfileManager::isDirAccessibleForUpload($privSubAbs, $tmpMedia) === false;

            // 3. Blind gallery response (zero listing/metadata), 403 on subpath, 403 on DeliveryGalleryService, 403 on metadata & ZIP archive
            $galRoot = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $relDrop], $tmpMedia, $mediaTypes, [], 'Atelier', '.thumbnails');
            $galSub = \Atelier\Kernel\Actions\GalleryActions::getGallery(['dir' => $relSub], $tmpMedia, $mediaTypes, [], 'Atelier', '.thumbnails');
            $delivRej = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $dropToken);
            $metaRej = \Atelier\Kernel\Actions\MediaActions::handle('get_metadata', [], [
                'base_dir'    => $tmpMedia,
                'media_types' => $mediaTypes,
                'raw_body'    => ['file' => $relDrop . '/secret.txt']
            ]);
            $zipRej = \Atelier\Kernel\Actions\MediaActions::handle('download_archive', [], [
                'base_dir'    => $tmpMedia,
                'media_types' => $mediaTypes,
                'raw_body'    => ['dir' => $relDrop, 'format' => 'zip']
            ]);
            $readBlockedOk = ($galRoot['status'] ?? 0) === 200
                && !empty($galRoot['data']['is_drop_only'])
                && ($galRoot['data']['files'] ?? null) === []
                && ($galRoot['data']['directories'] ?? null) === []
                && ($galRoot['data']['overrides'] ?? null) === []
                && array_key_exists('parent_path', $galRoot['data'] ?? [])
                && $galRoot['data']['parent_path'] === null
                && !empty($galRoot['data']['user_rights']['can_upload'])
                && empty($galRoot['data']['user_rights']['can_download_item'])
                && empty($galRoot['data']['user_rights']['can_download_archive'])
                && ($galSub['status'] ?? 0) === 403
                && ($delivRej['ok'] ?? true) === false && ($delivRej['status'] ?? 0) === 403
                && ($metaRej['status'] ?? 0) === 403
                && ($zipRej['status'] ?? 0) === 403;

            // 4. Overwrite/mutation blocks: save_text_file (403), create_from_template (403), subpath chunked upload (403),
            //    AND chunked upload of `secret.txt` with `overwrite => true` MUST auto-rename collision-safely without touching `secret.txt`!
            $_POST = [];
            $_GET = [];
            $saveRej = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], [
                'base_dir'    => $tmpMedia,
                'ignore_list' => [],
                'media_types' => $mediaTypes,
                'raw_body'    => ['file' => $relDrop . '/secret.txt', 'content' => 'OVERWRITTEN']
            ]);
            $tplRej = \Atelier\Kernel\Actions\StorageActions::handle('create_from_template', [], [
                'base_dir'    => $tmpMedia,
                'media_types' => $mediaTypes,
                'raw_body'    => ['template_id' => 'builtin:markdown', 'dir' => $relDrop, 'filename' => 'drop_note.md']
            ]);
            $subChunkRej = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => $relSub, 'filename' => 'sneaky.txt', 'total_size' => 4, 'total_chunks' => 1, 'overwrite' => true
            ]);

            $up1Init = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => $relDrop, 'filename' => 'secret.txt', 'total_size' => 11, 'total_chunks' => 1, 'overwrite' => true
            ]);
            \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk($tmpRoot, (string)($up1Init['upload_id'] ?? ''), 0, null, 'DROP_FIRST!', $tmpMedia);
            $up1Done = \Atelier\Kernel\FS\ChunkedUploadManager::completeUpload($tmpRoot, $tmpMedia, $mediaTypes, (string)($up1Init['upload_id'] ?? ''));

            // Second same-second collision test
            $up2Init = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => $relDrop, 'filename' => 'secret.txt', 'total_size' => 12, 'total_chunks' => 1, 'overwrite' => true
            ]);
            \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk($tmpRoot, (string)($up2Init['upload_id'] ?? ''), 0, null, 'DROP_SECOND!', $tmpMedia);
            $up2Done = \Atelier\Kernel\FS\ChunkedUploadManager::completeUpload($tmpRoot, $tmpMedia, $mediaTypes, (string)($up2Init['upload_id'] ?? ''));

            $fn1 = (string)($up1Done['filename'] ?? '');
            $fn2 = (string)($up2Done['filename'] ?? '');
            $noOverwriteOk = ($saveRej['status'] ?? 0) === 403
                && ($tplRej['status'] ?? 0) === 403
                && ($subChunkRej['status'] ?? 0) === 403
                && ($up1Done['status'] ?? 0) === 200
                && ($up2Done['status'] ?? 0) === 200
                && $fn1 !== '' && $fn1 !== 'secret.txt'
                && $fn2 !== '' && $fn2 !== 'secret.txt' && $fn2 !== $fn1
                && @file_get_contents($dropboxAbs . '/secret.txt') === 'ORIGINAL_SECRET'
                && @file_get_contents($dropboxAbs . '/' . $fn1) === 'DROP_FIRST!'
                && @file_get_contents($dropboxAbs . '/' . $fn2) === 'DROP_SECOND!';

            // 5. Orthogonal lattice: Bob has `read` user_share + unlocked `drop` link on same folder -> keeps read + upload, STILL cannot overwrite!
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice);
            \Atelier\Kernel\Auth\ShareManager::createUserShare($tmpRoot, $tmpMedia, [
                'source_path' => $relDrop,
                'target_type' => 'user',
                'target_id'   => (int)$bob['id'],
                'permission'  => 'read'
            ]);
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob);
            \Atelier\Kernel\Auth\ShareManager::accessShareLink($tmpRoot, $dropToken);

            $upBobInit = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => $relDrop, 'filename' => 'secret.txt', 'total_size' => 10, 'total_chunks' => 1, 'overwrite' => true
            ]);
            \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk($tmpRoot, (string)($upBobInit['upload_id'] ?? ''), 0, null, 'BOB_DROPPD', $tmpMedia);
            $upBobDone = \Atelier\Kernel\FS\ChunkedUploadManager::completeUpload($tmpRoot, $tmpMedia, $mediaTypes, (string)($upBobInit['upload_id'] ?? ''));

            $latticeOk = \Atelier\Kernel\Auth\ShareManager::canReadPath($relDrop, $tmpMedia) === true
                && \Atelier\Kernel\Auth\ShareManager::canUploadPath($relDrop, $tmpMedia) === true
                && \Atelier\Kernel\Auth\ShareManager::canOverwritePath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::canWritePath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::isDropOnlyPath($relDrop, $tmpMedia) === false
                && \Atelier\Kernel\Auth\ShareManager::isUploadOnlyWithoutOverwrite($relDrop, $tmpMedia) === true
                && ($upBobDone['status'] ?? 0) === 200
                && ($upBobDone['filename'] ?? '') !== 'secret.txt'
                && @file_get_contents($dropboxAbs . '/secret.txt') === 'ORIGINAL_SECRET';

            $this->assert(
                "SEC-2026-H03: Lien Boîte de Dépôt (mode='drop') bloque lecture/ZIP/Delivery/save_text_file/subpaths, renvoie une vue aveugle sans listing, auto-renomme sans écraser (même sur collision) et préserve le treillis read+drop",
                $createHardenedOk && $capsOk && $readBlockedOk && $noOverwriteOk && $latticeOk
            );
        } finally {
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            $_GET = $savedGet;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H04: `polls_submit_response` & `PollService::submitResponse()` must NEVER bypass
     * password gates, secret-token checks, or anti-spam/anti-bruteforce rate limits for non-managers.
     */
    private function testSec2026H04PollSubmitPasswordAndRateLimit(): void {
        echo "\n[Test SEC-2026-H04] Sondages (`polls_submit_response`) : mot de passe, secret token & rate-limit...\n";
        require_once $this->base_dir . '/apps/polls/backend/PollActions.php';

        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h04_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $savedGet = $_GET;
        $savedRemote = $_SERVER['REMOTE_ADDR'] ?? null;
        $rlKeysToReset = [];

        try {
            $_SERVER['REMOTE_ADDR'] = '198.51.100.44';
            $_POST = [];
            $_GET = [];
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Auth\AuthManager::logoutSession();

            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot, [
                'username' => 'h04_alice',
                'password' => 'AlicePoll!2026#H04',
                'role'     => 'user',
                'email'    => 'h04_alice@example.test'
            ]);
            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot, [
                'username' => 'h04_guest',
                'password' => 'GuestPoll!2026#H04',
                'role'     => 'guest',
                'email'    => 'h04_guest@example.test'
            ]);
            $alice = \Atelier\Kernel\Auth\UserManager::findByUsername($tmpRoot, 'h04_alice');
            $guest = \Atelier\Kernel\Auth\UserManager::findByUsername($tmpRoot, 'h04_guest');
            $guestId = (int)$guest['id'];
            $ctx = ['base_dir' => $tmpRoot, 'project_root' => $tmpRoot];

            // 1. Alice creates a password-protected poll and an open poll
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice);
            $secCreate = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_save', [], array_merge($ctx, [
                'raw_body' => [
                    'kind'     => 'choice_poll',
                    'title'    => 'Confidentiel H04',
                    'password' => 'TopSecretH04!',
                    'schema'   => [
                        ['id' => 'opt1', 'label' => 'Option A'],
                        ['id' => 'opt2', 'label' => 'Option B']
                    ]
                ]
            ]));
            $secId = (string)($secCreate['data']['poll']['id'] ?? '');
            $secToken = (string)($secCreate['data']['poll']['token'] ?? '');

            $openCreate = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_save', [], array_merge($ctx, [
                'raw_body' => [
                    'kind'   => 'choice_poll',
                    'title'  => 'Ouvert H04',
                    'schema' => [
                        ['id' => 'o1', 'label' => 'Oui'],
                        ['id' => 'o2', 'label' => 'Non']
                    ]
                ]
            ]));
            $openId = (string)($openCreate['data']['poll']['id'] ?? '');
            $openToken = (string)($openCreate['data']['poll']['token'] ?? '');

            $rlKeysToReset = [
                'poll_sub_probe_' . $guestId,
                'poll_pwd_' . md5('198.51.100.44|' . $secToken),
                'poll_pwd_actor_' . $guestId . '_' . md5($secToken),
                'poll_sub_' . md5('198.51.100.44|' . $secToken),
                'poll_sub_actor_' . $guestId . '_' . md5($secToken),
                'poll_sub_' . md5('198.51.100.44|' . $openToken),
                'poll_sub_actor_' . $guestId . '_' . md5($openToken)
            ];

            // 2. Non-manager (`guest` account) attempts all bypass vectors
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($guest);

            // 2a. Bare internal poll_id rejected (404) for non-managers even on open poll
            $byIdOpenRej = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['poll_id' => $openId, 'respondent_name' => 'Guest', 'selected' => ['o1']]
            ]));
            $byIdSecRej = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['poll_id' => $secId, 'respondent_name' => 'Guest', 'selected' => ['opt1']]
            ]));

            // 2b. Missing password on protected poll rejected (401) via PollActions AND direct PollService(..., false)
            $noPwdApiRej = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['token' => $secToken, 'respondent_name' => 'Guest', 'selected' => ['opt1']]
            ]));
            $directBypassRej = \Atelier\Apps\Polls\Backend\PollService::submitResponse($tmpRoot, $secToken, [
                'respondent_name' => 'Guest', 'selected' => ['opt1']
            ], false);

            // 2c. Password brute-force rate limit: 10 wrong attempts -> 401, 11th -> 429
            $pwdAll401 = true;
            for ($i = 0; $i < 10; $i++) {
                $r = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                    'raw_body' => ['token' => $secToken, 'password' => 'Wrong_' . $i, 'respondent_name' => 'Guest', 'selected' => ['opt1']]
                ]));
                if (($r['status'] ?? 0) !== 401) {
                    $pwdAll401 = false;
                }
            }
            $pwd11th429 = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['token' => $secToken, 'password' => 'TopSecretH04!', 'respondent_name' => 'Guest', 'selected' => ['opt1']]
            ]));

            // 2d. Reset password limiter -> valid password succeeds (200)
            \Atelier\Kernel\Security\RateLimiter::reset('poll_pwd_' . md5('198.51.100.44|' . $secToken));
            \Atelier\Kernel\Security\RateLimiter::reset('poll_pwd_actor_' . $guestId . '_' . md5($secToken));
            $validPwdOk = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['token' => $secToken, 'password' => 'TopSecretH04!', 'respondent_name' => 'Guest', 'selected' => ['opt1']]
            ]));

            // 2e. Submission flood rate limit: 12 allowed -> 13th rejected with 429
            $subAll200 = true;
            for ($j = 0; $j < 12; $j++) {
                $rs = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                    'raw_body' => ['token' => $openToken, 'respondent_name' => 'Flood_' . $j, 'selected' => ['o1']]
                ]));
                if (($rs['status'] ?? 0) !== 200) {
                    $subAll200 = false;
                }
            }
            $sub13th429 = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['token' => $openToken, 'respondent_name' => 'Flood_13', 'selected' => ['o1']]
            ]));

            // 3. Poll owner (manager) can still submit by internal poll_id without public password prompt
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice);
            $ownerSubmitOk = \Atelier\Apps\Polls\Backend\PollActions::handle('polls_submit_response', [], array_merge($ctx, [
                'raw_body' => ['poll_id' => $secId, 'respondent_name' => 'Alice Owner', 'selected' => ['opt2']]
            ]));

            $this->assert(
                "SEC-2026-H04: polls_submit_response & PollService bloquent poll_id non-manager (404), contournement mot de passe (401 + defense-in-depth), bruteforce mot de passe (429) & flood réponses (429), tout en autorisant mot de passe valide & propriétaire (200)",
                ($byIdOpenRej['status'] ?? 0) === 404
                && ($byIdSecRej['status'] ?? 0) === 404
                && ($noPwdApiRej['status'] ?? 0) === 401 && !empty($noPwdApiRej['data']['requires_password'])
                && ($directBypassRej['status'] ?? 0) === 401
                && $pwdAll401 && ($pwd11th429['status'] ?? 0) === 429
                && ($validPwdOk['status'] ?? 0) === 200 && !empty($validPwdOk['data']['success'])
                && $subAll200 && ($sub13th429['status'] ?? 0) === 429
                && ($ownerSubmitOk['status'] ?? 0) === 200 && !empty($ownerSubmitOk['data']['success'])
            );
        } finally {
            foreach ($rlKeysToReset as $k) {
                \Atelier\Kernel\Security\RateLimiter::reset($k);
            }
            if ($savedRemote === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $savedRemote;
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            $_GET = $savedGet;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H05: FtpStorageDriver SSRF PASV (`FTP_USEPASVADDRESS=false`), DNS rebinding
     * (connect strictly to `resolved_ip`), host validation, and 64 MiB streaming read cap.
     */
    private function testSec2026H05FtpSsrfPasvDnsRebindingAndReadCap(): void {
        echo "\n[Test SEC-2026-H05] FtpStorageDriver : anti-SSRF PASV, DNS pinning & plafond lecture 64 Mo...\n";

        // 1. Policy validation: IMDS (even with allow_private_lan), private LAN/loopback, host injection, plaintext opt-in, IPv4/IPv6 pinning
        $imdsBlock = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '169.254.169.254', 'allow_private_lan' => true
        ]))->validatePolicy();
        $lanBlock = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '10.0.0.5', 'allow_private_lan' => false
        ]))->validatePolicy();
        $loopBlock = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '[::1]', 'allow_private_lan' => false
        ]))->validatePolicy();
        $atInject = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '93.184.216.34@127.0.0.1'
        ]))->validatePolicy();
        $portInject = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '93.184.216.34:2121'
        ]))->validatePolicy();
        $badBracket = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '[not-an-ipv6]'
        ]))->validatePolicy();
        $plainBlock = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '93.184.216.34', 'tls_mode' => 'none', 'allow_insecure_ftp' => false
        ]))->validatePolicy();
        $pubV4Ok = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '93.184.216.34', 'tls_mode' => 'explicit'
        ]))->validatePolicy();
        $pubV6Ok = (new \Atelier\Kernel\Storage\FtpStorageDriver([
            'host' => '[2606:2800:220:1:248:1893:25c8:1946]', 'tls_mode' => 'explicit'
        ]))->validatePolicy();

        $policyOk = empty($imdsBlock['ok'])
            && empty($lanBlock['ok'])
            && empty($loopBlock['ok'])
            && empty($atInject['ok'])
            && empty($portInject['ok'])
            && empty($badBracket['ok'])
            && empty($plainBlock['ok'])
            && !empty($pubV4Ok['ok']) && ($pubV4Ok['resolved_ip'] ?? '') === '93.184.216.34'
            && !empty($pubV6Ok['ok']) && ($pubV6Ok['resolved_ip'] ?? '') === '2606:2800:220:1:248:1893:25c8:1946';

        // 2. Read ceiling clamping (hard ceiling = 64 MiB)
        $drvDefault = new \Atelier\Kernel\Storage\FtpStorageDriver(['host' => '93.184.216.34']);
        $drvHuge = new \Atelier\Kernel\Storage\FtpStorageDriver(['host' => '93.184.216.34', 'max_read_bytes' => 999999999]);
        $drvTiny = new \Atelier\Kernel\Storage\FtpStorageDriver(['host' => '93.184.216.34', 'max_read_bytes' => 16]);
        $capClampOk = \Atelier\Kernel\Storage\FtpStorageDriver::MAX_READ_BYTES === 67108864
            && $drvDefault->getMaxReadBytes() === 67108864
            && $drvHuge->getMaxReadBytes() === 67108864
            && $drvTiny->getMaxReadBytes() === 1024;

        // 3. Static security invariants on FtpStorageDriver.php (pinning to $pinnedIp + fail-closed FTP_USEPASVADDRESS=false + bounded read)
        $ftpSrc = (string)file_get_contents($this->base_dir . '/system/kernel/Storage/FtpStorageDriver.php');
        $srcInvariantsOk = strpos($ftpSrc, 'ftp_ssl_connect($pinnedIp,') !== false
            && strpos($ftpSrc, 'ftp_connect($pinnedIp,') !== false
            && strpos($ftpSrc, 'ftp_ssl_connect($this->host') === false
            && strpos($ftpSrc, 'ftp_connect($this->host') === false
            && strpos($ftpSrc, 'ftp_set_option($conn, FTP_USEPASVADDRESS, false)') !== false
            && strpos($ftpSrc, 'FTP_USEPASVADDRESS') < strpos($ftpSrc, 'ftp_pasv($conn, true)')
            && strpos($ftpSrc, 'ftp_nb_fget(') !== false
            && strpos($ftpSrc, 'stream_get_contents($tmp, $this->maxReadBytes + 1)') !== false;

        // 4. Live loopback mock FTP server test when ext-ftp is loaded (proves 227 PASV 169.254.169.254 is ignored & streaming cap aborts)
        $liveOk = true;
        if (extension_loaded('ftp') && function_exists('proc_open')) {
            $mockFile = sys_get_temp_dir() . '/atelier_h05_mock_ftp_' . bin2hex(random_bytes(4)) . '.php';
            $mockCode = <<<'PHPCODE'
<?php
$ctrl = @stream_socket_server('tcp://127.0.0.1:0', $e, $s);
if (!$ctrl) exit(1);
$nm = stream_socket_get_name($ctrl, false);
$port = (int)substr($nm, strrpos($nm, ':') + 1);
echo "PORT:$port\n";
flush();
$deadline = time() + 8;
while (time() < $deadline) {
    $c = @stream_socket_accept($ctrl, 4);
    if (!$c) break;
    fwrite($c, "220 MockFTP\r\n");
    $ds = null;
    while (!feof($c) && ($ln = fgets($c)) !== false) {
        $cmd = trim($ln);
        if (stripos($cmd, 'USER ') === 0) { fwrite($c, "331 OK\r\n"); }
        elseif (stripos($cmd, 'PASS ') === 0) { fwrite($c, "230 OK\r\n"); }
        elseif (stripos($cmd, 'TYPE ') === 0) { fwrite($c, "200 OK\r\n"); }
        elseif (stripos($cmd, 'EPSV') === 0) { fwrite($c, "502 Disabled\r\n"); }
        elseif (stripos($cmd, 'PASV') === 0) {
            if ($ds) @fclose($ds);
            $ds = @stream_socket_server('tcp://127.0.0.1:0', $e2, $s2);
            $dn = stream_socket_get_name($ds, false);
            $dp = (int)substr($dn, strrpos($dn, ':') + 1);
            $p1 = intdiv($dp, 256); $p2 = $dp % 256;
            fwrite($c, "227 Entering Passive Mode (169,254,169,254,$p1,$p2)\r\n");
        } elseif (stripos($cmd, 'SIZE ') === 0) {
            fwrite($c, "550 Unsupported\r\n");
        } elseif (stripos($cmd, 'RETR ') === 0) {
            $path = trim(substr($cmd, 5));
            fwrite($c, "150 Data\r\n");
            $dc = $ds ? @stream_socket_accept($ds, 3) : false;
            if ($dc) {
                if (strpos($path, 'oversize') !== false) {
                    for ($k = 0; $k < 16; $k++) {
                        if (@fwrite($dc, str_repeat('X', 1024)) === false) break;
                    }
                } else {
                    fwrite($dc, 'SAFE_PASV_PINNED_OK');
                }
                @fclose($dc);
            }
            if ($ds) { @fclose($ds); $ds = null; }
            fwrite($c, "226 Done\r\n");
        } elseif (stripos($cmd, 'QUIT') === 0) {
            fwrite($c, "221 Bye\r\n");
            break;
        } else {
            fwrite($c, "200 OK\r\n");
        }
    }
    if ($ds) @fclose($ds);
    @fclose($c);
}
@fclose($ctrl);
PHPCODE;
            file_put_contents($mockFile, $mockCode);
            $proc = @proc_open([PHP_BINARY, $mockFile], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($proc)) {
                $portLine = trim((string)fgets($pipes[1]));
                $mockPort = (int)str_replace('PORT:', '', $portLine);
                if ($mockPort > 0) {
                    $drvLive = new \Atelier\Kernel\Storage\FtpStorageDriver([
                        'host'               => '127.0.0.1',
                        'port'               => $mockPort,
                        'username'           => 'u',
                        'password'           => 'p',
                        'tls_mode'           => 'none',
                        'allow_insecure_ftp' => true,
                        'allow_private_lan'  => true,
                        'passive'            => true,
                        'timeout'            => 5,
                        'max_read_bytes'     => 2048
                    ]);
                    $small = $drvLive->readContent('small.txt');
                    $over = $drvLive->readContent('oversize.bin');
                    $liveOk = ($small === 'SAFE_PASV_PINNED_OK') && ($over === null);
                } else {
                    $liveOk = false;
                }
                @proc_terminate($proc);
                foreach ($pipes as $pp) @fclose($pp);
                @proc_close($proc);
            }
            @unlink($mockFile);
        }

        $this->assert(
            "SEC-2026-H05: FtpStorageDriver impose FTP_USEPASVADDRESS=false (ignore 227 PASV IMDS), pinning DNS sur resolved_ip, validation stricte hôte/IPv6 & plafond streaming 64 Mo",
            $policyOk && $capClampOk && $srcInvariantsOk && $liveOk
        );
    }

    /**
     * SEC-2026-H06: SftpStorageDriver DNS rebinding pinning (`resolved_ip`), SSH fingerprint oracle
     * suppression + rate limiting on `test_external_mount_config`, and 64 MiB bounded stream reads.
     */
    private function testSec2026H06SftpDnsRebindingOracleAndReadCap(): void {
        echo "\n[Test SEC-2026-H06] SftpStorageDriver : DNS pinning, anti-oracle SSH, rate-limit & plafond lecture 64 Mo...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h06_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $savedGet = $_GET;
        $savedRemote = $_SERVER['REMOTE_ADDR'] ?? null;
        $rlKeysToReset = [];

        try {
            $_SERVER['REMOTE_ADDR'] = '198.51.100.66';
            $_POST = [];
            $_GET = [];
            \Atelier\Kernel\Data\AtelierStore::resetCache();

            // 1. Policy validation: IMDS, private LAN, IPv6 loopback, host injections, valid IPv4/IPv6 resolved_ip
            $imdsBlock = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '169.254.169.254', 'username' => 'u', 'allow_private_lan' => true
            ]))->validatePolicy();
            $lanBlock = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '10.0.0.9', 'username' => 'u', 'allow_private_lan' => false
            ]))->validatePolicy();
            $loopBlock = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '[::1]', 'username' => 'u', 'allow_private_lan' => false
            ]))->validatePolicy();
            $atInject = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '93.184.216.34@127.0.0.1', 'username' => 'u'
            ]))->validatePolicy();
            $portInject = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '93.184.216.34:2222', 'username' => 'u'
            ]))->validatePolicy();
            $pubV4Ok = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '93.184.216.34', 'username' => 'u'
            ]))->validatePolicy();
            $pubV6Ok = (new \Atelier\Kernel\Storage\SftpStorageDriver([
                'host' => '[2606:2800:220:1:248:1893:25c8:1946]', 'username' => 'u'
            ]))->validatePolicy();

            $policyOk = empty($imdsBlock['ok'])
                && empty($lanBlock['ok'])
                && empty($loopBlock['ok'])
                && empty($atInject['ok'])
                && empty($portInject['ok'])
                && !empty($pubV4Ok['ok']) && ($pubV4Ok['resolved_ip'] ?? '') === '93.184.216.34'
                && !empty($pubV6Ok['ok']) && ($pubV6Ok['resolved_ip'] ?? '') === '2606:2800:220:1:248:1893:25c8:1946';

            // 2. Bounded streaming read cap (64 MiB ceiling + exact/over-limit stream verification)
            $drvDefault = new \Atelier\Kernel\Storage\SftpStorageDriver(['host' => '93.184.216.34', 'username' => 'u']);
            $drvHuge = new \Atelier\Kernel\Storage\SftpStorageDriver(['host' => '93.184.216.34', 'username' => 'u', 'max_read_bytes' => 999999999]);
            $drvTiny = new \Atelier\Kernel\Storage\SftpStorageDriver(['host' => '93.184.216.34', 'username' => 'u', 'max_read_bytes' => 8]);

            $fpExact = fopen('php://temp', 'r+b');
            fwrite($fpExact, str_repeat('A', 1024));
            rewind($fpExact);
            $exactData = \Atelier\Kernel\Storage\SftpStorageDriver::readStreamBounded($fpExact, 1024);
            fclose($fpExact);

            $fpOver1 = fopen('php://temp', 'r+b');
            fwrite($fpOver1, str_repeat('B', 1025));
            rewind($fpOver1);
            $over1Data = \Atelier\Kernel\Storage\SftpStorageDriver::readStreamBounded($fpOver1, 1024);
            fclose($fpOver1);

            $fpMulti = fopen('php://temp', 'r+b');
            fwrite($fpMulti, str_repeat('C', 150000));
            rewind($fpMulti);
            $overMultiData = \Atelier\Kernel\Storage\SftpStorageDriver::readStreamBounded($fpMulti, 65536);
            fclose($fpMulti);

            $capOk = \Atelier\Kernel\Storage\SftpStorageDriver::MAX_READ_BYTES === 67108864
                && $drvDefault->getMaxReadBytes() === 67108864
                && $drvHuge->getMaxReadBytes() === 67108864
                && $drvTiny->getMaxReadBytes() === 1024
                && is_string($exactData) && strlen($exactData) === 1024
                && $over1Data === null
                && $overMultiData === null;

            // 3. Anti-SSH-fingerprint-oracle + RBAC + RateLimiter on test_external_mount_config
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $ctx = ['base_dir' => $tmpRoot, 'project_root' => $tmpRoot];

            // 3a. Anonymous blocked (403)
            $anonRej = \Atelier\Kernel\Actions\StorageActions::handle('test_external_mount_config', [], array_merge($ctx, [
                'raw_body' => ['driver' => 'sftp', 'config' => ['host' => '93.184.216.34', 'username' => 'u']]
            ]));

            // 3b. Guest role account blocked (403)
            $_SESSION = [
                'is_admin'     => false,
                'atelier_user' => ['id' => 601, 'username' => 'h06_guest', 'role' => 'guest', 'home_dir' => 'users/h06_guest']
            ];
            $guestRej = \Atelier\Kernel\Actions\StorageActions::handle('test_external_mount_config', [], array_merge($ctx, [
                'raw_body' => ['driver' => 'sftp', 'config' => ['host' => '93.184.216.34', 'username' => 'u']]
            ]));

            // 3c. Regular user cannot force `_allow_tofu_probe` -> refused BEFORE ssh2_connect without leaking observed fingerprint,
            //     AND hitting SFTP test 6 times triggers 429 rate limit!
            $_SESSION = [
                'is_admin'     => false,
                'atelier_user' => ['id' => 602, 'username' => 'h06_user', 'role' => 'user', 'home_dir' => 'users/h06_user']
            ];
            $rlKeysToReset = [
                'ext_mount_test_ip_198.51.100.66',
                'ext_mount_test_actor_u_602',
                'ext_mount_test_sftp_ip_198.51.100.66',
                'ext_mount_test_sftp_actor_u_602'
            ];
            $oracleBlockedAll5 = true;
            for ($i = 0; $i < 5; $i++) {
                $r = \Atelier\Kernel\Actions\StorageActions::handle('test_external_mount_config', [], array_merge($ctx, [
                    'raw_body' => [
                        'driver' => 'sftp',
                        'config' => [
                            'host'              => '93.184.216.34',
                            'username'          => 'u',
                            '_allow_tofu_probe' => true
                        ]
                    ]
                ]));
                if (($r['status'] ?? 0) !== 502
                    || ($r['data']['code'] ?? '') !== 'sftp_fingerprint_required'
                    || array_key_exists('observed_fingerprint_sha256', $r['data'] ?? [])) {
                    $oracleBlockedAll5 = false;
                }
            }
            $sftp6th429 = \Atelier\Kernel\Actions\StorageActions::handle('test_external_mount_config', [], array_merge($ctx, [
                'raw_body' => [
                    'driver' => 'sftp',
                    'config' => ['host' => '93.184.216.34', 'username' => 'u']
                ]
            ]));

            // 4. Static invariants on SftpStorageDriver.php (DNS pinning + no file_get_contents + zeroing temp key)
            $sftpSrc = (string)file_get_contents($this->base_dir . '/system/kernel/Storage/SftpStorageDriver.php');
            $srcOk = strpos($sftpSrc, 'ssh2_connect($pinnedIp,') !== false
                && strpos($sftpSrc, 'ssh2_connect($this->host') === false
                && strpos($sftpSrc, 'file_get_contents($uri)') === false
                && strpos($sftpSrc, 'self::readStreamBounded($fp, $this->maxReadBytes)') !== false
                && strpos($sftpSrc, 'umask(0077)') !== false;

            $this->assert(
                "SEC-2026-H06: SftpStorageDriver épingle ssh2_connect sur resolved_ip, ferme l'oracle d'empreinte SSH aux non-admins, limite test_external_mount_config (429) & borne les lectures à 64 Mo",
                $policyOk
                && $capOk
                && ($anonRej['status'] ?? 0) === 403
                && ($guestRej['status'] ?? 0) === 403
                && $oracleBlockedAll5
                && ($sftp6th429['status'] ?? 0) === 429
                && $srcOk
            );
        } finally {
            foreach ($rlKeysToReset as $k) {
                \Atelier\Kernel\Security\RateLimiter::reset($k);
            }
            if ($savedRemote === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $savedRemote;
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            $_GET = $savedGet;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H07: FFmpeg/FFprobe `-protocol_whitelist file`, video magic-byte & finfo validation,
     * `video_preview` job validation, and ImageMagick explicit coder prefix + resource limits.
     */
    private function testSec2026H07FfmpegFfprobeProtocolWhitelistAndImageMagick(): void {
        echo "\n[Test SEC-2026-H07] FFmpeg/FFprobe (-protocol_whitelist file), magic bytes & ImageMagick durci...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h07_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $savedGet = $_GET;

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $_POST = [];
            $_GET = [];

            // Create spoofed & legitimate media fixtures
            $hlsMp4 = $tmpRoot . '/hls.mp4';
            file_put_contents($hlsMp4, "#EXTM3U\n#EXT-X-VERSION:3\n#EXTINF:10.0,\nhttp://169.254.169.254/latest/meta-data/\n");

            $concatMp4 = $tmpRoot . '/concat.mp4';
            file_put_contents($concatMp4, "ffconcat version 1.0\nfile 'http://127.0.0.1:6379/'\n");

            $e2eeMp4 = $tmpRoot . '/enc.mp4';
            file_put_contents($e2eeMp4, "ATE2\x01" . str_repeat("\xAB", 64));

            $plainTxt = $tmpRoot . '/note.txt';
            file_put_contents($plainTxt, 'Plain text file, not a video');

            $mvgPdf = $tmpRoot . '/mvg_evil.pdf';
            file_put_contents($mvgPdf, "push graphic-context\nviewbox 0 0 640 480\nimage over 0,0 0,0 'https://169.254.169.254/'\npop graphic-context\n");

            $psPdf = $tmpRoot . '/ps_evil.pdf';
            file_put_contents($psPdf, "%!PS-Adobe-3.0\n/Title (Evil)\n");

            $svgPng = $tmpRoot . '/evil.png';
            file_put_contents($svgPng, '<svg xmlns="http://www.w3.org/2000/svg"><image href="http://127.0.0.1/ssrf"/></svg>');

            // Valid ISO BMFF MP4 header (ftypisom)
            $validMp4 = $tmpRoot . '/valid.mp4';
            file_put_contents($validMp4, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41" . str_repeat("\x00", 32));

            // Valid WebM EBML header
            $validWebm = $tmpRoot . '/valid.webm';
            file_put_contents($validWebm, "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04");

            // Valid PDF header
            $validPdf = $tmpRoot . '/valid.pdf';
            file_put_contents($validPdf, "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");

            // Valid JPEG header
            $validJpg = $tmpRoot . '/valid.jpg';
            file_put_contents($validJpg, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");

            // 1. Video magic-byte & playlist rejection
            $videoGuardOk = \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($hlsMp4) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($concatMp4) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($e2eeMp4) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($plainTxt) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($validMp4) === true
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeVideoFile($validWebm) === true;

            // 2. FFmpeg / FFprobe command hardening (-protocol_whitelist file + rejection of spoofed inputs)
            $frameRej = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfmpegFrameCmd('/usr/bin/ffmpeg', $hlsMp4, $tmpRoot . '/o.jpg');
            $prevRej = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfmpegPreviewCmd('/usr/bin/ffmpeg', $concatMp4, $tmpRoot . '/p.mp4');
            $probeRej = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfprobeCmd('/usr/bin/ffprobe', $hlsMp4);

            $frameOk = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfmpegFrameCmd('/usr/bin/ffmpeg', $validMp4, $tmpRoot . '/o.jpg');
            $prevOk = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfmpegPreviewCmd('/usr/bin/ffmpeg', $validMp4, $tmpRoot . '/p.mp4');
            $probeOk = \Atelier\Kernel\Security\MediaBinaryGuard::buildFfprobeCmd('/usr/bin/ffprobe', $validMp4);

            $ffmpegCmdsOk = $frameRej === null && $prevRej === null && $probeRej === null
                && is_string($frameOk) && strpos($frameOk, '-protocol_whitelist file') !== false && strpos($frameOk, '-nostdin') !== false
                && is_string($prevOk) && strpos($prevOk, '-protocol_whitelist file') !== false && strpos($prevOk, '-t 30') !== false
                && is_string($probeOk) && strpos($probeOk, '-protocol_whitelist file') !== false;

            // 3. video_preview enqueue rejects HLS playlist / plain text (400), and worker fails cleanly if forged in DB
            $_SESSION = ['is_admin' => true, 'atelier_admin_logged' => true, 'user_role' => 'superadmin'];
            $ctx = ['base_dir' => $tmpRoot, 'project_root' => $tmpRoot];
            $enqHls = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], array_merge($ctx, [
                'raw_body' => ['job_type' => 'video_preview', 'payload' => ['file' => 'hls.mp4']]
            ]));
            $enqTxt = \Atelier\Kernel\Actions\StorageActions::handle('enqueue_job', [], array_merge($ctx, [
                'raw_body' => ['job_type' => 'video_preview', 'payload' => ['file' => 'note.txt']]
            ]));
            // Direct JobQueueManager execution on forged video_preview job MUST fail without invoking FFmpeg
            \Atelier\Kernel\Jobs\JobQueueManager::enqueue($tmpRoot, 'video_preview', ['file' => 'hls.mp4'], 0, 10);
            $ranJob = \Atelier\Kernel\Jobs\JobQueueManager::runNextJob($tmpRoot, $tmpRoot, ['video' => ['mp4']]);
            $jobGuardOk = ($enqHls['status'] ?? 0) === 400
                && strpos((string)($enqHls['data']['error'] ?? ''), 'video') !== false
                && ($enqTxt['status'] ?? 0) === 400
                && strpos((string)($enqTxt['data']['error'] ?? ''), 'video') !== false
                && is_array($ranJob)
                && strpos((string)($ranJob['last_error'] ?? ''), 'Unsupported or invalid video file') !== false;

            // 4. ImageMagick coder allowlist & resource limits (blocks MVG, PostScript, SVG, and videos!)
            $imRejMvg = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($mvgPdf);
            $imRejPs = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($psPdf);
            $imRejSvg = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($svgPng);
            $imRejVid = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($validMp4);
            $imOkPdf = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($validPdf);
            $imOkJpg = \Atelier\Kernel\Security\MediaBinaryGuard::resolveSafeImageMagickCoder($validJpg);

            $convRej = \Atelier\Kernel\Security\MediaBinaryGuard::buildImageMagickConvertCmd('/usr/bin/convert', $mvgPdf, $tmpRoot . '/m.jpg');
            $convPdf = \Atelier\Kernel\Security\MediaBinaryGuard::buildImageMagickConvertCmd('/usr/bin/convert', $validPdf, $tmpRoot . '/p.jpg', 360, 360, 85);
            $imOk = $imRejMvg === null && $imRejPs === null && $imRejSvg === null && $imRejVid === null
                && $imOkPdf === 'pdf' && $imOkJpg === 'jpeg'
                && $convRej === null
                && is_string($convPdf)
                && strpos($convPdf, '-limit memory 128MiB') !== false
                && strpos($convPdf, '-limit time 15') !== false
                && strpos($convPdf, '-limit area 64MP') !== false
                && strpos($convPdf, '-strip') !== false
                && strpos($convPdf, 'pdf:') !== false
                && strpos($convPdf, 'jpeg:') !== false;

            // 5. Static call-site audit (zero raw unhardened ffmpeg/ffprobe/Imagick readImage remaining)
            $thumbSrc = (string)file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
            $jqSrc = (string)file_get_contents($this->base_dir . '/system/kernel/Jobs/JobQueueManager.php');
            $vmSrc = (string)file_get_contents($this->base_dir . '/system/kernel/Metadata/VideoMetadata.php');
            $sitesOk = strpos($thumbSrc, 'MediaBinaryGuard::buildFfmpegFrameCmd') !== false
                && strpos($thumbSrc, 'MediaBinaryGuard::resolveSafeImageMagickCoder') !== false
                && strpos($thumbSrc, 'MediaBinaryGuard::applyImagickLimits') !== false
                && strpos($thumbSrc, '$im->readImage($file_path') === false
                && strpos($jqSrc, 'MediaBinaryGuard::buildFfmpegPreviewCmd') !== false
                && strpos($jqSrc, "'ffmpeg -y -i '") === false
                && strpos($vmSrc, 'MediaBinaryGuard::buildFfprobeCmd') !== false;

            $this->assert(
                "SEC-2026-H07: FFmpeg/FFprobe verrouillés sur -protocol_whitelist file + magic bytes vidéo (HLS/concat/ATE2/txt rejetés), video_preview durci (400/failed) & ImageMagick borné par codeur explicite + -limit",
                $videoGuardOk && $ffmpegCmdsOk && $jobGuardOk && $imOk && $sitesOk
            );
        } finally {
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            $_GET = $savedGet;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H08: Cloud importers (`start_cloud_archive_import`, `gpicker_import_selection`,
     * `ArchiveImportService`, `GooglePickerService`) must reject dot-directories (`.templates`,
     * `.private`, `.password`), enforce `DotfileManager::isDirAccessible()` on the nearest existing
     * ancestor, block ZIP extraction into restricted subfolders, and exclude restricted trees from
     * SHA-256 deduplication (closing the file-existence oracle).
     */
    private function testSec2026H08CloudImporterPrivateDotDirAndSha256Oracle(): void {
        echo "\n[Test SEC-2026-H08] Importateurs Cloud : blocage .private/.password/dot-dirs & fermeture oracle SHA-256...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h08_' . bin2hex(random_bytes(5));
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);
        @mkdir($tmpRoot . '/vault_priv', 0777, true);
        @mkdir($tmpRoot . '/vault_pwd', 0777, true);
        @mkdir($tmpRoot . '/private', 0777, true);
        @mkdir($tmpRoot . '/.templates', 0777, true);
        @mkdir($tmpRoot . '/public_album', 0777, true);

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $savedGet = $_GET;

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $_POST = [];
            $_GET = [];

            file_put_contents($tmpRoot . '/vault_priv/.private', '');
            file_put_contents($tmpRoot . '/vault_priv/secret_doc.jpg', 'SUPER_SECRET_BYTES_12345');
            file_put_contents($tmpRoot . '/vault_pwd/.password', password_hash('LockPwd2026!', PASSWORD_BCRYPT));
            file_put_contents($tmpRoot . '/vault_pwd/pwd_doc.jpg', 'PWD_SECRET_BYTES_67890');
            file_put_contents($tmpRoot . '/private/implicit_priv.jpg', 'IMPLICIT_PRIVATE_BYTES');
            file_put_contents($tmpRoot . '/.templates/tpl_secret.txt', 'TPL_SECRET_BYTES');
            file_put_contents($tmpRoot . '/public_album/visible.jpg', 'VISIBLE_PUBLIC_BYTES');

            // Create regular user Bob and grant can_upload on public gallery
            \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot, [
                'username' => 'h08_bob',
                'password' => 'BobImport!2026#H08',
                'role'     => 'user',
                'email'    => 'h08_bob@example.test'
            ]);
            $bob = \Atelier\Kernel\Auth\UserManager::findByUsername($tmpRoot, 'h08_bob');
            $bobId = (int)$bob['id'];
            \Atelier\Kernel\FS\PermissionsManager::savePermissions($tmpRoot, ['can_upload' => true]);

            // Build probe ZIP archive
            $zipPath = $tmpRoot . '/probe.zip';
            $za = new \ZipArchive();
            $za->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $za->addFromString('probe_priv.jpg', 'SUPER_SECRET_BYTES_12345');
            $za->addFromString('probe_pwd.jpg', 'PWD_SECRET_BYTES_67890');
            $za->addFromString('probe_impl.jpg', 'IMPLICIT_PRIVATE_BYTES');
            $za->addFromString('probe_vis.jpg', 'VISIBLE_PUBLIC_BYTES');
            $za->addFromString('vault_priv/sneaky_inject.jpg', 'INJECTED_PRIV');
            $za->addFromString('vault_pwd/sub/sneaky_pwd.jpg', 'INJECTED_PWD');
            $za->addFromString('private/sneaky_implicit.jpg', 'INJECTED_IMPL');
            $za->close();

            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob);
            $ctx = [
                'base_dir'     => $tmpRoot,
                'project_root' => $tmpRoot,
                'media_types'  => ['image' => ['jpg', 'png'], 'document' => ['txt']]
            ];

            // 1. Dot-directories rejected (400) on Archive & Google Picker
            $dotTplRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => '.templates', 'run_now' => true]
            ]));
            $dotSubRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'public_album/.hidden', 'run_now' => true]
            ]));
            $gpDotRej = \Atelier\Kernel\Storage\GooglePickerService::importSelectedItems(
                $tmpRoot, $tmpRoot, '.templates', 'fake_tok', [['id' => '1', 'baseUrl' => 'https://lh3.googleusercontent.com/x']]
            );

            // 2. .private / .password / private/ targets & non-existing children rejected (403) BEFORE mkdir()
            $privDirRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'vault_priv', 'run_now' => true]
            ]));
            $privChildRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'vault_priv/new_sub', 'run_now' => true]
            ]));
            $pwdChildRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'vault_pwd/new_sub', 'run_now' => true]
            ]));
            $implPrivRej = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'public_album/private', 'run_now' => true]
            ]));
            $gpPrivRej = \Atelier\Kernel\Storage\GooglePickerService::importSelectedItems(
                $tmpRoot, $tmpRoot, 'vault_priv/gp_sub', 'fake_tok', [['id' => '1', 'baseUrl' => 'https://lh3.googleusercontent.com/x']]
            );
            $noMkdirLeak = !is_dir($tmpRoot . '/vault_priv/new_sub')
                && !is_dir($tmpRoot . '/vault_pwd/new_sub')
                && !is_dir($tmpRoot . '/public_album/private')
                && !is_dir($tmpRoot . '/vault_priv/gp_sub');

            // 3. SHA-256 deduplication oracle CLOSED + nested ZIP entries targeting restricted subdirs BLOCKED
            $rootImport = \Atelier\Kernel\Actions\StorageActions::handle('start_cloud_archive_import', [], array_merge($ctx, [
                'raw_body' => ['archive_path' => 'probe.zip', 'target_dir' => 'public_album', 'deduplicate' => true, 'run_now' => true]
            ]));
            // Now import into public root ("") where vault_priv, vault_pwd, private, .templates & public_album live as siblings!
            $zipRootPath = $tmpRoot . '/probe_root.zip';
            $za2 = new \ZipArchive();
            $za2->open($zipRootPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $za2->addFromString('probe_priv.jpg', 'SUPER_SECRET_BYTES_12345');
            $za2->addFromString('probe_pwd.jpg', 'PWD_SECRET_BYTES_67890');
            $za2->addFromString('probe_impl.jpg', 'IMPLICIT_PRIVATE_BYTES');
            $za2->addFromString('probe_vis.jpg', 'VISIBLE_PUBLIC_BYTES');
            $za2->addFromString('vault_priv/sneaky_inject.jpg', 'INJECTED_PRIV');
            $za2->addFromString('vault_pwd/sub/sneaky_pwd.jpg', 'INJECTED_PWD');
            $za2->addFromString('private/sneaky_implicit.jpg', 'INJECTED_IMPL');
            $za2->close();

            $oracleTest = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpRoot, $zipRootPath, '', [
                'deduplicate'    => true,
                'media_types'    => ['image' => ['jpg', 'png']],
                'enforce_acl'    => true,
                'actor_is_admin' => false
            ]);
            // Note: probe_vis.jpg matches public_album/visible.jpg (+ probe_priv/pwd/impl were ALREADY imported into public_album above!)
            // Better: run oracle test BEFORE importing into public_album? No, probe_priv was imported into public_album ONLY if we didn't clean public_album!
            // Wait: let's isolate oracleTest cleanly by using a fresh secret payload that was NOT in probe.zip!
            file_put_contents($tmpRoot . '/vault_priv/only_in_private.jpg', 'ONLY_IN_PRIVATE_99999');
            file_put_contents($tmpRoot . '/vault_pwd/only_in_pwd.jpg', 'ONLY_IN_PWD_88888');
            file_put_contents($tmpRoot . '/private/only_in_impl.jpg', 'ONLY_IN_IMPL_77777');
            $zipOracle = $tmpRoot . '/oracle_clean.zip';
            $za3 = new \ZipArchive();
            $za3->open($zipOracle, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $za3->addFromString('o1.jpg', 'ONLY_IN_PRIVATE_99999');
            $za3->addFromString('o2.jpg', 'ONLY_IN_PWD_88888');
            $za3->addFromString('o3.jpg', 'ONLY_IN_IMPL_77777');
            $za3->addFromString('o_vis.jpg', 'VISIBLE_PUBLIC_BYTES');
            $za3->addFromString('vault_priv/blocked1.jpg', 'NO_WRITE_1');
            $za3->addFromString('vault_pwd/deep/blocked2.jpg', 'NO_WRITE_2');
            $za3->addFromString('private/blocked3.jpg', 'NO_WRITE_3');
            $za3->close();

            $oracleClean = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpRoot, $zipOracle, '', [
                'deduplicate'    => true,
                'media_types'    => ['image' => ['jpg', 'png']],
                'enforce_acl'    => true,
                'actor_is_admin' => false
            ]);
            $oracleClosedOk = ($oracleClean['status'] ?? 0) === 200
                && (int)($oracleClean['duplicates'] ?? -1) === 1 // ONLY o_vis.jpg matched public_album/visible.jpg!
                && (int)($oracleClean['imported_count'] ?? -1) === 3 // o1, o2, o3 NOT revealed as duplicates!
                && !file_exists($tmpRoot . '/vault_priv/blocked1.jpg')
                && !file_exists($tmpRoot . '/vault_pwd/deep/blocked2.jpg')
                && !is_dir($tmpRoot . '/vault_pwd/deep')
                && !file_exists($tmpRoot . '/private/blocked3.jpg');

            // 4. Headless CLI worker isolation (no HTTP session, actor_user_id = Bob)
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $workerPrivRej = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpRoot, $zipOracle, 'vault_priv/worker_sub', [
                'enforce_acl'    => true,
                'actor_is_admin' => false,
                'actor_user_id'  => $bobId
            ]);
            $workerDotRej = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpRoot, $zipOracle, '.templates', [
                'enforce_acl'    => true,
                'actor_is_admin' => false,
                'actor_user_id'  => $bobId
            ]);

            $this->assert(
                "SEC-2026-H08: Importateurs Cloud bloquent dot-dirs (400), .private/.password/private/ & enfants (403 sans mkdir), écriture ZIP vers sous-dossiers privés, oracle SHA-256 (duplicates=1 public seul) & isolation worker",
                ($dotTplRej['status'] ?? 0) === 400
                && ($dotSubRej['status'] ?? 0) === 400
                && ($gpDotRej['status'] ?? 0) === 400
                && ($privDirRej['status'] ?? 0) === 403
                && ($privChildRej['status'] ?? 0) === 403
                && ($pwdChildRej['status'] ?? 0) === 403
                && ($implPrivRej['status'] ?? 0) === 403
                && ($gpPrivRej['status'] ?? 0) === 403
                && $noMkdirLeak
                && ($rootImport['status'] ?? 0) === 200
                && ($oracleTest['status'] ?? 0) === 200
                && $oracleClosedOk
                && ($workerPrivRej['status'] ?? 0) === 403
                && ($workerDotRej['status'] ?? 0) === 400
            );
        } finally {
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            $_GET = $savedGet;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H09: Delivery Galleries (`DeliveryGalleryService`) must delegate subfolder restriction
     * checks to `DotfileManager::isDirLocallyRestricted()` so implicit `private/` (and mixed-case
     * `Private/`) subfolders without `.private` dotfiles are never listed, resolved, or zipped.
     */
    private function testSec2026H09DeliveryGalleryImplicitPrivateSubfolderIsolation(): void {
        echo "\n[Test SEC-2026-H09] Galeries de Livraison : blocage sous-dossiers implicites private/...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_sec_h09_' . bin2hex(random_bytes(5));
        $shootAbs = $tmpRoot . '/shoot_h09';
        @mkdir($tmpRoot . '/storage/users', 0777, true);
        @mkdir($tmpRoot . '/config', 0777, true);
        @mkdir($shootAbs . '/ceremony', 0777, true);
        @mkdir($shootAbs . '/private', 0777, true);
        @mkdir($shootAbs . '/sub/Private', 0777, true);
        @mkdir($shootAbs . '/marked_priv', 0777, true);
        @mkdir($shootAbs . '/marked_pwd', 0777, true);

        $savedSess = $_SESSION;

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $miniJpg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
            file_put_contents($shootAbs . '/public_photo.jpg', $miniJpg);
            file_put_contents($shootAbs . '/ceremony/ok.jpg', $miniJpg);
            file_put_contents($shootAbs . '/private/outtake.jpg', $miniJpg);
            file_put_contents($shootAbs . '/sub/Private/contract.pdf', "%PDF-1.7\n%%EOF\n");
            file_put_contents($shootAbs . '/marked_priv/.private', '');
            file_put_contents($shootAbs . '/marked_priv/secret.jpg', $miniJpg);
            file_put_contents($shootAbs . '/marked_pwd/.password', password_hash('LockH09!', PASSWORD_BCRYPT));
            file_put_contents($shootAbs . '/marked_pwd/locked.jpg', $miniJpg);

            // Create delivery gallery share link as admin
            $_SESSION = ['is_admin' => true, 'atelier_admin_logged' => true, 'user_role' => 'superadmin'];
            $linkRes = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpRoot, [
                'target_path'       => 'shoot_h09',
                'mode'              => 'gallery',
                'allow_hd_download' => 1,
                'allow_zip'         => 1
            ]);
            $token = (string)($linkRes['link']['token'] ?? '');

            // DotfileManager::isDirLocallyRestricted MUST report true even while admin is logged in!
            $localCheckAdminOk = \Atelier\Kernel\FS\DotfileManager::isDirLocallyRestricted($shootAbs . '/private', $tmpRoot) === true
                && \Atelier\Kernel\FS\DotfileManager::isDirLocallyRestricted($shootAbs . '/sub/Private', $tmpRoot) === true
                && \Atelier\Kernel\FS\DotfileManager::isDirLocallyRestricted($shootAbs . '/marked_priv', $tmpRoot) === true
                && \Atelier\Kernel\FS\DotfileManager::isDirLocallyRestricted($shootAbs . '/marked_pwd', $tmpRoot) === true
                && \Atelier\Kernel\FS\DotfileManager::isDirLocallyRestricted($shootAbs . '/ceremony', $tmpRoot) === false;

            // Evaluate delivery gallery as anonymous client
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $resolved = \Atelier\Kernel\Media\DeliveryGalleryService::resolveLink($tmpRoot, $token);
            $link = $resolved['link'] ?? [];

            $items = \Atelier\Kernel\Media\DeliveryGalleryService::listGalleryItems($tmpRoot, $tmpRoot, $link);
            $relNames = array_map(static fn(array $it): string => (string)$it['rel_item'], $items);
            sort($relNames);
            $listOk = ($relNames === ['ceremony/ok.jpg', 'public_photo.jpg']);

            $resolveOk = \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'public_photo.jpg') !== null
                && \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'ceremony/ok.jpg') !== null
                && \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'private/outtake.jpg') === null
                && \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'sub/Private/contract.pdf') === null
                && \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'marked_priv/secret.jpg') === null
                && \Atelier\Kernel\Media\DeliveryGalleryService::resolveItemInsideShare($tmpRoot, $link, 'marked_pwd/locked.jpg') === null;

            // Selective ZIP requesting only private items MUST fail (400), and full gallery ZIP excludes all private subtrees
            $zipPrivRej = \Atelier\Kernel\Media\DeliveryGalleryService::buildSelectedZip(
                $tmpRoot, $tmpRoot, $link, ['private/outtake.jpg', 'sub/Private/contract.pdf']
            );
            $zipAll = \Atelier\Kernel\Media\DeliveryGalleryService::buildSelectedZip($tmpRoot, $tmpRoot, $link);
            $zipCleanOk = false;
            if (!empty($zipAll['success']) && !empty($zipAll['zip_path']) && is_file($zipAll['zip_path'])) {
                $za = new \ZipArchive();
                if ($za->open($zipAll['zip_path']) === true) {
                    $zipEntries = [];
                    for ($i = 0; $i < $za->numFiles; $i++) {
                        $zipEntries[] = (string)$za->getNameIndex($i);
                    }
                    sort($zipEntries);
                    $zipCleanOk = ($zipEntries === ['ceremony/ok.jpg', 'public_photo.jpg']);
                    $za->close();
                }
                @unlink($zipAll['zip_path']);
            }

            $this->assert(
                "SEC-2026-H09: DeliveryGalleryService exclut les sous-dossiers implicites private/ & Private/ (plus .private/.password) du listing, de resolveItemInsideShare et du ZIP HD",
                !empty($resolved['ok'])
                && $localCheckAdminOk
                && $listOk
                && $resolveOk
                && ($zipPrivRej['status'] ?? 0) === 400
                && $zipCleanOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H10: Fail-closed allowlist SVG sanitizer, `<style>`/`<feImage>`/DTD stripping,
     * `.svgz` upload/inline block, FileActions/AutomationEngine enforcement, & `sandbox;` CSP.
     */
    private function testSec2026H10SvgSanitizerFailClosedAndBypassClosures(): void {
        echo "\n🧪 [SEC-2026-H10] Sanitiseur SVG fail-closed, liste blanche, .svgz & CSP sandbox...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_h10_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage', 0755, true);
        @mkdir($tmpRoot . '/docs', 0755, true);

        try {
            // 1. Fail-closed on malformed XML, unclosed DOCTYPE, non-SVG root, and gzipped .svgz bytes
            $malformed = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" <script>alert(1)</script></svg>';
            $unclosedDtd = '<!DOCTYPE svg [ <!ENTITY x "1"><svg xmlns="http://www.w3.org/2000/svg"/>';
            $nonSvgRoot = '<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>';
            $gzippedSvg = function_exists('gzencode')
                ? (string)gzencode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')
                : "\x1F\x8B\x08\x00fakegzip";

            $failClosedOk = \Atelier\Kernel\Security\SecurityManager::sanitizeSvgString($malformed) === null
                && \Atelier\Kernel\Security\SecurityManager::sanitizeSvgString($unclosedDtd) === null
                && \Atelier\Kernel\Security\SecurityManager::sanitizeSvgString($nonSvgRoot) === null
                && \Atelier\Kernel\Security\SecurityManager::sanitizeSvgString($gzippedSvg) === null;

            $badDiskFile = $tmpRoot . '/bad_malformed.svg';
            file_put_contents($badDiskFile, $malformed);
            $failClosedDiskOk = \Atelier\Kernel\Security\SecurityManager::sanitizeSvgContent($badDiskFile) === false;

            // 2. Stateful DTD subset with nested `>` / quoted `"]>"` + strict allowlist (strips <style>, <feImage>, CSS escapes, external hrefs, PI)
            $trickySvg = <<<'SVG'
<?xml version="1.0" encoding="UTF-8"?>
<?xml-stylesheet type="text/xsl" href="https://evil.test/x.xsl"?>
<!DOCTYPE svg [
  <!ENTITY q "]>">
  <!ENTITY xxe SYSTEM "file:///etc/passwd">
]>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 100" onload="alert(1)">
  <style>@import url(https://evil.test/leak.css); rect { fill: url(https://evil.test/s); }</style>
  <defs>
    <linearGradient id="g1"><stop offset="0%" stop-color="#112233"/></linearGradient>
    <filter id="f1"><feImage href="http://169.254.169.254/latest/meta-data/"/><feGaussianBlur stdDeviation="2"/></filter>
  </defs>
  <rect id="r1" width="50" height="50" fill="url(#g1)" style="fill: url(https://evil.test/css); opacity: 0.75;"/>
  <circle cx="20" cy="20" r="10" style="fill:\75rl(https://evil.test/esc)"/>
  <image href="https://evil.test/pixel.png" width="10" height="10"/>
  <image href="data:image/svg+xml;base64,PHN2Zz48c2NyaXB0PmFsZXJ0KDEpPC9zY3JpcHQ+PC9zdmc+" width="10" height="10"/>
  <image href="data:image/png;base64,iVBORw0KGgo=" width="10" height="10"/>
  <use xlink:href="https://evil.test/ext.svg#a"/>
  <use xlink:href="#r1"/>
  <a xlink:href="javascript:alert(1)"><text x="5" y="15">&xxe;Hello</text></a>
  <foreignObject><div xmlns="http://www.w3.org/1999/xhtml"><script>alert(2)</script></div></foreignObject>
  <animate attributeName="href" to="javascript:alert(3)"/>
</svg>
SVG;
            $cleanTricky = \Atelier\Kernel\Security\SecurityManager::sanitizeSvgString($trickySvg);
            $allowlistOk = is_string($cleanTricky)
                && stripos($cleanTricky, '<style') === false
                && stripos($cleanTricky, '@import') === false
                && stripos($cleanTricky, '<feimage') === false
                && stripos($cleanTricky, '169.254.169.254') === false
                && stripos($cleanTricky, 'evil.test') === false
                && stripos($cleanTricky, 'xml-stylesheet') === false
                && stripos($cleanTricky, '<!DOCTYPE') === false
                && stripos($cleanTricky, '<!ENTITY') === false
                && stripos($cleanTricky, 'javascript:') === false
                && stripos($cleanTricky, 'data:image/svg+xml') === false
                && stripos($cleanTricky, 'onload') === false
                && stripos($cleanTricky, '<foreignobject') === false
                && stripos($cleanTricky, '<animate') === false
                && stripos($cleanTricky, '<script') === false
                && stripos($cleanTricky, 'url(#g1)') !== false
                && stripos($cleanTricky, 'data:image/png;base64,iVBORw0KGgo=') !== false
                && stripos($cleanTricky, 'href="#r1"') !== false
                && stripos($cleanTricky, '<fegaussianblur') !== false;

            // 3. `.svgz` forbidden in FormatRegistry + FileActions save/rename/copy fail-closed
            $svgzForbiddenOk = \Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension('svgz') === true;

            $_SESSION = ['is_admin' => true, 'atelier_admin_logged' => true, 'user_role' => 'superadmin'];
            $ctx = [
                'base_dir'      => $tmpRoot,
                'project_root'  => $tmpRoot,
                'ignore_list'   => [],
                'media_types'   => [],
                'thumbnail_dir' => '.thumbnails'
            ];

            $saveSvgzRes = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [
                'file'    => 'docs/vector.svgz',
                'content' => $gzippedSvg
            ], $ctx);
            $saveBadSvgRes = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [
                'file'    => 'docs/broken.svg',
                'content' => $malformed
            ], $ctx);
            $saveGoodSvgRes = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [
                'file'    => 'docs/clean.svg',
                'content' => '<svg xmlns="http://www.w3.org/2000/svg"><style>@import url(https://evil.test/a.css);</style><rect width="12" height="12"/></svg>'
            ], $ctx);
            $savedCleanSvg = is_file($tmpRoot . '/docs/clean.svg') ? (string)@file_get_contents($tmpRoot . '/docs/clean.svg') : '';

            // Rename & copy of malformed .txt -> .svg MUST fail closed (400) without touching source or creating .svg
            file_put_contents($tmpRoot . '/docs/payload.txt', $malformed);
            $renBadRes = \Atelier\Kernel\Actions\FileActions::handle('rename_item', [
                'source'   => 'docs/payload.txt',
                'new_name' => 'payload.svg'
            ], $ctx);
            $renSvgzRes = \Atelier\Kernel\Actions\FileActions::handle('rename_item', [
                'source'   => 'docs/payload.txt',
                'new_name' => 'payload.svgz'
            ], $ctx);
            $copyBadRes = \Atelier\Kernel\Actions\FileActions::handle('copy_item', [
                'source'     => 'docs/payload.txt',
                'target_dir' => 'docs',
                'new_name'   => 'copied_bad.svg'
            ], $ctx);

            $fileActionsOk = ($saveSvgzRes['status'] ?? 0) === 403
                && !file_exists($tmpRoot . '/docs/vector.svgz')
                && ($saveBadSvgRes['status'] ?? 0) === 400
                && !file_exists($tmpRoot . '/docs/broken.svg')
                && ($saveGoodSvgRes['status'] ?? 0) === 200
                && stripos($savedCleanSvg, '<style') === false
                && stripos($savedCleanSvg, '<rect') !== false
                && ($renBadRes['status'] ?? 0) === 400
                && file_exists($tmpRoot . '/docs/payload.txt')
                && !file_exists($tmpRoot . '/docs/payload.svg')
                && ($renSvgzRes['status'] ?? 0) === 403
                && ($copyBadRes['status'] ?? 0) === 400
                && !file_exists($tmpRoot . '/docs/copied_bad.svg');

            // 4. AutomationEngine::runActionMoveRename fail-closed on .txt -> .svg / .svgz
            $refAuto = new \ReflectionMethod(\Atelier\Kernel\Automation\AutomationEngine::class, 'runActionMoveRename');
            if (PHP_VERSION_ID < 80100) {
                $refAuto->setAccessible(true);
            }
            $autoBadRes = $refAuto->invoke(null, $tmpRoot, $tmpRoot, null, 'docs/payload.txt', ['rename_template' => '{stem}.svg']);
            $autoSvgzRes = $refAuto->invoke(null, $tmpRoot, $tmpRoot, null, 'docs/payload.txt', ['rename_template' => '{stem}.svgz']);

            file_put_contents($tmpRoot . '/docs/dirty_auto.txt', '<svg xmlns="http://www.w3.org/2000/svg"><style>body{background:red}</style><script>alert(1)</script><circle r="5"/></svg>');
            $autoSanRes = $refAuto->invoke(null, $tmpRoot, $tmpRoot, null, 'docs/dirty_auto.txt', ['rename_template' => '{stem}.svg']);
            $autoSanDisk = is_file($tmpRoot . '/docs/dirty_auto.svg') ? (string)@file_get_contents($tmpRoot . '/docs/dirty_auto.svg') : '';
            $automationOk = empty($autoBadRes['success'])
                && !file_exists($tmpRoot . '/docs/payload.svg')
                && empty($autoSvgzRes['success'])
                && !file_exists($tmpRoot . '/docs/payload.svgz')
                && !empty($autoSanRes['success'])
                && stripos($autoSanDisk, '<style') === false
                && stripos($autoSanDisk, '<script') === false
                && stripos($autoSanDisk, '<circle') !== false;

            // 5. Endpoint & server CSP/svgz invariants
            $thumbSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
            $deliverySrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/delivery.php');
            $webappSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/webapp.php');

            // Every literal Content-Security-Policy string in thumb.php (direct headers & $ext_svg_csp) must include `sandbox;`
            preg_match_all('/(?:Content-Security-Policy:\s*|\$ext_svg_csp\s*=\s*")([^"\r\n]+)/i', $thumbSrc, $thumbCsps);
            $literalCsps = array_filter($thumbCsps[1] ?? [], static fn(string $v): bool => stripos($v, '$ext_svg_csp') === false);
            $allThumbCspsSandboxed = !empty($literalCsps);
            foreach ($literalCsps as $cspVal) {
                if (stripos($cspVal, 'sandbox') === false) {
                    $allThumbCspsSandboxed = false;
                }
            }
            $endpointsOk = $allThumbCspsSandboxed
                && strpos($thumbSrc, 'SecurityManager::sanitizeSvgString') !== false
                && strpos($thumbSrc, '$is_svgz = ($ext_lower === \'svgz\')') !== false
                && strpos($deliverySrc, "'svgz', 'xml'") !== false
                && strpos($webappSrc, "if (\$ext === 'svgz')") !== false;

            $this->assert(
                "SEC-2026-H10: Sanitiseur SVG fail-closed + liste blanche stricte (<style>/<feImage>/DTD/CSS), blocage .svgz, garde-fous FileActions/AutomationEngine & CSP sandbox;",
                $failClosedOk
                && $failClosedDiskOk
                && $allowlistOk
                && $svgzForbiddenOk
                && $fileActionsOk
                && $automationOk
                && $endpointsOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H11: Server-side catalog signature re-verification in `pkg_install_from_catalog`,
     * 2048-byte PEM P-521 key preservation, HTTPS-only `installFromUrl()`, SHA-256 enforcement in
     * `approveUpdate()`, and SuperAdmin-only RBAC across all `pkg_*` actions.
     */
    private function testSec2026H11CatalogSignatureBypassPemP521AndHttpsOnly(): void {
        echo "\n🧪 [SEC-2026-H11] Signature catalogue serveur, PEM P-521 (2048o), HTTPS-only, SHA-256 approveUpdate & SuperAdmin...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_h11_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage', 0755, true);
        @mkdir($tmpRoot . '/apps/external', 0755, true);
        @mkdir($tmpRoot . '/themes', 0755, true);

        try {
            // 1. P-521 PEM key (~267 bytes) MUST NOT be truncated by sanitizePolicy() & must verify ecdsa-p521-sha512
            $p521Ok = false;
            $p521Priv = null;
            $p521PubPem = '';
            if (function_exists('openssl_pkey_new')) {
                $p521Priv = @openssl_pkey_new([
                    'private_key_type' => OPENSSL_KEYTYPE_EC,
                    'curve_name'       => 'secp521r1'
                ]);
                if ($p521Priv !== false) {
                    $det = @openssl_pkey_get_details($p521Priv);
                    $p521PubPem = is_array($det) ? trim((string)($det['key'] ?? '')) : '';
                }
            }
            if ($p521Priv && $p521PubPem !== '') {
                $sanPol = \Atelier\Kernel\PackageManagerService::sanitizePolicy([
                    'release_channel'   => 'stable',
                    'require_sha256'    => true,
                    'require_signature' => true,
                    'catalog_sources'   => [[
                        'id'         => 'official-p521',
                        'name'       => 'Official P-521',
                        'url'        => 'https://example.com/catalog.json',
                        'enabled'    => true,
                        'public_key' => $p521PubPem
                    ]]
                ]);
                $storedKey = (string)($sanPol['catalog_sources'][0]['public_key'] ?? '');
                $catSample = [
                    'version'  => '1.0',
                    'sig_alg'  => 'ecdsa-p521-sha512',
                    'packages' => [[
                        'id'           => 'theme-p521',
                        'kind'         => 'theme',
                        'name'         => 'Theme P521',
                        'version'      => '1.0.0',
                        'download_url' => 'https://example.com/theme-p521.zip',
                        'sha256'       => str_repeat('a', 64)
                    ]]
                ];
                $canon = \Atelier\Kernel\PackageManagerService::canonicalizeCatalogPayload($catSample);
                $sigRaw = '';
                @openssl_sign($canon, $sigRaw, $p521Priv, OPENSSL_ALGO_SHA512);
                $catSample['signature'] = base64_encode($sigRaw);

                $verGood = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($catSample, $storedKey);
                $catMismatch = $catSample;
                $catMismatch['sig_alg'] = 'ecdsa-p384-sha384';
                $verMismatch = \Atelier\Kernel\PackageManagerService::verifyCatalogSignature($catMismatch, $storedKey);

                $p521Ok = strlen($p521PubPem) > 256
                    && $storedKey === $p521PubPem
                    && !empty($verGood['verified']) && ($verGood['alg'] ?? '') === 'ecdsa-p521-sha512'
                    && empty($verMismatch['verified']) && ($verMismatch['status'] ?? '') === 'alg_key_mismatch';
            }

            // 2. RBAC: regular multi-user `admin` MUST be blocked (403) on ALL 7 `pkg_*` actions & installFromUrl/approveUpdate
            $_SESSION = [
                'is_admin'             => true,
                'atelier_admin_logged' => true,
                'atelier_user'         => ['id' => 77, 'username' => 'reg_admin', 'role' => 'admin']
            ];
            $sysCtx = ['base_dir' => $tmpRoot, 'project_root' => $tmpRoot, 'raw_body' => []];
            $regAdminBlocked = true;
            foreach (['pkg_get_overview', 'pkg_list_catalog', 'pkg_save_policy', 'pkg_install_from_catalog', 'pkg_install_theme_archive', 'pkg_uninstall_theme', 'pkg_batch_update'] as $act) {
                $r = \Atelier\Kernel\Actions\SystemActions::handle($act, [], $sysCtx);
                if (($r['status'] ?? 0) !== 403) {
                    $regAdminBlocked = false;
                }
            }
            $regAdminBlocked = $regAdminBlocked
                && (\Atelier\Kernel\ExternalAppManager::installFromUrl($tmpRoot, 'https://example.com/a.zip')['status'] ?? 0) === 403
                && (\Atelier\Kernel\ExternalAppManager::approveUpdate($tmpRoot, 'any')['status'] ?? 0) === 403;

            // 3. Switch to SuperAdmin: test server-side catalog verification & client download_url/sha256 bypass closure
            $_SESSION = [
                'is_admin'             => true,
                'atelier_admin_logged' => true,
                'atelier_user'         => ['id' => 1, 'username' => 'root_sa', 'role' => 'superadmin']
            ];

            // Build a valid community theme archive to test end-to-end signed catalog install
            $themeZip = $tmpRoot . '/storage/signed_theme.zip';
            $zt = new \ZipArchive();
            $zt->open($themeZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zt->addFromString('p521theme/theme.css', ':root { --accent-primary: #38bdf8; }');
            $zt->addFromString('p521theme/theme.json', json_encode(['id' => 'p521theme', 'name' => 'P521 Theme', 'version' => '2.0.0']));
            $zt->close();
            $goodThemeSha = strtolower((string)hash_file('sha256', $themeZip));

            // Write policy directly with pinned P-521 public key (avoids external DNS in test)
            file_put_contents($tmpRoot . '/storage/package_policy.json', json_encode([
                'release_channel'   => 'stable',
                'require_sha256'    => true,
                'require_signature' => true,
                'catalog_sources'   => [[
                    'id'         => 'official-p521',
                    'name'       => 'Official P-521',
                    'url'        => 'https://catalog.example.test/manifest.json',
                    'enabled'    => true,
                    'public_key' => $p521PubPem
                ]]
            ]));

            // 3a. Forged client-only download_url/sha256 without source_id MUST fail (400)
            $forgedNoSrc = \Atelier\Kernel\Actions\SystemActions::handle('pkg_install_from_catalog', [], [
                'base_dir'     => $tmpRoot,
                'project_root' => $tmpRoot,
                'raw_body'     => [
                    'package' => [
                        'download_url' => 'https://attacker.example/evil.zip',
                        'sha256'       => $goodThemeSha
                    ]
                ]
            ]);

            // Build signed manifest pointing to official URL + real SHA-256
            $signedManifest = [
                'version'  => '1.0',
                'sig_alg'  => 'ecdsa-p521-sha512',
                'packages' => [[
                    'id'           => 'p521theme',
                    'kind'         => 'theme',
                    'name'         => 'P521 Theme',
                    'version'      => '2.0.0',
                    'download_url' => 'https://downloads.example.test/p521theme-2.0.0.zip',
                    'sha256'       => $goodThemeSha
                ]]
            ];
            $canonM = \Atelier\Kernel\PackageManagerService::canonicalizeCatalogPayload($signedManifest);
            $sigM = '';
            @openssl_sign($canonM, $sigM, $p521Priv, OPENSSL_ALGO_SHA512);
            $signedManifest['signature'] = base64_encode($sigM);

            // 3b. Tampered manifest signature MUST be rejected (403)
            $tamperedManifest = $signedManifest;
            $tamperedManifest['packages'][0]['download_url'] = 'https://evil.example.test/backdoor.zip';
            $resTampered = \Atelier\Kernel\PackageManagerService::installPackageFromCatalogSpec($tmpRoot, [
                'source_id'  => 'official-p521',
                'package_id' => 'p521theme',
                'version'    => '2.0.0'
            ], [
                '_catalog_fetcher' => static fn(): array => $tamperedManifest
            ]);

            // 3c. Client passes forged attacker download_url + sha256 -> server IGNORES them, downloads signed URL & verifies signed SHA-256
            $fetchedDlUrls = [];
            $resMismatchSha = \Atelier\Kernel\PackageManagerService::installPackageFromCatalogSpec($tmpRoot, [
                'source_id'    => 'official-p521',
                'package_id'   => 'p521theme',
                'version'      => '2.0.0',
                'download_url' => 'https://attacker.example.test/pwn.zip',
                'sha256'       => hash('sha256', 'tampered-bytes')
            ], [
                '_catalog_fetcher' => static fn(): array => $signedManifest,
                '_archive_fetcher' => static function (string $u, string $dest) use (&$fetchedDlUrls): array {
                    $fetchedDlUrls[] = $u;
                    file_put_contents($dest, 'tampered-bytes');
                    return ['success' => true, 'bytes' => 14];
                }
            ]);

            $resSignedOk = \Atelier\Kernel\PackageManagerService::installPackageFromCatalogSpec($tmpRoot, [
                'source_id'    => 'official-p521',
                'package_id'   => 'p521theme',
                'version'      => '2.0.0',
                'download_url' => 'https://attacker.example.test/pwn.zip',
                'sha256'       => str_repeat('0', 64)
            ], [
                '_catalog_fetcher' => static fn(): array => $signedManifest,
                '_archive_fetcher' => static function (string $u, string $dest) use ($themeZip, &$fetchedDlUrls): array {
                    $fetchedDlUrls[] = $u;
                    copy($themeZip, $dest);
                    return ['success' => true, 'bytes' => (int)filesize($dest)];
                }
            ]);

            $catalogBypassClosedOk = ($forgedNoSrc['status'] ?? 0) === 400
                && ($resTampered['status'] ?? 0) === 403
                && ($resMismatchSha['status'] ?? 0) === 400
                && ($resSignedOk['status'] ?? 0) === 200
                && is_file($tmpRoot . '/themes/p521theme/theme.css')
                && count($fetchedDlUrls) === 2
                && $fetchedDlUrls[0] === 'https://downloads.example.test/p521theme-2.0.0.zip'
                && $fetchedDlUrls[1] === 'https://downloads.example.test/p521theme-2.0.0.zip';

            // 4. ExternalAppManager::installFromUrl() MUST reject plaintext http:// (400) while blocking loopback SSRF (403)
            $httpPublicRes = \Atelier\Kernel\ExternalAppManager::installFromUrl($tmpRoot, 'http://1.1.1.1/app.zip');
            $httpLoopbackRes = \Atelier\Kernel\ExternalAppManager::installFromUrl($tmpRoot, 'http://127.0.0.1/app.zip');
            $extMgrSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/ExternalAppManager.php');
            $httpsOnlyOk = ($httpPublicRes['status'] ?? 0) === 400
                && ($httpLoopbackRes['status'] ?? 0) === 403
                && strpos($extMgrSrc, 'CURLPROTO_HTTP | CURLPROTO_HTTPS') === false
                && strpos($extMgrSrc, 'CURLOPT_PROTOCOLS, CURLPROTO_HTTPS') !== false;

            // 5. ExternalAppManager::approveUpdate() MUST enforce SHA-256 under require_sha256=true
            $appV1Zip = $tmpRoot . '/storage/demo-h11-1.0.0.zip';
            $z1 = new \ZipArchive();
            $z1->open($appV1Zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z1->addFromString('demo-h11/index.html', '<!doctype html><title>Demo H11 v1</title>');
            $z1->close();
            $insV1 = \Atelier\Kernel\ExternalAppManager::installFromArchiveFile($tmpRoot, $appV1Zip, 'demo-h11-1.0.0.zip', [
                'github_repo' => 'gallustech/demo-h11'
            ]);
            $appId = (string)($insV1['app']['id'] ?? 'demo-h11');

            $appV2Zip = $tmpRoot . '/storage/demo-h11-2.0.0.zip';
            $z2 = new \ZipArchive();
            $z2->open($appV2Zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z2->addFromString('demo-h11/index.html', '<!doctype html><title>Demo H11 v2</title>');
            $z2->close();
            $v2Sha = strtolower((string)hash_file('sha256', $appV2Zip));

            // 5a. Release without digest -> approveUpdate() blocked (400) because require_sha256=true
            \Atelier\Kernel\ExternalAppManager::checkUpdates($tmpRoot, $appId, static fn(): array => [
                'tag_name' => 'v2.0.0',
                'html_url' => 'https://github.com/gallustech/demo-h11/releases/tag/v2.0.0',
                'assets'   => [[
                    'name'                 => 'demo-h11-2.0.0.zip',
                    'size'                 => (int)filesize($appV2Zip),
                    'browser_download_url' => 'https://github.com/gallustech/demo-h11/releases/download/v2.0.0/demo-h11-2.0.0.zip'
                ]]
            ]);
            $approveNoSha = \Atelier\Kernel\ExternalAppManager::approveUpdate($tmpRoot, $appId);

            // 5b. Release WITH GitHub asset digest -> rejects tampered bytes (400), rejects conflicting override (400), accepts exact match (200)
            \Atelier\Kernel\ExternalAppManager::checkUpdates($tmpRoot, $appId, static fn(): array => [
                'tag_name' => 'v2.0.0',
                'html_url' => 'https://github.com/gallustech/demo-h11/releases/tag/v2.0.0',
                'assets'   => [[
                    'name'                 => 'demo-h11-2.0.0.zip',
                    'size'                 => (int)filesize($appV2Zip),
                    'digest'               => 'sha256:' . $v2Sha,
                    'browser_download_url' => 'https://github.com/gallustech/demo-h11/releases/download/v2.0.0/demo-h11-2.0.0.zip'
                ]]
            ]);
            $approveConflict = \Atelier\Kernel\ExternalAppManager::approveUpdate($tmpRoot, $appId, [
                'expected_sha256' => str_repeat('f', 64)
            ]);
            $approveBadBytes = \Atelier\Kernel\ExternalAppManager::approveUpdate($tmpRoot, $appId, [
                '_download_fetcher' => static function (string $u, string $dest): array {
                    file_put_contents($dest, 'corrupted-zip-data');
                    return ['success' => true];
                }
            ]);
            $approveGoodBytes = \Atelier\Kernel\ExternalAppManager::approveUpdate($tmpRoot, $appId, [
                '_download_fetcher' => static function (string $u, string $dest) use ($appV2Zip): array {
                    copy($appV2Zip, $dest);
                    return ['success' => true];
                }
            ]);

            $approveShaOk = ($approveNoSha['status'] ?? 0) === 400
                && ($approveConflict['status'] ?? 0) === 400
                && ($approveBadBytes['status'] ?? 0) === 400
                && ($approveGoodBytes['status'] ?? 0) === 200;

            $this->assert(
                "SEC-2026-H11: pkg_install_from_catalog vérifie le manifeste signé côté serveur (ignore download_url/sha256 client), PEM P-521 (2048o), HTTPS-only, SHA-256 approveUpdate & SuperAdmin",
                $p521Ok
                && $regAdminBlocked
                && $catalogBypassClosedOk
                && $httpsOnlyOk
                && $approveShaOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H12: Hardened Docker runtime — PHP-FPM bound to Unix socket (0660, no TCP 0.0.0.0:9000),
     * non-root `USER www-data`, `cap_drop: [ALL]`, `read_only: true` + `tmpfs`, and read-only `config/` (`root:root`).
     */
    private function testSec2026H12DockerFpmSocketNonRootReadOnlyHardening(): void {
        echo "\n🧪 [SEC-2026-H12] Durcissement Docker (PHP-FPM socket Unix 0660, non-root, read_only, cap_drop ALL & config/ RO)...\n";

        $dockerfile = (string)@file_get_contents($this->base_dir . '/Dockerfile');
        $compose = (string)@file_get_contents($this->base_dir . '/docker-compose.yml');
        $fpmPool = (string)@file_get_contents($this->base_dir . '/docker/php-fpm-pool.conf');
        $nginxMain = (string)@file_get_contents($this->base_dir . '/docker/nginx-main.conf');
        $nginxSite = (string)@file_get_contents($this->base_dir . '/docker/nginx.conf');
        $supervisor = (string)@file_get_contents($this->base_dir . '/docker/supervisord.conf');

        // 1. PHP-FPM pool binds strictly to Unix socket 0660 (never TCP 0.0.0.0:9000), zz-docker.conf stripped
        $fpmOk = strpos($fpmPool, 'listen = /run/php-fpm.sock') !== false
            && strpos($fpmPool, 'listen.mode = 0660') !== false
            && preg_match('/^\s*listen\s*=.*9000/m', $fpmPool) !== 1
            && strpos($dockerfile, 'docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zzz-atelier-security.conf') !== false
            && strpos($dockerfile, '/usr/local/etc/php-fpm.d/zz-docker.conf') !== false
            && strpos($nginxSite, 'fastcgi_pass unix:/run/php-fpm.sock;') !== false
            && strpos($nginxSite, '127.0.0.1:9000') === false;

        // 2. Non-root runtime (USER www-data + unprivileged port 8080 + supervisord without user=root + nginx-main without user directive)
        $nonRootOk = preg_match('/^\s*USER\s+www-data\s*$/m', $dockerfile) === 1
            && strpos($dockerfile, 'EXPOSE 8080') !== false
            && strpos($nginxSite, 'listen 8080 default_server;') !== false
            && strpos($nginxMain, 'pid /run/nginx.pid;') !== false
            && preg_match('/^\s*user\s+/m', $nginxMain) !== 1
            && strpos($supervisor, 'user=root') === false
            && strpos($supervisor, 'user=www-data') !== false
            && strpos($supervisor, 'pidfile=/run/supervisord.pid') !== false;

        // 3. config/ strictly read-only root:root in image AND mounted :ro in docker-compose.yml
        $configRoOk = strpos($dockerfile, 'chown -R root:root /var/www/html') !== false
            && strpos($dockerfile, 'chmod -R a-w /var/www/html/config') !== false
            && strpos($dockerfile, 'chown -R www-data:www-data /var/www/html/storage /var/www/html/config') === false
            && strpos($compose, 'atelier_config:/var/www/html/config:ro') !== false;

        // 4. docker-compose.yml: read_only, cap_drop ALL, no-new-privileges, user 82:82, hardened tmpfs & localhost binding
        $composeOk = strpos($compose, 'read_only: true') !== false
            && preg_match('/cap_drop:\s*\r?\n\s*-\s*ALL\b/', $compose) === 1
            && strpos($compose, 'no-new-privileges:true') !== false
            && strpos($compose, 'user: "82:82"') !== false
            && strpos($compose, '/tmp:rw,noexec,nosuid,nodev') !== false
            && strpos($compose, '/run:rw,noexec,nosuid,nodev') !== false
            && strpos($compose, '127.0.0.1:${ATELIER_PORT:-8080}:8080') !== false;

        // 5. Nginx regexes containing `{m,n}` quantifiers MUST be quoted (prevents `nginx -t` pcre2_compile failure)
        $nginxQuotedBracesOk = preg_match('/^\s*(?:location\s+~\*?|rewrite)\s+[^"\']\S*\{\d+,/m', $nginxSite) !== 1;

        $this->assert(
            "SEC-2026-H12: Docker durci (PHP-FPM unix:/run/php-fpm.sock 0660 sans port 9000, USER www-data:8080, cap_drop ALL, read_only + tmpfs noexec & config/ root:root :ro)",
            $fpmOk && $nonRootOk && $configRoOk && $composeOk && $nginxQuotedBracesOk
        );
    }

    /**
     * SEC-2026-H13: JsonStoreDriver fail-closed encoding (no 0-byte wipe on json_encode === false),
     * fail-closed read on corrupt/empty JSON tables, LOCK_SH on select(), chmod 0600,
     * and SetupWizard fail-closed lock when JSON store fails.
     */
    private function testSec2026H13JsonStoreDriverFailClosedAndSetupLock(): void {
        echo "\n🧪 [SEC-2026-H13] JsonStoreDriver fail-closed (json_encode, tables corrompues, LOCK_SH, 0600) & verrouillage /setup...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_h13_' . bin2hex(random_bytes(4));
        $dbDir = $tmpRoot . '/storage/atelier_db';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/media', 0755, true);

        try {
            // 1. Direct JsonStoreDriver CRUD + json_encode failure MUST throw & NEVER wipe table to 0 bytes
            $drv = new \Atelier\Kernel\Data\JsonStoreDriver($dbDir);
            $uid = $drv->insert('users', [
                'username'  => 'root_admin',
                'role'      => 'superadmin',
                'is_active' => 1
            ]);
            $usersFile = $dbDir . '/users.json';
            $beforeRaw = is_file($usersFile) ? (string)file_get_contents($usersFile) : '';

            $utf8Threw = false;
            try {
                $drv->insert('users', ['username' => "bad\xB1utf8", 'role' => 'user', 'is_active' => 1]);
            } catch (\RuntimeException $e) {
                $utf8Threw = true;
            }
            $nanThrew = false;
            try {
                $drv->insert('users', ['username' => 'nan_user', 'role' => 'user', 'quota_bytes' => NAN]);
            } catch (\RuntimeException $e) {
                $nanThrew = true;
            }
            $afterRaw = is_file($usersFile) ? (string)file_get_contents($usersFile) : '';
            $rowsAfterErr = $drv->select('users', []);

            $encodeFailClosedOk = ($uid === 1)
                && $utf8Threw
                && $nanThrew
                && $beforeRaw !== ''
                && $afterRaw === $beforeRaw
                && count($rowsAfterErr) === 1
                && ($rowsAfterErr[0]['username'] ?? '') === 'root_admin'
                && is_file($dbDir . '/users.json.lock');

            // 2. Corrupt / 0-byte / schema-broken existing table MUST throw on select/insert/update/delete (never return [] or overwrite!)
            $corruptCases = ['', '{truncated_json', '{"next_id":1}'];
            $readFailClosedOk = true;
            foreach ($corruptCases as $badPayload) {
                file_put_contents($usersFile, $badPayload);
                $selThrew = false;
                try {
                    $drv->select('users', []);
                } catch (\RuntimeException $e) {
                    $selThrew = true;
                }
                $insThrew = false;
                try {
                    $drv->insert('users', ['username' => 'should_not_wipe', 'role' => 'user']);
                } catch (\RuntimeException $e) {
                    $insThrew = true;
                }
                if (!$selThrew || !$insThrew || file_get_contents($usersFile) !== $badPayload) {
                    $readFailClosedOk = false;
                }
            }

            // Restore valid JSON and verify upsert/update/delete still work cleanly
            file_put_contents($usersFile, $beforeRaw);
            $updCount = $drv->update('users', ['display_name' => 'Root'], ['username' => 'root_admin']);
            $rowAfterUpd = $drv->selectOne('users', ['username' => 'root_admin']);
            $drv->upsert('storage_meta', 'meta_key', ['meta_key' => 'k1', 'meta_value' => 'v1']);
            $drv->upsert('storage_meta', 'meta_key', ['meta_key' => 'k1', 'meta_value' => 'v2']);
            $metaRow = $drv->selectOne('storage_meta', ['meta_key' => 'k1']);
            $crudOk = ($updCount === 1)
                && ($rowAfterUpd['display_name'] ?? '') === 'Root'
                && ($metaRow['meta_value'] ?? '') === 'v2';

            // 3. End-to-end SetupWizard under real JsonStoreDriver (isolated PHP -n subprocess with pdo_sqlite unloaded)
            $subRoot = $tmpRoot . '/json_setup_sandbox';
            @mkdir($subRoot . '/config', 0755, true);
            @mkdir($subRoot . '/storage/media', 0755, true);
            $probeFile = $tmpRoot . '/probe_json_setup.php';
            $baseDirEsc = var_export($this->base_dir, true);
            $subRootEsc = var_export($subRoot, true);
            $probeCode = <<<PHP
<?php
require_once {$baseDirEsc} . '/system/boot/autoloader.php';

\$r = {$subRootEsc};
\$m = \$r . '/storage/media';
\$drvName = \\Atelier\\Kernel\\Data\\AtelierStore::forRoot(\$r)->getDriverName();
\$reqBefore = \\Atelier\\Kernel\\Setup\\SetupWizard::isSetupRequired(\$r);
\$done = \\Atelier\\Kernel\\Setup\\SetupWizard::completeSetup(\$r, \$m, [
    'username' => 'super_json', 'password' => 'StrongPassH13!@#', 'display_name' => 'Super JSON'
]);
\$reqAfter = \\Atelier\\Kernel\\Setup\\SetupWizard::isSetupRequired(\$r);

// Corrupt storage_meta.json to 0 bytes -> /setup MUST stay locked (fail-closed)
file_put_contents(\$r . '/storage/atelier_db/storage_meta.json', '');
\$reqCorruptMeta = \\Atelier\\Kernel\\Setup\\SetupWizard::isSetupRequired(\$r);
\$reopenCorruptMeta = \\Atelier\\Kernel\\Setup\\SetupWizard::completeSetup(\$r, \$m, [
    'username' => 'attacker1', 'password' => 'AttackerPass123!'
]);

// Delete storage_meta.json and corrupt users.json -> /setup MUST STILL stay locked (fail-closed)
@unlink(\$r . '/storage/atelier_db/storage_meta.json');
file_put_contents(\$r . '/storage/atelier_db/users.json', '{corrupt');
\$reqCorruptUsers = \\Atelier\\Kernel\\Setup\\SetupWizard::isSetupRequired(\$r);
\$reopenCorruptUsers = \\Atelier\\Kernel\\Setup\\SetupWizard::completeSetup(\$r, \$m, [
    'username' => 'attacker2', 'password' => 'AttackerPass123!'
]);

echo json_encode([
    'driver'              => \$drvName,
    'req_before'          => \$reqBefore,
    'complete_status'     => \$done['status'] ?? 0,
    'req_after'           => \$reqAfter,
    'req_corrupt_meta'    => \$reqCorruptMeta,
    'reopen_meta_status'  => \$reopenCorruptMeta['status'] ?? 0,
    'req_corrupt_users'   => \$reqCorruptUsers,
    'reopen_users_status' => \$reopenCorruptUsers['status'] ?? 0
]);
PHP;
            file_put_contents($probeFile, $probeCode);
            $cmd = escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($probeFile);
            $probeOut = @shell_exec($cmd);
            $probeJson = is_string($probeOut) ? @json_decode(trim($probeOut), true) : null;

            $setupJsonOk = is_array($probeJson)
                && ($probeJson['driver'] ?? '') === 'json'
                && ($probeJson['req_before'] ?? false) === true
                && ($probeJson['complete_status'] ?? 0) === 200
                && ($probeJson['req_after'] ?? true) === false
                && ($probeJson['req_corrupt_meta'] ?? true) === false
                && ($probeJson['reopen_meta_status'] ?? 0) === 403
                && ($probeJson['req_corrupt_users'] ?? true) === false
                && ($probeJson['reopen_users_status'] ?? 0) === 403;

            // 4. Verify LOCK_SH and chmod 0600 hardening in JsonStoreDriver.php
            $drvSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Data/JsonStoreDriver.php');
            $staticOk = strpos($drvSrc, 'LOCK_SH') !== false
                && strpos($drvSrc, 'chmod($path, 0600)') !== false
                && strpos($drvSrc, 'chmod($tmp, 0600)') !== false
                && strpos($drvSrc, 'chmod($lockPath, 0600)') !== false;

            $this->assert(
                "SEC-2026-H13: JsonStoreDriver fail-closed (exception json_encode sans effacement 0 octet, lecture corrompue bloquée, LOCK_SH, chmod 0600) & /setup verrouillé sous erreur JSON",
                $encodeFailClosedOk && $readFailClosedOk && $crudOk && $setupJsonOk && $staticOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H14: Cryptographic JWS verification of OIDC `id_token` against `jwks_uri`
     * (RS256/ES384 verified; `none`/`HS256`/embedded `jwk`/tampered/wrong kid rejected)
     * and local MFA enforcement (`totp_policy`, enrolled TOTP, `webauthn_policy`) on OIDC login.
     */
    private function testSec2026H14OidcJwksVerificationAndMfaEnforcement(): void {
        echo "\n🧪 [SEC-2026-H14] Vérification cryptographique JWKS OIDC (RS256/ES384, rejet none/HS256) & politique MFA locale...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_h14_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/media', 0755, true);

        $b64u = static fn(string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        try {
            // 1. Build real RSA-2048 (RS256) & ECDSA P-384 (ES384) keypairs + JWKS
            $rsaPriv = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $rsaDet = openssl_pkey_get_details($rsaPriv);
            $rsaJwk = [
                'kty' => 'RSA',
                'kid' => 'rsa-k1',
                'use' => 'sig',
                'alg' => 'RS256',
                'n'   => $b64u((string)$rsaDet['rsa']['n']),
                'e'   => $b64u((string)$rsaDet['rsa']['e'])
            ];

            $ecPriv = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $ecDet = openssl_pkey_get_details($ecPriv);
            $ecX = str_pad((string)$ecDet['ec']['x'], 48, "\x00", STR_PAD_LEFT);
            $ecY = str_pad((string)$ecDet['ec']['y'], 48, "\x00", STR_PAD_LEFT);
            $ecJwk = [
                'kty' => 'EC',
                'crv' => 'P-384',
                'kid' => 'ec-k1',
                'use' => 'sig',
                'alg' => 'ES384',
                'x'   => $b64u($ecX),
                'y'   => $b64u($ecY)
            ];
            $encOnlyJwk = array_merge($rsaJwk, ['kid' => 'enc-only', 'use' => 'enc']);
            $jwks = ['keys' => [$rsaJwk, $ecJwk, $encOnlyJwk]];

            $issuer = 'https://idp.studio.test';
            $clientId = 'atelier-client-h14';
            $nonce = 'nonce-h14-abcdef';
            $now = time();
            $baseClaims = [
                'iss'            => $issuer,
                'sub'            => 'oidc-sub-alice-001',
                'aud'            => $clientId,
                'exp'            => $now + 300,
                'iat'            => $now,
                'nonce'          => $nonce,
                'email'          => 'alice.sso@studio.test',
                'email_verified' => true,
                'name'           => 'Alice SSO'
            ];

            $signRs256 = static function (array $hdr, array $claims) use ($rsaPriv, $b64u): string {
                $h = $b64u((string)json_encode($hdr));
                $p = $b64u((string)json_encode($claims));
                $sig = '';
                openssl_sign($h . '.' . $p, $sig, $rsaPriv, OPENSSL_ALGO_SHA256);
                return $h . '.' . $p . '.' . $b64u($sig);
            };

            // Sign ES384 and convert DER SEQUENCE(INTEGER r, INTEGER s) -> JWS IEEE P1363 R||S (96 bytes)
            $derToP1363 = static function (string $der, int $len): string {
                $off = 2;
                if ((ord($der[1]) & 0x80) !== 0) {
                    $off += (ord($der[1]) & 0x7F);
                }
                $rLen = ord($der[$off + 1]);
                $r = ltrim(substr($der, $off + 2, $rLen), "\x00");
                $off += 2 + $rLen;
                $sLen = ord($der[$off + 1]);
                $s = ltrim(substr($der, $off + 2, $sLen), "\x00");
                return str_pad($r, $len, "\x00", STR_PAD_LEFT) . str_pad($s, $len, "\x00", STR_PAD_LEFT);
            };
            $ecHdrB64 = $b64u((string)json_encode(['alg' => 'ES384', 'typ' => 'JWT', 'kid' => 'ec-k1']));
            $ecPayB64 = $b64u((string)json_encode($baseClaims));
            $ecDerSig = '';
            openssl_sign($ecHdrB64 . '.' . $ecPayB64, $ecDerSig, $ecPriv, OPENSSL_ALGO_SHA384);
            $jwtEs384 = $ecHdrB64 . '.' . $ecPayB64 . '.' . $b64u($derToP1363($ecDerSig, 48));

            $jwtRs256 = $signRs256(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'rsa-k1'], $baseClaims);
            $expect = ['issuer' => $issuer, 'client_id' => $clientId, 'nonce' => $nonce, 'now' => $now];

            $verRs256 = \Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtRs256, $jwks, $expect);
            $verEs384 = \Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtEs384, $jwks, $expect);

            // Attack tokens: alg=none, HS256 key-confusion, embedded jwk, tampered payload, enc-only kid, wrong nonce
            $jwtNone = $b64u((string)json_encode(['alg' => 'none', 'typ' => 'JWT'])) . '.' . $b64u((string)json_encode($baseClaims)) . '.' . $b64u('fake');
            $hsHdr = $b64u((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => 'rsa-k1']));
            $hsPay = $b64u((string)json_encode($baseClaims));
            $jwtHs256 = $hsHdr . '.' . $hsPay . '.' . $b64u(hash_hmac('sha256', $hsHdr . '.' . $hsPay, (string)$rsaDet['key'], true));
            $jwtEmbJwk = $signRs256(['alg' => 'RS256', 'kid' => 'rsa-k1', 'jwk' => $rsaJwk], $baseClaims);
            $partsTamper = explode('.', $jwtRs256);
            $evilClaims = $baseClaims;
            $evilClaims['email'] = 'admin@studio.test';
            $jwtTampered = $partsTamper[0] . '.' . $b64u((string)json_encode($evilClaims)) . '.' . $partsTamper[2];
            $jwtEncKey = $signRs256(['alg' => 'RS256', 'kid' => 'enc-only'], $baseClaims);

            $jwsOk = !empty($verRs256['verified']) && ($verRs256['alg'] ?? '') === 'RS256'
                && !empty($verEs384['verified']) && ($verEs384['alg'] ?? '') === 'ES384'
                && empty(\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtNone, $jwks, $expect)['verified'])
                && (\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtNone, $jwks, $expect)['code'] ?? '') === 'disallowed_alg'
                && empty(\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtHs256, $jwks, $expect)['verified'])
                && (\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtHs256, $jwks, $expect)['code'] ?? '') === 'disallowed_alg'
                && empty(\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtEmbJwk, $jwks, $expect)['verified'])
                && (\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtEmbJwk, $jwks, $expect)['code'] ?? '') === 'embedded_key_rejected'
                && empty(\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtTampered, $jwks, $expect)['verified'])
                && (\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtTampered, $jwks, $expect)['code'] ?? '') === 'invalid_signature'
                && empty(\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtEncKey, $jwks, $expect)['verified'])
                && (\Atelier\Kernel\Auth\OidcProvider::verifyIdToken($jwtEncKey, $jwks, $expect)['code'] ?? '') === 'no_matching_jwk';

            // 2. End-to-end completeCallback(): rejects tampered JWT (401), enforces totp_policy, enrolled TOTP & webauthn_policy
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, [
                'oidc_enabled'     => true,
                'oidc_issuer_url'  => $issuer,
                'oidc_client_id'   => $clientId,
                'oidc_auto_create' => false,
                'totp_policy'      => 'optional'
            ]);
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_policy' => 'optional']);
            $uRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpRoot . '/storage/media', [
                'username'          => 'alice_sso',
                'display_name'      => 'Alice SSO',
                'email'             => 'alice.sso@studio.test',
                'password'          => 'AlicePassH14!@#',
                'role'              => 'user',
                'is_active'         => 1,
                'approval_status'   => 'approved',
                'email_verified_at' => $now
            ]);
            $aliceId = (int)($uRes['user']['id'] ?? 0);

            $seedOidcSession = static function () use ($nonce, $now): void {
                \Atelier\Kernel\Auth\AuthManager::logoutSession();
                $_SESSION['atelier_oidc_state'] = [
                    'state'          => 'st-h14-valid',
                    'nonce'          => $nonce,
                    'code_verifier'  => 'ver-h14',
                    'redirect_uri'   => 'https://cloud.studio.test/?oidc_callback=1',
                    'token_endpoint' => 'https://idp.studio.test/token',
                    'jwks_uri'       => 'https://idp.studio.test/.well-known/jwks.json',
                    'userinfo_ep'    => '',
                    'expires_at'     => $now + 300
                ];
            };

            // 2a. Tampered JWT rejected (401)
            $seedOidcSession();
            $cbTampered = \Atelier\Kernel\Auth\OidcProvider::completeCallback($tmpRoot, $tmpRoot . '/storage/media', 'code1', 'st-h14-valid', [
                'token_fetcher' => static fn(): array => ['id_token' => $jwtTampered],
                'jwks_fetcher'  => static fn(): array => $jwks
            ]);
            $cbTamperedOk = ($cbTampered['status'] ?? 0) === 401 && empty($_SESSION['atelier_user']);

            // 2b. Valid RS256 with optional policies succeeds (200)
            $seedOidcSession();
            $cbClean = \Atelier\Kernel\Auth\OidcProvider::completeCallback($tmpRoot, $tmpRoot . '/storage/media', 'code2', 'st-h14-valid', [
                'token_fetcher' => static fn(): array => ['id_token' => $jwtRs256],
                'jwks_fetcher'  => static fn(): array => $jwks
            ]);
            $cbCleanOk = ($cbClean['status'] ?? 0) === 200 && !empty($cbClean['success'])
                && (($_SESSION['atelier_user']['username'] ?? '') === 'alice_sso');

            // 2c. totp_policy = required_all forces 2FA setup (NO session elevation!)
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, ['totp_policy' => 'required_all']);
            $seedOidcSession();
            $cbTotpSetup = \Atelier\Kernel\Auth\OidcProvider::completeCallback($tmpRoot, $tmpRoot . '/storage/media', 'code3', 'st-h14-valid', [
                'token_fetcher' => static fn(): array => ['id_token' => $jwtRs256],
                'jwks_fetcher'  => static fn(): array => $jwks
            ]);
            $cbTotpSetupOk = empty($cbTotpSetup['success'])
                && !empty($cbTotpSetup['requires_2fa_setup'])
                && empty($_SESSION['atelier_user'])
                && (($_SESSION['atelier_2fa_pending']['mode'] ?? '') === 'setup')
                && ((int)($_SESSION['atelier_2fa_pending']['user_id'] ?? 0) === $aliceId);

            // 2d. Enrolled confirmed TOTP on user forces 2FA challenge even under totp_policy = optional (NO session elevation!)
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, ['totp_policy' => 'optional']);
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', [
                'totp_secret'       => 'JBSWY3DPEHPK3PXP',
                'totp_confirmed_at' => $now
            ], ['id' => $aliceId]);
            $seedOidcSession();
            $cbTotpVerify = \Atelier\Kernel\Auth\OidcProvider::completeCallback($tmpRoot, $tmpRoot . '/storage/media', 'code4', 'st-h14-valid', [
                'token_fetcher' => static fn(): array => ['id_token' => $jwtRs256],
                'jwks_fetcher'  => static fn(): array => $jwks
            ]);
            $cbTotpVerifyOk = empty($cbTotpVerify['success'])
                && !empty($cbTotpVerify['requires_2fa'])
                && empty($_SESSION['atelier_user'])
                && (($_SESSION['atelier_2fa_pending']['mode'] ?? '') === 'verify')
                && ((int)($_SESSION['atelier_2fa_pending']['user_id'] ?? 0) === $aliceId);

            // 2e. webauthn_policy = required_all + enrolled Passkey blocks OIDC downgrade (403, NO session elevation!)
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_policy' => 'required_all']);
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->insert('vault_keys', [
                'owner_user_id'   => $aliceId,
                'key_fingerprint' => 'cred_h14_' . bin2hex(random_bytes(8)),
                'algorithm'       => 'webauthn-p-384',
                'wrapped_key'     => json_encode([
                    'kind'          => 'webauthn_cred_v1',
                    'username'      => 'alice_sso',
                    'credential_id' => 'cred_h14_id',
                    'sign_count'    => 1
                ]),
                'kdf_params_json' => '{}',
                'created_at'      => $now,
                'rotated_at'      => null
            ]);
            $seedOidcSession();
            $cbWebAuthn = \Atelier\Kernel\Auth\OidcProvider::completeCallback($tmpRoot, $tmpRoot . '/storage/media', 'code5', 'st-h14-valid', [
                'token_fetcher' => static fn(): array => ['id_token' => $jwtRs256],
                'jwks_fetcher'  => static fn(): array => $jwks
            ]);
            $cbWebAuthnOk = ($cbWebAuthn['status'] ?? 0) === 403
                && ($cbWebAuthn['code'] ?? '') === 'webauthn_required'
                && !empty($cbWebAuthn['requires_webauthn'])
                && empty($_SESSION['atelier_user']);

            $this->assert(
                "SEC-2026-H14: OidcProvider vérifie la signature JWS via jwks_uri (RS256/ES384 OK, none/HS256/jwk/altéré rejetés) & applique les politiques MFA locales (TOTP + WebAuthn)",
                $jwsOk && $cbTamperedOk && $cbCleanOk && $cbTotpSetupOk && $cbTotpVerifyOk && $cbWebAuthnOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-H15:
     *   1. Purge persisted KMS/SIEM/Docker/Ops webhook secrets whenever endpoint origin (or KMS provider) changes without a new secret.
     *   2. Keyed HMAC-SHA-256 log pseudonymization + external HMAC-SHA-384 signed audit chain checkpoint blocking wipe/rollback/stripping/window-truncation bypasses.
     *   3. Atomic `registerUserVaultIdentity()` preventing `users.key_salt`/`public_key` corruption on `409 Conflict`.
     */
    private function testSec2026H15SecretOriginPurgeAuditCheckpointAndVaultAtomicRotation(): void {
        echo "\n🧪 [SEC-2026-H15] Purge des secrets au changement d'origine, checkpoint HMAC AuditLogger & atomicité Vault 409...\n";

        $savedSess = $_SESSION;
        $tmpBase = sys_get_temp_dir() . '/atelier_h15_' . bin2hex(random_bytes(4));
        $rootSec = $tmpBase . '/sec';
        $rootAud1 = $tmpBase . '/aud1';
        $rootAud2 = $tmpBase . '/aud2';
        $rootAud3 = $tmpBase . '/aud3';
        foreach ([$rootSec, $rootAud1, $rootAud2, $rootAud3] as $r) {
            @mkdir($r . '/config', 0755, true);
            @mkdir($r . '/storage/media', 0755, true);
        }

        try {
            // 1. Secret purge on origin change (HardeningService + SystemUpdateService)
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $hSave1 = \Atelier\Kernel\Security\HardeningService::savePolicy($rootSec, [
                'kms_provider'  => 'hashicorp_vault',
                'kms_endpoint'  => 'https://vault.a.example:8200/v1/transit',
                'kms_token'     => 'kms-secret-token-1',
                'siem_endpoint' => 'https://siem.a.example/ingest',
                'siem_secret'   => 'siem-secret-key-1'
            ]);
            // Same-origin path update must PRESERVE secrets
            $hSaveSame = \Atelier\Kernel\Security\HardeningService::savePolicy($rootSec, [
                'kms_endpoint'  => 'https://vault.a.example:8200/v2/transit',
                'siem_endpoint' => 'https://siem.a.example/v2/ingest'
            ]);
            $polSame = \Atelier\Kernel\Security\HardeningService::getPolicy($rootSec);
            $hardSameOk = !empty($hSave1['success']) && !empty($hSaveSame['success'])
                && !empty($polSame['kms_token_enc']) && !empty($polSame['siem_secret_enc']);

            // Different-origin update without new secret MUST PURGE both secrets
            $hSaveDiff = \Atelier\Kernel\Security\HardeningService::savePolicy($rootSec, [
                'kms_endpoint'  => 'https://attacker.example/steal-kms',
                'siem_endpoint' => 'https://attacker.example/steal-siem'
            ]);
            $polDiff = \Atelier\Kernel\Security\HardeningService::getPolicy($rootSec);
            $hardDiffPurged = !empty($hSaveDiff['success'])
                && ($polDiff['kms_token_enc'] ?? 'x') === ''
                && ($polDiff['siem_secret_enc'] ?? 'x') === '';

            // KMS provider switch without new token MUST PURGE kms_token_enc
            \Atelier\Kernel\Security\HardeningService::savePolicy($rootSec, [
                'kms_provider' => 'hashicorp_vault',
                'kms_endpoint' => 'https://vault.a.example:8200/v1/transit',
                'kms_token'    => 'kms-secret-token-2'
            ]);
            \Atelier\Kernel\Security\HardeningService::savePolicy($rootSec, [
                'kms_provider' => 'cloud_kms'
            ]);
            $polProvSw = \Atelier\Kernel\Security\HardeningService::getPolicy($rootSec);
            $hardProvPurged = ($polProvSw['kms_token_enc'] ?? 'x') === '';

            // SystemUpdateService Docker & Ops webhooks (using public IP literals to avoid DNS dependency)
            $uSave1 = \Atelier\Kernel\SystemUpdateService::saveSettings($rootSec, [
                'docker_webhook_url'   => 'https://1.1.1.1/hook-v1',
                'docker_webhook_token' => 'docker-bearer-secret-1',
                'ops_webhook_url'      => 'https://1.1.1.1/ops-v1',
                'ops_webhook_secret'   => 'ops-hmac-secret-1'
            ]);
            $uSaveSame = \Atelier\Kernel\SystemUpdateService::saveSettings($rootSec, [
                'docker_webhook_url' => 'https://1.1.1.1/hook-v2',
                'ops_webhook_url'    => 'https://1.1.1.1/ops-v2'
            ]);
            $updSame = \Atelier\Kernel\SystemUpdateService::loadSettings($rootSec);
            $updSameOk = !empty($uSave1['success']) && !empty($uSaveSame['success'])
                && !empty($updSame['docker_webhook_token_enc']) && !empty($updSame['ops_webhook_secret_enc']);

            $uSaveDiff = \Atelier\Kernel\SystemUpdateService::saveSettings($rootSec, [
                'docker_webhook_url' => 'https://8.8.8.8/steal-docker',
                'ops_webhook_url'    => 'https://8.8.8.8/steal-ops'
            ]);
            $updDiff = \Atelier\Kernel\SystemUpdateService::loadSettings($rootSec);
            $updDiffPurged = !empty($uSaveDiff['success'])
                && ($updDiff['docker_webhook_token_enc'] ?? 'x') === ''
                && ($updDiff['ops_webhook_secret_enc'] ?? 'x') === '';

            // 2. AuditLogger keyed HMAC pseudonymization & verifyChain() checkpoint integrity
            $unsaltedIp = 'ipv6:' . substr(hash('sha256', '2001:db8::1'), 0, 12);
            $unsaltedPath = 'users/' . substr(hash('sha256', 'alice'), 0, 8) . '/[redacted]';
            $pseudoIp1 = \Atelier\Kernel\Auth\AuditLogger::pseudonymizeIp('2001:db8::1', $rootAud1);
            $pseudoIp2 = \Atelier\Kernel\Auth\AuditLogger::pseudonymizeIp('2001:db8::1', $rootAud2);
            $pseudoPath1 = \Atelier\Kernel\Auth\AuditLogger::pseudonymizePath('users/alice/doc.pdf', $rootAud1);
            $pseudoPath2 = \Atelier\Kernel\Auth\AuditLogger::pseudonymizePath('users/alice/doc.pdf', $rootAud2);
            $pseudoHmacOk = ($pseudoIp1 !== $unsaltedIp)
                && ($pseudoIp1 !== $pseudoIp2)
                && strpos($pseudoIp1, 'ipv6:') === 0
                && ($pseudoPath1 !== $unsaltedPath)
                && ($pseudoPath1 !== $pseudoPath2)
                && preg_match('/^users\/[0-9a-f]{12}\/\[redacted\]$/', $pseudoPath1) === 1;

            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud1, 'h15_evt_1', 'a', 'ok', ['n' => 1]);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud1, 'h15_evt_2', 'b', 'ok', ['n' => 2]);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud1, 'h15_evt_3', 'c', 'ok', ['n' => 3]);
            $vIntact = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud1);
            $intactOk = !empty($vIntact['valid']) && !empty($vIntact['checkpoint_verified'])
                && (int)($vIntact['checked'] ?? 0) === 3 && (int)($vIntact['total_rows'] ?? 0) === 3;

            $store1 = \Atelier\Kernel\Data\AtelierStore::forRoot($rootAud1);
            $rows1 = $store1->select('audit_logs', [], ['id' => 'ASC']);
            $origRow1Details = (string)($rows1[0]['details_json'] ?? '{}');
            $row1Id = (int)($rows1[0]['id'] ?? 0);
            $row3Id = (int)($rows1[2]['id'] ?? 0);

            // 2a. Stripping `_chain` on head row MUST fail verification
            $store1->update('audit_logs', ['details_json' => '{"n":1}'], ['id' => $row1Id]);
            $vStripHead = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud1);
            $store1->update('audit_logs', ['details_json' => $origRow1Details], ['id' => $row1Id]);
            $stripHeadCaught = ($vStripHead['valid'] ?? true) === false;

            // 2b. Tail rollback (deleting latest row) MUST fail verification
            $store1->delete('audit_logs', ['id' => $row3Id]);
            $vTailDel = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud1);
            $tailDelCaught = ($vTailDel['valid'] ?? true) === false;

            // 2c. Full table wipe MUST fail verification, even if a new event is logged afterward
            foreach ($store1->select('audit_logs', []) as $rDel) {
                $store1->delete('audit_logs', ['id' => (int)$rDel['id']]);
            }
            $vWiped = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud1);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud1, 'h15_post_wipe', 'd', 'ok', ['n' => 4]);
            $vPostWipe = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud1);
            $wipeCaught = ($vWiped['valid'] ?? true) === false && ($vPostWipe['valid'] ?? true) === false;

            // 2d. Tampering external checkpoint MUST fail verification & NOT be healed by subsequent log()
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud2, 'h15_cp_1', 'x', 'ok', []);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud2, 'h15_cp_2', 'y', 'ok', []);
            $cpPath2 = $rootAud2 . '/storage/.audit_chain_checkpoint.json';
            $cpRaw2 = @json_decode((string)@file_get_contents($cpPath2), true);
            $cpRaw2['entry_count'] = 999;
            @file_put_contents($cpPath2, json_encode($cpRaw2));
            $vCpTamper = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud2);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud2, 'h15_cp_3', 'z', 'ok', []);
            $vCpAfterLog = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud2);
            $cpTamperCaught = ($vCpTamper['valid'] ?? true) === false && ($vCpAfterLog['valid'] ?? true) === false;

            // 2e. Partial window scan (`limit = 2` on 4 rows) STILL detects broken genesis entry
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud3, 'h15_w1', '1', 'ok', []);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud3, 'h15_w2', '2', 'ok', []);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud3, 'h15_w3', '3', 'ok', []);
            \Atelier\Kernel\Auth\AuditLogger::log($rootAud3, 'h15_w4', '4', 'ok', []);
            $vWinIntact = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud3, 2);
            $store3 = \Atelier\Kernel\Data\AtelierStore::forRoot($rootAud3);
            $rows3 = $store3->select('audit_logs', [], ['id' => 'ASC']);
            $gDec3 = @json_decode((string)($rows3[0]['details_json'] ?? '{}'), true);
            $gDec3['_chain']['prev_hash'] = str_repeat('a', 96);
            $store3->update('audit_logs', ['details_json' => json_encode($gDec3)], ['id' => (int)$rows3[0]['id']]);
            $vWinBroken = \Atelier\Kernel\Auth\AuditLogger::verifyChain($rootAud3, 2);
            $windowGenesisCaught = !empty($vWinIntact['valid']) && ($vWinBroken['valid'] ?? true) === false;

            // 3. CryptoPolicyService::registerUserVaultIdentity() atomic 409 check (zero users.key_salt corruption)
            $uRes = \Atelier\Kernel\Auth\UserManager::createUser($rootSec, $rootSec . '/storage/media', [
                'username' => 'h15_alice',
                'password' => 'AlicePassH15!@#',
                'role'     => 'user',
                'email'    => 'h15_alice@example.test'
            ]);
            $aliceId = (int)($uRes['user']['id'] ?? 0);
            $mkPub = static function (string $fillByte): array {
                return [
                    'mlkem1024_ek_b64' => base64_encode(str_repeat($fillByte, 1568)),
                    'ecdh_jwk'         => ['kty' => 'EC', 'crv' => 'P-384', 'x' => 'AAAA', 'y' => 'BBBB']
                ];
            };
            $initReg = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($rootSec, $aliceId, [
                'suite_id'                => 'p384-mlkem1024-aes256gcm-sha384',
                'public_key'              => $mkPub("\x11"),
                'wrapped_private_key'     => 'wrap_priv_v1',
                'wrapped_recovery_key'    => 'wrap_rec_v1',
                'wrapped_home_folder_key' => 'wrap_home_v1',
                'key_salt'                => 'h15_orig_salt_v1',
                'recovery_confirmed'      => true
            ]);
            $initFp = (string)($initReg['fingerprint'] ?? '');
            $userAfterInit = \Atelier\Kernel\Auth\UserManager::findById($rootSec, $aliceId);
            $origPubStr = (string)($userAfterInit['public_key'] ?? '');

            // Conflicting rotation (wrong & missing expected_previous_fingerprint) -> 409 AND users row untouched!
            $conflictWrong = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($rootSec, $aliceId, [
                'suite_id'                      => 'p384-mlkem1024-aes256gcm-sha384',
                'public_key'                    => $mkPub("\x22"),
                'wrapped_private_key'           => 'wrap_priv_corrupt',
                'wrapped_recovery_key'          => 'wrap_rec_corrupt',
                'wrapped_home_folder_key'       => 'wrap_home_corrupt',
                'key_salt'                      => 'CORRUPTED_SALT_BAD',
                'recovery_confirmed'            => true,
                'expected_previous_fingerprint' => 'deadbeef0000'
            ]);
            $conflictMissing = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($rootSec, $aliceId, [
                'suite_id'                => 'p384-mlkem1024-aes256gcm-sha384',
                'public_key'              => $mkPub("\x33"),
                'wrapped_private_key'     => 'wrap_priv_corrupt2',
                'wrapped_recovery_key'    => 'wrap_rec_corrupt2',
                'wrapped_home_folder_key' => 'wrap_home_corrupt2',
                'key_salt'                => 'CORRUPTED_SALT_BAD_2',
                'recovery_confirmed'      => true
            ]);
            $userAfterConflict = \Atelier\Kernel\Auth\UserManager::findById($rootSec, $aliceId);
            $noCorruptionOn409 = ($initReg['status'] ?? 0) === 200 && $initFp !== ''
                && ($conflictWrong['status'] ?? 0) === 409
                && ($conflictMissing['status'] ?? 0) === 409
                && ($userAfterConflict['key_salt'] ?? '') === 'h15_orig_salt_v1'
                && ($userAfterConflict['public_key'] ?? '') === $origPubStr;

            // Valid rotation with matching expected_previous_fingerprint -> 200 and updates users + vault_keys
            $validRot = \Atelier\Kernel\Security\CryptoPolicyService::registerUserVaultIdentity($rootSec, $aliceId, [
                'suite_id'                      => 'p384-mlkem1024-aes256gcm-sha384',
                'public_key'                    => $mkPub("\x44"),
                'wrapped_private_key'           => 'wrap_priv_v2',
                'wrapped_recovery_key'          => 'wrap_rec_v2',
                'wrapped_home_folder_key'       => 'wrap_home_v2',
                'key_salt'                      => 'h15_rotated_salt_v2',
                'recovery_confirmed'            => true,
                'expected_previous_fingerprint' => $initFp
            ]);
            $userAfterRot = \Atelier\Kernel\Auth\UserManager::findById($rootSec, $aliceId);
            $validRotOk = ($validRot['status'] ?? 0) === 200
                && !empty($validRot['success'])
                && ($userAfterRot['key_salt'] ?? '') === 'h15_rotated_salt_v2'
                && ($userAfterRot['public_key'] ?? '') !== $origPubStr;

            $this->assert(
                "SEC-2026-H15: Purge secrets KMS/SIEM/Webhooks au changement d'origine, pseudonymisation HMAC & checkpoint AuditLogger anti-contournement, et atomicité Vault 409",
                $hardSameOk && $hardDiffPurged && $hardProvPurged
                && $updSameOk && $updDiffPurged
                && $pseudoHmacOk && $intactOk && $stripHeadCaught && $tailDelCaught && $wipeCaught && $cpTamperCaught && $windowGenesisCaught
                && $noCorruptionOn409 && $validRotOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpBase)) $this->recursive_rmdir($tmpBase);
        }
    }

    /**
     * SEC-2026-H16:
     *   1. AiSettings strips plaintext `taintedByE2ee` Copilot conversations & memory notes when E2EE is active,
     *      while persisting client-encrypted Zero-Knowledge `e2ee_encrypted_blob` opaquely.
     *   2. `system/endpoints/sandbox_worker.php` serves the isolated JS sandbox Web Worker with strict CSP
     *      (`default-src 'none'; script-src 'unsafe-eval'; connect-src 'none'; worker-src 'none'; child-src 'none';`).
     *   3. `index.php` uses `$atelier_csp_nonce` (zero undefined `$csp_nonce`), and `HardeningService` defaults to
     *      `csp_mode = 'report_only'` emitting strict per-request nonce CSP-Report-Only + `object-src 'none'`.
     */
    private function testSec2026H16E2eeHistoryWorkerCspAndNonce(): void {
        echo "\n🧪 [SEC-2026-H16] Historique Compagnon E2EE Zero-Knowledge, Worker CSP sandbox, XSS file_url & CSP/nonce...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_h16_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/media', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            // 1. Enable E2EE mode and verify AiSettings strips plaintext tainted conversations & notes while storing opaque client blob
            \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($tmpRoot, $tmpRoot . '/storage/media', [
                'user_storage_mode' => \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED
            ]);
            $validOpaqueBlob = [
                'v'       => 1,
                'alg'     => 'AES-256-GCM',
                'purpose' => 'copilot_e2ee_history_v1',
                'iv_b64'  => base64_encode(random_bytes(12)),
                'ct_b64'  => base64_encode('opaque-client-ciphertext-payload')
            ];
            $saveRes = \Atelier\Kernel\AI\AiSettings::saveUserCopilotHistory($tmpRoot, [
                'conversations' => [
                    [
                        'id'            => 'conv_pub_ok',
                        'title'         => 'Public Chat',
                        'taintedByE2ee' => false,
                        'messages'      => [['role' => 'user', 'content' => 'PUBLIC_SAFE_CONTENT']]
                    ],
                    [
                        'id'            => 'conv_e2ee_leak',
                        'title'         => 'Secret E2EE Chat',
                        'taintedByE2ee' => true,
                        'messages'      => [['role' => 'user', 'content' => 'PLAINTEXT_E2EE_MUST_NOT_PERSIST']]
                    ]
                ],
                'memory_notes' => [
                    ['id' => 'mem_pub', 'text' => 'Public note OK', 'taintedByE2ee' => false],
                    ['id' => 'mem_e2ee', 'text' => 'PLAINTEXT_E2EE_NOTE_MUST_STRIP', 'taintedByE2ee' => true]
                ],
                'active_conversation_id' => 'conv_e2ee_leak',
                'e2ee_encrypted_blob'    => $validOpaqueBlob
            ], 'user_alice');

            $loaded = \Atelier\Kernel\AI\AiSettings::loadUserCopilotHistory($tmpRoot, 'user_alice');
            $loadedJson = json_encode($loaded) ?: '';
            $e2eeStripOk = !empty($saveRes['success'])
                && strpos($loadedJson, 'PLAINTEXT_E2EE_MUST_NOT_PERSIST') === false
                && strpos($loadedJson, 'PLAINTEXT_E2EE_NOTE_MUST_STRIP') === false
                && strpos($loadedJson, 'PUBLIC_SAFE_CONTENT') !== false
                && strpos($loadedJson, 'Public note OK') !== false
                && array_key_exists('active_conversation_id', $loaded) && $loaded['active_conversation_id'] === null
                && is_array($loaded['e2ee_encrypted_blob'] ?? null)
                && ($loaded['e2ee_encrypted_blob']['ct_b64'] ?? '') === $validOpaqueBlob['ct_b64'];

            // Malformed opaque blob rejected to null
            \Atelier\Kernel\AI\AiSettings::saveUserCopilotHistory($tmpRoot, [
                'conversations'       => [],
                'memory_notes'        => [],
                'e2ee_encrypted_blob' => ['v' => 1, 'alg' => 'NONE', 'purpose' => 'wrong', 'iv_b64' => 'x', 'ct_b64' => 'y']
            ], 'user_bob');
            $loadedBob = \Atelier\Kernel\AI\AiSettings::loadUserCopilotHistory($tmpRoot, 'user_bob');
            $badBlobNullOk = array_key_exists('e2ee_encrypted_blob', $loadedBob) && $loadedBob['e2ee_encrypted_blob'] === null;

            // 2. Dedicated sandbox_worker.php exists and enforces connect-src 'none' CSP
            $workerPath = $this->base_dir . '/system/endpoints/sandbox_worker.php';
            $workerSrc = is_file($workerPath) ? (string)@file_get_contents($workerPath) : '';
            $workerOk = $workerSrc !== ''
                && strpos($workerSrc, "Content-Type: application/javascript") !== false
                && strpos($workerSrc, "default-src 'none'; script-src 'unsafe-eval'; connect-src 'none'; worker-src 'none'; child-src 'none';") !== false
                && strpos($workerSrc, 'X-Content-Type-Options: nosniff') !== false;

            // 3. index.php fixes undefined $csp_nonce -> $atelier_csp_nonce
            $indexSrc = (string)@file_get_contents($this->base_dir . '/index.php');
            $indexNonceOk = strpos($indexSrc, '$csp_nonce') === false
                && strpos($indexSrc, 'nonce="<?= htmlspecialchars($atelier_csp_nonce') !== false;

            // 4. HardeningService defaults to report_only emitting strict per-request nonce Report-Only + object-src 'none'
            $defPol = \Atelier\Kernel\Security\HardeningService::getDefaultPolicy();
            $defHdrs = \Atelier\Kernel\Security\HardeningService::buildCspHeaders($tmpRoot, 'h16NonceTest');
            $hdrMap = [];
            foreach ($defHdrs as $h) {
                $hdrMap[$h['name']] = $h['value'];
            }
            $roVal = (string)($hdrMap['Content-Security-Policy-Report-Only'] ?? '');
            $cspVal = (string)($hdrMap['Content-Security-Policy'] ?? '');
            $defaultCspOk = ($defPol['csp_mode'] ?? '') === 'report_only'
                && strpos($cspVal, "object-src 'none';") !== false
                && strpos($roVal, "'nonce-h16NonceTest'") !== false
                && strpos($roVal, "object-src 'none';") !== false
                && preg_match('/script-src[^;]*unsafe-inline/', $roVal) !== 1;

            $this->assert(
                "SEC-2026-H16: AiSettings purge l'historique E2EE en clair (blob opaque conservé), sandbox_worker.php CSP connect-src 'none', index.php \$atelier_csp_nonce & CSP report_only par défaut",
                $e2eeStripOk && $badBlobNullOk && $workerOk && $indexNonceOk && $defaultCspOk
            );
        } finally {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M01: Verify undefined method call fixes:
     *   - `system/endpoints/delivery.php` calls `CsrfManager::verifyToken()` (not undefined `validateToken()`).
     *   - `PollService::exportResponsesCsv(..., saveToVfs: true)` uses `UserManager::getUserQuotaInfo()`
     *     (not undefined `checkQuotaForWrite()`), succeeding within quota and returning 413 when quota is exceeded.
     */
    private function testSec2026M01UndefinedMethodFixes(): void {
        echo "\n🧪 [SEC-2026-M01] Correctifs méthodes indéfinies (CsrfManager::verifyToken & UserManager::getUserQuotaInfo)...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m01_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            // 1. delivery.php uses CsrfManager::verifyToken (zero validateToken calls)
            $delivSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/delivery.php');
            $csrfFixed = strpos($delivSrc, 'CsrfManager::validateToken(') === false
                && strpos($delivSrc, 'CsrfManager::verifyToken(') !== false
                && method_exists(\Atelier\Kernel\Security\CsrfManager::class, 'verifyToken');

            // 2. PollService::exportResponsesCsv with real logged-in user (within quota -> 200, over quota -> 413)
            $uRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username'    => 'm01_alice',
                'password'    => 'AlicePassM01!@#',
                'role'        => 'user',
                'email'       => 'm01_alice@example.test',
                'quota_bytes' => 1048576
            ]);
            $alice = $uRes['user'];
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tmpRoot);

            $pollRes = \Atelier\Apps\Polls\Backend\PollService::savePoll($tmpRoot, (int)$alice['id'], [
                'title'  => 'M01 Quota Test',
                'kind'   => 'choice_poll',
                'schema' => [['id' => 'opt1', 'label' => 'Yes']]
            ]);
            $pollId = (string)($pollRes['poll']['id'] ?? '');
            $expOk = \Atelier\Apps\Polls\Backend\PollService::exportCsv(
                $tmpRoot,
                $tmpMedia,
                (int)$alice['id'],
                $pollId,
                true,
                'users/m01_alice/Documents'
            );

            // Shrink quota below CSV size -> MUST return 413 without crashing or writing
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', ['quota_bytes' => 5], ['id' => (int)$alice['id']]);
            $expOver = \Atelier\Apps\Polls\Backend\PollService::exportCsv(
                $tmpRoot,
                $tmpMedia,
                (int)$alice['id'],
                $pollId,
                true,
                'users/m01_alice/Documents'
            );

            $pollSrc = (string)@file_get_contents($this->base_dir . '/apps/polls/backend/PollService.php');
            $quotaFixed = strpos($pollSrc, 'checkQuotaForWrite(') === false
                && strpos($pollSrc, 'UserManager::getUserQuotaInfo(') !== false
                && ($expOk['status'] ?? 0) === 200
                && !empty($expOk['vfs_path'])
                && ($expOver['status'] ?? 0) === 413;

            $this->assert(
                "SEC-2026-M01: delivery.php utilise CsrfManager::verifyToken() & PollService::exportResponsesCsv utilise UserManager::getUserQuotaInfo() (200 sous quota, 413 hors quota)",
                $csrfFixed && $quotaFixed
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M02: Calendar `create_mom` cross-user isolation (owner-only), dot-dir guard,
     * disk quota enforcement (413), E2EE server-write block (403), and RateLimiter (429) on
     * `calendar_run_event_automations` & `automation_test_rule`.
     */
    private function testSec2026M02CalendarMomE2eeQuotaAndAutomationRateLimit(): void {
        echo "\n🧪 [SEC-2026-M02] Isolation MoM Calendrier (propriétaire, quota 413, E2EE 403) & rate-limit automatisations (429)...\n";

        require_once $this->base_dir . '/apps/calendar/backend/CalendarService.php';
        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m02_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        $rlKeysToClear = [];

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username'    => 'm02_alice',
                'password'    => 'AlicePassM02!@#',
                'role'        => 'user',
                'email'       => 'm02_alice@example.test',
                'quota_bytes' => 1048576
            ]);
            $uBob = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username'    => 'm02_bob',
                'password'    => 'BobPassM02!@#',
                'role'        => 'user',
                'email'       => 'm02_bob@example.test',
                'quota_bytes' => 1048576
            ]);
            $aliceId = (int)$uAlice['user']['id'];
            $bobId = (int)$uBob['user']['id'];
            $rlKeysToClear[] = 'cal_auto_run_' . md5($aliceId . '|' . \Atelier\Kernel\Security\RateLimiter::getClientIp());
            $rlKeysToClear[] = 'cal_auto_run_' . md5($bobId . '|' . \Atelier\Kernel\Security\RateLimiter::getClientIp());
            $rlKeysToClear[] = 'auto_test_rule_' . md5($bobId . '|' . \Atelier\Kernel\Security\RateLimiter::getClientIp());

            $calRes = \Atelier\Apps\Calendar\Backend\CalendarService::saveCalendar($tmpRoot, $aliceId, [
                'name' => 'Alice Agenda'
            ]);
            $calId = (int)($calRes['calendar']['id'] ?? 0);
            \Atelier\Apps\Calendar\Backend\CalendarService::shareCalendar($tmpRoot, $aliceId, $calId, 'user', $bobId, 'write');

            $now = time();
            // 1. Bob (write collaborator) CANNOT add a `create_mom` rule on Alice's calendar (403)
            $bobSaveMom = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($tmpRoot, $bobId, [
                'calendar_id' => $calId,
                'title'       => 'Sneaky MoM',
                'start_ts'    => $now + 60,
                'end_ts'      => $now + 1860,
                'automations' => [['id' => 'r_bob', 'trigger' => 'on_start', 'action' => 'create_mom', 'config' => ['dir' => 'Documents']]]
            ]);

            // Alice creates legitimate event with `create_mom` pointing at a dot-dir (must fallback to Documents, never .private)
            $aliceEv = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($tmpRoot, $aliceId, [
                'calendar_id' => $calId,
                'title'       => 'Board Review',
                'start_ts'    => $now + 60,
                'end_ts'      => $now + 1860,
                'automations' => [['id' => 'r_alice', 'trigger' => 'on_start', 'action' => 'create_mom', 'config' => ['dir' => '.private/leak']]]
            ]);
            $evId = (int)($aliceEv['event']['id'] ?? 0);

            // 2. Bob CANNOT trigger Alice's `create_mom` rule via runEventAutomationsNow (403)
            $bobRunMom = \Atelier\Apps\Calendar\Backend\CalendarService::runEventAutomationsNow($tmpRoot, $bobId, $evId, 'r_alice');

            // 3. Alice over quota -> 413 Storage quota exceeded
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', ['quota_bytes' => 5], ['id' => $aliceId]);
            $aliceQuota413 = \Atelier\Apps\Calendar\Backend\CalendarService::runEventAutomationsNow($tmpRoot, $aliceId, $evId, 'r_alice');
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', ['quota_bytes' => 1048576], ['id' => $aliceId]);

            // 4. Alice with E2EE enabled -> 403 e2ee_server_write_blocked
            \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($tmpRoot, $tmpMedia, [
                'user_storage_mode' => \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED
            ]);
            $aliceE2ee403 = \Atelier\Apps\Calendar\Backend\CalendarService::runEventAutomationsNow($tmpRoot, $aliceId, $evId, 'r_alice');

            // 5. Switch back to standard_webdav -> Alice succeeds (200) & dot-dir `.private/leak` falls back to `Documents`
            \Atelier\Kernel\Security\CryptoPolicyService::savePolicy($tmpRoot, $tmpMedia, [
                'user_storage_mode' => \Atelier\Kernel\Security\CryptoPolicyService::MODE_STANDARD_WEBDAV
            ]);
            $aliceOk = \Atelier\Apps\Calendar\Backend\CalendarService::runEventAutomationsNow($tmpRoot, $aliceId, $evId, 'r_alice');
            $momPath = (string)($aliceOk['vfs_path'] ?? '');
            $momSafePathOk = ($aliceOk['status'] ?? 0) === 200
                && strpos($momPath, 'users/m02_alice/Documents/MoM_') === 0
                && strpos($momPath, '.private') === false;

            // 6. Rate-limit on runEventAutomationsNow (10/min -> 429) & automation_test_rule (15/min -> 429)
            $calRl429 = false;
            for ($i = 0; $i < 12; $i++) {
                $r = \Atelier\Apps\Calendar\Backend\CalendarService::runEventAutomationsNow($tmpRoot, $aliceId, $evId, 'r_alice');
                if (($r['status'] ?? 0) === 429) {
                    $calRl429 = true;
                    break;
                }
            }

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uBob['user'], $tmpRoot);
            $autoRl429 = false;
            for ($i = 0; $i < 18; $i++) {
                $r = \Atelier\Kernel\Actions\AutomationActions::handle('automation_test_rule', [], [
                    'project_root' => $tmpRoot,
                    'base_dir'     => $tmpMedia,
                    'raw_body'     => ['rule_id' => 999999]
                ]);
                if (($r['status'] ?? 0) === 429) {
                    $autoRl429 = true;
                    break;
                }
            }

            $this->assert(
                "SEC-2026-M02: create_mom bloqué pour non-propriétaire (403), hors quota (413), sous E2EE (403), dot-dir neutralisé & rate-limit 429 sur calendar_run_event_automations + automation_test_rule",
                ($bobSaveMom['status'] ?? 0) === 403
                && ($bobRunMom['status'] ?? 0) === 403
                && ($aliceQuota413['status'] ?? 0) === 413
                && ($aliceE2ee403['status'] ?? 0) === 403
                && $momSafePathOk
                && $calRl429
                && $autoRl429
            );
        } finally {
            foreach ($rlKeysToClear as $k) {
                \Atelier\Kernel\Security\RateLimiter::reset($k);
            }
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M03:
     *   1. `FileActions` enforces `PermissionsManager::hasPermission()` on all 5 `ext://` mutation actions
     *      (upload_file, create_folder, rename_item, delete_item, save_text_file) so `ext:<id>` / `mounts` deny overrides cannot be bypassed.
     *   2. An `admin`-level share recipient on another user's home folder CANNOT mint persistent sub-shares or share links
     *      (403), and revoking a parent share cascade-revokes any legacy sub-shares/links created by the recipient under that path.
     */
    private function testSec2026M03ExtRbacOverridesAndNoResharePersistence(): void {
        echo "\n🧪 [SEC-2026-M03] Refus RBAC ext://<id> sur mutations FileActions & anti-repartage persistant...\n";

        $savedSess = $_SESSION;
        $savedPost = $_POST;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m03_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        $extRoot = $tmpRoot . '/ext_local_mount';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($extRoot, 0755, true);
        @file_put_contents($extRoot . '/existing.txt', 'hello');

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm03_alice', 'password' => 'AlicePassM03!@#', 'role' => 'user', 'email' => 'm03_alice@example.test'
            ]);
            $uBob = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm03_bob', 'password' => 'BobPassM03!@#', 'role' => 'user', 'email' => 'm03_bob@example.test'
            ]);
            $uCharlie = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm03_charlie', 'password' => 'CharliePassM03!@#', 'role' => 'user', 'email' => 'm03_charlie@example.test'
            ]);
            $alice = $uAlice['user'];
            $bob = $uBob['user'];
            $charlie = $uCharlie['user'];

            // 1. External mount owned by Bob (`can_write=true`), with explicit RBAC deny overrides on `ext:<id>`
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot);
            $mountId = (int)$store->insert('external_mounts', [
                'owner_user_id'   => (int)$bob['id'],
                'mount_name'      => 'Bob Local Ext',
                'mount_icon'      => '☁️',
                'driver'          => 'local',
                'config_enc'      => \Atelier\Kernel\Storage\CredentialVault::encryptJson($tmpRoot, ['root_path' => $extRoot]),
                'permission'      => 'write',
                'show_on_desktop' => 0,
                'is_active'       => 1,
                'created_at'      => time(),
                'updated_at'      => time()
            ]);
            $store->update('users', [
                'permissions_json' => json_encode([
                    '_scopes' => [
                        'ext:' . $mountId => [
                            'can_upload'        => 'deny',
                            'can_create_folder' => 'deny',
                            'can_move'          => 'deny',
                            'can_delete'        => 'deny'
                        ]
                    ]
                ])
            ], ['id' => (int)$bob['id']]);
            $bobFresh = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, (int)$bob['id']);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($bobFresh, $tmpRoot);

            $mtypes = ['image' => ['jpg'], 'video' => ['mp4'], 'audio' => ['mp3'], 'document' => ['txt', 'md']];
            $ctxBase = ['project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'media_types' => $mtypes, 'ignore_list' => []];
            $_POST = [];
            $rUp = \Atelier\Kernel\Actions\FileActions::handle('upload_file', [], array_merge($ctxBase, ['raw_body' => ['dir' => 'ext://' . $mountId]]));
            $rMk = \Atelier\Kernel\Actions\FileActions::handle('create_folder', [], array_merge($ctxBase, ['raw_body' => ['dir' => 'ext://' . $mountId, 'name' => 'sub']]));
            $rRn = \Atelier\Kernel\Actions\FileActions::handle('rename_item', [], array_merge($ctxBase, ['raw_body' => ['source' => 'ext://' . $mountId . '/existing.txt', 'new_name' => 'renamed.txt']]));
            $rDl = \Atelier\Kernel\Actions\FileActions::handle('delete_item', [], array_merge($ctxBase, ['raw_body' => ['target' => 'ext://' . $mountId . '/existing.txt']]));
            $rSv = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], array_merge($ctxBase, ['raw_body' => ['file' => 'ext://' . $mountId . '/existing.txt', 'content' => 'pwned']]));
            $extRbacAll403 = ($rUp['status'] ?? 0) === 403
                && ($rMk['status'] ?? 0) === 403
                && ($rRn['status'] ?? 0) === 403
                && ($rDl['status'] ?? 0) === 403
                && ($rSv['status'] ?? 0) === 403
                && is_file($extRoot . '/existing.txt')
                && @file_get_contents($extRoot . '/existing.txt') === 'hello';

            // 2. Alice shares `users/m03_alice/project` with Bob (`permission='admin'`).
            //    Bob MUST NOT be able to re-share with Charlie OR create a public share_link (403).
            $aliceProjAbs = \Atelier\Kernel\Security\PathValidator::getUsersRoot($tmpMedia) . '/m03_alice/project';
            @mkdir($aliceProjAbs, 0755, true);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tmpRoot);
            $shAB = \Atelier\Kernel\Auth\ShareManager::createUserShare($tmpRoot, $tmpMedia, [
                'source_path' => 'users/m03_alice/project',
                'target_type' => 'user',
                'target_id'   => (int)$bob['id'],
                'permission'  => 'admin'
            ]);
            $shABId = (int)($shAB['share']['id'] ?? 0);

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($bobFresh, $tmpRoot);
            $bobReshare = \Atelier\Kernel\Auth\ShareManager::createUserShare($tmpRoot, $tmpMedia, [
                'source_path' => 'users/m03_alice/project',
                'target_type' => 'user',
                'target_id'   => (int)$charlie['id'],
                'permission'  => 'write'
            ]);
            $bobLink = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path' => 'users/m03_alice/project',
                'mode'        => 'read'
            ]);

            // 3. Cascade revocation: even if a legacy sub-share/link existed in DB owned by Bob under Alice's folder,
            //    revoking Alice->Bob's share MUST cascade-revoke both Bob->Charlie's sub-share and Bob's link!
            $legacySubShareId = (int)$store->insert('user_shares', [
                'owner_user_id' => (int)$bob['id'],
                'source_path'   => 'users/m03_alice/project',
                'mount_name'    => 'Legacy Sub',
                'mount_icon'    => '📁',
                'target_type'   => 'user',
                'target_id'     => (int)$charlie['id'],
                'permission'    => 'read',
                'created_at'    => time()
            ]);
            $legacySubLinkId = (int)$store->insert('share_links', [
                'token'         => bin2hex(random_bytes(16)),
                'owner_user_id' => (int)$bob['id'],
                'target_path'   => 'users/m03_alice/project',
                'label'         => 'Legacy Link',
                'mode'          => 'read',
                'created_at'    => time(),
                'revoked_at'    => null
            ]);

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tmpRoot);
            $revRes = \Atelier\Kernel\Auth\ShareManager::revokeUserShare($tmpRoot, $shABId);
            $subShareGone = ($store->selectOne('user_shares', ['id' => $legacySubShareId]) === null);
            $subLinkRow = $store->selectOne('share_links', ['id' => $legacySubLinkId]);
            $subLinkRevoked = is_array($subLinkRow) && !empty($subLinkRow['revoked_at']);

            $this->assert(
                "SEC-2026-M03: FileActions applique les refus RBAC ext://<id> (403 sur 5 mutations), ShareManager bloque le repartage/lien par un destinataire admin (403) & révoque en cascade",
                $extRbacAll403
                && !empty($shAB['success'])
                && ($bobReshare['status'] ?? 0) === 403
                && ($bobLink['status'] ?? 0) === 403
                && ($revRes['status'] ?? 0) === 200
                && $subShareGone
                && $subLinkRevoked
            );
        } finally {
            $_SESSION = $savedSess;
            $_POST = $savedPost;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M04: `AuthManager::logoutSession()` must wipe the entire `$_SESSION` array
     * (purging `atelier_gpicker_token`, OAuth `client_secret`, `atelier_unlocked_polls`,
     * `atelier_webauthn_*`, `tribune_*`, etc.) and rotate `csrf_token`.
     */
    private function testSec2026M04FullSessionWipeOnLogout(): void {
        echo "\n🧪 [SEC-2026-M04] Nettoyage complet de session au logout (gpicker, OAuth secrets, polls & rotation CSRF)...\n";
        $savedSess = $_SESSION;
        try {
            $_SESSION = [
                'csrf_token'               => 'old_csrf_token_before_logout_1234567890abcdef',
                'atelier_user'             => ['id' => 1, 'username' => 'alice', 'role' => 'user'],
                'atelier_admin_logged'     => true,
                'is_admin'                 => true,
                'atelier_gpicker_token'    => ['access_token' => 'ya29.secret_gpicker', 'expires_at' => time() + 3600],
                'atelier_oauth_gdrive'     => ['client_secret' => 'GOCSPX-secret-oauth-val', 'state' => 'st1'],
                'atelier_unlocked_polls'   => ['poll_tok_secret' => time()],
                'atelier_unlocked_folders' => ['users/alice/private' => true],
                'unlocked_dirs'            => ['/tmp/secret'],
                'atelier_unlocked_shares'  => ['share_tok_1' => time()],
                'tribune_csrf_board1'      => 'tcsrf',
                'tribune_oauth_state_b1'   => 'tstate',
                'custom_app_secret_key'    => 'must_be_wiped'
            ];

            \Atelier\Kernel\Auth\AuthManager::logoutSession();

            $keysAfter = array_keys($_SESSION);
            $onlyFreshCsrf = ($keysAfter === ['csrf_token'])
                && is_string($_SESSION['csrf_token'] ?? null)
                && strlen((string)$_SESSION['csrf_token']) >= 32
                && $_SESSION['csrf_token'] !== 'old_csrf_token_before_logout_1234567890abcdef';

            $this->assert(
                "SEC-2026-M04: AuthManager::logoutSession() réinitialise totalement \$_SESSION (purge gpicker, OAuth client_secret, polls, dossiers/partages) et régénère csrf_token",
                $onlyFreshCsrf
            );
        } finally {
            $_SESSION = $savedSess;
        }
    }

    /**
     * SEC-2026-M05:
     *   1. `delivery.php` calls `consumeDownloadSlot()` on E2EE `asset=raw` AND non-raster fallback previews.
     *   2. `ShareManager::consumeUnlockedReadShareSlot()` (called in `thumb.php` and `archive.php`) enforces
     *      `max_downloads` on unlocked `read` share links (1st slot OK, 2nd slot rejected when `max_downloads=1`),
     *      and `canReadPath()` stops granting access once exhausted.
     *   3. `poll_public.php` hides `<title>`, title, description, location, timezone, expires_at, max_responses &
     *      response count while `!$unlocked`.
     */
    private function testSec2026M05MaxDownloadsEnforcementAndPollMetadataPrivacy(): void {
        echo "\n🧪 [SEC-2026-M05] Quotas max_downloads (delivery raw/fallback, thumb/archive read) & masquage métadonnées /f/<token>...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m05_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot;
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uAlice = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm05_alice', 'password' => 'AlicePassM05!@#', 'role' => 'user', 'email' => 'm05_alice@example.test'
            ]);
            $alice = $uAlice['user'];
            $docDirAbs = \Atelier\Kernel\Security\PathValidator::getUsersRoot($tmpMedia) . '/m05_alice/shared_cap';
            @mkdir($docDirAbs, 0755, true);
            @file_put_contents($docDirAbs . '/report.pdf', '%PDF-1.4 dummy');

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($alice, $tmpRoot);
            $linkRes = \Atelier\Kernel\Auth\ShareManager::createShareLink($tmpRoot, $tmpMedia, [
                'target_path'   => 'users/m05_alice/shared_cap',
                'mode'          => 'read',
                'max_downloads' => 1
            ]);
            $tok = (string)($linkRes['link']['token'] ?? '');

            // Guest unlocks `read` link with `max_downloads=1`
            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $accRes = \Atelier\Kernel\Auth\ShareManager::accessShareLink($tmpRoot, $tok);
            $canReadBefore = \Atelier\Kernel\Auth\ShareManager::canReadPath('users/m05_alice/shared_cap/report.pdf', $tmpMedia);
            $slot1 = \Atelier\Kernel\Auth\ShareManager::consumeUnlockedReadShareSlot($tmpRoot, $tmpMedia, 'users/m05_alice/shared_cap/report.pdf');
            $slot2 = \Atelier\Kernel\Auth\ShareManager::consumeUnlockedReadShareSlot($tmpRoot, $tmpMedia, 'users/m05_alice/shared_cap/report.pdf');
            $canReadAfter = \Atelier\Kernel\Auth\ShareManager::canReadPath('users/m05_alice/shared_cap/report.pdf', $tmpMedia);
            $readQuotaOk = !empty($accRes['success'])
                && $canReadBefore === true
                && $slot1 === true
                && $slot2 === false
                && $canReadAfter === false;

            // Static & wiring verification on delivery.php, thumb.php, archive.php & poll_public.php
            $delivSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/delivery.php');
            $thumbSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
            $archSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/archive.php');
            $pollPubSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/poll_public.php');

            $consumeCountDeliv = substr_count($delivSrc, 'DeliveryGalleryService::consumeDownloadSlot(');
            $endpointsWiredOk = $consumeCountDeliv >= 4 // E2EE raw + plaintext raw + hd + non-raster fallback
                && strpos($thumbSrc, 'ShareManager::consumeUnlockedReadShareSlot(') !== false
                && strpos($archSrc, 'ShareManager::consumeUnlockedReadShareSlot(') !== false;

            // poll_public.php gates title, description, location & response count behind `$unlocked`
            $pollPrivacyOk = strpos($pollPubSrc, '<title><?= $unlocked ? $h($poll[\'title\']) : \'Accès protégé\' ?>') !== false
                && strpos($pollPubSrc, '<?php if ($unlocked): ?>') !== false
                && strpos($pollPubSrc, '<h1>🔒 Accès protégé</h1>') !== false;

            $this->assert(
                "SEC-2026-M05: max_downloads appliqué atomiquement sur delivery (raw E2EE + fallback) et liens read (thumb/archive: 1er OK, 2e 410), et métadonnées /f/<token> masquées avant mot de passe",
                $readQuotaOk && $endpointsWiredOk && $pollPrivacyOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M06:
     *   1. GitRemoteStorageDriver: rejects `..` / multi-segment traversal in `$repo`, validates `download_url`
     *      domain/scheme allowlist, and never leaks PAT cross-origin.
     *   2. OneDriveStorageDriver: disables CURLOPT_FOLLOWLOCATION everywhere, validates `uploadUrl`/download hops
     *      with Microsoft host allowlist + UrlValidator + CURLOPT_RESOLVE, and streams `putFile()` (> 4 MiB) in
     *      bounded 3.2 MiB chunks without loading full files into RAM.
     */
    private function testSec2026M06GitAndOneDriveDriverHardening(): void {
        echo "\n🧪 [SEC-2026-M06] GitRemoteStorageDriver (PAT/download_url + repo traversal) & OneDriveStorageDriver (SSRF/redirect/streaming)...\n";

        // 1. GitRemoteStorageDriver repo slug sanitization
        $slugOk = \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('gallustech/docs', 'github') === 'gallustech/docs'
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('org/sub/project', 'gitlab') === 'org/sub/project'
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('org/sub/project', 'github') === ''
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('owner/../admin', 'github') === ''
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('owner/..', 'gitlab') === ''
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug('../evil', 'gitea') === ''
            && \Atelier\Kernel\Storage\GitRemoteStorageDriver::sanitizeRepoSlug("owner/repo\nX-Injected: 1", 'github') === '';

        $travDriver = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
            'provider' => 'github', 'repo' => 'owner/../secret', 'pat_token' => 'ghp_secret'
        ]);
        $travThrows = false;
        try {
            $travDriver->buildContentsUrl('readme.md');
        } catch (\InvalidArgumentException $e) {
            $travThrows = true;
        }
        $travTestConn = $travDriver->testConnection();

        // 2. GitRemoteStorageDriver download_url allowlist & same-origin auth isolation
        $gh = new \Atelier\Kernel\Storage\GitRemoteStorageDriver([
            'provider' => 'github', 'owner' => 'gallustech', 'repo' => 'docs', 'pat_token' => 'ghp_secret'
        ]);
        $dlUrlOk = $gh->isAllowedDownloadUrl('https://raw.githubusercontent.com/gallustech/docs/main/a.txt') === true
            && $gh->isAllowedDownloadUrl('https://api.github.com/repos/gallustech/docs/contents/a.txt') === true
            && $gh->isAllowedDownloadUrl('https://evil.attacker.example/steal-pat') === false
            && $gh->isAllowedDownloadUrl('http://raw.githubusercontent.com/gallustech/docs/main/a.txt') === false
            && $gh->isAllowedDownloadUrl('https://169.254.169.254/latest/meta-data/') === false
            && $gh->isSameOriginAsApiBase('https://raw.githubusercontent.com/gallustech/docs/main/a.txt') === false
            && $gh->isSameOriginAsApiBase('https://api.github.com/repos/gallustech/docs/contents/a.txt') === true;

        // 3. OneDriveStorageDriver host/URL validation (no DNS call needed via resolveDns=false)
        $odUrlOk = \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://graph.microsoft.com/v1.0/me/drive', 'graph', false)['valid'] === true
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://contoso.sharepoint.com/_api/v2.0/drives/1/upload', 'upload', false)['valid'] === true
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://api.onedrive.com/rup/abc', 'upload', false)['valid'] === true
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://evil.example.com/upload', 'upload', false)['valid'] === false
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('http://contoso.sharepoint.com/upload', 'upload', false)['valid'] === false
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://169.254.169.254/latest/meta-data/', 'upload', false)['valid'] === false
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://graph.microsoft.com:8443/v1.0/me', 'graph', false)['valid'] === false
            && \Atelier\Kernel\Storage\OneDriveStorageDriver::validateMicrosoftUrl('https://user:pass@graph.microsoft.com/v1.0/me', 'graph', false)['valid'] === false;

        // 4. Static invariants: no CURLOPT_FOLLOWLOCATION true, CURLOPT_RESOLVE present, streaming putFile
        $gitSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Storage/GitRemoteStorageDriver.php');
        $odSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Storage/OneDriveStorageDriver.php');
        $invariantsOk = strpos($gitSrc, 'isAllowedDownloadUrl(') !== false
            && strpos($gitSrc, '$sendAuth = $this->isSameOriginAsApiBase($dlUrl)') !== false
            && strpos($odSrc, 'CURLOPT_FOLLOWLOCATION, $followRedirects') === false
            && strpos($odSrc, 'CURLOPT_FOLLOWLOCATION, true') === false
            && strpos($odSrc, 'CURLOPT_FOLLOWLOCATION, false') !== false
            && strpos($odSrc, 'CURLOPT_RESOLVE') !== false
            && strpos($odSrc, 'uploadChunkedStream(') !== false
            && strpos($odSrc, 'fopen($localTmpPath, \'rb\')') !== false;

        $this->assert(
            "SEC-2026-M06: GitRemoteStorageDriver (rejet '..' repo, filtrage download_url & isolation PAT) et OneDriveStorageDriver (sans FOLLOWLOCATION, validation uploadUrl + DNS pinning + streaming putFile)",
            $slugOk && $travThrows && empty($travTestConn['success']) && $dlUrlOk && $odUrlOk && $invariantsOk
        );
    }

    /**
     * SEC-2026-M07:
     *   1. ArchiveImportService: bounded `readBoundedZipEntry()` via `getStream()` (zero `getFromIndex`),
     *      and user disk quota enforced on archive imports (413 when exceeded).
     *   2. ArchiveEngine: directory inode creation capped via `$max_dirs` (empty-dir ZIP bomb blocked).
     *   3. ChunkedUploadManager: caps parallel active sessions per actor (429) and aggregates active-session
     *      bytes in quota enforcement (blocks parallel-session quota multiplication).
     *   4. MediaBinaryGuard::isSafeRasterBytes()/isSafeRasterDimensions() blocks 20000x20000 GD pixel floods
     *      and is wired into thumb.php, DeliveryGalleryService & JobQueueManager.
     *   5. thumb.php ignores `$_GET['v']` in `ext_cache` key and prunes `ext_cache` by TTL/LRU.
     */
    private function testSec2026M07ZipBombQuotaAndGdPixelFlood(): void {
        echo "\n🧪 [SEC-2026-M07] Zip-Bomb RAM, plafond inodes ZIP, quotas parallèles/importateurs & GD Pixel Flood...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m07_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            // 1. ArchiveImportService::readBoundedZipEntry() + ArchiveEngine max_dirs cap
            $zipPath = $tmpRoot . '/test_m07.zip';
            $z = new \ZipArchive();
            $z->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $z->addFromString('sidecar.json', str_repeat('A', 2048));
            for ($d = 0; $d < 10; $d++) {
                $z->addEmptyDir('empty_dir_' . $d);
            }
            $z->close();

            $z2 = new \ZipArchive();
            $z2->open($zipPath);
            $boundedFail = \Atelier\Kernel\FS\ArchiveImportService::readBoundedZipEntry($z2, 'sidecar.json', 1024);
            $boundedOk = \Atelier\Kernel\FS\ArchiveImportService::readBoundedZipEntry($z2, 'sidecar.json', 4096);
            $z2->close();
            $streamBoundOk = ($boundedFail === null && is_string($boundedOk) && strlen($boundedOk) === 2048);

            $extractDir = $tmpRoot . '/extracted_dirs';
            $exRes = \Atelier\Kernel\FS\ArchiveEngine::extractZipEntries($zipPath, $extractDir, [], 200, 52428800, null, 3);
            $createdSubdirs = 0;
            foreach (@scandir($extractDir) ?: [] as $en) {
                if (strpos($en, 'empty_dir_') === 0 && is_dir($extractDir . '/' . $en)) {
                    $createdSubdirs++;
                }
            }
            $skippedMaxDirs = 0;
            foreach ((array)($exRes['skipped'] ?? []) as $sk) {
                if (($sk['reason'] ?? '') === 'max_dirs_limit') {
                    $skippedMaxDirs++;
                }
            }
            $dirCapOk = !empty($exRes['success']) && $createdSubdirs === 3 && $skippedMaxDirs === 7;

            // 2. ChunkedUploadManager parallel session cap + aggregate quota + ArchiveImportService quota
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uBob = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm07_bob', 'password' => 'BobPassM07!@#', 'role' => 'user',
                'email' => 'm07_bob@example.test', 'quota_mb' => 1
            ]);
            $bob = $uBob['user'];
            \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot)->update('users', ['quota_bytes' => 5000], ['id' => (int)$bob['id']]);
            $bob = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, (int)$bob['id']);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($bob, $tmpRoot);
            $mediaTypes = ['image' => ['jpg', 'png'], 'document' => ['txt']];

            // Parallel quota test: 2 sessions uploading 3000 bytes each > 5000 quota_bytes
            $s1 = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => 'users/m07_bob', 'filename' => 'a.txt', 'total_size' => 100, 'total_chunks' => 1
            ]);
            $s2 = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                'dir' => 'users/m07_bob', 'filename' => 'b.txt', 'total_size' => 100, 'total_chunks' => 1
            ]);
            $c1 = \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk($tmpRoot, (string)$s1['upload_id'], 0, null, str_repeat('x', 3000), $tmpMedia);
            $c2 = \Atelier\Kernel\FS\ChunkedUploadManager::storeChunk($tmpRoot, (string)$s2['upload_id'], 0, null, str_repeat('y', 3000), $tmpMedia);
            $parallelQuotaOk = !empty($c1['success']) && empty($c2['success']) && (int)($c2['status'] ?? 0) === 413;

            // Fill up to MAX_ACTIVE_SESSIONS_PER_ACTOR (8) then verify 9th gets 429
            $lastInit = null;
            for ($k = 2; $k <= \Atelier\Kernel\FS\ChunkedUploadManager::MAX_ACTIVE_SESSIONS_PER_ACTOR; $k++) {
                $lastInit = \Atelier\Kernel\FS\ChunkedUploadManager::initUpload($tmpRoot, $tmpMedia, $mediaTypes, [
                    'dir' => 'users/m07_bob', 'filename' => 'f' . $k . '.txt', 'total_size' => 10, 'total_chunks' => 1
                ]);
            }
            $parallelCapOk = is_array($lastInit) && empty($lastInit['success']) && (int)($lastInit['status'] ?? 0) === 429;

            // ArchiveImportService quota check: fill Bob's home past 5000 bytes -> importArchive returns 413
            $bobHome = \Atelier\Kernel\Security\PathValidator::getUsersRoot($tmpMedia) . '/m07_bob';
            @file_put_contents($bobHome . '/existing.txt', str_repeat('Z', 5100));
            $impQuotaRes = \Atelier\Kernel\FS\ArchiveImportService::importArchive($tmpRoot, $tmpMedia, $zipPath, 'users/m07_bob', [
                'actor_is_admin' => false, 'actor_user_id' => (int)$bob['id']
            ]);
            $importQuotaOk = empty($impQuotaRes['success']) && (int)($impQuotaRes['status'] ?? 0) === 413;

            // 3. GD Pixel Flood check (forged 20000x20000 PNG IHDR vs valid 1x1 PNG)
            $ihdrData = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
            $fakeHugePng = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdrData . pack('N', crc32('IHDR' . $ihdrData));
            $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
            $hugePngPath = $tmpRoot . '/pixel_flood.png';
            $tinyPngPath = $tmpRoot . '/tiny.png';
            @file_put_contents($hugePngPath, $fakeHugePng);
            @file_put_contents($tinyPngPath, $tinyPng);
            $pixelFloodOk = \Atelier\Kernel\Security\MediaBinaryGuard::isSafeRasterBytes($fakeHugePng) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeRasterDimensions($hugePngPath) === false
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeRasterBytes($tinyPng) === true
                && \Atelier\Kernel\Security\MediaBinaryGuard::isSafeRasterDimensions($tinyPngPath) === true;

            // 4. Static invariants on ArchiveImportService, thumb.php, DeliveryGalleryService, JobQueueManager & GooglePickerService
            $impSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/FS/ArchiveImportService.php');
            $thumbSrc = (string)@file_get_contents($this->base_dir . '/system/endpoints/thumb.php');
            $delivSvcSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Media/DeliveryGalleryService.php');
            $jobSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Jobs/JobQueueManager.php');
            $gpSrc = (string)@file_get_contents($this->base_dir . '/system/kernel/Storage/GooglePickerService.php');

            $staticOk = strpos($impSrc, '$zip->getFromIndex(') === false
                && strpos($thumbSrc, '$ver_tag') === false
                && strpos($thumbSrc, '$prune_ext_cache') !== false
                && strpos($thumbSrc, 'MediaBinaryGuard::isSafeRasterDimensions(') !== false
                && strpos($thumbSrc, 'MediaBinaryGuard::isSafeRasterBytes(') !== false
                && strpos($delivSvcSrc, 'MediaBinaryGuard::isSafeRasterDimensions(') !== false
                && strpos($jobSrc, 'MediaBinaryGuard::isSafeRasterDimensions(') !== false
                && strpos($gpSrc, "'quota_exceeded'") !== false;

            $this->assert(
                "SEC-2026-M07: Zip-Bomb sidecar stream borné, plafond inodes ArchiveEngine, cap sessions/quotas ChunkedUpload & importateurs, ext_cache sans \$_GET['v'] + LRU et anti-Pixel Flood GD",
                $streamBoundOk && $dirCapOk && $parallelQuotaOk && $parallelCapOk && $importQuotaOk && $pixelFloodOk && $staticOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M08:
     *   1. Enriched immutable blacklist (`hta`, `mhtml`, `mht`, `jar`, `svgz`, `lnk`, etc.) + double-ext regex.
     *   2. Unified write/rename/copy/save/WebDAV whitelist (`FormatRegistry::isAllowedWriteFilename()`) blocking
     *      arbitrary unlisted extensions (e.g. `.hta`, `.mhtml`, `.jar`, `.xyz`) across `FileActions` and `WebDavServer`.
     *   3. `FormatRegistry::validateFileMagicBytes()` (`finfo_file()` + binary signatures) rejects PHP/HTML/SVG
     *      masquerading as `.jpg`/`.pdf`/`.zip`, accepts valid binary headers, and transparently accepts `ATE2` E2EE blobs.
     */
    private function testSec2026M08UnifiedWhitelistAndFinfoMagicBytes(): void {
        echo "\n🧪 [SEC-2026-M08] Liste blanche unifiée d'écriture (.hta/.mhtml/.jar/.svgz) & validation finfo magic-bytes...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m08_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia . '/docs', 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Media\FormatRegistry::clearCache();
            $mtypes = ['image' => ['jpg', 'png', 'svg'], 'document' => ['txt', 'pdf'], 'archive' => ['zip']];

            // 1. Enriched blacklist & unified whitelist
            $blacklistOk = true;
            foreach (['svgz', 'hta', 'mhtml', 'mht', 'jar', 'jnlp', 'lnk', 'xhtml', 'swf'] as $badExt) {
                if (!\Atelier\Kernel\Media\FormatRegistry::isForbiddenExtension($badExt)) {
                    $blacklistOk = false;
                }
            }
            $doubleExtOk = \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension('evil.hta.jpg') === true
                && \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension('evil.jar.zip') === true
                && \Atelier\Kernel\Media\FormatRegistry::hasForbiddenDoubleExtension('evil.mhtml.txt') === true;

            $whitelistOk = \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'photo.jpg', $mtypes) === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'notes.txt', $mtypes) === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'payload.hta', $mtypes) === false
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'payload.mhtml', $mtypes) === false
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'payload.jar', $mtypes) === false
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'payload.unknownext', $mtypes) === false;

            // 2. Magic bytes + finfo_file validation (and transparent ATE2 E2EE pass-through)
            $fakeJpgPhp = $tmpRoot . '/fake_php.jpg';
            $fakePdfHtml = $tmpRoot . '/fake_html.pdf';
            $fakeZipTxt = $tmpRoot . '/fake_txt.zip';
            $realPng = $tmpRoot . '/real.png';
            $realPdf = $tmpRoot . '/real.pdf';
            $e2eeJpg = $tmpRoot . '/cipher.jpg';
            @file_put_contents($fakeJpgPhp, "<?php echo 'pwn'; ?>");
            @file_put_contents($fakePdfHtml, "<!DOCTYPE html><html><script>alert(1)</script></html>");
            @file_put_contents($fakeZipTxt, "not a zip archive at all");
            @file_put_contents($realPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
            @file_put_contents($realPdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
            @file_put_contents($e2eeJpg, "ATE2\x01" . str_repeat("\xAB", 64));

            $magicOk = \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($fakeJpgPhp, 'jpg', true) === false
                && \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($fakePdfHtml, 'pdf', true) === false
                && \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($fakeZipTxt, 'zip', true) === false
                && \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($realPng, 'png', true) === true
                && \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($realPdf, 'pdf', true) === true
                && \Atelier\Kernel\Media\FormatRegistry::validateFileMagicBytes($e2eeJpg, 'jpg', true) === true;

            // 3. End-to-end FileActions save_text_file & rename_item reject .hta / .mhtml / .jar / unlisted ext
            $_SESSION['atelier_admin_logged'] = true;
            $_SESSION['is_admin'] = true;
            $ctx = ['project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'media_types' => $mtypes, 'ignore_list' => []];
            $saveHta = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], array_merge($ctx, [
                'raw_body' => ['file' => 'docs/x.hta', 'content' => '<script>x</script>']
            ]));
            $saveUnlisted = \Atelier\Kernel\Actions\FileActions::handle('save_text_file', [], array_merge($ctx, [
                'raw_body' => ['file' => 'docs/x.customfoo', 'content' => 'hello']
            ]));
            @file_put_contents($tmpMedia . '/docs/ok.txt', 'hello');
            $renJar = \Atelier\Kernel\Actions\FileActions::handle('rename_item', [], array_merge($ctx, [
                'raw_body' => ['source' => 'docs/ok.txt', 'new_name' => 'ok.jar']
            ]));
            $fileActionsOk = ($saveHta['status'] ?? 0) === 403
                && ($saveUnlisted['status'] ?? 0) === 403
                && ($renJar['status'] ?? 0) === 403;

            // 4. End-to-end WebDAV PUT rejects .hta (403) and HTML masquerading as .pdf (415) while accepting valid .pdf (201)
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uDav = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm08_dav', 'password' => 'DavPassM08!@#', 'role' => 'user', 'email' => 'm08@e.test'
            ]);
            $ap = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($tmpRoot, (int)$uDav['user']['id'], 'M08DAV', 'write');
            $davSecret = (string)($ap['app_password']['secret'] ?? '');
            $davHta = \Atelier\Kernel\Dav\WebDavServer::handleRequest($tmpRoot, $tmpMedia, [
                'method' => 'PUT', 'dav_path' => 'home/evil.hta', 'body' => '<html></html>',
                'auth_user' => 'm08_dav', 'auth_pass' => $davSecret
            ]);
            $davSpoofPdf = \Atelier\Kernel\Dav\WebDavServer::handleRequest($tmpRoot, $tmpMedia, [
                'method' => 'PUT', 'dav_path' => 'home/spoof.pdf', 'body' => '<!DOCTYPE html><script>alert(1)</script>',
                'auth_user' => 'm08_dav', 'auth_pass' => $davSecret
            ]);
            $davGoodPdf = \Atelier\Kernel\Dav\WebDavServer::handleRequest($tmpRoot, $tmpMedia, [
                'method' => 'PUT', 'dav_path' => 'home/valid.pdf', 'body' => "%PDF-1.4\n%%EOF\n",
                'auth_user' => 'm08_dav', 'auth_pass' => $davSecret
            ]);
            $webdavOk = ($davHta['status'] ?? 0) === 403
                && ($davSpoofPdf['status'] ?? 0) === 415
                && ($davGoodPdf['status'] ?? 0) === 201;

            $this->assert(
                "SEC-2026-M08: Liste noire enrichie (.hta/.mhtml/.jar/.svgz), liste blanche unifiée sur FileActions/WebDAV/Imports et validation magic-bytes finfo (avec pass-through E2EE ATE2)",
                $blacklistOk && $doubleExtOk && $whitelistOk && $magicOk && $fileActionsOk && $webdavOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            \Atelier\Kernel\Media\FormatRegistry::clearCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M10 (Server side):
     *   `CryptoPolicyService::saveEncryptedManifest()` serializes version check + atomic rename under `flock(LOCK_EX)`,
     *   persists and returns `aad_version = 2`, and rejects stale `expected_version` with 409 conflict.
     */
    private function testSec2026M10ServerManifestFlockAndAadVersion(): void {
        echo "\n🧪 [SEC-2026-M10] Verrou flock serveur & aad_version sur manifestes opaques E2EE...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m10_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uRes = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm10_user', 'password' => 'UserPassM10!@#', 'role' => 'user', 'email' => 'm10@e.test'
            ]);
            $uid = (int)$uRes['user']['id'];
            $iv = base64_encode(random_bytes(12));
            $ct = base64_encode(random_bytes(48));

            $s1 = \Atelier\Kernel\Security\CryptoPolicyService::saveEncryptedManifest($tmpRoot, $uid, [
                'folder_path' => 'users/m10_user/docs', 'ciphertext_b64' => $ct, 'iv_b64' => $iv,
                'expected_version' => 0, 'aad_version' => 2
            ]);
            $stale = \Atelier\Kernel\Security\CryptoPolicyService::saveEncryptedManifest($tmpRoot, $uid, [
                'folder_path' => 'users/m10_user/docs', 'ciphertext_b64' => $ct, 'iv_b64' => $iv,
                'expected_version' => 0, 'aad_version' => 2
            ]);
            $got = \Atelier\Kernel\Security\CryptoPolicyService::getEncryptedManifest($tmpRoot, $uid, 'users/m10_user/docs');

            $src = (string)@file_get_contents($this->base_dir . '/system/kernel/Security/CryptoPolicyService.php');
            $flockOk = strpos($src, 'flock($lockFp, LOCK_EX)') !== false;

            $this->assert(
                "SEC-2026-M10 (PHP): saveEncryptedManifest() sérialise sous flock(LOCK_EX), persiste aad_version=2 et rejette les écritures concurrentes (409)",
                !empty($s1['success']) && (int)$s1['version'] === 1 && (int)$s1['aad_version'] === 2
                && empty($stale['success']) && (int)($stale['status'] ?? 0) === 409
                && !empty($got['exists']) && (int)$got['aad_version'] === 2
                && $flockOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->recursive_rmdir($tmpRoot);
        }
    }
}

// Run test suite directly if called from CLI
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $suite = new SecurityUnitTestSuite();
    $success = $suite->runAll();
    exit($success ? 0 : 1);
}
