<?php

declare(strict_types=1);

use Api\System\Library\Support\AppLog;
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }
$argv ??= $_SERVER['argv'] ?? [];
$argc ??= count($argv);

use Api\System\Library\Config;
use Api\System\Library\Container;
use Api\System\Library\Database\ConnectionManager;
use Api\System\Library\Module\ModuleAutoloader;
use Api\System\Library\Module\ModuleCronScheduler;
use Api\System\Library\Module\ModuleJobDispatcher;
use Api\System\Library\Module\PluginManager;

require_once __DIR__ . '/../system/library/support/Autoloader.php';

$basePath = dirname(__DIR__);
$projectRoot = dirname($basePath);
$autoloader = new Api\System\Library\Support\Autoloader($basePath);
$autoloader->register();

// Hold SH for this whole pass, including child workers. An EX deployment must
// wait for active work to finish; new passes skip without connecting to MySQL.
$backgroundWriteGuard = \Api\System\Library\Support\BackgroundWriteGuard::enterOrExit($projectRoot, $argv);

// Module cron handlers live in Module\Vendor\Name\... and are resolved by the
// module autoloader that the web application registers in app.php. This CLI
// worker runs standalone, so without the same registration every module task
// failed with "Handler class not found" — and on shared hosting the scheduler
// is always invoked from cron, never through the web application. Dashed module
// directories (crm.confluence-migration) additionally need registerModule(),
// because the fallback path only matches undashed names.
$moduleAutoloader = new ModuleAutoloader($projectRoot);
$moduleAutoloader->register();

if (class_exists(Api\System\Library\Support\EnvLoader::class)) {
    Api\System\Library\Support\EnvLoader::loadFiles([
        $projectRoot . '/.env',
        $basePath . '/.env',
        $projectRoot . '/.env.local',
        $basePath . '/.env.local',
    ]);
}

$config = new Config();
$config->load($basePath . '/config/database.php', 'database');
        AppLog::bootFromConfig($config, $basePath . '/config/logging.php');
$connectionManager = new ConnectionManager($config);
$pdo = $connectionManager->connect();

$dbConfig = $config->get('database.connections.' . ($config->get('database.default') ?: 'sqlite'));
$driver = (string)($dbConfig['driver'] ?? 'sqlite');

// Module cron handlers resolve services from `global $container` (the same
// contract the web application uses). Without booting the application here the
// global stayed unset and module tasks completed with an empty result instead
// of doing their work.
try {
    $app = new \Api\System\Library\App($basePath);
    $container = $app->boot();

    // Re-register active module declarations so a task disabled by an older
    // build (missing handler class) is re-enabled even when the boot-schema
    // cache still considers the module sync fresh.
    if ($container->has('module.service_provider_registry') && $container->has('module.cron_scheduler')) {
        $registry = $container->get('module.service_provider_registry');
        $taskScheduler = $container->get('module.cron_scheduler');
        if ($registry instanceof \Api\System\Library\Module\ServiceProviderRegistry
            && $taskScheduler instanceof \Api\System\Library\Module\ModuleCronScheduler) {
            foreach ($registry->getScheduledTasksByModule() as $moduleName => $moduleTasks) {
                foreach ($moduleTasks as $moduleTask) {
                    $taskScheduler->registerTask((string)$moduleName, $moduleTask);
                }
            }
        }
    }
} catch (\Throwable $e) {
    AppLog::error('[scheduler] Application container boot failed: ' . $e->getMessage());
}

// Register the class paths of every discovered module so handler classes with
// dashed directories resolve from cron (the fallback path only matches undashed
// names). Whether a task may actually run is decided per task below: a task
// belonging to a deactivated module is skipped instead of failing every tick
// with "Handler class not found".
try {
    $pluginManager = new PluginManager($projectRoot);
    $pluginManager->discover();

    foreach ($pluginManager->getDiscovered() as $manifest) {
        $moduleAutoloader->registerModule($manifest->name, $manifest->vendor);
    }
} catch (\Throwable $e) {
    // A broken module or config must never stop cron from running core tasks.
    error_log('[scheduler] module autoloader registration failed: ' . $e->getMessage());
}

$scheduler = new ModuleCronScheduler($pdo);
$scheduler->ensureTables($driver);

$command = $argv[1] ?? 'run';
$args = array_slice($argv, 2);

function out(string $line): void { fwrite(STDOUT, $line . PHP_EOL); }
function err(string $line): void { fwrite(STDERR, $line . PHP_EOL); }

