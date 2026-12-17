<?php
declare(strict_types=1);

namespace Api\Model\Status;

use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;
use Api\System\Library\Support\TaskStatusSemantics;

final class StatusRepository
{
    private ?bool $supportsProjectStatuses = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hasProjectStatusSchema(): bool
    {
        if ($this->supportsProjectStatuses !== null) {
            return $this->supportsProjectStatuses;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $tStmt = $this->pdo->query("SHOW TABLES LIKE 'project_statuses'");
                $hasTable = $tStmt !== false && $tStmt->fetchColumn() !== false;
                $cStmt = $this->pdo->query("SHOW COLUMNS FROM `statuses` LIKE 'project_id'");
                $hasCol = $cStmt !== false && $cStmt->fetchColumn() !== false;
                $this->supportsProjectStatuses = $hasTable && $hasCol;
            } else {
                $tStmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='project_statuses'");
                $hasTable = $tStmt !== false && $tStmt->fetchColumn() !== false;
                $cStmt = $this->pdo->query("PRAGMA table_info('statuses')");
                $cols = $cStmt ? ($cStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $hasCol = false;
                foreach ($cols as $col) {
                    if (strtolower((string)($col['name'] ?? '')) === 'project_id') {
                        $hasCol = true;
                        break;
                    }
                }
                $this->supportsProjectStatuses = $hasTable && $hasCol;
            }
        } catch (\Throwable) {
            $this->supportsProjectStatuses = false;
        }
        return $this->supportsProjectStatuses;
    }

    public function list(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $projectId = (int)($filters['project_id'] ?? 0);
        $scope = (string)($filters['scope'] ?? '');
        if ($projectId > 0 && ($scope === '' || $scope === 'task') && $this->hasProjectStatusSchema()) {
            $custom = $this->listForProject($projectId, $filters, $page, $limit);
            if ($custom !== null) {
                return $custom;
            }
        }

        $total = $this->buildListQuery($filters)->count();
        $select = ['public_id', 'scope', 'code', 'title', 'color', 'sort_order', 'is_active', 'is_closed', 'progress_percent', 'created_at', 'updated_at'];
        if ($this->hasProjectStatusSchema()) {
            $select[] = 'project_id';
        }
        $items = $this->buildListQuery($filters)
            ->select($select)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('created_at', 'ASC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [$items, $total, $page, $limit];
    }

    private function listForProject(int $projectId, array $filters, int $page, int $limit): ?array
    {
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM project_statuses WHERE project_id = :project_id');
        $countStmt->execute([':project_id' => $projectId]);
        if ((int)$countStmt->fetchColumn() === 0) {
            return null;
        }

        $orgId = (int)($filters['organization_id'] ?? 0);
        $where = ['ps.project_id = :project_id', "s.scope = 'task'"];
        $params = [':project_id' => $projectId];
        if ($orgId > 0) {
            $where[] = '(s.organization_id = :org_id OR s.organization_id IS NULL)';
            $params[':org_id'] = $orgId;
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $where[] = 'ps.is_active = :is_active';
            $params[':is_active'] = (int)((string)$filters['is_active'] === '1');
        }
        if (!empty($filters['search'])) {
            $search = '%' . LikeEscaper::escape((string)$filters['search']) . '%';
            $where[] = '(s.code LIKE :search_code OR COALESCE(NULLIF(ps.title_override, \'\'), s.title) LIKE :search_title)';
            $params[':search_code'] = $search;
            $params[':search_title'] = $search;
        }

        $whereSql = implode(' AND ', $where);
        $fromSql = "FROM project_statuses ps INNER JOIN statuses s ON s.code = ps.status_code AND (s.project_id IS NULL OR s.project_id = ps.project_id) WHERE {$whereSql}";

        $totalStmt = $this->pdo->prepare("SELECT COUNT(*) {$fromSql}");
        $totalStmt->execute($params);
        $total = (int)$totalStmt->fetchColumn();

        $offset = ($page - 1) * $limit;
        $sql = "SELECT s.public_id, s.scope, s.code,
                       COALESCE(NULLIF(ps.title_override, ''), s.title) AS title,
                       COALESCE(NULLIF(ps.color_override, ''), s.color) AS color,
                       ps.sort_order, ps.is_active, s.is_closed, s.progress_percent,
                       s.project_id, ps.title_override, ps.color_override,
                       1 AS is_project_custom, ps.created_at, ps.updated_at
                {$fromSql}
                ORDER BY ps.sort_order ASC, ps.id ASC
                LIMIT {$limit} OFFSET {$offset}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [$items, $total, $page, $limit];
    }

    private function buildListQuery(array $filters): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('statuses');

        if (!empty($filters['scope'])) {
            $query->where('scope', '=', (string)$filters['scope']);
        }
        if ((int)($filters['organization_id'] ?? 0) > 0) {
            $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [(int)$filters['organization_id']]);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', '=', (int)((string)$filters['is_active'] === '1'));
        }

