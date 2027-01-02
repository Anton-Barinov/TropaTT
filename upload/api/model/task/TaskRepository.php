<?php
declare(strict_types=1);

namespace Api\Model\Task;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use Api\System\Library\Sync\CursorCodec;
use PDO;
use Api\System\Library\Support\LikeEscaper;
use Api\System\Library\Support\TaskStatusSemantics;
use Throwable;

final class TaskRepository
{
    private CursorCodec $cursorCodec;

    public function __construct(private readonly PDO $pdo)
    {
        $this->cursorCodec = new CursorCodec();
    }

    // Keep in sync with TASK_SORT_KEYS in page-api-bindings.js (web side).
    private const SORT_ALLOWLIST = ['title', 'task_key', 'project_title', 'due_at', 'created_at', 'updated_at', 'status_code', 'priority_code'];
    private const SORT_MAX_LEVELS = 4;

    /**
     * First active, non-terminal status of the task dictionary.
     *
     * Creating a task without an explicit status used the hard-coded 'new'. On an
     * installation whose dictionary does not contain 'new' (for example
     * todo/in_progress/review/done/canceled) every such task landed in a code the
     * UI cannot resolve, and dozens of tasks accumulated in an unknown status.
     * Resolve the dictionary instead; return null when it is empty/unavailable so the caller
     * can keep the historical fallback.
     */
    public function defaultStatusCode(?int $projectId = null): ?string
    {
        try {
            if ($projectId !== null && $projectId > 0) {
                try {
                    $stmt = $this->pdo->prepare(
                        "SELECT ps.status_code
                         FROM project_statuses ps
                         INNER JOIN statuses s ON s.code = ps.status_code AND (s.project_id IS NULL OR s.project_id = ps.project_id)
                         WHERE ps.project_id = :project_id
                           AND ps.is_active = 1
                           AND s.scope = 'task'
                           AND (s.is_closed = 0 OR s.is_closed IS NULL)
                         ORDER BY ps.sort_order ASC, ps.id ASC
                         LIMIT 1"
                    );
                    $stmt->execute([':project_id' => $projectId]);
                    $projectCode = trim((string)($stmt->fetchColumn() ?: ''));
                    if ($projectCode !== '') {
                        return $projectCode;
                    }
                } catch (Throwable) {
                    // project_statuses table absent in older unit fixtures — fall back to global statuses
                }
            }

            $query = (new QueryBuilder($this->pdo))
                ->from('statuses')
                ->select(['code'])
                ->where('scope', '=', 'task')
                ->where('is_active', '=', 1)
                ->whereRaw('(is_closed = 0 OR is_closed IS NULL)');
            try {
                // Prefer global statuses when project_id column exists
                $colCheck = $this->pdo->query("SELECT project_id FROM statuses LIMIT 0");
                if ($colCheck !== false) {
                    $query->whereNull('project_id');
                }
            } catch (Throwable) {
                // Pre-migration schema without project_id
            }
            $rows = $query
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->limit(1)
                ->get();
            $code = trim((string)($rows[0]['code'] ?? ''));

            return $code !== '' ? $code : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Parse a multi-level sort spec into an ordered list of [key, direction]
     * pairs. Accepts "key:DIR,key2:DIR2" chains (up to 4 levels) and the legacy
     * single "key" form combined with $fallbackOrder. Unknown keys are skipped.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function parseSortPairs(string $raw, string $fallbackOrder): array
    {
        $pairs = [];
        $raw = trim($raw);
        if ($raw === '') {
            return $pairs;
        }
        if (str_contains($raw, ':') || str_contains($raw, ',')) {
            foreach (explode(',', $raw) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                [$key, $dir] = array_pad(explode(':', $part, 2), 2, 'ASC');
                $key = trim($key);
                $dir = strtoupper(trim($dir)) === 'DESC' ? 'DESC' : 'ASC';
                if ($key !== '' && in_array($key, self::SORT_ALLOWLIST, true)) {
                    $pairs[] = [$key, $dir];
                    if (count($pairs) >= self::SORT_MAX_LEVELS) {
                        break;
                    }
                }
            }
            return $pairs;
        }
        // Legacy single-key form: "sort=title" + "order=ASC|DESC".
        if (in_array($raw, self::SORT_ALLOWLIST, true)) {
            return [[$raw, $fallbackOrder]];
        }
        return $pairs;
    }

    public function list(array $filters, ?int $actorUserId = null, bool $actorIsRoot = false, bool $rlsScoped = false, ?int $organizationId = null): array
    {
        // Multi-level sort: filters['sort'] accepts a comma-separated chain of
        // "key:DIR" pairs (e.g. "title:ASC,priority_code:DESC"), up to 4 levels.
        $order = strtoupper((string)($filters['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $sortPairs = $this->parseSortPairs((string)($filters['sort'] ?? ''), $order);
        if ($sortPairs === []) {
            $sortPairs = [['updated_at', 'DESC']];
        }
        $paginationMode = (($filters['pagination_mode'] ?? '') === 'cursor' || !empty($filters['cursor'])) ? 'cursor' : 'offset';
        $requestedLimit = (int)($filters['limit'] ?? 20);
        // 0 = unlimited (offset mode only; cursor mode always keeps a positive page size).
        $limit = $requestedLimit === 0 && $paginationMode !== 'cursor' ? 0 : min(500, max(1, $requestedLimit));

        $organizationId ??= $this->organizationIdFromFilters($filters);
        if ($this->isHierarchyMode($filters)) {
            return $this->listHierarchy($filters, $actorUserId, $actorIsRoot, $rlsScoped, $sortPairs, $order, $limit, $organizationId);
        }

        $builder = $this->buildListQuery($filters, $actorUserId, $actorIsRoot, $order, $rlsScoped, $organizationId)
            ->leftJoin('users au', 'au.id', '=', 't.assignee_user_id')
            ->leftJoin('users pm', 'pm.id', '=', 'p.manager_user_id')
            ->leftJoin('users tm', 'tm.id', '=', 'pt.manager_user_id')
            ->select([
                't.public_id',
                't.task_key',
                't.task_key_prefix',
                't.task_sequence_number',
                't.title',
                't.description',
                't.status_code',
                't.priority_code',
                't.due_at',
                't.start_at',
                't.end_at',
                't.created_at',
                't.updated_at',
                't.row_version',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'p.client_public_id AS client_public_id',
                'c.title AS client_title',
                'tc.public_id AS task_client_public_id',
                'tc.title AS task_client_title',
                'p.team_public_id AS project_team_public_id',
                'pt.title AS project_team_title',
                'au.public_id AS assignee_user_public_id',
                'au.full_name AS assignee_name',
                'au.login AS assignee_login',
                'pm.public_id AS project_manager_user_public_id',
                'pm.full_name AS project_manager_name',
                'pm.login AS project_manager_login',
                'tm.public_id AS project_team_manager_user_public_id',
                'tm.full_name AS project_team_manager_name',
                'tm.login AS project_team_manager_login',
                "(SELECT parent_task.public_id
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_public_id",
                "(SELECT parent_task.title
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_title",
                "(SELECT parent_task.task_key
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_key",
                "(SELECT trp.sort_order
                    FROM task_relations trp
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_relation_sort_order",
                "EXISTS(
                    SELECT 1
                    FROM task_relations trc
                    WHERE trc.parent_task_id = t.id
                      AND trc.relation_type = 'subtask'
                ) AS has_subtasks",
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', tg.public_id, 'code', tg.code, 'title', tg.title, 'color', tg.color)), ']')
                  FROM entity_tags et
                  INNER JOIN tags tg ON tg.id = et.tag_id
                  WHERE et.entity_type = 'task' AND et.entity_public_id = t.public_id
                ) AS tags",
                "(SELECT COUNT(*) FROM knowledge_entity_links kel WHERE kel.entity_type = 'task' AND kel.entity_public_id COLLATE utf8mb4_unicode_ci = t.public_id) AS knowledge_links_count",
                "(SELECT COUNT(*) FROM task_dependencies td
                    INNER JOIN tasks blocker ON blocker.id = td.depends_on_task_id
                    WHERE td.task_id = t.id
                      AND blocker.deleted_at IS NULL
                      AND blocker.status_code NOT IN (" . TaskStatusSemantics::terminalLiteralList($this->pdo) . ")
                ) AS blocked_by_count",
                "(SELECT wc.public_id FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_public_id",
                "(SELECT wc.title FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_title",
                "(SELECT wc.status FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_status",
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', pm.public_id, 'title', pm.title, 'status', pm.status)), ']')
                  FROM project_module_tasks pmt
                  INNER JOIN project_modules pm ON pm.id = pmt.module_id
                  WHERE pmt.task_id = t.id AND pmt.deleted_at IS NULL AND pm.deleted_at IS NULL
                ) AS modules",
            ]);

