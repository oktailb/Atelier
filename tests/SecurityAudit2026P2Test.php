<?php
/**
 * Atelier by GallusTech - Security Audit 2026 Part 2 Regression Tests (SEC-2026-M11..M16 & L01..L06)
 * Automatically invoked by `tests/SecurityUnitTest.php` and directly runnable via CLI.
 */

if (!defined('ATELIER_RUNNING_TESTS_VIA_API') && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    define('ATELIER_RUNNING_TESTS_VIA_API', true);
    $_SESSION = [];
    require_once __DIR__ . '/SecurityUnitTest.php';
}

class SecurityAudit2026P2Suite {

    /** @var callable */
    private $assertFn;
    /** @var string */
    private $baseDir;
    /** @var callable */
    private $rmdirFn;

    public function __construct(callable $assertFn, string $baseDir, callable $rmdirFn) {
        $this->assertFn = $assertFn;
        $this->baseDir = $baseDir;
        $this->rmdirFn = $rmdirFn;
    }

    private function assert(string $desc, bool $cond): void {
        ($this->assertFn)($desc, $cond);
    }

    private function rrmdir(string $dir): void {
        ($this->rmdirFn)($dir);
    }

    public function runAll(): void {
        $this->testSec2026M11WebAuthnCborCoseAndLoginP384();
    }

