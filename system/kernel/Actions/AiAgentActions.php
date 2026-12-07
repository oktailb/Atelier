<?php
/**
 * Atelier by GallusTech - Phase E (Lot 1): AI Agent API Controller (`AiAgentActions`)
 *
 * Exposes CSRF-protected, session-scoped API actions:
 *   - `ai_get_config`        : Returns sanitized user AI config, available presets, policy status & admin policy (admin only)
 *   - `ai_save_user_config`  : Persists encrypted user LLM profiles, active model, autonomy level & per-app permissions
 *   - `ai_save_admin_policy` : Admin-only global policy (enabled, allow_private_lan, allowed_domains, rate limit, shared provider)
 *   - `ai_test_profile`      : Tests connectivity & discovers models for a saved or unsaved profile (anti-SSRF enforced)
 *   - `ai_chat`              : Server-side LLM completion proxy with rate limiting & normalized tool-calling
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\AI\AiSettings;
use Atelier\Kernel\AI\AiUsageLedger;
use Atelier\Kernel\AI\LlmGateway;
use Atelier\Kernel\AI\LlmPricingCatalog;
use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\RateLimiter;

class AiAgentActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        if ($action === 'ai_get_config') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $isAdmin = AuthManager::isAdminLoggedIn();
            $policy = AiSettings::loadAdminPolicy($project_root);
            $canUse = AiSettings::canCurrentUserUseAgent($project_root, $base_dir);

            $userUiCfg = AiSettings::getUserConfigForUi($project_root);
            $cryptoPol = \Atelier\Kernel\Security\CryptoPolicyService::getPolicy($project_root);
            if (isset($userUiCfg['profiles']) && is_array($userUiCfg['profiles'])) {
                foreach ($userUiCfg['profiles'] as &$profUi) {
                    if (is_array($profUi)) {
                        $profUi['is_sovereign'] = \Atelier\Kernel\Security\CryptoPolicyService::isProfileInherentlySovereign($project_root, $profUi);
                    }
                }
                unset($profUi);
            }
            $sharedProfSov = !empty($policy['shared_provider_enabled'])
                ? \Atelier\Kernel\Security\CryptoPolicyService::isProfileInherentlySovereign($project_root, (array)($policy['shared_provider'] ?? []))
                : false;

            $data = [
                'success'          => true,
                'can_use'          => $canUse,
                'presets'          => AiSettings::PROVIDER_PRESETS,
                'autonomy_levels'  => AiSettings::VALID_AUTONOMY_LEVELS,
                'public_policy'    => [
                    'enabled'                 => $policy['enabled'],
                    'allow_private_lan'       => $policy['allow_private_lan'],
                    'allowed_domains'         => $policy['allowed_domains'],
                    'max_tool_steps'          => $policy['max_tool_steps'],
                    'rate_limit_per_minute'   => $policy['rate_limit_per_minute'],
                    'shared_provider_enabled' => $policy['shared_provider_enabled'],
                    'shared_provider_label'   => $policy['shared_provider']['label'],
                    'shared_provider_model'   => $policy['shared_provider']['default_model'],
                    'shared_provider_models'  => $policy['shared_provider']['models'],
                    'shared_provider_sovereign' => $sharedProfSov
                ],
                'e2ee_ai_policy'   => [
                    'e2ee_active'                => ($cryptoPol['user_storage_mode'] === \Atelier\Kernel\Security\CryptoPolicyService::MODE_E2EE_ENCRYPTED),
                    'ai_e2ee_mode'               => (string)($cryptoPol['ai_e2ee_mode'] ?? \Atelier\Kernel\Security\CryptoPolicyService::AI_E2EE_SOVEREIGN_ONLY),
                    'block_third_party_cloud_ai' => !empty($cryptoPol['block_third_party_cloud_ai']),
                    'sovereign_ai_domains'       => (array)($cryptoPol['sovereign_ai_domains'] ?? [])
                ],
                'pricing_catalog'  => LlmPricingCatalog::getPublicCatalog(),
                'config'           => $userUiCfg
            ];
            if ($isAdmin) {
                $data['admin_policy'] = AiSettings::getAdminPolicyForUi($project_root);
            }
            return ['status' => 200, 'data' => $data];
        }

        if ($action === 'ai_save_user_config') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }
            $payload = isset($in['config']) && is_array($in['config']) ? $in['config'] : $in;
            $res = AiSettings::saveUserConfig($project_root, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'ai_save_admin_policy') {
            if (!AuthManager::isAdminLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
            }
            $payload = isset($in['policy']) && is_array($in['policy']) ? $in['policy'] : $in;
            $res = AiSettings::saveAdminPolicy($project_root, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'ai_test_profile') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }

            $policy = AiSettings::loadAdminPolicy($project_root);
            $scope = AiSettings::getCurrentActorScope() ?: 'anon';
            $rlKey = 'ai_test_' . md5($scope . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 20, 60)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);

            $profileId = trim((string)($in['profile_id'] ?? ''));
            $profileIn = is_array($in['profile'] ?? null) ? $in['profile'] : [];
            $isSharedTest = ($profileId === '__shared__' || !empty($in['is_shared']));
            $providedKey = isset($profileIn['api_key']) ? trim((string)$profileIn['api_key']) : '';
            $requestedBase = isset($profileIn['base_url']) ? trim((string)$profileIn['base_url']) : '';

            $extractOrigin = static function (string $url): string {
                $p = @parse_url(trim($url));
                if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
                    return '';
                }
                $scheme = strtolower((string)$p['scheme']);
                $host = strtolower((string)$p['host']);
                $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
                return $scheme . '://' . $host . ':' . $port;
            };

            if ($isSharedTest) {
                if (!AuthManager::isAdminLoggedIn()) {
                    return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_admin_required')]];
                }
                $sp = $policy['shared_provider'];
                $savedBase = trim((string)($sp['base_url'] ?? ''));
                $effectiveBase = $requestedBase !== '' ? $requestedBase : $savedBase;
                $dec = $sp['api_key_enc'] !== ''
                    ? \Atelier\Kernel\Storage\CredentialVault::decryptJson($project_root, (string)$sp['api_key_enc'])
                    : [];
                $savedKey = (string)($dec['api_key'] ?? '');
                // SEC-AUD-09: Never transmit a stored API key to a different origin than the saved profile
                if ($providedKey === '' && $savedKey !== '' && $requestedBase !== ''
                    && $extractOrigin($requestedBase) !== $extractOrigin($savedBase)) {
                    return ['status' => 400, 'data' => ['success' => false, 'error' => 'Changing base_url requires explicitly providing an API key.']];
                }
                $effective = [
                    'type'     => (string)($profileIn['type'] ?? $sp['type']),
                    'base_url' => $effectiveBase,
                    'api_key'  => $providedKey !== '' ? $providedKey : $savedKey
                ];
            } else {
                $saved = $profileId !== ''
                    ? AiSettings::resolveProfileForExecution($project_root, $profileId)
                    : null;
                $savedBase = trim((string)($saved['base_url'] ?? ''));
                $effectiveBase = $requestedBase !== '' ? $requestedBase : $savedBase;
                $savedKey = (string)($saved['api_key'] ?? '');
                if ($providedKey === '' && $savedKey !== '' && $requestedBase !== ''
                    && $extractOrigin($requestedBase) !== $extractOrigin($savedBase)) {
                    return ['status' => 400, 'data' => ['success' => false, 'error' => 'Changing base_url requires explicitly providing an API key.']];
                }
                $effective = [
                    'type'     => (string)($profileIn['type'] ?? ($saved['type'] ?? 'openai_compat')),
                    'base_url' => $effectiveBase,
                    'api_key'  => $providedKey !== '' ? $providedKey : $savedKey
                ];
            }

            // AUD-J-05: Enforce E2EE Sovereign AI isolation on profile connectivity tests as well
            if (!\Atelier\Kernel\Security\CryptoPolicyService::isSovereignAiProfile($project_root, $effective)) {
                AuditLogger::log($project_root, 'ai_cloud_blocked_e2ee', (string)($effective['type'] ?? 'cloud'), 'blocked', ['action' => 'ai_test_profile']);
                return [
                    'status' => 403,
                    'data'   => [
                        'success' => false,
                        'code'    => 'e2ee_cloud_ai_blocked',
                        'error'   => 'Third-party cloud LLM providers are blocked while E2EE Sovereign AI isolation is active. Use a local/LAN provider (Ollama, vLLM, LM Studio) or allowlist a sovereign enclave domain.'
                    ]
                ];
            }

            $res = LlmGateway::testAndDiscoverModels(
                $effective,
                (bool)$policy['allow_private_lan'],
                (array)$policy['allowed_domains']
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'ai_chat') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }

            $policy = AiSettings::loadAdminPolicy($project_root);
            $scope = AiSettings::getCurrentActorScope() ?: 'anon';
            $rlKey = 'ai_chat_' . md5($scope . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, (int)$policy['rate_limit_per_minute'], 60)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);

            $messages = is_array($in['messages'] ?? null) ? $in['messages'] : [];
            if (empty($messages) || count($messages) > 60) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Messages array is required (1-60 messages).']];
            }

            $profileId = trim((string)($in['profile_id'] ?? ''));
            $model = trim((string)($in['model'] ?? ''));
            $profile = AiSettings::resolveProfileForExecution($project_root, $profileId, $model);
            if ($profile === null) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'No AI provider profile configured. Configure one in Control Panel → AI & Agent.']];
            }

            // Phase J, Lot 2: Enforce 3-level E2EE AI policy (`sovereign_only`, `cloud_no_e2ee_context`, `allow_cloud_with_warning`)
            $hasE2eeContext = !empty($in['has_e2ee_context']);
            if (!$hasE2eeContext) {
                foreach ($messages as $mCheck) {
                    $mContent = is_array($mCheck) ? (string)($mCheck['content'] ?? '') : '';
                    if ($mContent !== '' && strpos($mContent, '[E2EE_VAULT_CONTEXT]') !== false) {
                        $hasE2eeContext = true;
                        break;
                    }
                }
            }
            $aiEval = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($project_root, $profile, $hasE2eeContext);
            if (empty($aiEval['allowed'])) {
                AuditLogger::log($project_root, 'ai_cloud_blocked_e2ee', (string)($profile['type'] ?? 'cloud'), 'blocked', [
                    'mode'             => $aiEval['mode'],
                    'has_e2ee_context' => $hasE2eeContext
                ]);
                return [
                    'status' => 403,
                    'data'   => [
                        'success' => false,
                        'code'    => (string)$aiEval['code'],
                        'error'   => (string)$aiEval['error']
                    ]
                ];
            }
            if (!empty($aiEval['cloud_e2ee_warning'])) {
                AuditLogger::log($project_root, 'ai_cloud_e2ee_with_warning', (string)($profile['type'] ?? 'cloud'), 'ok', [
                    'mode'             => $aiEval['mode'],
                    'has_e2ee_context' => $hasE2eeContext
                ]);
            }

            $userCfg = AiSettings::getUserConfigForUi($project_root);
            $tools = is_array($in['tools'] ?? null) ? array_slice($in['tools'], 0, 50) : [];
            $options = [
                'max_tokens'      => isset($in['max_tokens']) ? (int)$in['max_tokens'] : 2048,
                'temperature'     => isset($in['temperature']) ? (float)$in['temperature'] : 0.3,
                'context_caching' => array_key_exists('context_caching', $in) ? !empty($in['context_caching']) : !empty($userCfg['context_caching']),
                'thinking_budget' => isset($in['thinking_budget']) ? (string)$in['thinking_budget'] : (string)($userCfg['thinking_budget'] ?? 'auto'),
                'eco_mode'        => isset($in['eco_mode']) ? (string)$in['eco_mode'] : (string)($userCfg['eco_mode'] ?? 'standard'),
                'cached_content'  => isset($in['cached_content']) ? trim((string)$in['cached_content']) : ''
            ];

            $res = LlmGateway::chat(
                $profile,
                $messages,
                $tools,
                $options,
                (bool)$policy['allow_private_lan'],
                (array)$policy['allowed_domains']
            );

            // Persist lightweight FinOps & real-time rate-limit telemetry per user/profile
            if ($scope !== 'anon' && (!empty($res['success']) || !empty($res['rate_limits']) || (int)($res['status'] ?? 0) === 429)) {
                $u = is_array($res['usage'] ?? null) ? $res['usage'] : [];
                $ce = is_array($res['cost_estimate'] ?? null) ? $res['cost_estimate'] : [];
                AiUsageLedger::recordCall($project_root, $scope, [
                    'profile_id'         => (string)($profile['id'] ?? 'default'),
                    'provider'           => (string)($profile['type'] ?? 'openai_compat'),
                    'model'              => (string)($res['model'] ?? $profile['model'] ?? ''),
                    'input_tokens'       => (int)($u['input_tokens'] ?? 0),
                    'output_tokens'      => (int)($u['output_tokens'] ?? 0),
                    'thought_tokens'     => (int)($u['thought_tokens'] ?? 0),
                    'cached_tokens'      => (int)($u['cached_tokens'] ?? 0),
                    'cost_usd'           => (float)($ce['cost_usd'] ?? 0.0),
                    'saved_by_cache_usd' => (float)($ce['saved_by_cache_usd'] ?? 0.0),
                    'local_free'         => !empty($ce['local_free']),
                    'status'             => (int)($res['status'] ?? 200),
                    'rate_limits'        => is_array($res['rate_limits'] ?? null) ? $res['rate_limits'] : null
                ]);
            }

            AuditLogger::log($project_root, 'ai_chat', $profile['type'] . ':' . $profile['model'], !empty($res['success']) ? 'ok' : 'failed', [
                'profile_id' => $profile['id'],
                'tools_cnt'  => count($tools)
            ]);

            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'ai_get_quotas') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $scope = AiSettings::getCurrentActorScope();
            if ($scope === null) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $userCfg = AiSettings::getUserConfigForUi($project_root, $scope);
            $policy = AiSettings::loadAdminPolicy($project_root);
            $summary = AiUsageLedger::getQuotaSummary($project_root, $scope, $userCfg, $policy);
            return ['status' => 200, 'data' => $summary];
        }

        if ($action === 'ai_reset_usage_ledger') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            $scope = AiSettings::getCurrentActorScope();
            if ($scope === null) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            AiUsageLedger::resetUserLedger($project_root, $scope);
            AuditLogger::log($project_root, 'ai_reset_usage_ledger', $scope, 'ok');
            return ['status' => 200, 'data' => ['success' => true]];
        }

        if ($action === 'ai_count_tokens') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }

            $policy = AiSettings::loadAdminPolicy($project_root);
            $scope = AiSettings::getCurrentActorScope() ?: 'anon';
            $rlKey = 'ai_count_' . md5($scope . '|' . RateLimiter::getClientIp());
            if (!RateLimiter::check($rlKey, 60, 60)) {
                return ['status' => 429, 'data' => ['success' => false, 'error' => __t('api.err_rate_limit')]];
            }
            RateLimiter::increment($rlKey);

            $messages = is_array($in['messages'] ?? null) ? $in['messages'] : [];
            if (empty($messages) || count($messages) > 60) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Messages array is required (1-60 messages).']];
            }

            $profileId = trim((string)($in['profile_id'] ?? ''));
            $model = trim((string)($in['model'] ?? ''));
            $profile = AiSettings::resolveProfileForExecution($project_root, $profileId, $model);
            if ($profile === null) {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'No AI provider profile configured.']];
            }

            // Phase J, Lot 2: Enforce 3-level E2EE AI policy on token counting (prompts are transmitted to provider)
            $hasE2eeContext = !empty($in['has_e2ee_context']);
            if (!$hasE2eeContext) {
                foreach ($messages as $mCheck) {
                    $mContent = is_array($mCheck) ? (string)($mCheck['content'] ?? '') : '';
                    if ($mContent !== '' && strpos($mContent, '[E2EE_VAULT_CONTEXT]') !== false) {
                        $hasE2eeContext = true;
                        break;
                    }
                }
            }
            $aiEval = \Atelier\Kernel\Security\CryptoPolicyService::evaluateAiRequestPolicy($project_root, $profile, $hasE2eeContext);
            if (empty($aiEval['allowed'])) {
                AuditLogger::log($project_root, 'ai_cloud_blocked_e2ee', (string)($profile['type'] ?? 'cloud'), 'blocked', [
                    'action'           => 'ai_count_tokens',
                    'mode'             => $aiEval['mode'],
                    'has_e2ee_context' => $hasE2eeContext
                ]);
                return [
                    'status' => 403,
                    'data'   => [
                        'success' => false,
                        'code'    => (string)$aiEval['code'],
                        'error'   => (string)$aiEval['error']
                    ]
                ];
            }

            $tools = is_array($in['tools'] ?? null) ? array_slice($in['tools'], 0, 50) : [];
            $res = LlmGateway::countTokens(
                $profile,
                $messages,
                $tools,
                (bool)$policy['allow_private_lan'],
                (array)$policy['allowed_domains']
            );
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'ai_get_history') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }
            $history = AiSettings::loadUserCopilotHistory($project_root);
            return [
                'status' => 200,
                'data'   => array_merge(['success' => true], $history)
            ];
        }

        if ($action === 'ai_save_history') {
            if (!AuthManager::isLoggedIn()) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
            }
            if (!AiSettings::canCurrentUserUseAgent($project_root, $base_dir)) {
                return ['status' => 403, 'data' => ['success' => false, 'error' => 'AI Agent is disabled for your account.']];
            }
            $payload = isset($in['history']) && is_array($in['history']) ? $in['history'] : $in;
            $res = AiSettings::saveUserCopilotHistory($project_root, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
