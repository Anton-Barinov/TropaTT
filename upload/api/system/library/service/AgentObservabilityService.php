<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Workspace- and actor-scoped observability dashboard for MCP/agent activity:
 * runs, conflicts, AI token spend and bounded telemetry exports.
 *
 * The service only reads safe metadata tables (mcp_action_ledger,
 * request_logs, ai_usage_logs, mcp_tasks) and never returns prompts, raw
 * arguments, credentials or secrets. Root actors see all workspaces; other
 * actors are scoped to their active workspace (or their own REST requests).
 */
final class AgentObservabilityService
{
    private const DEFAULT_PRICE_PER_1K_USD = 0.0012;
    private const MAX_ROWS = 10000;
    private const MAX_EXPORT_LIMIT = 1000;

    public function __construct(
        private readonly PDO $pdo,
        private readonly McpLedgerService $ledger,
        private readonly ?SettingService $settings = null
    ) {
    }

    /** @return array<string,mixed> */
    public function dashboard(array $actor, int $hours = 24): array
    {
        $hours = max(1, min(168, $hours));
        $seconds = $hours * 3600;
        $now = time();
        $since = gmdate('Y-m-d H:i:s', $now - $seconds);
        $scope = $this->scope($actor);
        $mcp = $this->ledger->metrics($hours, $scope['ledger_org']);
        $conflicts = $this->conflicts($since, $scope, (int)($mcp['calls'] ?? 0));

        return [
            'generated_at' => gmdate('c', $now),
            'window' => [
                'hours' => $hours,
                'from' => $since,
                'to' => gmdate('Y-m-d H:i:s', $now),
            ],
            'scope' => [
                'root' => $scope['is_root'],
                'organization_public_id' => $scope['organization_public_id'],
                'actor_public_id' => $scope['actor_public_id'],
            ],
            'mcp' => $mcp,
            'runs' => $this->runs($since, $scope),
            'async_tasks' => $this->asyncTasks($since, $scope),
            'conflicts' => $conflicts,
            'cost' => $this->cost($since, $scope),
        ];
    }

