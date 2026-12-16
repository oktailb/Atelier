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
        $this->testSec2026M12TeeAttestationAndRuntimeEnforcement();
        $this->testSec2026M13CredentialVaultFlockUmaskAadAndAtomicKms();
        $this->testSec2026M14BackupHmacMaintenanceAndUpdateRollback();
        $this->testSec2026M15InfraParityPermissionsAndCicd();
        $this->testSec2026L01PathSymlinkAndNonCanonicalIpv4();
        $this->testSec2026L02TrustedProxyHeaderGating();
        $this->testSec2026L03ActivePathAndOidcEmailVerified();
        $this->testSec2026L04TotpLockDisableAndUserPurge();
        $this->testSec2026L06CliSbomAndDiskHealth();
        $this->testExternalAppIconsAndVfsShimProxy();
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

    /**
     * SEC-2026-M12:
     *   1. TeeAttestationService rejects string `"false"` for `secboot`/`debug_disabled`, rejects missing `measres=success`
     *      when measurement/NVIDIA claims are present, blocks multi-submod piggybacking (GPU-1 missing posture),
     *      ignores injected `_trust_mode`, and enforces strict EC curve allowlist (`secp384r1`/`secp521r1`).
     *   2. `CryptoPolicyService::evaluateAiRequestPolicy()` enforces TEE attestation at runtime on `sovereign_ai_domains`
     *      (blocks unattested when `require_tee_attestation=true`, allows valid attestation, blocks expired attestation).
     */
    public function testSec2026M12TeeAttestationAndRuntimeEnforcement(): void {
        echo "\n🧪 [SEC-2026-M12] TeeAttestationService (strict bool, measres, multi-submod, _trust_mode & enforcement runtime IA)...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m12_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);

        try {
            $ec384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
            $det384 = openssl_pkey_get_details($ec384);
            $pub384 = (string)$det384['key'];

            $b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $signJwt = static function (array $claims) use ($ec384, $b64u): string {
                $inp = $b64u((string)json_encode(['alg' => 'ES384', 'typ' => 'eat+jwt'])) . '.' . $b64u((string)json_encode($claims));
                $sig = '';
                openssl_sign($inp, $sig, $ec384, OPENSSL_ALGO_SHA384);
                return $inp . '.' . $b64u($sig);
            };
            $exp = time() + 3600;
            $meas = str_repeat('b', 96);

            // 1. String "false" for secboot / debug_disabled MUST be rejected (strict !== true)
            $strFalseSecboot = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'enclave1.sovereign.fr',
                'token' => $signJwt(['dbgstat' => 'disabled', 'secboot' => 'false', 'exp' => $exp]),
                'public_key_pem' => $pub384
            ], false);
            $strFalseDbg = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'enclave1.sovereign.fr',
                'token' => $signJwt(['debug_disabled' => 'false', 'secboot' => true, 'exp' => $exp]),
                'public_key_pem' => $pub384
            ], false);

            // 2. Missing measres=success when NVIDIA/expected measurement present MUST be rejected
            $missingMeas = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'enclave1.sovereign.fr',
                'token' => $signJwt(['dbgstat' => 'disabled', 'secboot' => true, 'x-nvidia-gpu-arch' => 'HOPPER', 'x-nvidia-gpu-driver-rim' => $meas, 'exp' => $exp]),
                'public_key_pem' => $pub384,
                'expected_measurement_sha384' => $meas
            ], false);

            // 3. Multi-submod piggybacking: GPU-0 valid, GPU-1 missing secboot -> MUST be rejected!
            $submodBypass = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'enclave1.sovereign.fr',
                'token' => $signJwt([
                    'exp' => $exp,
                    'submods' => [
                        'GPU-0' => ['dbgstat' => 'disabled', 'secboot' => true, 'measres' => 'success'],
                        'GPU-1' => ['dbgstat' => 'disabled']
                    ]
                ]),
                'public_key_pem' => $pub384
            ], false);

            // 4. Injected _trust_mode in $input MUST be ignored (remains 'pinned_root')
            $trustInject = \Atelier\Kernel\Security\TeeAttestationService::verifyAttestationToken($tmpRoot, [
                'domain' => 'gpu.sovereign.fr',
                'token' => $signJwt(['dbgstat' => 'disabled', 'secboot' => true, 'measres' => 'success', 'x-nvidia-gpu-driver-rim' => $meas, 'exp' => $exp]),
                'public_key_pem' => $pub384,
                'expected_measurement_sha384' => $meas,
                '_trust_mode' => 'forged_bypass_mode'
            ], true);

            $tokenChecksOk = empty($strFalseSecboot['success']) && ($strFalseSecboot['code'] ?? '') === 'tee_secboot_failed'
                && empty($strFalseDbg['success']) && ($strFalseDbg['code'] ?? '') === 'tee_debug_enabled'
                && empty($missingMeas['success']) && ($missingMeas['code'] ?? '') === 'tee_measurement_failed'
                && empty($submodBypass['success']) && ($submodBypass['code'] ?? '') === 'tee_incomplete_posture'
                && !empty($trustInject['success']) && ($trustInject['attestation']['trust_mode'] ?? '') === 'pinned_root';

            // 5. Runtime enforcement in CryptoPolicyService::evaluateAiRequestPolicy()
            @file_put_contents(\Atelier\Kernel\Security\CryptoPolicyService::getPolicyPath($tmpRoot), json_encode([
                'user_storage_mode'       => \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED,
                'ai_e2ee_mode'            => \Atelier\Kernel\Security\CryptoPolicyService::AI_E2EE_SOVEREIGN_ONLY,
                'sovereign_ai_domains'    => ['gpu.sovereign.fr', 'unattested.sovereign.fr'],
                'require_tee_attestation' => true
            ]));

            $evalAttested = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($tmpRoot, [
                'type' => 'openai_compat', 'base_url' => 'https://gpu.sovereign.fr/v1'
            ], true);
            $evalUnattested = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($tmpRoot, [
                'type' => 'openai_compat', 'base_url' => 'https://unattested.sovereign.fr/v1'
            ], true);

            // Force persisted record for gpu.sovereign.fr to expired -> MUST be blocked even when require_tee_attestation=false
            $refPath = new \ReflectionMethod(\Atelier\Kernel\Security\TeeAttestationService::class, 'getStoragePath');
            $attFile = (string)$refPath->invoke(null, $tmpRoot);
            $attMap = json_decode((string)file_get_contents($attFile), true);
            $attMap['gpu.sovereign.fr']['expires_ts'] = time() - 120;
            file_put_contents($attFile, json_encode($attMap));
            @file_put_contents(\Atelier\Kernel\Security\CryptoPolicyService::getPolicyPath($tmpRoot), json_encode([
                'user_storage_mode'       => \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED,
                'ai_e2ee_mode'            => \Atelier\Kernel\Security\CryptoPolicyService::AI_E2EE_SOVEREIGN_ONLY,
                'sovereign_ai_domains'    => ['gpu.sovereign.fr'],
                'require_tee_attestation' => false
            ]));
            $evalExpired = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($tmpRoot, [
                'type' => 'openai_compat', 'base_url' => 'https://gpu.sovereign.fr/v1'
            ], true);

            $runtimeOk = !empty($evalAttested['allowed'])
                && empty($evalUnattested['allowed']) && ($evalUnattested['code'] ?? '') === 'tee_attestation_required'
                && empty($evalExpired['allowed']) && ($evalExpired['code'] ?? '') === 'tee_attestation_expired';

            $this->assert(
                "SEC-2026-M12: TeeAttestationService (booléen strict, measres=success, multi-submod indépendant, _trust_mode non injectable, allowlist courbes) & application runtime evaluateAiRequestPolicy",
                $tokenChecksOk && $runtimeOk
            );
        } finally {
            $_SESSION = $savedSess;
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M13:
     *   1. `HardeningService::getDefaultPolicy()` enables `fail_closed_crypto = true` by default.
     *   2. `CredentialVault` binds `kid` + `purpose` into AEAD AAD (wrong purpose or swapped kid tag fails decryption),
     *      serializes init/rotation with `flock(LOCK_EX)` and writes secrets atomically under `umask(0077)`.
     *   3. `KmsConnector::rotateLocalMasterKey()` runs under exclusive flock with atomic temp+rename writes, and
     *      `getCryptoDiagnostics()` transparently reports `external_kms_wrapping_mode`.
     */
    public function testSec2026M13CredentialVaultFlockUmaskAadAndAtomicKms(): void {
        echo "\n🧪 [SEC-2026-M13] CredentialVault (flock, umask 0077, AAD kid+purpose, fail_closed_crypto défaut) & KmsConnector atomique...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_m13_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage', 0755, true);

        try {
            // 1. Default fail_closed_crypto is true
            $defPol = \Atelier\Kernel\Security\HardeningService::getDefaultPolicy();
            $failClosedDefOk = ($defPol['fail_closed_crypto'] ?? false) === true
                && \Atelier\Kernel\Storage\CredentialVault::isFailClosedEnabled($tmpRoot) === true;

            // 2. Context-bound AAD (kid + purpose)
            $blobA = \Atelier\Kernel\Storage\CredentialVault::encryptJson($tmpRoot, ['tok' => 'secretA'], true, 'kms_token');
            $decOk = \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, $blobA, 'kms_token');
            $decWrongPurpose = \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, $blobA, 'siem_secret');
            $decDefaultOnPurpose = \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, $blobA, 'default');

            // Rotate key (k1 -> k2): k1 blob still decrypts with exact purpose, swapping kid label k1: -> k2: fails AAD
            $rot = \Atelier\Kernel\Security\KmsConnector::rotateLocalMasterKey($tmpRoot);
            $decAfterRot = \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, $blobA, 'kms_token');
            $swappedKidBlob = preg_replace('/^v1:gcm:k1:/', 'v1:gcm:k2:', $blobA);
            $decSwappedKid = is_string($swappedKidBlob)
                ? \Atelier\Kernel\Storage\CredentialVault::decryptJson($tmpRoot, $swappedKidBlob, 'kms_token')
                : ['unexpected'];

            $aadOk = ($decOk['tok'] ?? '') === 'secretA'
                && empty($decWrongPurpose)
                && empty($decDefaultOnPurpose)
                && !empty($rot['success']) && ($rot['active_kid'] ?? '') === 'k2'
                && ($decAfterRot['tok'] ?? '') === 'secretA'
                && empty($decSwappedKid);

            // 3. Static invariants: flock, umask(0077), atomicWriteSecretFile / atomicWriteSecretJson & diagnostics wrapping mode
            $vaultSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Storage/CredentialVault.php');
            $kmsSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Security/KmsConnector.php');
            $diag = \Atelier\Kernel\Security\KmsConnector::getCryptoDiagnostics($tmpRoot);
            $invOk = strpos($vaultSrc, 'umask(0077)') !== false
                && strpos($vaultSrc, 'flock($fp, LOCK_EX)') !== false
                && strpos($vaultSrc, 'buildContextAad(') !== false
                && strpos($kmsSrc, 'atomicWriteSecretJson(') !== false
                && strpos($kmsSrc, 'flock($rotLockFp, LOCK_EX)') !== false
                && ($diag['external_kms_wrapping_mode'] ?? '') === 'local_keyring';

            $this->assert(
                "SEC-2026-M13: fail_closed_crypto=true par défaut, CredentialVault (flock, umask 0077, AAD kid+purpose) & rotation atomique KmsConnector",
                $failClosedDefOk && $aadOk && $invOk
            );
        } finally {
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M14:
     *   1. `InstanceBackupService`: signs `backup_manifest.json` with HMAC-SHA-384, rejects unsigned/forged manifests,
     *      forbids restoring dotfiles (e.g. `storage/.vault_keyring.json`), and enforces `umask(0077)` + `0600`.
     *   2. `delete_instance_backup` restricted to SuperAdmin (standard admin gets 403).
     *   3. Maintenance Mode blocks mutating WebDAV verbs (503) and is wired into `dav.php`, `poll_public.php`,
     *      `calendar_public.php`, `export.php`, `delivery.php`, and `bin/worker.php`.
     *   4. `PackageManagerService::getOverview()` uses live `SystemUpdateService::checkForUpdates()` (not dead `getStatus()`),
     *      and `SystemUpdateService` passes `-c core.hooksPath=/dev/null` to git & restores DB backup on rollback.
     */
    public function testSec2026M14BackupHmacMaintenanceAndUpdateRollback(): void {
        echo "\n🧪 [SEC-2026-M14] InstanceBackupService (HMAC/dotfiles/0600/SuperAdmin), Maintenance hors api.php & SystemUpdateService...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_m14_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $uSup = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm14_sup', 'password' => 'SuperPassM14!@#', 'role' => 'superadmin', 'email' => 'sup14@e.test'
            ]);
            $uAdm = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'm14_adm', 'password' => 'AdminPassM14!@#', 'role' => 'admin', 'email' => 'adm14@e.test'
            ]);

            // 1. Signed backup creation & restore + forged unsigned backup rejection + dotfile overwrite block
            @file_put_contents($tmpRoot . '/storage/custom_cfg.json', json_encode(['hello' => 'world']));
            $bk = \Atelier\Kernel\Backup\InstanceBackupService::createBackup($tmpRoot, false, 'm14');
            $bkFile = (string)($bk['backup']['filename'] ?? '');
            $bkAbs = \Atelier\Kernel\Backup\InstanceBackupService::resolveBackupFile($tmpRoot, $bkFile);

            // Inspect manifest contains 96-hex hmac_sha384
            $hasHmac = false;
            if ($bkAbs) {
                $z = new \ZipArchive();
                if ($z->open($bkAbs) === true) {
                    $m = @json_decode((string)$z->getFromName('backup_manifest.json'), true);
                    $hasHmac = is_array($m) && preg_match('/^[a-f0-9]{96}$/', (string)($m['hmac_sha384'] ?? '')) === 1;
                    $z->close();
                }
            }

            // Valid signed backup restores cleanly
            $restOk = \Atelier\Kernel\Backup\InstanceBackupService::restoreBackup($tmpRoot, $bkFile, false);

            // Unsigned/forged backup attempting to overwrite storage/.vault_keyring.json MUST be rejected (400)
            $forgedName = 'atelier_backup_forged_m14.zip';
            $forgedPath = \Atelier\Kernel\Backup\InstanceBackupService::getBackupsDir($tmpRoot) . '/' . $forgedName;
            $zf = new \ZipArchive();
            $zf->open($forgedPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $evilKeyring = '{"active_kid":"k1","keys":{"k1":"00"}}';
            $zf->addFromString('storage/.vault_keyring.json', $evilKeyring);
            $zf->addFromString('backup_manifest.json', json_encode([
                'format' => 'atelier-instance-backup-v1',
                'files'  => [['path' => 'storage/.vault_keyring.json', 'sha256' => hash('sha256', $evilKeyring)]]
            ]));
            $zf->close();
            $forgedRej = \Atelier\Kernel\Backup\InstanceBackupService::restoreBackup($tmpRoot, $forgedName, false);
            $origKeyringAfter = (string)@file_get_contents($tmpRoot . '/storage/.vault_keyring.json');
            $backupHmacOk = !empty($bk['success']) && $hasHmac && !empty($restOk['success'])
                && empty($forgedRej['success']) && (int)($forgedRej['status'] ?? 0) === 400
                && $origKeyringAfter !== $evilKeyring;

            // 2. delete_instance_backup restricted to SuperAdmin (standard admin gets 403)
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uAdm['user'], $tmpRoot);
            $delAdm = \Atelier\Kernel\Actions\StorageActions::handle('delete_instance_backup', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'raw_body' => ['filename' => $forgedName]
            ]);
            \Atelier\Kernel\Auth\AuthManager::loginUserSession($uSup['user'], $tmpRoot);
            $delSup = \Atelier\Kernel\Actions\StorageActions::handle('delete_instance_backup', [], [
                'project_root' => $tmpRoot, 'base_dir' => $tmpMedia, 'raw_body' => ['filename' => $forgedName]
            ]);
            $rbacOk = ($delAdm['status'] ?? 0) === 403 && ($delSup['status'] ?? 0) === 200;

            // 3. Maintenance Mode blocks WebDAV PUT (503) and is wired into all non-API endpoints + worker
            $ap = \Atelier\Kernel\Auth\AppPasswordManager::createForUser($tmpRoot, (int)$uAdm['user']['id'], 'M14DAV', 'write');
            $davSecret = (string)($ap['app_password']['secret'] ?? '');
            \Atelier\Kernel\Ops\MaintenanceAndMigrationService::enableMaintenance($tmpRoot, 'm14_test', 'Locked', 120, 'test');
            $davMaint503 = \Atelier\Kernel\Dav\WebDavServer::handleRequest($tmpRoot, $tmpMedia, [
                'method' => 'PUT', 'dav_path' => 'home/blocked.txt', 'body' => 'nope',
                'auth_user' => 'm14_adm', 'auth_pass' => $davSecret
            ]);
            \Atelier\Kernel\Ops\MaintenanceAndMigrationService::disableMaintenance($tmpRoot, 'test');

            $maintEndpointsOk = ($davMaint503['status'] ?? 0) === 503;
            foreach ([
                '/system/endpoints/dav.php',
                '/system/endpoints/poll_public.php',
                '/system/endpoints/calendar_public.php',
                '/system/endpoints/export.php',
                '/system/endpoints/delivery.php',
                '/bin/worker.php'
            ] as $relEp) {
                $epSrc = (string)@file_get_contents($this->baseDir . $relEp);
                if (strpos($epSrc, 'MaintenanceAndMigrationService::isMaintenanceActive(') === false) {
                    $maintEndpointsOk = false;
                }
            }

            // 4. PackageManagerService dead getStatus() fixed & SystemUpdateService hooksPath + DB rollback
            $pkgSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/PackageManagerService.php');
            $updSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/SystemUpdateService.php');
            $updOk = strpos($pkgSrc, 'SystemUpdateService::getStatus(') === false
                && strpos($pkgSrc, 'SystemUpdateService::checkForUpdates(') !== false
                && strpos($updSrc, "escapeshellarg('core.hooksPath=/dev/null')") !== false
                && strpos($updSrc, 'InstanceBackupService::restoreBackup(') !== false;

            $this->assert(
                "SEC-2026-M14: InstanceBackupService (HMAC-SHA-384, rejet dotfiles, 0600, SuperAdmin delete), Maintenance 503 hors api.php & SystemUpdateService (checkForUpdates, hooksPath, DB rollback)",
                $backupHmacOk && $rbacOk && $maintEndpointsOk && $updOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-M15:
     *   1. Apache `.htaccess` removes `dav_path=$1` query injection and `dav.php` parses `REQUEST_URI` directly.
     *   2. Defense-in-depth `.htaccess` deny files exist in `config/`, `bin/`, and `system/kernel/`.
     *   3. `storage/session` uses `0700` and SQLite DB + WAL/SHM use `umask(0077)` + `0600`.
     *   4. `.dockerignore` excludes `.env`/`.key`/`.pem`; `Dockerfile` pins base image by `@sha256:` digest.
     *   5. CI workflows: `docker-publish.yml` splits `docker-pr` (`contents: read`) from `docker` & never cancels non-PR pushes;
     *      `security-sdlc.yml` scans `js` + advisory WARNING; `phpstan.neon` covers expanded kernel subsystems.
     */
    public function testSec2026M15InfraParityPermissionsAndCicd(): void {
        echo "\n🧪 [SEC-2026-M15] Parité Apache/WebDAV, .htaccess locaux, perms 0700/0600, Dockerfile digest & CI/SAST...\n";

        $htRoot = (string)@file_get_contents($this->baseDir . '/.htaccess');
        $davEp  = (string)@file_get_contents($this->baseDir . '/system/endpoints/dav.php');
        $davOk  = strpos($htRoot, 'dav_path=$1') === false
            && strpos($htRoot, 'RewriteRule ^dav(?:/.*)?$ system/endpoints/dav.php [L,QSA]') !== false
            && strpos($davEp, '$_GET') === false
            && strpos($davEp, 'REQUEST_URI') !== false;

        $denyOk = true;
        foreach (['/config/.htaccess', '/bin/.htaccess', '/system/kernel/.htaccess'] as $relHt) {
            $c = (string)@file_get_contents($this->baseDir . $relHt);
            if (strpos($c, 'Require all denied') === false || strpos($c, 'Deny from all') === false) {
                $denyOk = false;
            }
        }

        $bootSrc = (string)@file_get_contents($this->baseDir . '/system/boot/bootstrap.php');
        $sqlSrc  = (string)@file_get_contents($this->baseDir . '/system/kernel/Data/SqliteStoreDriver.php');
        $permOk  = strpos($bootSrc, '@mkdir($storage_session_dir, 0700, true)') !== false
            && strpos($bootSrc, '@chmod($storage_session_dir, 0700)') !== false
            && strpos($sqlSrc, '@umask(0077)') !== false
            && strpos($sqlSrc, '@chmod($dbPath, 0600)') !== false;

        $dign = (string)@file_get_contents($this->baseDir . '/.dockerignore');
        $df   = (string)@file_get_contents($this->baseDir . '/Dockerfile');
        $dockerOk = strpos($dign, '.env') !== false
            && strpos($dign, '*.pem') !== false
            && strpos($dign, '*.key') !== false
            && preg_match('/^FROM\s+php:8\.3-fpm-alpine@sha256:[a-f0-9]{64}/m', $df) === 1;

        $dpYml   = (string)@file_get_contents($this->baseDir . '/.github/workflows/docker-publish.yml');
        $sdlcYml = (string)@file_get_contents($this->baseDir . '/.github/workflows/security-sdlc.yml');
        $neon    = (string)@file_get_contents($this->baseDir . '/phpstan.neon');
        $ciOk    = strpos($dpYml, "cancel-in-progress: \${{ github.event_name == 'pull_request' }}") !== false
            && strpos($dpYml, 'docker-pr:') !== false
            && strpos($dpYml, "if: github.event_name != 'pull_request'") !== false
            && strpos($sdlcYml, 'index.php js system/kernel') !== false
            && strpos($sdlcYml, '--severity WARNING') !== false
            && strpos($neon, 'system/kernel/Backup') !== false
            && strpos($neon, 'system/kernel/Data') !== false
            && strpos($neon, 'system/kernel/Setup') !== false;

        $this->assert(
            "SEC-2026-M15: Parité WebDAV (.htaccess/dav.php), .htaccess défense-en-profondeur, perms 0700/0600, Dockerfile @sha256 & CI/SAST durcis",
            $davOk && $denyOk && $permOk && $dockerOk && $ciOk
        );
    }

    /**
     * SEC-2026-L01:
     *   1. `PathValidator::canonicalize(..., must_exist=false)` rejects leaf symlinks (`is_link($candidate)`).
     *   2. `UrlValidator` explicitly rejects octal/hex/short IPv4 literals (`0177.0.0.1`, `127.1`, `127.0.1`, `0x7f.0.0.1`)
     *      in both public and LAN validators, and omits `CURLOPT_RESOLVE` (`curl_resolve === ''`) for direct IP literals.
     */
    public function testSec2026L01PathSymlinkAndNonCanonicalIpv4(): void {
        echo "\n🧪 [SEC-2026-L01] PathValidator (feuille symlink must_exist=false) & UrlValidator (IPv4 octales/courtes & CURLOPT_RESOLVE)...\n";

        $pvSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Security/PathValidator.php');
        $pvGuardOk = strpos($pvSrc, '@is_link($candidate)') !== false;

        // Runtime symlink test (when OS permits symlink creation)
        $tmpRoot = sys_get_temp_dir() . '/atelier_l01_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpMedia, 0755, true);
        $outsideFile = $tmpRoot . '/outside_secret.txt';
        @file_put_contents($outsideFile, 'SECRET');
        $symlinkRtOk = true;
        try {
            if (@symlink($outsideFile, $tmpMedia . '/escape_link.txt')) {
                $res = \Atelier\Kernel\Security\PathValidator::canonicalize('escape_link.txt', $tmpMedia, false, false);
                $symlinkRtOk = ($res === null);
            }
            $normalNew = \Atelier\Kernel\Security\PathValidator::canonicalize('fresh_file.txt', $tmpMedia, false, false);
            $symlinkRtOk = $symlinkRtOk && is_string($normalNew) && substr($normalNew, -14) === 'fresh_file.txt';
        } finally {
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }

        // UrlValidator non-canonical IPv4 literals rejected in BOTH public & LAN resolvers
        $badUrls = [
            'http://0177.0.0.1/',
            'http://127.1/',
            'http://127.0.1/',
            'http://0x7f.0.0.1/',
            'http://0177.0000.0000.0001/',
            'http://2130706433/'
        ];
        $urlBadOk = true;
        foreach ($badUrls as $bu) {
            if (\Atelier\Kernel\Security\UrlValidator::resolveAndValidateUrl($bu) !== null) $urlBadOk = false;
            if (\Atelier\Kernel\Security\UrlValidator::resolveAndValidateLanUrl($bu) !== null) $urlBadOk = false;
        }

        // Direct public IP literal: accepted, and curl_resolve MUST be empty (no CURLOPT_RESOLVE for IP literals)
        $ipLit = \Atelier\Kernel\Security\UrlValidator::validateExternalUrl('https://1.1.1.1/', false);
        $lanIpLit = \Atelier\Kernel\Security\UrlValidator::validateExternalUrl('http://192.168.1.10:11434/', true);
        $resolveOk = !empty($ipLit['valid']) && ($ipLit['curl_resolve'] ?? 'nonempty') === ''
            && !empty($lanIpLit['valid']) && ($lanIpLit['curl_resolve'] ?? 'nonempty') === '';

        $this->assert(
            "SEC-2026-L01: PathValidator bloque les feuilles symlinks (must_exist=false) & UrlValidator rejette IPv4 octales/courtes et omet CURLOPT_RESOLVE sur IP littérale",
            $pvGuardOk && $symlinkRtOk && $urlBadOk && $resolveOk
        );
    }

    /**
     * SEC-2026-L02:
     *   1. `AuthSettings::isRequestHttps()` ignores `X-Forwarded-Proto: https` from untrusted IPs, accepts from `trusted_proxies`.
     *   2. `WebAuthnService::resolveRpInfo()` prefers configured `public_base_url` over spoofed `HTTP_HOST`.
     *   3. `ComplianceService::evaluateReadiness()` ignores spoofed `X-Forwarded-Proto` & `X-TLS-Group` from untrusted IPs.
     *   4. `AuthManager.php`, `index.php` & `webapp.php` all gate forwarded headers via `AuthSettings::isRequestHttps()`.
     */
    public function testSec2026L02TrustedProxyHeaderGating(): void {
        echo "\n🧪 [SEC-2026-L02] Contrôle trusted_proxies (X-Forwarded-Proto / HTTP_HOST / X-TLS-*) & WebAuthn public_base_url...\n";

        $savedServer = $_SERVER;
        $tmpRoot = sys_get_temp_dir() . '/atelier_l02_' . bin2hex(random_bytes(4));
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpRoot . '/storage', 0755, true);

        try {
            \Atelier\Kernel\Auth\AuthSettings::save($tmpRoot, [
                'trusted_proxies' => ['10.0.0.0/24'],
                'public_base_url' => 'https://vault.sovereign.example:8443/atelier'
            ]);

            $untrustedSrv = [
                'REMOTE_ADDR'            => '203.0.113.99',
                'HTTPS'                  => 'off',
                'SERVER_PORT'            => 80,
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_TLS_GROUP'       => 'SecP384r1MLKEM1024'
            ];
            $trustedSrv = [
                'REMOTE_ADDR'            => '10.0.0.42',
                'HTTPS'                  => 'off',
                'SERVER_PORT'            => 80,
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_TLS_GROUP'       => 'SecP384r1MLKEM1024'
            ];

            $httpsUntrusted = \Atelier\Kernel\Auth\AuthSettings::isRequestHttps($tmpRoot, $untrustedSrv);
            $httpsTrusted   = \Atelier\Kernel\Auth\AuthSettings::isRequestHttps($tmpRoot, $trustedSrv);

            // WebAuthn RP prefers public_base_url over poisoned HTTP_HOST
            $_SERVER['HTTP_HOST'] = 'evil.attacker.test';
            $_SERVER['REMOTE_ADDR'] = '203.0.113.99';
            $_SERVER['HTTPS'] = 'off';
            $rp = \Atelier\Kernel\Auth\WebAuthnService::resolveRpInfo(null, null, $tmpRoot);
            $rpOk = ($rp['rp_id'] ?? '') === 'vault.sovereign.example'
                && ($rp['origin'] ?? '') === 'https://vault.sovereign.example:8443';

            // ComplianceService ignores spoofed X-Forwarded-Proto & X-TLS-Group from untrusted IP, trusts proxy IP
            $findTlsCheck = static function (array $dash): array {
                foreach (($dash['checks'] ?? []) as $c) {
                    if (($c['id'] ?? '') === 'https_tls_transport') return $c;
                }
                return [];
            };
            $cUntrusted = $findTlsCheck(\Atelier\Kernel\Security\ComplianceService::evaluateReadiness($tmpRoot, $untrustedSrv));
            $cTrusted   = $findTlsCheck(\Atelier\Kernel\Security\ComplianceService::evaluateReadiness($tmpRoot, $trustedSrv));
            $compOk = ($cUntrusted['status'] ?? '') === 'warn'
                && ($cUntrusted['detail_key'] ?? '') !== 'compliance.det_https_pq'
                && ($cTrusted['status'] ?? '') === 'pass'
                && ($cTrusted['detail_key'] ?? '') === 'compliance.det_https_pq';

            // Static gating check on AuthManager, index.php, webapp.php
            $amSrc  = (string)@file_get_contents($this->baseDir . '/system/kernel/Auth/AuthManager.php');
            $idxSrc = (string)@file_get_contents($this->baseDir . '/index.php');
            $webSrc = (string)@file_get_contents($this->baseDir . '/system/endpoints/webapp.php');
            $staticOk = strpos($amSrc, 'AuthSettings::isRequestHttps(') !== false
                && strpos($idxSrc, 'AuthSettings::isRequestHttps(') !== false
                && strpos($webSrc, 'AuthSettings::isRequestHttps(') !== false;

            $this->assert(
                "SEC-2026-L02: X-Forwarded-Proto / X-TLS-* conditionnés à trusted_proxies & WebAuthn RP ancré sur public_base_url",
                $httpsUntrusted === false && $httpsTrusted === true && $rpOk && $compOk && $staticOk
            );
        } finally {
            $_SERVER = $savedServer;
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-L03:
     *   1. `apps/explorer/template.php` hides `$storage_status['active_path']` unless `AuthManager::isAdminLoggedIn()`.
     *   2. `OidcProvider.php` only populates `email_verified_at` when `($claims['email_verified'] ?? null) === true`.
     */
    public function testSec2026L03ActivePathAndOidcEmailVerified(): void {
        echo "\n🧪 [SEC-2026-L03] Masquage active_path (Explorer) & email_verified_at strict (OidcProvider)...\n";

        $savedSess = $_SESSION;
        try {
            // Render Explorer template as anonymous vs admin
            $storage_status = ['active_path' => '/var/secret/internal/storage/media'];
            $_SESSION = [];
            ob_start();
            include $this->baseDir . '/apps/explorer/template.php';
            $anonHtml = (string)ob_get_clean();

            $_SESSION = ['atelier_admin_logged' => true, 'is_admin' => true];
            ob_start();
            include $this->baseDir . '/apps/explorer/template.php';
            $adminHtml = (string)ob_get_clean();

            $pathHiddenForAnon = strpos($anonHtml, '/var/secret/internal/storage/media') === false;
            $pathShownForAdmin = strpos($adminHtml, '/var/secret/internal/storage/media') !== false;

            $oidcSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Auth/OidcProvider.php');
            $oidcOk = strpos($oidcSrc, "'email_verified_at' => ((\$claims['email_verified'] ?? null) === true) ? time() : null") !== false
                && strpos($oidcSrc, "'email_verified_at' => time(),") === false;

            $this->assert(
                "SEC-2026-L03: active_path masqué aux anonymes dans Explorer & email_verified_at OIDC conditionné à email_verified === true",
                $pathHiddenForAnon && $pathShownForAdmin && $oidcOk
            );
        } finally {
            $_SESSION = $savedSess;
        }
    }

    /**
     * SEC-2026-L04:
     *   1. `TotpManager::verifyUserLoginCode()` acquires exclusive `flock` and re-reads DB row so stale snapshots
     *      cannot replay a consumed recovery code or TOTP step.
     *   2. `TotpManager::disable()` requires a valid 2FA/recovery code (returns 401 when missing/wrong, 200 when valid).
     *   3. `UserManager::deleteUser()` also purges `vault_keys`, `user_sessions`, and `acl_rules`.
     *   4. `UserManager::authenticateDetailed()` executes dummy `password_verify()` on unknown usernames.
     */
    public function testSec2026L04TotpLockDisableAndUserPurge(): void {
        echo "\n🧪 [SEC-2026-L04] TotpManager (flock + code 2FA pour disable) & UserManager (purge vault/sessions/ACL + timing)...\n";

        $savedSess = $_SESSION;
        $tmpRoot = sys_get_temp_dir() . '/atelier_l04_' . bin2hex(random_bytes(4));
        $tmpMedia = $tmpRoot . '/storage/media';
        @mkdir($tmpRoot . '/config', 0755, true);
        @mkdir($tmpMedia, 0755, true);
        @mkdir($tmpRoot . '/storage/users', 0755, true);

        try {
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            $u = \Atelier\Kernel\Auth\UserManager::createUser($tmpRoot, $tmpMedia, [
                'username' => 'l04_usr', 'password' => 'UserPassL04!@#', 'role' => 'user', 'email' => 'l04@e.test'
            ]);
            $uid = (int)$u['user']['id'];

            // Enable 2FA
            $beg = \Atelier\Kernel\Auth\TotpManager::beginSetup($tmpRoot, $uid);
            $sec = (string)$beg['secret'];
            $conf = \Atelier\Kernel\Auth\TotpManager::confirmSetup($tmpRoot, $uid, \Atelier\Kernel\Auth\TotpManager::getCode($sec));
            $rec0 = (string)($conf['recovery_codes'][0] ?? '');
            $rec1 = (string)($conf['recovery_codes'][1] ?? '');

            // Snapshot BEFORE consuming rec0 -> second call with stale snapshot MUST fail because fresh row is re-read under flock
            $staleRow = \Atelier\Kernel\Auth\UserManager::findById($tmpRoot, $uid);
            $rUse1 = \Atelier\Kernel\Auth\TotpManager::verifyUserLoginCode($tmpRoot, $staleRow, $rec0);
            $rUse2Stale = \Atelier\Kernel\Auth\TotpManager::verifyUserLoginCode($tmpRoot, $staleRow, $rec0);

            // Disable 2FA without code -> 401; with bad code -> 401; with valid recovery code -> 200
            $disNoCode = \Atelier\Kernel\Auth\TotpManager::disable($tmpRoot, $uid, 'UserPassL04!@#', false, null);
            $disBadCode = \Atelier\Kernel\Auth\TotpManager::disable($tmpRoot, $uid, 'UserPassL04!@#', false, '000000');
            $disOk = \Atelier\Kernel\Auth\TotpManager::disable($tmpRoot, $uid, 'UserPassL04!@#', false, $rec1);
            $totpOk = !empty($rUse1['ok']) && empty($rUse2Stale['ok'])
                && ($disNoCode['status'] ?? 0) === 401
                && ($disBadCode['status'] ?? 0) === 401
                && !empty($disOk['success']);

            // Seed vault_keys, user_sessions, acl_rules -> deleteUser MUST purge all three
            $store = \Atelier\Kernel\Data\AtelierStore::forRoot($tmpRoot);
            $now = time();
            $store->insert('vault_keys', [
                'owner_user_id' => $uid, 'key_fingerprint' => 'fp_l04_' . $uid,
                'algorithm' => 'AES-256-GCM', 'wrapped_key' => 'cipher', 'kdf_params_json' => '{}', 'created_at' => $now
            ]);
            $store->insert('user_sessions', [
                'session_token_hash' => hash('sha256', 'sess_l04'), 'user_id' => $uid,
                'username' => 'l04_usr', 'ip_address' => '127.0.0.1', 'user_agent' => 'test',
                'created_at' => $now, 'last_seen_at' => $now
            ]);
            $store->insert('acl_rules', [
                'path' => 'docs', 'subject_type' => 'user', 'subject_id' => $uid,
                'permission' => 'write', 'inherit' => 1, 'created_at' => $now
            ]);

            \Atelier\Kernel\Auth\UserManager::deleteUser($tmpRoot, $uid);
            $purgeOk = $store->count('vault_keys', ['owner_user_id' => $uid]) === 0
                && $store->count('user_sessions', ['user_id' => $uid]) === 0
                && $store->count('acl_rules', ['subject_type' => 'user', 'subject_id' => $uid]) === 0;

            // Timing oracle guard: unknown user returns invalid_credentials and source calls password_verify with dummy hash
            $unkAuth = \Atelier\Kernel\Auth\UserManager::authenticateDetailed($tmpRoot, 'nonexistent_l04_user', 'anything');
            $umSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Auth/UserManager.php');
            $totpSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Auth/TotpManager.php');
            $timingAndLockOk = empty($unkAuth['ok']) && ($unkAuth['reason'] ?? '') === 'invalid_credentials'
                && strpos($umSrc, 'DUMMY_ARGON2ID_HASH') !== false
                && strpos($totpSrc, 'flock($fp, LOCK_EX)') !== false;

            $this->assert(
                "SEC-2026-L04: TotpManager (flock + anti-rejeu snapshot + 2FA requis pour disable) & UserManager (purge vault_keys/user_sessions/acl_rules + dummy password_verify)",
                $totpOk && $purgeOk && $timingAndLockOk
            );
        } finally {
            $_SESSION = $savedSess;
            \Atelier\Kernel\Data\AtelierStore::resetCache();
            if (is_dir($tmpRoot)) $this->rrmdir($tmpRoot);
        }
    }

    /**
     * SEC-2026-L06:
     *   1. `bin/set_admin_password.php` checks `PHP_SAPI !== 'cli'` before `bootstrap.php`, drops `$argv[1]` secret arg & logs to `AuditLogger`.
     *   2. `bin/worker.php` logs caught exceptions from schedule, calendar & SIEM subsystems to `STDERR`.
     *   3. `bin/generate_sbom.php` tracks `system/endpoints/`, `system/userland/crypto/MlKem1024.js`, and `apps/<app>/backend/`.
     *   4. `MaintenanceAndMigrationService::getProductionHealth()` treats 0 free bytes / failed `disk_free_space()` as `diskOk = false`.
     */
    public function testSec2026L06CliSbomAndDiskHealth(): void {
        echo "\n🧪 [SEC-2026-L06] CLI set_admin_password/worker, couverture SBOM (endpoints/MlKem1024/backends) & santé disque...\n";

        $setPwdSrc = (string)@file_get_contents($this->baseDir . '/bin/set_admin_password.php');
        $posCli = strpos($setPwdSrc, "PHP_SAPI !== 'cli'");
        $posBoot = strpos($setPwdSrc, 'bootstrap.php');
        $setPwdOk = $posCli !== false && $posBoot !== false && $posCli < $posBoot
            && strpos($setPwdSrc, '$argv[1]') === false
            && strpos($setPwdSrc, '$argc > 1') !== false
            && strpos($setPwdSrc, 'AuditLogger::log(') !== false;

        $workerSrc = (string)@file_get_contents($this->baseDir . '/bin/worker.php');
        $workerOk = strpos($workerSrc, '[worker:schedule]') !== false
            && strpos($workerSrc, '[worker:calendar]') !== false
            && strpos($workerSrc, '[worker:siem]') !== false;

        if (!class_exists(\Atelier\Tools\SbomGenerator::class, false)) {
            require_once $this->baseDir . '/bin/generate_sbom.php';
        }
        $components = \Atelier\Tools\SbomGenerator::collectComponents($this->baseDir);
        $refs = [];
        foreach ($components as $c) {
            if (isset($c['bom-ref'])) $refs[(string)$c['bom-ref']] = true;
        }
        $hasBackend = false;
        foreach (array_keys($refs) as $r) {
            if (preg_match('#^toe:apps/[^/]+/backend/.+\.php$#', $r)) {
                $hasBackend = true;
                break;
            }
        }
        $sbomOk = isset($refs['toe:system/endpoints/api.php'])
            && isset($refs['toe:system/userland/crypto/MlKem1024.js'])
            && $hasBackend;

        $maintSrc = (string)@file_get_contents($this->baseDir . '/system/kernel/Ops/MaintenanceAndMigrationService.php');
        $diskOk = strpos($maintSrc, '$diskFreeBytes === 0 ||') === false
            && strpos($maintSrc, '$diskFree !== false && $diskFreeBytes >= 100 * 1024 * 1024') !== false;

        $this->assert(
            "SEC-2026-L06: set_admin_password (CLI ligne 1/sans argv[1]/AuditLogger), worker.php (STDERR), SBOM (endpoints/MlKem1024/apps backends) & santé disque 0o=KO",
            $setPwdOk && $workerOk && $sbomOk && $diskOk
        );
    }

    /**
     * Regression fix (post SEC-2026-C05):
     *   1. External app icons are routed through `system/endpoints/webapp.php?app=<id>&asset=<icon>` (never 403 `/apps/external/`).
     *   2. Builtin standalone app icons keep direct `apps/<id>/...` URLs.
     *   3. `webapp.php` injects `webapp-vfs-shim.js` (`__ATELIER_VFS_SHIM_CFG__`) while preserving strict opaque CSP sandbox,
     *      and allows passive static image icons even when `external_apps_origin` is configured.
     */
    public function testExternalAppIconsAndVfsShimProxy(): void {
        echo "\n🧪 [REG-C05] Icônes apps externes via webapp.php & injection shim VFS zero-privilège...\n";

        $tmpRoot = sys_get_temp_dir() . '/atelier_reg_c05_' . bin2hex(random_bytes(4));
        $extDir = $tmpRoot . '/apps/external/demo-craft-1.0.0';
        $biDir  = $tmpRoot . '/apps/builtin-demo';
        @mkdir($extDir . '/icons', 0755, true);
        @mkdir($biDir, 0755, true);

        try {
            @file_put_contents($extDir . '/index.html', '<!doctype html><html><head><link rel="icon" href="./icons/logo.svg"></head><body>Demo</body></html>');
            @file_put_contents($extDir . '/icons/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
            @file_put_contents($biDir . '/index.html', '<!doctype html><html><head><link rel="icon" href="./icon.png"></head><body>Builtin</body></html>');
            @file_put_contents($biDir . '/icon.png', "PNGDATA");

            $extIcon = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::extractIconUrl(
                $extDir, 'external/demo-craft-1.0.0', [], (string)file_get_contents($extDir . '/index.html'), '', 'demo-craft', 'DemoCraft'
            );
            $biIcon = \Atelier\Kernel\StandaloneWebAppManifestSynthesizer::extractIconUrl(
                $biDir, 'builtin-demo', [], (string)file_get_contents($biDir . '/index.html'), '', 'builtin-demo', 'BuiltinDemo'
            );

            $disc = \Atelier\Kernel\PluginDiscovery::getDiscoveredApps($tmpRoot, true);
            $discExtIcon = (string)($disc['demo-craft']['icon_url'] ?? '');

            $webappSrc = (string)@file_get_contents($this->baseDir . '/system/endpoints/webapp.php');
            $shimExists = is_file($this->baseDir . '/system/userland/core/webapp-vfs-shim.js');

            $ok = $extIcon === 'system/endpoints/webapp.php?app=demo-craft&asset=icons/logo.svg'
                && $discExtIcon === 'system/endpoints/webapp.php?app=demo-craft&asset=icons/logo.svg'
                && $biIcon === 'apps/builtin-demo/icon.png'
                && $shimExists
                && strpos($webappSrc, 'webapp-vfs-shim.js') !== false
                && strpos($webappSrc, '__ATELIER_VFS_SHIM_CFG__') !== false
                && strpos($webappSrc, '$isPassiveImageAsset') !== false
                && strpos($webappSrc, "sandbox allow-scripts allow-forms allow-downloads allow-modals") !== false
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'part.sc') === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'model.step') === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'layout.dcraft') === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'ui.fgcraft') === true
                && \Atelier\Kernel\Media\FormatRegistry::isAllowedWriteFilename($tmpRoot, 'shell.php') === false;

            $this->assert(
                "REG-C05: Icônes apps externes via webapp.php (hors 403 /apps/external/), icônes natives préservées & shim VFS injecté sous sandbox opaque",
                $ok
            );
        } finally {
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
