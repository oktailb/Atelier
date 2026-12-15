<?php
/**
 * Atelier by GallusTech - Phase E (Lot 1): Universal AI Agent Settings & Encrypted User Profiles
 *
 * Security invariants:
 * - User LLM profiles & API keys are NEVER stored in `users.preferences_json` (which is exposed to JS boot).
 * - Each user's profiles are stored in `storage/ai_profiles/<scope>.enc.json` (protected by `.htaccess` Deny from all)
 *   encrypted at rest via `CredentialVault` (AES-256-GCM).
 * - Plaintext API keys are NEVER returned to the browser (`has_api_key: bool` only).
 * - Admin policy (`storage/ai_settings.json`) governs global activation, private LAN access (Ollama/vLLM),
 *   allowed domains, rate limits, max tool steps, and optional instance-wide shared provider.
 */

namespace Atelier\Kernel\AI;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\FS\PermissionsManager;
use Atelier\Kernel\Storage\CredentialVault;

class AiSettings {

    public const VALID_PROVIDER_TYPES = ['openai_compat', 'anthropic', 'gemini', 'ollama'];
    public const VALID_AUTONOMY_LEVELS = ['read_only', 'assisted', 'autonomous_app'];
    public const VALID_THINKING_BUDGETS = ['auto', 'off', 'low', 'medium', 'high'];
    public const VALID_ECO_MODES = ['standard', 'flex', 'batch'];
    public const MAX_PROFILES_PER_USER = 10;

    public const PROVIDER_PRESETS = [
        'openai' => [
            'label'            => 'OpenAI',
            'type'             => 'openai_compat',
            'base_url'         => 'https://api.openai.com/v1',
            'default_model'    => 'gpt-4o-mini',
            'suggested_models' => ['gpt-4o-mini', 'gpt-4o', 'o4-mini'],
            'docs_url'         => 'https://platform.openai.com/api-keys',
            'help_key'         => 'ai.help_openai',
            'requires_api_key' => true
        ],
        'anthropic' => [
            'label'            => 'Anthropic Claude',
            'type'             => 'anthropic',
            'base_url'         => 'https://api.anthropic.com',
            'default_model'    => 'claude-sonnet-4-20250514',
            'suggested_models' => ['claude-sonnet-4-20250514', 'claude-3-5-haiku-latest'],
            'docs_url'         => 'https://console.anthropic.com/settings/keys',
            'help_key'         => 'ai.help_anthropic',
            'requires_api_key' => true
        ],
        'gemini' => [
            'label'            => 'Google Gemini',
            'type'             => 'gemini',
            'base_url'         => 'https://generativelanguage.googleapis.com',
            'default_model'    => 'gemini-2.5-flash',
            'suggested_models' => ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-2.0-flash'],
            'docs_url'         => 'https://aistudio.google.com/apikey',
            'help_key'         => 'ai.help_gemini',
            'requires_api_key' => true
        ],
        'openrouter' => [
            'label'            => 'OpenRouter',
            'type'             => 'openai_compat',
            'base_url'         => 'https://openrouter.ai/api/v1',
            'default_model'    => 'google/gemini-2.5-flash',
            'suggested_models' => ['google/gemini-2.5-flash', 'anthropic/claude-sonnet-4', 'openai/gpt-4o-mini'],
            'docs_url'         => 'https://openrouter.ai/keys',
            'help_key'         => 'ai.help_openrouter',
            'requires_api_key' => true
        ],
        'mistral' => [
            'label'            => 'Mistral AI',
            'type'             => 'openai_compat',
            'base_url'         => 'https://api.mistral.ai/v1',
            'default_model'    => 'mistral-small-latest',
            'suggested_models' => ['mistral-small-latest', 'mistral-large-latest', 'codestral-latest'],
            'docs_url'         => 'https://console.mistral.ai/api-keys',
            'help_key'         => 'ai.help_mistral',
            'requires_api_key' => true
        ],
        'ollama' => [
            'label'            => 'Ollama (Local / LAN)',
            'type'             => 'ollama',
            'base_url'         => 'http://127.0.0.1:11434',
            'default_model'    => 'llama3.2',
            'suggested_models' => ['llama3.2', 'qwen2.5-coder:7b', 'mistral'],
            'docs_url'         => 'https://ollama.com/download',
            'help_key'         => 'ai.help_ollama',
            'requires_api_key' => false
        ],
        'openai_compat' => [
            'label'            => 'OpenAI-Compatible (vLLM / LM Studio / Custom)',
            'type'             => 'openai_compat',
            'base_url'         => '',
            'default_model'    => '',
            'suggested_models' => [],
            'docs_url'         => '',
            'help_key'         => 'ai.help_openai_compat',
            'requires_api_key' => false
        ]
    ];

    public const DEFAULT_ADMIN_POLICY = [
        'enabled'                   => true,
        'allow_authenticated_users' => true,
        'allow_private_lan'         => false,
        'allowed_domains'           => [],
        'rate_limit_per_minute'     => 30,
        'max_tool_steps'            => 15,
        'shared_provider_enabled'   => false,
        'shared_provider'           => [
            'label'         => 'Instance Default LLM',
            'type'          => 'openai_compat',
            'base_url'      => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
            'models'        => [],
            'api_key_enc'   => ''
        ]
    ];