    /**
     * Bounded telemetry export for JSON or CSV download.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function export(array $actor, array $filters = []): array
    {
        $hours = max(1, min(168, (int)($filters['hours'] ?? 24)));
        $format = strtolower(trim((string)($filters['format'] ?? 'json')));
        if ($format === 'otlp_traces') {
            return $this->traceExport($this->scope($actor), $hours, max(1, min(self::MAX_EXPORT_LIMIT, (int)($filters['limit'] ?? 200))));
        }
        if (in_array($format, ['prometheus', 'otlp'], true)) {
            if (($filters['section'] ?? 'all') !== 'all') {
                return ['error' => 'INVALID_TELEMETRY_SECTION'];
            }
            return $this->metricExport($this->scope($actor), $format, $hours);
        }
        if (!in_array($format, ['json', 'csv'], true)) {
            return ['error' => 'INVALID_TELEMETRY_FORMAT'];
        }
        $section = strtolower(trim((string)($filters['section'] ?? ($format === 'csv' ? 'mcp_ledger' : 'all'))));
        $allowed = $format === 'csv'
            ? ['mcp_ledger', 'ai_usage', 'runs', 'conflicts']
            : ['all', 'mcp_ledger', 'ai_usage', 'runs', 'conflicts'];
        if (!in_array($section, $allowed, true)) {
            return ['error' => 'INVALID_TELEMETRY_SECTION'];
        }
        $limit = max(1, min(self::MAX_EXPORT_LIMIT, (int)($filters['limit'] ?? 200)));
        $seconds = $hours * 3600;
        $now = time();
        $since = gmdate('Y-m-d H:i:s', $now - $seconds);
        $scope = $this->scope($actor);
        $stamp = gmdate('Ymd-His', $now);
        $dashboard = $this->dashboard($actor, $hours);

        if ($format === 'json') {
            $payload = [
                'generated_at' => gmdate('c', $now),
                'format' => 'json',
                'window_hours' => $hours,
                'scope' => [
                    'root' => $scope['is_root'],
                    'organization_public_id' => $scope['organization_public_id'],
                    'actor_public_id' => $scope['actor_public_id'],
                ],
                'dashboard' => $dashboard,
            ];
            if ($section === 'all') {
                foreach (['mcp_ledger', 'ai_usage', 'runs', 'conflicts'] as $part) {
                    $payload[$part] = $this->exportRows($part, $since, $scope, $limit);
                }
            } else {
                $payload[$section] = $this->exportRows($section, $since, $scope, $limit);
            }
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                return ['error' => 'TELEMETRY_EXPORT_FAILED'];
            }
            return [
                'format' => 'json',
                'content_type' => 'application/json; charset=utf-8',
                'filename' => 'tropatt-telemetry-' . $stamp . '.json',
                'size_bytes' => strlen($encoded),
                'content' => $encoded,
            ];
        }

        $rows = $this->exportRows($section, $since, $scope, $limit);
        [$headers, $csvRows] = $this->csvRows($section, $rows);
        $csv = $this->buildCsv($headers, $csvRows);
        return [
            'format' => 'csv',
            'content_type' => 'text/csv; charset=utf-8',
            'filename' => 'tropatt-telemetry-' . $section . '-' . $stamp . '.csv',
            'size_bytes' => strlen($csv),
            'content' => $csv,
        ];
    }

    /**
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function metricExport(array $scope, string $format, int $hours): array
    {
        $now = time();
        $mcp = $this->ledger->metricsWindow($hours * 3600, $scope['ledger_org'], true);
        $ai = $this->cost(gmdate('Y-m-d H:i:s', $now - $hours * 3600), $scope, true);
        $values = [
            'window_seconds' => $hours * 3600,
            'mcp_available' => (int)$mcp['table_exists'],
            'ai_available' => (int)$ai['table_exists'],
        ];
        foreach (['mcp' => [$mcp, ['calls', 'errors', 'row_conflicts', 'approvals', 'dry_runs', 'rate_limited', 'concurrency_limited']],
                  'ai' => [$ai, ['requests', 'errors', 'total_tokens', 'estimated_cost_usd']]] as $domain => [$data, $keys]) {
            if ($data['table_exists']) {
                foreach ($keys as $key) {
                    $values[$domain . '_' . $key] = $data[$key];
                }
            }
        }
        $content = '';
        $metrics = [];
        foreach ($values as $suffix => $value) {
            $name = 'tropatt_' . $suffix;
            if ($format === 'prometheus') {
                $content .= "# TYPE {$name} gauge\n{$name} {$value}\n";
            } else {
                $metrics[] = ['name' => $name, 'gauge' => ['dataPoints' => [[
                    'timeUnixNano' => $now . '000000000', 'asDouble' => (float)$value,
                ]]]];
            }
        }
        if ($format === 'otlp') {
            $content = json_encode(['resourceMetrics' => [['scopeMetrics' => [[
                'scope' => ['name' => 'tropatt.crm'], 'metrics' => $metrics,
            ]]]]], JSON_THROW_ON_ERROR);
        }
        return [
            'format' => $format,
            'filename' => $format === 'otlp' ? 'metrics.otlp.json' : 'metrics.prom',
            'content_type' => $format === 'otlp' ? 'application/json' : 'text/plain; version=0.0.4; charset=utf-8',
            'content' => $content,
            'size_bytes' => strlen($content),
        ];
    }

    /**
     * Bounded OTLP trace span export with trace/parent/operation IDs, timing,
     * outcome, and duration — strictly tenant-scoped and free of user text.
     *
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function traceExport(array $scope, int $hours, int $limit): array
    {
        $now = time();
        $since = gmdate('Y-m-d H:i:s', $now - $hours * 3600);
        $ledgerScope = $this->ledgerScope($scope, 'organization_public_id');
        $scopeSql = (string)($ledgerScope['sql'] ?? '');
        $params = (array)($ledgerScope['params'] ?? []);
        $params[':since'] = $since;

        $rows = $this->fetchRows(
            'SELECT public_id, request_id, correlation_id, organization_public_id, tool_name, action_name, status, error_code, duration_ms, created_at '
            . 'FROM mcp_action_ledger WHERE created_at >= :since' . $scopeSql
            . ' ORDER BY id DESC LIMIT ' . $limit,
            $params
        ) ?? [];

        $spans = [];
        foreach ($rows as $row) {
            $corr = trim((string)($row['correlation_id'] ?? ''));
            $reqId = trim((string)($row['request_id'] ?? ''));
            $opId = trim((string)($row['public_id'] ?? ''));
            $traceSeed = $corr !== '' ? $corr : ($reqId !== '' ? $reqId : $opId);
            $traceId = substr(hash('sha256', $traceSeed), 0, 32);
            $spanId = substr(hash('sha256', $opId !== '' ? $opId : ($reqId . ':' . (string)($row['tool_name'] ?? ''))), 0, 16);
            $parentSpanId = $corr !== '' && $reqId !== '' ? substr(hash('sha256', $corr . ':' . $reqId), 0, 16) : '';

            $endTs = strtotime((string)($row['created_at'] ?? '') . ' UTC');
            if ($endTs === false) {
                $endTs = $now;
            }
            $durationMs = max(0, (int)($row['duration_ms'] ?? 0));
            $endNano = (string)$endTs . '000000000';
            $startNano = (string)max(0, ($endTs * 1000) - $durationMs) . '000000';
            $statusStr = strtolower(trim((string)($row['status'] ?? 'ok')));
            $isError = !in_array($statusStr, ['ok', 'success', 'completed'], true);

            $span = [
                'traceId' => $traceId,
                'spanId' => $spanId,
                'name' => (string)($row['tool_name'] ?? 'mcp.call'),
                'startTimeUnixNano' => $startNano,
                'endTimeUnixNano' => $endNano,
                'attributes' => [
                    ['key' => 'tropatt.operation_id', 'value' => ['stringValue' => $opId]],
                    ['key' => 'tropatt.request_id', 'value' => ['stringValue' => $reqId]],
                    ['key' => 'tropatt.correlation_id', 'value' => ['stringValue' => $corr]],
                    ['key' => 'tropatt.action', 'value' => ['stringValue' => (string)($row['action_name'] ?? '')]],
                    ['key' => 'tropatt.duration_ms', 'value' => ['intValue' => (string)$durationMs]],
                    ['key' => 'tropatt.outcome', 'value' => ['stringValue' => $statusStr]],
                ],
                'status' => ['code' => $isError ? 2 : 1],
            ];
            if ($parentSpanId !== '') {
                $span['parentSpanId'] = $parentSpanId;
            }
            $spans[] = $span;
        }

        try {
            $content = json_encode([
                'resourceSpans' => [[
                    'scopeSpans' => [[
                        'scope' => ['name' => 'tropatt.crm'],
                        'spans' => $spans,
                    ]],
                ]],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $content = '{"resourceSpans":[]}';
        }

        return [
            'format' => 'otlp_traces',
            'filename' => 'traces.otlp.json',
            'content_type' => 'application/json',
            'content' => $content,
            'size_bytes' => strlen($content),
            'span_count' => count($spans),
        ];
    }

    /**
     * Summarize AI usage and cost for a scope, deduplicating by operation_id,
     * separating currencies and retries, and never reporting missing tariffs as 0.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function taskCostSummary(array $actor, array $filters = []): array
    {
        $hours = max(1, min(168, (int)($filters['hours'] ?? 24)));
        $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);
        $scope = $this->scope($actor);
        $params = [':since' => $since];
        $scopeSql = '';
        if ($scope['ai_org_id'] === null) {
            // root
        } elseif ($scope['ai_org_id'] > 0) {
            $scopeSql = ' AND organization_id = :scope_org_id';
            $params[':scope_org_id'] = $scope['ai_org_id'];
        } else {
            $scopeSql = ' AND 1 = 0';
        }

        $rows = $this->fetchRows(
            'SELECT id, public_id, action_type, status, total_tokens, created_at FROM ai_usage_logs WHERE created_at >= :since'
            . $scopeSql . ' ORDER BY id ASC LIMIT ' . self::MAX_ROWS,
            $params
        );
        if ($rows === null) {
            return [
                'table_exists' => false,
                'unique_operations' => 0,
                'retry_operations' => 0,
                'total_tokens' => 0,
                'cost_known' => false,
                'estimated_cost_usd' => null,
                'currencies' => [],
            ];
        }

        if (array_key_exists('price_per_1k_usd', $filters)) {
            $rawPrice = $filters['price_per_1k_usd'];
            $price = is_numeric($rawPrice) ? (float)$rawPrice : 0.0;
        } else {
            $price = $this->pricePer1kTokens();
        }
        $rateKnown = $price > 0.0;
        $seen = [];
        $uniqueOps = 0;
        $retryOps = 0;
        $confirmedTokens = 0;
        $retryTokens = 0;

        foreach ($rows as $row) {
            $opKey = trim((string)($row['public_id'] ?? ''));
            if ($opKey === '') {
                $opKey = 'row_' . (string)($row['id'] ?? '');
            }
            $tokens = max(0, (int)($row['total_tokens'] ?? 0));
            $status = strtolower(trim((string)($row['status'] ?? 'ok')));
            $isSuccess = in_array($status, ['ok', 'success', 'completed'], true);

            if (isset($seen[$opKey])) {
                $retryOps++;
                $retryTokens += $tokens;
                continue;
            }
            $seen[$opKey] = true;
            $uniqueOps++;
            if ($isSuccess) {
                $confirmedTokens += $tokens;
            } else {
                $retryTokens += $tokens;
            }
        }

        $estimatedCost = $rateKnown ? $this->estimateCost($confirmedTokens, $price) : null;
        return [
            'table_exists' => true,
            'unique_operations' => $uniqueOps,
            'retry_operations' => $retryOps,
            'confirmed_tokens' => $confirmedTokens,
            'retry_tokens' => $retryTokens,
            'cost_known' => $rateKnown,
            'estimated_cost_usd' => $estimatedCost,
            'currencies' => $rateKnown ? ['USD' => $estimatedCost] : [],
        ];
    }

    private function scope(array $actor): array
    {
        $isRoot = (bool)($actor['is_root'] ?? false);
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $organizationPublicId = trim((string)($actor['organization_public_id'] ?? ''));
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        $none = '__scope_unavailable__';

        return [
            'is_root' => $isRoot,
            // null means global/unfiltered (root); a sentinel that matches no
            // real public id keeps fail-closed behavior for non-root actors
            // without a resolved workspace.
            'ledger_org' => $isRoot ? null : ($organizationPublicId !== '' ? $organizationPublicId : $none),
            'request_actor' => $isRoot ? null : ($actorPublicId !== '' ? $actorPublicId : $none),
            'ai_org_id' => $isRoot ? null : ($organizationId > 0 ? $organizationId : 0),
            'organization_public_id' => $isRoot ? null : ($organizationPublicId !== '' ? $organizationPublicId : null),
            'actor_public_id' => $actorPublicId !== '' ? $actorPublicId : null,
        ];
    }

    /**
     * @param array<int|string,mixed> $params
     * @return list<array<string,mixed>>|null null when the table/query fails
     */
    private function fetchRows(string $sql, array $params = []): ?array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return int|null null when the table/query fails */
    private function fetchInt(string $sql, array $params = []): ?int
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $value = $stmt->fetchColumn();
            return $value === false || $value === null ? 0 : (int)$value;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string,mixed> $scope */
    private function ledgerScope(array $scope, string $column = 'organization_public_id'): array
    {
        if ($scope['ledger_org'] === null) {
            return ['sql' => '', 'params' => []];
        }
        return ['sql' => ' AND ' . $column . ' = :scope_org', 'params' => [':scope_org' => (string)$scope['ledger_org']]];
    }

