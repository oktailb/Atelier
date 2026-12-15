<?php
/**
 * Atelier by GallusTech - Kernel Hardening & Certification Policy Service (Phase J, Lot 3)
 *
 * Manages:
 *   - Strict CSP migration (`legacy` | `report_only` | `enforce`) with per-request cryptographic `nonce` & violation collector
 *   - Dedicated external-apps origin (`external_apps_origin`) for SOP isolation of `apps/external/`
 *   - Passkeys / WebAuthn FIDO2 policy (`optional` | `required_admins` | `required_all`, attestation, P-384+ floor)
 *   - Zero-homebrew `fail_closed_crypto` toggle & KMS/HSM provider config
 *   - External SIEM / WORM forwarding settings (`cef` | `json` | `otel`)
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\WebAuthnService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Storage\CredentialVault;

class HardeningService {

    public const CSP_MODES        = ['legacy', 'report_only', 'enforce'];
    public const WEBAUTHN_POLICIES = ['optional', 'required_admins', 'required_all'];
    public const SIEM_FORMATS     = ['json', 'cef', 'otel'];

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', ConfigStore::resolveRoot($projectRoot)), '/');
    }

    public static function getPolicyPath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
        return $storageDir . '/hardening_policy.json';
    }

    public static function getCspLogPath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
        return $storageDir . '/csp_violations.json';
    }

    public static function getDefaultPolicy(): array {
        return [
            'csp_mode'                      => 'report_only', // SEC-2026-H16: 'report_only' default emits strict nonce CSP-Report-Only alongside compatibility CSP ('legacy' | 'report_only' | 'enforce')
            'external_apps_origin'          => '',         // Optional dedicated SOP origin e.g. https://apps.atelier.example
            'webauthn_policy'               => 'optional', // 'optional' | 'required_admins' | 'required_all'
            'webauthn_require_attestation'  => false,
            'webauthn_enforce_p384'         => false,      // When true, rejects P-256/ES256 authenticators
            'webauthn_trusted_ca_pems'      => '',         // SEC-2026-H02: Pinned FIDO/vendor Root CA PEM bundle for packed attestation
            'webauthn_allowed_aaguids'      => [],         // SEC-2026-H02: Optional 32-hex lowercase AAGUID allowlist
            'fail_closed_crypto'            => true,       // SEC-2026-M13: Fail-closed by default (forbids pure-PHP fallback in CredentialVault)
            'kms_provider'                  => 'local_file',
            'kms_endpoint'                  => '',
            'kms_allow_lan'                 => false,
            'kms_token_enc'                 => '',
            'kms_key_generation'            => 1,
            'kms_last_rotated_at'           => null,
            'siem_enabled'                  => false,
            'siem_format'                   => 'cef',
            'siem_endpoint'                 => '',
            'siem_allow_lan'                => false,
            'siem_secret_enc'               => '',
            'updated_at'                    => null
        ];
    }

    public static function getPolicy(string $projectRoot): array {
        $defaults = self::getDefaultPolicy();
        $path = self::getPolicyPath($projectRoot);
        if (!is_file($path)) return $defaults;
        $decoded = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) return $defaults;
        $m = array_merge($defaults, $decoded);
        if (!in_array((string)$m['csp_mode'], self::CSP_MODES, true)) $m['csp_mode'] = 'report_only';
        if (!in_array((string)$m['webauthn_policy'], self::WEBAUTHN_POLICIES, true)) $m['webauthn_policy'] = 'optional';
        if (!in_array((string)$m['kms_provider'], KmsConnector::PROVIDERS, true)) $m['kms_provider'] = 'local_file';
        if (!in_array((string)$m['siem_format'], self::SIEM_FORMATS, true)) $m['siem_format'] = 'cef';
        $m['webauthn_require_attestation'] = !empty($m['webauthn_require_attestation']);
        $m['webauthn_enforce_p384'] = !empty($m['webauthn_enforce_p384']);
        $m['webauthn_trusted_ca_pems'] = is_string($m['webauthn_trusted_ca_pems'] ?? null) ? trim($m['webauthn_trusted_ca_pems']) : '';
        $normAaguids = self::normalizeAllowedAaguids($m['webauthn_allowed_aaguids'] ?? []);
        $m['webauthn_allowed_aaguids'] = is_array($normAaguids) ? $normAaguids : [];
        $m['fail_closed_crypto'] = !empty($m['fail_closed_crypto']);
        $m['kms_allow_lan'] = !empty($m['kms_allow_lan']);
        $m['siem_enabled'] = !empty($m['siem_enabled']);
        $m['siem_allow_lan'] = !empty($m['siem_allow_lan']);
        $m['kms_key_generation'] = max(1, (int)$m['kms_key_generation']);
        return $m;
    }

    /**
     * Public non-sensitive hardening subset exposed to the browser on boot.
     */
    public static function getPublicPolicy(string $projectRoot): array {
        $pol = self::getPolicy($projectRoot);
        return [
            'csp_mode'                     => $pol['csp_mode'],
            'external_apps_origin'         => $pol['external_apps_origin'],
            'webauthn_policy'              => $pol['webauthn_policy'],
            'webauthn_require_attestation' => $pol['webauthn_require_attestation'],
            'webauthn_enforce_p384'        => $pol['webauthn_enforce_p384'],
            'fail_closed_crypto'           => $pol['fail_closed_crypto']
        ];
    }

    /**
     * Sanitized policy for SuperAdmin UI (never exposes raw encrypted tokens/secrets).
     */
    public static function getPolicyForAdmin(string $projectRoot): array {
        $pol = self::getPolicy($projectRoot);
        $pol['has_kms_token'] = !empty($pol['kms_token_enc']);
        $pol['has_siem_secret'] = !empty($pol['siem_secret_enc']);
        unset($pol['kms_token_enc'], $pol['siem_secret_enc']);
        return $pol;
    }

    public static function persistRawPolicy(string $projectRoot, array $policy): bool {
        $path = self::getPolicyPath($projectRoot);
        $json = json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) return false;
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) return false;
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        @chmod($path, 0600);
        return true;
    }

    /**
     * SEC-2026-H02: Parses and validates a PEM bundle of pinned trusted WebAuthn Root CA certificates.
     * Returns an array of normalized PEM strings (empty array if input is empty), or null on invalid PEM/non-CA cert.
     *
     * @return array<int,string>|null
     */
    public static function parseTrustedCaPems(string $raw): ?array {
        $clean = trim($raw);
        if ($clean === '') {
            return [];
        }
        if (strlen($clean) > 65536) {
            return null;
        }
        $count = preg_match_all('/-----BEGIN CERTIFICATE-----\s*[A-Za-z0-9+\/=\r\n]+\s*-----END CERTIFICATE-----/', $clean, $matches);
        if ($count === false || $count === 0) {
            return null;
        }
        $remainder = trim((string)preg_replace('/-----BEGIN CERTIFICATE-----\s*[A-Za-z0-9+\/=\r\n]+\s*-----END CERTIFICATE-----/', '', $clean));
        if ($remainder !== '') {
            return null;
        }
        if (count($matches[0]) > 32) {
            return null;
        }
        if (!function_exists('openssl_x509_read') || !function_exists('openssl_x509_parse')) {
            return null;
        }
        $out = [];
        foreach ($matches[0] as $block) {
            $pem = trim((string)$block) . "\n";
            $x509 = @openssl_x509_read($pem);
            if ($x509 === false) {
                return null;
            }
            $parsed = @openssl_x509_parse($x509);
            if (!is_array($parsed)) {
                return null;
            }
            $bc = (string)($parsed['extensions']['basicConstraints'] ?? '');
            if (!preg_match('/\bCA\s*:\s*TRUE\b/i', $bc)) {
                return null;
            }
            $out[] = $pem;
        }
        return $out;
    }

    /**
     * SEC-2026-H02: Normalizes an optional allowlist of FIDO2 AAGUIDs (accepts UUIDs with hyphens or 32-char hex).
     * Returns an array of unique 32-char lowercase hex strings, or null if any entry is malformed.
     *
     * @param mixed $raw
     * @return array<int,string>|null
     */
    public static function normalizeAllowedAaguids($raw): ?array {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }
        if (is_string($raw)) {
            $items = preg_split('/[\r\n,;\s]+/', trim($raw)) ?: [];
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return null;
        }
        $out = [];
        foreach ($items as $item) {
            $s = trim((string)$item);
            if ($s === '') continue;
            $hex = strtolower(str_replace('-', '', $s));
            if (!preg_match('/^[0-9a-f]{32}$/', $hex) || $hex === str_repeat('0', 32)) {
                return null;
            }
            $out[$hex] = $hex;
            if (count($out) > 64) {
                return null;
            }
        }
        return array_values($out);
    }

    /**
     * Validates an optional dedicated origin (scheme + host [+ optional port], zero path/query/userinfo).
     */
    public static function normalizeOrigin(string $raw): ?string {
        $clean = trim($raw);
        if ($clean === '') return '';
        if (preg_match('/[\x00-\x1f\x7f\s]/', $clean)) return null;
        $parts = @parse_url($clean);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return null;
        $scheme = strtolower((string)$parts['scheme']);
        if (!in_array($scheme, ['https', 'http'], true)) return null;
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return null;
        $path = (string)($parts['path'] ?? '');
        if ($path !== '' && $path !== '/') return null;
        $host = strtolower(trim((string)$parts['host']));
        if (!preg_match('/^[a-z0-9.-]+$/', $host)) return null;
        $port = isset($parts['port']) ? (':' . (int)$parts['port']) : '';
        return $scheme . '://' . $host . $port;
    }

    /**
     * Extracts canonical `scheme://host:port` origin from an arbitrary endpoint URL (SEC-2026-H15).
     * Returns empty string if URL is empty or lacks scheme/host.
     */
    public static function extractUrlOrigin(string $url): string {
        $clean = trim($url);
        if ($clean === '') {
            return '';
        }
        $p = @parse_url($clean);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
            return '';
        }
        $scheme = strtolower((string)$p['scheme']);
        $host = strtolower(trim((string)$p['host'], '[]'));
        $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . $host . ':' . $port;
    }

    public static function savePolicy(string $projectRoot, array $input): array {
        $root = self::normalizeRoot($projectRoot);
        $cur = self::getPolicy($root);

        $cspMode = isset($input['csp_mode']) ? trim((string)$input['csp_mode']) : $cur['csp_mode'];
        if (!in_array($cspMode, self::CSP_MODES, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid csp_mode (expected legacy, report_only or enforce).'];
        }
        $webauthnPol = isset($input['webauthn_policy']) ? trim((string)$input['webauthn_policy']) : $cur['webauthn_policy'];
        if (!in_array($webauthnPol, self::WEBAUTHN_POLICIES, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid webauthn_policy.'];
        }
        $kmsProvider = isset($input['kms_provider']) ? trim((string)$input['kms_provider']) : $cur['kms_provider'];
        if (!in_array($kmsProvider, KmsConnector::PROVIDERS, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid kms_provider.'];
        }
        $siemFmt = isset($input['siem_format']) ? trim((string)$input['siem_format']) : $cur['siem_format'];
        if (!in_array($siemFmt, self::SIEM_FORMATS, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid siem_format.'];
        }

        $extOrigin = $cur['external_apps_origin'];
        if (array_key_exists('external_apps_origin', $input)) {
            $norm = self::normalizeOrigin((string)$input['external_apps_origin']);
            if ($norm === null) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid external_apps_origin (expected origin like https://apps.domain.tld).'];
            }
            $extOrigin = $norm;
        }

        $failClosed = array_key_exists('fail_closed_crypto', $input) ? !empty($input['fail_closed_crypto']) : $cur['fail_closed_crypto'];
        if ($failClosed) {
            $diag = KmsConnector::getCryptoDiagnostics($root);
            if (!$diag['fail_closed_ready']) {
                return ['success' => false, 'status' => 400, 'error' => 'Cannot enable fail-closed crypto: neither OpenSSL AES-256-GCM nor libsodium XChaCha20-Poly1305 is available on this PHP server.'];
            }
        }

        $curKmsEndpoint = trim((string)($cur['kms_endpoint'] ?? ''));
        $newKmsEndpoint = array_key_exists('kms_endpoint', $input) ? trim((string)$input['kms_endpoint']) : $curKmsEndpoint;
        $kmsOriginChanged = array_key_exists('kms_endpoint', $input)
            && (self::extractUrlOrigin($newKmsEndpoint) !== self::extractUrlOrigin($curKmsEndpoint)
                || (self::extractUrlOrigin($newKmsEndpoint) === '' && $newKmsEndpoint !== $curKmsEndpoint));
        $kmsProviderChanged = ($kmsProvider !== (string)($cur['kms_provider'] ?? 'local_file'));

        // SEC-2026-H15: Purge persisted KMS secret whenever KMS endpoint origin or provider changes without a new token
        $kmsTokenEnc = (string)($cur['kms_token_enc'] ?? '');
        if (!empty($input['kms_token']) && is_string($input['kms_token'])) {
            $kmsTokenEnc = CredentialVault::encryptJson($root, ['token' => trim($input['kms_token'])]);
        } elseif (!empty($input['clear_kms_token']) || $kmsOriginChanged || $kmsProviderChanged) {
            $kmsTokenEnc = '';
        }

        $curSiemEndpoint = trim((string)($cur['siem_endpoint'] ?? ''));
        $newSiemEndpoint = array_key_exists('siem_endpoint', $input) ? trim((string)$input['siem_endpoint']) : $curSiemEndpoint;
        $siemOriginChanged = array_key_exists('siem_endpoint', $input)
            && (self::extractUrlOrigin($newSiemEndpoint) !== self::extractUrlOrigin($curSiemEndpoint)
                || (self::extractUrlOrigin($newSiemEndpoint) === '' && $newSiemEndpoint !== $curSiemEndpoint));

        // SEC-2026-H15: Purge persisted SIEM secret whenever SIEM endpoint origin changes without a new secret
        $siemSecretEnc = (string)($cur['siem_secret_enc'] ?? '');
        if (!empty($input['siem_secret']) && is_string($input['siem_secret'])) {
            $siemSecretEnc = CredentialVault::encryptJson($root, ['secret' => trim($input['siem_secret'])]);
        } elseif (!empty($input['clear_siem_secret']) || $siemOriginChanged) {
            $siemSecretEnc = '';
        }

        $trustedCaPems = (string)$cur['webauthn_trusted_ca_pems'];
        if (array_key_exists('webauthn_trusted_ca_pems', $input)) {
            $parsedCAs = self::parseTrustedCaPems((string)$input['webauthn_trusted_ca_pems']);
            if ($parsedCAs === null) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid webauthn_trusted_ca_pems (expected valid X.509 PEM CA certificates with BasicConstraints CA:TRUE).'];
            }
            $trustedCaPems = implode("\n", $parsedCAs);
        }

        $allowedAaguids = is_array($cur['webauthn_allowed_aaguids'] ?? null) ? $cur['webauthn_allowed_aaguids'] : [];
        if (array_key_exists('webauthn_allowed_aaguids', $input)) {
            $normAaguids = self::normalizeAllowedAaguids($input['webauthn_allowed_aaguids']);
            if ($normAaguids === null) {
                return ['success' => false, 'status' => 400, 'error' => 'Invalid webauthn_allowed_aaguids (expected non-zero 32-hex / UUID AAGUID values).'];
            }
            $allowedAaguids = $normAaguids;
        }

        $updated = [
            'csp_mode'                     => $cspMode,
            'external_apps_origin'         => $extOrigin,
            'webauthn_policy'              => $webauthnPol,
            'webauthn_require_attestation' => array_key_exists('webauthn_require_attestation', $input) ? !empty($input['webauthn_require_attestation']) : $cur['webauthn_require_attestation'],
            'webauthn_enforce_p384'        => array_key_exists('webauthn_enforce_p384', $input) ? !empty($input['webauthn_enforce_p384']) : $cur['webauthn_enforce_p384'],
            'webauthn_trusted_ca_pems'     => $trustedCaPems,
            'webauthn_allowed_aaguids'     => $allowedAaguids,
            'fail_closed_crypto'           => $failClosed,
            'kms_provider'                 => $kmsProvider,
            'kms_endpoint'                 => $newKmsEndpoint,
            'kms_allow_lan'                => array_key_exists('kms_allow_lan', $input) ? !empty($input['kms_allow_lan']) : $cur['kms_allow_lan'],
            'kms_token_enc'                => $kmsTokenEnc,
            'kms_key_generation'           => (int)$cur['kms_key_generation'],
            'kms_last_rotated_at'          => $cur['kms_last_rotated_at'],
            'siem_enabled'                 => array_key_exists('siem_enabled', $input) ? !empty($input['siem_enabled']) : $cur['siem_enabled'],
            'siem_format'                  => $siemFmt,
            'siem_endpoint'                => $newSiemEndpoint,
            'siem_allow_lan'               => array_key_exists('siem_allow_lan', $input) ? !empty($input['siem_allow_lan']) : $cur['siem_allow_lan'],
            'siem_secret_enc'              => $siemSecretEnc,
            'updated_at'                   => gmdate('c')
        ];

        if (!self::persistRawPolicy($root, $updated)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to persist hardening policy.'];
        }

        AuditLogger::log($root, 'hardening_policy_saved', 'hardening_policy', 'ok', [
            'csp_mode'        => $cspMode,
            'webauthn_policy' => $webauthnPol,
            'fail_closed'     => $failClosed,
            'kms_provider'    => $kmsProvider,
            'siem_enabled'    => $updated['siem_enabled']
        ]);

        return [
            'success' => true,
            'status'  => 200,
            'policy'  => self::getPolicyForAdmin($root)
        ];
    }

    // -------------------------------------------------------------------------
    // CSP Header Builder (Per-Request Nonce + Report-Only / Enforce)
    // -------------------------------------------------------------------------

    /**
     * Returns HTTP CSP headers array (`[['name' => ..., 'value' => ...]]`) based on the active policy and per-request nonce.
     */
    public static function buildCspHeaders(string $projectRoot, string $nonce): array {
        $pol = self::getPolicy($projectRoot);
        $extOrigin = !empty($pol['external_apps_origin']) ? (' ' . $pol['external_apps_origin']) : '';
        $legacyCsp = "default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data: blob: https: http:; media-src 'self' blob: data:; font-src 'self' data: https://cdn.jsdelivr.net; connect-src 'self' blob: data: https://cdn.jsdelivr.net{$extOrigin}; worker-src 'self' blob:; frame-src 'self' https: http: blob: data:{$extOrigin}; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self';";

        // AUD-J-08 / SEC-2026-C06: Strict nonce CSP removes third-party CDN (`cdn.jsdelivr.net`) from script-src & blocks <object>/<embed> (`object-src 'none'`)
        $strictCsp = "default-src 'self'; script-src 'self' 'nonce-{$nonce}' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data: blob: https: http:; media-src 'self' blob: data:; font-src 'self' data: https://cdn.jsdelivr.net; connect-src 'self' blob: data:{$extOrigin}; worker-src 'self' blob:; frame-src 'self' blob: data:{$extOrigin}; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'; report-uri system/endpoints/api.php?action=csp_report;";

        if ($pol['csp_mode'] === 'enforce') {
            return [
                ['name' => 'Content-Security-Policy', 'value' => $strictCsp]
            ];
        }
        if ($pol['csp_mode'] === 'report_only') {
            return [
                ['name' => 'Content-Security-Policy', 'value' => $legacyCsp],
                ['name' => 'Content-Security-Policy-Report-Only', 'value' => $strictCsp]
            ];
        }
        return [
            ['name' => 'Content-Security-Policy', 'value' => $legacyCsp]
        ];
    }

    public static function recordCspViolation(string $projectRoot, array $report): array {
        $path = self::getCspLogPath($projectRoot);
        $existing = is_file($path) ? (@json_decode((string)@file_get_contents($path), true) ?: []) : [];
        if (!is_array($existing)) $existing = [];

        $inner = is_array($report['csp-report'] ?? null) ? $report['csp-report'] : $report;
        $entry = [
            'at'                  => gmdate('c'),
            'violated_directive'  => substr(trim((string)($inner['violated-directive'] ?? $inner['effective-directive'] ?? 'unknown')), 0, 120),
            'blocked_uri'         => substr(trim((string)($inner['blocked-uri'] ?? '')), 0, 240),
            'document_uri'        => substr(trim((string)($inner['document-uri'] ?? '')), 0, 240),
            'source_file'         => substr(trim((string)($inner['source-file'] ?? '')), 0, 240),
            'line_number'         => (int)($inner['line-number'] ?? 0)
        ];
        array_unshift($existing, $entry);
        $existing = array_slice($existing, 0, 100);
        @file_put_contents($path, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        @chmod($path, 0600);
        return ['success' => true, 'status' => 200];
    }

    public static function getRecentCspViolations(string $projectRoot, int $limit = 50): array {
        $path = self::getCspLogPath($projectRoot);
        if (!is_file($path)) return [];
        $list = @json_decode((string)@file_get_contents($path), true);
        return is_array($list) ? array_slice($list, 0, max(1, min(100, $limit))) : [];
    }

    public static function clearCspViolations(string $projectRoot): array {
        $path = self::getCspLogPath($projectRoot);
        if (is_file($path)) @unlink($path);
        return ['success' => true, 'status' => 200];
    }

    public static function getAdminOverview(string $projectRoot): array {
        $root = self::normalizeRoot($projectRoot);
        return [
            'success'        => true,
            'status'         => 200,
            'policy'         => self::getPolicyForAdmin($root),
            'crypto_diag'    => KmsConnector::getCryptoDiagnostics($root),
            'credentials'    => WebAuthnService::listCredentials($root)['credentials'] ?? [],
            'csp_violations' => self::getRecentCspViolations($root, 30),
            'audit_chain'    => AuditLogger::verifyChain($root, 500)
        ];
    }
}
