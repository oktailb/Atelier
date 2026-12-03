<?php
/**
 * Atelier by GallusTech - FEAT-12: Calendar, Shared Agendas, iCalendar (.ics), Booking & Reminders
 *
 * Domain service backed by `AtelierStore` (SQLite WAL / JSON fallback) covering:
 *   - Multi-calendar management per user with color coding, timezones & default personal agenda
 *   - Fine-grained user & group sharing (`read` / `write` ACL, strict anti-IDOR)
 *   - Simple RFC 5545 RRULE recurrence expansion (`DAILY`, `WEEKLY`, `MONTHLY`, `YEARLY`, `INTERVAL`, `COUNT`, `UNTIL`)
 *   - Overlap conflict detection & free-slot finder (used by UI, `/book/<token>` & Compagnon)
 *   - RFC 5545 `.ics` export, import & private read-only subscription feed (`/cal/<token>.ics`)
 *   - Public booking page (`/book/<token>`) exposing ONLY free time slots
 *   - Email reminders dispatched by `bin/worker.php` via native `Mailer` (deduplicated)
 */

namespace Atelier\Apps\Calendar\Backend;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\Mail\Mailer;

class CalendarService {

    public const VALID_FREQS = ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'];
    public const MAX_EXPANSION_OCCURRENCES = 366;
    public const MAX_ICS_IMPORT_EVENTS = 200;

    public const DEFAULT_BOOKING_CONFIG = [
        'duration_min'    => 30,
        'work_start_hour' => 9,
        'work_end_hour'   => 18,
        'work_days'       => [1, 2, 3, 4, 5], // 1=Mon .. 7=Sun
        'buffer_min'      => 15,
        'title_prefix'    => 'RDV'
    ];

    /**
     * Resolves the authenticated actor ID (`>0` for DB user, `0` for legacy root admin, `null` for guest).
     */
    public static function getCurrentActorId(): ?int {
        $user = AuthManager::getCurrentUser();
        if (is_array($user) && !empty($user['id'])) {
            return (int)$user['id'];
        }
        if (AuthManager::isAdminLoggedIn()) {
            return 0;
        }
        return null;
    }

    private static function getActorGroupIds(string $projectRoot, int $actorId): array {
        if ($actorId <= 0) {
            return [];
        }
        $store = AtelierStore::forRoot($projectRoot);
        $rows = $store->select('group_members', ['user_id' => $actorId]);
        $ids = [];
        foreach ($rows as $r) {
            if (!empty($r['group_id'])) {
                $ids[] = (int)$r['group_id'];
            }
        }
        return array_values(array_unique($ids));
    }

    public static function sanitizeColor(string $color): string {
        $c = trim($color);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : '#3b82f6';
    }