    /** @param array<string,mixed> $scope */
    private function requestScope(array $scope): array
    {
        if ($scope['request_actor'] === null) {
            return ['sql' => '', 'params' => []];
        }
        return ['sql' => ' AND user_public_id = :scope_actor', 'params' => [':scope_actor' => (string)$scope['request_actor']]];
    }

    /**
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function conflicts(string $since, array $scope, int $mcpCalls): array
    {
        $byCode = [];
        $ledgerScope = $this->ledgerScope($scope);
        $ledgerRows = $this->fetchRows(
            "SELECT COALESCE(NULLIF(result_code, ''), error_code) AS code, COUNT(*) AS cnt
             FROM mcp_action_ledger
             WHERE created_at >= :since
               AND (result_code LIKE '%CONFLICT%' OR result_code = 'ROW_VERSION_REQUIRED'
                    OR error_code LIKE '%CONFLICT%' OR error_code = 'ROW_VERSION_REQUIRED')"
            . $ledgerScope['sql'] . ' GROUP BY COALESCE(NULLIF(result_code, \'\'), error_code)',
            array_merge([':since' => $since], $ledgerScope['params'])
        );
        $mcpConflicts = 0;
        if ($ledgerRows !== null) {
            foreach ($ledgerRows as $row) {
                $code = trim((string)($row['code'] ?? ''));
                if ($code === '') {
                    $code = 'UNKNOWN_CONFLICT';
                }
                $count = (int)($row['cnt'] ?? 0);
                $mcpConflicts += $count;
                $byCode[$code] = ($byCode[$code] ?? 0) + $count;
            }
        }

        $restConflicts = 0;
        $requestScope = $this->requestScope($scope);
        $restRows = $this->fetchRows(
            "SELECT result_code, status_code, COUNT(*) AS cnt
             FROM request_logs
             WHERE created_at >= :since
               AND (status_code IN (409, 428) OR result_code LIKE '%CONFLICT%' OR result_code = 'ROW_VERSION_REQUIRED')"
            . $requestScope['sql'] . ' GROUP BY result_code, status_code',
            array_merge([':since' => $since], $requestScope['params'])
        );
        if ($restRows !== null) {
            foreach ($restRows as $row) {
                $code = trim((string)($row['result_code'] ?? ''));
                if ($code === '') {
                    $code = 'HTTP_' . (int)($row['status_code'] ?? 0);
                }
                $count = (int)($row['cnt'] ?? 0);
                $restConflicts += $count;
                $byCode[$code] = ($byCode[$code] ?? 0) + $count;
            }
        }
        arsort($byCode);

        $restRequests = $this->fetchInt(
            'SELECT COUNT(*) FROM request_logs WHERE created_at >= :since' . $requestScope['sql'],
            array_merge([':since' => $since], $requestScope['params'])
        );
        $restRequests = $restRequests ?? 0;
        $total = $mcpConflicts + $restConflicts;
        $attempts = $mcpCalls + $restRequests;

        return [
            'total' => $total,
            'mcp_conflicts' => $mcpConflicts,
            'rest_conflicts' => $restConflicts,
            'conflict_rate' => $attempts > 0 ? round($total / $attempts, 4) : 0.0,
            'by_code' => $byCode,
            'requests' => [
                'mcp_calls' => $mcpCalls,
                'rest_requests' => $restRequests,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function runs(string $since, array $scope): array
    {
        $ledgerScope = $this->ledgerScope($scope);
        $total = $this->fetchInt(
            'SELECT COUNT(DISTINCT request_id) FROM mcp_action_ledger
             WHERE created_at >= :since AND request_id IS NOT NULL AND request_id <> \'\'' . $ledgerScope['sql'],
            array_merge([':since' => $since], $ledgerScope['params'])
        );
        $rows = $this->fetchRows(
            'SELECT request_id, MAX(correlation_id) AS correlation_id, MAX(actor_public_id) AS actor_public_id,
                    MAX(organization_public_id) AS organization_public_id,
                    COUNT(*) AS run_calls,
                    SUM(CASE WHEN is_error = 1 THEN 1 ELSE 0 END) AS run_errors,
                    SUM(duration_ms) AS duration_ms,
                    MIN(created_at) AS started_at, MAX(created_at) AS finished_at,
                    GROUP_CONCAT(tool) AS tools_raw
             FROM mcp_action_ledger
             WHERE created_at >= :since AND request_id IS NOT NULL AND request_id <> \'\'' . $ledgerScope['sql'] . '
             GROUP BY request_id ORDER BY MAX(id) DESC LIMIT 20',
            array_merge([':since' => $since], $ledgerScope['params'])
        ) ?? [];
        $items = [];
        foreach ($rows as $row) {
            $tools = [];
            foreach (explode(',', (string)($row['tools_raw'] ?? '')) as $tool) {
                $tool = trim($tool);
                if ($tool !== '' && !in_array($tool, $tools, true)) {
                    $tools[] = $tool;
                }
                if (count($tools) >= 20) {
                    break;
                }
            }
            $items[] = [
                'request_id' => (string)($row['request_id'] ?? ''),
                'correlation_id' => ($row['correlation_id'] ?? null) !== null ? (string)$row['correlation_id'] : null,
                'actor_public_id' => ($row['actor_public_id'] ?? null) !== null ? (string)$row['actor_public_id'] : null,
                'organization_public_id' => ($row['organization_public_id'] ?? null) !== null ? (string)$row['organization_public_id'] : null,
                'calls' => (int)($row['run_calls'] ?? 0),
                'errors' => (int)($row['run_errors'] ?? 0),
                'duration_ms' => (int)($row['duration_ms'] ?? 0),
                'started_at' => (string)($row['started_at'] ?? ''),
                'finished_at' => (string)($row['finished_at'] ?? ''),
                'tools' => $tools,
            ];
        }
        return [
            'table_exists' => $total !== null,
            'total' => $total ?? 0,
            'latest' => $items,
        ];
    }

    /**
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function asyncTasks(string $since, array $scope): array
    {
        $params = [':since' => $since];
        $scopeSql = '';
        if ($scope['ai_org_id'] === null) {
            // root: all workspaces
        } elseif ($scope['ai_org_id'] > 0) {
            $scopeSql = ' AND organization_id = :scope_org_id';
            $params[':scope_org_id'] = $scope['ai_org_id'];
        } else {
            $scopeSql = ' AND 1 = 0';
        }
        $rows = $this->fetchRows(
            'SELECT status, COUNT(*) AS cnt FROM mcp_tasks WHERE created_at >= :since' . $scopeSql . ' GROUP BY status',
            $params
        );
        if ($rows === null) {
            return ['table_exists' => false, 'total' => 0, 'by_status' => []];
        }
        $byStatus = [];
        $total = 0;
        foreach ($rows as $row) {
            $status = trim((string)($row['status'] ?? 'unknown'));
            $count = (int)($row['cnt'] ?? 0);
            if ($status === '') {
                $status = 'unknown';
            }
            $byStatus[$status] = $count;
            $total += $count;
        }
        return ['table_exists' => true, 'total' => $total, 'by_status' => $byStatus];
    }

    /**
     * @param array<string,mixed> $scope
     * @return array<string,mixed>
     */
    private function cost(string $since, array $scope, bool $summaryOnly = false): array
    {
        $price = $this->pricePer1kTokens();
        $empty = [
            'table_exists' => false,
            'requests' => 0,
            'errors' => 0,
            'error_rate' => 0.0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
            'avg_latency_ms' => 0,
            'p95_latency_ms' => 0,
            'estimated_cost_usd' => 0.0,
            'price_per_1k_tokens_usd' => $price,
            'currency' => 'USD',
            'by_provider' => [],
            'by_action' => [],
        ];
        $params = [':since' => $since];
        $scopeSql = '';
        if ($scope['ai_org_id'] === null) {
            // root: all workspaces
        } elseif ($scope['ai_org_id'] > 0) {
            $scopeSql = ' AND organization_id = :scope_org_id';
            $params[':scope_org_id'] = $scope['ai_org_id'];
        } else {
            $scopeSql = ' AND 1 = 0';
        }
        $agg = $this->fetchRows(
            "SELECT COUNT(*) AS requests,
                    SUM(CASE WHEN COALESCE(status, '') NOT IN ('ok', 'success', 'completed') THEN 1 ELSE 0 END) AS errors,
                    COALESCE(SUM(request_tokens), 0) AS input_tokens,
                    COALESCE(SUM(response_tokens), 0) AS output_tokens,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens,
                    COALESCE(SUM(latency_ms), 0) AS latency_sum
             FROM ai_usage_logs WHERE created_at >= :since" . $scopeSql,
            $params
        );
        if ($agg === null) {
            return $empty;
        }
        $agg = $agg[0] ?? [];
        $requests = (int)($agg['requests'] ?? 0);
        $errors = (int)($agg['errors'] ?? 0);
        $totalTokens = (int)($agg['total_tokens'] ?? 0);

        if ($summaryOnly) {
            return [
                'table_exists' => true, 'requests' => $requests, 'errors' => $errors,
                'total_tokens' => $totalTokens, 'estimated_cost_usd' => $this->estimateCost($totalTokens, $price),
            ];
        }
        $latencyRows = $this->fetchRows(
            'SELECT latency_ms FROM ai_usage_logs WHERE created_at >= :since' . $scopeSql
            . ' ORDER BY id DESC LIMIT ' . self::MAX_ROWS,
            $params
        ) ?? [];
        $latencies = [];
        foreach ($latencyRows as $row) {
            $latency = max(0, (int)($row['latency_ms'] ?? 0));
            if ($latency > 0) {
                $latencies[] = $latency;
            }
        }
        sort($latencies);
        $p95 = 0;
        if ($latencies !== []) {
            $index = (int)ceil(count($latencies) * 0.95) - 1;
            $p95 = $latencies[max(0, min(count($latencies) - 1, $index))];
        }

        $providerRows = $this->fetchRows(
            "SELECT provider_public_id, COUNT(*) AS requests,
                    SUM(CASE WHEN COALESCE(status, '') NOT IN ('ok', 'success', 'completed') THEN 1 ELSE 0 END) AS errors,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
             FROM ai_usage_logs WHERE created_at >= :since" . $scopeSql . '
             GROUP BY provider_public_id ORDER BY total_tokens DESC LIMIT 20',
            $params
        ) ?? [];
        $byProvider = [];
        foreach ($providerRows as $row) {
            $tokens = (int)($row['total_tokens'] ?? 0);
            $byProvider[] = [
                'provider_public_id' => (string)($row['provider_public_id'] ?? ''),
                'requests' => (int)($row['requests'] ?? 0),
                'errors' => (int)($row['errors'] ?? 0),
                'total_tokens' => $tokens,
                'estimated_cost_usd' => $this->estimateCost($tokens, $price),
            ];
        }

        $actionRows = $this->fetchRows(
            "SELECT action_type, COUNT(*) AS requests,
                    SUM(CASE WHEN COALESCE(status, '') NOT IN ('ok', 'success', 'completed') THEN 1 ELSE 0 END) AS errors,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
             FROM ai_usage_logs WHERE created_at >= :since" . $scopeSql . '
             GROUP BY action_type ORDER BY total_tokens DESC LIMIT 20',
            $params
        ) ?? [];
        $byAction = [];
        foreach ($actionRows as $row) {
            $tokens = (int)($row['total_tokens'] ?? 0);
            $byAction[] = [
                'action_type' => (string)($row['action_type'] ?? ''),
                'requests' => (int)($row['requests'] ?? 0),
                'errors' => (int)($row['errors'] ?? 0),
                'total_tokens' => $tokens,
                'estimated_cost_usd' => $this->estimateCost($tokens, $price),
            ];
        }

        return array_merge($empty, [
            'table_exists' => true,
            'requests' => $requests,
            'errors' => $errors,
            'error_rate' => $requests > 0 ? round($errors / $requests, 4) : 0.0,
            'input_tokens' => (int)($agg['input_tokens'] ?? 0),
            'output_tokens' => (int)($agg['output_tokens'] ?? 0),
            'total_tokens' => $totalTokens,
            'avg_latency_ms' => $requests > 0 ? (int)round(((int)($agg['latency_sum'] ?? 0)) / $requests) : 0,
            'p95_latency_ms' => $p95,
            'estimated_cost_usd' => $this->estimateCost($totalTokens, $price),
            'by_provider' => $byProvider,
            'by_action' => $byAction,
        ]);
    }

