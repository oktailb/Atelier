<?php
/**
 * Atelier by GallusTech - Kernel Hardening, FIDO2 Passkeys, KMS/HSM & SIEM API Actions (Phase J, Lot 3)
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\WebAuthnService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\ComplianceService;
use Atelier\Kernel\Security\CryptoPolicyService;
use Atelier\Kernel\Security\HardeningService;
use Atelier\Kernel\Security\KmsConnector;
use Atelier\Kernel\Security\RateLimiter;

class HardeningActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        // 1. Browser CSP Violation Collector (rate-limited, accepts application/csp-report or JSON)
        if ($action === 'csp_report') {
            $rlKey = 'csp_rep_' . md5(RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 60, 60)) {
                return ['status' => 429, 'data' => ['success' => false]];
            }
            RateLimiter::increment($rlKey);
            $payload = is_array($raw_body) && !empty($raw_body) ? $raw_body : [];
            if (empty($payload)) {
                $rawStr = (string)@file_get_contents('php://input');
                $decoded = @json_decode($rawStr, true);
                if (is_array($decoded)) $payload = $decoded;
            }
            $res = HardeningService::recordCspViolation($project_root, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // 2. SuperAdmin-only Hardening, KMS/HSM, CSP & SIEM controls
        if ($action === 'hardening_get_overview') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = HardeningService::getAdminOverview($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'hardening_save_policy') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $input = is_array($in['policy'] ?? null) ? $in['policy'] : $in;
            $res = HardeningService::savePolicy($project_root, $input);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'hardening_test_kms') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = KmsConnector::testConnection($project_root, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'hardening_rotate_vault_key') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = KmsConnector::rotateLocalMasterKey($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'hardening_verify_audit_chain') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $limit = isset($in['limit']) ? (int)$in['limit'] : 500;
            $res = AuditLogger::verifyChain($project_root, $limit);
            return ['status' => 200, 'data' => $res];
        }

        if ($action === 'hardening_test_siem') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = AuditLogger::testSiemConnection($project_root, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'hardening_clear_csp_violations') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = HardeningService::clearCspViolations($project_root);
            return ['status' => 200, 'data' => $res];
        }

        // 3. Passkeys / WebAuthn (FIDO2) Ceremonies
        if ($action === 'webauthn_reg_begin') {
            $res = WebAuthnService::beginRegistration($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'webauthn_reg_finish') {
            $res = WebAuthnService::finishRegistration($project_root, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'webauthn_list_credentials') {
            $actorId = CryptoPolicyService::resolveVaultActorId($project_root);
            if ($actorId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Authenticated account required.']];
            }
            $allForAdmin = !empty($in['all']) && AuthManager::isSuperAdminLoggedIn();
            $res = WebAuthnService::listCredentials($project_root, $allForAdmin ? null : $actorId);
            return ['status' => 200, 'data' => $res];
        }

        if ($action === 'webauthn_revoke_credential') {
            $actorId = CryptoPolicyService::resolveVaultActorId($project_root);
            if ($actorId === 0) {
                return ['status' => 401, 'data' => ['success' => false, 'error' => 'Authenticated account required.']];
            }
            $fp = trim((string)($in['fingerprint'] ?? ''));
            $res = WebAuthnService::revokeCredential($project_root, $fp, $actorId, AuthManager::isSuperAdminLoggedIn());
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'webauthn_auth_begin') {
            $rlKey = 'webauthn_auth_' . md5(RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 20, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);
            $res = WebAuthnService::beginAuthentication($project_root, (string)($in['username'] ?? ''));
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'webauthn_auth_finish') {
            $rlKey = 'webauthn_auth_fin_' . md5(RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 15, 300)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);
            $res = WebAuthnService::finishAuthentication($project_root, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        // 4. Phase J (Lot 4): Compliance Readiness Dashboard, Evidence Dossier & SBOM (SuperAdmin Only)
        if ($action === 'compliance_get_dashboard') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $res = ComplianceService::evaluateReadiness($project_root);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'compliance_export_dossier') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $fmt = (string)($in['format'] ?? 'json');
            $res = ComplianceService::generateEvidenceDossier($project_root, $fmt);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'compliance_generate_sbom') {
            if (!AuthManager::isSuperAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $fmt = (string)($in['format'] ?? 'cyclonedx');
            $res = ComplianceService::generateSbom($project_root, $fmt);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
