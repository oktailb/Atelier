<?php
/**
 * Atelier by GallusTech - Native Passkeys / WebAuthn (FIDO2) Engine (Phase J, Lot 3)
 *
 * Zero-dependency pure-PHP WebAuthn Level 2 implementation:
 *   - Prefers ES384 (P-384, COSE -35) & ES512 (P-521, COSE -36)
 *   - Optional strict >=384-bit enforcement (`webauthn_enforce_p384` rejects ES256 / P-256)
 *   - Minimal CBOR decoder + COSE EC2 -> DER SPKI PEM converter
 *   - Full ECDSA signature verification via `openssl_verify` + anti-cloning `signCount` check
 *   - Stored in `vault_keys` (`kind: webauthn_cred_v1`) — works on SQLite WAL & JSON store
 */

namespace Atelier\Kernel\Auth;

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\HardeningService;

class WebAuthnService {

    public const COSE_ALG_ES256 = -7;
    public const COSE_ALG_ES384 = -35;
    public const COSE_ALG_ES512 = -36;

    // ASN.1 DER SubjectPublicKeyInfo headers for uncompressed EC points (0x04 || x || y)
    private const DER_EC_HEADERS = [
        1 => "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00\x04", // P-256 (32+32)
        2 => "\x30\x76\x30\x10\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x05\x2b\x81\x04\x00\x22\x03\x62\x00\x04",             // P-384 (48+48)
        3 => "\x30\x81\x9b\x30\x10\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x05\x2b\x81\x04\x00\x23\x03\x81\x86\x00\x04"      // P-521 (66+66)
    ];

    private const CURVE_COORD_LEN = [1 => 32, 2 => 48, 3 => 66];
    private const CURVE_NAMES     = [1 => 'P-256', 2 => 'P-384', 3 => 'P-521'];