    private function pricePer1kTokens(): float
    {
        $default = self::DEFAULT_PRICE_PER_1K_USD;
        if ($this->settings === null) {
            return $default;
        }
        try {
            $item = $this->settings->get('ai_limits', 'cost_per_1k_tokens_usd');
            $raw = $item['value'] ?? $default;
            if (!is_numeric($raw) || !is_finite((float)$raw)) {
                return $default;
            }
            return max(0.0001, min(1000.0, (float)$raw));
        } catch (Throwable) {
            return $default;
        }
    }

    private function estimateCost(int $tokens, float $pricePer1k): float
    {
        return round(($tokens / 1000.0) * $pricePer1k, 6);
    }

    /**
     * @param array<string,mixed> $scope
     * @return list<array<string,mixed>>
     */
    private function exportRows(string $section, string $since, array $scope, int $limit): array
    {
        $limit = max(1, min(self::MAX_EXPORT_LIMIT, $limit));
        if ($section === 'mcp_ledger') {
            $ledgerScope = $this->ledgerScope($scope);
            $rows = $this->fetchRows(
                'SELECT public_id, request_id, correlation_id, actor_public_id, credential_public_id,
                        organization_public_id, oauth_client_id, transport, tool, action, method,
                        arguments_sha256, status, is_error, result_code, error_code, dry_run,
                        approval_public_id, duration_ms, created_at
                 FROM mcp_action_ledger WHERE created_at >= :since' . $ledgerScope['sql'] . '
                 ORDER BY id DESC LIMIT ' . $limit,
                array_merge([':since' => $since], $ledgerScope['params'])
            ) ?? [];
            foreach ($rows as &$row) {
                $row['event_type'] = 'mcp_call';
                $row['is_error'] = (bool)($row['is_error'] ?? false);
                $row['dry_run'] = (bool)($row['dry_run'] ?? false);
            }
            unset($row);
            return $rows;
        }
        if ($section === 'ai_usage') {
            $params = [':since' => $since];
            $scopeSql = '';
            if ($scope['ai_org_id'] === null) {
                // root
            } elseif ($scope['ai_org_id'] > 0) {
                $scopeSql = ' AND organization_id = :scope_org_id';
                $params[':scope_org_id'] = $scope['ai_org_id'];
            } else {
                $scopeSql = ' AND 1 = 0';
            }
            $price = $this->pricePer1kTokens();
            $rows = $this->fetchRows(
                'SELECT public_id, provider_public_id, action_type, intent_code, status, error_code,
                        request_tokens, response_tokens, total_tokens, latency_ms, created_at
                 FROM ai_usage_logs WHERE created_at >= :since' . $scopeSql . '
                 ORDER BY id DESC LIMIT ' . $limit,
                $params
            ) ?? [];
            foreach ($rows as &$row) {
                $row['event_type'] = 'ai_usage';
                $row['estimated_cost_usd'] = $this->estimateCost((int)($row['total_tokens'] ?? 0), $price);
            }
            unset($row);
            return $rows;
        }
        if ($section === 'runs') {
            $runs = $this->runs($since, $scope);
            return array_slice((array)($runs['latest'] ?? []), 0, $limit);
        }
        if ($section === 'conflicts') {
            $items = [];
            $ledgerScope = $this->ledgerScope($scope);
            $ledgerConflicts = $this->fetchRows(
                "SELECT actual_at, code, tool_or_route, method, actor_public_id, organization_public_id, request_id, duration_ms
                 FROM (
                     SELECT created_at AS actual_at,
                            COALESCE(NULLIF(result_code, ''), error_code) AS code,
                            tool AS tool_or_route, method, actor_public_id, organization_public_id, request_id, duration_ms
                     FROM mcp_action_ledger
                     WHERE created_at >= :since
                       AND (result_code LIKE '%CONFLICT%' OR result_code = 'ROW_VERSION_REQUIRED'
                            OR error_code LIKE '%CONFLICT%' OR error_code = 'ROW_VERSION_REQUIRED')"
                . $ledgerScope['sql'] . '
                 ) conflict_rows ORDER BY actual_at DESC LIMIT ' . $limit,
                array_merge([':since' => $since], $ledgerScope['params'])
            ) ?? [];
            foreach ($ledgerConflicts as $row) {
                $items[] = [
                    'source' => 'mcp',
                    'occurred_at' => (string)($row['actual_at'] ?? ''),
                    'code' => (string)(($row['code'] ?? '') !== '' ? $row['code'] : 'UNKNOWN_CONFLICT'),
                    'tool_or_route' => (string)($row['tool_or_route'] ?? ''),
                    'method' => (string)($row['method'] ?? ''),
                    'actor_public_id' => $row['actor_public_id'] ?? null,
                    'organization_public_id' => $row['organization_public_id'] ?? null,
                    'request_id' => $row['request_id'] ?? null,
                    'duration_ms' => (int)($row['duration_ms'] ?? 0),
                ];
            }
            $requestScope = $this->requestScope($scope);
            $restConflicts = $this->fetchRows(
                "SELECT created_at AS occurred_at, result_code, status_code, route, method, user_public_id,
                        request_id, duration_ms
                 FROM request_logs
                 WHERE created_at >= :since
                   AND (status_code IN (409, 428) OR result_code LIKE '%CONFLICT%' OR result_code = 'ROW_VERSION_REQUIRED')"
                . $requestScope['sql'] . ' ORDER BY id DESC LIMIT ' . $limit,
                array_merge([':since' => $since], $requestScope['params'])
            ) ?? [];
            foreach ($restConflicts as $row) {
                $code = trim((string)($row['result_code'] ?? ''));
                if ($code === '') {
                    $code = 'HTTP_' . (int)($row['status_code'] ?? 0);
                }
                $items[] = [
                    'source' => 'rest',
                    'occurred_at' => (string)($row['occurred_at'] ?? ''),
                    'code' => $code,
                    'tool_or_route' => (string)($row['route'] ?? ''),
                    'method' => (string)($row['method'] ?? ''),
                    'actor_public_id' => $row['user_public_id'] ?? null,
                    'organization_public_id' => null,
                    'request_id' => $row['request_id'] ?? null,
                    'duration_ms' => (int)($row['duration_ms'] ?? 0),
                ];
            }
            usort($items, static fn(array $a, array $b): int => strcmp((string)$b['occurred_at'], (string)$a['occurred_at']));
            return array_slice($items, 0, $limit);
        }
        return [];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return array{0:list<string>,1:list<list<mixed>>}
     */
    private function csvRows(string $section, array $rows): array
    {
        if ($section === 'mcp_ledger') {
            $headers = ['event_type', 'occurred_at', 'public_id', 'request_id', 'correlation_id', 'actor_public_id',
                'credential_public_id', 'organization_public_id', 'oauth_client_id', 'transport', 'tool', 'action',
                'method', 'status', 'result_code', 'error_code', 'duration_ms', 'dry_run', 'approval_public_id'];
            $out = [];
            foreach ($rows as $row) {
                $out[] = ['mcp_call', $row['created_at'] ?? '', $row['public_id'] ?? '', $row['request_id'] ?? '',
                    $row['correlation_id'] ?? '', $row['actor_public_id'] ?? '', $row['credential_public_id'] ?? '',
                    $row['organization_public_id'] ?? '', $row['oauth_client_id'] ?? '', $row['transport'] ?? '',
                    $row['tool'] ?? '', $row['action'] ?? '', $row['method'] ?? '', $row['status'] ?? '',
                    $row['result_code'] ?? '', $row['error_code'] ?? '', $row['duration_ms'] ?? 0,
                    !empty($row['is_error']) ? '1' : '0', $row['approval_public_id'] ?? ''];
            }
            return [$headers, $out];
        }
        if ($section === 'ai_usage') {
            $headers = ['event_type', 'occurred_at', 'public_id', 'provider_public_id', 'action_type', 'intent_code',
                'status', 'error_code', 'request_tokens', 'response_tokens', 'total_tokens', 'latency_ms', 'estimated_cost_usd'];
            $out = [];
            foreach ($rows as $row) {
                $out[] = ['ai_usage', $row['created_at'] ?? '', $row['public_id'] ?? '', $row['provider_public_id'] ?? '',
                    $row['action_type'] ?? '', $row['intent_code'] ?? '', $row['status'] ?? '', $row['error_code'] ?? '',
                    $row['request_tokens'] ?? 0, $row['response_tokens'] ?? 0, $row['total_tokens'] ?? 0,
                    $row['latency_ms'] ?? 0, $row['estimated_cost_usd'] ?? 0];
            }
            return [$headers, $out];
        }
        if ($section === 'runs') {
            $headers = ['request_id', 'correlation_id', 'actor_public_id', 'organization_public_id', 'calls', 'errors',
                'duration_ms', 'started_at', 'finished_at', 'tools'];
            $out = [];
            foreach ($rows as $row) {
                $out[] = [$row['request_id'] ?? '', $row['correlation_id'] ?? '', $row['actor_public_id'] ?? '',
                    $row['organization_public_id'] ?? '', $row['calls'] ?? 0, $row['errors'] ?? 0,
                    $row['duration_ms'] ?? 0, $row['started_at'] ?? '', $row['finished_at'] ?? '',
                    implode(',', (array)($row['tools'] ?? []))];
            }
            return [$headers, $out];
        }
        $headers = ['source', 'occurred_at', 'code', 'tool_or_route', 'method', 'actor_public_id',
            'organization_public_id', 'request_id', 'duration_ms'];
        $out = [];
        foreach ($rows as $row) {
            $out[] = [$row['source'] ?? '', $row['occurred_at'] ?? '', $row['code'] ?? '', $row['tool_or_route'] ?? '',
                $row['method'] ?? '', $row['actor_public_id'] ?? '', $row['organization_public_id'] ?? '',
                $row['request_id'] ?? '', $row['duration_ms'] ?? 0];
        }
        return [$headers, $out];

    }

    /** @param list<string> $headers @param list<list<mixed>> $rows */
    private function buildCsv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }
        fputcsv($stream, $headers, ',', '"', '\\');
        foreach ($rows as $row) {
            $line = [];
            foreach ($row as $cell) {
                $line[] = $this->csvCell($cell);
            }
            fputcsv($stream, $line, ',', '"', '\\');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        return is_string($content) ? $content : '';
    }

    private function csvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        $text = str_replace("\0", '', (string)$value);
        if ($text !== '' && preg_match('/\A[=+\-@\t\r]/', $text) === 1) {
            return "'" . $text;
        }
        return $text;
    }
}
