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

    // SEC-2026-M11: Hard CBOR parser bounds (prevents uint64 negative DoS, recursion & allocation bombs)
    private const MAX_CBOR_DEPTH = 16;
    private const MAX_CBOR_ITEMS = 256;
    private const MAX_CBOR_STRING_BYTES = 65536;
    private const MAX_CBOR_CONTAINER_LEN = 128;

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

    public static function resolveRpInfo(?string $overrideRpId = null, ?string $overrideOrigin = null, ?string $projectRoot = null): array {
        // SEC-2026-L02: Prefer configured public_base_url for RP ID & Origin when no explicit override is provided,
        // and gate X-Forwarded-Proto / X-Forwarded-Host strictly on configured trusted_proxies.
        $authCfg = ($projectRoot !== null && $projectRoot !== '')
            ? AuthSettings::load(ConfigStore::resolveRoot($projectRoot))
            : [];
        $trustedProxy = !empty($authCfg) && AuthSettings::isTrustedProxy($authCfg);

        $pubScheme = '';
        $pubHostPort = '';
        $pubHost = '';
        if (!empty($authCfg['public_base_url'])) {
            $pp = @parse_url(trim((string)$authCfg['public_base_url']));
            if (is_array($pp) && !empty($pp['scheme']) && !empty($pp['host'])) {
                $pubScheme = strtolower((string)$pp['scheme']);
                $pubHost = strtolower((string)$pp['host']);
                $pubHostPort = $pubHost . (isset($pp['port']) ? ':' . (int)$pp['port'] : '');
            }
        }

        if ($overrideRpId !== null && trim($overrideRpId) !== '') {
            $host = trim($overrideRpId);
        } elseif ($pubHostPort !== '') {
            $host = $pubHostPort;
        } elseif ($trustedProxy && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $host = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
        } else {
            $serverName = trim((string)($_SERVER['SERVER_NAME'] ?? ''));
            if ($serverName !== '' && $serverName !== '_' && $serverName !== '0.0.0.0') {
                $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
                $host = $serverName;
                if ($port > 0 && $port !== 80 && $port !== 443) {
                    $host .= ':' . $port;
                }
            } else {
                $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
            }
        }

        $rpId = strtolower((string)preg_replace('/:\d+$/', '', $host));
        if ($rpId === '' || !preg_match('/^[a-z0-9.-]+$/', $rpId)) {
            $rpId = 'localhost';
        }
        $isHttps = ($pubScheme !== '')
            ? ($pubScheme === 'https')
            : AuthSettings::isRequestHttps($projectRoot);
        $scheme = $isHttps ? 'https' : 'http';
        $defaultOrigin = ($pubScheme !== '' && $pubHostPort !== '')
            ? ($pubScheme . '://' . $pubHostPort)
            : ($scheme . '://' . $host);
        $origin = trim((string)($overrideOrigin ?: $defaultOrigin));
        return ['rp_id' => $rpId, 'rp_name' => 'Atelier WebOS', 'origin' => rtrim($origin, '/')];
    }

    // -------------------------------------------------------------------------
    // Minimal RFC 8949 CBOR Decoder (supports maps, arrays, bytes, strings, ints, bools)
    // -------------------------------------------------------------------------

    /**
     * Hardened RFC 8949 CBOR decoder (SEC-2026-M11):
     * - Rejects uint64 values with MSB set (signed negative int overflow DoS in 64-bit PHP)
     * - Caps recursion depth, total decoded items, string byte lengths & container entry counts
     * - Rejects duplicate map keys and non-scalar map keys
     *
     * @return mixed
     */
    public static function cborDecode(string $bytes, int &$offset = 0, int $depth = 0, int &$itemCount = 0) {
        if ($depth > self::MAX_CBOR_DEPTH) {
            throw new \RuntimeException('CBOR maximum nesting depth exceeded.');
        }
        if (++$itemCount > self::MAX_CBOR_ITEMS) {
            throw new \RuntimeException('CBOR maximum item count exceeded.');
        }
        $len = strlen($bytes);
        if ($offset < 0 || $offset >= $len) {
            throw new \RuntimeException('CBOR unexpected end of input.');
        }
        $initial = ord($bytes[$offset++]);
        $major = ($initial >> 5) & 0x07;
        $add = $initial & 0x1f;

        $readUint = static function (int $ai) use ($bytes, &$offset, $len): int {
            if ($ai < 24) return $ai;
            if ($ai === 24) {
                if (($len - $offset) < 1) throw new \RuntimeException('CBOR truncated uint8.');
                return ord($bytes[$offset++]);
            }
            if ($ai === 25) {
                if (($len - $offset) < 2) throw new \RuntimeException('CBOR truncated uint16.');
                $v = unpack('n', substr($bytes, $offset, 2))[1];
                $offset += 2;
                return (int)$v;
            }
            if ($ai === 26) {
                if (($len - $offset) < 4) throw new \RuntimeException('CBOR truncated uint32.');
                $v = unpack('N', substr($bytes, $offset, 4))[1];
                $offset += 4;
                return (int)$v;
            }
            if ($ai === 27) {
                if (($len - $offset) < 8) throw new \RuntimeException('CBOR truncated uint64.');
                // Reject uint64 >= 2^63 (would wrap to negative signed int in PHP)
                if (ord($bytes[$offset]) >= 0x80) {
                    throw new \RuntimeException('CBOR uint64 exceeds signed integer range.');
                }
                $v = unpack('J', substr($bytes, $offset, 8))[1];
                $offset += 8;
                $iv = (int)$v;
                if ($iv < 0) {
                    throw new \RuntimeException('CBOR uint64 negative overflow.');
                }
                return $iv;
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
                if ($n < 0 || $n > self::MAX_CBOR_STRING_BYTES || ($len - $offset) < $n) {
                    throw new \RuntimeException('CBOR invalid or truncated string/bytes length.');
                }
                $out = substr($bytes, $offset, $n);
                $offset += $n;
                return $out;
            case 4: // array
                $n = $readUint($add);
                if ($n < 0 || $n > self::MAX_CBOR_CONTAINER_LEN) {
                    throw new \RuntimeException('CBOR array length exceeds safety limit.');
                }
                $arr = [];
                for ($i = 0; $i < $n; $i++) {
                    $arr[] = self::cborDecode($bytes, $offset, $depth + 1, $itemCount);
                }
                return $arr;
            case 5: // map
                $n = $readUint($add);
                if ($n < 0 || $n > self::MAX_CBOR_CONTAINER_LEN) {
                    throw new \RuntimeException('CBOR map length exceeds safety limit.');
                }
                $map = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = self::cborDecode($bytes, $offset, $depth + 1, $itemCount);
                    if (!is_int($k) && !is_string($k)) {
                        throw new \RuntimeException('CBOR map key must be an integer or string.');
                    }
                    if (array_key_exists($k, $map)) {
                        throw new \RuntimeException('CBOR duplicate map key rejected.');
                    }
                    $v = self::cborDecode($bytes, $offset, $depth + 1, $itemCount);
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
     * Enforces strict `(crv, alg)` pairing, exact RFC 9053 coordinate lengths, and OpenSSL curve point validation (SEC-2026-M11).
     *
     * @return array{pem:string, alg:int, curve:string}
     */
    public static function coseEc2ToPem(array $cose, bool $enforceP384 = false): array {
        $kty = isset($cose[1]) && is_int($cose[1]) ? $cose[1] : 0;
        $alg = isset($cose[3]) && is_int($cose[3]) ? $cose[3] : 0;
        $crv = isset($cose[-1]) && is_int($cose[-1]) ? $cose[-1] : 0;
        $x = $cose[-2] ?? null;
        $y = $cose[-3] ?? null;

        if ($kty !== 2 || !isset(self::DER_EC_HEADERS[$crv]) || !is_string($x) || !is_string($y)) {
            throw new \RuntimeException('Unsupported COSE key type (EC2 P-384 / P-521 / P-256 required).');
        }

        $expectedAlg = ($crv === 2) ? self::COSE_ALG_ES384 : (($crv === 3) ? self::COSE_ALG_ES512 : self::COSE_ALG_ES256);
        if ($alg !== $expectedAlg) {
            throw new \RuntimeException('COSE public key algorithm is missing or does not match EC curve.');
        }
        if ($enforceP384 && ($crv === 1 || $alg === self::COSE_ALG_ES256)) {
            throw new \RuntimeException('Passkey curve P-256 (ES256) rejected by strict >=384-bit policy; use a P-384/P-521 authenticator.');
        }

        $coordLen = self::CURVE_COORD_LEN[$crv];
        if (strlen($x) !== $coordLen || strlen($y) !== $coordLen) {
            throw new \RuntimeException('COSE EC2 coordinate length does not match curve specification.');
        }

        $der = self::DER_EC_HEADERS[$crv] . $x . $y;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";

        if (function_exists('openssl_pkey_get_public')) {
            $pub = @openssl_pkey_get_public($pem);
            if ($pub === false) {
                throw new \RuntimeException('COSE EC2 public key failed cryptographic curve validation.');
            }
        }

        return [
            'pem'   => $pem,
            'alg'   => $alg,
            'curve' => self::CURVE_NAMES[$crv]
        ];
    }

    /**
     * SEC-2026-H02: Extracts the 16-byte FIDO2 AAGUID extension (`1.3.6.1.4.1.45724.1.1.4`)
     * from a parsed X.509 certificate or raw DER bytes (returns 32 lowercase hex chars, or null if absent).
     */
    private static function extractAaguidFromCert(array $certInfo, string $certDer): ?string {
        $extMap = is_array($certInfo['extensions'] ?? null) ? $certInfo['extensions'] : [];
        if (isset($extMap['1.3.6.1.4.1.45724.1.1.4']) && is_string($extMap['1.3.6.1.4.1.45724.1.1.4'])) {
            $val = $extMap['1.3.6.1.4.1.45724.1.1.4'];
            // ASN.1 OCTET STRING wrapping 16-byte AAGUID: 0x04 0x10 <16 bytes>
            if (strlen($val) === 18 && $val[0] === "\x04" && $val[1] === "\x10") {
                return strtolower(bin2hex(substr($val, 2, 16)));
            }
            if (strlen($val) === 16) {
                return strtolower(bin2hex($val));
            }
            // OpenSSL textual hex encoding (e.g. "DER:04:10:..." or "04:10:...")
            $hex = strtolower((string)preg_replace('/[^0-9a-f]/i', '', preg_replace('/^DER:/i', '', $val)));
            if (strlen($hex) === 36 && substr($hex, 0, 4) === '0410') {
                return substr($hex, 4, 32);
            }
            if (strlen($hex) === 32) {
                return $hex;
            }
        }
        // Fallback: direct DER scan for OID 1.3.6.1.4.1.45724.1.1.4 (\x06\x0b\x2b\x06\x01\x04\x01\x82\xe5\x1c\x01\x01\x04)
        $oidDer = "\x06\x0b\x2b\x06\x01\x04\x01\x82\xe5\x1c\x01\x01\x04";
        $pos = strpos($certDer, $oidDer);
        if ($pos !== false) {
            $tail = substr($certDer, $pos + strlen($oidDer), 28);
            // Optional critical BOOLEAN (\x01\x01\xff or \x01\x01\x00)
            $off = 0;
            if (strlen($tail) >= 3 && $tail[0] === "\x01" && $tail[1] === "\x01") {
                $off = 3;
            }
            if (strlen($tail) >= $off + 20
                && $tail[$off] === "\x04" && $tail[$off + 1] === "\x12"
                && $tail[$off + 2] === "\x04" && $tail[$off + 3] === "\x10") {
                return strtolower(bin2hex(substr($tail, $off + 4, 16)));
            }
        }
        return null;
    }

    /**
     * Parses BasicConstraints `pathlen:N` constraint (returns null if unconstrained).
     */
    private static function extractBasicConstraintsPathLen(array $certInfo): ?int {
        $bc = (string)($certInfo['extensions']['basicConstraints'] ?? '');
        if (preg_match('/\bpathlen\s*:\s*(\d+)\b/i', $bc, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    /**
     * Normalizes an OpenSSL X.509 issuer/subject DN array for deterministic comparison.
     *
     * @param mixed $a
     * @param mixed $b
     */
    private static function dnEquals($a, $b): bool {
        if (!is_array($a) || !is_array($b) || empty($a) || count($a) !== count($b)) {
            return false;
        }
        ksort($a);
        ksort($b);
        return $a === $b;
    }

    /**
     * SEC-2026-H02: Full W3C WebAuthn §8.2.1 packed attestation verification:
     *   - Verifies leaf cert X.509 v3, validity window, BasicConstraints CA:FALSE
     *   - Verifies exact COSE `alg` <-> leaf EC curve correspondence + `webauthn_enforce_p384`
     *   - Verifies ECDSA attestation signature over `authData || SHA-256(clientDataJSON)`
     *   - Verifies FIDO AAGUID extension (`1.3.6.1.4.1.45724.1.1.4`) matches `authData` AAGUID & optional allowlist
     *   - Verifies full X.509 chain (dates, CA:TRUE, keyUsage, pathlen, issuer/subject, signatures) to a pinned Root CA
     */
    private static function verifyPackedAttestation(
        string $root,
        string $authData,
        string $clientDataBin,
        array $attStmt,
        string $aaguid,
        array $hardPol
    ): array {
        if (!function_exists('openssl_x509_read')
            || !function_exists('openssl_x509_parse')
            || !function_exists('openssl_x509_verify')
            || !function_exists('openssl_pkey_get_public')
            || !function_exists('openssl_pkey_get_details')
            || !function_exists('openssl_verify')) {
            return ['ok' => false, 'status' => 500, 'error' => 'OpenSSL X.509 verification functions are required for hardware attestation.'];
        }

        if (empty($attStmt['sig']) || !is_string($attStmt['sig'])
            || empty($attStmt['x5c']) || !is_array($attStmt['x5c'])
            || count($attStmt['x5c']) > 6) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation statement (sig + x5c certificate chain) is missing or invalid.'];
        }
        if (!isset($attStmt['alg']) || !is_int($attStmt['alg'])) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation statement is missing an explicit integer COSE algorithm (alg).'];
        }

        $x5cDerList = [];
        foreach ($attStmt['x5c'] as $derItem) {
            if (!is_string($derItem) || $derItem === '') {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation x5c chain contains an invalid certificate entry.'];
            }
            $x5cDerList[] = $derItem;
        }

        // 1. Load pinned trusted Root CAs (fail-closed if none configured)
        $pinnedPems = HardeningService::parseTrustedCaPems((string)($hardPol['webauthn_trusted_ca_pems'] ?? ''));
        if ($pinnedPems === null || empty($pinnedPems)) {
            AuditLogger::log($root, 'webauthn_attestation_rejected', 'no_trusted_ca', 'blocked');
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation requires at least one pinned trusted root CA certificate configured in Hardening Policy.'];
        }

        $now = time();
        $validRoots = [];
        foreach ($pinnedPems as $rootPem) {
            $rootRes = @openssl_x509_read($rootPem);
            if ($rootRes === false) continue;
            $rootInfo = @openssl_x509_parse($rootRes);
            if (!is_array($rootInfo)) continue;
            $vf = (int)($rootInfo['validFrom_time_t'] ?? 0);
            $vt = (int)($rootInfo['validTo_time_t'] ?? 0);
            if ($vf <= 0 || $vt <= 0 || $now < $vf || $now > $vt) continue;
            $bc = (string)($rootInfo['extensions']['basicConstraints'] ?? '');
            if (!preg_match('/\bCA\s*:\s*TRUE\b/i', $bc)) continue;
            $ku = (string)($rootInfo['extensions']['keyUsage'] ?? '');
            if ($ku !== '' && stripos($ku, 'Certificate Sign') === false) continue;
            $rootPub = @openssl_pkey_get_public($rootPem);
            if ($rootPub === false) continue;
            $validRoots[] = [
                'pem'     => $rootPem,
                'info'    => $rootInfo,
                'pub'     => $rootPub,
                'pathlen' => self::extractBasicConstraintsPathLen($rootInfo)
            ];
        }
        if (empty($validRoots)) {
            AuditLogger::log($root, 'webauthn_attestation_rejected', 'expired_or_invalid_root_ca', 'blocked');
            return ['ok' => false, 'status' => 400, 'error' => 'No currently valid pinned trusted root CA certificates are available for hardware attestation.'];
        }

        // 2. Validate leaf attestation certificate (`x5c[0]`) per W3C WebAuthn §8.2.1
        $derToPem = static function (string $der): string {
            return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
        };
        $leafDer = $x5cDerList[0];
        $leafPem = $derToPem($leafDer);
        $leafX509 = @openssl_x509_read($leafPem);
        if ($leafX509 === false) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate failed X.509 parsing.'];
        }
        $leafInfo = @openssl_x509_parse($leafX509);
        if (!is_array($leafInfo)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate metadata could not be parsed.'];
        }
        if ((int)($leafInfo['version'] ?? -1) !== 2) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate must be X.509 v3.'];
        }
        $leafFrom = (int)($leafInfo['validFrom_time_t'] ?? 0);
        $leafTo = (int)($leafInfo['validTo_time_t'] ?? 0);
        if ($leafFrom <= 0 || $leafTo <= 0 || $now < $leafFrom || $now > $leafTo) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate is expired or not yet valid.'];
        }
        $leafBc = (string)($leafInfo['extensions']['basicConstraints'] ?? '');
        if ($leafBc === '' || preg_match('/\bCA\s*:\s*TRUE\b/i', $leafBc) || !preg_match('/\bCA\s*:\s*FALSE\b/i', $leafBc)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate must declare BasicConstraints CA:FALSE.'];
        }

        // 3. Verify strict `alg` <-> leaf public key curve correspondence & `webauthn_enforce_p384`
        $enforceP384 = !empty($hardPol['webauthn_enforce_p384']);
        $attAlg = (int)$attStmt['alg'];
        $algSpec = [
            self::COSE_ALG_ES256 => ['curve' => 'prime256v1', 'bits' => 256, 'ssl' => OPENSSL_ALGO_SHA256],
            self::COSE_ALG_ES384 => ['curve' => 'secp384r1',  'bits' => 384, 'ssl' => OPENSSL_ALGO_SHA384],
            self::COSE_ALG_ES512 => ['curve' => 'secp521r1',  'bits' => 521, 'ssl' => OPENSSL_ALGO_SHA512]
        ];
        if (!isset($algSpec[$attAlg])) {
            return ['ok' => false, 'status' => 400, 'error' => "Unsupported hardware attestation signature algorithm ({$attAlg})."];
        }
        if ($enforceP384 && $attAlg === self::COSE_ALG_ES256) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation algorithm ES256 / P-256 rejected by strict >=384-bit policy.'];
        }
        $leafPub = @openssl_pkey_get_public($leafPem);
        if ($leafPub === false) {
            return ['ok' => false, 'status' => 400, 'error' => 'Unable to extract public key from hardware attestation leaf certificate.'];
        }
        $leafPubDet = @openssl_pkey_get_details($leafPub);
        if (!is_array($leafPubDet) || ($leafPubDet['type'] ?? -1) !== OPENSSL_KEYTYPE_EC) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate public key must be an EC key matching attStmt.alg.'];
        }
        $leafCurve = (string)($leafPubDet['ec']['curve_name'] ?? '');
        $leafBits = (int)($leafPubDet['bits'] ?? 0);
        if ($leafCurve !== $algSpec[$attAlg]['curve'] && $leafBits !== $algSpec[$attAlg]['bits']) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate EC curve does not match attStmt.alg.'];
        }
        if ($enforceP384 && $leafBits < 384) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation leaf certificate curve is below the 384-bit minimum policy.'];
        }

        // 4. Verify AAGUID extension (`1.3.6.1.4.1.45724.1.1.4`) matches `authData` AAGUID & optional allowlist
        $normAaguid = strtolower($aaguid);
        $certAaguid = self::extractAaguidFromCert($leafInfo, $leafDer);
        if ($certAaguid !== null && !hash_equals($certAaguid, $normAaguid)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate AAGUID extension does not match authenticator data AAGUID.'];
        }
        $allowedAaguids = is_array($hardPol['webauthn_allowed_aaguids'] ?? null) ? $hardPol['webauthn_allowed_aaguids'] : [];
        if (!empty($allowedAaguids)) {
            if ($normAaguid === str_repeat('0', 32) || !in_array($normAaguid, $allowedAaguids, true)) {
                return ['ok' => false, 'status' => 400, 'error' => 'Authenticator AAGUID is not permitted by instance hardware attestation allowlist.'];
            }
        }

        // 5. Verify packed attestation cryptographic signature over authData || SHA-256(clientDataJSON)
        $attSigned = $authData . hash('sha256', $clientDataBin, true);
        if (@openssl_verify($attSigned, (string)$attStmt['sig'], $leafPub, $algSpec[$attAlg]['ssl']) !== 1) {
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation cryptographic signature verification failed.'];
        }

        // 6. Verify full X.509 certificate chain up to a pinned trusted Root CA (rejects self-signed & unanchored certs)
        $seenFps = [hash('sha256', $leafDer) => true];
        $curPem = $leafPem;
        $curInfo = $leafInfo;
        $chainAnchored = false;
        $chainLen = count($x5cDerList);

        for ($hop = 0; $hop < $chainLen; $hop++) {
            // Check if current certificate is signed directly by any valid pinned Root CA
            foreach ($validRoots as $rootEntry) {
                if (!self::dnEquals($curInfo['issuer'] ?? null, $rootEntry['info']['subject'] ?? null)) {
                    continue;
                }
                if ($rootEntry['pathlen'] !== null && $hop > $rootEntry['pathlen']) {
                    continue;
                }
                if (@openssl_x509_verify($curPem, $rootEntry['pub']) === 1) {
                    $chainAnchored = true;
                    break 2;
                }
            }

            $nextIdx = $hop + 1;
            if ($nextIdx >= $chainLen) {
                break;
            }

            $nextDer = $x5cDerList[$nextIdx];
            $nextFp = hash('sha256', $nextDer);
            if (isset($seenFps[$nextFp])) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate chain contains a cycle.'];
            }
            $seenFps[$nextFp] = true;

            $nextPem = $derToPem($nextDer);
            $nextX509 = @openssl_x509_read($nextPem);
            if ($nextX509 === false) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation intermediate certificate failed X.509 parsing.'];
            }
            $nextInfo = @openssl_x509_parse($nextX509);
            if (!is_array($nextInfo)) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation intermediate certificate metadata could not be parsed.'];
            }
            $nextFrom = (int)($nextInfo['validFrom_time_t'] ?? 0);
            $nextTo = (int)($nextInfo['validTo_time_t'] ?? 0);
            if ($nextFrom <= 0 || $nextTo <= 0 || $now < $nextFrom || $now > $nextTo) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation intermediate certificate is expired or not yet valid.'];
            }
            $nextBc = (string)($nextInfo['extensions']['basicConstraints'] ?? '');
            if (!preg_match('/\bCA\s*:\s*TRUE\b/i', $nextBc)) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation intermediate certificate must declare BasicConstraints CA:TRUE.'];
            }
            $nextKu = (string)($nextInfo['extensions']['keyUsage'] ?? '');
            if ($nextKu !== '' && stripos($nextKu, 'Certificate Sign') === false) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation intermediate certificate lacks keyCertSign usage.'];
            }
            $nextPathLen = self::extractBasicConstraintsPathLen($nextInfo);
            if ($nextPathLen !== null && $hop > $nextPathLen) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate chain violates BasicConstraints pathlen constraint.'];
            }
            if (!self::dnEquals($curInfo['issuer'] ?? null, $nextInfo['subject'] ?? null)) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate chain issuer/subject mismatch.'];
            }
            $nextPub = @openssl_pkey_get_public($nextPem);
            if ($nextPub === false || @openssl_x509_verify($curPem, $nextPub) !== 1) {
                return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate chain signature verification failed.'];
            }

            $curPem = $nextPem;
            $curInfo = $nextInfo;
        }

        if (!$chainAnchored) {
            AuditLogger::log($root, 'webauthn_attestation_rejected', 'untrusted_chain', 'blocked', [
                'aaguid' => $normAaguid
            ]);
            return ['ok' => false, 'status' => 400, 'error' => 'Hardware attestation certificate chain does not anchor to any pinned trusted root CA.'];
        }

        return ['ok' => true];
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
        $rp = self::resolveRpInfo($rpIdOverride, $originOverride, $root);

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
            || rtrim((string)($clientData['origin'] ?? ''), '/') !== rtrim((string)$pending['origin'], '/')
            || (array_key_exists('crossOrigin', $clientData) && $clientData['crossOrigin'] !== false)) {
            return ['success' => false, 'status' => 400, 'error' => 'WebAuthn clientDataJSON verification failed (type/challenge/origin/crossOrigin mismatch).'];
        }

        try {
            $off = 0;
            $attestObj = self::cborDecode($attestBin, $off);
            if (!is_array($attestObj) || !isset($attestObj['authData']) || !is_string($attestObj['authData'])) {
                throw new \RuntimeException('Missing authData in attestationObject.');
            }
            $hardPol = HardeningService::getPolicy($root);
            $fmt = (string)($attestObj['fmt'] ?? 'none');
            $requireAttest = !empty($hardPol['webauthn_require_attestation']);
            if ($requireAttest) {
                // Security (AUD-2026-22 + SEC-2026-H02): Only accept attestation formats whose full chain & signature are verified
                if ($fmt !== 'packed') {
                    return ['success' => false, 'status' => 400, 'error' => "Hardware attestation format '{$fmt}' is not accepted (verified 'packed' attestation required by hardening policy)."];
                }
                if (!is_array($attestObj['attStmt'] ?? null)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Hardware attestation statement (sig + x5c certificate) is missing or invalid.'];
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

            if ($requireAttest) {
                $attCheck = self::verifyPackedAttestation($root, $authData, $clientDataBin, (array)$attestObj['attStmt'], $aaguid, $hardPol);
                if (empty($attCheck['ok'])) {
                    return [
                        'success' => false,
                        'status'  => (int)($attCheck['status'] ?? 400),
                        'error'   => (string)($attCheck['error'] ?? 'Hardware attestation verification failed.')
                    ];
                }
            }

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
        $rp = self::resolveRpInfo($rpIdOverride, $originOverride, $root);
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
            || rtrim((string)($clientData['origin'] ?? ''), '/') !== rtrim((string)$pending['origin'], '/')
            || (array_key_exists('crossOrigin', $clientData) && $clientData['crossOrigin'] !== false)) {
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
        $storedCurve = (string)($meta['curve'] ?? '');
        // SEC-2026-M11: Enforce >=384-bit curve policy at authentication time too (blocks legacy P-256 passkeys once policy is enabled)
        if (!empty($hardPol['webauthn_enforce_p384'])
            && ($alg === self::COSE_ALG_ES256
                || !in_array($alg, [self::COSE_ALG_ES384, self::COSE_ALG_ES512], true)
                || !in_array($storedCurve, ['P-384', 'P-521'], true))) {
            AuditLogger::log($root, 'webauthn_p384_policy_rejected_login', (string)($meta['username'] ?? ''), 'blocked', [
                'alg'   => $alg,
                'curve' => $storedCurve
            ]);
            return ['success' => false, 'status' => 403, 'error' => 'Passkey curve rejected by strict >=384-bit policy; re-enroll a P-384/P-521 authenticator.'];
        }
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
