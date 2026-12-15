<?php
/**
 * Atelier by GallusTech - Confidential Computing & GPU TEE Remote Attestation Service (Phase J, Lot 2)
 *
 * Verifies remote attestation evidence from sovereign Confidential Computing AI enclaves:
 *   - NVIDIA H100 / H200 / B200 Confidential Computing (NRAS / RFC 9334 EAT JWT)
 *   - AMD SEV-SNP & Intel TDX attestation tokens / signed JSON evidence reports
 *
 * Security invariants:
 *   - Level-5 / CNSA 2.0 floor: ONLY >= 384-bit asymmetric signature algorithms
 *     (ES384, ES512, RS384, RS512, PS384, PS512). Strictly rejects `none`, `HS*`, `ES256`, `RS256`, P-256.
 *   - Fresh 256-bit nonce challenge binding on live probes to prevent replay attacks.
 *   - Strict anti-SSRF URL validation via LlmGateway::validateEndpointUrl().
 *   - Rejects enclaves with debug mode enabled or failed secure-boot / measurement checks.
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\AI\LlmGateway;
use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Config\ConfigStore;

class TeeAttestationService {

    // AUD-J-19: Only genuinely OpenSSL-verifiable >=384-bit asymmetric algorithms (PSS is not supported by openssl_verify)
    public const ALLOWED_JWS_ALGS = ['ES384', 'ES512', 'RS384', 'RS512'];
    private const MAX_ATTESTATION_TTL_SECONDS = 2592000; // 30 days hard ceiling

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', ConfigStore::resolveRoot($projectRoot)), '/');
    }

    private static function getStoragePath(string $root): string {
        $dir = ConfigStore::getStorageDir($root);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir . '/tee_attestations.json';
    }

    /**
     * @return string|false
     */
    private static function b64uDecode(string $data) {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }

    private static function derLength(int $len): string {
        if ($len < 0x80) return chr($len);
        $bytes = '';
        while ($len > 0) {
            $bytes = chr($len & 0xff) . $bytes;
            $len >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derInteger(string $bin): string {
        $bin = ltrim($bin, "\x00");
        if ($bin === '') $bin = "\x00";
        if ((ord($bin[0]) & 0x80) !== 0) {
            $bin = "\x00" . $bin;
        }
        return "\x02" . self::derLength(strlen($bin)) . $bin;
    }

    /**
     * Converts raw IEEE P1363 ECDSA signature (R || S) used in JWS ES384/ES512 to OpenSSL ASN.1 DER.
     */
    public static function jwsEcdsaToDer(string $rawSig, string $alg): ?string {
        $coordLen = ($alg === 'ES512') ? 66 : 48;
        if (strlen($rawSig) !== ($coordLen * 2)) {
            // Also accept already-DER encoded signatures if caller passed DER
            if (strlen($rawSig) >= 8 && ord($rawSig[0]) === 0x30) {
                return $rawSig;
            }
            return null;
        }
        $r = substr($rawSig, 0, $coordLen);
        $s = substr($rawSig, $coordLen, $coordLen);
        $seq = self::derInteger($r) . self::derInteger($s);
        return "\x30" . self::derLength(strlen($seq)) . $seq;
    }

    /**
     * Converts an EC JWK (`P-384` or `P-521`) to a SubjectPublicKeyInfo PEM string.
     * Strictly rejects weak curves such as `P-256`.
     */
    public static function ecJwkToPem(array $jwk): ?string {
        if (($jwk['kty'] ?? '') !== 'EC') return null;
        $crv = (string)($jwk['crv'] ?? '');
        // OIDs: id-ecPublicKey (1.2.840.10045.2.1), secp384r1 (1.3.132.0.34), secp521r1 (1.3.132.0.35)
        if ($crv === 'P-384') {
            $coordLen = 48;
            $curveOid = "\x06\x05\x2b\x81\x04\x00\x22";
        } elseif ($crv === 'P-521') {
            $coordLen = 66;
            $curveOid = "\x06\x05\x2b\x81\x04\x00\x23";
        } else {
            return null; // Reject P-256 and unknown curves
        }

        $x = self::b64uDecode((string)($jwk['x'] ?? ''));
        $y = self::b64uDecode((string)($jwk['y'] ?? ''));
        if ($x === false || $y === false || strlen($x) > $coordLen || strlen($y) > $coordLen) {
            return null;
        }
        $x = str_pad($x, $coordLen, "\x00", STR_PAD_LEFT);
        $y = str_pad($y, $coordLen, "\x00", STR_PAD_LEFT);

        $algIdInner = "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01" . $curveOid;
        $algId = "\x30" . self::derLength(strlen($algIdInner)) . $algIdInner;
        $point = "\x00\x04" . $x . $y; // 0 unused bits + 0x04 uncompressed point
        $bitStr = "\x03" . self::derLength(strlen($point)) . $point;
        $spki = "\x30" . self::derLength(strlen($algId . $bitStr)) . $algId . $bitStr;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Resolves a PEM public key from either PEM string, JSON JWK, or JWKS `{keys: [...]}`.
     * Enforces >= 384-bit EC or >= 3072-bit RSA key strength floor.
     *
     * @param mixed $rawKey
     */
    private static function resolveAndValidatePublicKey($rawKey, string $kid = ''): array {
        $pem = '';
        if (is_array($rawKey)) {
            if (isset($rawKey['keys']) && is_array($rawKey['keys'])) {
                $picked = null;
                foreach ($rawKey['keys'] as $k) {
                    if (!is_array($k)) continue;
                    if ($kid !== '') {
                        if ((string)($k['kid'] ?? '') === $kid) {
                            $picked = $k;
                            break;
                        }
                    } elseif ($picked === null) {
                        $picked = $k;
                    }
                }
                if ($picked === null) {
                    return ['ok' => false, 'code' => 'tee_invalid_key', 'error' => $kid !== '' ? "No matching kid '{$kid}' found in JWKS." : 'No usable key found in JWKS.'];
                }
                $rawKey = $picked;
            }
            $converted = self::ecJwkToPem($rawKey);
            if ($converted === null) {
                return ['ok' => false, 'code' => 'tee_weak_or_unsupported_key', 'error' => 'Unsupported or weak JWK (only EC P-384 / P-521 or PEM >= 3072-bit RSA accepted).'];
            }
            $pem = $converted;
        } else {
            $str = trim((string)$rawKey);
            if ($str === '') {
                return ['ok' => false, 'code' => 'tee_missing_key', 'error' => 'Attestation public key (PEM or JWK) is required for cryptographic verification.'];
            }
            if ($str[0] === '{') {
                $decoded = @json_decode($str, true);
                if (is_array($decoded)) {
                    return self::resolveAndValidatePublicKey($decoded, $kid);
                }
            }
            $pem = $str;
        }

        if (!function_exists('openssl_pkey_get_public')) {
            return ['ok' => false, 'code' => 'openssl_unavailable', 'error' => 'OpenSSL extension is required for TEE attestation verification.'];
        }
        $pub = @openssl_pkey_get_public($pem);
        if (!$pub) {
            return ['ok' => false, 'code' => 'tee_invalid_key', 'error' => 'Invalid attestation public key PEM.'];
        }
        $det = @openssl_pkey_get_details($pub);
        if (!is_array($det)) {
            return ['ok' => false, 'code' => 'tee_invalid_key', 'error' => 'Unable to inspect attestation public key details.'];
        }
        $type = (int)($det['type'] ?? -1);
        $bits = (int)($det['bits'] ?? 0);
        if ($type === OPENSSL_KEYTYPE_EC) {
            $curve = strtolower((string)($det['ec']['curve_name'] ?? ''));
            // SEC-2026-M12: Strict CNSA 2.0 curve allowlist (secp384r1 / secp521r1 only)
            if ($bits < 384 || !in_array($curve, ['secp384r1', 'secp521r1'], true)) {
                return ['ok' => false, 'code' => 'tee_weak_key_rejected', 'error' => 'Weak or unsupported EC attestation curve rejected (only secp384r1 / secp521r1 allowed under CNSA 2.0 floor).'];
            }
        } elseif ($type === OPENSSL_KEYTYPE_RSA) {
            if ($bits < 3072) {
                return ['ok' => false, 'code' => 'tee_weak_key_rejected', 'error' => 'Weak RSA attestation key rejected (< 3072 bits).'];
            }
        } else {
            return ['ok' => false, 'code' => 'tee_unsupported_key', 'error' => 'Unsupported attestation key type.'];
        }

        return ['ok' => true, 'key' => $pub, 'bits' => $bits, 'type' => $type];
    }

    private static function normalizeDomainHost(string $raw): string {
        $s = strtolower(trim($raw));
        if ($s === '') return '';
        if (strpos($s, '://') !== false) {
            $p = @parse_url($s);
            $s = strtolower(trim((string)($p['host'] ?? ''), '[]'));
        } else {
            $s = preg_replace('#[:/].*$#', '', $s);
        }
        return preg_match('/^[a-z0-9.-]+$/', (string)$s) ? (string)$s : '';
    }

    private static function inferTeeType(array $claims): string {
        $explicit = strtolower(trim((string)($claims['tee_type'] ?? '')));
        if (in_array($explicit, ['nvidia_cc', 'amd_sev_snp', 'intel_tdx', 'hybrid_cpu_gpu'], true)) {
            return $explicit;
        }
        $hw = strtoupper(trim((string)($claims['hwmodel'] ?? ($claims['x-nvidia-gpu-arch'] ?? ($claims['gpu_model'] ?? '')))));
        $hasNvidia = ($hw !== '' && preg_match('/(H100|H200|B100|B200|HOPPER|BLACKWELL|NVIDIA)/i', $hw))
            || isset($claims['x-nvidia-gpu-arch']) || isset($claims['x-nvidia-gpu-driver-rim']);
        $hasSev = stripos($hw, 'SEV') !== false || isset($claims['sevsnp_measurement']) || stripos((string)($claims['eat_profile'] ?? ''), 'sev') !== false;
        $hasTdx = stripos($hw, 'TDX') !== false || isset($claims['mrtd']) || stripos((string)($claims['eat_profile'] ?? ''), 'tdx') !== false;
        if ($hasNvidia && ($hasSev || $hasTdx)) return 'hybrid_cpu_gpu';
        if ($hasNvidia) return 'nvidia_cc';
        if ($hasSev) return 'amd_sev_snp';
        if ($hasTdx) return 'intel_tdx';
        return 'confidential_tee';
    }

    private static function extractMeasurement(array $claims): string {
        foreach (['measurement_sha384', 'x-nvidia-gpu-driver-rim', 'sevsnp_measurement', 'mrtd', 'measurement'] as $k) {
            if (!empty($claims[$k]) && is_string($claims[$k])) {
                return strtolower(trim($claims[$k]));
            }
        }
        if (isset($claims['submods']) && is_array($claims['submods'])) {
            foreach ($claims['submods'] as $sub) {
                if (is_array($sub)) {
                    $m = self::extractMeasurement($sub);
                    if ($m !== '') return $m;
                }
            }
        }
        return '';
    }

    /**
     * Verifies an EAT / NVIDIA NRAS JWT attestation token (or signed JSON report) cryptographically
     * and persists the verified enclave record for the target sovereign AI domain.
     */
    public static function verifyAttestationToken(string $projectRoot, array $input, bool $persist = true, string $trustMode = 'pinned_root'): array {
        $root = self::normalizeRoot($projectRoot);
        $domain = self::normalizeDomainHost((string)($input['domain'] ?? ($input['endpoint'] ?? '')));
        if ($domain === '') {
            return ['success' => false, 'status' => 400, 'code' => 'tee_invalid_domain', 'error' => 'Valid sovereign enclave domain or endpoint URL is required.'];
        }

        $token = trim((string)($input['token'] ?? ($input['attestation_token'] ?? '')));
        $publicKeyInput = $input['public_key_pem'] ?? ($input['public_key'] ?? ($input['jwk'] ?? ''));
        $expectedNonce = trim((string)($input['expected_nonce'] ?? ''));
        $expectedMeas = strtolower(trim((string)($input['expected_measurement_sha384'] ?? '')));

        if ($token === '') {
            return ['success' => false, 'status' => 400, 'code' => 'tee_missing_token', 'error' => 'Attestation EAT/JWT token is required.'];
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_malformed_jwt', 'error' => 'Malformed EAT/JWT token (expected header.payload.signature).'];
        }

        $hdrJson = self::b64uDecode($parts[0]);
        $payJson = self::b64uDecode($parts[1]);
        $sigRaw = self::b64uDecode($parts[2]);
        if ($hdrJson === false || $payJson === false || $sigRaw === false || $sigRaw === '') {
            return ['success' => false, 'status' => 400, 'code' => 'tee_malformed_jwt', 'error' => 'Invalid base64url encoding in EAT/JWT token.'];
        }

        $header = @json_decode($hdrJson, true);
        $claims = @json_decode($payJson, true);
        if (!is_array($header) || !is_array($claims)) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_malformed_jwt', 'error' => 'Invalid JSON in EAT/JWT header or claims.'];
        }

        $alg = strtoupper(trim((string)($header['alg'] ?? '')));
        if (!in_array($alg, self::ALLOWED_JWS_ALGS, true)) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'weak_alg', 'alg' => $alg]);
            return [
                'success' => false,
                'status'  => 400,
                'code'    => 'weak_attestation_alg',
                'error'   => "Attestation algorithm '{$alg}' rejected. Only >= 384-bit asymmetric algorithms (ES384, ES512, RS384, RS512, PS384, PS512) are allowed."
            ];
        }

        $kid = (string)($header['kid'] ?? '');
        $keyRes = self::resolveAndValidatePublicKey($publicKeyInput, $kid);
        if (empty($keyRes['ok'])) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => $keyRes['code'] ?? 'invalid_key']);
            return ['success' => false, 'status' => 400, 'code' => (string)$keyRes['code'], 'error' => (string)$keyRes['error']];
        }

        // AUD-J-19: Strictly bind JWS algorithm family & bit strength to the validated public key
        $keyType = (int)($keyRes['type'] ?? -1);
        $keyBits = (int)($keyRes['bits'] ?? 0);
        if ($alg === 'ES384' && ($keyType !== OPENSSL_KEYTYPE_EC || $keyBits !== 384)) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_alg_key_mismatch', 'error' => 'Algorithm ES384 requires an EC P-384 public key.'];
        }
        if ($alg === 'ES512' && ($keyType !== OPENSSL_KEYTYPE_EC || $keyBits < 521)) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_alg_key_mismatch', 'error' => 'Algorithm ES512 requires an EC P-521 public key.'];
        }
        if (($alg === 'RS384' || $alg === 'RS512') && ($keyType !== OPENSSL_KEYTYPE_RSA || $keyBits < 3072)) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_alg_key_mismatch', 'error' => "Algorithm {$alg} requires an RSA >= 3072-bit public key."];
        }

        $signingInput = $parts[0] . '.' . $parts[1];
        $opensslAlg = (substr($alg, -3) === '512') ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA384;
        $sigToVerify = $sigRaw;
        if (strpos($alg, 'ES') === 0) {
            $der = self::jwsEcdsaToDer($sigRaw, $alg);
            if ($der === null) {
                return ['success' => false, 'status' => 400, 'code' => 'tee_invalid_signature', 'error' => 'Invalid ECDSA signature length for ' . $alg . '.'];
            }
            $sigToVerify = $der;
        }

        $sigOk = @openssl_verify($signingInput, $sigToVerify, $keyRes['key'], $opensslAlg);
        if ($sigOk !== 1) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'invalid_signature', 'alg' => $alg]);
            return ['success' => false, 'status' => 400, 'code' => 'tee_invalid_signature', 'error' => 'Cryptographic signature verification failed on TEE attestation token.'];
        }

        // Temporal freshness checks (fail-closed on missing exp — AUD-2026-13)
        $now = time();
        if (!isset($claims['exp']) || !is_numeric($claims['exp'])) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_missing_exp', 'error' => 'TEE attestation token must include a numeric exp claim.'];
        }
        if (((int)$claims['exp'] + 60) < $now) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_token_expired', 'error' => 'TEE attestation token has expired.'];
        }
        if (isset($claims['nbf']) && is_numeric($claims['nbf']) && ((int)$claims['nbf'] - 60) > $now) {
            return ['success' => false, 'status' => 400, 'code' => 'tee_token_not_yet_valid', 'error' => 'TEE attestation token is not valid yet (nbf).'];
        }

        // Domain binding check when token declares `aud` (prevents cross-domain relay of attested tokens)
        if (!empty($claims['aud'])) {
            $audList = is_array($claims['aud']) ? $claims['aud'] : [$claims['aud']];
            $audMatched = false;
            foreach ($audList as $a) {
                $aHost = self::normalizeDomainHost((string)$a);
                if ($aHost !== '' && $aHost === $domain) {
                    $audMatched = true;
                    break;
                }
            }
            if (!$audMatched) {
                AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'aud_domain_mismatch']);
                return ['success' => false, 'status' => 400, 'code' => 'tee_domain_mismatch', 'error' => 'TEE attestation aud claim does not match target enclave domain.'];
            }
        }

        // Nonce anti-replay check
        $tokenNonce = (string)($claims['eat_nonce'] ?? ($claims['nonce'] ?? ''));
        if ($expectedNonce !== '' && ($tokenNonce === '' || !hash_equals($expectedNonce, $tokenNonce))) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'nonce_mismatch']);
            return ['success' => false, 'status' => 400, 'code' => 'tee_nonce_mismatch', 'error' => 'TEE attestation nonce mismatch (possible replay attack).'];
        }

        // Security posture claims (AUD-2026-13 + SEC-2026-M12):
        // - Strict boolean checks (`!== true`, never truthy string "false")
        // - Validate EVERY submod independently (no cross-submod piggybacking)
        // - Enforce `$hasMeasOk` whenever measurement verification / NVIDIA NRAS / submod measurement is present
        $checkLocalNode = static function (array $node): array {
            $dbgOk = false;
            $secBootOk = false;
            $measOk = false;
            if (array_key_exists('dbgstat', $node)) {
                if (!is_string($node['dbgstat']) || strtolower(trim($node['dbgstat'])) !== 'disabled') {
                    return ['err' => ['code' => 'tee_debug_enabled', 'error' => 'TEE enclave rejected: hardware debug mode is enabled (dbgstat != disabled).']];
                }
                $dbgOk = true;
            }
            if (array_key_exists('debug_disabled', $node)) {
                if ($node['debug_disabled'] !== true) {
                    return ['err' => ['code' => 'tee_debug_enabled', 'error' => 'TEE enclave rejected: debug_disabled must be strictly boolean true.']];
                }
                $dbgOk = true;
            }
            if (array_key_exists('secboot', $node)) {
                if ($node['secboot'] !== true) {
                    return ['err' => ['code' => 'tee_secboot_failed', 'error' => 'TEE enclave rejected: hardware secure boot must be strictly boolean true.']];
                }
                $secBootOk = true;
            }
            if (array_key_exists('measres', $node)) {
                if (!is_string($node['measres']) || strtolower(trim($node['measres'])) !== 'success') {
                    return ['err' => ['code' => 'tee_measurement_failed', 'error' => 'TEE enclave rejected: remote attestation measurement status is not success.']];
                }
                $measOk = true;
            }
            return ['err' => null, 'dbg' => $dbgOk, 'secboot' => $secBootOk, 'meas' => $measOk];
        };

        $validateTree = static function (array $node, bool $parentDbg, bool $parentSecBoot, bool $requireMeas, int $depth = 0) use (&$validateTree, $checkLocalNode): array {
            if ($depth > 8) {
                return ['err' => ['code' => 'tee_invalid_submods', 'error' => 'TEE attestation submods nesting depth exceeded.']];
            }
            $loc = $checkLocalNode($node);
            if ($loc['err'] !== null) {
                return ['err' => $loc['err']];
            }
            $effDbg = $parentDbg || $loc['dbg'];
            $effSecBoot = $parentSecBoot || $loc['secboot'];
            $effMeas = $loc['meas'];

            if (array_key_exists('submods', $node)) {
                if (!is_array($node['submods']) || empty($node['submods'])) {
                    return ['err' => ['code' => 'tee_invalid_submods', 'error' => 'TEE attestation submods claim must be a non-empty object.']];
                }
                $allSubMeas = true;
                foreach ($node['submods'] as $sub) {
                    if (!is_array($sub)) {
                        return ['err' => ['code' => 'tee_invalid_submods', 'error' => 'TEE attestation submod entry must be an object.']];
                    }
                    $subNeedMeas = $requireMeas || array_key_exists('measres', $sub) || isset($sub['x-nvidia-gpu-arch']) || isset($sub['x-nvidia-gpu-driver-rim']);
                    $sr = $validateTree($sub, $effDbg, $effSecBoot, $subNeedMeas, $depth + 1);
                    if ($sr['err'] !== null) {
                        return ['err' => $sr['err']];
                    }
                    if (!$sr['dbg'] || !$sr['secboot']) {
                        return ['err' => ['code' => 'tee_incomplete_posture', 'error' => 'Every TEE submod must explicitly attest debug-disabled and secboot=true.']];
                    }
                    if ($subNeedMeas && !$sr['meas']) {
                        return ['err' => ['code' => 'tee_measurement_failed', 'error' => 'Every measured TEE submod must attest measres=success.']];
                    }
                    $allSubMeas = $allSubMeas && !empty($sr['meas']);
                }
                return ['err' => null, 'dbg' => true, 'secboot' => true, 'meas' => ($effMeas || $allSubMeas)];
            }

            return ['err' => null, 'dbg' => $effDbg, 'secboot' => $effSecBoot, 'meas' => $effMeas];
        };

        $expectsMeasStatus = ($expectedMeas !== '')
            || isset($claims['x-nvidia-gpu-arch'])
            || isset($claims['x-nvidia-gpu-driver-rim'])
            || array_key_exists('measres', $claims);

        $treeRes = $validateTree($claims, false, false, $expectsMeasStatus, 0);
        if ($treeRes['err'] !== null) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => $treeRes['err']['code']]);
            return ['success' => false, 'status' => 400, 'code' => $treeRes['err']['code'], 'error' => $treeRes['err']['error']];
        }
        $hasDbgOk = !empty($treeRes['dbg']);
        $hasSecBootOk = !empty($treeRes['secboot']);
        $hasMeasOk = !empty($treeRes['meas']);
        if (!$hasDbgOk || !$hasSecBootOk) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'incomplete_posture_claims']);
            return [
                'success' => false,
                'status'  => 400,
                'code'    => 'tee_incomplete_posture',
                'error'   => 'TEE attestation token must explicitly attest debug-disabled and secboot=true.'
            ];
        }
        if ($expectsMeasStatus && !$hasMeasOk) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'missing_measres_success']);
            return [
                'success' => false,
                'status'  => 400,
                'code'    => 'tee_measurement_failed',
                'error'   => 'TEE attestation token must include measres=success when hardware measurement is attested.'
            ];
        }

        $measurement = self::extractMeasurement($claims);
        if ($expectedMeas !== '' && ($measurement === '' || !hash_equals($expectedMeas, $measurement))) {
            AuditLogger::log($root, 'tee_attestation_failed', $domain, 'blocked', ['reason' => 'measurement_mismatch']);
            return ['success' => false, 'status' => 400, 'code' => 'tee_measurement_mismatch', 'error' => 'TEE hardware measurement does not match the pinned expected SHA-384 digest.'];
        }

        $teeType = self::inferTeeType($claims);
        $hwModel = trim((string)($claims['hwmodel'] ?? ($claims['x-nvidia-gpu-arch'] ?? ($claims['gpu_model'] ?? strtoupper($teeType)))));
        $rawExp = (isset($claims['exp']) && is_numeric($claims['exp'])) ? (int)$claims['exp'] : ($now + 86400);
        // AUD-J-19: Cap persisted attestation lifetime to 30 days max to prevent immortal tokens
        $expiresAt = min($rawExp, $now + self::MAX_ATTESTATION_TTL_SECONDS);
        // SEC-2026-M12: Never read `_trust_mode` from untrusted `$input`; accept only explicit typed parameter
        $safeTrustMode = in_array($trustMode, ['pinned_root', 'tofu_self_asserted'], true) ? $trustMode : 'pinned_root';

        $record = [
            'domain'             => $domain,
            'endpoint'           => trim((string)($input['endpoint'] ?? '')),
            'tee_type'           => $teeType,
            'hardware_model'     => $hwModel,
            'issuer'             => trim((string)($claims['iss'] ?? 'verified-enclave')),
            'signature_alg'      => $alg,
            'key_bits'           => (int)$keyRes['bits'],
            'trust_mode'         => $safeTrustMode,
            'measurement_sha384' => $measurement,
            'nonce_bound'        => ($expectedNonce !== '' && $tokenNonce !== ''),
            'verified_at'        => gmdate('c', $now),
            'verified_ts'        => $now,
            'expires_at'         => gmdate('c', $expiresAt),
            'expires_ts'         => $expiresAt,
            'valid'              => ($expiresAt > $now)
        ];

        if ($persist) {
            self::persistRecord($root, $record);
        }

        AuditLogger::log($root, 'tee_attestation_verified', $domain, 'ok', [
            'tee_type'       => $teeType,
            'hardware_model' => $hwModel,
            'alg'            => $alg
        ]);

        return [
            'success'     => true,
            'status'      => 200,
            'attestation' => $record
        ];
    }

    /**
     * Live remote probe: validates endpoint against SSRF, issues a fresh 256-bit nonce challenge,
     * fetches attestation token + public key from endpoint, and verifies cryptographically.
     */
    public static function verifyRemoteEndpoint(string $projectRoot, array $input): array {
        $root = self::normalizeRoot($projectRoot);
        $endpoint = trim((string)($input['endpoint'] ?? ''));
        if ($endpoint === '') {
            return ['success' => false, 'status' => 400, 'code' => 'tee_missing_endpoint', 'error' => 'TEE attestation endpoint URL is required.'];
        }
        $allowLan = !empty($input['allow_private_lan']);
        $ssrf = LlmGateway::validateEndpointUrl($endpoint, $allowLan, []);
        if ($ssrf === null) {
            AuditLogger::log($root, 'tee_attestation_failed', $endpoint, 'blocked', ['reason' => 'ssrf_blocked']);
            return ['success' => false, 'status' => 400, 'code' => 'tee_ssrf_blocked', 'error' => 'Endpoint blocked by anti-SSRF policy.'];
        }
        // Security (AUD-2026-13): Require HTTPS for remote TEE attestation probes to prevent MITM spoofing
        if (!preg_match('#^https://#i', $endpoint)) {
            AuditLogger::log($root, 'tee_attestation_failed', $endpoint, 'blocked', ['reason' => 'https_required']);
            return ['success' => false, 'status' => 400, 'code' => 'tee_https_required', 'error' => 'Remote TEE attestation probe requires an HTTPS endpoint.'];
        }

        // AUD-J-19: Require an administrator-pinned vendor public key (e.g. NVIDIA NRAS / AMD / Intel JWKS)
        // unless `allow_tofu_key` is explicitly opted-in, preventing untrusted endpoints from self-attesting.
        $pinnedPubKey = $input['public_key_pem'] ?? ($input['public_key'] ?? '');
        $hasPinnedKey = is_array($pinnedPubKey) ? !empty($pinnedPubKey) : (trim((string)$pinnedPubKey) !== '');
        if (!$hasPinnedKey && empty($input['allow_tofu_key'])) {
            return [
                'success' => false,
                'status'  => 400,
                'code'    => 'tee_pinned_key_required',
                'error'   => 'A pinned attestation vendor public key (PEM/JWK) is required for live remote TEE probes (or explicitly pass allow_tofu_key=true for self-asserted TOFU).'
            ];
        }

        if (!function_exists('curl_init')) {
            return ['success' => false, 'status' => 500, 'code' => 'curl_unavailable', 'error' => 'PHP cURL extension is required for live remote TEE attestation probes.'];
        }

        $nonce = bin2hex(random_bytes(32));
        $sep = (strpos($endpoint, '?') === false) ? '?' : '&';
        $probeUrl = $endpoint . $sep . 'nonce=' . rawurlencode($nonce);

        // AUD-J-19: Pin resolved IP from LlmGateway validator via CURLOPT_RESOLVE (anti-DNS-rebinding) & restrict protocols + 1 MB response cap
        $maxBytes = 1048576;
        $respBuf = '';
        $tooLarge = false;
        $ch = curl_init($probeUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json, application/eat+jwt, text/plain',
                'X-Atelier-Attestation-Nonce: ' . $nonce
            ],
            CURLOPT_WRITEFUNCTION  => static function ($chRef, string $chunk) use (&$respBuf, &$tooLarge, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($respBuf) + $len > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $respBuf .= $chunk;
                return $len;
            }
        ]);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        if (!empty($ssrf['pinned_ip']) && !filter_var($ssrf['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            $pinIp = (strpos($ssrf['pinned_ip'], ':') !== false) ? ('[' . $ssrf['pinned_ip'] . ']') : $ssrf['pinned_ip'];
            curl_setopt($ch, CURLOPT_RESOLVE, [$ssrf['host'] . ':' . $ssrf['port'] . ':' . $pinIp]);
        }
        $execOk = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($tooLarge || $execOk === false || $httpCode < 200 || $httpCode >= 300) {
            return [
                'success' => false,
                'status'  => 502,
                'code'    => 'tee_probe_failed',
                'error'   => $tooLarge
                    ? 'Remote TEE attestation response exceeded 1 MB limit.'
                    : ('Remote TEE attestation endpoint failed (HTTP ' . $httpCode . ($curlErr ? ': ' . $curlErr : '') . ').')
            ];
        }

        $rawStr = trim($respBuf);
        $token = '';
        $pubKey = $pinnedPubKey;
        $trustMode = $hasPinnedKey ? 'pinned_root' : 'tofu_self_asserted';
        if ($rawStr !== '' && $rawStr[0] === '{') {
            $json = @json_decode($rawStr, true);
            if (is_array($json)) {
                $token = (string)($json['token'] ?? ($json['eat_jwt'] ?? ($json['attestation_token'] ?? '')));
                if (!$hasPinnedKey && isset($json['public_key_pem'])) $pubKey = $json['public_key_pem'];
                if (!$hasPinnedKey && isset($json['jwk'])) $pubKey = $json['jwk'];
                if (!$hasPinnedKey && isset($json['jwks'])) $pubKey = $json['jwks'];
            }
        } else {
            $token = $rawStr;
        }

        return self::verifyAttestationToken($root, [
            'domain'                      => self::normalizeDomainHost($endpoint),
            'endpoint'                    => $endpoint,
            'token'                       => $token,
            'public_key_pem'              => $pubKey,
            'expected_nonce'              => $nonce,
            'expected_measurement_sha384' => (string)($input['expected_measurement_sha384'] ?? '')
        ], true, $trustMode);
    }

    /**
     * Evaluates runtime TEE attestation state for a target sovereign AI hostname (SEC-2026-M12).
     *
     * @return array{has_record: bool, valid: bool, expired: bool, record: array<string, mixed>|null}
     */
    public static function inspectAttestationForHost(string $projectRoot, string $host): array {
        $root = self::normalizeRoot($projectRoot);
        $cleanHost = self::normalizeDomainHost($host);
        if ($cleanHost === '') {
            return ['has_record' => false, 'valid' => false, 'expired' => false, 'record' => null];
        }
        $all = self::loadRawRecords($root);
        $now = time();
        $matched = null;
        foreach ($all as $dom => $rec) {
            if (!is_array($rec)) continue;
            $recDom = self::normalizeDomainHost((string)($rec['domain'] ?? $dom));
            if ($recDom === '') continue;
            if ($cleanHost === $recDom || (strlen($cleanHost) > strlen($recDom) && substr($cleanHost, -(strlen($recDom) + 1)) === '.' . $recDom)) {
                $matched = $rec;
                if ((int)($rec['expires_ts'] ?? 0) > $now) {
                    return ['has_record' => true, 'valid' => true, 'expired' => false, 'record' => $rec];
                }
            }
        }
        if ($matched !== null) {
            return ['has_record' => true, 'valid' => false, 'expired' => true, 'record' => $matched];
        }
        return ['has_record' => false, 'valid' => false, 'expired' => false, 'record' => null];
    }

    private static function persistRecord(string $root, array $record): void {
        $path = self::getStoragePath($root);
        $all = self::loadRawRecords($root);
        $all[$record['domain']] = $record;
        if (count($all) > 50) {
            $all = array_slice($all, -50, 50, true);
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
            @chmod($tmp, 0600);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
            }
        }
    }

    private static function loadRawRecords(string $root): array {
        $path = self::getStoragePath($root);
        if (!is_file($path)) return [];
        $decoded = @json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function listAttestations(string $projectRoot): array {
        $root = self::normalizeRoot($projectRoot);
        $all = self::loadRawRecords($root);
        $now = time();
        $out = [];
        foreach ($all as $dom => $rec) {
            if (!is_array($rec)) continue;
            $expTs = (int)($rec['expires_ts'] ?? 0);
            $rec['domain'] = (string)($rec['domain'] ?? $dom);
            $rec['valid'] = ($expTs > $now);
            $out[] = $rec;
        }
        return $out;
    }

    public static function revokeAttestation(string $projectRoot, string $domain): array {
        $root = self::normalizeRoot($projectRoot);
        $dom = self::normalizeDomainHost($domain);
        if ($dom === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Valid domain required.'];
        }
        $all = self::loadRawRecords($root);
        if (isset($all[$dom])) {
            unset($all[$dom]);
            $path = self::getStoragePath($root);
            @file_put_contents($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
            AuditLogger::log($root, 'tee_attestation_revoked', $dom, 'ok');
        }
        return ['success' => true, 'status' => 200, 'domain' => $dom];
    }
}
