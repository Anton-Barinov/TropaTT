<?php
declare(strict_types=1);

namespace Api\Controller\Admin;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\System\Library\Module\ModuleCronScheduler;
use Api\System\Library\Module\ModuleJobDispatcher;
use Api\System\Library\Service\ExportService;
use Api\System\Library\Service\ImportService;
use Api\System\Library\Service\NotificationPushService;
use Api\System\Library\Service\AgentObservabilityService;
use Api\System\Library\Service\OpsService;
use Api\System\Library\Service\WebhookService;

final class OpsController extends BaseController
{
    private function isRoot(): bool
    {
        $auth = $this->user();
        if (!$auth || !isset($auth['user'])) {
            return false;
        }
        $rawUser = (array)$auth['user'];
        if ((bool)($rawUser['is_root'] ?? false)) {
            return true;
        }
        $actor = $this->organizationScopedActor($rawUser);
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }
        $roles = is_array($actor['roles'] ?? null) ? $actor['roles'] : [];
        $normalizedRoles = array_values(array_unique(array_filter(array_map(
            static function (mixed $role): string {
                if (is_array($role)) {
                    $role = $role['code'] ?? $role['public_id'] ?? $role['name'] ?? '';
                }
                return strtolower(str_replace('-', '_', trim(is_scalar($role) ? (string)$role : '')));
            },
            $roles
        ), static fn(string $role): bool => $role !== '')));
        return array_intersect($normalizedRoles, ['super_admin', 'super_administrator', 'root']) !== [];
    }

    public function system(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var OpsService $service */
        $service = $this->container->get('service.ops');
        $payload = $service->system();

        // Zero-path-leak writability checks for critical runtime subdirectories.
        $storageBase = trim((string)(getenv('CRM_STORAGE_BASE') ?: ''));
        if ($storageBase === '') {
            $storageBase = dirname(__DIR__, 3) . '/storage_api';
        }
        $storageHealth = [];
        foreach (['locks', 'webhook_dedup', 'temp', 'logs'] as $sub) {
            $dir = rtrim($storageBase, '/\\') . '/' . $sub;
            $storageHealth[$sub . '_writable'] = is_dir($dir) && is_writable($dir);
        }
        $payload['storage_health'] = $storageHealth;

        // Fast O(1) metadata estimate of swarm/agent table growth (MySQL only).
        $tableHealth = [];
        try {
            $pdo = $this->container->get('db.pdo');
            if ((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $watched = ['agent_swarm_events', 'mcp_action_ledger', 'agent_memory', 'agent_leases', 'mcp_concurrency_leases', 'agent_handoffs', 'agent_experience', 'swarm_decisions'];
                $ph = implode(',', array_fill(0, count($watched), '?'));
                $stmt = $pdo->prepare(
                    "SELECT TABLE_NAME, TABLE_ROWS, (DATA_LENGTH + INDEX_LENGTH) AS size_bytes
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$ph})"
                );
                $stmt->execute($watched);
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                    $name = (string)($row['TABLE_NAME'] ?? '');
                    if ($name !== '') {
                        $tableHealth[$name] = [
                            'rows_est' => (int)($row['TABLE_ROWS'] ?? 0),
                            'size_bytes' => (int)($row['size_bytes'] ?? 0),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[OpsController::system] table health check failed: ' . $e->getMessage());
        }
        $payload['swarm_table_health'] = $tableHealth;

        return $this->success('OPS_SYSTEM', $this->t('admin/messages.ops_system'), $payload);
    }

    public function runJobs(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        $input = $this->request()->allInput();
        $limit = max(1, min(100, (int)($input['limit'] ?? 10)));

        /** @var ImportService $imports */
        $imports = $this->container->get('service.import');
        /** @var ExportService $exports */
        $exports = $this->container->get('service.export');
        /** @var NotificationPushService $push */
        $push = $this->container->get('service.notification_push');
        /** @var WebhookService $webhooks */
        $webhooks = $this->container->get('service.webhook');

        $importResult = $imports->runQueued($limit);
        $exportResult = $exports->runQueued($limit);
        $pushResult = $push->runQueued($limit);
        $webhookResult = $webhooks->runQueued($limit);
        $moduleJobs = new ModuleJobDispatcher($this->container->get('db.pdo'));
        $moduleJobs->ensureTable((string)$this->container->get('db.pdo')->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $moduleJobResult = $moduleJobs->runBatch(min(5, $limit), 8.0);

        return $this->success('OPS_JOBS_RUN', $this->t('admin/messages.ops_system'), [
            'import' => $importResult,
            'export' => $exportResult,
            'push' => $pushResult,
            'webhook' => $webhookResult,
            'module_jobs' => $moduleJobResult,
            'limit' => $limit,
            'generated_at' => gmdate('c'),
        ]);
    }

    /**
     * Maximum age of the last web-cron heartbeat before the cron is considered
     * stale ("silent"). Overridable via the 'cron.stale_threshold_minutes'
     * system setting; falls back to 60 minutes.
     */
    private const CRON_STALE_THRESHOLD_MINUTES_DEFAULT = 60;

    public function cronTasks(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        try {
            $pdo = $this->container->get('db.pdo');
            $scheduler = new ModuleCronScheduler($pdo);

            $dbTasks = $scheduler->getTasks();
            $moduleJobs = new ModuleJobDispatcher($pdo);
            $moduleJobs->ensureTable((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
            $moduleJobHealth = $moduleJobs->getHealth();

            // Drop internal-only columns before returning.
            $tasks = array_map(static function (array $row): array {
                unset($row['handler_class'], $row['handler_method']);
                return $row;
            }, $dbTasks);

            // Read the web-cron heartbeat.
            $heartbeat = null;
            try {
                $stmt = $pdo->prepare("SELECT value FROM settings WHERE scope = 'system' AND name = 'cron.last_web_run_at' ORDER BY updated_at DESC LIMIT 1");
                $stmt->execute();
                $raw = $stmt->fetchColumn();
                if ($raw !== false && is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $heartbeat = $decoded;
                    }
                }
            } catch (\Throwable $e) {
                // Settings table may not exist yet on a fresh install.
            }

            // Determine stale threshold from settings, fall back to default.
            $thresholdMinutes = self::CRON_STALE_THRESHOLD_MINUTES_DEFAULT;
            try {
                $tStmt = $pdo->prepare("SELECT value FROM settings WHERE scope = 'system' AND name = 'cron.stale_threshold_minutes' ORDER BY updated_at DESC LIMIT 1");
                $tStmt->execute();
                $tRaw = $tStmt->fetchColumn();
                if ($tRaw !== false && is_string($tRaw)) {
                    $tDecoded = json_decode($tRaw, true);
                    if (is_int($tDecoded) && $tDecoded > 0) {
                        $thresholdMinutes = $tDecoded;
                    }
                }
            } catch (\Throwable $e) {
                // Use default.
            }

            // Compute the stale flag.
            $stale = true;
            if ($heartbeat !== null && isset($heartbeat['ts_utc'])) {
                $lastTs = (int)$heartbeat['ts_utc'];
                $elapsed = time() - $lastTs;
                $stale = $elapsed > ($thresholdMinutes * 60);
            }

            return $this->success('OPS_CRON_TASKS', $this->t('admin/messages.ops_system'), [
                'tasks' => $tasks,
                'module_jobs' => $moduleJobHealth,
                'cron_heartbeat' => $heartbeat,
                'stale' => $stale,
                'stale_threshold_minutes' => $thresholdMinutes,
            ]);
        } catch (\Throwable $e) {
            AppLog::error('[OpsController::cronTasks] ' . $e->getMessage());
            // Tables may be missing on a fresh install — return empty, not 500.
            return $this->success('OPS_CRON_TASKS', $this->t('admin/messages.ops_system'), [
                'tasks' => [],
                'module_jobs' => ['pending' => 0, 'running' => 0, 'completed' => 0, 'failed' => 0, 'paused_legacy' => 0, 'paused_module' => 0],
                'cron_heartbeat' => null,
                'stale' => true,
                'stale_threshold_minutes' => self::CRON_STALE_THRESHOLD_MINUTES_DEFAULT,
            ]);
        }
    }

    public function cronExecutions(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        try {
            $input = $this->request()->allInput();
            $module = !empty($input['module']) ? trim((string)$input['module']) : null;
            $task = !empty($input['task']) ? trim((string)$input['task']) : null;
            $status = !empty($input['status']) ? trim((string)$input['status']) : null;
            $limit = max(1, min(200, (int)($input['limit'] ?? 50)));

            $pdo = $this->container->get('db.pdo');

            $where = [];
            $params = [];

            if ($module !== null) {
                $where[] = 'module_name = :module';
                $params['module'] = $module;
            }
            if ($task !== null) {
                $where[] = 'task_name = :task';
                $params['task'] = $task;
            }
            if ($status !== null) {
                $where[] = 'status = :status';
                $params['status'] = $status;
            }

            $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
            $params['limit'] = $limit;

            $stmt = $pdo->prepare("SELECT id, module_name, task_name, started_at, finished_at, duration_ms, status, output, error_message, pid, created_at FROM module_task_executions {$whereClause} ORDER BY started_at DESC LIMIT :limit");
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value, $key === 'limit' ? \PDO::PARAM_INT : \PDO::PARAM_STR);
            }
            $stmt->execute();
            $executions = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            return $this->success('OPS_CRON_EXECUTIONS', $this->t('admin/messages.ops_system'), [
                'executions' => $executions,
            ]);
        } catch (\Throwable $e) {
            AppLog::error('[OpsController::cronExecutions] ' . $e->getMessage());
            return $this->success('OPS_CRON_EXECUTIONS', $this->t('admin/messages.ops_system'), [
                'executions' => [],
            ]);
        }
    }

    public function cronRunDue(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        try {
            $pdo = $this->container->get('db.pdo');
            $scheduler = new ModuleCronScheduler($pdo);

            // Ensure tables + indexes exist (idempotent).
            $dbConfig = $this->container->get('config')?->get('database.connections.' . ($this->container->get('config')?->get('database.default') ?: 'sqlite'));
            $driver = (string)($dbConfig['driver'] ?? 'sqlite');
            $scheduler->ensureTables($driver);

            $result = $scheduler->run();
            $moduleJobs = new ModuleJobDispatcher($pdo);
            $moduleJobs->ensureTable($driver);
            $moduleJobResult = $moduleJobs->runBatch(5, 8.0);

            return $this->success('OPS_CRON_RUN_DUE', $this->t('admin/messages.ops_system'), [
                'executed' => (int)($result['executed'] ?? 0),
                'failed' => (int)($result['failed'] ?? 0),
                'results' => $result['results'] ?? [],
                'module_jobs' => $moduleJobResult,
                'generated_at' => gmdate('c'),
            ]);
        } catch (\Throwable $e) {
            AppLog::error('[OpsController::cronRunDue] ' . $e->getMessage());
            return $this->error('OPS_CRON_RUN_FAILED', $e->getMessage(), 500);
        }
    }

    public function metrics(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->isRoot()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var OpsService $service */
        $service = $this->container->get('service.ops');
        $payload = $service->metrics();

        return $this->success('OPS_METRICS', $this->t('admin/messages.ops_system'), $payload);
    }

    public function observability(): \Api\System\Library\Http\JsonResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->canViewObservability()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $input = $this->request()->allInput();
        $hours = isset($input['hours']) && is_numeric($input['hours']) ? (int)$input['hours'] : 24;
        $actor = $this->organizationScopedActor((array)($this->user()['user'] ?? []));
        $payload = $this->observabilityService()->dashboard($actor, $hours);
        return $this->success('OPS_OBSERVABILITY', $this->t('admin/messages.ops_system'), $payload);
    }

    public function exportObservability(): \Api\System\Library\Http\JsonResponse|\Api\System\Library\Http\RawDownloadResponse
    {
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }
        if (!$this->canViewObservability()) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $input = $this->request()->allInput();
        $actor = $this->organizationScopedActor((array)($this->user()['user'] ?? []));
        $result = $this->observabilityService()->export($actor, $input);
        if (isset($result['error'])) {
            $code = (string)$result['error'];
            return $this->error($code, $this->t('common/messages.validation_error'), 422);
        }
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($result['filename'] ?? 'telemetry.json')) ?: 'telemetry.json';
        return new \Api\System\Library\Http\RawDownloadResponse(
            (string)($result['content'] ?? ''),
            200,
            [
                'Content-Type' => (string)($result['content_type'] ?? 'application/octet-stream'),
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-store',
            ]
        );
    }

    private function canViewObservability(): bool
    {
        if ($this->isRoot()) {
            return true;
        }
        $auth = $this->user();
        if (!$auth || !isset($auth['user'])) {
            return false;
        }
        if (!$this->container->has('service.authz')) {
            return false;
        }
        $authz = $this->container->get('service.authz');
        if (!is_object($authz) || !method_exists($authz, 'hasAnyPermissions')) {
            return false;
        }
        return (bool)$authz->hasAnyPermissions((array)$auth['user'], ['logs.view', 'settings.manage']);
    }

    private function observabilityService(): AgentObservabilityService
    {
        if ($this->container->has('service.agent_observability')) {
            $service = $this->container->get('service.agent_observability');
            if ($service instanceof AgentObservabilityService) {
                return $service;
            }
        }
        $pdo = $this->container->get('db.pdo');
        $settings = $this->container->has('service.setting') ? $this->container->get('service.setting') : null;
        return new AgentObservabilityService(
            $pdo,
            new \Api\System\Library\Service\McpLedgerService($pdo),
            $settings instanceof \Api\System\Library\Service\SettingService ? $settings : null
        );
    }
}
