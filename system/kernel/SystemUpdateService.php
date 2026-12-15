<?php
/**
 * Atelier by GallusTech - Universal System Update & Deployment Watch Service (Phase I, Lot 1)
 *
 * SuperAdmin-only update watcher and safe 1-click updater supporting:
 *   - Git deployments: differential changelog via GitHub Compare API (30-min cache),
 *     environment preflight checks, automatic pre-update InstanceBackupService snapshot,
 *     strict `git pull --ff-only origin <branch>`, OPcache/cache purge, and 1-click rollback.
 *   - Docker deployments: build metadata from BUILD_INFO.json, zero docker.sock mounting,
 *     copyable `docker compose pull && docker compose up -d` commands, and optional
 *     authenticated Watchtower/Portainer webhook (URLValidator anti-SSRF + CredentialVault).
 */

namespace Atelier\Kernel;

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Backup\InstanceBackupService;
use Atelier\Kernel\Config\ConfigStore;
use Atelier\Kernel\Media\BinaryLocator;
use Atelier\Kernel\Ops\MaintenanceAndMigrationService;
use Atelier\Kernel\Security\UrlValidator;
use Atelier\Kernel\Storage\CredentialVault;

class SystemUpdateService {

    public const DEFAULT_REPO = 'oktailb/Atelier';
    public const DEFAULT_BRANCH = 'main';
    public const CACHE_TTL_SECONDS = 1800; // 30 minutes
    public const MAX_COMMITS_LOG = 50;

    private static function normalizeRoot(string $projectRoot): string {
        return rtrim(str_replace('\\', '/', $projectRoot), '/');
    }