$runUpdaterRetention = function(string $projectRoot): void {
    try {
        $storageUpdates = $projectRoot . '/storage_api/updates';
        if (is_dir($storageUpdates)) {
            \Api\System\Library\Update\UpdaterBridge::registerUpdaterAutoloader($projectRoot);
            $updateConfig = is_file($projectRoot . '/api/config/update.php') ? require $projectRoot . '/api/config/update.php' : [];
            $retConfig = is_array($updateConfig['retention'] ?? null) ? $updateConfig['retention'] : [];
            $retention = new \Updater\State\JobRetention(
                $storageUpdates,
                max(1, (int)($retConfig['keep_jobs'] ?? 3)),
                max(0, (int)($retConfig['max_age_days'] ?? 30)) * 86400,
                max(0, (int)($retConfig['rollback_grace_days'] ?? 14)) * 86400,
                max(3600, (int)($retConfig['stale_job_ttl_hours'] ?? 24) * 3600)
            );
            $local = (new \Updater\State\LocalState($storageUpdates))->read();
            $installedJob = (string)($local['last_job_id'] ?? '');
            $pruned = $retention->prune($installedJob !== '' ? $installedJob : null);
            if ($pruned !== []) {
                out('Updater retention: pruned ' . count($pruned) . ' old jobs/artefacts');
            }
        }
    } catch (\Throwable $e) {
        // Non-blocking: updater cleanup must not break cron
    }
};

