<?php
/**
 * Atelier by GallusTech - Compliance Readiness & Audit Evidence Dossier Service (Phase J, Lot 4)
 *
 * Evaluates real-time certification readiness across:
 *   - Tier 1: PASSI (ANSSI), ISO/IEC 27001, HDS, SOC 2 Type II
 *   - Tier 2: CSPN (ANSSI), Common Criteria / EUCC, FIPS 140-3
 *   - Tier 3: SecNumCloud 3.2, BSI C5, EUCS, Diffusion Restreinte (DR)
 *
 * Exports tamper-evident technical evidence dossiers (JSON or Markdown) sealed with
 * SHA-384 + HMAC-SHA-384 and zero secret leakage, plus on-demand CycloneDX 1.5 / SPDX 2.3 SBOMs.
 */

namespace Atelier\Kernel\Security;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\WebAuthnService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Storage\CredentialVault;

class ComplianceService {

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', ConfigStore::resolveRoot($projectRoot)), '/');
    }

    private static function ensureSbomGeneratorLoaded(string $root): bool {
        if (class_exists('\Atelier\Tools\SbomGenerator', false)) {
            return true;
        }
        $candidates = [
            $root . '/bin/generate_sbom.php',
            dirname(__DIR__, 3) . '/bin/generate_sbom.php'
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                require_once $path;
                return class_exists('\Atelier\Tools\SbomGenerator', false);
            }
        }
        return false;
    }

    /**
     * Evaluates the real-time automated security & certification checklist.
     */
    public static function evaluateReadiness(string $projectRoot, ?array $serverOverride = null): array {
        $root = self::normalizeRoot($projectRoot);
        $codeRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/');
        $srv = is_array($serverOverride) ? $serverOverride : $_SERVER;

        $cryptoPol = CryptoPolicyService::getPolicy($root);
        $hardPol = HardeningService::getPolicyForAdmin($root);
        $diag = KmsConnector::getCryptoDiagnostics($root);
        $chain = AuditLogger::verifyChain($root, 500);
        $credsRes = WebAuthnService::listCredentials($root);
        $creds = is_array($credsRes['credentials'] ?? null) ? $credsRes['credentials'] : [];

        // Check HTTPS transport & TLS headers (SEC-2026-L02: trust X-Forwarded-Proto & X-TLS-* ONLY from trusted_proxies)
        $authCfgTls = \Atelier\Kernel\Auth\AuthSettings::load($root);
        $trustedProxyTls = \Atelier\Kernel\Auth\AuthSettings::isTrustedProxy($authCfgTls, $srv);
        $isHttps = \Atelier\Kernel\Auth\AuthSettings::isRequestHttps($root, $srv);
        $tlsCipher = trim((string)($srv['SSL_CIPHER'] ?? ($trustedProxyTls ? ($srv['HTTP_X_TLS_CIPHER'] ?? '') : '')));
        $tlsGroup = trim((string)($srv['SSL_CIPHER_USEKEYSIZE'] ?? ($trustedProxyTls ? ($srv['HTTP_X_TLS_GROUP'] ?? '') : '')));
        $hasPqTlsHint = stripos($tlsGroup, 'mlkem') !== false || stripos($tlsGroup, 'kyber') !== false;

        // Check active crypto suite against >=384-bit / Level-5 floor
        $activeSuiteId = (string)($cryptoPol['active_suite_id'] ?? 'p384-mlkem1024-aes256gcm-sha384');
        $suiteValid = CryptoPolicyService::isAllowedSuite($activeSuiteId);
        $isE2ee = ($cryptoPol['user_storage_mode'] ?? 'standard_webdav') === 'e2ee_encrypted';
        $paddingMode = (string)($cryptoPol['padding_mode'] ?? 'none');
        $cloudAiBlocked = !empty($cryptoPol['block_third_party_cloud_ai']);
        $pseudoLogs = !empty($cryptoPol['pseudonymize_logs']);

        // CSP & Origin isolation
        $cspMode = (string)($hardPol['csp_mode'] ?? 'legacy');
        $extOrigin = trim((string)($hardPol['external_apps_origin'] ?? ''));

        // KMS & Fail-Closed Crypto
        $failClosed = !empty($hardPol['fail_closed_crypto']);
        $failClosedReady = !empty($diag['fail_closed_ready']);
        $kmsProvider = (string)($hardPol['kms_provider'] ?? 'local_file');
        $envVaultKey = !empty($diag['env_vault_key_present']);

        // WebAuthn FIDO2
        $waPolicy = (string)($hardPol['webauthn_policy'] ?? 'optional');
        $waEnforceP384 = !empty($hardPol['webauthn_enforce_p384']);
        $waCredCount = count($creds);

        // Audit chain & SIEM
        $chainValid = !empty($chain['valid']);
        $siemEnabled = !empty($hardPol['siem_enabled']) && trim((string)($hardPol['siem_endpoint'] ?? '')) !== '';

        // SDLC governance artifacts on code root (or project root)
        $hasFile = static function (string $rel) use ($root, $codeRoot): bool {
            return is_file($root . '/' . $rel) || is_file($codeRoot . '/' . $rel);
        };
        $sdlcFiles = [
            'SECURITY.md'                        => $hasFile('SECURITY.md'),
            'docs/threat-model.md'               => $hasFile('docs/threat-model.md'),
            '.github/workflows/security-sdlc.yml'=> $hasFile('.github/workflows/security-sdlc.yml'),
            '.github/workflows/docker-publish.yml'=> $hasFile('.github/workflows/docker-publish.yml'),
            'bin/generate_sbom.php'              => $hasFile('bin/generate_sbom.php')
        ];
        $sdlcPresentCount = count(array_filter($sdlcFiles));
        $sdlcTotalCount = count($sdlcFiles);

        $checks = [
            [
                'id'            => 'https_tls_transport',
                'category'      => 'toe',
                'status'        => $isHttps ? 'pass' : 'warn',
                'weight'        => 8,
                'detail'        => $isHttps
                    ? ($hasPqTlsHint ? "HTTPS active ({$tlsGroup})" : ($tlsCipher !== '' ? "HTTPS active ({$tlsCipher})" : 'HTTPS active'))
                    : 'Plain HTTP detected (configure TLS 1.3 + hybrid PQ on reverse proxy)',
                'detail_key'    => $isHttps
                    ? ($hasPqTlsHint ? 'compliance.det_https_pq' : ($tlsCipher !== '' ? 'compliance.det_https_cipher' : 'compliance.det_https_ok'))
                    : 'compliance.det_http_warn',
                'detail_params' => ['group' => $tlsGroup, 'cipher' => $tlsCipher],
                'action_tab'    => '',
                'frameworks'    => ['PASSI', 'ISO27001', 'CSPN', 'SecNumCloud']
            ],
            [
                'id'            => 'cnsa2_no_weak_curves',
                'category'      => 'crypto',
                'status'        => $suiteValid ? 'pass' : 'fail',
                'weight'        => 10,
                'detail'        => $suiteValid
                    ? "Level-5 PQ suite active ({$activeSuiteId}); curves <= 256-bit forbidden"
                    : "Unsupported or weak suite ({$activeSuiteId})",
                'detail_key'    => $suiteValid ? 'compliance.det_suite_ok' : 'compliance.det_suite_fail',
                'detail_params' => ['suite' => $activeSuiteId],
                'action_tab'    => 'crypto_policy',
                'frameworks'    => ['CSPN', 'EUCC', 'SecNumCloud']
            ],
            [
                'id'            => 'e2ee_user_spaces',
                'category'      => 'crypto',
                'status'        => $isE2ee ? ($paddingMode !== 'none' ? 'pass' : 'warn') : 'warn',
                'weight'        => 10,
                'detail'        => $isE2ee
                    ? "E2EE active on user spaces (padding: {$paddingMode})"
                    : 'Standard WebDAV mode active (switch to E2EE for Zero-Knowledge compliance)',
                'detail_key'    => $isE2ee
                    ? ($paddingMode !== 'none' ? 'compliance.det_e2ee_padded' : 'compliance.det_e2ee_nopad')
                    : 'compliance.det_e2ee_standard',
                'detail_params' => ['padding' => $paddingMode],
                'action_tab'    => 'crypto_policy',
                'frameworks'    => ['ISO27001', 'HDS', 'CSPN', 'SecNumCloud']
            ],
            [
                'id'            => 'sovereign_ai_guard',
                'category'      => 'crypto',
                'status'        => ($cryptoPol['ai_e2ee_mode'] ?? ($cloudAiBlocked ? 'sovereign_only' : 'allow_cloud_with_warning')) === 'sovereign_only' ? 'pass' : 'warn',
                'weight'        => 7,
                'detail'        => ($cryptoPol['ai_e2ee_mode'] ?? ($cloudAiBlocked ? 'sovereign_only' : 'allow_cloud_with_warning')) === 'sovereign_only'
                    ? 'Third-party cloud LLMs strictly blocked in E2EE mode (sovereign/local AI only)'
                    : (($cryptoPol['ai_e2ee_mode'] ?? '') === 'cloud_no_e2ee_context'
                        ? 'Hybrid E2EE AI policy: cloud LLMs allowed without E2EE vault context (no E2EE files sent)'
                        : 'Cloud AI allowed with risk warning in E2EE mode'),
                'detail_key'    => ($cryptoPol['ai_e2ee_mode'] ?? ($cloudAiBlocked ? 'sovereign_only' : 'allow_cloud_with_warning')) === 'sovereign_only'
                    ? 'compliance.det_ai_ok'
                    : (($cryptoPol['ai_e2ee_mode'] ?? '') === 'cloud_no_e2ee_context' ? 'compliance.det_ai_hybrid' : 'compliance.det_ai_warn'),
                'detail_params' => [],
                'action_tab'    => 'crypto_policy',
                'frameworks'    => ['HDS', 'SecNumCloud']
            ],
            [
                'id'            => 'audit_pseudonymization',
                'category'      => 'audit',
                'status'        => $pseudoLogs ? 'pass' : 'warn',
                'weight'        => 6,
                'detail'        => $pseudoLogs
                    ? 'Audit log path & IP pseudonymization active (retention: ' . (int)($cryptoPol['log_retention_days'] ?? 90) . 'd)'
                    : 'Audit log pseudonymization disabled',
                'detail_key'    => $pseudoLogs ? 'compliance.det_pseudo_ok' : 'compliance.det_pseudo_warn',
                'detail_params' => ['days' => (int)($cryptoPol['log_retention_days'] ?? 90)],
                'action_tab'    => 'crypto_policy',
                'frameworks'    => ['ISO27001', 'HDS', 'SOC2']
            ],
            [
                'id'            => 'csp_nonce_enforce',
                'category'      => 'toe',
                'status'        => $cspMode === 'enforce' ? 'pass' : ($cspMode === 'report_only' ? 'warn' : 'fail'),
                'weight'        => 10,
                'detail'        => "CSP mode: {$cspMode}",
                'detail_key'    => $cspMode === 'enforce' ? 'compliance.det_csp_enforce' : ($cspMode === 'report_only' ? 'compliance.det_csp_report' : 'compliance.det_csp_legacy'),
                'detail_params' => ['mode' => $cspMode],
                'action_tab'    => 'hardening',
                'frameworks'    => ['PASSI', 'CSPN', 'EUCC']
            ],
            [
                'id'            => 'external_origin_isolation',
                'category'      => 'toe',
                'status'        => $extOrigin !== '' ? 'pass' : 'warn',
                'weight'        => 7,
                'detail'        => $extOrigin !== ''
                    ? "Dedicated external apps origin: {$extOrigin}"
                    : 'Same-origin iframe sandbox active (set external_apps_origin for full SOP isolation)',
                'detail_key'    => $extOrigin !== '' ? 'compliance.det_origin_ok' : 'compliance.det_origin_warn',
                'detail_params' => ['origin' => $extOrigin],
                'action_tab'    => 'hardening',
                'frameworks'    => ['CSPN', 'EUCC', 'SecNumCloud']
            ],
            [
                'id'            => 'fail_closed_crypto',
                'category'      => 'kms',
                'status'        => ($failClosed && $failClosedReady) ? 'pass' : ($failClosedReady ? 'warn' : 'fail'),
                'weight'        => 10,
                'detail'        => $failClosed
                    ? 'Fail-closed crypto active (OpenSSL AES-256-GCM / libsodium XChaCha20-Poly1305)'
                    : 'Native AEAD available; enable fail_closed_crypto to forbid pure-PHP fallback',
                'detail_key'    => ($failClosed && $failClosedReady) ? 'compliance.det_fc_ok' : ($failClosedReady ? 'compliance.det_fc_warn' : 'compliance.det_fc_fail'),
                'detail_params' => [],
                'action_tab'    => 'hardening',
                'frameworks'    => ['PASSI', 'CSPN', 'FIPS140-3']
            ],
            [
                'id'            => 'kms_hsm_master_key',
                'category'      => 'kms',
                'status'        => $envVaultKey ? 'pass' : 'warn',
                'weight'        => 8,
                'detail'        => $envVaultKey
                    ? ($kmsProvider !== 'local_file'
                        ? "ATELIER_VAULT_KEY env active + {$kmsProvider} connector configured (gen #" . (int)($hardPol['kms_key_generation'] ?? 1) . ')'
                        : 'ATELIER_VAULT_KEY env supplied (outside storage/)')
                    : ($kmsProvider !== 'local_file'
                        ? "External connector ({$kmsProvider}) configured, but vault still uses local 0600 keyring (inject ATELIER_VAULT_KEY from KMS/HSM for full isolation)"
                        : 'Local 0600 versioned keyring (inject ATELIER_VAULT_KEY from KMS/HSM for HSM tier)'),
                'detail_key'    => $envVaultKey
                    ? 'compliance.det_kms_env'
                    : ($kmsProvider !== 'local_file' ? 'compliance.det_kms_ext' : 'compliance.det_kms_local'),
                'detail_params' => ['provider' => $kmsProvider, 'gen' => (int)($hardPol['kms_key_generation'] ?? 1)],
                'action_tab'    => 'hardening',
                'frameworks'    => ['FIPS140-3', 'SecNumCloud']
            ],
            [
                'id'            => 'fido2_passkeys_policy',
                'category'      => 'auth',
                'status'        => ($waPolicy !== 'optional' && $waEnforceP384 && $waCredCount > 0)
                    ? 'pass'
                    : (($waPolicy !== 'optional' || $waCredCount > 0) ? 'warn' : 'fail'),
                'weight'        => 9,
                'detail'        => "Policy: {$waPolicy}, >=384-bit curves: " . ($waEnforceP384 ? 'strict' : 'compat') . ", enrolled: {$waCredCount}",
                'detail_key'    => 'compliance.det_fido2',
                'detail_params' => ['policy' => $waPolicy, 'curves' => $waEnforceP384 ? '>=384' : 'compat', 'count' => $waCredCount],
                'action_tab'    => 'hardening',
                'frameworks'    => ['PASSI', 'ISO27001', 'CSPN', 'SecNumCloud']
            ],
            [
                'id'            => 'audit_chain_and_siem',
                'category'      => 'audit',
                'status'        => !$chainValid ? 'fail' : ($siemEnabled ? 'pass' : 'warn'),
                'weight'        => 9,
                'detail'        => !$chainValid
                    ? 'Audit chain integrity break detected (' . (int)($chain['broken_count'] ?? 1) . ' broken)'
                    : ($siemEnabled
                        ? 'SHA-384 audit chain valid (' . (int)($chain['checked'] ?? 0) . ' entries) + SIEM WORM active (' . ($hardPol['siem_format'] ?? 'cef') . ')'
                        : 'SHA-384 audit chain valid (' . (int)($chain['checked'] ?? 0) . ' entries); external SIEM WORM not yet enabled'),
                'detail_key'    => !$chainValid
                    ? 'compliance.det_audit_broken'
                    : ($siemEnabled ? 'compliance.det_audit_siem_ok' : 'compliance.det_audit_nosiem'),
                'detail_params' => [
                    'checked' => (int)($chain['checked'] ?? 0),
                    'legacy'  => (int)($chain['legacy_unhashed'] ?? 0),
                    'broken'  => (int)($chain['broken_count'] ?? 0),
                    'format'  => (string)($hardPol['siem_format'] ?? 'cef')
                ],
                'action_tab'    => 'hardening',
                'frameworks'    => ['PASSI', 'ISO27001', 'SOC2', 'CSPN', 'SecNumCloud']
            ],
            [
                'id'            => 'sdlc_governance_sbom',
                'category'      => 'sdlc',
                'status'        => $sdlcPresentCount === $sdlcTotalCount ? 'pass' : ($sdlcPresentCount >= 3 ? 'warn' : 'fail'),
                'weight'        => 6,
                'detail'        => "SDLC artifacts present: {$sdlcPresentCount}/{$sdlcTotalCount} (SECURITY.md, Threat Model, SAST CI, Cosign CI, SBOM generator)",
                'detail_key'    => 'compliance.det_sdlc',
                'detail_params' => ['present' => $sdlcPresentCount, 'total' => $sdlcTotalCount],
                'action_tab'    => '',
                'frameworks'    => ['PASSI', 'ISO27001', 'SOC2', 'CSPN', 'EUCC']
            ]
        ];

        $maxWeight = 0;
        $earned = 0;
        $passed = 0;
        $warned = 0;
        $failed = 0;
        $scoredChecks = [];
        foreach ($checks as $c) {
            $w = (int)$c['weight'];
            $maxWeight += $w;
            if ($c['status'] === 'pass') {
                $score = $w;
                $passed++;
            } elseif ($c['status'] === 'warn') {
                $score = (int)round($w * 0.5);
                $warned++;
            } else {
                $score = 0;
                $failed++;
            }
            $c['score'] = $score;
            $earned += $score;
            $scoredChecks[] = $c;
        }
        $checks = $scoredChecks;

        $scorePct = (int)round(($earned / max(1, $maxWeight)) * 100);

        $calcTier = static function (array $checkIds) use ($checks): array {
            $tMax = 0;
            $tGot = 0;
            $blockers = [];
            foreach ($checks as $c) {
                if (!in_array($c['id'], $checkIds, true)) continue;
                $tMax += (int)$c['weight'];
                $tGot += (int)$c['score'];
                if ($c['status'] === 'fail') $blockers[] = $c['id'];
            }
            $pct = $tMax > 0 ? (int)round(($tGot / $tMax) * 100) : 0;
            $status = (empty($blockers) && $pct >= 80) ? 'ready' : ($pct >= 50 ? 'partial' : 'not_ready');
            return ['score_pct' => $pct, 'status' => $status, 'blockers' => $blockers];
        };

        $tiers = [
            'tier1_passi_iso27001' => $calcTier([
                'https_tls_transport', 'audit_pseudonymization', 'csp_nonce_enforce',
                'fail_closed_crypto', 'fido2_passkeys_policy', 'audit_chain_and_siem', 'sdlc_governance_sbom'
            ]),
            'tier2_cspn_eucc' => $calcTier([
                'https_tls_transport', 'cnsa2_no_weak_curves', 'e2ee_user_spaces', 'csp_nonce_enforce',
                'external_origin_isolation', 'fail_closed_crypto', 'fido2_passkeys_policy', 'audit_chain_and_siem', 'sdlc_governance_sbom'
            ]),
            'tier3_secnumcloud' => $calcTier([
                'https_tls_transport', 'cnsa2_no_weak_curves', 'e2ee_user_spaces', 'sovereign_ai_guard',
                'csp_nonce_enforce', 'external_origin_isolation', 'fail_closed_crypto', 'kms_hsm_master_key',
                'fido2_passkeys_policy', 'audit_chain_and_siem', 'sdlc_governance_sbom'
            ])
        ];

        return [
            'success'      => true,
            'status'       => 200,
            'evaluated_at' => gmdate('c'),
            'score_pct'    => $scorePct,
            'summary'      => [
                'total'  => count($checks),
                'passed' => $passed,
                'warned' => $warned,
                'failed' => $failed
            ],
            'tiers'        => $tiers,
            'checks'       => $checks,
            'sdlc_files'   => $sdlcFiles,
            'crypto_diag'  => $diag,
            'audit_chain'  => [
                'valid'        => $chainValid,
                'checked'      => (int)($chain['checked'] ?? 0),
                'broken_count' => (int)($chain['broken_count'] ?? 0),
                'head_hash'    => (string)($chain['head_hash'] ?? '')
            ]
        ];
    }

    /**
     * Generates an on-demand CycloneDX 1.5 or SPDX 2.3 SBOM for the running instance.
     */
    public static function generateSbom(string $projectRoot, string $format = 'cyclonedx'): array {
        $root = self::normalizeRoot($projectRoot);
        $codeRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/');
        $fmt = strtolower(trim($format));
        if (!in_array($fmt, ['cyclonedx', 'spdx'], true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid SBOM format (expected cyclonedx or spdx).'];
        }
        if (!self::ensureSbomGeneratorLoaded($root)) {
            return ['success' => false, 'status' => 500, 'error' => 'SBOM generator module not found.'];
        }
        $scanRoot = is_dir($root . '/system/kernel') ? $root : $codeRoot;
        $sbom = ($fmt === 'spdx')
            ? \Atelier\Tools\SbomGenerator::buildSpdx($scanRoot)
            : \Atelier\Tools\SbomGenerator::buildCycloneDx($scanRoot);
        $json = json_encode($sbom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $sha384 = hash('sha384', $json);
        $count = ($fmt === 'spdx') ? count($sbom['packages'] ?? []) : count($sbom['components'] ?? []);

        return [
            'success'          => true,
            'status'           => 200,
            'format'           => $fmt,
            'filename'         => ($fmt === 'spdx') ? 'atelier-sbom.spdx.json' : 'atelier-sbom.cdx.json',
            'mime'             => 'application/json; charset=utf-8',
            'components_count' => $count,
            'sha384'           => $sha384,
            'content'          => $json,
            'sbom'             => $sbom
        ];
    }

    /**
     * Generates a 1-click tamper-evident technical evidence dossier (JSON or Markdown)
     * ready for PASSI / ISO 27001 / CSPN / Common Criteria assessors. Zero secrets included.
     */
    public static function generateEvidenceDossier(string $projectRoot, string $format = 'json', ?array $serverOverride = null): array {
        $root = self::normalizeRoot($projectRoot);
        $fmt = strtolower(trim($format));
        if (!in_array($fmt, ['json', 'markdown', 'md'], true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid dossier format (expected json or markdown).'];
        }
        $isMd = ($fmt === 'markdown' || $fmt === 'md');

        $readiness = self::evaluateReadiness($root, $serverOverride);
        $cryptoPol = CryptoPolicyService::getPolicy($root);
        $hardPol = HardeningService::getPolicyForAdmin($root);
        // Strip any *_enc fields defensively (defense in depth)
        unset($hardPol['kms_token_enc'], $hardPol['siem_secret_enc']);

        $credsRes = WebAuthnService::listCredentials($root);
        $creds = is_array($credsRes['credentials'] ?? null) ? $credsRes['credentials'] : [];
        $curveCounts = [];
        foreach ($creds as $c) {
            $cv = (string)($c['curve'] ?? 'unknown');
            $curveCounts[$cv] = ($curveCounts[$cv] ?? 0) + 1;
        }

        $sbomRes = self::generateSbom($root, 'cyclonedx');
        $version = self::ensureSbomGeneratorLoaded($root)
            ? \Atelier\Tools\SbomGenerator::resolveVersion(is_dir($root . '/system/kernel') ? $root : dirname(__DIR__, 3))
            : '1.0.0';

        $payload = [
            'schema'           => 'atelier-compliance-dossier/v1',
            'generated_at'     => gmdate('c'),
            'atelier_version'  => $version,
            'php_version'      => PHP_VERSION,
            'readiness'        => [
                'score_pct'   => $readiness['score_pct'],
                'summary'     => $readiness['summary'],
                'tiers'       => $readiness['tiers'],
                'checks'      => $readiness['checks'],
                'sdlc_files'  => $readiness['sdlc_files']
            ],
            'policies'         => [
                'crypto'    => $cryptoPol,
                'hardening' => $hardPol
            ],
            'diagnostics'      => [
                'crypto_modules' => $readiness['crypto_diag'],
                'audit_chain'    => $readiness['audit_chain'],
                'webauthn'       => [
                    'enrolled_count' => count($creds),
                    'curves'         => $curveCounts
                ]
            ],
            'sbom_summary'     => [
                'format'           => 'CycloneDX 1.5',
                'components_count' => (int)($sbomRes['components_count'] ?? 0),
                'sha384'           => (string)($sbomRes['sha384'] ?? '')
            ]
        ];

        $canonicalJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sha384 = hash('sha384', (string)$canonicalJson);
        $activeKid = CredentialVault::getActiveKeyId($root);
        $sealKey = CredentialVault::derivePurposeKey($root, 'compliance-dossier-v1', $activeKid);
        $hmac = hash_hmac('sha384', (string)$canonicalJson, $sealKey);
        $seal = [
            'alg'         => 'SHA-384+HMAC-SHA-384',
            'kid'         => $activeKid,
            'sha384'      => $sha384,
            'hmac_sha384' => $hmac
        ];

        AuditLogger::log($root, 'compliance_dossier_exported', 'compliance_dossier', 'ok', [
            'format'    => $isMd ? 'markdown' : 'json',
            'score_pct' => $readiness['score_pct'],
            'sha384'    => substr($sha384, 0, 24)
        ]);

        $dateSlug = gmdate('Ymd-His');
        if ($isMd) {
            $md = self::renderMarkdownReport($payload, $seal);
            return [
                'success'  => true,
                'status'   => 200,
                'format'   => 'markdown',
                'filename' => "atelier-compliance-dossier-{$dateSlug}.md",
                'mime'     => 'text/markdown; charset=utf-8',
                'seal'     => $seal,
                'content'  => $md
            ];
        }

        $envelope = [
            'dossier' => $payload,
            'seal'    => $seal
        ];
        return [
            'success'  => true,
            'status'   => 200,
            'format'   => 'json',
            'filename' => "atelier-compliance-dossier-{$dateSlug}.json",
            'mime'     => 'application/json; charset=utf-8',
            'seal'     => $seal,
            'dossier'  => $payload,
            'content'  => json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        ];
    }

    /**
     * Verifies a previously exported JSON compliance dossier's SHA-384 + HMAC-SHA-384 seal.
     */
    public static function verifyDossierSeal(string $projectRoot, array $dossierPayload, array $seal): bool {
        $root = self::normalizeRoot($projectRoot);
        $canonicalJson = json_encode($dossierPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($canonicalJson)) return false;
        $expectedSha = hash('sha384', $canonicalJson);
        if (!hash_equals($expectedSha, (string)($seal['sha384'] ?? ''))) {
            return false;
        }
        $recHmac = (string)($seal['hmac_sha384'] ?? '');
        if ($recHmac === '') return false;
        $kid = isset($seal['kid']) && is_string($seal['kid']) ? $seal['kid'] : null;
        if ($kid !== null && $kid !== '') {
            $k = CredentialVault::derivePurposeKey($root, 'compliance-dossier-v1', $kid);
            if (hash_equals(hash_hmac('sha384', $canonicalJson, $k), $recHmac)) {
                return true;
            }
        }
        foreach (CredentialVault::deriveAllPurposeKeys($root, 'compliance-dossier-v1') as $k) {
            if (hash_equals(hash_hmac('sha384', $canonicalJson, $k), $recHmac)) {
                return true;
            }
        }
        return false;
    }

    private static function renderMarkdownReport(array $payload, array $seal): string {
        $r = $payload['readiness'];
        $lines = [
            '# Atelier by GallusTech — Technical Compliance & Audit Evidence Dossier',
            '',
            '- **Generated At (UTC)**: `' . $payload['generated_at'] . '`',
            '- **Atelier Version**: `' . $payload['atelier_version'] . '`',
            '- **PHP Runtime**: `' . $payload['php_version'] . '`',
            '- **Overall Readiness Score**: **' . (int)$r['score_pct'] . '%** ('
                . (int)$r['summary']['passed'] . ' pass, '
                . (int)$r['summary']['warned'] . ' warn, '
                . (int)$r['summary']['failed'] . ' fail)',
            '- **Integrity Seal (`SHA-384`)**: `' . $seal['sha384'] . '`',
            '- **Keyed Seal (`HMAC-SHA-384`)**: `' . $seal['hmac_sha384'] . '`',
            '',
            '## 1. Certification Tier Readiness',
            '',
            '| Certification Tier | Score | Status | Blocking Checks |',
            '|---|---:|---|---|'
        ];
        $tierLabels = [
            'tier1_passi_iso27001' => 'Tier 1 — PASSI (ANSSI) / ISO 27001 / HDS / SOC 2',
            'tier2_cspn_eucc'      => 'Tier 2 — CSPN (ANSSI) / Common Criteria EUCC / FIPS 140-3',
            'tier3_secnumcloud'    => 'Tier 3 — SecNumCloud 3.2 / BSI C5 / EUCS / DR'
        ];
        foreach ($tierLabels as $k => $label) {
            $t = $r['tiers'][$k] ?? ['score_pct' => 0, 'status' => 'not_ready', 'blockers' => []];
            $blk = empty($t['blockers']) ? 'None' : implode(', ', $t['blockers']);
            $lines[] = "| {$label} | **{$t['score_pct']}%** | `{$t['status']}` | {$blk} |";
        }

        $lines[] = '';
        $lines[] = '## 2. Automated Security Controls Checklist';
        $lines[] = '';
        $lines[] = '| Control ID | Category | Status | Weight | Evidence / Detail |';
        $lines[] = '|---|---|---|---:|---|';
        foreach ($r['checks'] as $c) {
            $icon = $c['status'] === 'pass' ? 'PASS' : ($c['status'] === 'warn' ? 'WARN' : 'FAIL');
            $detail = str_replace('|', '\\|', (string)$c['detail']);
            $lines[] = "| `{$c['id']}` | `{$c['category']}` | **{$icon}** | {$c['score']}/{$c['weight']} | {$detail} |";
        }

        $lines[] = '';
        $lines[] = '## 3. Supply Chain & Audit Chain Snapshot';
        $lines[] = '';
        $ac = $payload['diagnostics']['audit_chain'];
        $sb = $payload['sbom_summary'];
        $lines[] = '- **Audit Hash-Chain (`SHA-384`)**: `' . (!empty($ac['valid']) ? 'VALID' : 'BROKEN') . '` (' . (int)$ac['checked'] . ' entries checked, head: `' . ($ac['head_hash'] ?: 'empty') . '`)';
        $lines[] = '- **CycloneDX 1.5 SBOM**: ' . (int)$sb['components_count'] . ' components, `SHA-384`: `' . $sb['sha384'] . '`';
        $lines[] = '- **WebAuthn Passkeys**: ' . (int)$payload['diagnostics']['webauthn']['enrolled_count'] . ' enrolled credential(s)';
        $lines[] = '';

        return implode("\n", $lines);
    }
}
