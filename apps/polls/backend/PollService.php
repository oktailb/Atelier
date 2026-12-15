<?php
/**
 * Atelier by GallusTech - FEAT-13: Polls, Date Scheduling & Public Forms Service
 * Supports:
 *   - Date scheduling polls (`date_poll` — Yes / Maybe / No matrix, Framadate/Doodle style)
 *   - Single / multiple choice polls (`choice_poll`)
 *   - Lightweight structured forms (`form` — text, textarea, single_choice, multiple_choice, date, rating 1-5)
 *   - Public signed route `/f/<token>` with optional password, expiration, max_responses & anti-spam rate limiting
 *   - Safe CSV export (formula-injection neutralized) to browser or directly into Atelier VFS (ACL + quota checked)
 *   - Direct promotion of winning date slot into `apps/calendar` (FEAT-12)
 */

namespace Atelier\Apps\Polls\Backend;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Auth\AuthManager;
use Atelier\Kernel\Auth\ShareManager;
use Atelier\Kernel\Auth\UserManager;
use Atelier\Kernel\Data\AtelierStore;
use Atelier\Kernel\FS\CacheManager;
use Atelier\Kernel\Security\PathValidator;
use Atelier\Kernel\Security\RateLimiter;

class PollService {

    public const VALID_KINDS = ['date_poll', 'choice_poll', 'form'];
    public const VALID_FIELD_TYPES = ['text', 'textarea', 'single_choice', 'multiple_choice', 'date', 'rating'];
    public const VALID_DATE_VOTES = ['yes', 'maybe', 'no'];