        // Each sort level becomes its own ORDER BY term so the chain reads exactly
        // as the user built it (e.g. title ASC, priority DESC). project_title
        // lives on the joined projects row, not on tasks.
        if (!empty($filters['search'])) {
            $this->applyTaskSearchRelevanceOrder($builder, (string)$filters['search']);
        }
        foreach ($sortPairs as [$sortKey, $sortDir]) {
            $sortColumn = $sortKey === 'project_title' ? 'p.title' : 't.' . $sortKey;
            $builder->orderBy($sortColumn, $sortDir);
        }
        // Deterministic tiebreaker keeps pagination stable across pages.
        $builder->orderBy('t.public_id', $sortPairs[0][1] ?? 'DESC');

        if ($paginationMode === 'cursor') {
            $items = $builder
                ->limit($limit + 1)
                ->get();

            $hasMore = count($items) > $limit;
            if ($hasMore) {
                array_pop($items);
            }

            $nextCursor = null;
            if ($hasMore && $items !== []) {
                $last = end($items);
                if (is_array($last)) {
                    $nextCursor = $this->cursorCodec->encode([
                        'updated_at' => (string)($last['updated_at'] ?? ''),
                        'public_id' => (string)($last['public_id'] ?? ''),
                        'order' => $order,
                    ]);
                }
            }

            return [
                'items' => $items,
                'total' => null,
                'page' => 1,
                'limit' => $limit,
                'mode' => 'cursor',
                'has_more' => $hasMore,
                'next_cursor' => $nextCursor,
            ];
        }

        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        if ($limit > 0) {
            // QueryBuilder always emits LIMIT + OFFSET together; a bare OFFSET without
            // LIMIT is invalid MySQL, so both are skipped for unlimited (limit=0) lists.
            $builder->limit($limit)->offset($offset);
        }
        $items = $builder->get();

