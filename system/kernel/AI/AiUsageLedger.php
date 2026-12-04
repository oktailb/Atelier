<?php
/**
 * Atelier by GallusTech - Compagnon Quotas & Models Usage Ledger (`AiUsageLedger`)
 *
 * Tracks per-user LLM calls (tokens, estimated USD spend, cache savings, and real-time
 * provider rate-limit headers) across rolling 5-hour, 24-hour, 7-day, and 30-day windows
 * inside `storage/ai_usage/<scope>.json` (protected by `.htaccess Deny from all`).
 *
 * Privacy & security invariants:
 * - Stores ONLY numeric counters, model/profile IDs, timestamps, and rate-limit headers
 *   (NEVER prompts, replies, or API keys).
 * - Strictly scoped to the authenticated actor (`u_<id>` or `admin`), zero cross-user leakage.
 */

namespace Atelier\Kernel\AI;

use Atelier\Kernel\Config\ConfigStore;

class AiUsageLedger {

    private const MAX_ENTRIES = 2000;
    private const RETENTION_SECONDS = 35 * 86400; // 35 days

    public static function getUsageDir(string $projectRoot): string {
        $dir = rtrim(str_replace('\\', '/', ConfigStore::getStorageDir($projectRoot)), '/') . '/ai_usage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Deny from all\n", LOCK_EX);
        }
        return $dir;
    }

    private static function getLedgerFilePath(string $projectRoot, string $scope): string {
        $safeScope = preg_replace('/[^a-zA-Z0-9_-]/', '', $scope);
        if ($safeScope === '') $safeScope = 'anon';
        return self::getUsageDir($projectRoot) . '/' . $safeScope . '.json';
    }

    private static function readLedger(string $projectRoot, string $scope): array {
        $path = self::getLedgerFilePath($projectRoot, $scope);
        if (!is_file($path)) {
            return ['entries' => [], 'rate_limits' => []];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? @json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['entries' => [], 'rate_limits' => []];
        }
        return [
            'entries'     => is_array($decoded['entries'] ?? null) ? $decoded['entries'] : [],
            'rate_limits' => is_array($decoded['rate_limits'] ?? null) ? $decoded['rate_limits'] : []
        ];
    }

    private static function writeLedger(string $projectRoot, string $scope, array $data): bool {
        $path = self::getLedgerFilePath($projectRoot, $scope);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $path)) {
            $ok = @file_put_contents($path, $json, LOCK_EX) !== false;
            @unlink($tmp);
            return $ok;
        }
        return true;
    }

    /**
     * Appends an LLM completion call (or 429 rate-limit hit) to the user's ledger.
     */
    public static function recordCall(string $projectRoot, string $scope, array $entry, ?int $nowTs = null): void {
        if ($scope === '' || $scope === 'anon') return;
        $now = $nowTs ?? time();
        $ledger = self::readLedger($projectRoot, $scope);

        $cutoff = $now - self::RETENTION_SECONDS;
        $entries = array_values(array_filter($ledger['entries'], static function ($e) use ($cutoff) {
            return is_array($e) && ((int)($e['ts'] ?? 0)) >= $cutoff;
        }));

        $profileId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($entry['profile_id'] ?? 'default'));
        if ($profileId === '') $profileId = 'default';
        $provider = strtolower(trim((string)($entry['provider'] ?? 'openai_compat')));
        $model = mb_substr(trim((string)($entry['model'] ?? '')), 0, 120);

        $entries[] = [
            'ts'                => $now,
            'profile_id'        => $profileId,
            'provider'          => $provider,
            'model'             => $model,
            'input_tokens'      => max(0, (int)($entry['input_tokens'] ?? 0)),
            'output_tokens'     => max(0, (int)($entry['output_tokens'] ?? 0)),
            'thought_tokens'    => max(0, (int)($entry['thought_tokens'] ?? 0)),
            'cached_tokens'     => max(0, (int)($entry['cached_tokens'] ?? 0)),
            'cost_usd'          => max(0.0, round((float)($entry['cost_usd'] ?? 0.0), 6)),
            'saved_by_cache_usd'=> max(0.0, round((float)($entry['saved_by_cache_usd'] ?? 0.0), 6)),
            'local_free'        => !empty($entry['local_free']) || $provider === 'ollama',
            'status'            => (int)($entry['status'] ?? 200)
        ];

        if (count($entries) > self::MAX_ENTRIES) {
            $entries = array_slice($entries, -self::MAX_ENTRIES);
        }

        $rateLimits = is_array($ledger['rate_limits'] ?? null) ? $ledger['rate_limits'] : [];
        if (!empty($entry['rate_limits']) && is_array($entry['rate_limits'])) {
            $rl = $entry['rate_limits'];
            $rl['captured_at'] = (int)($rl['captured_at'] ?? $now);
            $rl['model'] = $model;
            $rateLimits[$profileId] = $rl;
        }

        self::writeLedger($projectRoot, $scope, [
            'entries'     => $entries,
            'rate_limits' => $rateLimits
        ]);
    }

    public static function resetUserLedger(string $projectRoot, string $scope): bool {
        if ($scope === '' || $scope === 'anon') return false;
        return self::writeLedger($projectRoot, $scope, [
            'entries'     => [],
            'rate_limits' => []
        ]);
    }

    private static function computeWindowStats(array $entries, int $now, int $windowSec): array {
        $start = $now - $windowSec;
        $req = 0;
        $in = 0;
        $out = 0;
        $thought = 0;
        $cached = 0;
        $cost = 0.0;
        $saved = 0.0;
        $oldestTs = null;

        foreach ($entries as $e) {
            $ts = (int)($e['ts'] ?? 0);
            if ($ts < $start || $ts > $now + 60) continue;
            $req++;
            $in += (int)($e['input_tokens'] ?? 0);
            $out += (int)($e['output_tokens'] ?? 0);
            $thought += (int)($e['thought_tokens'] ?? 0);
            $cached += (int)($e['cached_tokens'] ?? 0);
            $cost += (float)($e['cost_usd'] ?? 0.0);
            $saved += (float)($e['saved_by_cache_usd'] ?? 0.0);
            if ($oldestTs === null || $ts < $oldestTs) {
                $oldestTs = $ts;
            }
        }

        $resetInSec = ($oldestTs !== null) ? max(0, ($oldestTs + $windowSec) - $now) : 0;
        return [
            'requests'           => $req,
            'input_tokens'       => $in,
            'output_tokens'      => $out,
            'thought_tokens'     => $thought,
            'cached_tokens'      => $cached,
            'total_tokens'       => $in + $out + $thought,
            'cost_usd'           => round($cost, 6),
            'saved_by_cache_usd' => round($saved, 6),
            'reset_in_sec'       => $resetInSec
        ];
    }

    private static function formatRateLimitForUi(?array $rl, int $now): ?array {
        if (!is_array($rl) || empty($rl)) return null;
        $capturedAt = (int)($rl['captured_at'] ?? 0);
        // Only surface recent real-time rate-limit headers (last 6 hours)
        if ($capturedAt > 0 && ($now - $capturedAt) > 21600) return null;

        $reqLim = isset($rl['requests_limit']) && $rl['requests_limit'] > 0 ? (int)$rl['requests_limit'] : null;
        $reqRem = isset($rl['requests_remaining']) && $rl['requests_remaining'] !== null ? max(0, (int)$rl['requests_remaining']) : null;
        $tokLim = isset($rl['tokens_limit']) && $rl['tokens_limit'] > 0 ? (int)$rl['tokens_limit'] : null;
        $tokRem = isset($rl['tokens_remaining']) && $rl['tokens_remaining'] !== null ? max(0, (int)$rl['tokens_remaining']) : null;
        $retryAfter = isset($rl['retry_after_sec']) && $rl['retry_after_sec'] > 0 ? (int)$rl['retry_after_sec'] : null;

        $elapsed = max(0, $now - $capturedAt);
        $reqReset = isset($rl['requests_reset_sec']) ? max(0, (int)$rl['requests_reset_sec'] - $elapsed) : null;
        $tokReset = isset($rl['tokens_reset_sec']) ? max(0, (int)$rl['tokens_reset_sec'] - $elapsed) : null;
        $retryRem = $retryAfter !== null ? max(0, $retryAfter - $elapsed) : null;

        $reqPct = ($reqLim !== null && $reqRem !== null) ? max(0, min(100, (int)round(($reqRem / $reqLim) * 100))) : null;
        $tokPct = ($tokLim !== null && $tokRem !== null) ? max(0, min(100, (int)round(($tokRem / $tokLim) * 100))) : null;

        if ($reqPct === null && $tokPct === null && ($retryRem === null || $retryRem <= 0)) {
            return null;
        }
        return [
            'requests_limit'     => $reqLim,
            'requests_remaining' => $reqRem,
            'requests_pct'       => $reqPct,
            'requests_reset_sec' => $reqReset,
            'tokens_limit'       => $tokLim,
            'tokens_remaining'   => $tokRem,
            'tokens_pct'         => $tokPct,
            'tokens_reset_sec'   => $tokReset,
            'retry_after_rem_sec'=> $retryRem,
            'captured_at'        => $capturedAt
        ];
    }

    /**
     * Builds the full Quotas & Models dashboard payload adapted to the user's configured profiles & mode.
     */
    public static function getQuotaSummary(
        string $projectRoot,
        string $scope,
        array $userCfg,
        array $adminPolicy,
        ?int $nowTs = null
    ): array {
        $now = $nowTs ?? time();
        $ledger = self::readLedger($projectRoot, $scope);
        $entries = $ledger['entries'];
        $rawRls = $ledger['rate_limits'];

        $weeklyCostCap = max(0.0, (float)($userCfg['weekly_cost_cap_usd'] ?? 0.0));
        $dailyReqCap = max(0, (int)($userCfg['daily_request_cap'] ?? 0));
        $sessionCostCap = max(0.0, (float)($userCfg['session_cost_cap_usd'] ?? 0.0));
        $rateLimitPerMin = max(1, (int)($adminPolicy['rate_limit_per_minute'] ?? 30));

        // Build list of configured profiles (user profiles + shared provider if enabled)
        $configured = [];
        foreach ((array)($userCfg['profiles'] ?? []) as $p) {
            if (!is_array($p) || empty($p['id'])) continue;
            $configured[(string)$p['id']] = [
                'profile_id'    => (string)$p['id'],
                'label'         => (string)($p['label'] ?? 'LLM'),
                'provider'      => strtolower((string)($p['type'] ?? 'openai_compat')),
                'default_model' => (string)($p['default_model'] ?? ''),
                'models'        => is_array($p['models'] ?? null) ? $p['models'] : [],
                'is_shared'     => false
            ];
        }
        if (!empty($adminPolicy['shared_provider_enabled'])) {
            $sp = is_array($adminPolicy['shared_provider'] ?? null) ? $adminPolicy['shared_provider'] : [];
            $configured['__shared__'] = [
                'profile_id'    => '__shared__',
                'label'         => (string)($sp['label'] ?? 'Instance Default LLM'),
                'provider'      => strtolower((string)($sp['type'] ?? 'openai_compat')),
                'default_model' => (string)($sp['default_model'] ?? ''),
                'models'        => is_array($sp['models'] ?? null) ? $sp['models'] : [],
                'is_shared'     => true
            ];
        }

        // Index entries by profile_id
        $entriesByProfile = [];
        foreach ($entries as $e) {
            $pid = (string)($e['profile_id'] ?? 'default');
            if (!isset($entriesByProfile[$pid])) $entriesByProfile[$pid] = [];
            $entriesByProfile[$pid][] = $e;
        }

        $profilesOut = [];
        foreach ($configured as $pid => $meta) {
            $pEntries = $entriesByProfile[$pid] ?? [];
            $w5h = self::computeWindowStats($pEntries, $now, 5 * 3600);
            $w24h = self::computeWindowStats($pEntries, $now, 86400);
            $w7d = self::computeWindowStats($pEntries, $now, 7 * 86400);
            $w30d = self::computeWindowStats($pEntries, $now, 30 * 86400);

            $isLocal = ($meta['provider'] === 'ollama')
                || (strpos(strtolower((string)$meta['label']), 'ollama') !== false && $w7d['cost_usd'] == 0.0);

            $weeklyRemainingPct = null;
            if ($isLocal) {
                $weeklyRemainingPct = 100;
            } elseif ($weeklyCostCap > 0) {
                $weeklyRemainingPct = max(0, min(100, (int)round((1 - ($w7d['cost_usd'] / $weeklyCostCap)) * 100)));
            } elseif ($dailyReqCap > 0) {
                $wkReqCap = $dailyReqCap * 7;
                $weeklyRemainingPct = max(0, min(100, (int)round((1 - ($w7d['requests'] / $wkReqCap)) * 100)));
            }

            $dailyRemainingPct = null;
            if ($isLocal) {
                $dailyRemainingPct = 100;
            } elseif ($dailyReqCap > 0) {
                $dailyRemainingPct = max(0, min(100, (int)round((1 - ($w24h['requests'] / $dailyReqCap)) * 100)));
            }

            $cacheHitPct = ($w7d['input_tokens'] > 0)
                ? max(0, min(100, (int)round(($w7d['cached_tokens'] / $w7d['input_tokens']) * 100)))
                : 0;

            $profilesOut[] = [
                'profile_id'           => $pid,
                'label'                => $meta['label'],
                'provider'             => $meta['provider'],
                'default_model'        => $meta['default_model'],
                'is_shared'            => $meta['is_shared'],
                'mode'                 => $isLocal ? 'local' : ($meta['is_shared'] ? 'shared' : 'byok'),
                'weekly_remaining_pct' => $weeklyRemainingPct,
                'daily_remaining_pct'  => $dailyRemainingPct,
                'cache_hit_pct_7d'     => $cacheHitPct,
                'windows'              => [
                    '5h'  => $w5h,
                    '24h' => $w24h,
                    '7d'  => $w7d,
                    '30d' => $w30d
                ],
                'rate_limits'          => self::formatRateLimitForUi($rawRls[$pid] ?? null, $now)
            ];
        }

        $global5h = self::computeWindowStats($entries, $now, 5 * 3600);
        $global24h = self::computeWindowStats($entries, $now, 86400);
        $global7d = self::computeWindowStats($entries, $now, 7 * 86400);
        $global30d = self::computeWindowStats($entries, $now, 30 * 86400);

        $globalWeeklyPct = $weeklyCostCap > 0
            ? max(0, min(100, (int)round((1 - ($global7d['cost_usd'] / $weeklyCostCap)) * 100)))
            : ($dailyReqCap > 0 ? max(0, min(100, (int)round((1 - ($global7d['requests'] / ($dailyReqCap * 7))) * 100))) : null);
        $globalDailyPct = $dailyReqCap > 0
            ? max(0, min(100, (int)round((1 - ($global24h['requests'] / $dailyReqCap)) * 100)))
            : null;

        return [
            'success' => true,
            'caps'    => [
                'session_cost_cap_usd'   => $sessionCostCap,
                'weekly_cost_cap_usd'    => $weeklyCostCap,
                'daily_request_cap'      => $dailyReqCap,
                'rate_limit_per_minute'  => $rateLimitPerMin,
                'auto_compact_threshold' => (int)($userCfg['auto_compact_threshold'] ?? 48000),
                'eco_mode'               => (string)($userCfg['eco_mode'] ?? 'standard'),
                'thinking_budget'        => (string)($userCfg['thinking_budget'] ?? 'auto')
            ],
            'global'  => [
                'weekly_remaining_pct' => $globalWeeklyPct,
                'daily_remaining_pct'  => $globalDailyPct,
                'windows'              => [
                    '5h'  => $global5h,
                    '24h' => $global24h,
                    '7d'  => $global7d,
                    '30d' => $global30d
                ]
            ],
            'profiles' => $profilesOut
        ];
    }
}