    /**
     * Resolves authenticated actor ID (`users.id`, or `0` for legacy single-admin, or `null` if guest).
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

    public static function getCurrentActorUsername(): string {
        $user = AuthManager::getCurrentUser();
        if (is_array($user) && !empty($user['username'])) {
            return (string)$user['username'];
        }
        if (AuthManager::isAdminLoggedIn()) {
            return 'admin';
        }
        return '';
    }

    public static function sanitizeTimezone(string $tz): string {
        $clean = trim($tz);
        if ($clean === '') return 'Europe/Paris';
        try {
            new \DateTimeZone($clean);
            return $clean;
        } catch (\Throwable $e) {
            return 'Europe/Paris';
        }
    }

    /**
     * Sanitizes and normalizes poll schema items according to kind.
     *
     * @param array<int, mixed> $rawSchema
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeSchema(string $kind, array $rawSchema): array {
        $out = [];
        $seenIds = [];
        $idx = 0;

        foreach ($rawSchema as $entry) {
            if (!is_array($entry)) {
                if (is_string($entry) && trim($entry) !== '') {
                    $entry = ['label' => trim($entry)];
                } else {
                    continue;
                }
            }
            $idx++;
            $rawId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($entry['id'] ?? ''));
            $id = ($rawId !== '' && !isset($seenIds[$rawId])) ? substr($rawId, 0, 40) : ('item_' . $idx . '_' . bin2hex(random_bytes(3)));
            $seenIds[$id] = true;

            if ($kind === 'date_poll') {
                $startIso = trim((string)($entry['start_iso'] ?? $entry['start'] ?? ''));
                $endIso = trim((string)($entry['end_iso'] ?? $entry['end'] ?? ''));
                $label = mb_substr(trim((string)($entry['label'] ?? '')), 0, 140, 'UTF-8');
                if ($label === '' && $startIso !== '') {
                    $label = $startIso . ($endIso !== '' ? ' – ' . $endIso : '');
                }
                if ($label === '' && $startIso === '') continue;
                $out[] = [
                    'id'        => $id,
                    'label'     => $label,
                    'start_iso' => mb_substr($startIso, 0, 64, 'UTF-8'),
                    'end_iso'   => mb_substr($endIso, 0, 64, 'UTF-8')
                ];
            } elseif ($kind === 'choice_poll') {
                $label = mb_substr(trim((string)($entry['label'] ?? '')), 0, 160, 'UTF-8');
                if ($label === '') continue;
                $out[] = [
                    'id'    => $id,
                    'label' => $label
                ];
            } else {
                // form field
                $label = mb_substr(trim((string)($entry['label'] ?? '')), 0, 180, 'UTF-8');
                if ($label === '') continue;
                $type = strtolower(trim((string)($entry['type'] ?? 'text')));
                if (!in_array($type, self::VALID_FIELD_TYPES, true)) {
                    $type = 'text';
                }
                $opts = [];
                if ($type === 'single_choice' || $type === 'multiple_choice') {
                    $rawOpts = $entry['options'] ?? [];
                    if (is_string($rawOpts)) {
                        $rawOpts = array_map('trim', preg_split('/[\r\n,]+/', $rawOpts) ?: []);
                    }
                    if (is_array($rawOpts)) {
                        foreach ($rawOpts as $o) {
                            $cleanOpt = mb_substr(trim((string)$o), 0, 120, 'UTF-8');
                            if ($cleanOpt !== '') $opts[] = $cleanOpt;
                            if (count($opts) >= 30) break;
                        }
                    }
                }
                $out[] = [
                    'id'          => $id,
                    'label'       => $label,
                    'type'        => $type,
                    'required'    => !empty($entry['required']),
                    'placeholder' => mb_substr(trim((string)($entry['placeholder'] ?? '')), 0, 140, 'UTF-8'),
                    'options'     => $opts
                ];
            }
            if (count($out) >= 60) break;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function normalizeSettings(array $raw): array {
        return [
            'allow_multiple'      => array_key_exists('allow_multiple', $raw) ? (bool)$raw['allow_multiple'] : false,
            'allow_maybe'         => array_key_exists('allow_maybe', $raw) ? (bool)$raw['allow_maybe'] : true,
            'hide_results_public' => !empty($raw['hide_results_public']),
            'require_email'       => !empty($raw['require_email'])
        ];
    }

    public static function canManagePoll(array $poll, int $actorId): bool {
        if (AuthManager::isAdminLoggedIn()) return true;
        return (int)($poll['owner_user_id'] ?? -1) === $actorId;
    }

    /**
     * Hydrates a raw DB row into an API-safe poll structure (never leaks `password_hash`).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function formatPollRow(array $row, bool $includeOwnerMeta = true): array {
        $schema = is_string($row['schema_json'] ?? null) ? @json_decode($row['schema_json'], true) : ($row['schema_json'] ?? []);
        $settings = is_string($row['settings_json'] ?? null) ? @json_decode($row['settings_json'], true) : ($row['settings_json'] ?? []);
        $out = [
            'id'                => (string)($row['id'] ?? ''),
            'token'             => (string)($row['token'] ?? ''),
            'kind'              => (string)($row['kind'] ?? 'date_poll'),
            'title'             => (string)($row['title'] ?? ''),
            'description'       => (string)($row['description'] ?? ''),
            'location'          => (string)($row['location'] ?? ''),
            'timezone'          => (string)($row['timezone'] ?? 'Europe/Paris'),
            'schema'            => is_array($schema) ? $schema : [],
            'settings'          => self::normalizeSettings(is_array($settings) ? $settings : []),
            'has_password'      => !empty($row['password_hash']),
            'expires_at'        => !empty($row['expires_at']) ? (int)$row['expires_at'] : null,
            'max_responses'     => !empty($row['max_responses']) ? (int)$row['max_responses'] : null,
            'status'            => (string)($row['status'] ?? 'open'),
            'calendar_event_id' => !empty($row['calendar_event_id']) ? (string)$row['calendar_event_id'] : null,
            'created_at'        => (int)($row['created_at'] ?? 0),
            'updated_at'        => (int)($row['updated_at'] ?? 0)
        ];
        if ($includeOwnerMeta) {
            $out['owner_user_id'] = (int)($row['owner_user_id'] ?? 0);
            $out['owner_username'] = (string)($row['owner_username'] ?? '');
        }
        return $out;
    }

    /**
     * Computes live tallies, per-field stats and the automatic majority winning slot.
     *
     * @param array<string, mixed> $poll
     * @param array<int, array<string, mixed>> $responses
     * @return array<string, mixed>
     */
    public static function computeAnalytics(array $poll, array $responses): array {
        $kind = (string)($poll['kind'] ?? 'date_poll');
        $schema = is_array($poll['schema'] ?? null) ? $poll['schema'] : [];
        $count = count($responses);

        if ($kind === 'date_poll') {
            $slots = [];
            foreach ($schema as $s) {
                $sid = (string)($s['id'] ?? '');
                if ($sid === '') continue;
                $yes = 0;
                $maybe = 0;
                $no = 0;
                $yesNames = [];
                $maybeNames = [];
                foreach ($responses as $r) {
                    $ans = is_array($r['answers'] ?? null) ? $r['answers'] : [];
                    $v = strtolower((string)($ans[$sid] ?? ''));
                    if ($v === 'yes') {
                        $yes++;
                        $yesNames[] = (string)($r['respondent_name'] ?? 'Participant');
                    } elseif ($v === 'maybe') {
                        $maybe++;
                        $maybeNames[] = (string)($r['respondent_name'] ?? 'Participant');
                    } elseif ($v === 'no') {
                        $no++;
                    }
                }
                $slots[] = [
                    'id'          => $sid,
                    'label'       => (string)($s['label'] ?? ''),
                    'start_iso'   => (string)($s['start_iso'] ?? ''),
                    'end_iso'     => (string)($s['end_iso'] ?? ''),
                    'yes'         => $yes,
                    'maybe'       => $maybe,
                    'no'          => $no,
                    'score'       => ($yes * 2) + $maybe,
                    'yes_names'   => $yesNames,
                    'maybe_names' => $maybeNames
                ];
            }
            $winning = null;
            foreach ($slots as $sl) {
                if ($sl['yes'] === 0 && $sl['maybe'] === 0) continue;
                if ($winning === null
                    || $sl['yes'] > $winning['yes']
                    || ($sl['yes'] === $winning['yes'] && $sl['score'] > $winning['score'])) {
                    $winning = $sl;
                }
            }
            return [
                'response_count' => $count,
                'slots'          => $slots,
                'winning_slot'   => $winning
            ];
        }

        if ($kind === 'choice_poll') {
            $options = [];
            foreach ($schema as $opt) {
                $oid = (string)($opt['id'] ?? '');
                if ($oid === '') continue;
                $votes = 0;
                foreach ($responses as $r) {
                    $ans = is_array($r['answers'] ?? null) ? $r['answers'] : [];
                    $sel = $ans['selected'] ?? [];
                    if (!is_array($sel)) $sel = [$sel];
                    if (in_array($oid, array_map('strval', $sel), true)) {
                        $votes++;
                    }
                }
                $options[] = [
                    'id'      => $oid,
                    'label'   => (string)($opt['label'] ?? ''),
                    'votes'   => $votes,
                    'percent' => $count > 0 ? round(($votes / $count) * 100, 1) : 0.0
                ];
            }
            $winner = null;
            foreach ($options as $o) {
                if ($o['votes'] === 0) continue;
                if ($winner === null || $o['votes'] > $winner['votes']) {
                    $winner = $o;
                }
            }
            return [
                'response_count' => $count,
                'options'        => $options,
                'winning_option' => $winner
            ];
        }

        // form
        $fields = [];
        foreach ($schema as $f) {
            $fid = (string)($f['id'] ?? '');
            if ($fid === '') continue;
            $type = (string)($f['type'] ?? 'text');
            $filled = 0;
            $optionCounts = [];
            $ratingSum = 0;
            $ratingCount = 0;
            foreach ($responses as $r) {
                $ans = is_array($r['answers'] ?? null) ? $r['answers'] : [];
                if (!array_key_exists($fid, $ans)) continue;
                $val = $ans[$fid];
                if ($type === 'multiple_choice') {
                    $arr = is_array($val) ? $val : [$val];
                    $nonEmpty = array_filter(array_map('strval', $arr), static fn($v) => trim($v) !== '');
                    if (!empty($nonEmpty)) $filled++;
                    foreach ($nonEmpty as $v) {
                        $optionCounts[$v] = ($optionCounts[$v] ?? 0) + 1;
                    }
                } elseif ($type === 'single_choice') {
                    $sv = trim((string)$val);
                    if ($sv !== '') {
                        $filled++;
                        $optionCounts[$sv] = ($optionCounts[$sv] ?? 0) + 1;
                    }
                } elseif ($type === 'rating') {
                    $rv = (int)$val;
                    if ($rv >= 1 && $rv <= 5) {
                        $filled++;
                        $ratingSum += $rv;
                        $ratingCount++;
                    }
                } else {
                    if (trim((string)$val) !== '') $filled++;
                }
            }
            $fields[] = [
                'id'            => $fid,
                'label'         => (string)($f['label'] ?? ''),
                'type'          => $type,
                'filled_count'  => $filled,
                'option_counts' => $optionCounts,
                'avg_rating'    => $ratingCount > 0 ? round($ratingSum / $ratingCount, 2) : null
            ];
        }
        return [
            'response_count' => $count,
            'fields'         => $fields
        ];
    }