    public static function getSettingsPath(string $projectRoot): string {
        $storageDir = ConfigStore::getStorageDir($projectRoot);
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }
        return $storageDir . '/update_settings.json';
    }

    public static function getCachePath(string $projectRoot): string {
        $cacheDir = ConfigStore::getStorageDir($projectRoot) . '/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        return $cacheDir . '/update_check.json';
    }

    public static function getLockPath(string $projectRoot): string {
        $cacheDir = ConfigStore::getStorageDir($projectRoot) . '/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        return $cacheDir . '/system_update.lock';
    }

    public static function isValidRepo(string $repo): bool {
        return (bool)preg_match('#^[a-zA-Z0-9_.-]{1,100}/[a-zA-Z0-9_.-]{1,100}$#', $repo);
    }

    public static function isValidBranch(string $branch): bool {
        if ($branch === '' || strlen($branch) > 80) {
            return false;
        }
        if ($branch[0] === '-' || $branch[0] === '/' || substr($branch, -1) === '/') {
            return false;
        }
        if (strpos($branch, '..') !== false || strpos($branch, '//') !== false) {
            return false;
        }
        return (bool)preg_match('#^[a-zA-Z0-9._/-]+$#', $branch);
    }

    public static function isValidSha(string $sha): bool {
        return (bool)preg_match('/^[0-9a-f]{40}$/i', $sha);
    }

    /**
     * Parses a GitHub `owner/repo` slug from an HTTPS or SSH git remote URL.
     */
    public static function parseGitHubRepoFromRemote(string $remoteUrl): ?string {
        $remoteUrl = trim($remoteUrl);
        if ($remoteUrl === '') {
            return null;
        }
        if (preg_match('#github\.com[:/]([a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+?)(?:\.git)?/?$#i', $remoteUrl, $m)) {
            $repo = $m[1];
            return self::isValidRepo($repo) ? $repo : null;
        }
        return null;
    }

    /**
     * Resolves optional ATELIER_ALLOW_SELF_UPDATE env override.
     * Returns true, false, or null (not set — defer to saved SuperAdmin setting).
     */
    public static function getEnvSelfUpdateOverride(): ?bool {
        $raw = getenv('ATELIER_ALLOW_SELF_UPDATE');
        if ($raw === false || $raw === null || trim((string)$raw) === '') {
            return null;
        }
        $val = strtolower(trim((string)$raw));
        if (in_array($val, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($val, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }

    public static function loadSettings(string $projectRoot): array {
        $defaults = [
            'github_repo'              => '',
            'branch'                   => '',
            'allow_self_update'        => false,
            'docker_webhook_url'       => '',
            'docker_webhook_allow_lan' => false,
            'docker_webhook_token_enc' => '',
            'dismissed_sha'            => '',
            'last_update'              => null,
            'ops_notify_email'         => '',
            'ops_notify_on_release'    => true,
            'ops_notify_on_update'     => true,
            'ops_webhook_url'          => '',
            'ops_webhook_secret_enc'   => '',
            'ops_last_notified_sha'    => ''
        ];
        $path = self::getSettingsPath($projectRoot);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? @json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return $defaults;
        }
        return array_merge($defaults, $decoded);
    }

    private static function persistSettings(string $projectRoot, array $settings): bool {
        $path = self::getSettingsPath($projectRoot);
        $json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        @chmod($path, 0600);
        return true;
    }

    public static function getPublicSettings(array $settings, array $env): array {
        $envOverride = self::getEnvSelfUpdateOverride();
        $effectiveSelfUpdate = $envOverride !== null ? $envOverride : !empty($settings['allow_self_update']);
        $resolvedRepo = !empty($settings['github_repo'])
            ? (string)$settings['github_repo']
            : (!empty($env['detected_repo']) ? (string)$env['detected_repo'] : self::DEFAULT_REPO);
        $resolvedBranch = !empty($settings['branch'])
            ? (string)$settings['branch']
            : (!empty($env['detected_branch']) ? (string)$env['detected_branch'] : self::DEFAULT_BRANCH);

        return [
            'github_repo'              => $resolvedRepo,
            'branch'                   => $resolvedBranch,
            'allow_self_update'        => !empty($settings['allow_self_update']),
            'self_update_effective'    => $effectiveSelfUpdate,
            'self_update_env_override' => $envOverride,
            'docker_webhook_url'       => (string)($settings['docker_webhook_url'] ?? ''),
            'docker_webhook_allow_lan' => !empty($settings['docker_webhook_allow_lan']),
            'docker_webhook_token_set' => !empty($settings['docker_webhook_token_enc']),
            'dismissed_sha'            => (string)($settings['dismissed_sha'] ?? ''),
            'ops_notify_email'         => (string)($settings['ops_notify_email'] ?? ''),
            'ops_notify_on_release'    => !empty($settings['ops_notify_on_release']),
            'ops_notify_on_update'     => !empty($settings['ops_notify_on_update']),
            'ops_webhook_url'          => (string)($settings['ops_webhook_url'] ?? ''),
            'ops_webhook_secret_set'   => !empty($settings['ops_webhook_secret_enc'])
        ];
    }

    /**
     * Executes a shell command safely via proc_open (or exec fallback) without shell interpolation of user input.
     *
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    private static function runCommand(string $cmd, string $cwd, ?callable $commandRunner = null): array {
        if ($commandRunner !== null) {
            $res = $commandRunner($cmd, $cwd);
            return [
                'exit_code' => (int)($res['exit_code'] ?? 1),
                'stdout'    => (string)($res['stdout'] ?? ''),
                'stderr'    => (string)($res['stderr'] ?? '')
            ];
        }

        if (function_exists('proc_open')) {
            $spec = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w']
            ];
            $proc = @proc_open($cmd, $spec, $pipes, $cwd);
            if (is_resource($proc)) {
                @fclose($pipes[0]);
                $stdout = (string)@stream_get_contents($pipes[1]);
                $stderr = (string)@stream_get_contents($pipes[2]);
                @fclose($pipes[1]);
                @fclose($pipes[2]);
                $code = proc_close($proc);
                return ['exit_code' => (int)$code, 'stdout' => $stdout, 'stderr' => $stderr];
            }
        }

        if (function_exists('exec')) {
            $lines = [];
            $code = 1;
            @exec($cmd . ' 2>&1', $lines, $code);
            return ['exit_code' => (int)$code, 'stdout' => implode("\n", $lines), 'stderr' => ''];
        }

        return ['exit_code' => 127, 'stdout' => '', 'stderr' => 'Shell execution functions are disabled in PHP.'];
    }

    private static function isShellExecutionAvailable(): bool {
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        $hasProc = function_exists('proc_open') && !in_array('proc_open', $disabled, true);
        $hasExec = function_exists('exec') && !in_array('exec', $disabled, true);
        return $hasProc || $hasExec;
    }

    /**
     * Pure-PHP fallback to read HEAD SHA and branch from `.git/` without invoking git CLI.
     */
    private static function readGitFilesFallback(string $root): array {
        $gitDir = $root . '/.git';
        if (is_file($gitDir)) {
            $ptr = trim((string)@file_get_contents($gitDir));
            if (preg_match('/^gitdir:\s*(.+)$/i', $ptr, $m)) {
                $target = trim($m[1]);
                $gitDir = (strpos($target, '/') === 0 || preg_match('/^[a-zA-Z]:[\/\\\\]/', $target))
                    ? $target
                    : $root . '/' . $target;
            }
        }
        if (!is_dir($gitDir)) {
            return ['sha' => '', 'branch' => '', 'repo' => null];
        }

        $sha = '';
        $branch = '';
        $headRaw = trim((string)@file_get_contents($gitDir . '/HEAD'));
        if (preg_match('/^ref:\s*refs\/heads\/(.+)$/', $headRaw, $m)) {
            $branch = trim($m[1]);
            $refFile = $gitDir . '/refs/heads/' . $branch;
            if (is_file($refFile)) {
                $candidate = trim((string)@file_get_contents($refFile));
                if (self::isValidSha($candidate)) {
                    $sha = strtolower($candidate);
                }
            }
            if ($sha === '' && is_file($gitDir . '/packed-refs')) {
                $refName = 'refs/heads/' . $branch;
                $lines = @file($gitDir . '/packed-refs', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                foreach ($lines as $line) {
                    if ($line[0] === '#' || $line[0] === '^') continue;
                    $parts = preg_split('/\s+/', trim($line));
                    if (count($parts) >= 2 && $parts[1] === $refName && self::isValidSha($parts[0])) {
                        $sha = strtolower($parts[0]);
                        break;
                    }
                }
            }
        } elseif (self::isValidSha($headRaw)) {
            $sha = strtolower($headRaw);
        }

        $repo = null;
        if (is_file($gitDir . '/config')) {
            $cfg = (string)@file_get_contents($gitDir . '/config');
            if (preg_match('/\[remote\s+"origin"\][^\[]*?url\s*=\s*(.+)/is', $cfg, $m)) {
                $repo = self::parseGitHubRepoFromRemote(trim($m[1]));
            }
        }

        return ['sha' => $sha, 'branch' => $branch, 'repo' => $repo];
    }

    /**
     * Reads Docker/CI build metadata from BUILD_INFO.json (root or system/boot/).
     */
    public static function readBuildInfo(string $projectRoot): ?array {
        $root = self::normalizeRoot($projectRoot);
        $candidates = [$root . '/BUILD_INFO.json', $root . '/system/boot/BUILD_INFO.json'];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $raw = @file_get_contents($file);
                $decoded = is_string($raw) ? @json_decode($raw, true) : null;
                if (is_array($decoded)) {
                    return [
                        'sha'      => isset($decoded['sha']) ? trim((string)$decoded['sha']) : '',
                        'ref'      => isset($decoded['ref']) ? trim((string)$decoded['ref']) : '',
                        'built_at' => isset($decoded['built_at']) ? trim((string)$decoded['built_at']) : '',
                        'image'    => isset($decoded['image']) ? trim((string)$decoded['image']) : '',
                        'source'   => basename($file)
                    ];
                }
            }
        }
        return null;
    }

    /**
     * Detects deployment mode (git | docker | archive) and runs preflight diagnostics.
     */
    public static function detectEnvironment(string $projectRoot, ?callable $commandRunner = null): array {
        $root = self::normalizeRoot($projectRoot);
        $settings = self::loadSettings($root);
        $envOverride = self::getEnvSelfUpdateOverride();
        $selfUpdateEffective = $envOverride !== null ? $envOverride : !empty($settings['allow_self_update']);

        $phpUser = 'www-data';
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $pw = @posix_getpwuid(@posix_geteuid());
            if (is_array($pw) && !empty($pw['name'])) {
                $phpUser = (string)$pw['name'];
            }
        } elseif (function_exists('get_current_user')) {
            $u = @get_current_user();
            if (is_string($u) && $u !== '') {
                $phpUser = $u;
            }
        }

        $hasGitMeta = is_dir($root . '/.git') || is_file($root . '/.git');
        $buildInfo = self::readBuildInfo($root);
        $inDocker = is_file('/.dockerenv') || $buildInfo !== null;

        $env = [
            'mode'                  => 'archive',
            'local_sha'             => '',
            'local_short_sha'       => '',
            'detected_branch'       => self::DEFAULT_BRANCH,
            'detected_repo'         => self::DEFAULT_REPO,
            'git_available'         => false,
            'git_binary'            => null,
            'shell_available'       => $commandRunner !== null || self::isShellExecutionAvailable(),
            'repo_writable'         => false,
            'working_tree_clean'    => true,
            'dirty_files'           => [],
            'safe_directory_issue'  => false,
            'php_user'              => $phpUser,
            'project_root'          => $root,
            'build_info'            => $buildInfo,
            'can_self_update'       => false,
            'blockers'              => [],
            'remediation_commands'  => [],
            'docker_commands'       => [
                'docker compose pull && docker compose up -d'
            ]
        ];

        // 1. Git repository mode
        if ($hasGitMeta) {
            $env['mode'] = 'git';
            $gitBin = $commandRunner !== null ? '/usr/bin/git' : BinaryLocator::find('git');
            $env['git_binary'] = $gitBin;
            $env['git_available'] = !empty($gitBin);

            $fallback = self::readGitFilesFallback($root);
            if ($fallback['sha'] !== '') {
                $env['local_sha'] = $fallback['sha'];
            }
            if ($fallback['branch'] !== '' && self::isValidBranch($fallback['branch'])) {
                $env['detected_branch'] = $fallback['branch'];
            }
            if (!empty($fallback['repo'])) {
                $env['detected_repo'] = $fallback['repo'];
            }

            $gitMetaWritable = is_writable($root)
                && is_writable($root . '/.git')
                && (!is_file($root . '/.git/HEAD') || is_writable($root . '/.git/HEAD'));
            $env['repo_writable'] = $gitMetaWritable;

            if ($env['git_available'] && $env['shell_available']) {
                $gitArg = escapeshellarg($gitBin);
                $rootArg = escapeshellarg($root);
                $safeArg = escapeshellarg('safe.directory=' . $root);
                $noHooksArg = escapeshellarg('core.hooksPath=/dev/null');

                // Probe dubious ownership (without -c safe.directory, with core.hooksPath=/dev/null)
                $probe = self::runCommand("{$gitArg} -C {$rootArg} -c {$noHooksArg} rev-parse --is-inside-work-tree", $root, $commandRunner);
                if ($probe['exit_code'] !== 0 && stripos($probe['stderr'] . $probe['stdout'], 'dubious ownership') !== false) {
                    $env['safe_directory_issue'] = true;
                }

                // Read HEAD SHA
                $headCmd = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} rev-parse HEAD", $root, $commandRunner);
                if ($headCmd['exit_code'] === 0) {
                    $sha = strtolower(trim($headCmd['stdout']));
                    if (self::isValidSha($sha)) {
                        $env['local_sha'] = $sha;
                    }
                }

                // Read active branch
                $brCmd = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} rev-parse --abbrev-ref HEAD", $root, $commandRunner);
                if ($brCmd['exit_code'] === 0) {
                    $br = trim($brCmd['stdout']);
                    if ($br !== '' && $br !== 'HEAD' && self::isValidBranch($br)) {
                        $env['detected_branch'] = $br;
                    }
                }

                // Read origin remote
                $remCmd = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} remote get-url origin", $root, $commandRunner);
                if ($remCmd['exit_code'] === 0) {
                    $parsedRepo = self::parseGitHubRepoFromRemote(trim($remCmd['stdout']));
                    if ($parsedRepo !== null) {
                        $env['detected_repo'] = $parsedRepo;
                    }
                }

                // Check tracked working tree modifications (ignore untracked files like storage/ or local notes)
                $stCmd = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} status --porcelain --untracked-files=no", $root, $commandRunner);
                if ($stCmd['exit_code'] === 0) {
                    $dirty = [];
                    foreach (explode("\n", str_replace("\r", '', $stCmd['stdout'])) as $line) {
                        if (trim($line) !== '') {
                            $dirty[] = trim($line);
                        }
                    }
                    $env['working_tree_clean'] = count($dirty) === 0;
                    $env['dirty_files'] = array_slice($dirty, 0, 10);
                }
            }

            if ($env['local_sha'] !== '') {
                $env['local_short_sha'] = substr($env['local_sha'], 0, 7);
            }

            // Compute blockers & copyable remediation commands
            if (!$selfUpdateEffective) {
                $env['blockers'][] = 'self_update_disabled';
            }
            if (!$env['git_available']) {
                $env['blockers'][] = 'git_missing';
            }
            if (!$env['shell_available']) {
                $env['blockers'][] = 'shell_disabled';
            }
            if (!$env['repo_writable']) {
                $env['blockers'][] = 'repo_not_writable';
                $env['remediation_commands'][] = 'sudo chown -R ' . $phpUser . ':' . $phpUser . ' ' . $root;
            }
            if ($env['safe_directory_issue']) {
                $env['remediation_commands'][] = 'sudo git config --system --add safe.directory ' . $root;
            }
            if (!$env['working_tree_clean']) {
                $env['blockers'][] = 'working_tree_dirty';
            }

            $env['can_self_update'] = empty($env['blockers']);
            return $env;
        }

        // 2. Docker container mode
        if ($inDocker) {
            $env['mode'] = 'docker';
            if ($buildInfo !== null) {
                if (self::isValidSha($buildInfo['sha'])) {
                    $env['local_sha'] = strtolower($buildInfo['sha']);
                    $env['local_short_sha'] = substr($env['local_sha'], 0, 7);
                }
                if ($buildInfo['ref'] !== '' && self::isValidBranch($buildInfo['ref'])) {
                    $env['detected_branch'] = $buildInfo['ref'];
                }
            }
            $webhookConfigured = trim((string)($settings['docker_webhook_url'] ?? '')) !== '';
            if (!$webhookConfigured) {
                $env['blockers'][] = 'docker_webhook_not_configured';
            }
            $env['can_self_update'] = $webhookConfigured;
            return $env;
        }

        // 3. Archive / unknown installation
        $env['mode'] = 'archive';
        $env['blockers'][] = 'unsupported_archive_mode';
        $env['can_self_update'] = false;
        return $env;
    }

    /**
     * Checks for remote updates via GitHub Compare/Commits API with 30-minute server-side caching.
     */
    public static function checkForUpdates(
        string $projectRoot,
        bool $force = false,
        ?callable $httpFetcher = null,
        ?callable $commandRunner = null
    ): array {
        $root = self::normalizeRoot($projectRoot);
        $settings = self::loadSettings($root);
        $env = self::detectEnvironment($root, $commandRunner);
        $publicSettings = self::getPublicSettings($settings, $env);

        $repo = $publicSettings['github_repo'];
        $branch = $publicSettings['branch'];
        $localSha = (string)$env['local_sha'];

        $cachePath = self::getCachePath($root);
        $remoteData = null;
        $fromCache = false;

        if (!$force && is_file($cachePath)) {
            $cached = @json_decode((string)@file_get_contents($cachePath), true);
            if (is_array($cached)
                && ($cached['github_repo'] ?? '') === $repo
                && ($cached['branch'] ?? '') === $branch
                && ($cached['local_sha'] ?? '') === $localSha
                && isset($cached['checked_ts'])
                && (time() - (int)$cached['checked_ts']) < self::CACHE_TTL_SECONDS
            ) {
                $remoteData = $cached;
                $fromCache = true;
            }
        }

        if ($remoteData === null) {
            $remoteData = self::fetchRemoteComparison($repo, $branch, $localSha, $httpFetcher);
            if (empty($remoteData['remote_error'])) {
                $cachePayload = $remoteData;
                $cachePayload['github_repo'] = $repo;
                $cachePayload['branch'] = $branch;
                $cachePayload['local_sha'] = $localSha;
                $cachePayload['checked_ts'] = time();
                @file_put_contents($cachePath, json_encode($cachePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                @chmod($cachePath, 0600);
            }
        }

        $remoteSha = (string)($remoteData['remote_sha'] ?? '');
        $dismissedSha = (string)($settings['dismissed_sha'] ?? '');
        $dismissed = ($remoteSha !== '' && $dismissedSha !== '' && hash_equals($dismissedSha, $remoteSha));

        // Phase I (Lot 3): Trigger deduplicated Ops alert when a new remote release SHA is detected
        $updateAvailable = !empty($remoteData['update_available']);
        $lastNotifiedSha = (string)($settings['ops_last_notified_sha'] ?? '');
        if (
            $updateAvailable
            && $remoteSha !== ''
            && ($lastNotifiedSha === '' || !hash_equals($lastNotifiedSha, $remoteSha))
            && !empty($settings['ops_notify_on_release'])
            && (trim((string)($settings['ops_notify_email'] ?? '')) !== '' || trim((string)($settings['ops_webhook_url'] ?? '')) !== '')
        ) {
            MaintenanceAndMigrationService::notifyOps($root, 'release_detected', [
                'repository'     => $repo,
                'branch'         => $branch,
                'local_sha'      => $localSha !== '' ? substr($localSha, 0, 7) : 'unknown',
                'remote_sha'     => substr($remoteSha, 0, 7),
                'commits_behind' => (int)($remoteData['commits_behind'] ?? 0),
                'compare_url'    => (string)($remoteData['compare_url'] ?? '')
            ]);
            $settings['ops_last_notified_sha'] = $remoteSha;
            self::persistSettings($root, $settings);
        }

        $lastUpdate = is_array($settings['last_update'] ?? null) ? $settings['last_update'] : null;
        $canRollback = ($env['mode'] === 'git'
            && $publicSettings['self_update_effective']
            && $env['git_available']
            && $env['shell_available']
            && $env['repo_writable']
            && $env['working_tree_clean']
            && is_array($lastUpdate)
            && !empty($lastUpdate['previous_sha'])
            && self::isValidSha((string)$lastUpdate['previous_sha'])
            && strtolower((string)$lastUpdate['previous_sha']) !== strtolower($localSha));

        return [
            'success'          => true,
            'mode'             => $env['mode'],
            'status'           => (string)($remoteData['status'] ?? 'unknown'),
            'update_available' => !empty($remoteData['update_available']),
            'commits_behind'   => (int)($remoteData['commits_behind'] ?? 0),
            'local_ahead_by'   => (int)($remoteData['local_ahead_by'] ?? 0),
            'local_sha'        => $localSha,
            'local_short_sha'  => $localSha !== '' ? substr($localSha, 0, 7) : '',
            'remote_sha'       => $remoteSha,
            'remote_short_sha' => $remoteSha !== '' ? substr($remoteSha, 0, 7) : '',
            'github_repo'      => $repo,
            'branch'           => $branch,
            'compare_url'      => (string)($remoteData['compare_url'] ?? ''),
            'commits'          => is_array($remoteData['commits'] ?? null) ? $remoteData['commits'] : [],
            'checked_at'       => (string)($remoteData['checked_at'] ?? gmdate('c')),
            'cached'           => $fromCache,
            'dismissed'        => $dismissed,
            'remote_error'     => $remoteData['remote_error'] ?? null,
            'environment'      => $env,
            'settings'         => $publicSettings,
            'last_update'      => $lastUpdate,
            'can_rollback'     => $canRollback
        ];
    }

    private static function fetchGitHubJson(string $url, ?callable $httpFetcher = null): array {
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28'
        ];
        if ($httpFetcher !== null) {
            return $httpFetcher($url, [
                'method'     => 'GET',
                'headers'    => $headers,
                'user_agent' => 'Atelier-GallusTech-Updater/1.0'
            ]);
        }
        return UrlValidator::safeCurlFetch($url, [
            'method'           => 'GET',
            'headers'          => $headers,
            'connect_timeout'  => 5,
            'timeout'          => 12,
            'follow_redirects' => true,
            'max_redirects'    => 3,
            'user_agent'       => 'Atelier-GallusTech-Updater/1.0',
            'max_bytes'        => 2 * 1024 * 1024
        ]);
    }

    private static function formatCommitItem(array $item): array {
        $sha = strtolower((string)($item['sha'] ?? ''));
        $commit = is_array($item['commit'] ?? null) ? $item['commit'] : [];
        $fullMessage = trim((string)($commit['message'] ?? ''));
        $firstLine = strtok($fullMessage, "\r\n");
        $summary = is_string($firstLine) ? trim($firstLine) : '';
        if (strlen($summary) > 180) {
            $summary = substr($summary, 0, 177) . '...';
        }
        $authorName = (string)($commit['author']['name'] ?? ($item['author']['login'] ?? 'unknown'));
        $authorDate = (string)($commit['author']['date'] ?? ($commit['committer']['date'] ?? ''));
        $htmlUrl = (string)($item['html_url'] ?? '');

        return [
            'sha'       => $sha,
            'short_sha' => substr($sha, 0, 7),
            'message'   => $summary,
            'author'    => $authorName,
            'date'      => $authorDate,
            'url'       => $htmlUrl
        ];
    }

    private static function fetchRemoteComparison(
        string $repo,
        string $branch,
        string $localSha,
        ?callable $httpFetcher = null
    ): array {
        $now = gmdate('c');
        $encodedBranch = rawurlencode($branch);

        // If we have a valid local SHA, use GitHub Compare API: local...branch
        if (self::isValidSha($localSha)) {
            $compareUrl = "https://api.github.com/repos/{$repo}/compare/{$localSha}...{$encodedBranch}";
            $resp = self::fetchGitHubJson($compareUrl, $httpFetcher);

            if (!empty($resp['success']) && (int)($resp['status_code'] ?? 0) === 200) {
                $data = @json_decode((string)($resp['body'] ?? ''), true);
                if (is_array($data)) {
                    $ghStatus = (string)($data['status'] ?? '');
                    $aheadBy = max(0, (int)($data['ahead_by'] ?? 0));
                    $behindBy = max(0, (int)($data['behind_by'] ?? 0));

                    $rawCommits = is_array($data['commits'] ?? null) ? $data['commits'] : [];
                    $formatted = [];
                    // GitHub compare returns oldest -> newest; reverse so newest is first
                    foreach (array_reverse($rawCommits) as $c) {
                        if (!is_array($c)) continue;
                        $formatted[] = self::formatCommitItem($c);
                        if (count($formatted) >= self::MAX_COMMITS_LOG) {
                            break;
                        }
                    }

                    $remoteSha = '';
                    if (!empty($formatted[0]['sha'])) {
                        $remoteSha = $formatted[0]['sha'];
                    } elseif (!empty($data['merge_base_commit']['sha']) && $aheadBy === 0 && $behindBy === 0) {
                        $remoteSha = strtolower((string)$data['merge_base_commit']['sha']);
                    } elseif ($aheadBy === 0) {
                        $remoteSha = $localSha;
                    }

                    $status = 'up_to_date';
                    if ($aheadBy > 0 && $behindBy > 0) {
                        $status = 'diverged';
                    } elseif ($aheadBy > 0 || $ghStatus === 'ahead') {
                        $status = 'update_available';
                    } elseif ($behindBy > 0 || $ghStatus === 'behind') {
                        $status = 'local_ahead';
                    }

                    return [
                        'status'           => $status,
                        'update_available' => $aheadBy > 0,
                        'commits_behind'   => $aheadBy,
                        'local_ahead_by'   => $behindBy,
                        'remote_sha'       => $remoteSha,
                        'compare_url'      => (string)($data['html_url'] ?? "https://github.com/{$repo}/compare/{$localSha}...{$encodedBranch}"),
                        'commits'          => $formatted,
                        'checked_at'       => $now,
                        'remote_error'     => null
                    ];
                }
            }

            // If 404 (e.g. local unpushed commit not known on GitHub), fall through to branch HEAD lookup
            $code = (int)($resp['status_code'] ?? 0);
            if ($code !== 404) {
                $errMsg = !empty($resp['error']) ? (string)$resp['error'] : ('HTTP ' . $code);
                return [
                    'status'           => 'error',
                    'update_available' => false,
                    'commits_behind'   => 0,
                    'local_ahead_by'   => 0,
                    'remote_sha'       => '',
                    'compare_url'      => "https://github.com/{$repo}/commits/{$encodedBranch}",
                    'commits'          => [],
                    'checked_at'       => $now,
                    'remote_error'     => $errMsg
                ];
            }
        }

        // Fallback: fetch latest commits on remote branch
        $commitsUrl = "https://api.github.com/repos/{$repo}/commits?sha={$encodedBranch}&per_page=10";
        $resp = self::fetchGitHubJson($commitsUrl, $httpFetcher);
        if (!empty($resp['success']) && (int)($resp['status_code'] ?? 0) === 200) {
            $list = @json_decode((string)($resp['body'] ?? ''), true);
            if (is_array($list)) {
                $formatted = [];
                foreach ($list as $c) {
                    if (!is_array($c)) continue;
                    $formatted[] = self::formatCommitItem($c);
                }
                $remoteSha = $formatted[0]['sha'] ?? '';
                $isDiff = ($localSha !== '' && $remoteSha !== '' && !hash_equals($localSha, $remoteSha));
                return [
                    'status'           => $localSha === '' ? 'unknown' : ($isDiff ? 'diverged' : 'up_to_date'),
                    'update_available' => $isDiff,
                    'commits_behind'   => $isDiff ? count($formatted) : 0,
                    'local_ahead_by'   => 0,
                    'remote_sha'       => $remoteSha,
                    'compare_url'      => "https://github.com/{$repo}/commits/{$encodedBranch}",
                    'commits'          => $formatted,
                    'checked_at'       => $now,
                    'remote_error'     => null
                ];
            }
        }

        return [
            'status'           => 'error',
            'update_available' => false,
            'commits_behind'   => 0,
            'local_ahead_by'   => 0,
            'remote_sha'       => '',
            'compare_url'      => "https://github.com/{$repo}/commits/{$encodedBranch}",
            'commits'          => [],
            'checked_at'       => $now,
            'remote_error'     => !empty($resp['error']) ? (string)$resp['error'] : ('HTTP ' . (int)($resp['status_code'] ?? 0))
        ];
    }

    /**
     * Updates SuperAdmin update configuration (GitHub repo, branch, opt-in self-update, Docker webhook).
     */
    public static function saveSettings(string $projectRoot, array $input): array {
        $root = self::normalizeRoot($projectRoot);
        $current = self::loadSettings($root);

        $repo = isset($input['github_repo']) ? trim((string)$input['github_repo']) : (string)$current['github_repo'];
        if ($repo !== '' && !self::isValidRepo($repo)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid GitHub repository format (expected owner/repo).'];
        }

        $branch = isset($input['branch']) ? trim((string)$input['branch']) : (string)$current['branch'];
        if ($branch !== '' && !self::isValidBranch($branch)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid Git branch name.'];
        }

        $allowSelfUpdate = array_key_exists('allow_self_update', $input)
            ? !empty($input['allow_self_update'])
            : !empty($current['allow_self_update']);

        $allowLan = array_key_exists('docker_webhook_allow_lan', $input)
            ? !empty($input['docker_webhook_allow_lan'])
            : !empty($current['docker_webhook_allow_lan']);

        $curWebhookUrl = trim((string)($current['docker_webhook_url'] ?? ''));
        $webhookUrl = array_key_exists('docker_webhook_url', $input)
            ? trim((string)$input['docker_webhook_url'])
            : $curWebhookUrl;

        if ($webhookUrl !== '') {
            $validated = $allowLan
                ? UrlValidator::resolveAndValidateLanUrl($webhookUrl)
                : UrlValidator::resolveAndValidateUrl($webhookUrl);
            if ($validated === null) {
                return [
                    'success' => false,
                    'status'  => 400,
                    'error'   => 'Webhook URL rejected by anti-SSRF policy.'
                ];
            }
        }

        // SEC-2026-H15: Purge persisted Docker webhook token whenever webhook origin changes without a new token
        $webhookOriginChanged = array_key_exists('docker_webhook_url', $input)
            && (\Atelier\Kernel\Security\HardeningService::extractUrlOrigin($webhookUrl)
                !== \Atelier\Kernel\Security\HardeningService::extractUrlOrigin($curWebhookUrl));
        $tokenEnc = (string)($current['docker_webhook_token_enc'] ?? '');
        if (!empty($input['clear_docker_webhook_token'])) {
            $tokenEnc = '';
        } elseif (isset($input['docker_webhook_token']) && is_string($input['docker_webhook_token']) && trim($input['docker_webhook_token']) !== '') {
            $tokenEnc = CredentialVault::encryptJson($root, ['token' => trim($input['docker_webhook_token'])]);
        } elseif ($webhookOriginChanged || $webhookUrl === '') {
            $tokenEnc = '';
        }

        // Phase I (Lot 3): Ops notification settings (Email + anti-SSRF HMAC-SHA256 Webhook)
        $opsEmail = array_key_exists('ops_notify_email', $input)
            ? trim((string)$input['ops_notify_email'])
            : (string)($current['ops_notify_email'] ?? '');
        if ($opsEmail !== '' && !filter_var($opsEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid Ops notification email address.'];
        }

        $opsOnRelease = array_key_exists('ops_notify_on_release', $input)
            ? !empty($input['ops_notify_on_release'])
            : !empty($current['ops_notify_on_release']);

        $opsOnUpdate = array_key_exists('ops_notify_on_update', $input)
            ? !empty($input['ops_notify_on_update'])
            : !empty($current['ops_notify_on_update']);

        $curOpsWebhookUrl = trim((string)($current['ops_webhook_url'] ?? ''));
        $opsWebhookUrl = array_key_exists('ops_webhook_url', $input)
            ? trim((string)$input['ops_webhook_url'])
            : $curOpsWebhookUrl;
        if ($opsWebhookUrl !== '') {
            $opsValidated = UrlValidator::resolveAndValidateUrl($opsWebhookUrl);
            if ($opsValidated === null) {
                return [
                    'success' => false,
                    'status'  => 400,
                    'error'   => 'Ops webhook URL rejected by anti-SSRF policy (public HTTP/HTTPS required).'
                ];
            }
        }

        // SEC-2026-H15: Purge persisted Ops webhook HMAC secret whenever Ops webhook origin changes without a new secret
        $opsOriginChanged = array_key_exists('ops_webhook_url', $input)
            && (\Atelier\Kernel\Security\HardeningService::extractUrlOrigin($opsWebhookUrl)
                !== \Atelier\Kernel\Security\HardeningService::extractUrlOrigin($curOpsWebhookUrl));
        $opsSecretEnc = (string)($current['ops_webhook_secret_enc'] ?? '');
        if (!empty($input['clear_ops_webhook_secret'])) {
            $opsSecretEnc = '';
        } elseif (isset($input['ops_webhook_secret']) && is_string($input['ops_webhook_secret']) && trim($input['ops_webhook_secret']) !== '') {
            $opsSecretEnc = CredentialVault::encryptJson($root, ['secret' => trim($input['ops_webhook_secret'])]);
        } elseif ($opsOriginChanged || $opsWebhookUrl === '') {
            $opsSecretEnc = '';
        }

        $updated = array_merge($current, [
            'github_repo'              => $repo,
            'branch'                   => $branch,
            'allow_self_update'        => $allowSelfUpdate,
            'docker_webhook_url'       => $webhookUrl,
            'docker_webhook_allow_lan' => $allowLan,
            'docker_webhook_token_enc' => $tokenEnc,
            'ops_notify_email'         => $opsEmail,
            'ops_notify_on_release'    => $opsOnRelease,
            'ops_notify_on_update'     => $opsOnUpdate,
            'ops_webhook_url'          => $opsWebhookUrl,
            'ops_webhook_secret_enc'   => $opsSecretEnc
        ]);

        if (!self::persistSettings($root, $updated)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to persist update settings.'];
        }

        // Invalidate cache so next check reflects updated repo/branch
        @unlink(self::getCachePath($root));

        AuditLogger::log($root, 'system_update_settings_save', $repo !== '' ? $repo : self::DEFAULT_REPO, 'ok', [
            'branch'            => $branch !== '' ? $branch : self::DEFAULT_BRANCH,
            'allow_self_update' => $allowSelfUpdate,
            'webhook_set'       => $webhookUrl !== ''
        ]);

        $env = self::detectEnvironment($root);
        return [
            'success'  => true,
            'status'   => 200,
            'settings' => self::getPublicSettings($updated, $env)
        ];
    }

    /**
     * Dismisses the boot notification banner for a specific remote commit SHA.
     */
    public static function dismissUpdate(string $projectRoot, string $sha): array {
        $root = self::normalizeRoot($projectRoot);
        $sha = strtolower(trim($sha));
        if (!self::isValidSha($sha)) {
            return ['success' => false, 'status' => 400, 'error' => 'Invalid commit SHA.'];
        }
        $settings = self::loadSettings($root);
        $settings['dismissed_sha'] = $sha;
        if (!self::persistSettings($root, $settings)) {
            return ['success' => false, 'status' => 500, 'error' => 'Unable to save dismissal state.'];
        }
        return ['success' => true, 'status' => 200, 'dismissed_sha' => $sha];
    }

    /**
     * Purges update check cache and OPcache after a code change.
     */
    private static function purgeCachesAfterUpdate(string $root): void {
        @unlink(self::getCachePath($root));
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        clearstatcache(true);
    }

    /**
     * Sends an authenticated POST webhook request (Watchtower / Portainer) with anti-SSRF protection.
     */
    private static function triggerDockerWebhook(
        string $url,
        bool $allowLan,
        string $bearerToken,
        ?callable $httpFetcher = null
    ): array {
        $headers = ['Accept: application/json'];
        if ($bearerToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearerToken;
        }

        if ($httpFetcher !== null) {
            return $httpFetcher($url, [
                'method'     => 'POST',
                'headers'    => $headers,
                'user_agent' => 'Atelier-GallusTech-Updater/1.0'
            ]);
        }

        if (!$allowLan) {
            return UrlValidator::safeCurlFetch($url, [
                'method'           => 'POST',
                'headers'          => $headers,
                'post_data'        => '{}',
                'connect_timeout'  => 5,
                'timeout'          => 20,
                'follow_redirects' => false,
                'user_agent'       => 'Atelier-GallusTech-Updater/1.0',
                'max_bytes'        => 256 * 1024
            ]);
        }

        // LAN mode: validate against cloud metadata IPs and pin resolved IP
        $validated = UrlValidator::resolveAndValidateLanUrl($url);
        if ($validated === null) {
            return ['success' => false, 'ssrf_blocked' => true, 'status_code' => 403, 'body' => '', 'error' => 'Webhook URL blocked by anti-SSRF policy.'];
        }
        if (!function_exists('curl_init')) {
            return ['success' => false, 'status_code' => 502, 'body' => '', 'error' => 'PHP cURL extension unavailable.'];
        }

        $ch = curl_init();
        $maxBytes = 256 * 1024;
        $body = '';
        $overflow = false;
        $opts = [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => '{}',
            CURLOPT_HTTPHEADER     => array_merge($headers, ['Content-Type: application/json']),
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'Atelier-GallusTech-Updater/1.0',
            CURLOPT_WRITEFUNCTION  => function ($chRef, $chunk) use (&$body, &$overflow, $maxBytes) {
                $len = strlen($chunk);
                if (strlen($body) + $len > $maxBytes) {
                    $overflow = true;
                    return 0;
                }
                $body .= $chunk;
                return $len;
            }
        ];
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if (!empty($validated['ips'][0]) && !filter_var($validated['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            $pinnedIp = $validated['ips'][0];
            $ipFormatted = (strpos($pinnedIp, ':') !== false) ? "[{$pinnedIp}]" : $pinnedIp;
            $opts[CURLOPT_RESOLVE] = ["{$validated['host']}:{$validated['port']}:{$ipFormatted}"];
        }
        curl_setopt_array($ch, $opts);
        $ok = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($overflow) {
            return ['success' => false, 'status_code' => 502, 'body' => '', 'error' => 'Webhook response exceeded maximum allowed size.'];
        }
        if ($ok === false) {
            return ['success' => false, 'status_code' => 502, 'body' => '', 'error' => $err ?: 'Webhook request failed.'];
        }
        return [
            'success'     => ($code >= 200 && $code < 300),
            'status_code' => $code,
            'body'        => substr($body, 0, 2048),
            'error'       => ($code >= 200 && $code < 300) ? '' : ('HTTP ' . $code)
        ];
    }

    /**
     * Executes a safe 1-click update (pre-flight backup + Git --ff-only pull OR Docker webhook trigger).
     */
    public static function applyUpdate(
        string $projectRoot,
        ?callable $commandRunner = null,
        ?callable $httpFetcher = null
    ): array {
        $root = self::normalizeRoot($projectRoot);
        $lockFp = @fopen(self::getLockPath($root), 'c+');
        if (!$lockFp || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
            if ($lockFp) @fclose($lockFp);
            return ['success' => false, 'status' => 409, 'error' => 'Another system update is already in progress.'];
        }

        $maintWasActive = !empty(MaintenanceAndMigrationService::getMaintenanceStatus($root)['active']);
        $maintActivatedHere = false;

        try {
            $settings = self::loadSettings($root);
            $env = self::detectEnvironment($root, $commandRunner);
            $publicSettings = self::getPublicSettings($settings, $env);

            if ($env['mode'] === 'archive') {
                return [
                    'success' => false,
                    'status'  => 400,
                    'error'   => 'Automatic updates require a Git repository or a Docker deployment with an update webhook.'
                ];
            }

            // Git mode pre-checks BEFORE taking backup
            if ($env['mode'] === 'git') {
                if (!$publicSettings['self_update_effective']) {
                    return [
                        'success' => false,
                        'status'  => 403,
                        'error'   => 'Self-update is disabled. Enable it in Update settings or set ATELIER_ALLOW_SELF_UPDATE=1.'
                    ];
                }
                if (!$env['git_available'] || !$env['shell_available']) {
                    return ['success' => false, 'status' => 500, 'error' => 'Git binary or PHP shell execution is unavailable.'];
                }
                if (!$env['repo_writable']) {
                    return ['success' => false, 'status' => 403, 'error' => 'Repository directory is not writable by PHP.'];
                }
                if (!$env['working_tree_clean']) {
                    return ['success' => false, 'status' => 409, 'error' => 'Working tree has uncommitted tracked changes. Commit or stash them before updating.'];
                }
                $branch = (string)$publicSettings['branch'];
                if (!self::isValidBranch($branch)) {
                    return ['success' => false, 'status' => 400, 'error' => 'Invalid target Git branch.'];
                }
            }

            // Docker webhook pre-checks BEFORE taking backup
            if ($env['mode'] === 'docker') {
                $webhookUrl = trim((string)($settings['docker_webhook_url'] ?? ''));
                if ($webhookUrl === '') {
                    return ['success' => false, 'status' => 400, 'error' => 'No Docker update webhook URL is configured.'];
                }
                $allowLan = !empty($settings['docker_webhook_allow_lan']);
                $validated = $allowLan
                    ? UrlValidator::resolveAndValidateLanUrl($webhookUrl)
                    : UrlValidator::resolveAndValidateUrl($webhookUrl);
                if ($validated === null) {
                    return ['success' => false, 'status' => 403, 'error' => 'Docker webhook URL rejected by anti-SSRF policy.'];
                }
            }

            // Phase I (Lot 3): Activate temporary Maintenance Mode (write lock) during backup + update + migration
            if (!$maintWasActive) {
                MaintenanceAndMigrationService::enableMaintenance(
                    $root,
                    'system_update',
                    'System update in progress — writes are temporarily locked.',
                    600,
                    'system_updater'
                );
                $maintActivatedHere = true;
            }

            // Mandatory automatic pre-update instance backup snapshot (DB + config, excluding heavy media)
            $backup = InstanceBackupService::createBackup($root, false, 'pre-update');
            if (empty($backup['success'])) {
                MaintenanceAndMigrationService::notifyOps($root, 'update_failed', [
                    'step'  => 'pre_update_backup',
                    'error' => (string)($backup['error'] ?? 'unknown error')
                ]);
                return [
                    'success' => false,
                    'status'  => 500,
                    'error'   => 'Pre-update backup failed: ' . (string)($backup['error'] ?? 'unknown error')
                ];
            }
            $backupFilename = (string)($backup['backup']['filename'] ?? '');

            // Execute Git fast-forward update
            if ($env['mode'] === 'git') {
                $gitArg = escapeshellarg((string)$env['git_binary']);
                $rootArg = escapeshellarg($root);
                $safeArg = escapeshellarg('safe.directory=' . $root);
                $noHooksArg = escapeshellarg('core.hooksPath=/dev/null');
                $branch = (string)$publicSettings['branch'];
                $branchArg = escapeshellarg($branch);
                $previousSha = (string)$env['local_sha'];

                $fetchRes = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} fetch --quiet origin {$branchArg}", $root, $commandRunner);
                if ($fetchRes['exit_code'] !== 0) {
                    $err = trim($fetchRes['stderr'] !== '' ? $fetchRes['stderr'] : $fetchRes['stdout']);
                    AuditLogger::log($root, 'system_update_apply', $branch, 'error', ['step' => 'fetch', 'error' => substr($err, 0, 300)]);
                    MaintenanceAndMigrationService::notifyOps($root, 'update_failed', ['mode' => 'git', 'step' => 'fetch', 'error' => substr($err, 0, 240)]);
                    return ['success' => false, 'status' => 502, 'error' => 'git fetch failed: ' . substr($err, 0, 400), 'backup_filename' => $backupFilename];
                }

                $pullRes = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} pull --ff-only origin {$branchArg}", $root, $commandRunner);
                if ($pullRes['exit_code'] !== 0) {
                    $err = trim($pullRes['stderr'] !== '' ? $pullRes['stderr'] : $pullRes['stdout']);
                    AuditLogger::log($root, 'system_update_apply', $branch, 'error', ['step' => 'pull', 'error' => substr($err, 0, 300)]);
                    MaintenanceAndMigrationService::notifyOps($root, 'update_failed', ['mode' => 'git', 'step' => 'pull', 'error' => substr($err, 0, 240)]);
                    return ['success' => false, 'status' => 409, 'error' => 'git pull --ff-only failed: ' . substr($err, 0, 400), 'backup_filename' => $backupFilename];
                }

                $headRes = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} rev-parse HEAD", $root, $commandRunner);
                $newSha = ($headRes['exit_code'] === 0 && self::isValidSha(trim($headRes['stdout'])))
                    ? strtolower(trim($headRes['stdout']))
                    : $previousSha;

                // Phase I (Lot 3): Automatically execute idempotent storage schema migrations post-pull
                $migrationRes = MaintenanceAndMigrationService::runMigrations($root, false);

                $settings['last_update'] = [
                    'mode'            => 'git',
                    'branch'          => $branch,
                    'previous_sha'    => $previousSha,
                    'target_sha'      => $newSha,
                    'backup_filename' => $backupFilename,
                    'updated_at'      => gmdate('c')
                ];
                $settings['dismissed_sha'] = '';
                self::persistSettings($root, $settings);
                self::purgeCachesAfterUpdate($root);

                AuditLogger::log($root, 'system_update_apply', $branch, 'ok', [
                    'previous_sha' => $previousSha,
                    'new_sha'      => $newSha,
                    'backup'       => $backupFilename,
                    'migration_ok' => !empty($migrationRes['success'])
                ]);

                MaintenanceAndMigrationService::notifyOps($root, 'update_completed', [
                    'mode'            => 'git',
                    'branch'          => $branch,
                    'previous_sha'    => $previousSha !== '' ? substr($previousSha, 0, 7) : '',
                    'new_sha'         => $newSha !== '' ? substr($newSha, 0, 7) : '',
                    'backup_filename' => $backupFilename,
                    'migration_ok'    => !empty($migrationRes['success'])
                ]);

                return [
                    'success'            => true,
                    'status'             => 200,
                    'mode'               => 'git',
                    'previous_sha'       => $previousSha,
                    'new_sha'            => $newSha,
                    'changed'            => ($previousSha !== '' && $newSha !== '' && !hash_equals($previousSha, $newSha)),
                    'backup_filename'    => $backupFilename,
                    'migration'          => $migrationRes,
                    'output'             => substr(trim($pullRes['stdout']), 0, 1000),
                    'reload_recommended' => true
                ];
            }

            // Execute Docker Webhook trigger
            $webhookUrl = trim((string)$settings['docker_webhook_url']);
            $allowLan = !empty($settings['docker_webhook_allow_lan']);
            $token = '';
            if (!empty($settings['docker_webhook_token_enc'])) {
                $dec = CredentialVault::decryptJson($root, (string)$settings['docker_webhook_token_enc']);
                $token = (string)($dec['token'] ?? '');
            }

            $resp = self::triggerDockerWebhook($webhookUrl, $allowLan, $token, $httpFetcher);
            if (empty($resp['success'])) {
                AuditLogger::log($root, 'system_update_webhook', $webhookUrl, 'error', ['status' => (int)($resp['status_code'] ?? 0)]);
                MaintenanceAndMigrationService::notifyOps($root, 'update_failed', [
                    'mode'        => 'docker_webhook',
                    'http_status' => (int)($resp['status_code'] ?? 0),
                    'error'       => (string)($resp['error'] ?? 'HTTP error')
                ]);
                return [
                    'success'         => false,
                    'status'          => !empty($resp['ssrf_blocked']) ? 403 : 502,
                    'error'           => 'Docker update webhook failed: ' . (string)($resp['error'] ?? 'HTTP error'),
                    'backup_filename' => $backupFilename
                ];
            }

            $settings['last_update'] = [
                'mode'            => 'docker_webhook',
                'previous_sha'    => (string)$env['local_sha'],
                'target_sha'      => '',
                'backup_filename' => $backupFilename,
                'updated_at'      => gmdate('c')
            ];
            $settings['dismissed_sha'] = '';
            self::persistSettings($root, $settings);
            self::purgeCachesAfterUpdate($root);

            AuditLogger::log($root, 'system_update_webhook', $webhookUrl, 'ok', [
                'http_status' => (int)($resp['status_code'] ?? 200),
                'backup'      => $backupFilename
            ]);

            MaintenanceAndMigrationService::notifyOps($root, 'update_completed', [
                'mode'            => 'docker_webhook',
                'http_status'     => (int)($resp['status_code'] ?? 200),
                'backup_filename' => $backupFilename
            ]);

            return [
                'success'            => true,
                'status'             => 200,
                'mode'               => 'docker_webhook',
                'http_status'        => (int)($resp['status_code'] ?? 200),
                'backup_filename'    => $backupFilename,
                'poll_healthcheck'   => true,
                'reload_recommended' => true
            ];
        } finally {
            if ($maintActivatedHere) {
                MaintenanceAndMigrationService::disableMaintenance($root, 'system_updater');
            }
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    /**
     * Rolls back the Git repository to the last recorded pre-update commit SHA.
     */
    public static function rollbackUpdate(string $projectRoot, ?callable $commandRunner = null): array {
        $root = self::normalizeRoot($projectRoot);
        $lockFp = @fopen(self::getLockPath($root), 'c+');
        if (!$lockFp || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
            if ($lockFp) @fclose($lockFp);
            return ['success' => false, 'status' => 409, 'error' => 'Another system update is already in progress.'];
        }

        $maintWasActive = !empty(MaintenanceAndMigrationService::getMaintenanceStatus($root)['active']);
        $maintActivatedHere = false;

        try {
            $settings = self::loadSettings($root);
            $env = self::detectEnvironment($root, $commandRunner);
            $publicSettings = self::getPublicSettings($settings, $env);

            if ($env['mode'] !== 'git') {
                return ['success' => false, 'status' => 400, 'error' => 'Rollback is only supported in Git deployment mode.'];
            }
            if (!$publicSettings['self_update_effective']) {
                return ['success' => false, 'status' => 403, 'error' => 'Self-update is disabled.'];
            }
            if (!$env['git_available'] || !$env['shell_available'] || !$env['repo_writable']) {
                return ['success' => false, 'status' => 500, 'error' => 'Git environment is not ready for rollback.'];
            }
            if (!$env['working_tree_clean']) {
                return ['success' => false, 'status' => 409, 'error' => 'Working tree has uncommitted tracked changes.'];
            }

            $last = is_array($settings['last_update'] ?? null) ? $settings['last_update'] : null;
            $targetSha = strtolower(trim((string)($last['previous_sha'] ?? '')));
            if (!self::isValidSha($targetSha)) {
                return ['success' => false, 'status' => 400, 'error' => 'No valid previous commit SHA recorded for rollback.'];
            }

            $gitArg = escapeshellarg((string)$env['git_binary']);
            $rootArg = escapeshellarg($root);
            $safeArg = escapeshellarg('safe.directory=' . $root);
            $noHooksArg = escapeshellarg('core.hooksPath=/dev/null');
            $shaArg = escapeshellarg($targetSha);

            // Verify target SHA is an actual local commit object
            $verify = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} cat-file -t {$shaArg}", $root, $commandRunner);
            if ($verify['exit_code'] !== 0 || trim($verify['stdout']) !== 'commit') {
                return ['success' => false, 'status' => 400, 'error' => 'Recorded rollback commit does not exist in local Git history.'];
            }

            if (!$maintWasActive) {
                MaintenanceAndMigrationService::enableMaintenance(
                    $root,
                    'system_rollback',
                    'System rollback in progress — writes are temporarily locked.',
                    300,
                    'system_updater'
                );
                $maintActivatedHere = true;
            }

            $resetRes = self::runCommand("{$gitArg} -C {$rootArg} -c {$safeArg} -c {$noHooksArg} reset --hard {$shaArg}", $root, $commandRunner);
            if ($resetRes['exit_code'] !== 0) {
                $err = trim($resetRes['stderr'] !== '' ? $resetRes['stderr'] : $resetRes['stdout']);
                AuditLogger::log($root, 'system_update_rollback', $targetSha, 'error', ['error' => substr($err, 0, 300)]);
                return ['success' => false, 'status' => 500, 'error' => 'git reset --hard failed: ' . substr($err, 0, 400)];
            }

            // SEC-2026-M14: Also restore pre-update database/config snapshot when available to prevent schema mismatch
            $dbRestored = false;
            $dbRestoreBackup = trim((string)($last['backup_filename'] ?? ''));
            if ($dbRestoreBackup !== '' && InstanceBackupService::resolveBackupFile($root, $dbRestoreBackup) !== null) {
                $dbRes = InstanceBackupService::restoreBackup($root, $dbRestoreBackup, false);
                $dbRestored = !empty($dbRes['success']);
            }

            $previousHead = (string)$env['local_sha'];
            $settings['last_update'] = array_merge($last, [
                'rolled_back_from' => $previousHead,
                'rolled_back_at'   => gmdate('c'),
                'previous_sha'     => '', // prevent accidental double-rollback loop
                'db_restored'      => $dbRestored
            ]);
            self::persistSettings($root, $settings);
            self::purgeCachesAfterUpdate($root);

            AuditLogger::log($root, 'system_update_rollback', $targetSha, 'ok', [
                'from_sha'    => $previousHead,
                'to_sha'      => $targetSha,
                'db_restored' => $dbRestored
            ]);

            MaintenanceAndMigrationService::notifyOps($root, 'rollback_completed', [
                'from_sha'     => $previousHead !== '' ? substr($previousHead, 0, 7) : '',
                'restored_sha' => substr($targetSha, 0, 7),
                'db_restored'  => $dbRestored
            ]);

            return [
                'success'            => true,
                'status'             => 200,
                'restored_sha'       => $targetSha,
                'from_sha'           => $previousHead,
                'db_restored'        => $dbRestored,
                'reload_recommended' => true
            ];
        } finally {
            if ($maintActivatedHere) {
                MaintenanceAndMigrationService::disableMaintenance($root, 'system_updater');
            }
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }
}
