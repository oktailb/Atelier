<?php
/**
 * Atelier by GallusTech - FEAT-13: Polls, Date Scheduling & Forms API Controller (`PollActions`)
 * Auto-discovered by ActionRouter via `apps/polls/manifest.json`.
 */

namespace Atelier\Apps\Polls\Backend;

require_once __DIR__ . '/PollService.php';

use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Security\RateLimiter;

class PollActions {

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed>|string $context
     * @return array<string, mixed>|null
     */
    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? (string)($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        $actorId = PollService::getCurrentActorId();
        if ($actorId === null) {
            return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
        }

        if ($action === 'polls_list') {
            return [
                'status' => 200,
                'data'   => [
                    'success' => true,
                    'polls'   => PollService::listPollsForActor($project_root, $actorId)
                ]
            ];
        }

        if ($action === 'polls_get') {
            $id = trim((string)($in['id'] ?? ($in['poll_id'] ?? ($in['token'] ?? ''))));
            $res = PollService::getPollDetails($project_root, $actorId, $id);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_save') {
            $payload = is_array($in['poll'] ?? null) ? $in['poll'] : $in;
            $res = PollService::savePoll($project_root, $actorId, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_delete') {
            $id = trim((string)($in['id'] ?? ($in['poll_id'] ?? '')));
            $res = PollService::deletePoll($project_root, $actorId, $id);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_set_status') {
            $id = trim((string)($in['id'] ?? ($in['poll_id'] ?? '')));
            $st = trim((string)($in['status'] ?? 'closed'));
            $res = PollService::setPollStatus($project_root, $actorId, $id, $st);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_submit_response') {
            $tokOrId = trim((string)($in['token'] ?? ($in['poll_id'] ?? ($in['id'] ?? ''))));
            $row = PollService::findPollRow($project_root, $tokOrId);
            if ($row === null) {
                $probeKey = 'poll_sub_probe_' . $actorId;
                if (!RateLimiter::check($probeKey, 30, 600)) {
                    return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many requests. Please try again later.']];
                }
                RateLimiter::increment($probeKey);
                return ['status' => 404, 'data' => ['success' => false, 'error' => 'Poll or form not found.']];
            }

            // SEC-2026-H04: Only the poll owner or admin may bypass public password & rate-limit gates
            $isManager = PollService::canManagePoll($row, $actorId);
            if (!$isManager) {
                $pollToken = (string)($row['token'] ?? '');
                // Non-managers must present the secret share token (never bare internal poll_id)
                if ($pollToken === '' || !hash_equals($pollToken, $tokOrId)) {
                    $probeKey = 'poll_sub_probe_' . $actorId;
                    if (!RateLimiter::check($probeKey, 30, 600)) {
                        return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many requests. Please try again later.']];
                    }
                    RateLimiter::increment($probeKey);
                    return ['status' => 404, 'data' => ['success' => false, 'error' => 'Poll or form not found.']];
                }

                // Enforce password verification + anti-bruteforce rate limit if poll is locked
                if (!PollService::isPublicPollUnlocked($row)) {
                    $suppliedPwd = (string)($in['password'] ?? ($in['poll_password'] ?? ''));
                    if ($suppliedPwd === '') {
                        return ['status' => 401, 'data' => ['success' => false, 'requires_password' => true, 'error' => 'Password required.']];
                    }
                    $rlPwdIp = 'poll_pwd_' . md5(RateLimiter::getClientIp() . '|' . $pollToken);
                    $rlPwdActor = 'poll_pwd_actor_' . $actorId . '_' . md5($pollToken);
                    if (!RateLimiter::check($rlPwdIp, 10, 600) || !RateLimiter::check($rlPwdActor, 10, 600)) {
                        return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many password attempts. Please try again later.']];
                    }
                    RateLimiter::increment($rlPwdIp);
                    RateLimiter::increment($rlPwdActor);
                    if (!PollService::unlockPublicPoll($row, $suppliedPwd)) {
                        return ['status' => 401, 'data' => ['success' => false, 'requires_password' => true, 'error' => 'Invalid password.']];
                    }
                }

                // Enforce submission rate limit (shared IP bucket with /f/<token> + per-actor bucket)
                $rlSubIp = 'poll_sub_' . md5(RateLimiter::getClientIp() . '|' . $pollToken);
                $rlSubActor = 'poll_sub_actor_' . $actorId . '_' . md5($pollToken);
                if (!RateLimiter::check($rlSubIp, 12, 600) || !RateLimiter::check($rlSubActor, 12, 600)) {
                    return ['status' => 429, 'data' => ['success' => false, 'error' => 'Too many responses submitted recently. Please try again later.']];
                }
                RateLimiter::increment($rlSubIp);
                RateLimiter::increment($rlSubActor);
            }

            $res = PollService::submitResponse($project_root, $isManager ? $tokOrId : (string)$row['token'], $in, !$isManager);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_delete_response') {
            $pollId = trim((string)($in['poll_id'] ?? ''));
            $respId = trim((string)($in['response_id'] ?? ($in['id'] ?? '')));
            $res = PollService::deleteResponse($project_root, $actorId, $pollId, $respId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_export_csv') {
            $pollId = trim((string)($in['id'] ?? ($in['poll_id'] ?? '')));
            $saveToVfs = !empty($in['save_to_vfs']);
            $vfsDir = trim((string)($in['vfs_dir'] ?? ''));
            $res = PollService::exportCsv($project_root, $base_dir, $actorId, $pollId, $saveToVfs, $vfsDir);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'polls_create_calendar_event') {
            $pollId = trim((string)($in['id'] ?? ($in['poll_id'] ?? '')));
            $res = PollService::promoteSlotToCalendar($project_root, $actorId, $pollId, $in);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        return null;
    }
}