    public static function b64uEncode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $str): ?string {
        $clean = strtr(trim($str), '-_', '+/');
        $pad = strlen($clean) % 4;
        if ($pad > 0) $clean .= str_repeat('=', 4 - $pad);
        $bin = base64_decode($clean, true);
        return is_string($bin) ? $bin : null;
    }

    public static function isRequiredForRole(string $projectRoot, string $role): bool {
        $pol = HardeningService::getPolicy(ConfigStore::resolveRoot($projectRoot));
        $mode = (string)($pol['webauthn_policy'] ?? 'optional');
        if ($mode === 'required_all') {
            return true;
        }
        if ($mode === 'required_admins') {
            return in_array(strtolower(trim($role)), ['admin', 'superadmin'], true);
        }
        return false;
    }

    public static function hasEnrolledCredential(string $projectRoot, int $actorId): bool {
        $root = ConfigStore::resolveRoot($projectRoot);
        foreach (self::listAllRawCredentials($root) as $item) {
            if ((int)($item['row']['owner_user_id'] ?? 0) === $actorId) {
                return true;
            }
        }
        return false;
    }

    public static function resolveRpInfo(?string $overrideRpId = null, ?string $overrideOrigin = null): array {
        $host = trim((string)($overrideRpId ?: ($_SERVER['HTTP_HOST'] ?? 'localhost')));
        $rpId = strtolower(preg_replace('/:\d+$/', '', $host));
        if ($rpId === '' || !preg_match('/^[a-z0-9.-]+$/', $rpId)) {
            $rpId = 'localhost';
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        $origin = trim((string)($overrideOrigin ?: ($scheme . '://' . $host)));
        return ['rp_id' => $rpId, 'rp_name' => 'Atelier WebOS', 'origin' => rtrim($origin, '/')];
    }

    // -------------------------------------------------------------------------
    // Minimal RFC 8949 CBOR Decoder (supports maps, arrays, bytes, strings, ints, bools)
    // -------------------------------------------------------------------------

    /**
     * @return mixed
     */
    public static function cborDecode(string $bytes, int &$offset = 0) {
        $len = strlen($bytes);
        if ($offset >= $len) {
            throw new \RuntimeException('CBOR unexpected end of input.');
        }
        $initial = ord($bytes[$offset++]);
        $major = ($initial >> 5) & 0x07;
        $add = $initial & 0x1f;

        $readUint = static function (int $ai) use ($bytes, &$offset, $len): int {
            if ($ai < 24) return $ai;
            if ($ai === 24) {
                if ($offset + 1 > $len) throw new \RuntimeException('CBOR truncated uint8.');
                return ord($bytes[$offset++]);
            }
            if ($ai === 25) {
                if ($offset + 2 > $len) throw new \RuntimeException('CBOR truncated uint16.');
                $v = unpack('n', substr($bytes, $offset, 2))[1];
                $offset += 2;
                return (int)$v;
            }
            if ($ai === 26) {
                if ($offset + 4 > $len) throw new \RuntimeException('CBOR truncated uint32.');
                $v = unpack('N', substr($bytes, $offset, 4))[1];
                $offset += 4;
                return (int)$v;
            }
            if ($ai === 27) {
                if ($offset + 8 > $len) throw new \RuntimeException('CBOR truncated uint64.');
                $v = unpack('J', substr($bytes, $offset, 8))[1];
                $offset += 8;
                return (int)$v;
            }
            throw new \RuntimeException("CBOR unsupported additional info {$ai}.");
        };

        switch ($major) {
            case 0: // unsigned int
                return $readUint($add);
            case 1: // negative int
                return -1 - $readUint($add);
            case 2: // byte string
            case 3: // text string
                $n = $readUint($add);
                if ($offset + $n > $len) throw new \RuntimeException('CBOR truncated string/bytes.');
                $out = substr($bytes, $offset, $n);
                $offset += $n;
                return $out;
            case 4: // array
                $n = $readUint($add);
                $arr = [];
                for ($i = 0; $i < $n; $i++) {
                    $arr[] = self::cborDecode($bytes, $offset);
                }
                return $arr;
            case 5: // map
                $n = $readUint($add);
                $map = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = self::cborDecode($bytes, $offset);
                    $v = self::cborDecode($bytes, $offset);
                    $map[$k] = $v;
                }
                return $map;
            case 7: // simple / float
                if ($add === 20) return false;
                if ($add === 21) return true;
                if ($add === 22 || $add === 23) return null;
                throw new \RuntimeException("CBOR unsupported simple value {$add}.");
            default:
                throw new \RuntimeException("CBOR unsupported major type {$major}.");
        }
    }

    /**
     * Converts a COSE EC2 public key map into a standard PEM SubjectPublicKeyInfo string.
     *
     * @return array{pem:string, alg:int, curve:string}
     */
    public static function coseEc2ToPem(array $cose, bool $enforceP384 = false): array {
        $kty = (int)($cose[1] ?? 0);
        $alg = (int)($cose[3] ?? 0);
        $crv = (int)($cose[-1] ?? 0);
        $x = $cose[-2] ?? null;
        $y = $cose[-3] ?? null;

        if ($kty !== 2 || !isset(self::DER_EC_HEADERS[$crv]) || !is_string($x) || !is_string($y)) {
            throw new \RuntimeException('Unsupported COSE key type (EC2 P-384 / P-521 / P-256 required).');
        }
        if ($enforceP384 && ($crv === 1 || $alg === self::COSE_ALG_ES256)) {
            throw new \RuntimeException('Passkey curve P-256 (ES256) rejected by strict >=384-bit policy; use a P-384/P-521 authenticator.');
        }

        $coordLen = self::CURVE_COORD_LEN[$crv];
        $xPad = str_pad(substr($x, -$coordLen), $coordLen, "\x00", STR_PAD_LEFT);
        $yPad = str_pad(substr($y, -$coordLen), $coordLen, "\x00", STR_PAD_LEFT);
        $der = self::DER_EC_HEADERS[$crv] . $xPad . $yPad;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";

        if ($alg === 0) {
            $alg = ($crv === 2) ? self::COSE_ALG_ES384 : (($crv === 3) ? self::COSE_ALG_ES512 : self::COSE_ALG_ES256);
        }

        return [
            'pem'   => $pem,
            'alg'   => $alg,
            'curve' => self::CURVE_NAMES[$crv]
        ];
    }

    // -------------------------------------------------------------------------
    // Registration Ceremony
    // -------------------------------------------------------------------------

    public static function beginRegistration(string $projectRoot, ?string $rpIdOverride = null, ?string $originOverride = null): array {
        AuthManager::ensureSessionStarted();
        $root = ConfigStore::resolveRoot($projectRoot);
        $actorId = CryptoPolicyService::resolveVaultActorId($root);
        if ($actorId === 0) {
            return ['success' => false, 'status' => 401, 'error' => 'Authenticated account required.'];
        }

        $user = AuthManager::getCurrentUser();
        $username = ($user && !empty($user['username'])) ? (string)$user['username'] : 'admin';
        $displayName = ($user && !empty($user['display_name'])) ? (string)$user['display_name'] : $username;

        $hardPol = HardeningService::getPolicy($root);
        $enforceP384 = !empty($hardPol['webauthn_enforce_p384']);
        $requireAttest = !empty($hardPol['webauthn_require_attestation']);
        $rp = self::resolveRpInfo($rpIdOverride, $originOverride);

        $challenge = random_bytes(32);
        $challengeB64 = self::b64uEncode($challenge);

        $_SESSION['atelier_webauthn_reg'] = [
            'challenge'  => $challengeB64,
            'actor_id'   => $actorId,
            'username'   => $username,
            'rp_id'      => $rp['rp_id'],
            'origin'     => $rp['origin'],
            'expires_at' => time() + 300
        ];

        $pubKeyCredParams = [
            ['type' => 'public-key', 'alg' => self::COSE_ALG_ES384], // P-384 preferred
            ['type' => 'public-key', 'alg' => self::COSE_ALG_ES512]  // P-521 preferred
        ];
        if (!$enforceP384) {
            $pubKeyCredParams[] = ['type' => 'public-key', 'alg' => self::COSE_ALG_ES256];
        }

        // Exclude already-registered credential IDs for this actor
        $existing = self::listCredentials($root, $actorId)['credentials'] ?? [];
        $exclude = [];
        foreach ($existing as $c) {
            if (!empty($c['credential_id'])) {
                $exclude[] = ['type' => 'public-key', 'id' => (string)$c['credential_id']];
            }
        }

        return [
            'success' => true,
            'status'  => 200,
            'options' => [
                'challenge' => $challengeB64,
                'rp'        => ['id' => $rp['rp_id'], 'name' => $rp['rp_name']],
                'user'      => [
                    'id'          => self::b64uEncode('atelier-uid:' . $actorId),
                    'name'        => $username,
                    'displayName' => $displayName
                ],
                'pubKeyCredParams'       => $pubKeyCredParams,
                'timeout'                => 60000,
                'attestation'            => $requireAttest ? 'direct' : 'none',
                'excludeCredentials'     => $exclude,
                'authenticatorSelection' => [
                    'residentKey'      => 'preferred',
                    'userVerification' => 'preferred'
                ]
            ]
        ];
    }

    public static function finishRegistration(string $projectRoot, array $input): array {
        AuthManager::ensureSessionStarted();
        $root = ConfigStore::resolveRoot($projectRoot);
        $actorId = CryptoPolicyService::resolveVaultActorId($root);
        $pending = $_SESSION['atelier_webauthn_reg'] ?? null;
        unset($_SESSION['atelier_webauthn_reg']);

        if ($actorId === 0 || !is_array($pending) || (int)$pending['actor_id'] !== $actorId) {
            return ['success' => false, 'status' => 400, 'error' => 'No active Passkey registration challenge.'];
        }
        if (time() > (int)($pending['expires_at'] ?? 0)) {
            return ['success' => false, 'status' => 400, 'error' => 'Passkey registration challenge expired.'];
        }

        $clientDataBin = self::b64uDecode((string)($input['clientDataJSON'] ?? ''));
        $attestBin = self::b64uDecode((string)($input['attestationObject'] ?? ''));
        $label = trim(substr((string)($input['label'] ?? 'Passkey'), 0, 80)) ?: 'Passkey';
        if ($clientDataBin === null || $attestBin === null) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid base64url WebAuthn registration payload.'];
        }

        $clientData = @json_decode($clientDataBin, true);
        if (!is_array($clientData)
            || ($clientData['type'] ?? '') !== 'webauthn.create'
            || !hash_equals((string)$pending['challenge'], (string)($clientData['challenge'] ?? ''))
            || rtrim((string)($clientData['origin'] ?? ''), '/') !== rtrim((string)$pending['origin'], '/')) {
            return ['success' => false, 'status' => 400, 'error' => 'WebAuthn clientDataJSON verification failed (type/challenge/origin mismatch).'];
        }

        try {
            $off = 0;
            $attestObj = self::cborDecode($attestBin, $off);
            if (!is_array($attestObj) || !isset($attestObj['authData']) || !is_string($attestObj['authData'])) {
                throw new \RuntimeException('Missing authData in attestationObject.');
            }
            $hardPol = HardeningService::getPolicy($root);
            $fmt = (string)($attestObj['fmt'] ?? 'none');
            if (!empty($hardPol['webauthn_require_attestation'])) {
                // Security (AUD-2026-22): Only accept attestation formats whose cryptographic signatures are verified
                if ($fmt !== 'packed') {
                    return ['success' => false, 'status' => 400, 'error' => "Hardware attestation format '{$fmt}' is not accepted (verified 'packed' attestation required by hardening policy)."];
                }
                // AUD-J-10: Require non-empty attestation statement with signature & valid DER X.509 certificate
                $attStmt = $attestObj['attStmt'] ?? null;
                if (!is_array($attStmt) || empty($attStmt['sig']) || !is_string($attStmt['sig']) || empty($attStmt['x5c']) || !is_array($attStmt['x5c']) || !is_string($attStmt['x5c'][0] ?? null)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Hardware attestation statement (sig + x5c certificate) is missing or invalid.'];
                }
                $certDer = (string)$attStmt['x5c'][0];
                $certPem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($certDer), 64, "\n") . "-----END CERTIFICATE-----\n";
                if (!function_exists('openssl_x509_read') || @openssl_x509_read($certPem) === false) {
                    return ['success' => false, 'status' => 400, 'error' => 'Hardware attestation x5c certificate failed X.509 validation.'];
                }
                if (!function_exists('openssl_verify')) {
                    return ['success' => false, 'status' => 500, 'error' => 'OpenSSL is required to verify hardware attestation signatures.'];
                }
                $attAlg = (int)($attStmt['alg'] ?? self::COSE_ALG_ES256);
                $attSslAlg = ($attAlg === self::COSE_ALG_ES384)
                    ? OPENSSL_ALGO_SHA384
                    : (($attAlg === self::COSE_ALG_ES512) ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA256);
                $attSigned = $attestObj['authData'] . hash('sha256', $clientDataBin, true);
                $attPub = @openssl_pkey_get_public($certPem);
                if ($attPub === false || @openssl_verify($attSigned, (string)$attStmt['sig'], $attPub, $attSslAlg) !== 1) {
                    return ['success' => false, 'status' => 400, 'error' => 'Hardware attestation cryptographic signature verification failed.'];
                }
            }

            $authData = $attestObj['authData'];
            if (strlen($authData) < 55) {
                throw new \RuntimeException('Authenticator data too short.');
            }
            $rpIdHash = substr($authData, 0, 32);
            $expectedRpHash = hash('sha256', (string)$pending['rp_id'], true);
            if (!hash_equals($expectedRpHash, $rpIdHash)) {
                throw new \RuntimeException('RP ID hash mismatch.');
            }
            $flags = ord($authData[32]);
            $up = ($flags & 0x01) !== 0;
            $at = ($flags & 0x40) !== 0;
            if (!$up || !$at) {
                throw new \RuntimeException('User presence or attested credential data flag missing.');
            }
            $signCount = unpack('N', substr($authData, 33, 4))[1];
            $aaguid = bin2hex(substr($authData, 37, 16));
            $credIdLen = unpack('n', substr($authData, 53, 2))[1];
            if ($credIdLen <= 0 || 55 + $credIdLen >= strlen($authData)) {
                throw new \RuntimeException('Invalid credentialId length.');
            }
            $credIdBin = substr($authData, 55, $credIdLen);
            $credIdB64 = self::b64uEncode($credIdBin);

            $coseBytes = substr($authData, 55 + $credIdLen);
            $coseOff = 0;
            $coseKey = self::cborDecode($coseBytes, $coseOff);
            if (!is_array($coseKey)) {
                throw new \RuntimeException('Invalid COSE public key.');
            }
            $keyInfo = self::coseEc2ToPem($coseKey, !empty($hardPol['webauthn_enforce_p384']));

            // Verify PEM loads cleanly in OpenSSL
            if (function_exists('openssl_pkey_get_public')) {
                $pubRes = @openssl_pkey_get_public($keyInfo['pem']);
                if ($pubRes === false) {
                    throw new \RuntimeException('Extracted ECDSA public key failed OpenSSL validation.');
                }
            }

            $store = AtelierStore::forRoot($root);
            $fp = 'webauthn:' . substr(hash('sha384', $credIdB64), 0, 40);
            if ($store->selectOne('vault_keys', ['key_fingerprint' => $fp])) {
                return ['success' => false, 'status' => 409, 'error' => 'Passkey credential already registered.'];
            }

            $now = time();
            $payload = json_encode([
                'kind'           => 'webauthn_cred_v1',
                'credential_id'  => $credIdB64,
                'username'       => (string)$pending['username'],
                'label'          => $label,
                'alg'            => $keyInfo['alg'],
                'curve'          => $keyInfo['curve'],
                'public_key_pem' => $keyInfo['pem'],
                'sign_count'     => (int)$signCount,
                'aaguid'         => $aaguid,
                'fmt'            => (string)($attestObj['fmt'] ?? 'none'),
                'last_used_at'   => null
            ], JSON_UNESCAPED_SLASHES);

            $store->insert('vault_keys', [
                'owner_user_id'   => $actorId,
                'key_fingerprint' => $fp,
                'algorithm'       => 'webauthn-' . strtolower($keyInfo['curve']),
                'wrapped_key'     => $payload,
                'kdf_params_json' => '{}',
                'created_at'      => $now,
                'rotated_at'      => null
            ]);

            AuditLogger::log($root, 'webauthn_passkey_registered', (string)$pending['username'], 'ok', [
                'curve' => $keyInfo['curve'],
                'label' => $label,
                'fmt'   => (string)($attestObj['fmt'] ?? 'none')
            ]);

            return [
                'success'    => true,
                'status'     => 200,
                'credential' => [
                    'fingerprint'   => $fp,
                    'credential_id' => $credIdB64,
                    'label'         => $label,
                    'curve'         => $keyInfo['curve'],
                    'alg'           => $keyInfo['alg'],
                    'created_at'    => $now
                ]
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'status' => 400, 'error' => 'Passkey registration failed: ' . $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // Authentication Ceremony (ECDSA Signature Verification + Anti-Cloning)
    // -------------------------------------------------------------------------

    public static function beginAuthentication(string $projectRoot, string $username = '', ?string $rpIdOverride = null, ?string $originOverride = null): array {
        AuthManager::ensureSessionStarted();
        $root = ConfigStore::resolveRoot($projectRoot);
        $rp = self::resolveRpInfo($rpIdOverride, $originOverride);
        $challengeB64 = self::b64uEncode(random_bytes(32));

        $hardPol = HardeningService::getPolicy($root);
        $uvRequired = ((string)($hardPol['webauthn_policy'] ?? 'optional') !== 'optional');

        // AUD-J-10: Never enumerate all instance credentials when username is empty (use discoverable passkeys)
        $allowCreds = [];
        $matchedOwnerId = null;
        $cleanUser = strtolower(trim($username));
        if ($cleanUser !== '') {
            $all = self::listAllRawCredentials($root);
            foreach ($all as $item) {
                if (strtolower((string)($item['meta']['username'] ?? '')) === $cleanUser) {
                    $allowCreds[] = ['type' => 'public-key', 'id' => (string)$item['meta']['credential_id']];
                    $oid = (int)($item['row']['owner_user_id'] ?? 0);
                    if ($oid > 0) {
                        $matchedOwnerId = $oid;
                    }
                }
            }
            // SEC-2026-H01: Request UV upfront when the targeted passkey user has active or mandatory TOTP 2FA
            if (!$uvRequired && !empty($allowCreds)) {
                $targetUser = $matchedOwnerId !== null
                    ? UserManager::findById($root, $matchedOwnerId)
                    : UserManager::findByUsername($root, $cleanUser);
                if ($targetUser) {
                    $authCfg = AuthSettings::load($root);
                    if (TotpManager::isActiveForUser($targetUser)
                        || AuthSettings::isTotpRequiredForRole((string)($targetUser['role'] ?? 'user'), $authCfg)) {
                        $uvRequired = true;
                    }
                }
            }
        }

        $_SESSION['atelier_webauthn_auth'] = [
            'challenge'  => $challengeB64,
            'rp_id'      => $rp['rp_id'],
            'origin'     => $rp['origin'],
            'expires_at' => time() + 300
        ];

        return [
            'success' => true,
            'status'  => 200,
            'options' => [
                'challenge'        => $challengeB64,
                'rpId'             => $rp['rp_id'],
                'timeout'          => 60000,
                'userVerification' => $uvRequired ? 'required' : 'preferred',
                'allowCredentials' => $allowCreds
            ]
        ];
    }

    public static function finishAuthentication(string $projectRoot, array $input): array {
        AuthManager::ensureSessionStarted();
        $root = ConfigStore::resolveRoot($projectRoot);
        $pending = $_SESSION['atelier_webauthn_auth'] ?? null;
        unset($_SESSION['atelier_webauthn_auth']);

        if (!is_array($pending) || time() > (int)($pending['expires_at'] ?? 0)) {
            return ['success' => false, 'status' => 400, 'error' => 'No active or unexpired Passkey authentication challenge.'];
        }

        $credId = trim((string)($input['credentialId'] ?? $input['id'] ?? ''));
        $clientDataBin = self::b64uDecode((string)($input['clientDataJSON'] ?? ''));
        $authDataBin = self::b64uDecode((string)($input['authenticatorData'] ?? ''));
        $sigBin = self::b64uDecode((string)($input['signature'] ?? ''));

        if ($credId === '' || $clientDataBin === null || $authDataBin === null || $sigBin === null) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid Passkey assertion payload.'];
        }

        $clientData = @json_decode($clientDataBin, true);
        if (!is_array($clientData)
            || ($clientData['type'] ?? '') !== 'webauthn.get'
            || !hash_equals((string)$pending['challenge'], (string)($clientData['challenge'] ?? ''))
            || rtrim((string)($clientData['origin'] ?? ''), '/') !== rtrim((string)$pending['origin'], '/')) {
            return ['success' => false, 'status' => 400, 'error' => 'WebAuthn assertion clientDataJSON verification failed.'];
        }

        if (strlen($authDataBin) < 37) {
            return ['success' => false, 'status' => 400, 'error' => 'Authenticator data too short.'];
        }
        if (!hash_equals(hash('sha256', (string)$pending['rp_id'], true), substr($authDataBin, 0, 32))) {
            return ['success' => false, 'status' => 400, 'error' => 'RP ID hash mismatch.'];
        }
        $authFlags = ord($authDataBin[32]);
        if (($authFlags & 0x01) === 0) {
            return ['success' => false, 'status' => 400, 'error' => 'User presence flag not set.'];
        }
        // AUD-J-10: Enforce User Verification (UV, bit 0x04) when instance Passkey policy mandates WebAuthn
        $hardPol = HardeningService::getPolicy($root);
        if ((string)($hardPol['webauthn_policy'] ?? 'optional') !== 'optional' && ($authFlags & 0x04) === 0) {
            return ['success' => false, 'status' => 403, 'error' => 'User verification (UV) is required by instance Passkey policy.'];
        }
        $newSignCount = (int)unpack('N', substr($authDataBin, 33, 4))[1];

        $store = AtelierStore::forRoot($root);
        $fp = 'webauthn:' . substr(hash('sha384', $credId), 0, 40);
        $row = $store->selectOne('vault_keys', ['key_fingerprint' => $fp]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'Unknown Passkey credential.'];
        }
        $meta = @json_decode((string)($row['wrapped_key'] ?? ''), true);
        if (!is_array($meta) || ($meta['kind'] ?? '') !== 'webauthn_cred_v1' || empty($meta['public_key_pem'])) {
            return ['success' => false, 'status' => 400, 'error' => 'Corrupted Passkey record.'];
        }

        // Anti-cloning monotonic signCount check (W3C WebAuthn §7.2 step 21 — AUD-2026-22: catch reset to 0 as well)
        $prevCount = (int)($meta['sign_count'] ?? 0);
        if ($prevCount > 0 && $newSignCount <= $prevCount) {
            AuditLogger::log($root, 'webauthn_clone_suspected', (string)($meta['username'] ?? ''), 'blocked', [
                'prev_count' => $prevCount,
                'new_count'  => $newSignCount
            ]);
            return ['success' => false, 'status' => 403, 'error' => 'Passkey counter rollback detected (possible cloned authenticator).'];
        }

        if (!function_exists('openssl_verify')) {
            return ['success' => false, 'status' => 500, 'error' => 'OpenSSL is required to verify Passkey signatures.'];
        }

        $alg = (int)($meta['alg'] ?? self::COSE_ALG_ES384);
        $opensslAlg = ($alg === self::COSE_ALG_ES384)
            ? OPENSSL_ALGO_SHA384
            : (($alg === self::COSE_ALG_ES512) ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA256);

        $signedData = $authDataBin . hash('sha256', $clientDataBin, true);
        $ok = @openssl_verify($signedData, $sigBin, (string)$meta['public_key_pem'], $opensslAlg);
        if ($ok !== 1) {
            AuditLogger::log($root, 'webauthn_auth_failed', (string)($meta['username'] ?? ''), 'failed');
            return ['success' => false, 'status' => 400, 'error' => 'Passkey cryptographic signature verification failed.'];
        }

        // SEC-2026-H01 (regression of AUD-2026-22): Validate target account status and 2FA/UV policy
        // against the real DB schema (`totp_secret` + `totp_confirmed_at`) BEFORE mutating `sign_count`.
        $ownerId = (int)$row['owner_user_id'];
        $uRow = null;
        if ($ownerId !== CryptoPolicyService::LEGACY_ADMIN_USER_ID) {
            $uRow = UserManager::findById($root, $ownerId);
            if (!$uRow || empty($uRow['is_active'])) {
                return ['success' => false, 'status' => 403, 'error' => 'Account disabled or not found.'];
            }
            $authCfg = AuthSettings::load($root);
            $hasConfirmed2fa = TotpManager::isActiveForUser($uRow);
            $totpPolicyRequired = AuthSettings::isTotpRequiredForRole((string)($uRow['role'] ?? 'user'), $authCfg);
            if (($hasConfirmed2fa || $totpPolicyRequired) && ($authFlags & 0x04) === 0) {
                AuditLogger::log($root, 'webauthn_uv_required_2fa', (string)($uRow['username'] ?? ''), 'blocked', [
                    'has_confirmed_2fa'    => $hasConfirmed2fa,
                    'totp_policy_required' => $totpPolicyRequired
                ]);
                return ['success' => false, 'status' => 403, 'error' => 'User verification (UV) is required for passwordless Passkey login on 2FA-enabled accounts.'];
            }
        }

        // Update signCount & last_used_at only after all policy & account checks have passed
        $now = time();
        $meta['sign_count'] = max($prevCount, $newSignCount);
        $meta['last_used_at'] = $now;
        $store->update('vault_keys', [
            'wrapped_key' => json_encode($meta, JSON_UNESCAPED_SLASHES),
            'rotated_at'  => $now
        ], ['id' => (int)$row['id']]);

        // Establish authenticated session
        $authedUser = null;
        if ($ownerId === CryptoPolicyService::LEGACY_ADMIN_USER_ID) {
            // AUD-J-02: Prevent session fixation and register legacy admin session on WebAuthn login
            if (PHP_SAPI !== 'cli') {
                if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                    @session_regenerate_id(true);
                }
                \Atelier\Kernel\Security\CsrfManager::regenerateToken();
            }
            unset($_SESSION['atelier_user'], $_SESSION['atelier_2fa_pending']);
            $_SESSION['atelier_admin_logged'] = true;
            $_SESSION['is_admin'] = true;
            SessionRegistry::registerCurrentSession($root, null, 'admin');
        } else {
            $authedUser = UserManager::sanitizeUserForOutput($uRow);
            AuthManager::loginUserSession($authedUser, $root);
        }

        AuditLogger::log($root, 'webauthn_login_ok', (string)($meta['username'] ?? 'admin'), 'ok', [
            'curve' => (string)($meta['curve'] ?? ''),
            'label' => (string)($meta['label'] ?? '')
        ]);

        return [
            'success'  => true,
            'status'   => 200,
            'user'     => $authedUser,
            'is_admin' => AuthManager::isAdminLoggedIn(),
            'csrf_token' => \Atelier\Kernel\Security\CsrfManager::getToken()
        ];
    }

    // -------------------------------------------------------------------------
    // Credential Listing & Revocation
    // -------------------------------------------------------------------------

    private static function listAllRawCredentials(string $root): array {
        $store = AtelierStore::forRoot($root);
        $rows = $store->select('vault_keys', []);
        $out = [];
        foreach ($rows as $row) {
            $meta = @json_decode((string)($row['wrapped_key'] ?? ''), true);
            if (is_array($meta) && ($meta['kind'] ?? '') === 'webauthn_cred_v1') {
                $out[] = ['row' => $row, 'meta' => $meta];
            }
        }
        return $out;
    }

    public static function listCredentials(string $projectRoot, ?int $filterOwnerId = null): array {
        $root = ConfigStore::resolveRoot($projectRoot);
        $all = self::listAllRawCredentials($root);
        $out = [];
        foreach ($all as $item) {
            $row = $item['row'];
            $meta = $item['meta'];
            if ($filterOwnerId !== null && (int)$row['owner_user_id'] !== $filterOwnerId) continue;
            $out[] = [
                'fingerprint'   => (string)$row['key_fingerprint'],
                'owner_user_id' => (int)$row['owner_user_id'],
                'username'      => (string)($meta['username'] ?? ''),
                'credential_id' => (string)($meta['credential_id'] ?? ''),
                'label'         => (string)($meta['label'] ?? 'Passkey'),
                'curve'         => (string)($meta['curve'] ?? ''),
                'alg'           => (int)($meta['alg'] ?? 0),
                'sign_count'    => (int)($meta['sign_count'] ?? 0),
                'fmt'           => (string)($meta['fmt'] ?? 'none'),
                'created_at'    => (int)($row['created_at'] ?? 0),
                'last_used_at'  => $meta['last_used_at'] ? (int)$meta['last_used_at'] : null
            ];
        }
        return ['success' => true, 'status' => 200, 'credentials' => $out];
    }

    public static function revokeCredential(string $projectRoot, string $fingerprint, int $actorId, bool $isSuperAdmin = false): array {
        $root = ConfigStore::resolveRoot($projectRoot);
        $store = AtelierStore::forRoot($root);
        $row = $store->selectOne('vault_keys', ['key_fingerprint' => $fingerprint]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'Passkey not found.'];
        }
        $meta = @json_decode((string)($row['wrapped_key'] ?? ''), true);
        if (!is_array($meta) || ($meta['kind'] ?? '') !== 'webauthn_cred_v1') {
            return ['success' => false, 'status' => 400, 'error' => 'Target key is not a Passkey credential.'];
        }
        if (!$isSuperAdmin && (int)$row['owner_user_id'] !== $actorId) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the Passkey owner or SuperAdmin can revoke it.'];
        }
        $store->delete('vault_keys', ['id' => (int)$row['id']]);
        AuditLogger::log($root, 'webauthn_passkey_revoked', (string)($meta['username'] ?? ''), 'ok', [
            'label' => (string)($meta['label'] ?? '')
        ]);
        return ['success' => true, 'status' => 200];
    }
}
