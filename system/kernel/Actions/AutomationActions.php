<?php
/**
 * Atelier by GallusTech - Phase H (Lot 2): Automations API Controller (`AutomationActions`)
 *
 * Exposes authenticated user/admin CRUD & execution log endpoints for Workflow Studio:
 *   - `automation_list_rules`   (GET)
 *   - `automation_list_runs`    (GET)
 *   - `automation_save_rule`    (POST + CSRF)
 *   - `automation_toggle_rule`  (POST + CSRF)
 *   - `automation_delete_rule`  (POST + CSRF)
 *   - `automation_test_rule`    (POST + CSRF)
 */

namespace Atelier\Kernel\Actions;

use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Automation\AutomationEngine;
use Atelier\Kernel\Security\RateLimiter;

class AutomationActions {

    public static function handle(string $action, array $params, array $context): ?array {
        $base_dir = (string)($context['base_dir'] ?? '');
        $project_root = (string)($context['project_root'] ?? $base_dir);
        $in = is_array($context['raw_body'] ?? null) ? $context['raw_body'] : array_merge($_GET, $_POST);

        if (!AuthManager::isLoggedIn()) {
            return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
        }

        $user = AuthManager::getCurrentUser();
        $actorUid = ($user && !empty($user['id'])) ? (int)$user['id'] : null;
        $isAdmin = AuthManager::isAdminLoggedIn();

        switch ($action) {
            case 'automation_list_rules':
                return [
                    'status' => 200,
                    'data'   => [
                        'success'  => true,
                        'triggers' => AutomationEngine::VALID_TRIGGERS,
                        'actions'  => AutomationEngine::VALID_ACTIONS,
                        'is_admin' => $isAdmin,
                        'rules'    => AutomationEngine::listRules($project_root, $actorUid, $isAdmin)
                    ]
                ];

            case 'automation_list_runs':
                $ruleId = (int)($in['rule_id'] ?? $params['rule_id'] ?? 0);
                $limit = (int)($in['limit'] ?? $params['limit'] ?? 50);
                return [
                    'status' => 200,
                    'data'   => [
                        'success' => true,
                        'runs'    => AutomationEngine::listRuns($project_root, $actorUid, $isAdmin, $ruleId, $limit)
                    ]
                ];

            case 'automation_save_rule':
                $payload = is_array($in['rule'] ?? null) ? $in['rule'] : $in;
                $res = AutomationEngine::saveRule($project_root, $payload, $actorUid, $isAdmin);
                return ['status' => (int)($res['status'] ?? 200), 'data' => $res];

            case 'automation_toggle_rule':
                $ruleId = (int)($in['rule_id'] ?? $in['id'] ?? 0);
                $enabled = !empty($in['enabled']);
                $res = AutomationEngine::toggleRule($project_root, $ruleId, $enabled, $actorUid, $isAdmin);
                return ['status' => (int)($res['status'] ?? 200), 'data' => $res];

            case 'automation_delete_rule':
                $ruleId = (int)($in['rule_id'] ?? $in['id'] ?? 0);
                $res = AutomationEngine::deleteRule($project_root, $ruleId, $actorUid, $isAdmin);
                return ['status' => (int)($res['status'] ?? 200), 'data' => $res];

            case 'automation_test_rule':
                // SEC-2026-M02: Rate-limit manual automation rule testing to prevent SMTP / Webhook relay spam
                $rlKey = 'auto_test_rule_' . md5(($actorUid !== null ? (string)$actorUid : 'admin') . '|' . RateLimiter::getClientIp());
                if (!RateLimiter::check($rlKey, 15, 60)) {
                    return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many automation test requests. Please retry shortly.']];
                }
                RateLimiter::increment($rlKey);
                $ruleId = (int)($in['rule_id'] ?? $in['id'] ?? 0);
                $samplePath = (string)($in['target_path'] ?? $in['path'] ?? '');
                $runSync = !array_key_exists('sync', $in) || !empty($in['sync']);
                $res = AutomationEngine::triggerManualTest($project_root, $base_dir, $ruleId, $samplePath, $actorUid, $isAdmin, $runSync);
                return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