switch ($command) {
    case 'run':
        $result = $scheduler->run();
        out("Scheduler run complete: {$result['executed']} executed, {$result['failed']} failed");

        try {
            $moduleJobs = new ModuleJobDispatcher($pdo);
            $moduleJobs->ensureTable($driver);
            $jobsResult = $moduleJobs->runBatch(5, 8.0);
            out("Module jobs: {$jobsResult['completed']} completed, {$jobsResult['retrying']} retrying, {$jobsResult['failed']} failed, {$jobsResult['paused']} paused");
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] Module jobs failed: ' . $e->getMessage());
        }

        // Process pending/retryable idea analysis queue steps. Failed rows and
        // abandoned running rows are also candidates: the API worker applies
        // the per-step attempt budget and safely reclaims stale leases.
        try {
            // Compare against the database clock, not PHP's configured timezone.
            // Shared hosts may run PHP in Europe/Moscow while MySQL SYSTEM uses
            // another offset, which would make every active lease look stale.
            $staleCutoffSql = $driver === 'sqlite'
                ? "datetime(CURRENT_TIMESTAMP, '-900 seconds')"
                : 'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 900 SECOND)';
            $checkStmt = $pdo->query("SELECT 1 FROM idea_analysis_steps WHERE pipeline = 'live' AND (status = 'pending' OR (status = 'failed' AND attempts < 3) OR (status = 'running' AND (started_at IS NULL OR started_at < {$staleCutoffSql}))) LIMIT 1");
            if ($checkStmt->fetchColumn()) {
                $workerScript = __DIR__ . '/idea_analysis_worker.php';
                if (file_exists($workerScript)) {
                    $cmd = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($workerScript) . ' --limit=5';
                    $workerOut = @shell_exec($cmd);
                    if ($workerOut) {
                        out("Idea worker pass executed: " . trim($workerOut));
                    }
                }
            }
        } catch (\Throwable $e) {
            // Non-blocking: table might not exist yet or transient DB issue
        }

        // Recurring rules: materialise due task/project/reminder/calendar
        // instances. This used to be a separate cron entry, which shared
        // hosting commonly missed, so periodic tasks never fired. The processor
        // has its own overlap lock and advances last_processed_at per rule.
        try {
            if (isset($container) && $container instanceof \Api\System\Library\Container
                && $container->has('service.recurring_processor')) {
                $recurringProcessor = $container->get('service.recurring_processor');
                $recurringResult = $recurringProcessor->process(20);
                if (empty($recurringResult['locked'])) {
                    out(
                        "Recurring rules: {$recurringResult['created']} created, "
                        . "{$recurringResult['skipped']} skipped, {$recurringResult['errors']} errors"
                    );
                    foreach ($recurringResult['results'] as $recurringItem) {
                        if (($recurringItem['status'] ?? '') === 'error') {
                            AppLog::error(
                                '[scheduler] Recurring rule ' . (string)($recurringItem['rule_id'] ?? '')
                                . ' failed: ' . (string)($recurringItem['error'] ?? 'unknown error')
                            );
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] Recurring processor failed: ' . $e->getMessage());
        }

        // Background queues (import, export, push, webhook deliveries). Web
        // cron already does this for HTTP-only hosts; CLI schedulers get the
        // same bounded work so one cron entry covers every periodic queue.
        try {
            if (isset($container) && $container instanceof \Api\System\Library\Container) {
                $queueLimit = max(1, min(20, (int)(getenv('CRM_CRON_QUEUE_LIMIT') ?: 5)));
                $queueStorageBase = rtrim((string)(getenv('CRM_STORAGE_BASE') ?: $projectRoot . '/storage_api'), '/\\');
                $queueTracker = new \Api\System\Library\Support\CronDispatchTracker(
                    min(60.0, max(8.0, (float)(getenv('CRM_SCHEDULER_BUDGET_SEC') ?: 30.0))),
                    $queueStorageBase . '/locks/scheduler_rotation.json'
                );
                $queueDefs = [
                    'import' => 'service.import',
                    'export' => 'service.export',
                    'push' => 'service.notification_push',
                    'webhook' => 'service.webhook',
                ];
                $rotatedQueues = $queueTracker->rotate(array_keys($queueDefs));
                $stopFlagFile = $queueStorageBase . '/locks/scheduler.stop';
                $queueSummaries = [];
                foreach ($rotatedQueues as $queueName) {
                    if (is_file($stopFlagFile)) {
                        $queueSummaries[] = $queueName . '=stopped';
                        break;
                    }
                    $queueServiceKey = $queueDefs[$queueName];
                    if (!$container->has($queueServiceKey)) {
                        $queueSummaries[] = $queueName . '=unavailable';
                        continue;
                    }
                    try {
                        $queueService = $container->get($queueServiceKey);
                        if (!is_object($queueService) || !method_exists($queueService, 'runQueued')) {
                            $queueSummaries[] = $queueName . '=unavailable';
                            continue;
                        }
                        $queueResult = $queueService->runQueued($queueLimit);
                        $queueSummaries[] = $queueName . '='
                            . (int)($queueResult['completed'] ?? 0) . '/'
                            . (int)($queueResult['processed'] ?? 0)
                            . ' failed=' . (int)($queueResult['failed'] ?? 0);
                    } catch (\Throwable $e) {
                        $queueSummaries[] = $queueName . '=error';
                        AppLog::error('[scheduler] Queue ' . $queueName . ' failed: ' . $e->getMessage());
                    }
                }
                $queueTracker->advanceRotation(count($rotatedQueues));
                out('Background queues: ' . implode(', ', $queueSummaries));
            }
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] Background queues failed: ' . $e->getMessage());
        }

        // MCP anomaly alerting (same logic as web/cron.php).
        try {
            if (isset($container) && $container instanceof \Api\System\Library\Container && $container->has('service.mcp_anomaly')) {
                $anomalyResult = $container->get('service.mcp_anomaly')->evaluate();
                $notified = 0;
                if (!empty($anomalyResult['should_notify']) && is_array($anomalyResult['notification'] ?? null)) {
                    if ($container->has('repository.user') && $container->has('service.notification')) {
                        $adminIds = [];
                        $admins = $container->get('repository.user')->findAdmins();
                        foreach ((is_array($admins) ? $admins : []) as $admin) {
                            $adminId = (int)($admin['id'] ?? 0);
                            if ($adminId > 0) {
                                $adminIds[] = $adminId;
                            }
                        }
                        if ($adminIds !== []) {
                            $notified = (int)$container->get('service.notification')->notifyUsers($adminIds, $anomalyResult['notification']);
                        }
                    }
                    if ($container->has('logger')) {
                        try {
                            $container->get('logger')->security([
                                'event' => 'mcp_anomaly_' . (string)($anomalyResult['kind'] ?? 'incident'),
                                'reasons' => (array)($anomalyResult['reasons'] ?? []),
                                'metrics' => is_array($anomalyResult['metrics'] ?? null) ? $anomalyResult['metrics'] : [],
                            ]);
                        } catch (\Throwable) {
                        }
                    }
                }
                out('MCP anomaly: kind=' . (string)($anomalyResult['kind'] ?? 'ok') . ', notified=' . $notified);
            }
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] MCP anomaly evaluation failed: ' . $e->getMessage());
        }

        // Durable MCP Tasks worker (same bounded execution as web/cron.php).
        try {
            if (isset($container) && $container instanceof \Api\System\Library\Container
                && $container->has('service.mcp_tasks') && $container->has('service.mcp_task_runner')) {
                $taskRunner = $container->get('service.mcp_task_runner');
                if ($taskRunner instanceof \Api\System\Library\Service\McpTaskRunner) {
                    $taskResult = $taskRunner->runBatch($container, 3, 15.0);
                    out('MCP tasks: processed=' . (int)($taskResult['processed'] ?? 0)
                        . ' completed=' . (int)($taskResult['completed'] ?? 0)
                        . ' failed=' . (int)($taskResult['failed'] ?? 0)
                        . ' cancelled=' . (int)($taskResult['cancelled'] ?? 0));
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] MCP task runner failed: ' . $e->getMessage());
        }

        // Durable multi-step agent runs (bounded cron orchestration).
        try {
            if (isset($container) && $container instanceof \Api\System\Library\Container
                && $container->has('service.agent_run') && $container->has('service.agent_run_runner')) {
                $runRunner = $container->get('service.agent_run_runner');
                if ($runRunner instanceof \Api\System\Library\Service\AgentRunRunner) {
                    $runResult = $runRunner->runBatch($container, 2, 15.0);
                    out('Agent runs: processed=' . (int)($runResult['processed'] ?? 0)
                        . ' completed=' . (int)($runResult['completed'] ?? 0)
                        . ' failed=' . (int)($runResult['failed'] ?? 0)
                        . ' waiting_approval=' . (int)($runResult['waiting_approval'] ?? 0)
                        . ' cancelled=' . (int)($runResult['cancelled'] ?? 0)
                        . ' retried=' . (int)($runResult['retried'] ?? 0));
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] Agent run runner failed: ' . $e->getMessage());
        }

        // Cleanup old update backups, staging extractions, and abandoned updater jobs
        $runUpdaterRetention($projectRoot);
        break;

    case 'list':
        $tasks = $scheduler->getTasks();
        if ($tasks === []) {
            out("No scheduled tasks.");
            break;
        }
        foreach ($tasks as $task) {
            $enabled = (int)($task['enabled'] ?? 1) ? 'enabled' : 'disabled';
            out("{$task['module_name']}.{$task['task_name']}  {$task['schedule']}  {$enabled}  next: {$task['next_run_at']}");
        }
        break;

    case 'run-task':
        $taskKey = $args[0] ?? '';
        if ($taskKey === '') {
            err("Task name required: module_name.task_name");
            exit(1);
        }
        [$moduleName, $taskName] = array_pad(explode('.', $taskKey, 2), 2, '');

        $tasks = $scheduler->getTasks($moduleName);
        foreach ($tasks as $task) {
            if ($task['task_name'] === $taskName) {
                $taskResult = $scheduler->run();
                out("Task executed: status={$taskResult['executed']} executed");
                exit(0);
            }
        }
        err("Task not found: {$taskKey}");
        exit(2);

    case 'history':
        $taskKey = $args[0] ?? '';
        if ($taskKey === '') {
            err("Task name required: module_name.task_name");
            exit(1);
        }
        [$moduleName, $taskName] = array_pad(explode('.', $taskKey, 2), 2, '');
        $limit = (int)($args[1] ?? 50);

        $history = $scheduler->getExecutionHistory($moduleName, $taskName, $limit);
        if ($history === []) {
            out("No execution history.");
            break;
        }
        foreach ($history as $exec) {
            out("{$exec['started_at']}  {$exec['status']}  {$exec['duration_ms']}ms  " . ($exec['error_message'] ?? ''));
        }
        break;

    case 'cleanup':
        $days = (int)($args[0] ?? 30);
        $deleted = $scheduler->cleanupOldExecutions($days);
        out("Cleaned up {$deleted} old execution records.");
        $runUpdaterRetention($projectRoot);
        try {
            $logRotation = new \Api\System\Library\Service\LogRotationService($pdo, $config);
            $logResult = $logRotation->run();
            $rotatedCount = count($logResult['files']['rotated'] ?? []);
            $deletedFilesCount = count($logResult['files']['deleted'] ?? []);
            out("Log rotation: {$rotatedCount} file(s) rotated, {$deletedFilesCount} old archive(s) purged.");
            out("Database logs pruned: requests=" . ($logResult['database']['request_logs'] ?? 0)
                . ", security=" . ($logResult['database']['security_logs'] ?? 0)
                . ", audit=" . ($logResult['database']['audit_logs'] ?? 0) . ".");
        } catch (\Throwable $e) {
            AppLog::error('[scheduler] Log rotation/cleanup failed: ' . $e->getMessage());
        }
        break;

    case 'rotate-logs':
    case 'logs-rotate':
        try {
            $logRotation = new \Api\System\Library\Service\LogRotationService($pdo, $config);
            $logResult = $logRotation->run();
            $rotated = $logResult['files']['rotated'] ?? [];
            $purged = $logResult['files']['deleted'] ?? [];
            out("Log rotation complete.");
            out("Files rotated: " . ($rotated === [] ? 'none' : implode(', ', $rotated)));
            out("Old archives purged: " . ($purged === [] ? 'none' : implode(', ', $purged)));
            out("Database logs pruned: requests=" . ($logResult['database']['request_logs'] ?? 0)
                . ", security=" . ($logResult['database']['security_logs'] ?? 0)
                . ", audit=" . ($logResult['database']['audit_logs'] ?? 0) . ".");
        } catch (\Throwable $e) {
            err("Log rotation failed: " . $e->getMessage());
            exit(1);
        }
        break;

    default:
        err("Unknown command: {$command}");
        err("Available: run, list, run-task, history, cleanup, rotate-logs");
        exit(1);
}