    /**
     * SEC-2026-M11:
     *   1. CBOR parser rejects uint64 MSB-set negative DoS, deep nesting > 16, duplicate map keys, and oversized containers.
     *   2. COSE EC2 key conversion rejects missing/mismatched (alg, crv) and wrong coordinate lengths.
     *   3. `finishRegistration()` and `finishAuthentication()` reject `crossOrigin === true`.
     *   4. `finishAuthentication()` enforces `webauthn_enforce_p384` at login time (legacy P-256 passkey blocked with 403 once enabled).
     */
    public function testSec2026M11WebAuthnCborCoseAndLoginP384(): void {
        echo "\n🧪 [SEC-2026-M11] WebAuthnService (CBOR uint64/depth/dup keys, COSE alg/crv/len, crossOrigin & P-384 au login)...\n";

        // 1. CBOR DoS & duplicate-key rejection
        $cborThrows = static function (string $bin): bool {
            try {
                $off = 0;
                \Atelier\Kernel\Auth\WebAuthnService::cborDecode($bin, $off);
                return false;
            } catch (\RuntimeException $e) {
                return true;
            }
        };
        $negUint64 = "\x5b\xff\xff\xff\xff\xff\xff\xff\xff" . "AAAA";
        $deepNested = str_repeat("\x81", 20) . "\x00";
        $dupKeys = "\xa2\x01\x0a\x01\x14";
        $hugeArr = "\x99\x01\xf4";
        $cborOk = $cborThrows($negUint64) && $cborThrows($deepNested) && $cborThrows($dupKeys) && $cborThrows($hugeArr);

        // 2. COSE EC2 strict (alg, crv) + exact coordinate length
        $ec384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $det384 = openssl_pkey_get_details($ec384);
        $x384 = str_pad((string)$det384['ec']['x'], 48, "\x00", STR_PAD_LEFT);
        $y384 = str_pad((string)$det384['ec']['y'], 48, "\x00", STR_PAD_LEFT);

        $coseThrows = static function (array $map): bool {
            try {
                \Atelier\Kernel\Auth\WebAuthnService::coseEc2ToPem($map, false);
                return false;
            } catch (\RuntimeException $e) {
                return true;
            }
        };
        $coseValid = \Atelier\Kernel\Auth\WebAuthnService::coseEc2ToPem([1 => 2, 3 => -35, -1 => 2, -2 => $x384, -3 => $y384], true);
        $coseOk = !empty($coseValid['pem']) && $coseValid['curve'] === 'P-384'
            && $coseThrows([1 => 2, -1 => 2, -2 => $x384, -3 => $y384])
            && $coseThrows([1 => 2, 3 => -7, -1 => 2, -2 => $x384, -3 => $y384])
            && $coseThrows([1 => 2, 3 => -35, -1 => 2, -2 => substr($x384, 0, 32), -3 => $y384])
            && $coseThrows([1 => 2, 3 => -35, -1 => 2, -2 => $x384 . "\x00", -3 => $y384]);

        // 3. crossOrigin === true rejected & webauthn_enforce_p384 enforced at login on pre-enrolled P-256 passkey
        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m11_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uSup = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm11_sup', 'password' => 'SuperPassM11!@#', 'role' => 'superadmin', 'email' => 'sup11@e.test'
            ]);
            $uUsr = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm11_usr', 'password' => 'UserPassM11!@#', 'role' => 'user', 'email' => 'usr11@e.test'
            ]);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSup['user'], $tmpRoot);
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_enforce_p384' => false]);

            $ec256 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $det256 = openssl_pkey_get_details($ec256);
            $x256 = str_pad((string)$det256['ec']['x'], 32, "\x00", STR_PAD_LEFT);
            $y256 = str_pad((string)$det256['ec']['y'], 32, "\x00", STR_PAD_LEFT);
            $cborInt = static function (int $n): string {
                if ($n >= 0) return $n < 24 ? chr($n) : chr(24) . chr($n);
                $v = -1 - $n;
                return $v < 24 ? chr(0x20 | $v) : chr(0x38) . chr($v);
            };
            $cborBytes = static function (string $b, int $major = 2): string {
                $len = strlen($b);
                $m = ($major << 5);
                if ($len < 24) return chr($m | $len) . $b;
                if ($len < 256) return chr($m | 24) . chr($len) . $b;
                return chr($m | 25) . pack('n', $len) . $b;
            };
            $credIdBin = random_bytes(16);
            $credIdB64 = \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($credIdBin);
            $cose256 = chr(0xa5) . $cborInt(1) . $cborInt(2) . $cborInt(3) . $cborInt(-7) . $cborInt(-1) . $cborInt(1) . $cborInt(-2) . $cborBytes($x256, 2) . $cborInt(-3) . $cborBytes($y256, 2);
            $ad256 = hash('sha256', 'm11.test', true) . chr(0x45) . pack('N', 1) . str_repeat("\x00", 16) . pack('n', strlen($credIdBin)) . $credIdBin . $cose256;
            $att256 = chr(0xa3) . $cborBytes('fmt', 3) . $cborBytes('none', 3) . $cborBytes('attStmt', 3) . chr(0xa0) . $cborBytes('authData', 3) . $cborBytes($ad256, 2);

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uUsr['user'], $tmpRoot);
            $begCross = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($tmpRoot, 'm11.test', 'https://m11.test');
            $cdCross = json_encode(['type' => 'webauthn.create', 'challenge' => $begCross['options']['challenge'], 'origin' => 'https://m11.test', 'crossOrigin' => true]);
            $regCrossRej = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($tmpRoot, [
                'label' => 'CrossReg', 'clientDataJSON' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdCross),
                'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($att256)
            ]);

            $begOk = \Atelier\Kernel\Auth\WebAuthnService::beginRegistration($tmpRoot, 'm11.test', 'https://m11.test');
            $cdOk = json_encode(['type' => 'webauthn.create', 'challenge' => $begOk['options']['challenge'], 'origin' => 'https://m11.test', 'crossOrigin' => false]);
            $reg256Ok = \Atelier\Kernel\Auth\WebAuthnService::finishRegistration($tmpRoot, [
                'label' => 'LegacyP256', 'clientDataJSON' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdOk),
                'attestationObject' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($att256)
            ]);

            \Atelier\Kernel\Auth\AuthManager::logoutSession();
            $ab1 = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($tmpRoot, 'm11_usr', 'm11.test', 'https://m11.test');
            $cdGetCross = json_encode(['type' => 'webauthn.get', 'challenge' => $ab1['options']['challenge'], 'origin' => 'https://m11.test', 'crossOrigin' => true]);
            $adGet1 = hash('sha256', 'm11.test', true) . chr(0x05) . pack('N', 2);
            $sig1 = '';
            openssl_sign($adGet1 . hash('sha256', $cdGetCross, true), $sig1, $ec256, OPENSSL_ALGO_SHA256);
            $authCrossRej = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($tmpRoot, [
                'credentialId' => $credIdB64, 'clientDataJSON' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdGetCross),
                'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adGet1), 'signature' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sig1)
            ]);

            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSup['user'], $tmpRoot);
            \Atelier\Kernel\Security\HardeningService::savePolicy($tmpRoot, ['webauthn_enforce_p384' => true]);
            \Atelier\Kernel\Auth\AuthManager::logoutSession();

            $ab2 = \Atelier\Kernel\Auth\WebAuthnService::beginAuthentication($tmpRoot, 'm11_usr', 'm11.test', 'https://m11.test');
            $cdGet2 = json_encode(['type' => 'webauthn.get', 'challenge' => $ab2['options']['challenge'], 'origin' => 'https://m11.test']);
            $adGet2 = hash('sha256', 'm11.test', true) . chr(0x05) . pack('N', 3);
            $sig2 = '';
            openssl_sign($adGet2 . hash('sha256', $cdGet2, true), $sig2, $ec256, OPENSSL_ALGO_SHA256);
            $authP256Blocked = \Atelier\Kernel\Auth\WebAuthnService::finishAuthentication($tmpRoot, [
                'credentialId' => $credIdB64, 'clientDataJSON' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($cdGet2),
                'authenticatorData' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($adGet2), 'signature' => \Atelier\Kernel\Auth\WebAuthnService::b64uEncode($sig2)
            ]);

            $flowOk = empty($regCrossRej['success']) && (int)($regCrossRej['status'] ?? 0) === 400
                && !empty($reg256Ok['success'])
                && empty($authCrossRej['success']) && (int)($authCrossRej['status'] ?? 0) === 400
                && empty($authP256Blocked['success']) && (int)($authP256Blocked['status'] ?? 0) === 403;

            $this->assert(
                "SEC-2026-M11: CBOR (rejet uint64 négatif/profondeur/doublons), COSE strict (alg/crv/longueur), rejet crossOrigin=true et blocage P-256 au login sous webauthn_enforce_p384",
                $cborOk && $coseOk && $flowOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }
}

if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $parent = new SecurityUnitTestSuite();
    $refAssert = new ReflectionMethod($parent, 'assert');
    $refRmdir = new ReflectionMethod($parent, 'recursive_rmdir');
    $p2 = new SecurityAudit2026P2Suite(
        static function (string $d, bool $c) use ($refAssert, $parent): void { $refAssert->invoke($parent, $d, $c); },
        dirname(__DIR__),
        static function (string $dir) use ($refRmdir, $parent): void { $refRmdir->invoke($parent, $dir); }
    );
    $p2->runAll();
    $counts = $parent->getCounts();
    echo "\nP2/P3 Suite: passed={$counts['passed']} failed={$counts['failed']}\n";
    exit($counts['failed'] === 0 ? 0 : 1);
}
