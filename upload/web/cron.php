<?php
declare(strict_types=1);

/**
 * Lightweight cron endpoint for shared hosting.
 *
 * Runs every piece of periodic work over plain HTTP GET, so installations on
 * shared hosting without CLI cron stay fully functional:
 *   - the web-push dispatch queue;
 *   - background import/export and webhook delivery queues (bounded batch);
 *   - upcoming calendar reminders;
 *   - module scheduled tasks (knowledge, cycles, finance, push), module jobs
 *     and recurring templates.
 *
 * Configure the hosting panel's cron — or an external scheduler such as
 * cron-job.org or EasyCron — to call it once a minute:
 *   https://your-site.com/web/cron.php?key=<CRON_SECRET_KEY>
 * The X-Cron-Key request header is accepted too and is preferred where the
 * scheduler supports headers, since it keeps the secret out of access logs.
 *
 * The secret key is auto-generated during installation and stored in .env.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$projectRoot = dirname(__DIR__);
$apiRoot = $projectRoot . '/api';

require_once $apiRoot . '/system/library/support/Autoloader.php';
require_once $apiRoot . '/system/library/support/EnvLoader.php';

if (class_exists(Api\System\Library\Support\EnvLoader::class)) {
    Api\System\Library\Support\EnvLoader::loadFiles([
        $projectRoot . '/.env',
        $apiRoot . '/.env',
        $projectRoot . '/.env.local',
        $apiRoot . '/.env.local',
    ]);
}

// Register the autoloader before authentication/rate-limit handling: those
// branches log through AppLog, and an unregistered class turned a wrong cron
// key into a 500 instead of the intended 403.
$autoloader = new Api\System\Library\Support\Autoloader($apiRoot);
$autoloader->register();

// Self-healing watchdog: clear any abandoned update maintenance mode before running periodic jobs.
$maintenancePolicyFile = $apiRoot . '/system/library/support/MaintenancePolicy.php';
if (is_file($maintenancePolicyFile)) {
    require_once $maintenancePolicyFile;
    if (function_exists('tropatt_maintenance_auto_recover_if_abandoned')) {
        tropatt_maintenance_auto_recover_if_abandoned($projectRoot);
    }
}

$secretKey = trim((string)(getenv('CRON_SECRET_KEY') ?: ''));
if ($secretKey === '') {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'CRON_SECRET_KEY not configured'], JSON_UNESCAPED_SLASHES);
    exit(0);
}

$storageBase = rtrim((string)(getenv('CRM_STORAGE_BASE') ?: $projectRoot . '/storage_api'), '/\\');
$cronLockDir = $storageBase . '/locks';
if (!is_dir($cronLockDir)) {
    @mkdir($cronLockDir, 0750, true);
}
$rateLimitDir = is_dir($cronLockDir) && is_writable($cronLockDir) ? $cronLockDir : sys_get_temp_dir();
$rateLimitHash = hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $secretKey);
$rateLimitFile = $rateLimitDir . '/cron_rate_limit_' . $rateLimitHash . '.tmp';
$rateLimitWindow = 60;
$rateLimitMax = 10;

$now = time();
$attempts = [];
if (is_file($rateLimitFile) && !is_link($rateLimitFile)) {
    $raw = @file_get_contents($rateLimitFile);
    if ($raw !== false) {
        $attempts = json_decode($raw, true);
        if (!is_array($attempts)) {
            $attempts = [];
        }
    }
}
$attempts = array_values(array_filter($attempts, static fn($ts): bool => is_int($ts) && ($now - $ts) < $rateLimitWindow));

if (count($attempts) >= $rateLimitMax) {
    http_response_code(429);
    \Api\System\Library\Support\AppLog::error('[Cron] Rate limit exceeded for IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    echo json_encode(['ok' => false, 'error' => 'rate limit exceeded'], JSON_UNESCAPED_SLASHES);
    exit(0);
}

$providedKey = trim((string)($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? ''));
if (!hash_equals($secretKey, $providedKey)) {
    if (!is_link($rateLimitFile)) {
        $attempts[] = $now;
        @file_put_contents($rateLimitFile, json_encode($attempts), LOCK_EX);
    }

    \Api\System\Library\Support\AppLog::error('[Cron] Invalid key attempt from IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'invalid key'], JSON_UNESCAPED_SLASHES);
    exit(0);
}

if (is_file($rateLimitFile) && !is_link($rateLimitFile)) {
    @unlink($rateLimitFile);
}

$cronBudgetSeconds = min(20.0, max(8.0, (float)(getenv('CRM_CRON_BUDGET_SEC') ?: 20.0)));
$cronTracker = new \Api\System\Library\Support\CronDispatchTracker($cronBudgetSeconds, $cronLockDir . '/cron_rotation.json');
$cronStartedAt = microtime(true);
$cronDeadline = $cronStartedAt + $cronBudgetSeconds;
$cronSkippedBudget = [];
$cronHasBudget = static function (float $minRemaining = 1.5) use ($cronTracker): bool {
    return $cronTracker->hasBudget($minRemaining);
};

$cronLockHandle = null;
if (!is_dir($cronLockDir)) {
    @mkdir($cronLockDir, 0750, true);
}
$cronLockPath = $cronLockDir . '/cron_web.lock';
if (!is_dir($cronLockDir) || !is_writable($cronLockDir)) {
    http_response_code(503);
    \Api\System\Library\Support\AppLog::error('[Cron] Lock directory unavailable');
    echo json_encode([
        'ok' => false,
        'error' => 'cron_lock_unavailable',
        'generated_at' => gmdate('c'),
    ], JSON_UNESCAPED_SLASHES);
    exit(0);
}
$lockHandle = @fopen($cronLockPath, 'c');
if (!is_resource($lockHandle)) {
    http_response_code(503);
    \Api\System\Library\Support\AppLog::error('[Cron] Failed to open lock file');
    echo json_encode([
        'ok' => false,
        'error' => 'cron_lock_unavailable',
        'generated_at' => gmdate('c'),
    ], JSON_UNESCAPED_SLASHES);
    exit(0);
}
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fclose($lockHandle);
    echo json_encode([
        'ok' => true,
        'skipped' => 'already_running',
        'generated_at' => gmdate('c'),
    ], JSON_UNESCAPED_SLASHES);
    exit(0);
}
$cronLockHandle = $lockHandle;

// Module cron handlers live in Module\Vendor\Name\... and are resolved by the
// module autoloader that the web application registers in app.php on a normal
// request. This HTTP entrypoint runs standalone (shared hosting without CLI
// cron), so without the same registration every module task failed to load
// its handler class and ModuleCronScheduler::hasMissingModuleHandler() saw a
// missing class and disabled the task outright (last_status = 'disabled') —
// mirrors the same block in api/scripts/scheduler.php.
$moduleAutoloader = new Api\System\Library\Module\ModuleAutoloader($projectRoot);
$moduleAutoloader->register();

try {
    $pluginManager = new Api\System\Library\Module\PluginManager($projectRoot);
    $pluginManager->discover();

    foreach ($pluginManager->getDiscovered() as $manifest) {
        $moduleAutoloader->registerModule($manifest->name, $manifest->vendor);
    }
} catch (\Throwable $e) {
    // A broken module or config must never stop cron from running core tasks.
    \Api\System\Library\Support\AppLog::error('[Cron] Module autoloader registration failed: ' . $e->getMessage());
}

$config = new Api\System\Library\Config();
$config->load($apiRoot . '/config/database.php', 'database');
$config->load($apiRoot . '/config/notifications.php', 'notifications');

$connectionManager = new Api\System\Library\Database\ConnectionManager($config);
$pdo = $connectionManager->connect();

$dbConfig = $config->get('database.connections.' . ($config->get('database.default') ?: 'sqlite'));
$driver = (string)($dbConfig['driver'] ?? 'sqlite');

// Module scheduled-task handlers were written for the web application and read
// services from `global $container`. This entry point used to build only a PDO,
// so every such handler (corporate mail sync, integration pollers) returned an
// empty result from cron while the manual "run now" button worked. Boot the
// real container once so cron and web share the same service graph.
try {
    $app = new Api\System\Library\App($apiRoot);
    $container = $app->boot();

    // The boot-schema cache can skip module task registration for an hour. A
    // task disabled by an older build (handler class not loaded from cron) then
    // stays disabled even after the code is fixed. Re-register the declarations
    // of every active module here so a missing-handler disable heals on the
    // next cron tick.
    if ($container->has('module.service_provider_registry') && $container->has('module.cron_scheduler')) {
        $registry = $container->get('module.service_provider_registry');
        $taskScheduler = $container->get('module.cron_scheduler');
        if ($registry instanceof Api\System\Library\Module\ServiceProviderRegistry
            && $taskScheduler instanceof Api\System\Library\Module\ModuleCronScheduler) {
            foreach ($registry->getScheduledTasksByModule() as $moduleName => $moduleTasks) {
                foreach ($moduleTasks as $moduleTask) {
                    $taskScheduler->registerTask((string)$moduleName, $moduleTask);
                }
            }
        }
    }
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Application container boot failed: ' . $e->getMessage());
}

$subscriptions = new Api\Model\Notification\PushSubscriptionRepository($pdo);
$queue = new Api\Model\Notification\PushDispatchQueueRepository($pdo);

$logger = new Api\System\Library\Logger\JsonLogger(['push' => $apiRoot . '/logs/cron_push.log']);

$push = new Api\System\Library\Service\NotificationPushService($subscriptions, $queue, $logger, $config);

$limit = max(1, min(50, (int)($_GET['limit'] ?? 10)));
$result = $push->runQueued($limit);

// Background job queues (import, export, webhook). Shared hosting usually
// calls only this HTTP endpoint, so without this block queued webhook
// deliveries and import/export jobs would never be processed automatically.
// Queue claims are atomic, so a parallel CLI worker stays safe; batch sizes
// are intentionally small to fit shared-hosting request timeouts.
$queueLimit = max(1, min(5, (int)($_GET['jobs_limit'] ?? 3)));
$webhookLimit = max(1, min(3, (int)($_GET['webhook_limit'] ?? 2)));
$jobQueuesSummary = ['import' => null, 'export' => null, 'webhook' => null];
if (isset($container) && $container instanceof \Api\System\Library\Container) {
    foreach ([
        'import' => ['service.import', $queueLimit],
        'export' => ['service.export', $queueLimit],
        'webhook' => ['service.webhook', $webhookLimit],
    ] as $queueName => $queueSpec) {
        [$serviceKey, $queueBatchLimit] = $queueSpec;
        if (!$container->has($serviceKey)) {
            $jobQueuesSummary[$queueName] = ['error' => true];
            continue;
        }
        try {
            $queueService = $container->get($serviceKey);
            if (!is_object($queueService) || !method_exists($queueService, 'runQueued')) {
                $jobQueuesSummary[$queueName] = ['error' => true];
                continue;
            }
            $queueResult = $queueService->runQueued((int)$queueBatchLimit);
            $jobQueuesSummary[$queueName] = [
                'processed' => (int)($queueResult['processed'] ?? 0),
                'completed' => (int)($queueResult['completed'] ?? 0),
                'retried' => (int)($queueResult['retried'] ?? 0),
                'dead_lettered' => (int)($queueResult['dead_lettered'] ?? 0),
                'failed' => (int)($queueResult['failed'] ?? 0),
            ];
        } catch (\Throwable $e) {
            $jobQueuesSummary[$queueName] = ['error' => true, 'processed' => 0, 'completed' => 0];
            \Api\System\Library\Support\AppLog::error('[Cron] Queue ' . $queueName . ' failed: ' . $e->getMessage());
        }
    }
}

// MCP anomaly alerting over the action ledger: opens an incident notification
// for administrators on sustained error rates or denial bursts, suppresses
// repeats during a cooldown, and reports recovery once.
$mcpAnomalySummary = ['evaluated' => false, 'kind' => 'unavailable', 'reasons' => [], 'notified' => 0];
if (isset($container) && $container instanceof \Api\System\Library\Container && $container->has('service.mcp_anomaly')) {
    try {
        $anomalyService = $container->get('service.mcp_anomaly');
        $anomalyResult = $anomalyService->evaluate();
        $mcpAnomalySummary = [
            'evaluated' => (bool)($anomalyResult['evaluated'] ?? false),
            'kind' => (string)($anomalyResult['kind'] ?? 'ok'),
            'reasons' => array_values(array_map('strval', (array)($anomalyResult['reasons'] ?? []))),
            'notified' => 0,
        ];
        if (!empty($anomalyResult['should_notify']) && is_array($anomalyResult['notification'] ?? null)) {
            $adminIds = [];
            if ($container->has('repository.user')) {
                $admins = $container->get('repository.user')->findAdmins();
                foreach ((is_array($admins) ? $admins : []) as $admin) {
                    $adminId = (int)($admin['id'] ?? 0);
                    if ($adminId > 0) {
                        $adminIds[] = $adminId;
                    }
                }
            }
            if ($adminIds !== [] && $container->has('service.notification')) {
                $mcpAnomalySummary['notified'] = (int)$container->get('service.notification')->notifyUsers($adminIds, $anomalyResult['notification']);
            }
            if ($container->has('logger')) {
                try {
                    $container->get('logger')->security([
                        'event' => 'mcp_anomaly_' . (string)($anomalyResult['kind'] ?? 'incident'),
                        'reasons' => $mcpAnomalySummary['reasons'],
                        'metrics' => is_array($anomalyResult['metrics'] ?? null) ? $anomalyResult['metrics'] : [],
                    ]);
                } catch (\Throwable) {
                }
            }
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] MCP anomaly evaluation failed: ' . $e->getMessage());
    }
}

// Durable MCP Tasks background execution (io.modelcontextprotocol/tasks).
// Bounded so a queued admin maintenance call cannot exceed the HTTP cron budget.
$mcpConcurrencyPruned = 0;
if (isset($container) && $container instanceof \Api\System\Library\Container && $container->has('service.mcp_concurrency')) {
    try {
        $concurrencyService = $container->get('service.mcp_concurrency');
        if ($concurrencyService instanceof \Api\System\Library\Service\McpConcurrencyService) {
            $mcpConcurrencyPruned = $concurrencyService->pruneExpired(200);
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] MCP concurrency prune failed: ' . $e->getMessage());
    }
}

// Dead-agent recovery watchdog (P1.4): reclaim expired leases and orphaned path claims.
$swarmWatchdogSummary = ['expired_leases' => 0, 'claims_released' => 0, 'requeued' => 0, 'blocked' => 0, 'events_recorded' => 0];
try {
    $watchdog = new \Api\System\Library\Service\AgentSwarmWatchdogService($pdo);
    $swarmWatchdogSummary = $watchdog->sweep(50);
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Swarm watchdog sweep failed: ' . $e->getMessage());
}

$mcpIdempotencyPruned = 0;
try {
    $idempotencyRepo = new \Api\Model\Common\IdempotencyRepository($pdo);
    $nowTs = time();
    $mcpIdempotencyPruned = $idempotencyRepo->purgeExpired(
        gmdate('Y-m-d H:i:s', $nowTs - 86400),
        gmdate('Y-m-d H:i:s', $nowTs - 600),
        100
    );
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] MCP idempotency prune failed: ' . $e->getMessage());
}

$memoryDecaySummary = ['expired_memory' => 0, 'pruned_events' => 0];
try {
    $decay = new \Api\System\Library\Service\AgentMemoryDecayService($pdo);
    $memoryDecaySummary = $decay->run(100, 90);
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Memory decay failed: ' . $e->getMessage());
}

$mcpTasksSummary = ['processed' => 0, 'completed' => 0, 'failed' => 0, 'cancelled' => 0, 'pruned' => 0];
if (!$cronHasBudget(3.0)) {
    $cronSkippedBudget[] = 'mcp_tasks';
} elseif (isset($container) && $container instanceof \Api\System\Library\Container
    && $container->has('service.mcp_tasks') && $container->has('service.mcp_task_runner')) {
    try {
        $taskRunner = $container->get('service.mcp_task_runner');
        if ($taskRunner instanceof \Api\System\Library\Service\McpTaskRunner) {
            $slice = max(2.0, min(6.0, ($cronDeadline - microtime(true)) - 2.0));
            $mcpTasksSummary = $taskRunner->runBatch($container, 2, $slice);
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] MCP task runner failed: ' . $e->getMessage());
    }
}

// Durable multi-step agent runs (bounded cron orchestration).
$agentRunsSummary = ['processed' => 0, 'completed' => 0, 'failed' => 0, 'waiting_approval' => 0, 'cancelled' => 0, 'retried' => 0, 'pruned' => 0];
if (!$cronHasBudget(3.0)) {
    $cronSkippedBudget[] = 'agent_runs';
} elseif (isset($container) && $container instanceof \Api\System\Library\Container
    && $container->has('service.agent_run') && $container->has('service.agent_run_runner')) {
    try {
        $runRunner = $container->get('service.agent_run_runner');
        if ($runRunner instanceof \Api\System\Library\Service\AgentRunRunner) {
            $slice = max(2.0, min(6.0, ($cronDeadline - microtime(true)) - 2.0));
            $agentRunsSummary = $runRunner->runBatch($container, 1, $slice);
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] Agent run runner failed: ' . $e->getMessage());
    }
}

// Opt-in HTTP triggers for idea analysis and AI provider health workers.
$webWorkersSummary = ['ideas' => null, 'ai_health' => null];
if (isset($container) && $container instanceof \Api\System\Library\Container && $container->has('service.web_workers')) {
    try {
        $webWorkers = $container->get('service.web_workers');
        if ($webWorkers instanceof \Api\System\Library\Service\WebWorkerService) {
            $webWorkersSummary = $webWorkers->runConfigured($container);
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] Web workers failed: ' . $e->getMessage());
    }
}

// Module scheduled tasks (knowledge freshness, cycle snapshots, finance period
// auto-close, push queue). Without this, hosting without CLI cron never runs
// them: api/scripts/scheduler.php refuses to run outside the CLI SAPI.
// Task rows are registered by App::initModuleSystem() on regular API requests.
$schedulerSummary = ['executed' => 0, 'failed' => 0];
try {
    $scheduler = new Api\System\Library\Module\ModuleCronScheduler($pdo);
    $scheduler->ensureTables($driver);
    $schedulerResult = $scheduler->run();
    $schedulerSummary = [
        'executed' => (int)($schedulerResult['executed'] ?? 0),
        'failed' => (int)($schedulerResult['failed'] ?? 0),
    ];
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Module scheduler run failed: ' . $e->getMessage());
    $schedulerSummary['failed']++;
}

// Run only a few module jobs per request. The companion context table makes
// legacy unscoped jobs pause safely instead of silently changing workspaces.
$moduleJobsSummary = ['processed' => 0, 'completed' => 0, 'retrying' => 0, 'failed' => 0, 'paused' => 0];
if (!$cronHasBudget(2.5)) {
    $cronSkippedBudget[] = 'module_jobs';
} else {
    try {
        $moduleJobs = new Api\System\Library\Module\ModuleJobDispatcher($pdo);
        $moduleJobs->ensureTable($driver);
        $slice = max(1.5, min(6.0, ($cronDeadline - microtime(true)) - 1.5));
        $moduleJobsSummary = $moduleJobs->runBatch(5, $slice);
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] Module jobs failed: ' . $e->getMessage());
        $moduleJobsSummary['failed']++;
    }
}

// Recurring templates: materialise due task/project/reminder/calendar
// instances. Shared hosting usually calls only this HTTP endpoint, so without
// this block periodic tasks never fired even though the scheduler ran.
$recurringSummary = ['created' => 0, 'skipped' => 0, 'errors' => 0, 'locked' => false];
try {
    if (isset($container) && $container instanceof \Api\System\Library\Container
        && $container->has('service.recurring_processor')) {
        $recurringProcessor = $container->get('service.recurring_processor');
        $recurringResult = $recurringProcessor->process(20);
        $recurringSummary = [
            'created' => (int)($recurringResult['created'] ?? 0),
            'skipped' => (int)($recurringResult['skipped'] ?? 0),
            'errors' => (int)($recurringResult['errors'] ?? 0),
            'locked' => !empty($recurringResult['locked']),
        ];
        foreach (($recurringResult['results'] ?? []) as $recurringItem) {
            if (($recurringItem['status'] ?? '') === 'error') {
                \Api\System\Library\Support\AppLog::error(
                    '[Cron] Recurring rule ' . (string)($recurringItem['rule_id'] ?? '')
                    . ' failed: ' . (string)($recurringItem['error'] ?? 'unknown error')
                );
            }
        }
    }
} catch (\Throwable $e) {
    $recurringSummary['errors']++;
    \Api\System\Library\Support\AppLog::error('[Cron] Recurring processor failed: ' . $e->getMessage());
}

$userRepo = new Api\Model\Common\UserRepository($pdo);
$calendarRepo = new Api\Model\Calendar\CalendarEventRepository($pdo);
$notificationRepo = new Api\Model\Notification\NotificationRepository($pdo);
$lang = new Api\System\Library\Language\LanguageManager($apiRoot . '/language');

$notifications = new Api\System\Library\Service\NotificationService(
    $notificationRepo,
    $userRepo,
    $logger,
    null,
    $push,
    $lang,
    null,
    $calendarRepo
);

$activeUserIds = $userRepo->findActiveUserIds();
$upcomingCreated = 0;
foreach ($activeUserIds as $uid) {
    $upcomingCreated += $notifications->dispatchUpcomingCalendarReminders($uid, ['id' => $uid]);
}

// A-1: Record web cron heartbeat timestamp after successful auth.
// Stored as a system-scope setting so the admin dashboard can distinguish
// "cron never configured" from "cron configured but tasks are failing".
try {
    $heartbeatNow = gmdate('Y-m-d H:i:s');
    $heartbeatValue = json_encode(['ts' => $heartbeatNow, 'ts_utc' => time()], JSON_UNESCAPED_SLASHES);

    $heartbeatUpdate = $pdo->prepare("UPDATE settings SET value = :value, updated_at = :now WHERE scope = 'system' AND name = 'cron.last_web_run_at'");
    $heartbeatUpdate->execute(['value' => $heartbeatValue, 'now' => $heartbeatNow]);

    if ($heartbeatUpdate->rowCount() === 0) {
        $heartbeatInsert = $pdo->prepare("INSERT INTO settings (public_id, scope, name, value, created_at, updated_at) VALUES (:pid, 'system', 'cron.last_web_run_at', :value, :created_at, :updated_at)");
        $heartbeatInsert->execute(['pid' => 'set_' . bin2hex(random_bytes(12)), 'value' => $heartbeatValue, 'created_at' => $heartbeatNow, 'updated_at' => $heartbeatNow]);
    }
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Failed to record heartbeat: ' . $e->getMessage());
}

// Bounded hourly GC for webhook_dedup and temp files to protect shared-hosting inode quotas.
$runtimeGcPruned = 0;
try {
    $gcNow = time();
    $gcCutoff = $gcNow - 86400;
    foreach ([$storageBase . '/webhook_dedup', $storageBase . '/temp'] as $gcDir) {
        if (!is_dir($gcDir)) {
            continue;
        }
        $scanned = 0;
        foreach (new \FilesystemIterator($gcDir, \FilesystemIterator::SKIP_DOTS) as $item) {
            if ($scanned >= 200 || !$item->isFile()) {
                break;
            }
            $scanned++;
            $name = $item->getFilename();
            if ($name === '.htaccess' || $name === '.keep' || $name === '.gitignore' || str_contains($name, '.sqlite')) {
                continue;
            }
            $mtime = $item->getMTime();
            if ($mtime > 0 && $mtime < $gcCutoff) {
                if (@unlink($item->getPathname())) {
                    $runtimeGcPruned++;
                }
            }
        }
    }
} catch (\Throwable $e) {
    \Api\System\Library\Support\AppLog::error('[Cron] Runtime GC failed: ' . $e->getMessage());
}

// Bounded hourly compaction of stale swarm heartbeat events (> 24h old),
// expired agent_leases (> 24h past expiry), and old ok mcp_action_ledger rows.
$swarmEventsCompacted = 0;
$agentLeasesPruned = 0;
$mcpLedgerPruned = 0;
if (!$cronHasBudget(2.0)) {
    $cronSkippedBudget[] = 'swarm_event_compact';
} else {
    try {
        $compactNow = time();
        $lastCompactStmt = $pdo->query("SELECT value FROM settings WHERE scope = 'system' AND name = 'cron.last_swarm_compact_at' LIMIT 1");
        $lastCompactRaw = $lastCompactStmt ? (string)$lastCompactStmt->fetchColumn() : '';
        $lastCompactMeta = $lastCompactRaw !== '' ? json_decode($lastCompactRaw, true) : null;
        $lastCompactTs = is_array($lastCompactMeta) ? (int)($lastCompactMeta['ts_utc'] ?? 0) : 0;
        if (($compactNow - $lastCompactTs) >= 3600) {
            $cutoffDt = gmdate('Y-m-d H:i:s', $compactNow - 86400);
            if ($driver === 'mysql') {
                $staleIdsStmt = $pdo->prepare(
                    "SELECT e.id
                     FROM agent_swarm_events e
                     INNER JOIN (
                         SELECT organization_id, swarm_run_id, agent_id, MAX(id) AS keep_id
                         FROM agent_swarm_events
                         WHERE event_kind = 'heartbeat'
                         GROUP BY organization_id, swarm_run_id, agent_id
                     ) latest
                       ON latest.organization_id = e.organization_id
                      AND latest.swarm_run_id = e.swarm_run_id
                      AND latest.agent_id = e.agent_id
                     WHERE e.event_kind = 'heartbeat'
                       AND e.id < latest.keep_id
                       AND e.created_at < :cutoff
                     ORDER BY e.id ASC
                     LIMIT 200"
                );
                $staleIdsStmt->execute(['cutoff' => $cutoffDt]);
                $staleIds = array_map('intval', $staleIdsStmt->fetchAll(\PDO::FETCH_COLUMN));
                if ($staleIds !== []) {
                    $ph = implode(',', array_fill(0, count($staleIds), '?'));
                    $delStmt = $pdo->prepare("DELETE FROM agent_swarm_events WHERE id IN ($ph)");
                    $delStmt->execute($staleIds);
                    $swarmEventsCompacted = $delStmt->rowCount();
                }
                // Prune expired agent_leases older than 24h (bounded LIMIT 200), skipping tasks still in active/paused swarm runs (A07).
                $leasePrune = $pdo->prepare(
                    "DELETE FROM agent_leases
                     WHERE expires_at > 0 AND expires_at < :cutoff
                       AND NOT EXISTS (
                           SELECT 1 FROM agent_swarm_participants p
                           JOIN agent_swarm_runs r ON r.organization_id = p.organization_id AND r.swarm_run_id = p.swarm_run_id
                           WHERE p.organization_id = agent_leases.organization_id
                             AND CONCAT('task:', p.task_public_id) = agent_leases.resource_key
                             AND r.status IN ('active', 'paused')
                       )
                     LIMIT 200"
                );
                $leasePrune->execute(['cutoff' => $compactNow - 86400]);
                $agentLeasesPruned = $leasePrune->rowCount();

                // Prune old non-error mcp_action_ledger rows (security/error rows retained longer).
                $ledgerDays = max(7, min(365, (int)(getenv('CRM_MCP_LEDGER_RETENTION_DAYS') ?: 30)));
                $ledgerCutoff = gmdate('Y-m-d H:i:s', $compactNow - ($ledgerDays * 86400));
                $ledgerPrune = $pdo->prepare("DELETE FROM mcp_action_ledger WHERE status = 'ok' AND created_at < :cutoff LIMIT 200");
                $ledgerPrune->execute(['cutoff' => $ledgerCutoff]);
                $mcpLedgerPruned = $ledgerPrune->rowCount();

                // Prune stale offline agent_roster rows older than 14 days (bounded LIMIT 200).
                $rosterCutoff = gmdate('Y-m-d H:i:s', $compactNow - (14 * 86400));
                $rosterPrune = $pdo->prepare("DELETE FROM agent_roster WHERE last_heartbeat_at < :cutoff LIMIT 200");
                $rosterPrune->execute(['cutoff' => $rosterCutoff]);
            }
            $stampNow = gmdate('Y-m-d H:i:s', $compactNow);
            $stampVal = json_encode(['ts' => $stampNow, 'ts_utc' => $compactNow], JSON_UNESCAPED_SLASHES);
            $upd = $pdo->prepare("UPDATE settings SET value = :value, updated_at = :now WHERE scope = 'system' AND name = 'cron.last_swarm_compact_at'");
            $upd->execute(['value' => $stampVal, 'now' => $stampNow]);
            if ($upd->rowCount() === 0) {
                $ins = $pdo->prepare("INSERT INTO settings (public_id, scope, name, value, created_at, updated_at) VALUES (:pid, 'system', 'cron.last_swarm_compact_at', :value, :created_at, :updated_at)");
                $ins->execute(['pid' => 'set_' . bin2hex(random_bytes(12)), 'value' => $stampVal, 'created_at' => $stampNow, 'updated_at' => $stampNow]);
            }
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] Swarm heartbeat compaction failed: ' . $e->getMessage());
    }
}

if (isset($pdo) && $pdo instanceof \PDO) {
    try {
        $dispatchTs = gmdate('Y-m-d H:i:s');
        $dispatchVal = json_encode([
            'ts' => $dispatchTs,
            'elapsed_ms' => $cronTracker->elapsedMs(),
            'rotation_offset' => $cronTracker->rotationOffset(),
            'budget_seconds' => $cronTracker->budgetSeconds(),
            'skipped_budget' => $cronSkippedBudget,
        ], JSON_UNESCAPED_SLASHES);
        $dUpd = $pdo->prepare("UPDATE settings SET value = :value, updated_at = :now WHERE scope = 'system' AND name = 'cron.last_dispatch_summary'");
        $dUpd->execute(['value' => $dispatchVal, 'now' => $dispatchTs]);
        if ($dUpd->rowCount() === 0) {
            $dIns = $pdo->prepare("INSERT INTO settings (public_id, scope, name, value, created_at, updated_at) VALUES (:pid, 'system', 'cron.last_dispatch_summary', :value, :created_at, :updated_at)");
            $dIns->execute(['pid' => 'set_' . bin2hex(random_bytes(12)), 'value' => $dispatchVal, 'created_at' => $dispatchTs, 'updated_at' => $dispatchTs]);
        }
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[Cron] Dispatch summary persist failed: ' . $e->getMessage());
    }
}

$response = [
    'ok' => true,
    'processed' => $result['processed'],
    'completed' => $result['completed'],
    'retried' => $result['retried'],
    'dead_lettered' => $result['dead_lettered'],
    'failed' => $result['failed'],
    'errors' => $result['errors'],
    'scheduler' => $schedulerSummary,
    'module_jobs' => $moduleJobsSummary,
    'recurring' => $recurringSummary,
    'jobs' => $jobQueuesSummary,
    'mcp_anomaly' => $mcpAnomalySummary,
    'mcp_concurrency_pruned' => $mcpConcurrencyPruned,
    'swarm_watchdog' => $swarmWatchdogSummary,
    'mcp_idempotency_pruned' => $mcpIdempotencyPruned,
    'memory_decay' => $memoryDecaySummary,
    'mcp_tasks' => $mcpTasksSummary,
    'agent_runs' => $agentRunsSummary,
    'web_workers' => $webWorkersSummary,
    'upcoming_calendar_reminders' => $upcomingCreated,
    'runtime_gc_pruned' => $runtimeGcPruned,
    'swarm_events_compacted' => $swarmEventsCompacted,
    'agent_leases_pruned' => $agentLeasesPruned,
    'mcp_ledger_pruned' => $mcpLedgerPruned,
    'lock_acquired' => is_resource($cronLockHandle),
    'budget_seconds' => $cronTracker->budgetSeconds(),
    'rotation_offset' => $cronTracker->rotationOffset(),
    'job_timings' => $cronTracker->timings(),
    'skipped_budget' => $cronSkippedBudget,
    'elapsed_ms' => $cronTracker->elapsedMs(),
    'generated_at' => gmdate('c'),
];

if (is_resource($cronLockHandle)) {
    flock($cronLockHandle, LOCK_UN);
    fclose($cronLockHandle);
}

echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
