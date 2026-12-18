<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Durable ledger of MCP tool invocations for audit, observability and
 * anomaly detection. Stores only metadata and SHA-256 hashes of arguments;
 * raw arguments and secrets never reach this table.
 */
final class McpLedgerService
{
    public const DEFAULT_RETENTION_DAYS = 30;
    public const MAX_FILTER_LIMIT = 100;
    private const MAX_METRICS_ROWS = 10000;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Persist one row per tool call from the safe MCP request audit summary.
     *
     * @param array<string,mixed> $mcpAudit
     * @param array<string,mixed> $context request_id, correlation_id, duration_ms, auth
     * @return int inserted rows
     */
    public function recordRequest(array $mcpAudit, array $context): int
    {
        $calls = is_array($mcpAudit['calls'] ?? null) ? $mcpAudit['calls'] : [];
        if ($calls === []) {
            return 0;
        }
        $now = gmdate('Y-m-d H:i:s');
        $rows = [];
        foreach (array_slice($calls, 0, 20) as $call) {
            if (!is_array($call)) {
                continue;
            }
            $tool = trim((string)($call['tool'] ?? ''));
            if ($tool === '') {
                continue;
            }
            $isError = !empty($call['is_error']);
            $rows[] = [
                'public_id' => 'mcp_ledger_' . bin2hex(random_bytes(8)),
                'request_id' => $this->str($context['request_id'] ?? null, 64),
                'correlation_id' => $this->str($context['correlation_id'] ?? null, 64),
                'actor_public_id' => $this->str($context['actor_public_id'] ?? null, 64),
                'credential_public_id' => $this->str($context['credential_public_id'] ?? null, 80),
                'organization_public_id' => $this->str($context['organization_public_id'] ?? null, 64),
                'oauth_client_id' => $this->str($context['oauth_client_id'] ?? null, 128),
                'transport' => $this->str($context['transport'] ?? null, 32),
                'tool' => $this->str($tool, 128) ?? '',
                'action' => $this->str($call['action'] ?? null, 64),
                'method' => $this->str($call['method'] ?? 'tools/call', 64) ?? 'tools/call',
                'arguments_sha256' => $this->hashOrNull($call['arguments_sha256'] ?? null),
                'status' => $isError ? 'error' : 'ok',
                'is_error' => $isError ? 1 : 0,
                'result_code' => $this->str($call['result_code'] ?? null, 64),
                'error_code' => $this->str($call['error_code'] ?? null, 64),
                'dry_run' => !empty($call['dry_run']) ? 1 : 0,
                'approval_public_id' => $this->str($call['approval_public_id'] ?? null, 64),
                'duration_ms' => max(0, min(3600000, (int)($context['duration_ms'] ?? 0))),
                'created_at' => $now,
            ];
        }
        if ($rows === []) {
            return 0;
        }

        $inserted = 0;
        try {
            $ownTransaction = !$this->pdo->inTransaction();
            if ($ownTransaction) {
                $this->pdo->beginTransaction();
            }
            $stmt = $this->pdo->prepare(
                'INSERT INTO mcp_action_ledger
                 (public_id, request_id, correlation_id, actor_public_id, credential_public_id, organization_public_id,
                  oauth_client_id, transport, tool, action, method, arguments_sha256, status, is_error, result_code,
                  error_code, dry_run, approval_public_id, duration_ms, created_at)
                 VALUES (:public_id, :request_id, :correlation_id, :actor_public_id, :credential_public_id, :organization_public_id,
                  :oauth_client_id, :transport, :tool, :action, :method, :arguments_sha256, :status, :is_error, :result_code,
                  :error_code, :dry_run, :approval_public_id, :duration_ms, :created_at)'
            );
            foreach ($rows as $row) {
                $stmt->execute([
                    ':public_id' => $row['public_id'],
                    ':request_id' => $row['request_id'],
                    ':correlation_id' => $row['correlation_id'],
                    ':actor_public_id' => $row['actor_public_id'],
                    ':credential_public_id' => $row['credential_public_id'],
                    ':organization_public_id' => $row['organization_public_id'],
                    ':oauth_client_id' => $row['oauth_client_id'],
                    ':transport' => $row['transport'],
                    ':tool' => $row['tool'],
                    ':action' => $row['action'],
                    ':method' => $row['method'],
                    ':arguments_sha256' => $row['arguments_sha256'],
                    ':status' => $row['status'],
                    ':is_error' => $row['is_error'],
                    ':result_code' => $row['result_code'],
                    ':error_code' => $row['error_code'],
                    ':dry_run' => $row['dry_run'],
                    ':approval_public_id' => $row['approval_public_id'],
                    ':duration_ms' => $row['duration_ms'],
                    ':created_at' => $row['created_at'],
                ]);
                $inserted++;
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable) {
            try {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return 0;
        }

        if (random_int(1, 200) === 1) {
            try {
                $this->prune($this->retentionDays());
            } catch (Throwable) {
            }
        }

        return $inserted;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function listActivity(array $filters = []): array
    {
        $limit = max(1, min(self::MAX_FILTER_LIMIT, (int)($filters['limit'] ?? 50)));
        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $where = [];
        $params = [];
        $tool = $this->str($filters['tool'] ?? null, 128);
        if ($tool !== null) {
            $where[] = 'tool = :tool';
            $params[':tool'] = $tool;
        }
        $actor = $this->str($filters['actor_public_id'] ?? null, 64);
        if ($actor !== null) {
            $where[] = 'actor_public_id = :actor_public_id';
            $params[':actor_public_id'] = $actor;
        }
        $org = $this->str($filters['organization_public_id'] ?? null, 64);
        if ($org !== null) {
            $where[] = 'organization_public_id = :organization_public_id';
            $params[':organization_public_id'] = $org;
        }
        $status = strtolower(trim((string)($filters['status'] ?? '')));
        if (in_array($status, ['ok', 'error'], true)) {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
        $resultCode = $this->str($filters['result_code'] ?? null, 64);
        if ($resultCode !== null) {
            $where[] = 'result_code = :result_code';
            $params[':result_code'] = $resultCode;
        }
        $from = $this->dateFilter($filters['from'] ?? null);
        if ($from !== null) {
            $where[] = 'created_at >= :from';
            $params[':from'] = $from;
        }
        $to = $this->dateFilter($filters['to'] ?? null, true);
        if ($to !== null) {
            $where[] = 'created_at <= :to';
            $params[':to'] = $to;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        try {
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM mcp_action_ledger' . $whereSql);
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();

            $sql = 'SELECT public_id, request_id, correlation_id, actor_public_id, credential_public_id,
                           organization_public_id, oauth_client_id, transport, tool, action, method,
                           arguments_sha256, status, is_error, result_code, error_code, dry_run,
                           approval_public_id, duration_ms, created_at
                    FROM mcp_action_ledger' . $whereSql . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'table_exists' => false];
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'public_id' => (string)$row['public_id'],
                'request_id' => $row['request_id'],
                'correlation_id' => $row['correlation_id'],
                'actor_public_id' => $row['actor_public_id'],
                'credential_public_id' => $row['credential_public_id'],
                'organization_public_id' => $row['organization_public_id'],
                'oauth_client_id' => $row['oauth_client_id'],
                'transport' => $row['transport'],
                'tool' => (string)$row['tool'],
                'action' => $row['action'],
                'method' => (string)$row['method'],
                'arguments_sha256' => $row['arguments_sha256'],
                'status' => (string)$row['status'],
                'is_error' => (bool)$row['is_error'],
                'result_code' => $row['result_code'],
                'error_code' => $row['error_code'],
                'dry_run' => (bool)$row['dry_run'],
                'approval_public_id' => $row['approval_public_id'],
                'duration_ms' => (int)$row['duration_ms'],
                'created_at' => (string)$row['created_at'],
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'table_exists' => true,
        ];
    }

    /** @return array<string,mixed> */
    public function metrics(int $hours = 24, ?string $organizationPublicId = null): array
    {
        $hours = max(1, min(168, $hours));
        $result = $this->metricsWindow($hours * 3600, $organizationPublicId);
        $result['window_hours'] = $hours;
        return $result;
    }

    /**
     * Metrics for an arbitrary short window (used by anomaly alerting and
     * workspace-scoped observability dashboards).
     *
     * @return array<string,mixed>
     */
    public function metricsWindow(int $seconds, ?string $organizationPublicId = null, bool $summaryOnly = false): array
    {
        $seconds = max(60, min(604800, $seconds));
        $since = gmdate('Y-m-d H:i:s', time() - $seconds);
        $empty = [
            'table_exists' => false,
            'window_seconds' => $seconds,
            'calls' => 0,
            'errors' => 0,
            'error_rate' => 0.0,
            'rate_limited' => 0,
            'concurrency_limited' => 0,
            'approvals' => 0,
            'dry_runs' => 0,
            'avg_duration_ms' => 0,
            'p95_duration_ms' => 0,
            'top_tools' => [],
            'recent_errors' => [],
        ];

        $scopeSql = '';
        $scopeParams = [];
        if ($organizationPublicId !== null) {
            $scopeSql = ' AND organization_public_id = :scope_org';
            $scopeParams[':scope_org'] = $organizationPublicId;
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) AS calls,
                        SUM(CASE WHEN is_error = 1 THEN 1 ELSE 0 END) AS errors,
                        SUM(CASE WHEN result_code = :rate_code THEN 1 ELSE 0 END) AS rate_limited,
                        SUM(CASE WHEN result_code = :concurrency_code THEN 1 ELSE 0 END) AS concurrency_limited,
                        SUM(CASE WHEN approval_public_id IS NOT NULL THEN 1 ELSE 0 END) AS approvals,
                        SUM(CASE WHEN result_code = :conflict OR error_code = :error_conflict THEN 1 ELSE 0 END) AS row_conflicts,
                        SUM(CASE WHEN dry_run = 1 THEN 1 ELSE 0 END) AS dry_runs
                 FROM mcp_action_ledger WHERE created_at >= :since' . $scopeSql
            );
            $stmt->execute(array_merge([
                ':conflict' => 'ROW_VERSION_CONFLICT',
                ':error_conflict' => 'ROW_VERSION_CONFLICT',
                ':rate_code' => 'RATE_LIMITED',
                ':concurrency_code' => 'CONCURRENCY_LIMITED',
                ':since' => $since,
            ], $scopeParams));
            $agg = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $calls = (int)($agg['calls'] ?? 0);
            $errors = (int)($agg['errors'] ?? 0);

            if ($summaryOnly) {
                return ['table_exists' => true] + array_map('intval', $agg);
            }

            $durStmt = $this->pdo->prepare('SELECT duration_ms FROM mcp_action_ledger WHERE created_at >= :since' . $scopeSql . ' ORDER BY id DESC LIMIT ' . self::MAX_METRICS_ROWS);
            $durStmt->execute(array_merge([':since' => $since], $scopeParams));
            $durations = array_map('intval', $durStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $avg = $durations !== [] ? (int)round(array_sum($durations) / count($durations)) : 0;
            sort($durations);
            $p95 = 0;
            if ($durations !== []) {
                $index = (int)ceil(count($durations) * 0.95) - 1;
                $p95 = $durations[max(0, min(count($durations) - 1, $index))];
            }

            $topStmt = $this->pdo->prepare(
                'SELECT tool, COUNT(*) AS call_count, SUM(CASE WHEN is_error = 1 THEN 1 ELSE 0 END) AS error_count
                 FROM mcp_action_ledger WHERE created_at >= :since' . $scopeSql . '
                 GROUP BY tool ORDER BY call_count DESC LIMIT 10'
            );
            $topStmt->execute(array_merge([':since' => $since], $scopeParams));
            $topTools = [];
            foreach ($topStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $topTools[] = [
                    'tool' => (string)$row['tool'],
                    'calls' => (int)$row['call_count'],
                    'errors' => (int)$row['error_count'],
                ];
            }

            $recentStmt = $this->pdo->prepare(
                'SELECT public_id, request_id, tool, action, result_code, error_code, duration_ms, created_at
                 FROM mcp_action_ledger WHERE created_at >= :since AND is_error = 1' . $scopeSql . '
                 ORDER BY id DESC LIMIT 10'
            );
            $recentStmt->execute(array_merge([':since' => $since], $scopeParams));
            $recentErrors = [];
            foreach ($recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $recentErrors[] = [
                    'public_id' => (string)$row['public_id'],
                    'request_id' => $row['request_id'],
                    'tool' => (string)$row['tool'],
                    'action' => $row['action'],
                    'result_code' => $row['result_code'],
                    'error_code' => $row['error_code'],
                    'duration_ms' => (int)$row['duration_ms'],
                    'created_at' => (string)$row['created_at'],
                ];
            }

            return array_merge($empty, [
                'table_exists' => true,
                'calls' => $calls,
                'errors' => $errors,
                'error_rate' => $calls > 0 ? round($errors / $calls, 4) : 0.0,
                'rate_limited' => (int)($agg['rate_limited'] ?? 0),
                'concurrency_limited' => (int)($agg['concurrency_limited'] ?? 0),
                'approvals' => (int)($agg['approvals'] ?? 0),
                'dry_runs' => (int)($agg['dry_runs'] ?? 0),
                'avg_duration_ms' => $avg,
                'p95_duration_ms' => $p95,
                'top_tools' => $topTools,
                'recent_errors' => $recentErrors,
            ]);
        } catch (Throwable) {
            return $empty;
        }
    }

    public function prune(int $retentionDays): int
    {
        $days = max(1, min(365, $retentionDays));
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($days * 86400));
        try {
            $stmt = $this->pdo->prepare('DELETE FROM mcp_action_ledger WHERE created_at < :cutoff');
            $stmt->execute([':cutoff' => $cutoff]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }

    public function retentionDays(): int
    {
        $raw = getenv('CRM_MCP_LEDGER_RETENTION_DAYS');
        if ($raw === false || trim((string)$raw) === '') {
            return self::DEFAULT_RETENTION_DAYS;
        }
        return max(1, min(365, (int)$raw));
    }

    private function str(mixed $value, int $max): ?string
    {
        if ($value === null || !is_scalar($value) || is_bool($value)) {
            return null;
        }
        $trimmed = trim((string)$value);
        if ($trimmed === '') {
            return null;
        }
        return mb_substr($trimmed, 0, $max);
    }

    private function hashOrNull(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/\A[a-f0-9]{64}\z/', $value) !== 1) {
            return null;
        }
        return $value;
    }

    private function dateFilter(mixed $value, bool $endOfDay = false): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1) {
            return $value . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
        }
        if (preg_match('/\A\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?\z/', $value) === 1) {
            return str_replace('T', ' ', $value);
        }
        $ts = strtotime($value);
        return $ts !== false ? gmdate('Y-m-d H:i:s', $ts) : null;
    }
}