        $total = $this->buildListQuery($filters, $actorUserId, $actorIsRoot, $order, $rlsScoped, $organizationId)->count();

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'mode' => 'offset',
            'has_more' => false,
            'next_cursor' => null,
        ];
    }

    private function isHierarchyMode(array $filters): bool
    {
        return in_array(strtolower(trim((string)($filters['hierarchy'] ?? ''))), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Page complete root groups instead of cutting the flat task stream. The
     * first two queries load identifiers only; full rows are loaded for the
     * selected groups after all visible ancestor paths have been restored.
     *
     * @param array<int,array{0:string,1:string}> $sortPairs
     */
    private function listHierarchy(
        array $filters,
        ?int $actorUserId,
        bool $actorIsRoot,
        bool $rlsScoped,
        array $sortPairs,
        string $order,
        int $limit,
        ?int $organizationId = null
    ): array {
        $page = max(1, (int)($filters['page'] ?? 1));
        $matchingRows = $this->lightweightHierarchyRows($filters, $actorUserId, $actorIsRoot, $rlsScoped, $sortPairs, $order, $organizationId);

        $scopeFilters = array_intersect_key($filters, array_flip([
            'archived', 'include_archived_projects', 'accessible_team_public_ids', 'executor_project_ids',
        ]));
        // For an external observer this value is an RLS boundary. For an
        // internal user it is merely a content filter and may not hide a parent.
        if ($rlsScoped && isset($filters['client_public_id'])) {
            $scopeFilters['client_public_id'] = $filters['client_public_id'];
        }
        $scopeRows = $this->lightweightHierarchyRows($scopeFilters, $actorUserId, $actorIsRoot, $rlsScoped, $sortPairs, $order, $organizationId);
        $hierarchy = TaskHierarchyPaginator::paginate($matchingRows, $scopeRows, $page, $limit);

        $items = [];
        if ($hierarchy['public_ids'] !== []) {
            $fullFilters = $scopeFilters;
            $fullFilters['hierarchy_public_ids'] = $hierarchy['public_ids'];
            $fullFilters['limit'] = 0;
            unset($fullFilters['hierarchy'], $fullFilters['cursor'], $fullFilters['pagination_mode']);
            $fullResult = $this->list($fullFilters, $actorUserId, $actorIsRoot, $rlsScoped, $organizationId);
            $byId = [];
            foreach ((array)($fullResult['items'] ?? []) as $row) {
                if (in_array((string)($row['public_id'] ?? ''), $hierarchy['restricted_root_ids'], true)) {
                    // Do not expose identifiers or titles of a parent outside
                    // the actor's scope. The Web client renders a safe state.
                    $row['parent_task_public_id'] = null;
                    $row['parent_task_title'] = null;
                    $row['parent_task_key'] = null;
                    $row['parent_access_limited'] = 1;
                }
                $byId[(string)($row['public_id'] ?? '')] = $row;
            }
            foreach ($hierarchy['public_ids'] as $id) {
                if (isset($byId[$id])) $items[] = $byId[$id];
            }
        }

        return [
            'items' => $items,
            'total' => $hierarchy['total_roots'],
            'page' => $page,
            'limit' => $limit,
            'mode' => 'offset',
            'has_more' => $limit > 0 && ($page * $limit) < $hierarchy['total_roots'],
            'next_cursor' => null,
            'hierarchy' => [
                'pagination_unit' => 'root_groups',
                'total_groups' => $hierarchy['total_roots'],
                'total_items' => $hierarchy['total_items'],
                'matched_items' => $hierarchy['matched_items'],
                'returned_groups' => count($hierarchy['root_ids']),
                'returned_items' => count($items),
                'restricted_roots' => count($hierarchy['restricted_root_ids']),
            ],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function lightweightHierarchyRows(
        array $filters,
        ?int $actorUserId,
        bool $actorIsRoot,
        bool $rlsScoped,
        array $sortPairs,
        string $order,
        ?int $organizationId = null
    ): array {
        $builder = $this->buildListQuery($filters, $actorUserId, $actorIsRoot, $order, $rlsScoped, $organizationId)
            ->select([
                't.public_id',
                "(SELECT parent_task.public_id FROM task_relations trp INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id WHERE trp.child_task_id = t.id AND trp.relation_type = 'subtask' LIMIT 1) AS parent_task_public_id",
            ]);
        if (!empty($filters['search'])) {
            $this->applyTaskSearchRelevanceOrder($builder, (string)$filters['search']);
        }
        foreach ($sortPairs as [$sortKey, $sortDir]) {
            $builder->orderBy($sortKey === 'project_title' ? 'p.title' : 't.' . $sortKey, $sortDir);
        }
        $builder->orderBy('t.public_id', $sortPairs[0][1] ?? 'DESC');
        return $builder->get();
    }

    /**
     * Full per-status counts for the task set visible to the actor under $filters.
     * Ignores pagination/limit — used by the kanban board to render real column
     * counters while tasks are still being chunk-loaded in the background.
     * Reuses buildListQuery(), so access scoping is identical to list().
     *
     * @return array<string,int> status_code => count
     */
    public function countByStatus(array $filters, ?int $actorUserId = null, bool $actorIsRoot = false, bool $rlsScoped = false, ?int $organizationId = null): array
    {
        $rows = $this->buildListQuery($filters, $actorUserId, $actorIsRoot, 'DESC', $rlsScoped, $organizationId ?? $this->organizationIdFromFilters($filters))
            ->select([
                't.status_code AS status_code',
                'COUNT(*) AS task_count',
            ])
            ->groupBy(['t.status_code'])
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string)($row['status_code'] ?? '')] = (int)($row['task_count'] ?? 0);
        }

        return $counts;
    }

    public function findByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        return $this->buildTaskLookupByPublicId($publicId, $organizationId, false);
    }

    /**
     * Batch task lookup by public IDs in a single SQL query (eliminates N+1).
     *
     * @param list<string> $publicIds
     * @return array<string,array<string,mixed>> keyed by public_id
     */
    public function findManyByPublicIds(array $publicIds, ?int $organizationId = null): array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(static fn($id): string => trim((string)$id), $publicIds),
            static fn(string $id): bool => $id !== ''
        )));
        if ($clean === []) {
            return [];
        }
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('counterparties c', 'c.public_id', '=', 'p.client_public_id')
            ->leftJoin('counterparties tc', 'tc.public_id', '=', 't.client_public_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.creator_user_id')
            ->leftJoin('users au', 'au.id', '=', 't.assignee_user_id')
            ->leftJoin('users pm', 'pm.id', '=', 'p.manager_user_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->select([
                't.*',
                'p.organization_id AS project_organization_id',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'p.client_public_id AS client_public_id',
                'c.title AS client_title',
                'tc.public_id AS task_client_public_id',
                'tc.title AS task_client_title',
                'p.created_by_user_id AS project_creator_user_id',
                'p.manager_user_id AS project_manager_user_id',
                'p.team_public_id AS project_team_public_id',
                'pt.title AS project_team_title',
                'pt.manager_user_id AS project_team_manager_user_id',
                'pt.member_user_ids AS project_team_member_user_ids',
                'cu.public_id AS creator_user_public_id',
                'au.public_id AS assignee_user_public_id',
                'au.full_name AS assignee_name',
                'pm.public_id AS project_manager_user_public_id',
                'pm.full_name AS project_manager_name',
            ])
            ->whereIn('t.public_id', $clean);
        $this->applyOrganizationScope($qb, $organizationId, 't', 'p');
        $rows = $qb->get();
        $map = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (string)($row['public_id'] ?? '');
            if ($pid !== '') {
                $map[$pid] = $row;
            }
        }
        return $map;
    }

    /** Current locking read; requires an active MySQL transaction. */
    public function findByPublicIdForUpdate(string $publicId, ?int $organizationId = null): ?array
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$this->pdo->inTransaction()) {
            throw new \RuntimeException('TASK_LOCKING_READ_REQUIRES_TRANSACTION');
        }

        return $this->buildTaskLookupByPublicId($publicId, $organizationId, true);
    }

    private function buildTaskLookupByPublicId(string $publicId, ?int $organizationId, bool $forUpdate): ?array
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('counterparties c', 'c.public_id', '=', 'p.client_public_id')
            ->leftJoin('counterparties tc', 'tc.public_id', '=', 't.client_public_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.creator_user_id')
            ->leftJoin('users au', 'au.id', '=', 't.assignee_user_id')
            ->leftJoin('users pm', 'pm.id', '=', 'p.manager_user_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->select([
                't.*',
                't.task_key',
                't.task_key_prefix',
                't.task_sequence_number',
                'p.organization_id AS project_organization_id',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'p.client_public_id AS client_public_id',
                'c.title AS client_title',
                'tc.public_id AS task_client_public_id',
                'tc.title AS task_client_title',
                'p.created_by_user_id AS project_creator_user_id',
                'p.manager_user_id AS project_manager_user_id',
                'p.team_public_id AS project_team_public_id',
                'pt.title AS project_team_title',
                'pt.manager_user_id AS project_team_manager_user_id',
                'pt.member_user_ids AS project_team_member_user_ids',
                'cu.public_id AS creator_user_public_id',
                'au.public_id AS assignee_user_public_id',
                'au.full_name AS assignee_name',
                'pm.public_id AS project_manager_user_public_id',
                'pm.full_name AS project_manager_name',
                "(SELECT parent_task.public_id
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_public_id",
                "(SELECT parent_task.title
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_title",
                "(SELECT parent_task.task_key
                    FROM task_relations trp
                    INNER JOIN tasks parent_task ON parent_task.id = trp.parent_task_id
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_task_key",
                "(SELECT trp.sort_order
                    FROM task_relations trp
                    WHERE trp.child_task_id = t.id
                      AND trp.relation_type = 'subtask'
                    LIMIT 1) AS parent_relation_sort_order",
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', tg.public_id, 'code', tg.code, 'title', tg.title, 'color', tg.color)), ']')
                  FROM entity_tags et
                  INNER JOIN tags tg ON tg.id = et.tag_id
                  WHERE et.entity_type = 'task' AND et.entity_public_id = t.public_id
                ) AS tags",
                "(SELECT wc.public_id FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_public_id",
                "(SELECT wc.title FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_title",
                "(SELECT wc.status FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_status",
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', pm.public_id, 'title', pm.title, 'status', pm.status)), ']')
                  FROM project_module_tasks pmt
                  INNER JOIN project_modules pm ON pm.id = pmt.module_id
                  WHERE pmt.task_id = t.id AND pmt.deleted_at IS NULL AND pm.deleted_at IS NULL
                ) AS modules",
            ])
            ->where('t.public_id', '=', $publicId);
        $this->applyOrganizationScope($qb, $organizationId, 't', 'p');
        if ($forUpdate) {
            $qb->lockForUpdate();
        }
        return $qb->first();
    }

    /**
     * Lock existing task rows in stable numeric order after lease rows have been
     * locked. Returns the task IDs keyed by public ID for subsequent authorization.
     *
     * @param list<string> $publicIds
     * @return array<string,int>
     */
    public function lockRowsForMutation(array $publicIds, ?int $organizationId = null): array
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$this->pdo->inTransaction()) {
            throw new \RuntimeException('TASK_LOCK_REQUIRES_TRANSACTION');
        }
        $publicIds = array_values(array_unique(array_filter(array_map('strval', $publicIds), static fn(string $id): bool => $id !== '')));
        sort($publicIds, SORT_STRING);
        if ($publicIds === [] || count($publicIds) > 50) {
            throw new \RuntimeException('TASK_WRITE_SET_INVALID');
        }

        $found = [];
        $lookup = $this->pdo->prepare('SELECT t.id, t.public_id FROM tasks t LEFT JOIN projects p ON p.id = t.project_id WHERE t.public_id = :public_id'
            . ($organizationId !== null ? ' AND t.organization_id = :task_organization_id AND (t.project_id IS NULL OR p.organization_id = :project_organization_id)' : ''));
        foreach ($publicIds as $publicId) {
            $params = ['public_id' => $publicId];
            if ($organizationId !== null) {
                $params['task_organization_id'] = $organizationId;
                $params['project_organization_id'] = $organizationId;
            }
            $lookup->execute($params);
            $row = $lookup->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $found[(string)$row['public_id']] = (int)$row['id'];
            }
        }
        $ids = array_values($found);
        sort($ids, SORT_NUMERIC);
        $lock = $this->pdo->prepare('SELECT id FROM tasks WHERE id = :id FOR UPDATE');
        foreach ($ids as $id) {
            $lock->execute(['id' => $id]);
            $lock->fetchColumn();
        }

        return $found;
    }

    /**
     * Serialize hierarchy changes within an organization so concurrent
     * reparentings cannot each pass a cycle check against the old graph.
     * The organization row is the stable mutex; it must be acquired before
     * task lease and task-row locks by every parent-relation writer.
     */
    public function lockOrganizationTaskGraph(int $organizationId): bool
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$this->pdo->inTransaction()) {
            throw new \RuntimeException('TASK_GRAPH_LOCK_REQUIRES_TRANSACTION');
        }
        if ($organizationId < 1) {
            throw new \RuntimeException('TASK_GRAPH_SCOPE_INVALID');
        }

        $lock = $this->pdo->prepare('SELECT id FROM organizations WHERE id = :organization_id FOR UPDATE');
        $lock->execute(['organization_id' => $organizationId]);
        return $lock->fetchColumn() !== false;
    }

    public function create(array $payload, ?int $organizationId = null): void
    {
        $this->scopePayload($payload, $organizationId);
        (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->insert($payload);
    }

    public function taskIdByPublicId(string $taskPublicId, ?int $organizationId = null): ?int
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->select(['id'])
            ->where('public_id', '=', $taskPublicId)
            ->whereNull('deleted_at');
        $this->applyOrganizationScope($qb, $organizationId, null, null);
        $row = $qb->first();
        $id = $row['id'] ?? false;

        return $id !== false ? (int)$id : null;
    }

    public function createRelation(array $payload, ?int $organizationId = null): void
    {
        if ($organizationId !== null && $organizationId > 0) {
            $parentId = (int)($payload['parent_task_id'] ?? 0);
            $childId = (int)($payload['child_task_id'] ?? 0);
            if ($parentId <= 0 || $childId <= 0 || !$this->sameOrganization($parentId, $childId, $organizationId)) {
                throw new \InvalidArgumentException('Parent and child tasks must belong to the same organization');
            }
        }
        (new QueryBuilder($this->pdo))
            ->from('task_relations')
            ->insert($payload);
    }

    public function updateSubtaskRelationByChildTaskId(int $childTaskId, array $set): bool
    {
        if ($set === []) {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('task_relations')
            ->where('child_task_id', '=', $childTaskId)
            ->where('relation_type', '=', 'subtask')
            ->update($set) > 0;
    }

    public function deleteSubtaskRelationByChildTaskId(int $childTaskId): bool
    {
        return (new QueryBuilder($this->pdo))
            ->from('task_relations')
            ->where('child_task_id', '=', $childTaskId)
            ->where('relation_type', '=', 'subtask')
            ->delete() > 0;
    }

    public function hasCycleAncestor(int $childTaskId, int $candidateParentId): bool
    {
        $visited = [$candidateParentId];
        $currentId = $candidateParentId;
        $depth = 0;
        $maxDepth = 50;

        while ($depth < $maxDepth) {
            $row = (new QueryBuilder($this->pdo))
                ->from('task_relations')
                ->select(['parent_task_id'])
                ->where('child_task_id', '=', $currentId)
                ->where('relation_type', '=', 'subtask')
                ->first();

            if ($row === null) {
                return false;
            }

            $parentId = (int)$row['parent_task_id'];
            if ($parentId === $childTaskId) {
                return true;
            }

            if (in_array($parentId, $visited, true)) {
                return false;
            }

            $visited[] = $parentId;
            $currentId = $parentId;
            $depth++;
        }

        return false;
    }

    public function nextSortOrderForParentTaskId(int $parentTaskId): int
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('task_relations')
            ->select(['MAX(sort_order) AS max_sort_order'])
            ->where('parent_task_id', '=', $parentTaskId)
            ->where('relation_type', '=', 'subtask')
            ->first();

        return max(0, (int)($row['max_sort_order'] ?? 0)) + 10;
    }

    public function updateByPublicId(string $publicId, array $set, ?int $expectedRowVersion = null, ?int $organizationId = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');

        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('public_id', '=', $publicId);
        $this->applyOrganizationScope($qb, $organizationId, null, null);

        if ($expectedRowVersion !== null) {
            $qb->where('row_version', '=', $expectedRowVersion);
        }

        return $qb->update($set) > 0;
    }

    public function projectIdByPublicId(string $projectPublicId, ?int $organizationId = null): ?int
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('projects')
            ->select(['id'])
            ->where('public_id', '=', $projectPublicId);
        $this->applyProjectOrganizationScope($qb, $organizationId);
        $row = $qb->first();
        $id = $row['id'] ?? false;

        return $id !== false ? (int)$id : null;
    }

    public function findByTaskKey(string $taskKey, ?int $organizationId = null): ?array
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('counterparties c', 'c.public_id', '=', 'p.client_public_id')
            ->leftJoin('counterparties tc', 'tc.public_id', '=', 't.client_public_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.creator_user_id')
            ->leftJoin('users au', 'au.id', '=', 't.assignee_user_id')
            ->leftJoin('users pm', 'pm.id', '=', 'p.manager_user_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->select([
                't.*',
                't.task_key',
                't.task_key_prefix',
                't.task_sequence_number',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'p.client_public_id AS client_public_id',
                'c.title AS client_title',
                'tc.public_id AS task_client_public_id',
                'tc.title AS task_client_title',
                'p.created_by_user_id AS project_creator_user_id',
                'p.manager_user_id AS project_manager_user_id',
                'p.team_public_id AS project_team_public_id',
                'pt.title AS project_team_title',
                'pt.manager_user_id AS project_team_manager_user_id',
                'pt.member_user_ids AS project_team_member_user_ids',
                'cu.public_id AS creator_user_public_id',
                'au.public_id AS assignee_user_public_id',
                'au.full_name AS assignee_name',
                'pm.public_id AS project_manager_user_public_id',
                'pm.full_name AS project_manager_name',
            ])
            ->where('t.task_key', '=', $taskKey);
        $this->applyOrganizationScope($qb, $organizationId, 't', 'p');
        return $qb->first();
    }

    public function taskKeyExists(string $taskKey): bool
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->select(['id'])
            ->where('task_key', '=', $taskKey)
            ->whereNull('deleted_at')
            ->first();

        return $row !== null;
    }

    public function taskIdByTaskKey(string $taskKey, ?int $organizationId = null): ?int
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->select(['id'])
            ->where('task_key', '=', $taskKey)
            ->whereNull('deleted_at');
        $this->applyOrganizationScope($qb, $organizationId, null, null);
        $row = $qb->first();
        $id = $row['id'] ?? false;

        return $id !== false ? (int)$id : null;
    }

    public function createStatusHistory(array $payload): void
    {
        (new QueryBuilder($this->pdo))
            ->from('task_status_history')
            ->insert($payload);
    }

    public function softDeleteByPublicId(string $publicId, string $deletedAt, ?int $organizationId = null, ?int $expectedRowVersion = null): bool
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks')
            ->where('public_id', '=', $publicId)
            ->whereNull('deleted_at');
        $this->applyOrganizationScope($qb, $organizationId, null, null);
        if ($expectedRowVersion !== null) {
            $qb->where('row_version', '=', $expectedRowVersion);
        }
        return $qb->update([
                'deleted_at' => $deletedAt,
                'updated_at' => $deletedAt,
                'row_version' => new Expression('row_version + 1'),
            ]) > 0;
    }

    /** @return array<int,array<string,mixed>> */
    public function boardItems(array $filters, ?int $actorUserId = null, bool $actorIsRoot = false, int $limit = 500, bool $rlsScoped = false, ?int $organizationId = null): array
    {
        $sort = in_array(($filters['sort'] ?? ''), ['updated_at', 'due_at', 'priority_code', 'title'], true) ? (string)$filters['sort'] : 'updated_at';
        $order = strtoupper((string)($filters['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $qb = $this->buildListQuery($filters, $actorUserId, $actorIsRoot, $order, $rlsScoped, $organizationId)
            ->leftJoin('users u', 'u.id', '=', 't.assignee_user_id')
            ->select([
                't.public_id',
                't.task_key',
                't.task_key_prefix',
                't.task_sequence_number',
                't.title',
                't.description',
                't.status_code',
                't.priority_code',
                't.start_at',
                't.due_at',
                't.end_at',
                't.updated_at',
                't.row_version',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'p.client_public_id AS client_public_id',
                'c.title AS client_title',
                'tc.public_id AS task_client_public_id',
                'tc.title AS task_client_title',
                'u.public_id AS assignee_user_public_id',
                'u.full_name AS assignee_name',
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', tg.public_id, 'code', tg.code, 'title', tg.title, 'color', tg.color)), ']')
                  FROM entity_tags et
                  INNER JOIN tags tg ON tg.id = et.tag_id
                  WHERE et.entity_type = 'task' AND et.entity_public_id = t.public_id
                ) AS tags",
                "(SELECT wc.public_id FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_public_id",
                "(SELECT wc.title FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_title",
                "(SELECT wc.status FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN ('planned','active') LIMIT 1) AS cycle_status",
                "(SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('public_id', pm.public_id, 'title', pm.title, 'status', pm.status)), ']')
                  FROM project_module_tasks pmt
                  INNER JOIN project_modules pm ON pm.id = pmt.module_id
                  WHERE pmt.task_id = t.id AND pmt.deleted_at IS NULL AND pm.deleted_at IS NULL
                ) AS modules",
            ]);

        // Unassigned/empty values are handled inside buildListQuery (whereNull);
        // only apply the join-based filter for real user ids.
        if (!empty($filters['assignee_user_public_id'])
            && !in_array(strtolower(trim((string)$filters['assignee_user_public_id'])), ['none', 'unassigned', 'empty'], true)
        ) {
            $qb->where('u.public_id', '=', (string)$filters['assignee_user_public_id']);
        }

        if (!empty($filters['statuses']) && is_array($filters['statuses'])) {
            $statuses = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $filters['statuses']), static fn(string $v): bool => $v !== ''));
            if ($statuses !== []) {
                $qb->whereIn('t.status_code', $statuses);
            }
        }

        if (!empty($filters['search'])) {
            $this->applyTaskSearchRelevanceOrder($qb, (string)$filters['search']);
        }

        return $qb
            ->orderBy('t.' . $sort, $order)
            ->limit(min(1000, max(1, $limit)))
            ->get();
    }

    /** @return array<int,array<string,mixed>> */
    public function listAssignedOverdueOpenTasks(int $assigneeUserId, string $nowUtc, int $limit = 100): array
    {
        if ($assigneeUserId <= 0) {
            return [];
        }

        $safeLimit = min(300, max(1, $limit));

        return (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->select([
                't.public_id',
                't.task_key',
                't.title',
                't.due_at',
                't.status_code',
                'p.public_id AS project_public_id',
                'p.title AS project_title',
            ])
            ->where('t.assignee_user_id', '=', $assigneeUserId)
            ->whereNull('t.deleted_at')
            ->whereNull('t.archived_at')
            ->whereRaw(...TaskStatusSemantics::notTerminalSql($this->pdo, 't.status_code'))
            ->whereNotNull('t.due_at')
            ->where('t.due_at', '<', $nowUtc)
            ->orderBy('t.due_at', 'ASC')
            ->limit($safeLimit)
            ->get();
    }

    /** @return array{total:int,items:array<int,array<string,mixed>>} */
    public function managerOverdueDigest(int $managerUserId, string $nowUtc, int $limitProjects = 5): array
    {
        if ($managerUserId <= 0) {
            return ['total' => 0, 'items' => []];
        }

        $safeLimit = min(20, max(1, $limitProjects));
        $base = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->whereNull('t.deleted_at')
            ->whereNull('t.archived_at')
            ->whereRaw(...TaskStatusSemantics::notTerminalSql($this->pdo, 't.status_code'))
            ->whereNotNull('t.due_at')
            ->where('t.due_at', '<', $nowUtc)
            ->whereRaw('(p.manager_user_id = ? OR pt.manager_user_id = ?)', [$managerUserId, $managerUserId]);

        $total = $base->count();
        $items = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->select([
                'p.public_id AS project_public_id',
                'p.title AS project_title',
                'COUNT(*) AS overdue_count',
            ])
            ->whereNull('t.deleted_at')
            ->whereNull('t.archived_at')
            ->whereRaw(...TaskStatusSemantics::notTerminalSql($this->pdo, 't.status_code'))
            ->whereNotNull('t.due_at')
            ->where('t.due_at', '<', $nowUtc)
            ->whereRaw('(p.manager_user_id = ? OR pt.manager_user_id = ?)', [$managerUserId, $managerUserId])
            ->groupBy('p.public_id')
            ->groupBy('p.title')
            ->orderBy('overdue_count', 'DESC')
            ->limit($safeLimit)
            ->get();

        return [
            'total' => (int)$total,
            'items' => $items,
        ];
    }

    private function organizationIdFromFilters(array $filters): ?int
    {
        $id = isset($filters['organization_id']) ? (int)$filters['organization_id'] : 0;
        return $id > 0 ? $id : null;
    }

    /** Apply tenant scope only when explicitly adopted by the caller. */
    private function applyOrganizationScope(QueryBuilder $qb, ?int $organizationId, ?string $taskAlias = null, ?string $projectAlias = null): void
    {
        if ($organizationId === null || $organizationId <= 0) return;
        if (!$this->hasOrganizationColumn('tasks') || !$this->hasOrganizationColumn('projects')) {
            $qb->whereRaw('1 = 0');
            return;
        }
        $taskColumn = $taskAlias !== null ? $taskAlias . '.organization_id' : 'organization_id';
        $projectIdColumn = $projectAlias !== null ? $projectAlias . '.id' : 'project_id';
        $projectOrgColumn = $projectAlias !== null ? $projectAlias . '.organization_id' : null;
        $qb->where($taskColumn, '=', $organizationId);
        if ($projectAlias !== null) {
            $qb->whereRaw('(' . $projectIdColumn . ' IS NULL OR ' . $projectOrgColumn . ' = ?)', [$organizationId]);
        }
    }

    private function applyProjectOrganizationScope(QueryBuilder $qb, ?int $organizationId): void
    {
        if ($organizationId === null || $organizationId <= 0) return;
        if (!$this->hasOrganizationColumn('projects')) {
            $qb->whereRaw('1 = 0');
            return;
        }
        $qb->where('projects.organization_id', '=', $organizationId);
    }

    private function scopePayload(array &$payload, ?int $organizationId): void
    {
        if ($organizationId === null || $organizationId <= 0) return;
        if (!$this->hasOrganizationColumn('tasks')) {
            throw new \RuntimeException('Organization scope is unavailable for tasks');
        }
        $payload['organization_id'] = $organizationId;
    }

    private function sameOrganization(int $parentId, int $childId, int $organizationId): bool
    {
        if (!$this->hasOrganizationColumn('tasks')) return false;
        $stmt = $this->pdo->prepare('SELECT organization_id FROM tasks WHERE id IN (?, ?) ORDER BY id');
        $stmt->execute([$parentId, $childId]);
        $values = array_map(static fn($row): ?int => isset($row['organization_id']) ? (int)$row['organization_id'] : null, $stmt->fetchAll(PDO::FETCH_ASSOC));
        return count($values) === 2 && $values[0] === $organizationId && $values[1] === $organizationId;
    }

    private function hasColumn(string $table, string $column): bool
    {
        static $columns = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $columns)) {
            return $columns[$key];
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(' . $table . ')');
                foreach ($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    if ((string)($row['name'] ?? '') === $column) {
                        return $columns[$key] = true;
                    }
                }
                return $columns[$key] = false;
            }
            $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :col LIMIT 1');
            $stmt->execute(['table' => $table, 'col' => $column]);
            return $columns[$key] = $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return $columns[$key] = false;
        }
    }

    private function hasOrganizationColumn(string $table): bool
    {
        return $this->hasColumn($table, 'organization_id');
    }

    /**
     * @return array{
     *   raw: string,
     *   clean: string,
     *   canonical_key: ?string,
     *   prefix: ?string,
     *   sequence: ?int,
     *   numeric_id: ?int
     * }
     */
    private function parseSearchQuery(string $search): array
    {
        $raw = trim($search);
        // Strip leading # or № and optional space
        $clean = preg_replace('/^[#№]\s*/u', '', $raw) ?? $raw;
        $clean = trim($clean);

        $canonicalKey = null;
        $prefix = null;
        $sequence = null;
        $numericId = null;

        // Structured key pattern: e.g. "CRM-123", "CRM 123", "CRM_123", "crm-123"
        if (preg_match('/^([A-Za-z][A-Za-z0-9]{0,9})[\s\-_#]+([0-9]+)$/u', $clean, $matches)) {
            $prefix = strtoupper($matches[1]);
            $sequence = (int)$matches[2];
            $canonicalKey = $prefix . '-' . $sequence;
        } elseif (preg_match('/^[A-Za-z][A-Za-z0-9]{0,9}-[0-9]+$/', $clean)) {
            $canonicalKey = strtoupper($clean);
            $parts = explode('-', $canonicalKey, 2);
            $prefix = $parts[0];
            $sequence = (int)$parts[1];
        } elseif (ctype_digit($clean)) {
            $numericId = (int)$clean;
            $sequence = $numericId;
        }

        return [
            'raw' => $raw,
            'clean' => $clean,
            'canonical_key' => $canonicalKey,
            'prefix' => $prefix,
            'sequence' => $sequence,
            'numeric_id' => $numericId,
        ];
    }

    private function applyTaskSearchRelevanceOrder(QueryBuilder $builder, string $search): void
    {
        $parsed = $this->parseSearchQuery($search);
        $hasTaskKey = $this->hasColumn('tasks', 'task_key');
        $hasSeqNum = $this->hasColumn('tasks', 'task_sequence_number');

        if ($parsed['canonical_key'] !== null) {
            $quotedKey = $this->pdo->quote($parsed['canonical_key']);
            $quotedPrefix = $this->pdo->quote($parsed['canonical_key'] . '%');
            $cases = [];
            if ($hasTaskKey) {
                $cases[] = "WHEN t.task_key = {$quotedKey} THEN 0";
                $cases[] = "WHEN t.task_key LIKE {$quotedPrefix} THEN 1";
            }
            if ($hasSeqNum && $parsed['prefix'] !== null && $parsed['sequence'] !== null) {
                $quotedPrefixCol = $this->pdo->quote($parsed['prefix']);
                $seq = (int)$parsed['sequence'];
                $cases[] = "WHEN t.task_key_prefix = {$quotedPrefixCol} AND t.task_sequence_number = {$seq} THEN 0";
            }
            if ($cases !== []) {
                $builder->orderByRaw("CASE " . implode(' ', $cases) . " ELSE 2 END ASC");
            }
        } elseif ($parsed['numeric_id'] !== null) {
            $num = (int)$parsed['numeric_id'];
            $quotedKeyEnds = $this->pdo->quote('%-' . $num);
            $cases = [];
            if ($hasSeqNum) {
                $cases[] = "WHEN t.task_sequence_number = {$num} THEN 0";
            }
            $cases[] = "WHEN t.id = {$num} THEN 1";
            if ($hasTaskKey) {
                $cases[] = "WHEN t.task_key LIKE {$quotedKeyEnds} THEN 2";
            }
            if ($cases !== []) {
                $builder->orderByRaw("CASE " . implode(' ', $cases) . " ELSE 3 END ASC");
            }
        } else {
            $clean = trim($parsed['clean']);
            if ($clean !== '') {
                $quotedExact = $this->pdo->quote($clean);
                $quotedPrefix = $this->pdo->quote($clean . '%');
                $builder->orderByRaw("CASE WHEN t.title = {$quotedExact} THEN 0 WHEN t.title LIKE {$quotedPrefix} THEN 1 ELSE 2 END ASC");
            }
        }
    }

    private function buildListQuery(array $filters, ?int $actorUserId, bool $actorIsRoot, string $order = 'DESC', bool $rlsScoped = false, ?int $organizationId = null): QueryBuilder
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('tasks t')
            ->leftJoin('projects p', 'p.id', '=', 't.project_id')
            ->leftJoin('teams pt', 'pt.public_id', '=', 'p.team_public_id')
            ->leftJoin('counterparties c', 'c.public_id', '=', 'p.client_public_id')
            ->leftJoin('counterparties tc', 'tc.public_id', '=', 't.client_public_id');

        $this->applyOrganizationScope($qb, $organizationId, 't', 'p');

        // Задачи архивных проектов скрыты по умолчанию. Флаг вычисляется до
        // WHERE-секции: он нужен и подзапросу include_ancestors, чтобы
        // «родитель по фильтру» находился только через детей, которые сами
        // видны в текущем режиме списка.
        $includeArchivedProjects = in_array(
            strtolower(trim((string)($filters['include_archived_projects'] ?? ''))),
            ['1', 'true', 'yes', 'on'],
            true
        );
        $archiveMode = ($filters['archived'] ?? '0') === '1';

        if (!$archiveMode) {
            $qb->whereNull('t.archived_at')
                ->whereNull('t.deleted_at');

            // Задачи архивных проектов скрыты по умолчанию. Счётчики дашборда
            // (DashboardRepository::buildVisibleTasksQuery) и аналитики уже
            // фильтруют `p.archived_at`, а список — нет, из-за чего KPI
            // «Активные задачи» и список по его же ссылке (`tasks&kpi=active`)
            // показывали разные числа на одном и том же наборе фильтров.
            // Явный `include_archived_projects=1` возвращает эти задачи
            // (в том числе в выгрузке и на канбане). Задачи без проекта
            // остаются видимыми: LEFT JOIN даёт p.archived_at = NULL.
            // Просмотр архива (`archived=1`) намеренно не сужается — он и так
            // запрашивает архивные сущности явно.
            if (!$includeArchivedProjects) {
                $qb->whereNull('p.archived_at');
            }
        }

        // Видимость дочерней задачи для include_ancestors подчиняется тем же
        // правилам, что и основной список (мягко удалённые, архивные, задачи
        // архивных проектов). Без этого архивная подзадача со статусом из
        // фильтра вытягивала своего завершённого родителя в выборку по
        // статусу, хотя среди видимых детей совпадений нет.
        $childVisibilitySql = '';
        if (!$archiveMode) {
            $childVisibilitySql .= ' AND child.deleted_at IS NULL AND child.archived_at IS NULL';
            if (!$includeArchivedProjects) {
                $childVisibilitySql .= ' AND (child.project_id IS NULL'
                    . ' OR child.project_id NOT IN (SELECT ap.id FROM projects ap WHERE ap.archived_at IS NOT NULL))';
            }
        }

        $ancestorMatchSql = null;
        $ancestorMatchBindings = [];
        if (!empty($filters['status'])) {
            $statusParts = $this->splitFilterList((string)$filters['status']);
            $expandedStatuses = $this->expandStatusAliases($statusParts);
            $includeAncestors = in_array(
                strtolower(trim((string)($filters['include_ancestors'] ?? ''))),
                ['1', 'true', 'yes', 'on'],
                true
            );
            if ($includeAncestors && $expandedStatuses !== []) {
                // В режиме иерархии: показываем задачи с нужным статусом И их
                // родительские задачи (даже в другом статусе), чтобы дерево
                // сохраняло вложенность при фильтрации.
                $placeholders = implode(', ', array_fill(0, count($expandedStatuses), '?'));
                $ancestorMatchSql = 't.id IN ('
                    . 'SELECT tr.parent_task_id FROM task_relations tr'
                    . ' INNER JOIN tasks child ON child.id = tr.child_task_id'
                    . ' WHERE tr.relation_type = ?'
                    . ' AND child.status_code IN (' . $placeholders . ')'
                    . $childVisibilitySql
                    . ')';
                $ancestorMatchBindings = array_merge(['subtask'], $expandedStatuses);
                $qb->whereRaw(
                    '(t.status_code IN (' . $placeholders . ') OR ' . $ancestorMatchSql . ')',
                    array_merge($expandedStatuses, $ancestorMatchBindings)
                );
            } elseif (count($expandedStatuses) === 1) {
                $qb->where('t.status_code', '=', $expandedStatuses[0]);
            } elseif (count($expandedStatuses) > 1) {
                $qb->whereIn('t.status_code', $expandedStatuses);
            }
        }

        if (!empty($filters['priority'])) {
            $qb->where('t.priority_code', '=', (string)$filters['priority']);
        }

        $excludeStatuses = [];
        if (!empty($filters['exclude_statuses'])) {
            $excludeStatuses = $this->splitFilterList((string)$filters['exclude_statuses']);
        }
        if (!empty($filters['hide_done']) || !empty($filters['active_only'])) {
            $excludeStatuses = array_merge($excludeStatuses, TaskStatusSemantics::terminalCodes($this->pdo));
        }
        // В режиме иерархии (include_ancestors) завершённый родитель остаётся
        // видимым ТОЛЬКО как рамка дерева — когда он ведёт к видимому ребёнку,
        // попавшему в фильтр по статусу. Раньше исключение завершённых статусов
        // отключалось целиком, из-за чего в список попадали любые завершённые
        // задачи, а не только родительские.
        if ($excludeStatuses !== []) {
            $expandedExclude = $this->expandStatusAliases($excludeStatuses);
            $placeholders = implode(', ', array_fill(0, count($expandedExclude), '?'));
            if ($ancestorMatchSql !== null) {
                $qb->whereRaw(
                    '(t.status_code NOT IN (' . $placeholders . ') OR ' . $ancestorMatchSql . ')',
                    array_merge($expandedExclude, $ancestorMatchBindings)
                );
            } else {
                $qb->whereRaw('t.status_code NOT IN (' . $placeholders . ')', $expandedExclude);
            }
        }

        if (!empty($filters['tag_public_id'])) {
            $tagParts = $this->splitFilterList($filters['tag_public_id']);
            $wantsNone = $this->listWantsNone($tagParts);
            $ids = $this->listWithoutNone($tagParts);
            if ($wantsNone && $ids === []) {
                $qb->whereRaw(
                    'NOT EXISTS (SELECT 1 FROM entity_tags etn WHERE etn.entity_type = ? AND etn.entity_public_id = t.public_id)',
                    ['task']
                );
            } elseif ($wantsNone) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    '(NOT EXISTS (SELECT 1 FROM entity_tags etn WHERE etn.entity_type = ? AND etn.entity_public_id = t.public_id)'
                    . ' OR EXISTS (SELECT 1 FROM entity_tags et INNER JOIN tags tg ON tg.id = et.tag_id WHERE et.entity_type = ? AND et.entity_public_id = t.public_id AND tg.public_id IN (' . $placeholders . ')))',
                    array_merge(['task', 'task'], $ids)
                );
            } elseif ($ids !== []) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    'EXISTS (SELECT 1 FROM entity_tags et INNER JOIN tags tg ON tg.id = et.tag_id WHERE et.entity_type = ? AND et.entity_public_id = t.public_id AND tg.public_id IN (' . $placeholders . '))',
                    array_merge(['task'], $ids)
                );
            }
            // else: only commas/whitespace were given — nothing to filter by.
        }

        if (!empty($filters['project_public_id'])) {
            $projectParts = $this->splitFilterList($filters['project_public_id']);
            $wantsNone = $this->listWantsNone($projectParts);
            $ids = $this->listWithoutNone($projectParts);
            if ($wantsNone && $ids === []) {
                $qb->whereNull('p.public_id');
            } elseif ($wantsNone) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw('(p.public_id IS NULL OR p.public_id IN (' . $placeholders . '))', $ids);
            } elseif ($ids !== []) {
                $qb->whereIn('p.public_id', $ids);
            }
            // else: only commas/whitespace were given — nothing to filter by.
        }

        if (array_key_exists('hierarchy_public_ids', $filters)) {
            $ids = array_values(array_filter(array_map(
                static fn($value): string => trim((string)$value),
                (array)$filters['hierarchy_public_ids']
            ), static fn(string $value): bool => $value !== ''));
            if ($ids === []) {
                $qb->whereRaw('1 = 0');
            } else {
                $qb->whereIn('t.public_id', $ids);
            }
        }

        if (!empty($filters['assignee_user_public_id'])) {
            $assigneeParts = $this->splitFilterList($filters['assignee_user_public_id']);
            $wantsNone = $this->listWantsNone($assigneeParts);
            $ids = $this->listWithoutNone($assigneeParts);
            if ($wantsNone && $ids === []) {
                $qb->whereNull('t.assignee_user_id');
            } elseif ($wantsNone) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    '(t.assignee_user_id IS NULL OR EXISTS (SELECT 1 FROM users au2 WHERE au2.id = t.assignee_user_id AND au2.public_id IN (' . $placeholders . ')))',
                    $ids
                );
            } elseif ($ids !== []) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    'EXISTS (SELECT 1 FROM users au2 WHERE au2.id = t.assignee_user_id AND au2.public_id IN (' . $placeholders . '))',
                    $ids
                );
            }
        }

        if (!empty($filters['manager_user_public_id'])) {
            $managerParts = $this->splitFilterList($filters['manager_user_public_id']);
            $wantsNone = $this->listWantsNone($managerParts);
            $ids = $this->listWithoutNone($managerParts);
            if ($wantsNone && $ids === []) {
                $qb->whereRaw('(p.manager_user_id IS NULL AND pt.manager_user_id IS NULL)');
            } elseif ($wantsNone) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    '((p.manager_user_id IS NULL AND pt.manager_user_id IS NULL) OR EXISTS (SELECT 1 FROM projects pm2 LEFT JOIN teams pmt ON pmt.public_id = pm2.team_public_id JOIN users pmu ON (pmu.id = pm2.manager_user_id OR pmu.id = pmt.manager_user_id) WHERE pm2.id = t.project_id AND pmu.public_id IN (' . $placeholders . ')))',
                    $ids
                );
            } elseif ($ids !== []) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    'EXISTS (SELECT 1 FROM projects pm2 LEFT JOIN teams pmt ON pmt.public_id = pm2.team_public_id JOIN users pmu ON (pmu.id = pm2.manager_user_id OR pmu.id = pmt.manager_user_id) WHERE pm2.id = t.project_id AND pmu.public_id IN (' . $placeholders . '))',
                    $ids
                );
            }
        }

        if (!empty($filters['cycle_public_id'])) {
            $cycleParts = $this->splitFilterList($filters['cycle_public_id']);
            $wantsNone = $this->listWantsNone($cycleParts);
            $ids = $this->listWithoutNone($cycleParts);
            if ($wantsNone && $ids === []) {
                $qb->whereRaw(
                    'NOT EXISTS (SELECT 1 FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN (\'planned\',\'active\'))'
                );
            } elseif ($wantsNone) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    '(NOT EXISTS (SELECT 1 FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.deleted_at IS NULL AND wc.status IN (\'planned\',\'active\')) OR EXISTS (SELECT 1 FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.public_id IN (' . $placeholders . ') AND wc.deleted_at IS NULL))',
                    $ids
                );
            } elseif ($ids !== []) {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $qb->whereRaw(
                    'EXISTS (SELECT 1 FROM cycle_tasks ct INNER JOIN work_cycles wc ON wc.id = ct.cycle_id WHERE ct.task_id = t.id AND ct.deleted_at IS NULL AND wc.public_id IN (' . $placeholders . ') AND wc.deleted_at IS NULL)',
                    $ids
                );
            }
        }

        if (!empty($filters['module_public_id'])) {
            $qb->whereRaw(
                'EXISTS (SELECT 1 FROM project_module_tasks pmt INNER JOIN project_modules pm ON pm.id = pmt.module_id WHERE pmt.task_id = t.id AND pmt.deleted_at IS NULL AND pm.public_id = ? AND pm.deleted_at IS NULL)',
                [(string)$filters['module_public_id']]
            );
        }

        if (!empty($filters['client_public_id'])) {
            $clientPublicId = (string)$filters['client_public_id'];
            $qb->whereRaw('(p.client_public_id = ? OR t.client_public_id = ?)', [$clientPublicId, $clientPublicId]);
        }

        // RLS for an executor-role external guest: scope tasks to the
        // project(s) they've been explicitly granted (external_user_project_
        // access), never by counterparty. Grants are project-level, so a
        // task is in scope purely by living in one of those projects —
        // mirrors the observer's "everything for my counterparty" breadth,
        // just narrowed to specific projects instead. Key presence (even []
        // ) means the executor scope is active; zero grants must return zero
        // rows, not an unscoped query.
        if (array_key_exists('executor_project_ids', $filters)) {
            $ids = array_values(array_filter(array_map('intval', (array)$filters['executor_project_ids']), static fn(int $v): bool => $v > 0));
            if ($ids === []) {
                $qb->whereRaw('1 = 0');
            } else {
                $qb->whereIn('p.id', $ids);
            }
        }

        if (!empty($filters['team_public_id'])) {
            $qb->where('p.team_public_id', '=', (string)$filters['team_public_id']);
        }

        if (!empty($filters['search'])) {
            $parsed = $this->parseSearchQuery((string)$filters['search']);
            $hasTaskKey = $this->hasColumn('tasks', 'task_key');
            $hasSeqNum = $this->hasColumn('tasks', 'task_sequence_number');

            $conditions = [];
            $params = [];

            $term = '%' . LikeEscaper::escape($parsed['raw']) . '%';
            $conditions[] = 't.title LIKE ?';
            $params[] = $term;
            $conditions[] = 't.description LIKE ?';
            $params[] = $term;

            if ($parsed['clean'] !== '' && $parsed['clean'] !== $parsed['raw']) {
                $cleanTerm = '%' . LikeEscaper::escape($parsed['clean']) . '%';
                $conditions[] = 't.title LIKE ?';
                $params[] = $cleanTerm;
                $conditions[] = 't.description LIKE ?';
                $params[] = $cleanTerm;
            }

            if ($parsed['canonical_key'] !== null) {
                if ($hasTaskKey) {
                    $conditions[] = 't.task_key = ?';
                    $params[] = $parsed['canonical_key'];
                    $conditions[] = 't.task_key LIKE ?';
                    $params[] = $parsed['canonical_key'] . '%';
                }
                if ($hasSeqNum && $parsed['prefix'] !== null && $parsed['sequence'] !== null) {
                    $conditions[] = '(t.task_key_prefix = ? AND t.task_sequence_number = ?)';
                    $params[] = $parsed['prefix'];
                    $params[] = $parsed['sequence'];
                }
            } elseif ($parsed['numeric_id'] !== null) {
                $conditions[] = 't.id = ?';
                $params[] = $parsed['numeric_id'];
                if ($hasSeqNum) {
                    $conditions[] = 't.task_sequence_number = ?';
                    $params[] = $parsed['numeric_id'];
                }
                if ($hasTaskKey) {
                    $conditions[] = 't.task_key = ?';
                    $params[] = (string)$parsed['numeric_id'];
                    $conditions[] = 't.task_key LIKE ?';
                    $params[] = '%-' . $parsed['numeric_id'];
                }
            } else {
                if ($hasTaskKey) {
                    $conditions[] = 't.task_key LIKE ?';
                    $params[] = $term;
                }
            }

            $qb->whereRaw('(' . implode(' OR ', $conditions) . ')', $params);
        }

        // Delta sync. `updated_since` keeps its original meaning (the task row
        // itself changed). `estimates_updated_since` additionally reports tasks
        // whose estimates changed, because assigning or removing an estimate
        // writes only to task_estimates and never touches tasks.updated_at.
        // Soft-deleted estimate rows keep their updated_at, so removals travel
        // in the same delta.
        $taskUpdatedSince = trim((string)($filters['updated_since'] ?? ''));
        $estimatesUpdatedSince = trim((string)($filters['estimates_updated_since'] ?? ''));
        if ($taskUpdatedSince !== '' && $estimatesUpdatedSince !== '') {
            $qb->whereRaw(
                '(t.updated_at >= ? OR EXISTS ('
                . 'SELECT 1 FROM task_estimates te_sync'
                . ' WHERE te_sync.task_id = t.id AND te_sync.updated_at >= ?))',
                [$taskUpdatedSince, $estimatesUpdatedSince]
            );
        } elseif ($taskUpdatedSince !== '') {
            $qb->where('t.updated_at', '>=', $taskUpdatedSince);
        } elseif ($estimatesUpdatedSince !== '') {
            $qb->whereRaw(
                '(t.updated_at >= ? OR EXISTS ('
                . 'SELECT 1 FROM task_estimates te_sync'
                . ' WHERE te_sync.task_id = t.id AND te_sync.updated_at >= ?))',
                [$estimatesUpdatedSince, $estimatesUpdatedSince]
            );
        }

        if (!empty($filters['start_at_from'])) {
            $startFrom = trim((string)$filters['start_at_from']);
            $qb->where('t.start_at', '>=', strpos($startFrom, ':') !== false ? $startFrom : $startFrom . ' 00:00:00');
        }

        if (!empty($filters['start_at_to'])) {
            $startTo = trim((string)$filters['start_at_to']);
            $qb->where('t.start_at', '<=', strpos($startTo, ':') !== false ? $startTo : $startTo . ' 23:59:59');
        }

        if (!empty($filters['due_at'])) {
            $day = (string)$filters['due_at'];
            $qb->where('t.due_at', '>=', $day . ' 00:00:00')
                ->where('t.due_at', '<=', $day . ' 23:59:59');
        }

        if (!empty($filters['due_at_from'])) {
            // A plain date ('Y-m-d') means the start of that day; a full
            // timestamp ('Y-m-d H:i:s') is used as-is (client-computed, e.g.
            // for the overdue preset resolved in the user's own timezone).
            $dueFrom = trim((string)$filters['due_at_from']);
            $qb->where('t.due_at', '>=', strpos($dueFrom, ':') !== false ? $dueFrom : $dueFrom . ' 00:00:00');
        }

        if (!empty($filters['due_at_to'])) {
            $dueTo = trim((string)$filters['due_at_to']);
            $qb->where('t.due_at', '<=', strpos($dueTo, ':') !== false ? $dueTo : $dueTo . ' 23:59:59');
        }

        if (!empty($filters['due'])) {
            // Presets resolve in the app timezone (APP_TIMEZONE, default
            // Europe/Moscow) so they match what users see in the browser.
            $duePreset = strtolower(trim((string)$filters['due']));
            if ($duePreset === 'overdue') {
                // Due in the past and not finished (matches the old client-side logic).
                $qb->whereNotNull('t.due_at')
                    ->where('t.due_at', '<', date('Y-m-d H:i:s'))
                    ->whereRaw(...TaskStatusSemantics::notTerminalSql($this->pdo, 't.status_code'));
            } elseif ($duePreset === 'today') {
                $day = date('Y-m-d');
                $qb->whereNotNull('t.due_at')
                    ->where('t.due_at', '>=', $day . ' 00:00:00')
                    ->where('t.due_at', '<=', $day . ' 23:59:59');
            } elseif ($duePreset === 'week') {
                $day = date('Y-m-d');
                $weekEnd = date('Y-m-d', strtotime($day . ' +6 days'));
                $qb->whereNotNull('t.due_at')
                    ->where('t.due_at', '>=', $day . ' 00:00:00')
                    ->where('t.due_at', '<=', $weekEnd . ' 23:59:59');
            }
        }

        $cursor = $this->cursorCodec->decode((string)($filters['cursor'] ?? ''));
        if (!is_array($cursor) && !empty($filters['after_id'])) {
            $afterPublicId = trim((string)$filters['after_id']);
            if ($afterPublicId !== '') {
                $afterSql = 'SELECT updated_at, public_id FROM tasks WHERE public_id = ? AND deleted_at IS NULL';
                $afterParams = [$afterPublicId];
                if ($organizationId !== null && $organizationId > 0) {
                    $afterSql .= ' AND organization_id = ?';
                    $afterParams[] = $organizationId;
                }
                $afterSql .= ' LIMIT 1';
                $afterStmt = $this->pdo->prepare($afterSql);
                $afterStmt->execute($afterParams);
                $afterRow = $afterStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($afterRow)) {
                    $cursor = [
                        'updated_at' => (string)($afterRow['updated_at'] ?? ''),
                        'public_id' => (string)($afterRow['public_id'] ?? ''),
                    ];
                } else {
                    $qb->whereRaw('1 = 0');
                }
            }
        }
        if (is_array($cursor)) {
            $cursorUpdatedAt = (string)($cursor['updated_at'] ?? '');
            $cursorPublicId = (string)($cursor['public_id'] ?? '');
            if ($cursorUpdatedAt !== '' && $cursorPublicId !== '') {
                if ($order === 'ASC') {
                    $qb->whereRaw('(t.updated_at > ? OR (t.updated_at = ? AND t.public_id > ?))', [$cursorUpdatedAt, $cursorUpdatedAt, $cursorPublicId]);
                } else {
                    $qb->whereRaw('(t.updated_at < ? OR (t.updated_at = ? AND t.public_id < ?))', [$cursorUpdatedAt, $cursorUpdatedAt, $cursorPublicId]);
                }
            }
        }

        // When the service layer signals that row-level security has already
        // been applied (an external user scoped to their counterparty or granted
        // projects), skip the team/creator/manager access gate. The rlsScoped
        // flag is set exclusively by the service layer — it MUST NOT be derived
        // from user-supplied filter keys, as that would let an internal user
        // bypass the gate by injecting client_public_id or executor_project_ids.

        // An internal actor holding task.manage sees every task of their
        // workspace (permission = capability). The flag is assigned by the
        // service layer from the actor's own permission envelope — never taken
        // from request input — for the same reason rlsScoped is a parameter:
        // a client-supplied filter key must not be able to open this gate.
        if (!$actorIsRoot
            && !$rlsScoped
            && empty($filters['can_manage_all_tasks'])
            && $actorUserId !== null && $actorUserId > 0) {
            $accessibleTeamIds = array_values(array_filter(
                array_map(static fn($value): string => trim((string)$value), (array)($filters['accessible_team_public_ids'] ?? [])),
                static fn(string $value): bool => $value !== ''
            ));

            $params = [$actorUserId, $actorUserId, $actorUserId, $actorUserId];
            $sql = '(t.creator_user_id = ? OR t.assignee_user_id = ? OR p.created_by_user_id = ? OR p.manager_user_id = ?';
            if ($accessibleTeamIds !== []) {
                $placeholders = implode(', ', array_fill(0, count($accessibleTeamIds), '?'));
                $sql .= ' OR p.team_public_id IN (' . $placeholders . ')';
                $params = array_merge($params, $accessibleTeamIds);
            }
            $sql .= ')';

            $qb->whereRaw($sql, $params);
        }

        return $qb;
    }

    /**
     * Splits a comma-separated filter value into a trimmed, non-empty list.
     * Supports both single values ('p1') and multi-select lists ('p1,p2').
     *
     * @return list<string>
     */
    private function splitFilterList(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $parts = array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn(string $part): bool => $part !== ''
        ));
        return $parts;
    }

    /**
     * True when a filter list contains a '__none'/'none' marker meaning "items
     * without a value" (e.g. tasks without an assignee/project/cycle/manager).
     *
     * @param list<string> $parts
     */
    private function listWantsNone(array $parts): bool
    {
        foreach ($parts as $part) {
            if (in_array(strtolower($part), ['none', 'unassigned', 'empty', '__none'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Filter list without the '__none'/'none' markers, keeping only real ids.
     *
     * @param list<string> $parts
     * @return list<string>
     */
    private function listWithoutNone(array $parts): array
    {
        return array_values(array_filter(
            $parts,
            static fn(string $part): bool => !in_array(strtolower($part), ['none', 'unassigned', 'empty', '__none'], true)
        ));
    }

    /**
     * Expands status codes with bidirectional aliases so that filtering by 'todo'
     * also matches 'new', filtering by 'done' also matches 'completed', etc.
     *
     * @param list<string> $statuses
     * @return list<string>
     */
    private function expandStatusAliases(array $statuses): array
    {
        $aliasMap = [
            'todo' => ['todo', 'new'],
            'new' => ['todo', 'new'],
            'done' => ['done', 'completed'],
            'completed' => ['done', 'completed'],
            'canceled' => ['canceled', 'cancelled'],
            'cancelled' => ['canceled', 'cancelled'],
        ];

        $expanded = [];
        foreach ($statuses as $st) {
            $stLower = strtolower(trim((string)$st));
            if ($stLower === '') {
                continue;
            }
            if (isset($aliasMap[$stLower])) {
                foreach ($aliasMap[$stLower] as $alias) {
                    if (!in_array($alias, $expanded, true)) {
                        $expanded[] = $alias;
                    }
                }
            } else {
                if (!in_array($stLower, $expanded, true)) {
                    $expanded[] = $stLower;
                }
            }
        }

        return $expanded;
    }
}