    /**
     * Lists polls accessible to the authenticated actor.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listPollsForActor(string $projectRoot, int $actorId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $isAdmin = AuthManager::isAdminLoggedIn();
        $rows = $isAdmin
            ? $store->select('polls', [], ['updated_at' => 'DESC'])
            : $store->select('polls', ['owner_user_id' => $actorId], ['updated_at' => 'DESC']);

        $allResp = $store->select('poll_responses', [], ['created_at' => 'ASC']);
        $byPoll = [];
        foreach ($allResp as $rr) {
            $pid = (string)($rr['poll_id'] ?? '');
            if (!isset($byPoll[$pid])) $byPoll[$pid] = [];
            $byPoll[$pid][] = self::formatResponseRow($rr);
        }

        $out = [];
        foreach ($rows as $row) {
            $poll = self::formatPollRow($row);
            $resps = $byPoll[$poll['id']] ?? [];
            $analytics = self::computeAnalytics($poll, $resps);
            $poll['response_count'] = count($resps);
            $poll['winning_slot'] = $analytics['winning_slot'] ?? null;
            $poll['winning_option'] = $analytics['winning_option'] ?? null;
            $poll['is_expired'] = ($poll['expires_at'] !== null && $poll['expires_at'] <= time());
            $out[] = $poll;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function formatResponseRow(array $row): array {
        $ans = is_string($row['answers_json'] ?? null) ? @json_decode($row['answers_json'], true) : ($row['answers_json'] ?? []);
        return [
            'id'                 => (string)($row['id'] ?? ''),
            'poll_id'            => (string)($row['poll_id'] ?? ''),
            'respondent_user_id' => isset($row['respondent_user_id']) && $row['respondent_user_id'] !== null ? (int)$row['respondent_user_id'] : null,
            'respondent_name'    => (string)($row['respondent_name'] ?? ''),
            'respondent_email'   => (string)($row['respondent_email'] ?? ''),
            'answers'            => is_array($ans) ? $ans : [],
            'comment'            => (string)($row['comment'] ?? ''),
            'created_at'         => (int)($row['created_at'] ?? 0),
            'updated_at'         => (int)($row['updated_at'] ?? 0)
        ];
    }

    /**
     * Fetches full poll detail + responses + computed analytics for an authorized actor.
     *
     * @return array<string, mixed>
     */
    public static function getPollDetails(string $projectRoot, int $actorId, string $pollIdOrToken): array {
        $store = AtelierStore::forRoot($projectRoot);
        $clean = trim($pollIdOrToken);
        if ($clean === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Poll ID required.'];
        }
        $row = $store->selectOne('polls', ['id' => $clean]) ?: $store->selectOne('polls', ['token' => $clean]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll not found.'];
        }
        if (!self::canManagePoll($row, $actorId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Access denied to this poll.'];
        }
        $poll = self::formatPollRow($row);
        $respRows = $store->select('poll_responses', ['poll_id' => $poll['id']], ['created_at' => 'ASC']);
        $responses = array_map([self::class, 'formatResponseRow'], $respRows);
        $analytics = self::computeAnalytics($poll, $responses);

        return [
            'success'   => true,
            'status'    => 200,
            'poll'      => $poll,
            'responses' => $responses,
            'analytics' => $analytics
        ];
    }

    /**
     * Creates or updates a poll / date-poll / form.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function savePoll(string $projectRoot, int $actorId, array $input): array {
        $store = AtelierStore::forRoot($projectRoot);
        $id = trim((string)($input['id'] ?? ''));
        $existing = $id !== '' ? $store->selectOne('polls', ['id' => $id]) : null;
        if ($id !== '' && !$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll not found.'];
        }
        if ($existing && !self::canManagePoll($existing, $actorId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permission denied to edit this poll.'];
        }

        $kind = strtolower(trim((string)($input['kind'] ?? ($existing['kind'] ?? 'date_poll'))));
        if (!in_array($kind, self::VALID_KINDS, true)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid poll kind.'];
        }

        $title = mb_substr(trim((string)($input['title'] ?? ($existing['title'] ?? ''))), 0, 160, 'UTF-8');
        if ($title === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Poll title is required.'];
        }
        $description = mb_substr(trim((string)($input['description'] ?? ($existing['description'] ?? ''))), 0, 2000, 'UTF-8');
        $location = mb_substr(trim((string)($input['location'] ?? ($existing['location'] ?? ''))), 0, 200, 'UTF-8');
        $timezone = self::sanitizeTimezone((string)($input['timezone'] ?? ($existing['timezone'] ?? 'Europe/Paris')));

        $rawSchema = $input['schema'] ?? ($input['slots'] ?? ($input['options'] ?? ($input['fields'] ?? null)));
        if (is_string($rawSchema)) {
            $dec = @json_decode($rawSchema, true);
            $rawSchema = is_array($dec) ? $dec : [];
        }
        if (is_array($rawSchema)) {
            $schema = self::normalizeSchema($kind, $rawSchema);
        } elseif ($existing) {
            $prev = @json_decode((string)$existing['schema_json'], true);
            $schema = is_array($prev) ? $prev : [];
        } else {
            $schema = [];
        }
        if (empty($schema)) {
            return ['success' => false, 'status' => 400, 'error' => 'At least one slot, option, or field is required.'];
        }

        $rawSettings = $input['settings'] ?? [];
        if (is_string($rawSettings)) {
            $decS = @json_decode($rawSettings, true);
            $rawSettings = is_array($decS) ? $decS : [];
        }
        if (!is_array($rawSettings)) $rawSettings = [];
        // Convenience top-level flags
        foreach (['allow_multiple', 'allow_maybe', 'hide_results_public', 'require_email'] as $flag) {
            if (array_key_exists($flag, $input) && !array_key_exists($flag, $rawSettings)) {
                $rawSettings[$flag] = (bool)$input[$flag];
            }
        }
        $prevSettings = $existing ? (@json_decode((string)$existing['settings_json'], true) ?: []) : [];
        $settings = self::normalizeSettings(array_merge(is_array($prevSettings) ? $prevSettings : [], $rawSettings));

        // Password handling: empty string = keep existing unless `clear_password` is truthy
        $passwordHash = $existing ? ($existing['password_hash'] ?? null) : null;
        if (!empty($input['clear_password'])) {
            $passwordHash = null;
        } elseif (isset($input['password']) && is_string($input['password']) && $input['password'] !== '') {
            $passwordHash = UserManager::hashPassword($input['password']);
        }

        $expiresAt = $existing ? ($existing['expires_at'] !== null ? (int)$existing['expires_at'] : null) : null;
        if (array_key_exists('expires_at', $input)) {
            if ($input['expires_at'] === null || $input['expires_at'] === '' || $input['expires_at'] === 0 || $input['expires_at'] === '0') {
                $expiresAt = null;
            } elseif (is_numeric($input['expires_at'])) {
                $expiresAt = (int)$input['expires_at'];
            } else {
                $ts = strtotime((string)$input['expires_at']);
                $expiresAt = $ts !== false ? $ts : null;
            }
        } elseif (!empty($input['expires_in_days']) && is_numeric($input['expires_in_days'])) {
            $days = max(1, min(365, (int)$input['expires_in_days']));
            $expiresAt = time() + ($days * 86400);
        }

        $maxResponses = $existing ? ($existing['max_responses'] !== null ? (int)$existing['max_responses'] : null) : null;
        if (array_key_exists('max_responses', $input)) {
            $mr = (int)$input['max_responses'];
            $maxResponses = $mr > 0 ? min(100000, $mr) : null;
        }

        $status = strtolower(trim((string)($input['status'] ?? ($existing['status'] ?? 'open'))));
        if (!in_array($status, ['open', 'closed'], true)) {
            $status = 'open';
        }

        $now = time();
        $schemaJson = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $settingsJson = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        if ($existing) {
            $store->update('polls', [
                'kind'          => $kind,
                'title'         => $title,
                'description'   => $description,
                'location'      => $location,
                'timezone'      => $timezone,
                'schema_json'   => $schemaJson,
                'settings_json' => $settingsJson,
                'password_hash' => $passwordHash,
                'expires_at'    => $expiresAt,
                'max_responses' => $maxResponses,
                'status'        => $status,
                'updated_at'    => $now
            ], ['id' => $id]);
            $saved = $store->selectOne('polls', ['id' => $id]);
            AuditLogger::log($projectRoot, 'poll_update', $id, 'ok', ['kind' => $kind]);
        } else {
            $newId = 'poll_' . bin2hex(random_bytes(8));
            $token = bin2hex(random_bytes(16));
            $store->insert('polls', [
                'id'                => $newId,
                'owner_user_id'     => $actorId,
                'owner_username'    => self::getCurrentActorUsername(),
                'token'             => $token,
                'kind'              => $kind,
                'title'             => $title,
                'description'       => $description,
                'location'          => $location,
                'timezone'          => $timezone,
                'schema_json'       => $schemaJson,
                'settings_json'     => $settingsJson,
                'password_hash'     => $passwordHash,
                'expires_at'        => $expiresAt,
                'max_responses'     => $maxResponses,
                'status'            => $status,
                'calendar_event_id' => null,
                'created_at'        => $now,
                'updated_at'        => $now
            ]);
            $saved = $store->selectOne('polls', ['id' => $newId]);
            AuditLogger::log($projectRoot, 'poll_create', $newId, 'ok', ['kind' => $kind]);
        }

        return [
            'success' => true,
            'status'  => 200,
            'poll'    => self::formatPollRow($saved ?: [])
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function setPollStatus(string $projectRoot, int $actorId, string $pollId, string $status): array {
        $store = AtelierStore::forRoot($projectRoot);
        $row = $store->selectOne('polls', ['id' => trim($pollId)]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll not found.'];
        }
        if (!self::canManagePoll($row, $actorId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permission denied.'];
        }
        $cleanStatus = in_array(strtolower($status), ['open', 'closed'], true) ? strtolower($status) : 'closed';
        $store->update('polls', ['status' => $cleanStatus, 'updated_at' => time()], ['id' => (string)$row['id']]);
        return ['success' => true, 'status' => 200, 'poll_status' => $cleanStatus];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deletePoll(string $projectRoot, int $actorId, string $pollId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $row = $store->selectOne('polls', ['id' => trim($pollId)]);
        if (!$row) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll not found.'];
        }
        if (!self::canManagePoll($row, $actorId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permission denied.'];
        }
        $store->delete('poll_responses', ['poll_id' => (string)$row['id']]);
        $store->delete('polls', ['id' => (string)$row['id']]);
        AuditLogger::log($projectRoot, 'poll_delete', (string)$row['id'], 'ok');
        return ['success' => true, 'status' => 200];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deleteResponse(string $projectRoot, int $actorId, string $pollId, string $responseId): array {
        $store = AtelierStore::forRoot($projectRoot);
        $poll = $store->selectOne('polls', ['id' => trim($pollId)]);
        if (!$poll) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll not found.'];
        }
        if (!self::canManagePoll($poll, $actorId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permission denied.'];
        }
        $deleted = $store->delete('poll_responses', ['id' => trim($responseId), 'poll_id' => (string)$poll['id']]);
        if ($deleted <= 0) {
            return ['success' => false, 'status' => 404, 'error' => 'Response not found.'];
        }
        return ['success' => true, 'status' => 200];
    }

    /**
     * Public resolution by `/f/<token>`.
     *
     * @return array<string, mixed>
     */
    public static function resolvePublicPoll(string $projectRoot, string $token): array {
        $clean = trim($token);
        if ($clean === '' || !preg_match('/^[A-Za-z0-9_-]{12,128}$/', $clean)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Poll or form not found.'];
        }
        $store = AtelierStore::forRoot($projectRoot);
        $row = $store->selectOne('polls', ['token' => $clean]);
        if (!$row) {
            return ['ok' => false, 'status' => 404, 'error' => 'Poll or form not found.'];
        }
        $expired = !empty($row['expires_at']) && (int)$row['expires_at'] <= time();
        $poll = self::formatPollRow($row, false);
        $respRows = $store->select('poll_responses', ['poll_id' => $poll['id']], ['created_at' => 'ASC']);
        $responses = array_map([self::class, 'formatResponseRow'], $respRows);
        $analytics = self::computeAnalytics($poll, $responses);

        return [
            'ok'            => true,
            'status'        => 200,
            'raw_row'       => $row,
            'poll'          => $poll,
            'responses'     => $responses,
            'analytics'     => $analytics,
            'is_expired'    => $expired,
            'is_closed'     => ($poll['status'] === 'closed'),
            'is_full'       => ($poll['max_responses'] !== null && count($responses) >= $poll['max_responses'])
        ];
    }

    public static function isPublicPollUnlocked(array $rawRow): bool {
        if (empty($rawRow['password_hash'])) return true;
        $actorId = self::getCurrentActorId();
        if ($actorId !== null && self::canManagePoll($rawRow, $actorId)) {
            return true;
        }
        AuthManager::ensureSessionStarted();
        $tok = (string)($rawRow['token'] ?? '');
        $bag = $_SESSION['atelier_unlocked_polls'] ?? [];
        return is_array($bag) && $tok !== '' && !empty($bag[$tok]);
    }

    public static function unlockPublicPoll(array $rawRow, string $password): bool {
        if (empty($rawRow['password_hash'])) return true;
        if (!password_verify($password, (string)$rawRow['password_hash'])) {
            return false;
        }
        AuthManager::ensureSessionStarted();
        if (!isset($_SESSION['atelier_unlocked_polls']) || !is_array($_SESSION['atelier_unlocked_polls'])) {
            $_SESSION['atelier_unlocked_polls'] = [];
        }
        $_SESSION['atelier_unlocked_polls'][(string)$rawRow['token']] = time();
        return true;
    }

    /**
     * Looks up a raw poll DB row by secret share token or internal ID.
     *
     * @return array<string, mixed>|null
     */
    public static function findPollRow(string $projectRoot, string $tokenOrId): ?array {
        $clean = trim($tokenOrId);
        if ($clean === '') {
            return null;
        }
        $store = AtelierStore::forRoot($projectRoot);
        $row = $store->selectOne('polls', ['token' => $clean]);
        if (is_array($row)) {
            return $row;
        }
        $byId = $store->selectOne('polls', ['id' => $clean]);
        return is_array($byId) ? $byId : null;
    }

    /**
     * Validates and persists a response to a poll/date-poll/form (from `/f/<token>` or WebOS).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function submitResponse(string $projectRoot, string $tokenOrId, array $input, bool $isPublic = true): array {
        $store = AtelierStore::forRoot($projectRoot);
        $clean = trim($tokenOrId);
        if ($clean === '') {
            return ['success' => false, 'status' => 404, 'error' => 'Poll or form not found.'];
        }
        $rowByToken = $store->selectOne('polls', ['token' => $clean]);
        $row = is_array($rowByToken) ? $rowByToken : $store->selectOne('polls', ['id' => $clean]);
        if (!is_array($row)) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll or form not found.'];
        }

        // SEC-2026-H04: Never honor $isPublic = false unless the authenticated actor actually manages this poll
        $actorId = self::getCurrentActorId();
        $canManage = ($actorId !== null && self::canManagePoll($row, $actorId));
        $effectivePublic = $isPublic || !$canManage;

        // Non-managers must know the secret share token (never accept bare internal poll_id)
        if ($effectivePublic && !is_array($rowByToken)) {
            return ['success' => false, 'status' => 404, 'error' => 'Poll or form not found.'];
        }
        if ($effectivePublic && !self::isPublicPollUnlocked($row)) {
            return ['success' => false, 'status' => 401, 'requires_password' => true, 'error' => 'Password required.'];
        }
        if ((string)($row['status'] ?? 'open') === 'closed') {
            return ['success' => false, 'status' => 423, 'error' => 'This poll is closed.'];
        }
        if (!empty($row['expires_at']) && (int)$row['expires_at'] <= time()) {
            return ['success' => false, 'status' => 410, 'error' => 'This poll has expired.'];
        }

        $poll = self::formatPollRow($row);
        $existingCount = $store->count('poll_responses', ['poll_id' => $poll['id']]);
        if ($poll['max_responses'] !== null && $existingCount >= $poll['max_responses']) {
            return ['success' => false, 'status' => 409, 'error' => 'Maximum number of responses reached.'];
        }

        $name = mb_substr(trim((string)($input['respondent_name'] ?? $input['name'] ?? '')), 0, 100, 'UTF-8');
        if ($name === '') {
            $curUser = AuthManager::getCurrentUser();
            if (is_array($curUser)) {
                $name = (string)($curUser['display_name'] ?? $curUser['username'] ?? '');
            }
        }
        if ($name === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Participant name is required.'];
        }

        $email = mb_substr(trim((string)($input['respondent_email'] ?? $input['email'] ?? '')), 0, 160, 'UTF-8');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid email address.'];
        }
        if (!empty($poll['settings']['require_email']) && $email === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Email address is required.'];
        }

        $comment = mb_substr(trim((string)($input['comment'] ?? '')), 0, 1000, 'UTF-8');
        $rawAnswers = $input['answers'] ?? [];
        if (is_string($rawAnswers)) {
            $dec = @json_decode($rawAnswers, true);
            $rawAnswers = is_array($dec) ? $dec : [];
        }
        if (!is_array($rawAnswers)) $rawAnswers = [];

        $cleanAnswers = [];
        $kind = $poll['kind'];
        $schema = $poll['schema'];

        if ($kind === 'date_poll') {
            $allowMaybe = !empty($poll['settings']['allow_maybe']);
            $hasAny = false;
            foreach ($schema as $s) {
                $sid = (string)$s['id'];
                $v = strtolower(trim((string)($rawAnswers[$sid] ?? ($input['slot_' . $sid] ?? 'no'))));
                if ($v === 'maybe' && !$allowMaybe) $v = 'no';
                if (!in_array($v, self::VALID_DATE_VOTES, true)) $v = 'no';
                $cleanAnswers[$sid] = $v;
                if ($v !== 'no') $hasAny = true;
            }
            if (!$hasAny && empty($rawAnswers) && empty(array_filter(array_keys($input), static fn($k) => strpos((string)$k, 'slot_') === 0))) {
                return ['success' => false, 'status' => 400, 'error' => 'Please select your availability for the proposed slots.'];
            }
        } elseif ($kind === 'choice_poll') {
            $validIds = array_column($schema, 'id');
            $sel = $rawAnswers['selected'] ?? ($input['selected'] ?? []);
            if (!is_array($sel)) $sel = ($sel !== '' ? [(string)$sel] : []);
            $sel = array_values(array_unique(array_intersect(array_map('strval', $sel), $validIds)));
            if (empty($sel)) {
                return ['success' => false, 'status' => 400, 'error' => 'Please choose at least one option.'];
            }
            if (empty($poll['settings']['allow_multiple']) && count($sel) > 1) {
                $sel = [$sel[0]];
            }
            $cleanAnswers['selected'] = $sel;
        } else {
            // form
            foreach ($schema as $f) {
                $fid = (string)$f['id'];
                $type = (string)$f['type'];
                $required = !empty($f['required']);
                $rawVal = array_key_exists($fid, $rawAnswers) ? $rawAnswers[$fid] : ($input['field_' . $fid] ?? null);

                if ($type === 'multiple_choice') {
                    $arr = is_array($rawVal) ? $rawVal : ($rawVal !== null && $rawVal !== '' ? [(string)$rawVal] : []);
                    $allowed = is_array($f['options'] ?? null) ? $f['options'] : [];
                    $vals = array_values(array_unique(array_intersect(array_map('strval', $arr), $allowed)));
                    if ($required && empty($vals)) {
                        return ['success' => false, 'status' => 400, 'error' => 'Required field missing: ' . $f['label']];
                    }
                    $cleanAnswers[$fid] = $vals;
                } elseif ($type === 'single_choice') {
                    $sv = trim((string)$rawVal);
                    $allowed = is_array($f['options'] ?? null) ? $f['options'] : [];
                    if ($sv !== '' && !empty($allowed) && !in_array($sv, $allowed, true)) {
                        return ['success' => false, 'status' => 400, 'error' => 'Invalid choice for: ' . $f['label']];
                    }
                    if ($required && $sv === '') {
                        return ['success' => false, 'status' => 400, 'error' => 'Required field missing: ' . $f['label']];
                    }
                    $cleanAnswers[$fid] = $sv;
                } elseif ($type === 'rating') {
                    $rv = (int)$rawVal;
                    if ($rv < 1 || $rv > 5) {
                        if ($required) {
                            return ['success' => false, 'status' => 400, 'error' => 'Rating (1-5) required for: ' . $f['label']];
                        }
                        $rv = 0;
                    }
                    $cleanAnswers[$fid] = $rv;
                } elseif ($type === 'date') {
                    $dv = trim((string)$rawVal);
                    if ($dv !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2})?$/', $dv)) {
                        return ['success' => false, 'status' => 400, 'error' => 'Invalid date format for: ' . $f['label']];
                    }
                    if ($required && $dv === '') {
                        return ['success' => false, 'status' => 400, 'error' => 'Required field missing: ' . $f['label']];
                    }
                    $cleanAnswers[$fid] = $dv;
                } else {
                    $maxLen = ($type === 'textarea') ? 4000 : 500;
                    $tv = mb_substr(trim((string)$rawVal), 0, $maxLen, 'UTF-8');
                    if ($required && $tv === '') {
                        return ['success' => false, 'status' => 400, 'error' => 'Required field missing: ' . $f['label']];
                    }
                    $cleanAnswers[$fid] = $tv;
                }
            }
        }

        $now = time();
        $respId = 'resp_' . bin2hex(random_bytes(8));
        $ipHash = substr(hash('sha256', RateLimiter::getClientIp() . '|' . $poll['id']), 0, 24);

        $store->insert('poll_responses', [
            'id'                 => $respId,
            'poll_id'            => $poll['id'],
            'respondent_user_id' => ($actorId !== null && $actorId > 0) ? $actorId : null,
            'respondent_name'    => $name,
            'respondent_email'   => $email,
            'answers_json'       => json_encode($cleanAnswers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'comment'            => $comment,
            'ip_hash'            => $ipHash,
            'created_at'         => $now,
            'updated_at'         => $now
        ]);

        $saved = $store->selectOne('poll_responses', ['id' => $respId]);
        return [
            'success'  => true,
            'status'   => 200,
            'response' => self::formatResponseRow($saved ?: [])
        ];
    }

    /**
     * Neutralizes spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`) before writing CSV cells.
     */
    public static function sanitizeCsvCell(string $val): string {
        $s = str_replace(["\r\n", "\r"], "\n", $val);
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    /**
     * Generates a UTF-8 BOM CSV export of all poll responses, and optionally writes it directly into the VFS.
     *
     * @return array<string, mixed>
     */
    public static function exportCsv(
        string $projectRoot,
        string $mediaDir,
        int $actorId,
        string $pollId,
        bool $saveToVfs = false,
        string $vfsDir = ''
    ): array {
        $det = self::getPollDetails($projectRoot, $actorId, $pollId);
        if (empty($det['success'])) return $det;

        $poll = $det['poll'];
        $responses = $det['responses'];
        $schema = $poll['schema'];
        $kind = $poll['kind'];

        $fp = fopen('php://temp', 'r+');
        if (!$fp) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to initialize CSV buffer.'];
        }
        fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel/Calc

        $headers = ['Participant', 'Email', 'Submitted At'];
        if ($kind === 'date_poll') {
            foreach ($schema as $s) $headers[] = (string)$s['label'];
        } elseif ($kind === 'choice_poll') {
            $headers[] = 'Selection';
        } else {
            foreach ($schema as $f) $headers[] = (string)$f['label'];
        }
        $headers[] = 'Comment';
        fputcsv($fp, array_map([self::class, 'sanitizeCsvCell'], $headers), ',', '"', '\\');

        $optLabelById = [];
        if ($kind === 'choice_poll') {
            foreach ($schema as $o) $optLabelById[(string)$o['id']] = (string)$o['label'];
        }

        foreach ($responses as $r) {
            $row = [
                (string)$r['respondent_name'],
                (string)$r['respondent_email'],
                gmdate('Y-m-d H:i:s', (int)$r['created_at']) . ' UTC'
            ];
            $ans = is_array($r['answers'] ?? null) ? $r['answers'] : [];
            if ($kind === 'date_poll') {
                foreach ($schema as $s) {
                    $row[] = (string)($ans[(string)$s['id']] ?? 'no');
                }
            } elseif ($kind === 'choice_poll') {
                $sel = is_array($ans['selected'] ?? null) ? $ans['selected'] : [];
                $labels = array_map(static fn($oid) => $optLabelById[(string)$oid] ?? (string)$oid, $sel);
                $row[] = implode('; ', $labels);
            } else {
                foreach ($schema as $f) {
                    $val = $ans[(string)$f['id']] ?? '';
                    $row[] = is_array($val) ? implode('; ', array_map('strval', $val)) : (string)$val;
                }
            }
            $row[] = (string)$r['comment'];
            fputcsv($fp, array_map([self::class, 'sanitizeCsvCell'], $row), ',', '"', '\\');
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);
        $csvStr = is_string($csv) ? $csv : '';

        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$poll['title']) ?: 'poll';
        $slug = trim($slug, '_') ?: 'poll';
        $filename = substr($slug, 0, 48) . '_responses_' . date('Ymd_His') . '.csv';

        $savedVfsPath = null;
        if ($saveToVfs) {
            $targetDir = trim(str_replace('\\', '/', $vfsDir), '/');
            if ($targetDir === '' || $targetDir === '~') {
                $home = AuthManager::getEffectiveHomeDir();
                $targetDir = $home !== '' ? ($home . '/Documents') : '';
            } elseif (strpos($targetDir, '~/') === 0) {
                $home = AuthManager::getEffectiveHomeDir();
                $targetDir = $home !== '' ? ($home . '/' . ltrim(substr($targetDir, 2), '/')) : '';
            }
            $targetDir = ShareManager::normalizeRelPath($targetDir);
            if ($targetDir !== '' && !AuthManager::isAdminLoggedIn() && !ShareManager::canWritePath($targetDir, $mediaDir)) {
                return ['success' => false, 'status' => 403, 'error' => 'Write access denied for target VFS folder.'];
            }
            if ($targetDir === '' && !AuthManager::isAdminLoggedIn()) {
                return ['success' => false, 'status' => 403, 'error' => 'Target folder required inside your home directory.'];
            }
            $absDir = PathValidator::sanitizeDirectory($targetDir, $mediaDir);
            if ($absDir === null) {
                // Create home/Documents if user home exists
                $home = AuthManager::getEffectiveHomeDir();
                $homeAbs = $home !== '' ? PathValidator::sanitizeDirectory($home, $mediaDir) : null;
                if ($homeAbs && is_dir($homeAbs) && $targetDir === $home . '/Documents') {
                    @mkdir($homeAbs . '/Documents', 0755, true);
                    $absDir = PathValidator::sanitizeDirectory($targetDir, $mediaDir);
                }
            }
            if ($absDir === null || !is_dir($absDir)) {
                return ['success' => false, 'status' => 404, 'error' => 'Target VFS directory not found.'];
            }
            // SEC-2026-M01: Enforce disk quota using real `UserManager::getUserQuotaInfo()` on target home owner (or current user)
            $quotaOwner = null;
            if (preg_match('#^users/([^/]+)(?:/|$)#i', $targetDir, $um)) {
                $quotaOwner = UserManager::findByUsername($projectRoot, $um[1]);
            }
            if (!is_array($quotaOwner)) {
                $curUser = AuthManager::getCurrentUser();
                if (is_array($curUser) && !empty($curUser['id'])) {
                    $quotaOwner = UserManager::findById($projectRoot, (int)$curUser['id']) ?: $curUser;
                }
            }
            if (is_array($quotaOwner)) {
                $qInfo = UserManager::getUserQuotaInfo($projectRoot, $mediaDir, $quotaOwner);
                if (!empty($qInfo['is_limited']) && ((int)$qInfo['used_bytes'] + strlen($csvStr)) > (int)$qInfo['quota_bytes']) {
                    return ['success' => false, 'status' => 413, 'error' => 'Storage quota exceeded.'];
                }
            }
            $destAbs = rtrim(str_replace('\\', '/', $absDir), '/') . '/' . $filename;
            if (@file_put_contents($destAbs, $csvStr, LOCK_EX) === false) {
                return ['success' => false, 'status' => 500, 'error' => 'Failed to write CSV to VFS.'];
            }
            $savedVfsPath = ($targetDir !== '' ? $targetDir . '/' : '') . $filename;
            CacheManager::invalidateDirCache($absDir, $mediaDir, '.thumbnails');
        }

        return [
            'success'  => true,
            'status'   => 200,
            'filename' => $filename,
            'csv'      => $csvStr,
            'vfs_path' => $savedVfsPath,
            'count'    => count($responses)
        ];
    }