    public const DEFAULT_USER_CONFIG = [
        'profiles'                    => [],
        'active_profile_id'           => '',
        'active_model'                => '',
        'auxiliary_profile_id'        => '',
        'auxiliary_model'             => '',
        'autonomy_level'              => 'assisted',
        'system_prompt'               => '',
        'max_tool_steps'              => 12,
        'vision_enabled'              => true,
        'disabled_apps'               => [],
        'context_caching'             => true,
        'auto_compact_threshold'      => 48000,
        'thinking_budget'             => 'auto',
        'eco_mode'                    => 'standard',
        'session_cost_cap_usd'        => 0.0,
        'weekly_cost_cap_usd'         => 0.0,
        'daily_request_cap'           => 0,
        'iteration_confirm_threshold' => 10
    ];

    public static function getProfilesDir(string $projectRoot): string {
        $dir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/') . '/ai_profiles';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Deny from all\n", LOCK_EX);
        }
        return $dir;
    }

    public static function getCurrentActorScope(): ?string {
        $user = AuthManager::getCurrentUser();
        if ($user && !empty($user['id'])) {
            return 'u_' . (int)$user['id'];
        }
        if (AuthManager::isAdminLoggedIn()) {
            return 'admin';
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Admin Policy (`storage/ai_settings.json`)
    // -------------------------------------------------------------------------

    public static function loadAdminPolicy(string $projectRoot): array {
        $raw = ConfigStore::get('ai_settings', [], $projectRoot);
        if (!is_array($raw)) {
            $raw = [];
        }
        $policy = array_merge(self::DEFAULT_ADMIN_POLICY, $raw);
        $policy['enabled'] = !empty($policy['enabled']);
        $policy['allow_authenticated_users'] = array_key_exists('allow_authenticated_users', $raw)
            ? !empty($raw['allow_authenticated_users'])
            : true;
        $policy['allow_private_lan'] = !empty($policy['allow_private_lan']);
        $policy['allowed_domains'] = self::sanitizeDomainList($policy['allowed_domains'] ?? []);
        $policy['rate_limit_per_minute'] = max(1, min(300, (int)($policy['rate_limit_per_minute'] ?? 30)));
        $policy['max_tool_steps'] = max(1, min(25, (int)($policy['max_tool_steps'] ?? 10)));
        $policy['shared_provider_enabled'] = !empty($policy['shared_provider_enabled']);

        $spRaw = is_array($policy['shared_provider'] ?? null) ? $policy['shared_provider'] : [];
        $spType = in_array($spRaw['type'] ?? '', self::VALID_PROVIDER_TYPES, true) ? (string)$spRaw['type'] : 'openai_compat';
        $policy['shared_provider'] = [
            'label'         => mb_substr(trim((string)($spRaw['label'] ?? 'Instance Default LLM')) ?: 'Instance Default LLM', 0, 80),
            'type'          => $spType,
            'base_url'      => self::sanitizeBaseUrl((string)($spRaw['base_url'] ?? '')),
            'default_model' => self::sanitizeModelName((string)($spRaw['default_model'] ?? '')),
            'models'        => self::sanitizeModelList($spRaw['models'] ?? []),
            'api_key_enc'   => (string)($spRaw['api_key_enc'] ?? '')
        ];
        return $policy;
    }

    public static function getAdminPolicyForUi(string $projectRoot): array {
        $policy = self::loadAdminPolicy($projectRoot);
        $sp = $policy['shared_provider'];
        $policy['shared_provider'] = [
            'label'         => $sp['label'],
            'type'          => $sp['type'],
            'base_url'      => $sp['base_url'],
            'default_model' => $sp['default_model'],
            'models'        => $sp['models'],
            'has_api_key'   => ($sp['api_key_enc'] !== '')
        ];
        return $policy;
    }

    public static function saveAdminPolicy(string $projectRoot, array $input): array {
        if (!AuthManager::isAdminLoggedIn()) {
            return ['success' => false, 'status' => 403, 'error' => 'Administrator privileges required.'];
        }
        $current = self::loadAdminPolicy($projectRoot);

        $updated = [
            'enabled'                   => array_key_exists('enabled', $input) ? (bool)$input['enabled'] : $current['enabled'],
            'allow_authenticated_users' => array_key_exists('allow_authenticated_users', $input) ? (bool)$input['allow_authenticated_users'] : $current['allow_authenticated_users'],
            'allow_private_lan'         => array_key_exists('allow_private_lan', $input) ? (bool)$input['allow_private_lan'] : $current['allow_private_lan'],
            'allowed_domains'           => array_key_exists('allowed_domains', $input) ? self::sanitizeDomainList($input['allowed_domains']) : $current['allowed_domains'],
            'rate_limit_per_minute'     => array_key_exists('rate_limit_per_minute', $input) ? max(1, min(300, (int)$input['rate_limit_per_minute'])) : $current['rate_limit_per_minute'],
            'max_tool_steps'            => array_key_exists('max_tool_steps', $input) ? max(1, min(25, (int)$input['max_tool_steps'])) : $current['max_tool_steps'],
            'shared_provider_enabled'   => array_key_exists('shared_provider_enabled', $input) ? (bool)$input['shared_provider_enabled'] : $current['shared_provider_enabled'],
            'shared_provider'           => $current['shared_provider']
        ];

        if (isset($input['shared_provider']) && is_array($input['shared_provider'])) {
            $spIn = $input['shared_provider'];
            $spType = in_array($spIn['type'] ?? '', self::VALID_PROVIDER_TYPES, true)
                ? (string)$spIn['type']
                : $current['shared_provider']['type'];
            $prevBaseUrl = (string)($current['shared_provider']['base_url'] ?? '');
            $nextBaseUrl = array_key_exists('base_url', $spIn) ? self::sanitizeBaseUrl((string)$spIn['base_url']) : $prevBaseUrl;
            $apiKeyEnc = $current['shared_provider']['api_key_enc'];
            if (!empty($spIn['clear_api_key'])) {
                $apiKeyEnc = '';
            } elseif (isset($spIn['api_key']) && trim((string)$spIn['api_key']) !== '') {
                $apiKeyEnc = CredentialVault::encryptJson($projectRoot, ['api_key' => trim((string)$spIn['api_key'])]);
            } elseif ($apiKeyEnc !== '' && self::extractOrigin($nextBaseUrl) !== self::extractOrigin($prevBaseUrl)) {
                // Security (AUD-2026-16 / SEC-AUD-09): Changing base_url origin without supplying a new api_key MUST drop the old key
                $apiKeyEnc = '';
            }
            $updated['shared_provider'] = [
                'label'         => mb_substr(trim((string)($spIn['label'] ?? $current['shared_provider']['label'])) ?: 'Instance Default LLM', 0, 80),
                'type'          => $spType,
                'base_url'      => $nextBaseUrl,
                'default_model' => array_key_exists('default_model', $spIn) ? self::sanitizeModelName((string)$spIn['default_model']) : $current['shared_provider']['default_model'],
                'models'        => array_key_exists('models', $spIn) ? self::sanitizeModelList($spIn['models']) : $current['shared_provider']['models'],
                'api_key_enc'   => $apiKeyEnc
            ];
        }

        if (!ConfigStore::set('ai_settings', $updated, $projectRoot)) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to persist AI policy settings.'];
        }

        AuditLogger::log($projectRoot, 'ai_policy_updated', 'ai_settings', 'ok', [
            'enabled'                 => $updated['enabled'],
            'allow_private_lan'       => $updated['allow_private_lan'],
            'shared_provider_enabled' => $updated['shared_provider_enabled']
        ]);

        return [
            'success' => true,
            'status'  => 200,
            'policy'  => self::getAdminPolicyForUi($projectRoot)
        ];
    }

    /**
     * Checks whether the current authenticated session is allowed to use the AI Agent.
     */
    public static function canCurrentUserUseAgent(string $projectRoot, string $mediaDir): bool {
        if (!AuthManager::isLoggedIn()) {
            return false;
        }
        $policy = self::loadAdminPolicy($projectRoot);
        if (AuthManager::isAdminLoggedIn()) {
            return true;
        }
        if (empty($policy['enabled'])) {
            return false;
        }
        if (PermissionsManager::hasPermission('can_use_ai_agent', $mediaDir)) {
            return true;
        }
        if (!empty($policy['allow_authenticated_users'])) {
            // Respect explicit deny overrides at user or group tier
            $user = AuthManager::getCurrentUser();
            if ($user && !empty($user['id'])) {
                $overrides = PermissionsManager::decodeOverrides($user['permission_overrides'] ?? []);
                if (($overrides['can_use_ai_agent'] ?? '') === 'deny') {
                    return false;
                }
                return strtolower((string)($user['role'] ?? 'user')) !== 'guest';
            }
        }
        return false;
    }

    // -------------------------------------------------------------------------
    // Per-User Encrypted AI Config (`storage/ai_profiles/<scope>.enc.json`)
    // -------------------------------------------------------------------------

    private static function getScopeFilePath(string $projectRoot, string $scope): string {
        $safeScope = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope);
        return self::getProfilesDir($projectRoot) . '/' . $safeScope . '.enc.json';
    }

    public static function loadUserConfigRaw(string $projectRoot, ?string $scope = null): array {
        $resolvedScope = $scope ?? self::getCurrentActorScope();
        if ($resolvedScope === null || $resolvedScope === '') {
            return self::DEFAULT_USER_CONFIG;
        }
        $path = self::getScopeFilePath($projectRoot, $resolvedScope);
        if (!is_file($path)) {
            return self::DEFAULT_USER_CONFIG;
        }
        $wrapper = @json_decode((string)@file_get_contents($path), true);
        if (!is_array($wrapper) || empty($wrapper['enc'])) {
            return self::DEFAULT_USER_CONFIG;
        }
        $decoded = CredentialVault::decryptJson($projectRoot, (string)$wrapper['enc']);
        if (!is_array($decoded)) {
            return self::DEFAULT_USER_CONFIG;
        }
        return array_merge(self::DEFAULT_USER_CONFIG, $decoded);
    }

    /**
     * Returns the current user's AI configuration sanitized for the frontend UI (NEVER exposes API keys).
     */
    public static function getUserConfigForUi(string $projectRoot, ?string $scope = null): array {
        $raw = self::loadUserConfigRaw($projectRoot, $scope);
        $policy = self::loadAdminPolicy($projectRoot);
        $cleanProfiles = [];
        foreach ((array)($raw['profiles'] ?? []) as $p) {
            if (!is_array($p) || empty($p['id'])) continue;
            $cleanProfiles[] = [
                'id'            => (string)$p['id'],
                'label'         => (string)($p['label'] ?? 'LLM'),
                'type'          => (string)($p['type'] ?? 'openai_compat'),
                'base_url'      => (string)($p['base_url'] ?? ''),
                'default_model' => (string)($p['default_model'] ?? ''),
                'models'        => self::sanitizeModelList($p['models'] ?? []),
                'has_api_key'   => !empty($p['api_key'])
            ];
        }

        $compactThr = (int)($raw['auto_compact_threshold'] ?? 48000);
        if ($compactThr !== 0) {
            $compactThr = max(8000, min(180000, $compactThr));
        }
        $costCap = max(0.0, min(500.0, round((float)($raw['session_cost_cap_usd'] ?? 0.0), 4)));
        $weeklyCap = max(0.0, min(5000.0, round((float)($raw['weekly_cost_cap_usd'] ?? 0.0), 4)));
        $dailyReqCap = max(0, min(100000, (int)($raw['daily_request_cap'] ?? 0)));
        $iterConfirm = max(0, min(25, (int)($raw['iteration_confirm_threshold'] ?? 10)));

        return [
            'profiles'                    => $cleanProfiles,
            'active_profile_id'           => (string)($raw['active_profile_id'] ?? ''),
            'active_model'                => (string)($raw['active_model'] ?? ''),
            'auxiliary_profile_id'        => (string)($raw['auxiliary_profile_id'] ?? ''),
            'auxiliary_model'             => (string)($raw['auxiliary_model'] ?? ''),
            'autonomy_level'              => in_array($raw['autonomy_level'] ?? '', self::VALID_AUTONOMY_LEVELS, true)
                ? (string)$raw['autonomy_level']
                : 'assisted',
            'system_prompt'               => (string)($raw['system_prompt'] ?? ''),
            'max_tool_steps'              => max(1, min((int)$policy['max_tool_steps'], (int)($raw['max_tool_steps'] ?? 8))),
            'vision_enabled'              => !array_key_exists('vision_enabled', $raw) || !empty($raw['vision_enabled']),
            'disabled_apps'               => self::sanitizeAppIdList($raw['disabled_apps'] ?? []),
            'context_caching'             => !array_key_exists('context_caching', $raw) || !empty($raw['context_caching']),
            'auto_compact_threshold'      => $compactThr,
            'thinking_budget'             => in_array($raw['thinking_budget'] ?? '', self::VALID_THINKING_BUDGETS, true)
                ? (string)$raw['thinking_budget']
                : 'auto',
            'eco_mode'                    => in_array($raw['eco_mode'] ?? '', self::VALID_ECO_MODES, true)
                ? (string)$raw['eco_mode']
                : 'standard',
            'session_cost_cap_usd'        => $costCap,
            'weekly_cost_cap_usd'         => $weeklyCap,
            'daily_request_cap'           => $dailyReqCap,
            'iteration_confirm_threshold' => $iterConfirm
        ];
    }

    /**
     * Persists a user's AI profiles & preferences encrypted at rest.
     * Existing API keys are preserved unless a new non-empty `api_key` or `clear_api_key: true` is sent.
     */
    public static function saveUserConfig(string $projectRoot, array $input, ?string $scope = null): array {
        $resolvedScope = $scope ?? self::getCurrentActorScope();
        if ($resolvedScope === null || $resolvedScope === '') {
            return ['success' => false, 'status' => 403, 'error' => 'Authentication required.'];
        }

        $policy = self::loadAdminPolicy($projectRoot);
        $existing = self::loadUserConfigRaw($projectRoot, $resolvedScope);
        $existingById = [];
        foreach ((array)($existing['profiles'] ?? []) as $ep) {
            if (is_array($ep) && !empty($ep['id'])) {
                $existingById[(string)$ep['id']] = $ep;
            }
        }

        $nextProfiles = $existing['profiles'] ?? [];
        if (array_key_exists('profiles', $input) && is_array($input['profiles'])) {
            $nextProfiles = [];
            foreach (array_slice($input['profiles'], 0, self::MAX_PROFILES_PER_USER) as $p) {
                if (!is_array($p)) continue;
                $pid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($p['id'] ?? ''));
                if ($pid === '') {
                    $pid = 'p_' . bin2hex(random_bytes(4));
                }
                $prev = $existingById[$pid] ?? [];
                $type = in_array($p['type'] ?? '', self::VALID_PROVIDER_TYPES, true)
                    ? (string)$p['type']
                    : (string)($prev['type'] ?? 'openai_compat');
                $label = mb_substr(trim((string)($p['label'] ?? ($prev['label'] ?? 'LLM Profile'))) ?: 'LLM Profile', 0, 80);
                $baseUrl = self::sanitizeBaseUrl((string)($p['base_url'] ?? ($prev['base_url'] ?? '')));
                $defaultModel = self::sanitizeModelName((string)($p['default_model'] ?? ($prev['default_model'] ?? '')));
                $models = array_key_exists('models', $p)
                    ? self::sanitizeModelList($p['models'])
                    : self::sanitizeModelList($prev['models'] ?? []);
                if ($defaultModel !== '' && !in_array($defaultModel, $models, true)) {
                    array_unshift($models, $defaultModel);
                }

                $prevBaseUrl = (string)($prev['base_url'] ?? '');
                $apiKey = (string)($prev['api_key'] ?? '');
                if (!empty($p['clear_api_key'])) {
                    $apiKey = '';
                } elseif (isset($p['api_key']) && trim((string)$p['api_key']) !== '') {
                    $apiKey = trim((string)$p['api_key']);
                } elseif ($apiKey !== '' && self::extractOrigin($baseUrl) !== self::extractOrigin($prevBaseUrl)) {
                    // Security (AUD-2026-16 / SEC-AUD-09): Drop stored API key if profile base_url origin changes
                    $apiKey = '';
                }

                $nextProfiles[] = [
                    'id'            => $pid,
                    'label'         => $label,
                    'type'          => $type,
                    'base_url'      => $baseUrl,
                    'default_model' => $defaultModel,
                    'models'        => array_slice($models, 0, 100),
                    'api_key'       => $apiKey
                ];
            }
        }

        $autonomy = in_array($input['autonomy_level'] ?? '', self::VALID_AUTONOMY_LEVELS, true)
            ? (string)$input['autonomy_level']
            : (string)($existing['autonomy_level'] ?? 'assisted');

        $systemPrompt = array_key_exists('system_prompt', $input)
            ? mb_substr(trim((string)$input['system_prompt']), 0, 4000)
            : (string)($existing['system_prompt'] ?? '');

        $maxSteps = array_key_exists('max_tool_steps', $input)
            ? max(1, min((int)$policy['max_tool_steps'], (int)$input['max_tool_steps']))
            : max(1, min((int)$policy['max_tool_steps'], (int)($existing['max_tool_steps'] ?? 8)));

        $vision = array_key_exists('vision_enabled', $input)
            ? (bool)$input['vision_enabled']
            : (!array_key_exists('vision_enabled', $existing) || !empty($existing['vision_enabled']));

        $disabledApps = array_key_exists('disabled_apps', $input)
            ? self::sanitizeAppIdList($input['disabled_apps'])
            : self::sanitizeAppIdList($existing['disabled_apps'] ?? []);

        $activeProfileId = array_key_exists('active_profile_id', $input)
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$input['active_profile_id'])
            : (string)($existing['active_profile_id'] ?? '');

        $activeModel = array_key_exists('active_model', $input)
            ? self::sanitizeModelName((string)$input['active_model'])
            : (string)($existing['active_model'] ?? '');

        $auxProfileId = array_key_exists('auxiliary_profile_id', $input)
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$input['auxiliary_profile_id'])
            : (string)($existing['auxiliary_profile_id'] ?? '');

        $auxModel = array_key_exists('auxiliary_model', $input)
            ? self::sanitizeModelName((string)$input['auxiliary_model'])
            : (string)($existing['auxiliary_model'] ?? '');

        $contextCaching = array_key_exists('context_caching', $input)
            ? (bool)$input['context_caching']
            : (!array_key_exists('context_caching', $existing) || !empty($existing['context_caching']));

        $compactThr = array_key_exists('auto_compact_threshold', $input)
            ? (int)$input['auto_compact_threshold']
            : (int)($existing['auto_compact_threshold'] ?? 48000);
        if ($compactThr !== 0) {
            $compactThr = max(8000, min(180000, $compactThr));
        }

        $thinkingBudget = array_key_exists('thinking_budget', $input)
            ? (in_array($input['thinking_budget'], self::VALID_THINKING_BUDGETS, true) ? (string)$input['thinking_budget'] : 'auto')
            : (in_array($existing['thinking_budget'] ?? '', self::VALID_THINKING_BUDGETS, true) ? (string)$existing['thinking_budget'] : 'auto');

        $ecoMode = array_key_exists('eco_mode', $input)
            ? (in_array($input['eco_mode'], self::VALID_ECO_MODES, true) ? (string)$input['eco_mode'] : 'standard')
            : (in_array($existing['eco_mode'] ?? '', self::VALID_ECO_MODES, true) ? (string)$existing['eco_mode'] : 'standard');

        $costCap = array_key_exists('session_cost_cap_usd', $input)
            ? max(0.0, min(500.0, round((float)$input['session_cost_cap_usd'], 4)))
            : max(0.0, min(500.0, round((float)($existing['session_cost_cap_usd'] ?? 0.0), 4)));

        $weeklyCap = array_key_exists('weekly_cost_cap_usd', $input)
            ? max(0.0, min(5000.0, round((float)$input['weekly_cost_cap_usd'], 4)))
            : max(0.0, min(5000.0, round((float)($existing['weekly_cost_cap_usd'] ?? 0.0), 4)));

        $dailyReqCap = array_key_exists('daily_request_cap', $input)
            ? max(0, min(100000, (int)$input['daily_request_cap']))
            : max(0, min(100000, (int)($existing['daily_request_cap'] ?? 0)));

        $iterConfirm = array_key_exists('iteration_confirm_threshold', $input)
            ? max(0, min(25, (int)$input['iteration_confirm_threshold']))
            : max(0, min(25, (int)($existing['iteration_confirm_threshold'] ?? 10)));

        $payload = [
            'profiles'                    => $nextProfiles,
            'active_profile_id'           => $activeProfileId,
            'active_model'                => $activeModel,
            'auxiliary_profile_id'        => $auxProfileId,
            'auxiliary_model'             => $auxModel,
            'autonomy_level'              => $autonomy,
            'system_prompt'               => $systemPrompt,
            'max_tool_steps'              => $maxSteps,
            'vision_enabled'              => $vision,
            'disabled_apps'               => $disabledApps,
            'context_caching'             => $contextCaching,
            'auto_compact_threshold'      => $compactThr,
            'thinking_budget'             => $thinkingBudget,
            'eco_mode'                    => $ecoMode,
            'session_cost_cap_usd'        => $costCap,
            'weekly_cost_cap_usd'         => $weeklyCap,
            'daily_request_cap'           => $dailyReqCap,
            'iteration_confirm_threshold' => $iterConfirm,
            'updated_at'                  => time()
        ];

        $encrypted = CredentialVault::encryptJson($projectRoot, $payload);
        if ($encrypted === '') {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to encrypt AI configuration.'];
        }

        $path = self::getScopeFilePath($projectRoot, $resolvedScope);
        $wrapped = json_encode(['version' => 1, 'updated_at' => time(), 'enc' => $encrypted], JSON_PRETTY_PRINT);
        if (@file_put_contents($path, $wrapped, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to save encrypted AI configuration.'];
        }
        @chmod($path, 0600);

        AuditLogger::log($projectRoot, 'ai_user_config_saved', $resolvedScope, 'ok', [
            'profiles_count' => count($nextProfiles),
            'autonomy_level' => $autonomy
        ]);

        return [
            'success' => true,
            'status'  => 200,
            'config'  => self::getUserConfigForUi($projectRoot, $resolvedScope)
        ];
    }

    /**
     * Resolves an effective decrypted profile ready for server-side LlmGateway execution.
     */
    public static function resolveProfileForExecution(
        string $projectRoot,
        string $requestedProfileId = '',
        string $requestedModel = '',
        ?string $scope = null
    ): ?array {
        $policy = self::loadAdminPolicy($projectRoot);
        $userCfg = self::loadUserConfigRaw($projectRoot, $scope);
        $targetId = $requestedProfileId !== '' ? $requestedProfileId : (string)($userCfg['active_profile_id'] ?? '');

        // Shared instance provider (configured by admin)
        if (($targetId === '__shared__' || ($targetId === '' && empty($userCfg['profiles']))) && !empty($policy['shared_provider_enabled'])) {
            $sp = $policy['shared_provider'];
            $dec = $sp['api_key_enc'] !== '' ? CredentialVault::decryptJson($projectRoot, (string)$sp['api_key_enc']) : [];
            $model = $requestedModel !== '' ? self::sanitizeModelName($requestedModel) : $sp['default_model'];
            return [
                'id'        => '__shared__',
                'label'     => $sp['label'],
                'type'      => $sp['type'],
                'base_url'  => $sp['base_url'],
                'api_key'   => (string)($dec['api_key'] ?? ''),
                'model'     => $model,
                'is_shared' => true
            ];
        }

        $profiles = (array)($userCfg['profiles'] ?? []);
        $matched = null;
        foreach ($profiles as $p) {
            if (is_array($p) && (string)($p['id'] ?? '') === $targetId) {
                $matched = $p;
                break;
            }
        }
        if ($matched === null && !empty($profiles)) {
            $matched = $profiles[0];
        }
        if (!is_array($matched)) {
            return null;
        }

        $model = $requestedModel !== ''
            ? self::sanitizeModelName($requestedModel)
            : ((string)($userCfg['active_model'] ?? '') ?: (string)($matched['default_model'] ?? ''));

        return [
            'id'        => (string)$matched['id'],
            'label'     => (string)($matched['label'] ?? 'LLM'),
            'type'      => (string)($matched['type'] ?? 'openai_compat'),
            'base_url'  => (string)($matched['base_url'] ?? ''),
            'api_key'   => (string)($matched['api_key'] ?? ''),
            'model'     => $model,
            'is_shared' => false
        ];
    }

    private static function extractOrigin(string $url): string {
        $u = trim($url);
        if ($u === '') return '';
        $p = @parse_url($u);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return strtolower($u);
        $scheme = strtolower((string)$p['scheme']);
        $host = strtolower(trim((string)$p['host'], '[]'));
        $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . $host . ':' . $port;
    }

    public static function sanitizeBaseUrl(string $raw): string {
        $u = trim($raw);
        if ($u === '' || preg_match('/[\x00-\x1f\x7f]/', $u)) {
            return '';
        }
        if (!preg_match('#^https?://#i', $u)) {
            return '';
        }
        return rtrim($u, '/');
    }

    public static function sanitizeModelName(string $raw): string {
        $m = trim($raw);
        if ($m === '') return '';
        $m = preg_replace('/[^a-zA-Z0-9._:\/-]/', '', $m);
        return mb_substr((string)$m, 0, 128);
    }

    public static function sanitizeModelList($raw): array {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;]+/', $raw) ?: [];
        }
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $item) {
            $m = self::sanitizeModelName((string)$item);
            if ($m !== '' && !in_array($m, $out, true)) {
                $out[] = $m;
            }
            if (count($out) >= 100) break;
        }
        return $out;
    }

    public static function sanitizeDomainList($raw): array {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;\s]+/', $raw) ?: [];
        }
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $item) {
            $d = strtolower(trim((string)$item));
            $d = preg_replace('#^https?://#i', '', $d);
            $d = trim(explode('/', (string)$d)[0], '. ');
            if ($d !== '' && preg_match('/^[a-z0-9.-]{2,120}$/', $d) && !in_array($d, $out, true)) {
                $out[] = $d;
            }
        }
        return $out;
    }

    public static function sanitizeAppIdList($raw): array {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $id) {
            $clean = preg_replace('/[^a-zA-Z0-9._-]/', '', trim((string)$id));
            if ($clean !== '' && !in_array($clean, $out, true)) {
                $out[] = $clean;
            }
            if (count($out) >= 200) break;
        }
        return $out;
    }

    // -------------------------------------------------------------------------
    // Per-User Multi-Device Compagnon History & Memory (`<scope>.history.enc.json`)
    // -------------------------------------------------------------------------

    private const MAX_COPILOT_CONVERSATIONS = 40;
    private const MAX_COPILOT_MESSAGES = 60;
    private const MAX_COPILOT_MEMORY_NOTES = 30;
    private const MAX_COPILOT_HISTORY_BYTES = 1572864; // 1.5 MB cap per user

    private static function getUserHistoryPath(string $projectRoot, string $scope): string {
        $safeScope = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope);
        return self::getProfilesDir($projectRoot) . '/' . $safeScope . '.history.enc.json';
    }

    public static function getDefaultCopilotHistory(): array {
        return [
            'conversations'          => [],
            'active_conversation_id' => null,
            'remember_history'       => true,
            'memory_notes'           => [],
            'pinned'                 => true,
            'updated_at'             => 0,
            'e2ee_encrypted_blob'    => null
        ];
    }

    /**
     * Validates an opaque client-side AES-256-GCM Zero-Knowledge history blob (SEC-2026-H16).
     * The server NEVER decrypts this payload; it only enforces strict schema & size bounds.
     *
     * @param mixed $raw
     * @return array<string, mixed>|null
     */
    private static function sanitizeEncryptedE2eeBlob($raw): ?array {
        if (!is_array($raw)) {
            return null;
        }
        if ((int)($raw['v'] ?? 0) !== 1) {
            return null;
        }
        if ((string)($raw['alg'] ?? '') !== 'AES-256-GCM') {
            return null;
        }
        $purpose = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($raw['purpose'] ?? ''));
        if ($purpose !== 'copilot_e2ee_history_v1') {
            return null;
        }
        $iv = trim((string)($raw['iv_b64'] ?? ''));
        $ct = trim((string)($raw['ct_b64'] ?? ''));
        if ($iv === '' || strlen($iv) > 64 || !preg_match('/^[A-Za-z0-9+\/=_-]+$/', $iv)) {
            return null;
        }
        if ($ct === '' || strlen($ct) > self::MAX_COPILOT_HISTORY_BYTES || !preg_match('/^[A-Za-z0-9+\/=_-]+$/', $ct)) {
            return null;
        }
        return [
            'v'       => 1,
            'alg'     => 'AES-256-GCM',
            'purpose' => $purpose,
            'iv_b64'  => $iv,
            'ct_b64'  => $ct
        ];
    }

    public static function loadUserCopilotHistory(string $projectRoot, ?string $scope = null): array {
        $defaults = self::getDefaultCopilotHistory();
        $actorScope = $scope ?? self::getCurrentActorScope();
        if ($actorScope === null || $actorScope === '') {
            return $defaults;
        }
        $path = self::getUserHistoryPath($projectRoot, $actorScope);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = (string)@file_get_contents($path);
        if ($raw === '') {
            return $defaults;
        }
        $dec = CredentialVault::decryptJson($projectRoot, $raw);
        if (!is_array($dec)) {
            return $defaults;
        }
        return [
            'conversations'          => is_array($dec['conversations'] ?? null) ? array_values($dec['conversations']) : [],
            'active_conversation_id' => isset($dec['active_conversation_id']) && is_string($dec['active_conversation_id']) && $dec['active_conversation_id'] !== ''
                ? $dec['active_conversation_id'] : null,
            'remember_history'       => array_key_exists('remember_history', $dec) ? (bool)$dec['remember_history'] : true,
            'memory_notes'           => is_array($dec['memory_notes'] ?? null) ? array_values($dec['memory_notes']) : [],
            'pinned'                 => array_key_exists('pinned', $dec) ? (bool)$dec['pinned'] : true,
            'updated_at'             => max(0, (int)($dec['updated_at'] ?? 0)),
            'e2ee_encrypted_blob'    => self::sanitizeEncryptedE2eeBlob($dec['e2ee_encrypted_blob'] ?? null)
        ];
    }

    public static function saveUserCopilotHistory(string $projectRoot, array $input, ?string $scope = null): array {
        $actorScope = $scope ?? self::getCurrentActorScope();
        if ($actorScope === null || $actorScope === '') {
            return ['success' => false, 'status' => 403, 'error' => 'Authentication required.'];
        }
        $e2eeActive = \Atelier\Kernel\Security\CryptoPolicyService::isUserE2eeEnabled($projectRoot);

        // Sanitize memory notes (SEC-2026-H16: under active E2EE, never store plaintext tainted notes server-side)
        $cleanNotes = [];
        $seenNoteTexts = [];
        if (is_array($input['memory_notes'] ?? null)) {
            foreach ($input['memory_notes'] as $rawNote) {
                if (!is_array($rawNote)) continue;
                $isNoteTainted = !empty($rawNote['taintedByE2ee']);
                if ($e2eeActive && $isNoteTainted) {
                    continue;
                }
                $text = trim((string)preg_replace('/\s+/u', ' ', (string)($rawNote['text'] ?? '')));
                $text = mb_substr($text, 0, 280);
                if ($text === '') continue;
                $lower = mb_strtolower($text);
                if (isset($seenNoteTexts[$lower])) continue;
                $seenNoteTexts[$lower] = true;
                $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($rawNote['id'] ?? ''));
                if ($id === '') $id = 'mem_' . bin2hex(random_bytes(4));
                $cleanNotes[] = [
                    'id'            => mb_substr($id, 0, 64),
                    'text'          => $text,
                    'createdAt'     => max(0, (int)($rawNote['createdAt'] ?? (time() * 1000))),
                    'taintedByE2ee' => $isNoteTainted
                ];
                if (count($cleanNotes) >= self::MAX_COPILOT_MEMORY_NOTES) break;
            }
        }

        // Sanitize conversations (SEC-2026-H16: under active E2EE, strip plaintext tainted conversations; they belong in `e2ee_encrypted_blob`)
        $cleanConvs = [];
        $seenConvIds = [];
        if (is_array($input['conversations'] ?? null)) {
            foreach ($input['conversations'] as $rawConv) {
                if (!is_array($rawConv)) continue;
                if ($e2eeActive && !empty($rawConv['taintedByE2ee'])) {
                    continue;
                }
                $cid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($rawConv['id'] ?? ''));
                if ($cid === '') $cid = 'conv_' . bin2hex(random_bytes(5));
                $cid = mb_substr($cid, 0, 64);
                if (isset($seenConvIds[$cid])) continue;
                $seenConvIds[$cid] = true;

                $msgsOut = [];
                if (is_array($rawConv['messages'] ?? null)) {
                    $slice = array_slice($rawConv['messages'], -self::MAX_COPILOT_MESSAGES);
                    foreach ($slice as $m) {
                        if (!is_array($m)) continue;
                        $role = (string)($m['role'] ?? '');
                        if (!in_array($role, ['user', 'assistant', 'tool_trace', 'error'], true)) continue;
                        if ($role === 'tool_trace') {
                            $argsJson = json_encode($m['args'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                            $resJson = json_encode($m['result'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                            $entry = [
                                'role'   => 'tool_trace',
                                'name'   => mb_substr(preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($m['name'] ?? '')), 0, 80),
                                'status' => in_array((string)($m['status'] ?? 'ok'), ['ok', 'error', 'denied'], true) ? (string)$m['status'] : 'ok',
                                'args'   => strlen($argsJson) <= 2000 ? ($m['args'] ?? []) : ['_truncated' => true],
                                'result' => strlen($resJson) <= 4000 ? ($m['result'] ?? []) : ['success' => !empty($m['result']['success']), '_truncated' => true]
                            ];
                            $msgsOut[] = $entry;
                        } else {
                            $content = mb_substr((string)($m['content'] ?? ''), 0, 12000);
                            $entry = [
                                'role'    => $role,
                                'content' => $content
                            ];
                            if ($role === 'user' && is_array($m['attachments'] ?? null) && !empty($m['attachments'])) {
                                $atts = [];
                                foreach (array_slice($m['attachments'], 0, 8) as $att) {
                                    if (!is_array($att)) continue;
                                    $kind = (($att['kind'] ?? '') === 'window') ? 'window' : 'file';
                                    if ($kind === 'window') {
                                        $attOut = [
                                            'kind'     => 'window',
                                            'windowId' => mb_substr((string)($att['windowId'] ?? ''), 0, 80),
                                            'appId'    => mb_substr((string)($att['appId'] ?? ''), 0, 64),
                                            'title'    => mb_substr((string)($att['title'] ?? ''), 0, 120)
                                        ];
                                    } else {
                                        $attOut = [
                                            'kind'  => 'file',
                                            'path'  => mb_substr((string)($att['path'] ?? ''), 0, 300),
                                            'name'  => mb_substr((string)($att['name'] ?? ''), 0, 120),
                                            'isDir' => !empty($att['isDir'])
                                        ];
                                    }
                                    if (!empty($att['blockedByE2ee'])) $attOut['blockedByE2ee'] = true;
                                    if (!empty($att['taintedByE2ee'])) $attOut['taintedByE2ee'] = true;
                                    $atts[] = $attOut;
                                }
                                if (!empty($atts)) $entry['attachments'] = $atts;
                            }
                            $msgsOut[] = $entry;
                        }
                    }
                }

                $cleanConvs[] = [
                    'id'            => $cid,
                    'title'         => mb_substr(trim((string)($rawConv['title'] ?? 'Discussion')) ?: 'Discussion', 0, 120),
                    'createdAt'     => max(0, (int)($rawConv['createdAt'] ?? (time() * 1000))),
                    'updatedAt'     => max(0, (int)($rawConv['updatedAt'] ?? (time() * 1000))),
                    'pinned'        => !empty($rawConv['pinned']),
                    'taintedByE2ee' => !empty($rawConv['taintedByE2ee']),
                    'messages'      => $msgsOut
                ];
                if (count($cleanConvs) >= self::MAX_COPILOT_CONVERSATIONS) break;
            }
        }

        // Keep pinned first, newest updatedAt first
        usort($cleanConvs, static function (array $a, array $b): int {
            if ($a['pinned'] !== $b['pinned']) return $a['pinned'] ? -1 : 1;
            return $b['updatedAt'] <=> $a['updatedAt'];
        });

        $activeId = isset($input['active_conversation_id']) && is_string($input['active_conversation_id'])
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', $input['active_conversation_id'])
            : '';
        if ($activeId === '' || !isset($seenConvIds[$activeId])) {
            $activeId = null;
        }

        $nowMs = (int)round(microtime(true) * 1000);
        $clientUpdatedAt = isset($input['updated_at']) ? max(0, (int)$input['updated_at']) : 0;
        $updatedAt = max($nowMs, $clientUpdatedAt);

        $e2eeBlob = array_key_exists('e2ee_encrypted_blob', $input)
            ? self::sanitizeEncryptedE2eeBlob($input['e2ee_encrypted_blob'])
            : (self::loadUserCopilotHistory($projectRoot, $actorScope)['e2ee_encrypted_blob'] ?? null);

        $payload = [
            'conversations'          => $cleanConvs,
            'active_conversation_id' => $activeId,
            'remember_history'       => array_key_exists('remember_history', $input) ? (bool)$input['remember_history'] : true,
            'memory_notes'           => $cleanNotes,
            'pinned'                 => array_key_exists('pinned', $input) ? (bool)$input['pinned'] : true,
            'updated_at'             => $updatedAt,
            'e2ee_encrypted_blob'    => $e2eeBlob
        ];

        // Enforce total payload size cap by trimming oldest conversations if needed
        while (count($payload['conversations']) > 1 && strlen((string)json_encode($payload, JSON_UNESCAPED_UNICODE)) > self::MAX_COPILOT_HISTORY_BYTES) {
            array_pop($payload['conversations']);
        }

        $enc = CredentialVault::encryptJson($projectRoot, $payload);
        if ($enc === '') {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to encrypt Copilot history.'];
        }

        $path = self::getUserHistoryPath($projectRoot, $actorScope);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $enc, LOCK_EX) === false) {
            return ['success' => false, 'status' => 500, 'error' => 'Failed to write Copilot history.'];
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return ['success' => false, 'status' => 500, 'error' => 'Failed to commit Copilot history.'];
        }
        @chmod($path, 0600);

        return [
            'success'             => true,
            'status'              => 200,
            'updated_at'          => $updatedAt,
            'conversations_count' => count($payload['conversations']),
            'memory_count'        => count($payload['memory_notes'])
        ];
    }
}