        if (!empty($filters['search'])) {
            $search = '%' . LikeEscaper::escape((string)$filters['search']) . '%';
            $query->whereRaw('(code LIKE ? OR title LIKE ?)', [$search, $search]);
        }

        if ($this->hasProjectStatusSchema() && empty($filters['include_project_statuses'])) {
            $projectId = (int)($filters['project_id'] ?? 0);
            if ($projectId > 0) {
                $query->whereRaw('(project_id IS NULL OR project_id = ?)', [$projectId]);
            } else {
                $query->whereNull('project_id');
            }
        }

        return $query;
    }

    public function findByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->where('public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            $query->orderByRaw('organization_id IS NULL ASC');
        }
        return $query->first();
    }

    public function findByScopeAndCode(string $scope, string $code, ?int $organizationId = null, ?int $projectId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->where('scope', '=', $scope)
            ->where('code', '=', $code);
        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            $query->orderByRaw('organization_id IS NULL ASC');
        }
        if ($this->hasProjectStatusSchema()) {
            if ($projectId !== null && $projectId > 0) {
                $query->whereRaw('(project_id IS NULL OR project_id = ?)', [$projectId]);
            } else {
                $query->whereNull('project_id');
            }
        }
        return $query->first();
    }

    public function create(array $payload): void
    {
        (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->insert($payload);

        TaskStatusSemantics::resetCache($this->pdo);
    }

    public function updateByPublicId(string $publicId, array $set, ?int $organizationId = null, bool $allowGlobal = false): bool
    {
        if ($set === []) {
            return false;
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->where('public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            if ($allowGlobal) {
                $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            } else {
                $query->where('organization_id', '=', $organizationId);
            }
        }
        $updated = $query->update($set) > 0;

        TaskStatusSemantics::resetCache($this->pdo);

        return $updated;
    }

    public function deleteByPublicId(string $publicId, ?int $organizationId = null, bool $allowGlobal = false): bool
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->where('public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            if ($allowGlobal) {
                $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            } else {
                $query->where('organization_id', '=', $organizationId);
            }
        }
        $deleted = $query->delete() > 0;

        TaskStatusSemantics::resetCache($this->pdo);

        return $deleted;
    }

    public function usageCount(string $scope, string $code, ?int $organizationId = null): int
    {
        return match ($scope) {
            'task' => $this->usageCountTaskScope($code, $organizationId),
            'project' => $this->usageCountProjectScope($code, $organizationId),
            'worklog_activity' => $this->usageCountWorklogActivityScope($code, $organizationId),
            default => 0,
        };
    }

    public function remapUsage(string $scope, string $fromCode, string $toCode, ?int $organizationId = null): int
    {
        return match ($scope) {
            'task' => $this->remapTaskScope($fromCode, $toCode, $organizationId),
            'project' => $this->remapProjectScope($fromCode, $toCode, $organizationId),
            'worklog_activity' => $this->remapWorklogActivityScope($fromCode, $toCode, $organizationId),
            default => 0,
        };
    }

    private function usageCountTaskScope(string $code, ?int $organizationId = null): int
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('status_code', '=', $code);
        if ($organizationId !== null && $organizationId > 0) $query->where('organization_id', '=', $organizationId);
        return $query->count();
    }

    private function usageCountProjectScope(string $code, ?int $organizationId = null): int
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('projects')
            ->where('status_code', '=', $code);
        if ($organizationId !== null && $organizationId > 0) $query->where('organization_id', '=', $organizationId);
        return $query->count();
    }

    private function remapTaskScope(string $fromCode, string $toCode, ?int $organizationId = null): int
    {
        $updatedAt = gmdate('Y-m-d H:i:s');
        $query = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('status_code', '=', $fromCode);
        if ($organizationId !== null && $organizationId > 0) $query->where('organization_id', '=', $organizationId);
        return $query->update([
                'status_code' => $toCode,
                'updated_at' => $updatedAt,
            ]);
    }

    private function remapProjectScope(string $fromCode, string $toCode, ?int $organizationId = null): int
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('projects')
            ->where('status_code', '=', $fromCode);
        if ($organizationId !== null && $organizationId > 0) $query->where('organization_id', '=', $organizationId);
        return $query->update([
                'status_code' => $toCode,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Activity codes live in work_logs, tasks (as default) and rate_card_lines.
     * A code that is referenced anywhere counts as "in use" and cannot be
     * deleted without a remap target.
     */
    private function usageCountWorklogActivityScope(string $code, ?int $organizationId = null): int
    {
        $workLogsQuery = (new QueryBuilder($this->pdo))
            ->from('work_logs')
            ->where('activity_code', '=', $code);
        if ($organizationId !== null && $organizationId > 0) $workLogsQuery->where('organization_id', '=', $organizationId);
        $workLogs = $workLogsQuery->count();

        $tasksQuery = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('activity_code', '=', $code)
            ->whereNull('deleted_at');
        if ($organizationId !== null && $organizationId > 0) $tasksQuery->where('organization_id', '=', $organizationId);
        $tasks = $tasksQuery->count();

        $lines = (new QueryBuilder($this->pdo))
            ->from('rate_card_lines')
            ->where('activity_code', '=', $code)
            ->whereNull('deleted_at')
            ->count();

        return (int)$workLogs + (int)$tasks + (int)$lines;
    }

    private function remapWorklogActivityScope(string $fromCode, string $toCode, ?int $organizationId = null): int
    {
        $updatedAt = gmdate('Y-m-d H:i:s');
        $affected = 0;

        $workLogsQuery = (new QueryBuilder($this->pdo))
            ->from('work_logs')
            ->where('activity_code', '=', $fromCode);
        if ($organizationId !== null && $organizationId > 0) $workLogsQuery->where('organization_id', '=', $organizationId);
        $affected += $workLogsQuery->update(['activity_code' => $toCode]);

        $tasksQuery = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('activity_code', '=', $fromCode)
            ->whereNull('deleted_at');
        if ($organizationId !== null && $organizationId > 0) $tasksQuery->where('organization_id', '=', $organizationId);
        $affected += $tasksQuery->update([
                'activity_code' => $toCode,
                'updated_at' => $updatedAt,
            ]);

        $affected += (new QueryBuilder($this->pdo))
            ->from('rate_card_lines')
            ->where('activity_code', '=', $fromCode)
            ->whereNull('deleted_at')
            ->update([
                'activity_code' => $toCode,
                'updated_at' => $updatedAt,
            ]);

        return (int)$affected;
    }

    public function countActiveTasksInStatus(string $statusCode): int
    {
        return (int)(new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('status_code', '=', $statusCode)
            ->whereNull('deleted_at')
            ->count();
    }

    /**
     * @return array{mode: string, items: array<int, array<string, mixed>>, available_statuses: array<int, array<string, mixed>>}
     */
    public function getProjectWorkflow(int $projectId, ?int $organizationId = null): array
    {
        $availableFilters = ['scope' => 'task', 'limit' => 200, 'page' => 1, 'include_project_statuses' => 1];
        if ($organizationId !== null && $organizationId > 0) {
            $availableFilters['organization_id'] = $organizationId;
        }
        $availQuery = (new QueryBuilder($this->pdo))
            ->from('statuses')
            ->select(['public_id', 'scope', 'code', 'title', 'color', 'sort_order', 'is_active', 'is_closed', 'progress_percent', 'project_id'])
            ->where('scope', '=', 'task');
        if ($organizationId !== null && $organizationId > 0) {
            $availQuery->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
        }
        if ($this->hasProjectStatusSchema()) {
            $availQuery->whereRaw('(project_id IS NULL OR project_id = ?)', [$projectId]);
        }
        $available = $availQuery->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get();

        if ($this->hasProjectStatusSchema()) {
            $custom = $this->listForProject($projectId, ['organization_id' => $organizationId ?? 0], 1, 200);
            if ($custom !== null && $custom[0] !== []) {
                return [
                    'mode' => 'custom',
                    'items' => $custom[0],
                    'available_statuses' => $available,
                ];
            }
        }

        $defaults = array_values(array_filter($available, static function (array $row): bool {
            return empty($row['project_id']) && ((int)($row['is_active'] ?? 1)) === 1;
        }));
        return [
            'mode' => 'default',
            'items' => $defaults,
            'available_statuses' => $available,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{mode: string, items: array<int, array<string, mixed>>, available_statuses: array<int, array<string, mixed>>}
     */
    public function saveProjectWorkflow(int $projectId, array $items, string $mode, ?int $organizationId = null): array
    {
        if (!$this->hasProjectStatusSchema()) {
            return $this->getProjectWorkflow($projectId, $organizationId);
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM project_statuses WHERE project_id = :project_id');
            $del->execute([':project_id' => $projectId]);

            if ($mode === 'custom' && $items !== []) {
                $ins = $this->pdo->prepare(
                    'INSERT INTO project_statuses (organization_id, project_id, status_code, title_override, color_override, sort_order, is_active, created_at, updated_at)
                     VALUES (:org_id, :project_id, :code, :title_override, :color_override, :sort_order, :is_active, :created_at, :updated_at)'
                );
                $seen = [];
                $order = 10;
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $code = trim((string)($item['code'] ?? ($item['status_code'] ?? '')));
                    if ($code === '' || isset($seen[$code])) {
                        continue;
                    }
                    $exists = $this->findByScopeAndCode('task', $code, $organizationId, $projectId);
                    if (!$exists) {
                        continue;
                    }
                    $seen[$code] = true;
                    $titleOv = isset($item['title_override']) ? trim((string)$item['title_override']) : null;
                    if ($titleOv === '' || $titleOv === (string)($exists['title'] ?? '')) {
                        $titleOv = null;
                    }
                    $colorOv = isset($item['color_override']) ? trim((string)$item['color_override']) : null;
                    if ($colorOv === '' || $colorOv === (string)($exists['color'] ?? '')) {
                        $colorOv = null;
                    }
                    $sortOrder = isset($item['sort_order']) ? (int)$item['sort_order'] : $order;
                    $isActive = array_key_exists('is_active', $item) ? ((int)((bool)$item['is_active'])) : 1;
                    $ins->execute([
                        ':org_id' => $organizationId ?: null,
                        ':project_id' => $projectId,
                        ':code' => $code,
                        ':title_override' => $titleOv,
                        ':color_override' => $colorOv,
                        ':sort_order' => $sortOrder,
                        ':is_active' => $isActive,
                        ':created_at' => $now,
                        ':updated_at' => $now,
                    ]);
                    $order += 10;
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        TaskStatusSemantics::resetCache($this->pdo);
        return $this->getProjectWorkflow($projectId, $organizationId);
    }

    public function appendProjectStatus(int $projectId, string $code, ?int $organizationId = null): void
    {
        if (!$this->hasProjectStatusSchema()) {
            return;
        }
        $workflow = $this->getProjectWorkflow($projectId, $organizationId);
        $items = [];
        $order = 10;
        foreach ($workflow['items'] as $existing) {
            $c = (string)($existing['code'] ?? '');
            if ($c === '') {
                continue;
            }
            $items[] = [
                'code' => $c,
                'title_override' => $existing['title_override'] ?? null,
                'color_override' => $existing['color_override'] ?? null,
                'sort_order' => $order,
                'is_active' => (int)($existing['is_active'] ?? 1),
            ];
            $order += 10;
        }
        $items[] = [
            'code' => $code,
            'sort_order' => $order,
            'is_active' => 1,
        ];
        $this->saveProjectWorkflow($projectId, $items, 'custom', $organizationId);
    }
}