    public static function sanitizeTimezone(string $tz): string {
        $tz = trim($tz);
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }
        return 'Europe/Paris';
    }

    public static function sanitizeBookingConfig($cfg): array {
        $arr = is_array($cfg) ? $cfg : [];
        $dur = max(15, min(240, (int)($arr['duration_min'] ?? self::DEFAULT_BOOKING_CONFIG['duration_min'])));
        $startH = max(0, min(22, (int)($arr['work_start_hour'] ?? self::DEFAULT_BOOKING_CONFIG['work_start_hour'])));
        $endH = max($startH + 1, min(24, (int)($arr['work_end_hour'] ?? self::DEFAULT_BOOKING_CONFIG['work_end_hour'])));
        $buffer = max(0, min(120, (int)($arr['buffer_min'] ?? self::DEFAULT_BOOKING_CONFIG['buffer_min'])));
        $rawDays = is_array($arr['work_days'] ?? null) ? $arr['work_days'] : self::DEFAULT_BOOKING_CONFIG['work_days'];
        $days = [];
        foreach ($rawDays as $d) {
            $di = (int)$d;
            if ($di >= 1 && $di <= 7) $days[] = $di;
        }
        $days = array_values(array_unique($days));
        if (empty($days)) $days = [1, 2, 3, 4, 5];
        $prefix = mb_substr(trim((string)($arr['title_prefix'] ?? 'RDV')) ?: 'RDV', 0, 40);

        return [
            'duration_min'    => $dur,
            'work_start_hour' => $startH,
            'work_end_hour'   => $endH,
            'work_days'       => $days,
            'buffer_min'      => $buffer,
            'title_prefix'    => $prefix
        ];
    }

    private static function generateToken(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Ensures the authenticated actor has at least one personal default calendar.
     */
    public static function ensureDefaultCalendar(string $projectRoot, int $actorId, string $defaultTz = 'Europe/Paris'): array {
        $store = AtelierStore::forRoot($projectRoot);
        $owned = $store->select('calendars', ['owner_user_id' => $actorId], ['id' => 'ASC']);
        if (!empty($owned)) {
            return $owned[0];
        }
        $now = time();
        $row = [
            'owner_user_id'       => $actorId,
            'name'                => 'Personnel',
            'color'               => '#3b82f6',
            'description'         => '',
            'timezone'            => self::sanitizeTimezone($defaultTz),
            'is_default'          => 1,
            'feed_token'          => self::generateToken(),
            'booking_enabled'     => 0,
            'booking_token'       => self::generateToken(),
            'booking_config_json' => json_encode(self::DEFAULT_BOOKING_CONFIG),
            'created_at'          => $now,
            'updated_at'          => $now
        ];
        $id = $store->insert('calendars', $row);
        $row['id'] = $id;
        return $row;
    }

    private static function formatCalendarRow(array $cal, string $access, array $shares = []): array {
        $bookingCfg = @json_decode((string)($cal['booking_config_json'] ?? '{}'), true);
        $out = [
            'id'              => (int)$cal['id'],
            'owner_user_id'   => (int)($cal['owner_user_id'] ?? 0),
            'name'            => (string)($cal['name'] ?? 'Calendar'),
            'color'           => self::sanitizeColor((string)($cal['color'] ?? '#3b82f6')),
            'description'     => (string)($cal['description'] ?? ''),
            'timezone'        => self::sanitizeTimezone((string)($cal['timezone'] ?? 'Europe/Paris')),
            'is_default'      => !empty($cal['is_default']),
            'access'          => $access, // 'owner' | 'write' | 'read'
            'booking_enabled' => !empty($cal['booking_enabled']),
            'booking_config'  => self::sanitizeBookingConfig($bookingCfg),
            'created_at'      => (int)($cal['created_at'] ?? 0),
            'updated_at'      => (int)($cal['updated_at'] ?? 0)
        ];
        if ($access === 'owner') {
            $out['feed_token'] = (string)($cal['feed_token'] ?? '');
            $out['booking_token'] = (string)($cal['booking_token'] ?? '');
            $out['shares'] = $shares;
        }
        return $out;
    }

    /**
     * Lists all calendars visible to the actor (owned + shared via user or group).
     */
    public static function listCalendarsForActor(string $projectRoot, int $actorId, string $defaultTz = 'Europe/Paris'): array {
        self::ensureDefaultCalendar($projectRoot, $actorId, $defaultTz);
        $store = AtelierStore::forRoot($projectRoot);
        $allCals = $store->select('calendars', [], ['id' => 'ASC']);
        $allShares = $store->select('calendar_shares', [], ['id' => 'ASC']);
        $groupIds = self::getActorGroupIds($projectRoot, $actorId);

        $sharesByCal = [];
        foreach ($allShares as $sh) {
            $cid = (int)($sh['calendar_id'] ?? 0);
            if (!isset($sharesByCal[$cid])) $sharesByCal[$cid] = [];
            $sharesByCal[$cid][] = [
                'id'          => (int)$sh['id'],
                'calendar_id' => $cid,
                'target_type' => (string)($sh['target_type'] ?? 'user'),
                'target_id'   => (int)($sh['target_id'] ?? 0),
                'permission'  => ($sh['permission'] ?? 'read') === 'write' ? 'write' : 'read'
            ];
        }

        $visible = [];
        foreach ($allCals as $cal) {
            $cid = (int)$cal['id'];
            $ownerId = (int)($cal['owner_user_id'] ?? 0);
            if ($ownerId === $actorId) {
                $visible[] = self::formatCalendarRow($cal, 'owner', $sharesByCal[$cid] ?? []);
                continue;
            }
            $bestAccess = null;
            foreach ($sharesByCal[$cid] ?? [] as $sh) {
                $matched = ($sh['target_type'] === 'user' && $sh['target_id'] === $actorId)
                    || ($sh['target_type'] === 'group' && in_array($sh['target_id'], $groupIds, true));
                if ($matched) {
                    if ($sh['permission'] === 'write') {
                        $bestAccess = 'write';
                    } elseif ($bestAccess === null) {
                        $bestAccess = 'read';
                    }
                }
            }
            if ($bestAccess !== null) {
                $visible[] = self::formatCalendarRow($cal, $bestAccess, []);
            }
        }

        return $visible;
    }

    public static function getActorCalendarAccess(string $projectRoot, int $actorId, int $calendarId): ?string {
        foreach (self::listCalendarsForActor($projectRoot, $actorId) as $c) {
            if ((int)$c['id'] === $calendarId) {
                return (string)$c['access'];
            }
        }
        return null;
    }

    public static function saveCalendar(string $projectRoot, int $actorId, array $input): array {
        $store = AtelierStore::forRoot($projectRoot);
        $calId = isset($input['id']) ? (int)$input['id'] : 0;
        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 80);
        if ($name === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Calendar name is required.'];
        }
        $color = self::sanitizeColor((string)($input['color'] ?? '#3b82f6'));
        $desc = mb_substr(trim((string)($input['description'] ?? '')), 0, 300);
        $tz = self::sanitizeTimezone((string)($input['timezone'] ?? 'Europe/Paris'));
        $bookingEnabled = !empty($input['booking_enabled']) ? 1 : 0;
        $bookingCfg = self::sanitizeBookingConfig($input['booking_config'] ?? []);
        $now = time();

        if ($calId > 0) {
            $existing = $store->selectOne('calendars', ['id' => $calId]);
            if (!$existing) {
                return ['success' => false, 'status' => 404, 'error' => 'Calendar not found.'];
            }
            if ((int)$existing['owner_user_id'] !== $actorId) {
                return ['success' => false, 'status' => 403, 'error' => 'Only the calendar owner can modify calendar settings.'];
            }
            $store->update('calendars', [
                'name'                => $name,
                'color'               => $color,
                'description'         => $desc,
                'timezone'            => $tz,
                'booking_enabled'     => $bookingEnabled,
                'booking_config_json' => json_encode($bookingCfg),
                'updated_at'          => $now
            ], ['id' => $calId]);
            $updated = $store->selectOne('calendars', ['id' => $calId]);
            AuditLogger::log($projectRoot, 'calendar_update', 'calendar:' . $calId, 'ok');
            return ['success' => true, 'status' => 200, 'calendar' => self::formatCalendarRow($updated, 'owner')];
        }

        $owned = $store->select('calendars', ['owner_user_id' => $actorId]);
        if (count($owned) >= 20) {
            return ['success' => false, 'status' => 400, 'error' => 'Maximum number of calendars reached (20).'];
        }
        $row = [
            'owner_user_id'       => $actorId,
            'name'                => $name,
            'color'               => $color,
            'description'         => $desc,
            'timezone'            => $tz,
            'is_default'          => empty($owned) ? 1 : 0,
            'feed_token'          => self::generateToken(),
            'booking_enabled'     => $bookingEnabled,
            'booking_token'       => self::generateToken(),
            'booking_config_json' => json_encode($bookingCfg),
            'created_at'          => $now,
            'updated_at'          => $now
        ];
        $newId = $store->insert('calendars', $row);
        $row['id'] = $newId;
        AuditLogger::log($projectRoot, 'calendar_create', 'calendar:' . $newId, 'ok');
        return ['success' => true, 'status' => 200, 'calendar' => self::formatCalendarRow($row, 'owner')];
    }

    public static function deleteCalendar(string $projectRoot, int $actorId, int $calId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('calendars', ['id' => $calId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Calendar not found.'];
        }
        if ((int)$existing['owner_user_id'] !== $actorId) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the calendar owner can delete this calendar.'];
        }
        $owned = $store->select('calendars', ['owner_user_id' => $actorId]);
        if (count($owned) <= 1) {
            return ['success' => false, 'status' => 400, 'error' => 'Cannot delete your last remaining calendar.'];
        }
        $store->delete('calendar_events', ['calendar_id' => $calId]);
        $store->delete('calendar_shares', ['calendar_id' => $calId]);
        $store->delete('calendars', ['id' => $calId]);
        AuditLogger::log($projectRoot, 'calendar_delete', 'calendar:' . $calId, 'ok');
        return ['success' => true, 'status' => 200];
    }

    public static function rotateTokens(string $projectRoot, int $actorId, int $calId, string $which = 'both'): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('calendars', ['id' => $calId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Calendar not found.'];
        }
        if ((int)$existing['owner_user_id'] !== $actorId) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the calendar owner can rotate links.'];
        }
        $upd = ['updated_at' => time()];
        if ($which === 'feed' || $which === 'both') $upd['feed_token'] = self::generateToken();
        if ($which === 'booking' || $which === 'both') $upd['booking_token'] = self::generateToken();
        $store->update('calendars', $upd, ['id' => $calId]);
        $refreshed = $store->selectOne('calendars', ['id' => $calId]);
        return ['success' => true, 'status' => 200, 'calendar' => self::formatCalendarRow($refreshed, 'owner')];
    }

    public static function shareCalendar(string $projectRoot, int $actorId, int $calId, string $targetType, int $targetId, string $permission = 'read'): array {
        $store = AtelierStore::forRoot($projectRoot);
        $cal = $store->selectOne('calendars', ['id' => $calId]);
        if (!$cal) return ['success' => false, 'status' => 404, 'error' => 'Calendar not found.'];
        if ((int)$cal['owner_user_id'] !== $actorId) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the calendar owner can manage sharing.'];
        }
        $tType = $targetType === 'group' ? 'group' : 'user';
        $perm = $permission === 'write' ? 'write' : 'read';
        if ($targetId <= 0 || ($tType === 'user' && $targetId === $actorId)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid share target.'];
        }
        if ($tType === 'user' && !$store->selectOne('users', ['id' => $targetId])) {
            return ['success' => false, 'status' => 404, 'error' => 'Target user not found.'];
        }
        if ($tType === 'group' && !$store->selectOne('groups', ['id' => $targetId])) {
            return ['success' => false, 'status' => 404, 'error' => 'Target group not found.'];
        }

        $existing = $store->selectOne('calendar_shares', [
            'calendar_id' => $calId,
            'target_type' => $tType,
            'target_id'   => $targetId
        ]);
        if ($existing) {
            $store->update('calendar_shares', ['permission' => $perm], ['id' => $existing['id']]);
            return ['success' => true, 'status' => 200, 'share_id' => (int)$existing['id']];
        }
        $sid = $store->insert('calendar_shares', [
            'calendar_id' => $calId,
            'target_type' => $tType,
            'target_id'   => $targetId,
            'permission'  => $perm,
            'created_at'  => time()
        ]);
        AuditLogger::log($projectRoot, 'calendar_share', "calendar:{$calId}->{$tType}:{$targetId}", 'ok', ['perm' => $perm]);
        return ['success' => true, 'status' => 200, 'share_id' => $sid];
    }

    public static function unshareCalendar(string $projectRoot, int $actorId, int $shareId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $sh = $store->selectOne('calendar_shares', ['id' => $shareId]);
        if (!$sh) return ['success' => false, 'status' => 404, 'error' => 'Share not found.'];
        $cal = $store->selectOne('calendars', ['id' => (int)$sh['calendar_id']]);
        if (!$cal || (int)$cal['owner_user_id'] !== $actorId) {
            return ['success' => false, 'status' => 403, 'error' => 'Only the calendar owner can revoke sharing.'];
        }
        $store->delete('calendar_shares', ['id' => $shareId]);
        return ['success' => true, 'status' => 200];
    }

    public static function listShareTargets(string $projectRoot, int $actorId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $users = [];
        foreach ($store->select('users', ['is_active' => 1], ['username' => 'ASC']) as $u) {
            if ((int)$u['id'] === $actorId) continue;
            $users[] = [
                'id'           => (int)$u['id'],
                'username'     => (string)$u['username'],
                'display_name' => (string)($u['display_name'] ?: $u['username'])
            ];
        }
        $groups = [];
        foreach ($store->select('groups', [], ['name' => 'ASC']) as $g) {
            $groups[] = [
                'id'   => (int)$g['id'],
                'name' => (string)$g['name']
            ];
        }
        return ['users' => $users, 'groups' => $groups];
    }

    // -------------------------------------------------------------------------
    // RRULE PARSER & RECURRENCE EXPANDER (RFC 5545 Subset)
    // -------------------------------------------------------------------------

    public static function sanitizeRrule(string $raw): string {
        $raw = strtoupper(trim($raw));
        if ($raw === '' || $raw === 'NONE') return '';
        $parts = explode(';', $raw);
        $map = [];
        foreach ($parts as $p) {
            $kv = explode('=', trim($p), 2);
            if (count($kv) !== 2) continue;
            $map[trim($kv[0])] = trim($kv[1]);
        }
        $freq = $map['FREQ'] ?? '';
        if (!in_array($freq, self::VALID_FREQS, true)) {
            return '';
        }
        $out = ['FREQ=' . $freq];
        if (isset($map['INTERVAL'])) {
            $iv = max(1, min(365, (int)$map['INTERVAL']));
            if ($iv > 1) $out[] = 'INTERVAL=' . $iv;
        }
        if (isset($map['COUNT'])) {
            $cnt = max(1, min(365, (int)$map['COUNT']));
            $out[] = 'COUNT=' . $cnt;
        } elseif (isset($map['UNTIL']) && preg_match('/^\d{8}(?:T\d{6}Z)?$/', $map['UNTIL'])) {
            $out[] = 'UNTIL=' . $map['UNTIL'];
        }
        return implode(';', $out);
    }

    public static function parseRrule(string $rrule): ?array {
        $clean = self::sanitizeRrule($rrule);
        if ($clean === '') return null;
        $parsed = ['freq' => '', 'interval' => 1, 'count' => null, 'until' => null];
        foreach (explode(';', $clean) as $seg) {
            [$k, $v] = array_pad(explode('=', $seg, 2), 2, '');
            if ($k === 'FREQ') $parsed['freq'] = $v;
            elseif ($k === 'INTERVAL') $parsed['interval'] = max(1, (int)$v);
            elseif ($k === 'COUNT') $parsed['count'] = max(1, min(365, (int)$v));
            elseif ($k === 'UNTIL') {
                $dt = strlen($v) === 8
                    ? \DateTimeImmutable::createFromFormat('!Ymd', $v, new \DateTimeZone('UTC'))
                    : \DateTimeImmutable::createFromFormat('!Ymd\THis\Z', $v, new \DateTimeZone('UTC'));
                if ($dt) $parsed['until'] = $dt->getTimestamp() + (strlen($v) === 8 ? 86399 : 0);
            }
        }
        return $parsed['freq'] !== '' ? $parsed : null;
    }

    private static function advanceOccurrence(\DateTimeImmutable $dt, string $freq, int $interval): \DateTimeImmutable {
        if ($freq === 'DAILY') return $dt->modify("+{$interval} days");
        if ($freq === 'WEEKLY') return $dt->modify("+{$interval} weeks");
        if ($freq === 'MONTHLY') return $dt->modify("+{$interval} months");
        if ($freq === 'YEARLY') return $dt->modify("+{$interval} years");
        return $dt->modify('+1 day');
    }

    /**
     * Expands a single event (handling optional RRULE) into concrete occurrences intersecting `[rangeStart, rangeEnd]`.
     */
    public static function expandEventOccurrences(array $ev, int $rangeStart, int $rangeEnd, array $calMeta = []): array {
        $startTs = (int)$ev['start_ts'];
        $endTs = max($startTs, (int)$ev['end_ts']);
        $duration = max(0, $endTs - $startTs);
        $rruleStr = trim((string)($ev['rrule'] ?? ''));
        $rule = self::parseRrule($rruleStr);

        $tzName = self::sanitizeTimezone((string)($calMeta['timezone'] ?? 'UTC'));
        $tzObj = new \DateTimeZone($tzName);

        $baseFormatted = static function (int $occStart, int $occEnd, bool $isRecurring, int $occIdx) use ($ev, $calMeta, $rruleStr, $tzObj): array {
            $att = @json_decode((string)($ev['attendees_json'] ?? '[]'), true);
            $startIso = (new \DateTimeImmutable('@' . $occStart))->setTimezone($tzObj)->format('c');
            $endIso = (new \DateTimeImmutable('@' . $occEnd))->setTimezone($tzObj)->format('c');
            return [
                'id'               => (int)$ev['id'],
                'occurrence_id'    => $isRecurring ? ((int)$ev['id'] . '_' . $occStart) : (string)$ev['id'],
                'calendar_id'      => (int)$ev['calendar_id'],
                'calendar_name'    => (string)($calMeta['name'] ?? ''),
                'calendar_color'   => (string)($calMeta['color'] ?? '#3b82f6'),
                'calendar_access'  => (string)($calMeta['access'] ?? 'read'),
                'uid'              => (string)($ev['uid'] ?? ''),
                'title'            => (string)($ev['title'] ?? ''),
                'description'      => (string)($ev['description'] ?? ''),
                'location'         => (string)($ev['location'] ?? ''),
                'start_ts'         => $occStart,
                'end_ts'           => $occEnd,
                'start_iso'        => $startIso,
                'end_iso'          => $endIso,
                'all_day'          => !empty($ev['all_day']),
                'rrule'            => $rruleStr,
                'is_recurring'     => $isRecurring,
                'occurrence_index' => $occIdx,
                'reminder_minutes' => (int)($ev['reminder_minutes'] ?? 0),
                'attendees'        => is_array($att) ? $att : [],
                'vfs_path'         => (string)($ev['vfs_path'] ?? '')
            ];
        };

        if ($rule === null) {
            if ($endTs < $rangeStart || $startTs > $rangeEnd) {
                return [];
            }
            return [$baseFormatted($startTs, $endTs, false, 0)];
        }

        $out = [];
        $tzName = self::sanitizeTimezone((string)($calMeta['timezone'] ?? 'Europe/Paris'));
        $dt = (new \DateTimeImmutable('@' . $startTs))->setTimezone(new \DateTimeZone($tzName));
        $maxCount = $rule['count'] ?? self::MAX_EXPANSION_OCCURRENCES;
        $untilTs = $rule['until'] ?? $rangeEnd;
        $hardEnd = min($rangeEnd, $untilTs);

        for ($i = 0; $i < self::MAX_EXPANSION_OCCURRENCES && $i < $maxCount; $i++) {
            $occStart = $dt->getTimestamp();
            if ($occStart > $hardEnd) {
                break;
            }
            $occEnd = $occStart + $duration;
            if ($occEnd >= $rangeStart && $occStart <= $rangeEnd) {
                $out[] = $baseFormatted($occStart, $occEnd, true, $i);
            }
            $dt = self::advanceOccurrence($dt, $rule['freq'], $rule['interval']);
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // EVENTS CRUD, SEARCH, CONFLICTS & FREE-SLOT FINDER
    // -------------------------------------------------------------------------

    public static function listEventsInRange(
        string $projectRoot,
        int $actorId,
        int $rangeStart,
        int $rangeEnd,
        ?array $filterCalendarIds = null
    ): array {
        $calendars = self::listCalendarsForActor($projectRoot, $actorId);
        $calMap = [];
        foreach ($calendars as $c) {
            if ($filterCalendarIds !== null && !in_array((int)$c['id'], $filterCalendarIds, true)) {
                continue;
            }
            $calMap[(int)$c['id']] = $c;
        }
        if (empty($calMap)) {
            return [];
        }

        $store = AtelierStore::forRoot($projectRoot);
        $allEvents = $store->select('calendar_events', [], ['start_ts' => 'ASC']);
        $expanded = [];
        foreach ($allEvents as $ev) {
            $cid = (int)($ev['calendar_id'] ?? 0);
            if (!isset($calMap[$cid])) continue;
            $occs = self::expandEventOccurrences($ev, $rangeStart, $rangeEnd, $calMap[$cid]);
            foreach ($occs as $o) {
                $expanded[] = $o;
            }
        }

        usort($expanded, static function (array $a, array $b): int {
            if ($a['start_ts'] !== $b['start_ts']) return $a['start_ts'] <=> $b['start_ts'];
            return strcmp($a['title'], $b['title']);
        });

        return $expanded;
    }

    public static function searchEvents(string $projectRoot, int $actorId, string $query, int $limit = 30): array {
        $q = mb_strtolower(trim($query));
        if ($q === '') return [];
        $now = time();
        $events = self::listEventsInRange($projectRoot, $actorId, $now - 365 * 86400, $now + 365 * 86400);
        $hits = [];
        foreach ($events as $ev) {
            $hay = mb_strtolower($ev['title'] . ' ' . $ev['description'] . ' ' . $ev['location'] . ' ' . $ev['calendar_name'] . ' ' . ($ev['vfs_path'] ?? ''));
            if (mb_strpos($hay, $q) !== false) {
                $hits[] = $ev;
                if (count($hits) >= $limit) break;
            }
        }
        return $hits;
    }

    public static function findConflicts(string $projectRoot, int $actorId, int $startTs, int $endTs, int $excludeEventId = 0): array {
        $events = self::listEventsInRange($projectRoot, $actorId, $startTs - 86400, $endTs + 86400);
        $conflicts = [];
        foreach ($events as $ev) {
            if ($excludeEventId > 0 && (int)$ev['id'] === $excludeEventId) continue;
            if (!empty($ev['all_day'])) continue;
            if ($ev['start_ts'] < $endTs && $ev['end_ts'] > $startTs) {
                $conflicts[] = [
                    'id'            => $ev['id'],
                    'title'         => $ev['title'],
                    'calendar_name' => $ev['calendar_name'],
                    'start_iso'     => $ev['start_iso'],
                    'end_iso'       => $ev['end_iso']
                ];
            }
        }
        return $conflicts;
    }

    /**
     * Computes available free slots across the actor's visible calendars (or a specific calendar).
     */
    public static function findFreeSlots(
        string $projectRoot,
        int $actorId,
        int $rangeStart,
        int $rangeEnd,
        int $durationMin = 60,
        int $workStartHour = 9,
        int $workEndHour = 18,
        array $workDays = [1, 2, 3, 4, 5],
        string $timezone = 'Europe/Paris',
        int $bufferMin = 0,
        ?array $filterCalendarIds = null,
        int $maxSlots = 15
    ): array {
        $durSec = max(15, min(480, $durationMin)) * 60;
        $bufSec = max(0, min(120, $bufferMin)) * 60;
        $tz = new \DateTimeZone(self::sanitizeTimezone($timezone));
        $safeEnd = min($rangeEnd, $rangeStart + 31 * 86400);

        $busy = self::listEventsInRange($projectRoot, $actorId, $rangeStart - 86400, $safeEnd + 86400, $filterCalendarIds);
        $busyIntervals = [];
        foreach ($busy as $ev) {
            if (!empty($ev['all_day'])) {
                $busyIntervals[] = [$ev['start_ts'], $ev['end_ts']];
            } else {
                $busyIntervals[] = [$ev['start_ts'] - $bufSec, $ev['end_ts'] + $bufSec];
            }
        }

        $now = time();
        $slots = [];
        $cursorDay = (new \DateTimeImmutable('@' . $rangeStart))->setTimezone($tz)->setTime(0, 0, 0);
        $endDay = (new \DateTimeImmutable('@' . $safeEnd))->setTimezone($tz)->setTime(23, 59, 59);

        while ($cursorDay <= $endDay && count($slots) < $maxSlots) {
            $isoDow = (int)$cursorDay->format('N'); // 1..7
            if (in_array($isoDow, $workDays, true)) {
                $dayStart = $cursorDay->setTime($workStartHour, 0, 0)->getTimestamp();
                $dayEnd = $cursorDay->setTime($workEndHour, 0, 0)->getTimestamp();
                $slotStart = max($dayStart, $rangeStart, $now);
                // Round up to next 15-min boundary
                $rem = $slotStart % 900;
                if ($rem > 0) $slotStart += (900 - $rem);

                while (($slotStart + $durSec) <= min($dayEnd, $safeEnd) && count($slots) < $maxSlots) {
                    $slotEnd = $slotStart + $durSec;
                    $overlaps = false;
                    $jumpTo = null;
                    foreach ($busyIntervals as [$bs, $be]) {
                        if ($bs < $slotEnd && $be > $slotStart) {
                            $overlaps = true;
                            $jumpTo = max($jumpTo ?? 0, $be);
                        }
                    }
                    if (!$overlaps) {
                        $slots[] = [
                            'start_ts'     => $slotStart,
                            'end_ts'       => $slotEnd,
                            'start_iso'    => gmdate('c', $slotStart),
                            'end_iso'      => gmdate('c', $slotEnd),
                            'local_label'  => (new \DateTimeImmutable('@' . $slotStart))->setTimezone($tz)->format('Y-m-d H:i')
                                . ' – ' . (new \DateTimeImmutable('@' . $slotEnd))->setTimezone($tz)->format('H:i'),
                            'duration_min' => (int)($durSec / 60)
                        ];
                        $slotStart = $slotEnd;
                    } else {
                        $next = max($slotStart + 900, (int)$jumpTo);
                        $r2 = $next % 900;
                        if ($r2 > 0) $next += (900 - $r2);
                        $slotStart = $next;
                    }
                }
            }
            $cursorDay = $cursorDay->modify('+1 day');
        }

        return $slots;
    }

    public static function parseTimestamp($val, ?string $defaultTz = null): ?int {
        if (is_int($val) || (is_string($val) && ctype_digit(trim($val)))) {
            $ts = (int)$val;
            return $ts > 0 ? $ts : null;
        }
        $str = trim((string)$val);
        if ($str === '') return null;
        if ($defaultTz !== null && $defaultTz !== '' && !preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $str)) {
            try {
                $dt = new \DateTimeImmutable($str, new \DateTimeZone(self::sanitizeTimezone($defaultTz)));
                $ts = $dt->getTimestamp();
                return $ts > 0 ? $ts : null;
            } catch (\Throwable $e) {
                // fall through to strtotime
            }
        }
        $ts = strtotime($str);
        return ($ts !== false && $ts > 0) ? $ts : null;
    }

    public static function saveEvent(string $projectRoot, int $actorId, array $input): array {
        $store = AtelierStore::forRoot($projectRoot);
        $eventId = isset($input['id']) ? (int)$input['id'] : 0;

        $existingEv = $eventId > 0 ? $store->selectOne('calendar_events', ['id' => $eventId]) : null;
        if ($eventId > 0 && !$existingEv) {
            return ['success' => false, 'status' => 404, 'error' => 'Event not found.'];
        }
        if ($existingEv) {
            $oldAccess = self::getActorCalendarAccess($projectRoot, $actorId, (int)$existingEv['calendar_id']);
            if ($oldAccess !== 'owner' && $oldAccess !== 'write') {
                return ['success' => false, 'status' => 403, 'error' => 'Write access denied for this event.'];
            }
        }

        $calId = isset($input['calendar_id']) ? (int)$input['calendar_id'] : 0;
        if ($calId <= 0) {
            if ($existingEv) {
                $calId = (int)$existingEv['calendar_id'];
            }
            if ($calId <= 0) {
                $def = self::ensureDefaultCalendar($projectRoot, $actorId);
                $calId = (int)$def['id'];
            }
        }

        $access = self::getActorCalendarAccess($projectRoot, $actorId, $calId);
        if ($access !== 'owner' && $access !== 'write') {
            return ['success' => false, 'status' => 403, 'error' => 'Write access denied for this calendar.'];
        }

        $rawTitle = array_key_exists('title', $input) ? $input['title'] : ($existingEv['title'] ?? '');
        $title = mb_substr(trim((string)$rawTitle), 0, 160);
        if ($title === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Event title is required.'];
        }

        $calRow = $store->selectOne('calendars', ['id' => $calId]);
        $parseTz = !empty($input['timezone'])
            ? self::sanitizeTimezone((string)$input['timezone'])
            : ($calRow ? self::sanitizeTimezone((string)($calRow['timezone'] ?? 'Europe/Paris')) : 'Europe/Paris');

        $hasStartInput = array_key_exists('start_ts', $input) || array_key_exists('start_iso', $input) || array_key_exists('start', $input);
        $startTs = $hasStartInput
            ? self::parseTimestamp($input['start_ts'] ?? ($input['start_iso'] ?? ($input['start'] ?? null)), $parseTz)
            : ($existingEv ? (int)$existingEv['start_ts'] : null);
        if ($startTs === null) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid start date/time is required.'];
        }
        $allDay = array_key_exists('all_day', $input)
            ? (!empty($input['all_day']) ? 1 : 0)
            : ($existingEv ? (int)$existingEv['all_day'] : 0);
        $hasEndInput = array_key_exists('end_ts', $input) || array_key_exists('end_iso', $input) || array_key_exists('end', $input);
        $endTs = $hasEndInput
            ? self::parseTimestamp($input['end_ts'] ?? ($input['end_iso'] ?? ($input['end'] ?? null)), $parseTz)
            : ($existingEv ? (int)$existingEv['end_ts'] : null);
        if ($endTs === null || $endTs < $startTs) {
            $endTs = $allDay ? ($startTs + 86399) : ($startTs + 3600);
        }

        $desc = array_key_exists('description', $input)
            ? mb_substr(trim((string)$input['description']), 0, 4000)
            : (string)($existingEv['description'] ?? '');
        $loc = array_key_exists('location', $input)
            ? mb_substr(trim((string)$input['location']), 0, 240)
            : (string)($existingEv['location'] ?? '');
        $rrule = array_key_exists('rrule', $input)
            ? self::sanitizeRrule((string)$input['rrule'])
            : (string)($existingEv['rrule'] ?? '');
        $remMin = array_key_exists('reminder_minutes', $input)
            ? max(0, min(10080, (int)$input['reminder_minutes']))
            : (int)($existingEv['reminder_minutes'] ?? 0);
        $vfsPath = array_key_exists('vfs_path', $input)
            ? mb_substr(trim(str_replace('\\', '/', (string)$input['vfs_path'])), 0, 500)
            : (string)($existingEv['vfs_path'] ?? '');
        if (strpos($vfsPath, '..') !== false) $vfsPath = '';

        $attendees = [];
        if (array_key_exists('attendees', $input) && is_array($input['attendees'])) {
            foreach (array_slice($input['attendees'], 0, 30) as $a) {
                if (!is_array($a)) continue;
                $aName = mb_substr(trim((string)($a['name'] ?? '')), 0, 80);
                $aEmail = trim((string)($a['email'] ?? ''));
                if ($aName !== '' || ($aEmail !== '' && filter_var($aEmail, FILTER_VALIDATE_EMAIL))) {
                    $attendees[] = ['name' => $aName, 'email' => $aEmail];
                }
            }
        } elseif ($existingEv && !empty($existingEv['attendees_json'])) {
            $decodedAtt = @json_decode((string)$existingEv['attendees_json'], true);
            if (is_array($decodedAtt)) $attendees = $decodedAtt;
        }

        $conflicts = $allDay ? [] : self::findConflicts($projectRoot, $actorId, $startTs, $endTs, $eventId);
        $now = time();

        if ($existingEv) {
            $store->update('calendar_events', [
                'calendar_id'      => $calId,
                'title'            => $title,
                'description'      => $desc,
                'location'         => $loc,
                'start_ts'         => $startTs,
                'end_ts'           => $endTs,
                'all_day'          => $allDay,
                'rrule'            => $rrule,
                'reminder_minutes' => $remMin,
                'attendees_json'   => json_encode($attendees),
                'vfs_path'         => $vfsPath,
                'updated_at'       => $now
            ], ['id' => $eventId]);
            $saved = $store->selectOne('calendar_events', ['id' => $eventId]);
            AuditLogger::log($projectRoot, 'calendar_event_update', 'event:' . $eventId, 'ok');
            return [
                'success'   => true,
                'status'    => 200,
                'event'     => self::expandEventOccurrences($saved, $startTs - 1, $endTs + 1)[0] ?? $saved,
                'conflicts' => $conflicts
            ];
        }

        $uid = 'evt_' . bin2hex(random_bytes(8)) . '@atelier.local';
        $row = [
            'calendar_id'          => $calId,
            'uid'                  => $uid,
            'title'                => $title,
            'description'          => $desc,
            'location'             => $loc,
            'start_ts'             => $startTs,
            'end_ts'               => $endTs,
            'all_day'              => $allDay,
            'rrule'                => $rrule,
            'reminder_minutes'     => $remMin,
            'reminder_sent_for_ts' => 0,
            'attendees_json'       => json_encode($attendees),
            'vfs_path'             => $vfsPath,
            'created_by'           => $actorId,
            'created_at'           => $now,
            'updated_at'           => $now
        ];
        $newId = $store->insert('calendar_events', $row);
        $row['id'] = $newId;
        AuditLogger::log($projectRoot, 'calendar_event_create', 'event:' . $newId, 'ok');
        return [
            'success'   => true,
            'status'    => 200,
            'event'     => self::expandEventOccurrences($row, $startTs - 1, $endTs + 1)[0] ?? $row,
            'conflicts' => $conflicts
        ];
    }

    public static function deleteEvent(string $projectRoot, int $actorId, int $eventId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $existing = $store->selectOne('calendar_events', ['id' => $eventId]);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Event not found.'];
        }
        $access = self::getActorCalendarAccess($projectRoot, $actorId, (int)$existing['calendar_id']);
        if ($access !== 'owner' && $access !== 'write') {
            return ['success' => false, 'status' => 403, 'error' => 'Write access denied for this event.'];
        }
        $store->delete('calendar_events', ['id' => $eventId]);
        AuditLogger::log($projectRoot, 'calendar_event_delete', 'event:' . $eventId, 'ok');
        return ['success' => true, 'status' => 200];
    }

    // -------------------------------------------------------------------------
    // RFC 5545 iCALENDAR (.ics) EXPORT & IMPORT
    // -------------------------------------------------------------------------

    private static function escapeIcsText(string $text): string {
        $s = str_replace(["\\", ";", ",", "\r\n", "\r", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"], $text);
        return $s;
    }

    private static function unescapeIcsText(string $text): string {
        return str_replace(["\\n", "\\N", "\\,", "\\;", "\\\\"], ["\n", "\n", ",", ";", "\\"], $text);
    }

    public static function exportCalendarIcs(string $projectRoot, array $cal): string {
        $store = AtelierStore::forRoot($projectRoot);
        $events = $store->select('calendar_events', ['calendar_id' => (int)$cal['id']], ['start_ts' => 'ASC']);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Atelier by GallusTech//Calendar 1.0//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escapeIcsText((string)($cal['name'] ?? 'Atelier')),
            'X-WR-TIMEZONE:' . self::sanitizeTimezone((string)($cal['timezone'] ?? 'Europe/Paris'))
        ];

        $dtstamp = gmdate('Ymd\THis\Z');
        foreach ($events as $ev) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . preg_replace('/[\r\n]/', '', (string)($ev['uid'] ?: ('evt_' . $ev['id'] . '@atelier.local')));
            $lines[] = 'DTSTAMP:' . $dtstamp;
            if (!empty($ev['all_day'])) {
                $lines[] = 'DTSTART;VALUE=DATE:' . gmdate('Ymd', (int)$ev['start_ts']);
                $lines[] = 'DTEND;VALUE=DATE:' . gmdate('Ymd', (int)$ev['end_ts'] + 86400);
            } else {
                $lines[] = 'DTSTART:' . gmdate('Ymd\THis\Z', (int)$ev['start_ts']);
                $lines[] = 'DTEND:' . gmdate('Ymd\THis\Z', (int)$ev['end_ts']);
            }
            $lines[] = 'SUMMARY:' . self::escapeIcsText((string)$ev['title']);
            if (!empty($ev['description'])) {
                $lines[] = 'DESCRIPTION:' . self::escapeIcsText((string)$ev['description']);
            }
            if (!empty($ev['location'])) {
                $lines[] = 'LOCATION:' . self::escapeIcsText((string)$ev['location']);
            }
            if (!empty($ev['rrule'])) {
                $cleanRr = self::sanitizeRrule((string)$ev['rrule']);
                if ($cleanRr !== '') $lines[] = 'RRULE:' . $cleanRr;
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    public static function importIcs(string $projectRoot, int $actorId, int $calId, string $icsRaw): array {
        $access = self::getActorCalendarAccess($projectRoot, $actorId, $calId);
        if ($access !== 'owner' && $access !== 'write') {
            return ['success' => false, 'status' => 403, 'error' => 'Write access denied for target calendar.'];
        }
        if (strlen($icsRaw) > 2 * 1024 * 1024) {
            return ['success' => false, 'status' => 400, 'error' => 'ICS payload exceeds 2 MB limit.'];
        }

        // Unfold RFC 5545 folded lines (CRLF/LF followed by space or tab)
        $unfolded = preg_replace("/\r\n[ \t]|\n[ \t]/", '', $icsRaw);
        $rawLines = preg_split("/\r\n|\n|\r/", (string)$unfolded) ?: [];

        $parsedEvents = [];
        $inEvent = false;
        $cur = [];

        foreach ($rawLines as $line) {
            $trim = trim($line);
            if ($trim === 'BEGIN:VEVENT') {
                $inEvent = true;
                $cur = [];
                continue;
            }
            if ($trim === 'END:VEVENT') {
                if ($inEvent && !empty($cur['SUMMARY']) && !empty($cur['DTSTART'])) {
                    $parsedEvents[] = $cur;
                    if (count($parsedEvents) >= self::MAX_ICS_IMPORT_EVENTS) break;
                }
                $inEvent = false;
                continue;
            }
            if (!$inEvent || strpos($line, ':') === false) continue;
            [$propPart, $valPart] = explode(':', $line, 2);
            $propName = strtoupper(explode(';', $propPart, 2)[0]);
            $cur[$propName] = $valPart;
            if (stripos($propPart, 'VALUE=DATE') !== false && stripos($propPart, 'DATE-TIME') === false && $propName === 'DTSTART') {
                $cur['_ALL_DAY'] = true;
            }
        }

        $parseIcsDate = static function (string $v): ?int {
            $v = trim($v);
            if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $v, $m)) {
                return gmmktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]);
            }
            if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $v, $m)) {
                return mktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]);
            }
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
                return gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]);
            }
            return self::parseTimestamp($v);
        };

        $imported = 0;
        foreach ($parsedEvents as $pe) {
            $sTs = $parseIcsDate((string)$pe['DTSTART']);
            if ($sTs === null) continue;
            $allDay = !empty($pe['_ALL_DAY']) || (strlen(trim((string)$pe['DTSTART'])) === 8);
            $eTs = isset($pe['DTEND']) ? $parseIcsDate((string)$pe['DTEND']) : null;
            if ($allDay && $eTs !== null && $eTs > $sTs) {
                $eTs -= 1; // RFC 5545 exclusive DATE DTEND
            }
            if ($eTs === null || $eTs < $sTs) {
                $eTs = $allDay ? ($sTs + 86399) : ($sTs + 3600);
            }
            $res = self::saveEvent($projectRoot, $actorId, [
                'calendar_id' => $calId,
                'title'       => self::unescapeIcsText((string)$pe['SUMMARY']),
                'description' => self::unescapeIcsText((string)($pe['DESCRIPTION'] ?? '')),
                'location'    => self::unescapeIcsText((string)($pe['LOCATION'] ?? '')),
                'start_ts'    => $sTs,
                'end_ts'      => $eTs,
                'all_day'     => $allDay,
                'rrule'       => (string)($pe['RRULE'] ?? '')
            ]);
            if (!empty($res['success'])) {
                $imported++;
            }
        }

        return ['success' => true, 'status' => 200, 'imported' => $imported, 'parsed' => count($parsedEvents)];
    }

    // -------------------------------------------------------------------------
    // WORKER EMAIL REMINDERS (bin/worker.php + Mailer)
    // -------------------------------------------------------------------------

    public static function processDueReminders(string $projectRoot, ?int $nowTs = null): int {
        $now = $nowTs ?? time();
        $store = AtelierStore::forRoot($projectRoot);
        $events = $store->select('calendar_events', [], ['start_ts' => 'ASC']);
        if (empty($events)) return 0;

        $calsById = [];
        foreach ($store->select('calendars') as $c) {
            $calsById[(int)$c['id']] = $c;
        }
        $usersById = [];
        foreach ($store->select('users') as $u) {
            $usersById[(int)$u['id']] = $u;
        }

        $sentCount = 0;
        foreach ($events as $ev) {
            $remMin = (int)($ev['reminder_minutes'] ?? 0);
            if ($remMin <= 0) continue;
            $cal = $calsById[(int)$ev['calendar_id']] ?? null;
            if (!$cal) continue;

            $ownerId = (int)($cal['owner_user_id'] ?? 0);
            $owner = $ownerId > 0 ? ($usersById[$ownerId] ?? null) : null;
            $toEmail = trim((string)($owner['email'] ?? ''));
            if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) continue;

            $windowSec = $remMin * 60;
            $occs = self::expandEventOccurrences($ev, $now, $now + $windowSec + 60, $cal);
            $lastSentFor = (int)($ev['reminder_sent_for_ts'] ?? 0);

            foreach ($occs as $occ) {
                $occStart = (int)$occ['start_ts'];
                if ($occStart <= $now || ($occStart - $windowSec) > $now) continue;
                if ($lastSentFor === $occStart) continue;

                $tz = new \DateTimeZone(self::sanitizeTimezone((string)($cal['timezone'] ?? 'Europe/Paris')));
                $localStart = (new \DateTimeImmutable('@' . $occStart))->setTimezone($tz)->format('Y-m-d H:i');
                $subject = '[Atelier Calendrier] Rappel : ' . $occ['title'];
                $body = "Rappel d'événement Atelier\n\n"
                    . "Titre      : {$occ['title']}\n"
                    . "Calendrier : {$cal['name']}\n"
                    . "Début      : {$localStart} ({$cal['timezone']})\n"
                    . ($occ['location'] !== '' ? "Lieu       : {$occ['location']}\n" : '')
                    . ($occ['description'] !== '' ? "\n{$occ['description']}\n" : '');

                $mailRes = Mailer::send($projectRoot, $toEmail, $subject, $body);
                if (!empty($mailRes['success'])) {
                    $store->update('calendar_events', ['reminder_sent_for_ts' => $occStart], ['id' => (int)$ev['id']]);
                    $sentCount++;
                    break;
                }
            }
        }
        return $sentCount;
    }

    // -------------------------------------------------------------------------
    // PUBLIC FEED & PUBLIC BOOKING PAGE (/cal/<token>.ics & /book/<token>)
    // -------------------------------------------------------------------------

    public static function getCalendarByFeedToken(string $projectRoot, string $token): ?array {
        $clean = trim($token);
        if (!preg_match('/^[a-zA-Z0-9_-]{16,128}$/', $clean)) return null;
        $store = AtelierStore::forRoot($projectRoot);
        foreach ($store->select('calendars') as $c) {
            $ft = (string)($c['feed_token'] ?? '');
            if ($ft !== '' && hash_equals($ft, $clean)) {
                return $c;
            }
        }
        return null;
    }

    public static function getPublicBookingInfo(string $projectRoot, string $token, int $daysAhead = 14): ?array {
        $clean = trim($token);
        if (!preg_match('/^[a-zA-Z0-9_-]{16,128}$/', $clean)) return null;
        $store = AtelierStore::forRoot($projectRoot);
        $cal = null;
        foreach ($store->select('calendars') as $c) {
            $bt = (string)($c['booking_token'] ?? '');
            if ($bt !== '' && !empty($c['booking_enabled']) && hash_equals($bt, $clean)) {
                $cal = $c;
                break;
            }
        }
        if (!$cal) return null;

        $cfg = self::sanitizeBookingConfig(@json_decode((string)($cal['booking_config_json'] ?? '{}'), true));
        $ownerId = (int)($cal['owner_user_id'] ?? 0);
        $now = time();
        $slots = self::findFreeSlots(
            $projectRoot,
            $ownerId,
            $now + 1800,
            $now + max(1, min(30, $daysAhead)) * 86400,
            $cfg['duration_min'],
            $cfg['work_start_hour'],
            $cfg['work_end_hour'],
            $cfg['work_days'],
            self::sanitizeTimezone((string)($cal['timezone'] ?? 'Europe/Paris')),
            $cfg['buffer_min'],
            null,
            30
        );

        // Privacy invariant: NEVER expose private event titles or descriptions on /book/<token>
        return [
            'calendar_id'     => (int)$cal['id'],
            'calendar_name'   => (string)$cal['name'],
            'calendar_color'  => self::sanitizeColor((string)$cal['color']),
            'timezone'        => self::sanitizeTimezone((string)$cal['timezone']),
            'duration_min'    => $cfg['duration_min'],
            'available_slots' => $slots
        ];
    }

    public static function submitPublicBooking(string $projectRoot, string $token, array $input): array {
        $info = self::getPublicBookingInfo($projectRoot, $token, 30);
        if ($info === null) {
            return ['success' => false, 'status' => 404, 'error' => 'Booking page not found or disabled.'];
        }

        $guestName = mb_substr(trim((string)($input['name'] ?? '')), 0, 80);
        $guestEmail = trim((string)($input['email'] ?? ''));
        $note = mb_substr(trim((string)($input['note'] ?? '')), 0, 600);
        $slotStart = (int)($input['start_ts'] ?? 0);

        if ($guestName === '' || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 400, 'error' => 'Valid guest name and email are required.'];
        }

        $matchedSlot = null;
        foreach ($info['available_slots'] as $s) {
            if ((int)$s['start_ts'] === $slotStart) {
                $matchedSlot = $s;
                break;
            }
        }
        if ($matchedSlot === null) {
            return ['success' => false, 'status' => 409, 'error' => 'Selected time slot is no longer available.'];
        }

        $store = AtelierStore::forRoot($projectRoot);
        $cal = $store->selectOne('calendars', ['id' => (int)$info['calendar_id']]);
        if (!$cal) return ['success' => false, 'status' => 404, 'error' => 'Calendar unavailable.'];
        $cfg = self::sanitizeBookingConfig(@json_decode((string)($cal['booking_config_json'] ?? '{}'), true));
        $ownerId = (int)($cal['owner_user_id'] ?? 0);

        $title = $cfg['title_prefix'] . ' — ' . $guestName;
        $desc = "Réservation via lien public /book/\nParticipant : {$guestName} <{$guestEmail}>"
            . ($note !== '' ? "\n\nNote : {$note}" : '');

        $res = self::saveEvent($projectRoot, $ownerId, [
            'calendar_id'      => (int)$cal['id'],
            'title'            => $title,
            'description'      => $desc,
            'start_ts'         => (int)$matchedSlot['start_ts'],
            'end_ts'           => (int)$matchedSlot['end_ts'],
            'all_day'          => false,
            'reminder_minutes' => 15,
            'attendees'        => [['name' => $guestName, 'email' => $guestEmail]]
        ]);
        if (empty($res['success'])) {
            return $res;
        }

        // Notify guest and calendar owner via Mailer (best-effort)
        Mailer::send(
            $projectRoot,
            $guestEmail,
            '[Atelier] Confirmation de rendez-vous : ' . $matchedSlot['local_label'],
            "Bonjour {$guestName},\n\nVotre rendez-vous est confirmé :\nCréneau : {$matchedSlot['local_label']} ({$info['timezone']})\nAgenda : {$info['calendar_name']}\n"
        );
        if ($ownerId > 0) {
            $owner = $store->selectOne('users', ['id' => $ownerId]);
            $ownerEmail = trim((string)($owner['email'] ?? ''));
            if ($ownerEmail !== '' && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
                Mailer::send(
                    $projectRoot,
                    $ownerEmail,
                    "[Atelier Calendrier] Nouveau RDV : {$guestName} ({$matchedSlot['local_label']})",
                    $desc . "\nCréneau : {$matchedSlot['local_label']} ({$info['timezone']})\n"
                );
            }
        }

        return [
            'success' => true,
            'status'  => 200,
            'slot'    => $matchedSlot,
            'event'   => $res['event']
        ];
    }
}
