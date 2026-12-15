#!/usr/bin/env php
<?php
/**
 * Atelier by GallusTech - Asynchronous Background Job Worker (Phase C)
 *
 * Usage:
 *   php bin/worker.php --once             # Process pending jobs once and exit (cron / CI)
 *   php bin/worker.php --daemon --sleep=3 # Continuous supervisor / Docker worker loop
 *   php bin/worker.php --root=/path       # Optional custom project root
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI only.\n";
    exit(1);
}

$opts = getopt('', ['once', 'daemon', 'sleep::', 'max-jobs::', 'root::']);
$isDaemon = isset($opts['daemon']) && !isset($opts['once']);
$sleepSec = max(1, (int)($opts['sleep'] ?? 3));
$maxJobs = isset($opts['max-jobs']) ? max(1, (int)$opts['max-jobs']) : ($isDaemon ? 0 : 25);

$defaultRoot = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
require_once $defaultRoot . '/system/boot/bootstrap.php';

use Atelier\Kernel\Auth\AuditLogger;
use Atelier\Kernel\Automation\AutomationEngine;
use Atelier\Kernel\Jobs\JobQueueManager;

$projectRoot = !empty($opts['root']) ? rtrim(str_replace('\\', '/', (string)$opts['root']), '/') : $defaultRoot;
$mediaDir = is_dir($projectRoot . '/storage/media') ? ($projectRoot . '/storage/media') : ($real_base_dir ?? $projectRoot);
$mtypes = isset($media_types) && is_array($media_types) ? $media_types : [];

$running = true;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, function () use (&$running) { $running = false; });
    pcntl_signal(SIGINT, function () use (&$running) { $running = false; });
}

$processed = 0;
$lastScheduleTick = 0;
while ($running) {
    // SEC-2026-M14: Pause background worker during Maintenance Mode (prevents split-brain DB/file writes during backup restore or migration)
    if (\Atelier\Kernel\Ops\MaintenanceAndMigrationService::isMaintenanceActive($projectRoot)) {
        if (!$isDaemon) {
            break;
        }
        sleep($sleepSec);
        continue;
    }
    $nowTs = time();
    if ($nowTs - $lastScheduleTick >= 30) {
        $lastScheduleTick = $nowTs;
        try {
            $schedEnqueued = AutomationEngine::enqueueDueScheduledRules($projectRoot, $nowTs);
            if ($schedEnqueued > 0) {
                echo sprintf("[%s] schedule => enqueued %d automation rule(s)\n", gmdate('Y-m-d H:i:s'), $schedEnqueued);
            }
        } catch (\Throwable $e) {
            // SEC-2026-L06: Log exception to STDERR without crashing the worker loop
            fwrite(STDERR, sprintf("[%s] [worker:schedule] ERROR %s: %s\n", gmdate('Y-m-d H:i:s'), get_class($e), $e->getMessage()));
        }
        try {
            $calSvcFile = $projectRoot . '/apps/calendar/backend/CalendarService.php';
            if (is_file($calSvcFile)) {
                require_once $calSvcFile;
                $remSent = \Atelier\Apps\Calendar\Backend\CalendarService::processDueReminders($projectRoot, $nowTs);
                if ($remSent > 0) {
                    echo sprintf("[%s] calendar => sent %d reminder email(s)\n", gmdate('Y-m-d H:i:s'), $remSent);
                }
                $autoRan = \Atelier\Apps\Calendar\Backend\CalendarService::processDueAutomations($projectRoot, $nowTs);
                if ($autoRan > 0) {
                    echo sprintf("[%s] calendar => executed %d event automation(s)\n", gmdate('Y-m-d H:i:s'), $autoRan);
                }
                $subSynced = \Atelier\Apps\Calendar\Backend\CalendarService::syncAllExternalSubscriptions($projectRoot, 3600);
                if ($subSynced > 0) {
                    echo sprintf("[%s] calendar => synced %d external .ics subscription(s)\n", gmdate('Y-m-d H:i:s'), $subSynced);
                }
            }
        } catch (\Throwable $e) {
            // SEC-2026-L06: Log exception to STDERR without crashing the worker loop
            fwrite(STDERR, sprintf("[%s] [worker:calendar] ERROR %s: %s\n", gmdate('Y-m-d H:i:s'), get_class($e), $e->getMessage()));
        }
        try {
            $siemRes = AuditLogger::flushSiemQueue($projectRoot, 25);
            if (($siemRes['sent'] ?? 0) > 0) {
                echo sprintf("[%s] siem => forwarded %d queued audit event(s)\n", gmdate('Y-m-d H:i:s'), (int)$siemRes['sent']);
            }
        } catch (\Throwable $e) {
            // SEC-2026-L06: Log exception to STDERR without crashing the worker loop
            fwrite(STDERR, sprintf("[%s] [worker:siem] ERROR %s: %s\n", gmdate('Y-m-d H:i:s'), get_class($e), $e->getMessage()));
        }
    }

    $job = JobQueueManager::runNextJob($projectRoot, $mediaDir, $mtypes);
    if ($job !== null) {
        $processed++;
        echo sprintf(
            "[%s] job#%d (%s) => %s\n",
            gmdate('Y-m-d H:i:s'),
            $job['id'],
            $job['job_type'],
            $job['status']
        );
        if ($maxJobs > 0 && $processed >= $maxJobs) {
            break;
        }
        continue;
    }

    if (!$isDaemon) {
        break;
    }
    sleep($sleepSec);
}

echo "[worker] exited after processing {$processed} job(s).\n";
exit(0);