    /**
     * FEAT-12 Calendar Integration: creates an event in the actor's calendar from a winning (or chosen) date_poll slot.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function promoteSlotToCalendar(string $projectRoot, int $actorId, string $pollId, array $input = []): array {
        $det = self::getPollDetails($projectRoot, $actorId, $pollId);
        if (empty($det['success'])) return $det;

        $poll = $det['poll'];
        if ($poll['kind'] !== 'date_poll') {
            return ['success' => false, 'status' => 400, 'error' => 'Only date scheduling polls can create a calendar event.'];
        }

        $analytics = $det['analytics'];
        $slots = is_array($analytics['slots'] ?? null) ? $analytics['slots'] : [];
        $reqSlotId = trim((string)($input['slot_id'] ?? ''));
        $chosen = null;
        if ($reqSlotId !== '') {
            foreach ($slots as $sl) {
                if ((string)$sl['id'] === $reqSlotId) {
                    $chosen = $sl;
                    break;
                }
            }
        }
        if ($chosen === null) {
            $chosen = $analytics['winning_slot'] ?? ($slots[0] ?? null);
        }
        if (!is_array($chosen)) {
            return ['success' => false, 'status' => 400, 'error' => 'No date slot available to schedule.'];
        }

        $startIso = trim((string)($chosen['start_iso'] ?? ''));
        $endIso = trim((string)($chosen['end_iso'] ?? ''));
        if ($startIso === '') {
            return ['success' => false, 'status' => 400, 'error' => 'Selected slot has no ISO start date/time.'];
        }

        $calSvcFile = str_replace('\\', '/', dirname(__DIR__, 2)) . '/calendar/backend/CalendarService.php';
        if (!is_file($calSvcFile)) {
            $calSvcFile = rtrim(str_replace('\\', '/', $projectRoot), '/') . '/apps/calendar/backend/CalendarService.php';
        }
        if (!is_file($calSvcFile)) {
            return ['success' => false, 'status' => 501, 'error' => 'Calendar module (FEAT-12) is not installed.'];
        }
        require_once $calSvcFile;

        $participants = array_merge($chosen['yes_names'] ?? [], array_map(static fn($n) => $n . ' (si besoin)', $chosen['maybe_names'] ?? []));
        $descParts = [];
        if ($poll['description'] !== '') $descParts[] = $poll['description'];
        $descParts[] = 'Créneau retenu via sondage : ' . $chosen['label'] . ' (' . (int)$chosen['yes'] . ' oui, ' . (int)$chosen['maybe'] . ' si besoin)';
        if (!empty($participants)) {
            $descParts[] = 'Participants : ' . implode(', ', $participants);
        }

        $evPayload = [
            'calendar_id' => isset($input['calendar_id']) ? (int)$input['calendar_id'] : 0,
            'title'       => trim((string)($input['title'] ?? '')) ?: (string)$poll['title'],
            'description' => implode("\n\n", $descParts),
            'location'    => trim((string)($input['location'] ?? '')) ?: (string)$poll['location'],
            'start_iso'   => $startIso,
            'end_iso'     => $endIso !== '' ? $endIso : null,
            'timezone'    => (string)$poll['timezone']
        ];

        $calRes = \Atelier\Apps\Calendar\Backend\CalendarService::saveEvent($projectRoot, $actorId, $evPayload);
        if (empty($calRes['success'])) {
            return $calRes;
        }

        $evId = (string)($calRes['event']['id'] ?? '');
        if ($evId !== '') {
            $store = AtelierStore::forRoot($projectRoot);
            $store->update('polls', [
                'calendar_event_id' => $evId,
                'status'            => !empty($input['close_poll']) ? 'closed' : (string)$poll['status'],
                'updated_at'        => time()
            ], ['id' => $poll['id']]);
        }

        return [
            'success' => true,
            'status'  => 200,
            'event'   => $calRes['event'] ?? null,
            'slot'    => $chosen
        ];
    }
}
