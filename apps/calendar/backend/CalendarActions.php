<?php
/**
 * Atelier by GallusTech - FEAT-12: Calendar API Controller (`CalendarActions`)
 * Auto-discovered by ActionRouter via `apps/calendar/manifest.json`.
 */

namespace Atelier\Apps\Calendar\Backend;

require_once __DIR__ . '/CalendarService.php';

use Atelier\Kernel\Config\ConfigStore;

class CalendarActions {

    public static function handle(string $action, array $params, $context): ?array {
        $base_dir = is_array($context) ? ($context['base_dir'] ?? '') : (string)$context;
        $project_root = (is_array($context) && !empty($context['project_root']))
            ? (string)$context['project_root']
            : ConfigStore::resolveRoot($base_dir);
        $raw_body = is_array($context) ? ($context['raw_body'] ?? $params) : $params;
        $in = array_merge($_GET, $_POST, is_array($raw_body) ? $raw_body : []);

        $actorId = CalendarService::getCurrentActorId();
        if ($actorId === null) {
            return ['status' => 403, 'data' => ['success' => false, 'error' => __t('api.err_access_denied')]];
        }

        if ($action === 'calendar_list_calendars') {
            $tz = CalendarService::sanitizeTimezone((string)($in['timezone'] ?? 'Europe/Paris'));
            $cals = CalendarService::listCalendarsForActor($project_root, $actorId, $tz);
            return ['status' => 200, 'data' => ['success' => true, 'calendars' => $cals]];
        }

        if ($action === 'calendar_list_share_targets') {
            $targets = CalendarService::listShareTargets($project_root, $actorId);
            return ['status' => 200, 'data' => array_merge(['success' => true], $targets)];
        }

        if ($action === 'calendar_save_calendar') {
            $payload = is_array($in['calendar'] ?? null) ? $in['calendar'] : $in;
            $res = CalendarService::saveCalendar($project_root, $actorId, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_delete_calendar') {
            $calId = (int)($in['id'] ?? ($in['calendar_id'] ?? 0));
            $res = CalendarService::deleteCalendar($project_root, $actorId, $calId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_rotate_tokens') {
            $calId = (int)($in['calendar_id'] ?? ($in['id'] ?? 0));
            $which = trim((string)($in['which'] ?? 'both'));
            $res = CalendarService::rotateTokens($project_root, $actorId, $calId, $which);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_share_calendar') {
            $calId = (int)($in['calendar_id'] ?? 0);
            $targetType = trim((string)($in['target_type'] ?? 'user'));
            $targetId = (int)($in['target_id'] ?? 0);
            $perm = trim((string)($in['permission'] ?? 'read'));
            $res = CalendarService::shareCalendar($project_root, $actorId, $calId, $targetType, $targetId, $perm);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_unshare_calendar') {
            $shareId = (int)($in['share_id'] ?? ($in['id'] ?? 0));
            $res = CalendarService::unshareCalendar($project_root, $actorId, $shareId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_list_events') {
            $now = time();
            $startTs = CalendarService::parseTimestamp($in['start_ts'] ?? ($in['start'] ?? null)) ?? ($now - 7 * 86400);
            $endTs = CalendarService::parseTimestamp($in['end_ts'] ?? ($in['end'] ?? null)) ?? ($now + 35 * 86400);
            if ($endTs < $startTs) $endTs = $startTs + 30 * 86400;
            // Bound query window to max 400 days
            if (($endTs - $startTs) > 400 * 86400) $endTs = $startTs + 400 * 86400;

            $calIds = null;
            if (!empty($in['calendar_ids'])) {
                $rawIds = is_array($in['calendar_ids']) ? $in['calendar_ids'] : explode(',', (string)$in['calendar_ids']);
                $calIds = array_values(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0));
            }
            $events = CalendarService::listEventsInRange($project_root, $actorId, $startTs, $endTs, $calIds);
            return [
                'status' => 200,
                'data'   => [
                    'success'  => true,
                    'start_ts' => $startTs,
                    'end_ts'   => $endTs,
                    'events'   => $events
                ]
            ];
        }

        if ($action === 'calendar_search_events') {
            $q = trim((string)($in['q'] ?? ($in['query'] ?? '')));
            $events = CalendarService::searchEvents($project_root, $actorId, $q);
            return ['status' => 200, 'data' => ['success' => true, 'events' => $events]];
        }

        if ($action === 'calendar_find_free_slots') {
            $now = time();
            $startTs = CalendarService::parseTimestamp($in['start_ts'] ?? ($in['start'] ?? null)) ?? $now;
            $endTs = CalendarService::parseTimestamp($in['end_ts'] ?? ($in['end'] ?? null)) ?? ($startTs + 7 * 86400);
            $dur = max(15, min(480, (int)($in['duration_min'] ?? 60)));
            $wStart = max(0, min(22, (int)($in['work_start_hour'] ?? 9)));
            $wEnd = max($wStart + 1, min(24, (int)($in['work_end_hour'] ?? 18)));
            $tz = CalendarService::sanitizeTimezone((string)($in['timezone'] ?? 'Europe/Paris'));
            $maxSlots = max(1, min(30, (int)($in['max_slots'] ?? 12)));
            $workDays = is_array($in['work_days'] ?? null) ? array_map('intval', $in['work_days']) : [1, 2, 3, 4, 5];

            $slots = CalendarService::findFreeSlots($project_root, $actorId, $startTs, $endTs, $dur, $wStart, $wEnd, $workDays, $tz, 0, null, $maxSlots);
            return ['status' => 200, 'data' => ['success' => true, 'slots' => $slots, 'timezone' => $tz, 'duration_min' => $dur]];
        }

        if ($action === 'calendar_save_event') {
            $payload = is_array($in['event'] ?? null) ? $in['event'] : $in;
            $res = CalendarService::saveEvent($project_root, $actorId, $payload);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_delete_event') {
            $evId = (int)($in['id'] ?? ($in['event_id'] ?? 0));
            $res = CalendarService::deleteEvent($project_root, $actorId, $evId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_rsvp_event') {
            $evId = (int)($in['event_id'] ?? ($in['id'] ?? 0));
            $status = trim((string)($in['status'] ?? ''));
            $res = CalendarService::rsvpEvent($project_root, $actorId, $evId, $status);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_run_event_automations') {
            $evId = (int)($in['event_id'] ?? ($in['id'] ?? 0));
            $ruleId = isset($in['rule_id']) ? trim((string)$in['rule_id']) : null;
            $res = CalendarService::runEventAutomationsNow($project_root, $actorId, $evId, $ruleId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_exclude_occurrence') {
            $evId = (int)($in['event_id'] ?? ($in['id'] ?? 0));
            $dateIso = trim((string)($in['date'] ?? ($in['date_iso'] ?? '')));
            $res = CalendarService::excludeOccurrence($project_root, $actorId, $evId, $dateIso);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_edit_single_occurrence') {
            $evId = (int)($in['event_id'] ?? ($in['id'] ?? 0));
            $dateIso = trim((string)($in['occurrence_date'] ?? ($in['date'] ?? '')));
            $override = is_array($in['event'] ?? null) ? $in['event'] : $in;
            $res = CalendarService::editSingleOccurrence($project_root, $actorId, $evId, $dateIso, $override);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_sync_subscription') {
            $calId = (int)($in['calendar_id'] ?? ($in['id'] ?? 0));
            $res = CalendarService::syncExternalSubscription($project_root, $actorId, $calId);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_export_ics') {
            $calId = (int)($in['calendar_id'] ?? 0);
            $cals = CalendarService::listCalendarsForActor($project_root, $actorId);
            $target = null;
            foreach ($cals as $c) {
                if ($calId === 0 || (int)$c['id'] === $calId) {
                    $target = $c;
                    break;
                }
            }
            if (!$target) {
                return ['status' => 404, 'data' => ['success' => false, 'error' => 'Calendar not found.']];
            }
            $ics = CalendarService::exportCalendarIcs($project_root, $target);
            return [
                'status' => 200,
                'data'   => [
                    'success'  => true,
                    'filename' => preg_replace('/[^a-zA-Z0-9._-]/', '_', strtolower($target['name'] ?: 'calendar')) . '.ics',
                    'ics'      => $ics
                ]
            ];
        }

        if ($action === 'calendar_import_ics') {
            $calId = (int)($in['calendar_id'] ?? 0);
            if ($calId <= 0) {
                $def = CalendarService::ensureDefaultCalendar($project_root, $actorId);
                $calId = (int)$def['id'];
            }
            $icsText = (string)($in['ics'] ?? '');
            if ($icsText === '' && !empty($_FILES['file']['tmp_name'])) {
                $icsText = (string)@file_get_contents((string)$_FILES['file']['tmp_name']);
            }
            if (trim($icsText) === '') {
                return ['status' => 400, 'data' => ['success' => false, 'error' => 'Empty ICS content.']];
            }
            $res = CalendarService::importIcs($project_root, $actorId, $calId, $icsText);
            return ['status' => (int)($res['status'] ?? 200), 'data' => $res];
        }

        if ($action === 'calendar_run_reminders') {
            $sent = CalendarService::processDueReminders($project_root);
            return ['status' => 200, 'data' => ['success' => true, 'sent' => $sent]];
        }

        return null;
    }
}
