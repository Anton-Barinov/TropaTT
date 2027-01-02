<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Team\TeamRepository;
use Api\Model\Subtask\SubtaskRepository;
use Api\Model\Task\TaskRepository;
use Api\Model\Task\TaskKeyCounterRepository;
use Api\Model\Task\TaskRelationRepository;
use Api\Model\Estimate\TaskEstimateRepository;
use Api\Model\Project\ProjectRepository;
use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Support\AppLog;
use Api\System\Library\Support\Ulid;
use PDOException;

final class TaskService
{
    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly ProjectService $projects,
        private readonly TeamRepository $teams,
        private readonly ?NotificationService $notifications = null,
        private readonly ?AiSemanticIndexService $semanticIndex = null,
        private readonly ?TaskActivityService $activity = null,
        private readonly ?TaskKeyService $taskKeys = null,
        private readonly ?TaskKeyCounterRepository $keyCounters = null,
        private readonly ?ProjectRepository $projectRepo = null,
        private readonly ?HtmlSanitizer $htmlSanitizer = null,
        private readonly ?ExternalUserService $externalUsers = null,
        private readonly ?SubtaskRepository $subtasks = null,
        private readonly ?SettingService $settings = null,
        private readonly ?\PDO $pdo = null,
        private readonly ?AgentLeaseService $agentLeases = null,
        private readonly ?TaskRelationRepository $taskRelations = null,
        private readonly ?TaskEstimateRepository $taskEstimates = null
    )
    {
    }

    /**
     * Normalize a rate override input value (nullable, non-negative decimal).
     */
    private function normalizeRateInput(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $rate = (float)$value;
        return $rate < 0 ? null : $rate;
    }

    /**
     * Normalize a task date input into the `Y-m-d H:i:s` (UTC) literal the
     * `tasks` table stores.
     *
     * The REST and MCP contracts advertise `due_at`/`start_at`/`end_at` as
     * ISO 8601, so callers legitimately send `2026-09-30T00:00:00Z`. Writing that
     * literal straight into the DATETIME column made MySQL reject the statement
     * and the caller received an opaque "Controller invocation failed" instead
     * of a created task (MCP `crm_task action=create`). Values that are already
     * storage-ready (date-only, `Y-m-d H:i:s`) keep the exact same bytes, so the
     * change is invisible to every existing caller.
     */
    private function normalizeTaskDate(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw) === 1) {
            return $raw;
        }

        try {
            // A value without an explicit zone is treated as UTC, matching how the
            // platform stores timestamps (gmdate()), so the result does not depend on
            // the hosting timezone.
            $hasZone = preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw) === 1;
            $date = new \DateTimeImmutable($hasZone ? $raw : $raw . ' UTC', new \DateTimeZone('UTC'));

            return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            AppLog::error('[TaskService::normalizeTaskDate] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Whether the actor may set task rate overrides (TZ 8.5).
     */
    private function actorCanManageRates(array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }
        return in_array('finance.rate.manage', (array)($actor['permission_codes'] ?? []), true);
    }

    /**
     * Empty, well-formed list envelope. Used when access scoping cannot be
     * satisfied, so callers get a normal (empty) page rather than an unscoped one.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function emptyListResult(array $filters): array
    {
        $limit = (int)($filters['limit'] ?? 20) === 0 ? 0 : min(100, max(1, (int)($filters['limit'] ?? 20)));

        return [
            'items' => [],
            'meta' => [
                'pagination_mode' => 'offset',
                'pagination' => [
                    'page' => 1,
                    'limit' => $limit,
                    'total' => 0,
                    'pages' => 0,
                ],
            ],
        ];
    }

    public function list(array $filters, array $actor): array
    {
        // Captured before the query so a delta client can advance its
        // watermark to a value that is guaranteed to cover this snapshot.
        $syncCapturedAt = gmdate('Y-m-d H:i:s');
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        // Strict per-project access check only for a single project filter; a
        // comma-separated multi-project list goes straight to the repository,
        // which scopes results by the actor's own access rules anyway.
        $projectFilter = trim((string)($filters['project_public_id'] ?? ''));
        if ($projectFilter !== ''
            && strpos($projectFilter, ',') === false
            && !in_array(strtolower($projectFilter), ['none', 'unassigned', 'empty', '__none'], true)
            && !$this->projects->get($projectFilter, $actor)
        ) {
            return $this->emptyListResult($filters);
        }

        $filters['accessible_team_public_ids'] = $this->accessibleTeamPublicIds($actor);
        // Permission = capability: an internal actor holding task.manage sees
        // every task of their workspace, not only the ones they own. Assigned
        // here (never merged from request input) so the repository gate can
        // drop the ownership predicate without trusting client-supplied keys.
        $filters['can_manage_all_tasks'] = ActorPermission::canManageTasks($actor);

        // RLS: external users can only see tasks for their counterparty.
        // Fail closed. An external actor whose counterparty cannot be resolved
        // (missing/broken contact link, or the service not wired) must see
        // nothing. Previously the scoping filter was simply skipped in that
        // case, leaving the query unscoped and returning every counterparty's
        // tasks to a client-portal user.
        $rlsScoped = false;
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $actorId = (int)($actor['id'] ?? 0);
            $externalRole = $this->externalUsers ? $this->externalUsers->getExternalRole($actorId) : ExternalUserService::ROLE_OBSERVER;

            if ($externalRole === ExternalUserService::ROLE_EXECUTOR) {
                $filters['executor_project_ids'] = $this->externalUsers
                    ? $this->externalUsers->getExecutorProjectIds($actorId)
                    : [];
            } else {
                $cpPublicId = $this->externalUsers
                    ? $this->externalUsers->getCounterpartyPublicId($actorId)
                    : '';

                if ($cpPublicId === '') {
                    return $this->emptyListResult($filters);
                }

                $filters['client_public_id'] = $cpPublicId;
            }
            $rlsScoped = true;
        }

        $result = $this->tasks->list(
            $filters,
            (int)($actor['id'] ?? 0),
            (bool)($actor['is_root'] ?? false),
            $rlsScoped,
            $organizationId
        );

        $items = (array)($result['items'] ?? []);
        $mode = (string)($result['mode'] ?? 'offset');
        $limit = (int)($result['limit'] ?? 20);
        $total = isset($result['total']) ? (int)$result['total'] : null;
        $page = (int)($result['page'] ?? 1);
        $nextCursor = isset($result['next_cursor']) ? (string)$result['next_cursor'] : null;
        $hasMore = (bool)($result['has_more'] ?? false);

        $meta = [
            'pagination_mode' => $mode,
        ];

        if ($mode === 'cursor') {
            $meta['cursor'] = [
                'next' => $nextCursor,
                'has_more' => $hasMore,
                'limit' => $limit,
            ];
        } else {
            $meta['pagination'] = [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $limit > 0 ? (int)ceil((int)$total / $limit) : 1,
            ];
        }

        if (isset($result['hierarchy']) && is_array($result['hierarchy'])) {
            $meta['hierarchy'] = $result['hierarchy'];
        }

        if (!empty($filters['updated_since']) || !empty($filters['estimates_updated_since'])) {
            $sync = [];
            if (!empty($filters['updated_since'])) {
                $sync['updated_since'] = (string)$filters['updated_since'];
            }
            if (!empty($filters['estimates_updated_since'])) {
                $sync['estimates_updated_since'] = (string)$filters['estimates_updated_since'];
            }
            // Use server_time (not the max updated_at of the page) as the next
            // watermark: a task matched through an estimate change may carry an
            // older tasks.updated_at, so the page maximum would move backwards.
            $sync['server_time'] = $syncCapturedAt;
            $meta['sync'] = $sync;
        }

        if (!empty($filters['with_status_counts'])) {
            // Real per-status totals for the filtered/visible set (ignores the
            // page limit). Kanban uses this to show full column counters while
            // cards are still being loaded in chunks.
            $meta['status_counts'] = $this->tasks->countByStatus(
                $filters,
                (int)($actor['id'] ?? 0),
                (bool)($actor['is_root'] ?? false),
                $rlsScoped,
                $organizationId
            );
        }

        $items = array_map(fn(array $item): array => $this->sanitizeTask($item, $actor), $items);

        if (!empty($filters['with_estimates'])) {
            $items = $this->attachEstimates($items);
        }

        return [
            'items' => $items,
            'meta' => $meta,
        ];
    }

    public function create(array $input, array $actor, bool $historical = false): array|string
    {
        if (trim((string)($input['title'] ?? '')) === '') {
            return 'TITLE_REQUIRED';
        }
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        // RLS: external users may only create tasks inside a project that
        // already belongs to their own counterparty (checked below via
        // ProjectService::get(), which is is_external-aware). A "loose" task
        // with no project — or one carrying a caller-supplied client_public_id
        // — would bypass that check, so both are rejected up front.
        $isExternalActor = !empty((int)($actor['is_external'] ?? 0));
        if ($isExternalActor) {
            if (empty($input['project_public_id'])) {
                return 'PROJECT_NOT_FOUND';
            }
            unset($input['client_public_id']);
        }

        $publicId = Ulid::generate('tsk');
        $projectId = null;
        $creatorUserId = (int)($actor['id'] ?? 0);
        $parentTask = null;
        $parentTaskPublicId = trim((string)($input['parent_task_public_id'] ?? ''));

        // INST-8 fix: accept both project_public_id and project_id
        $projectPublicId = trim((string)($input['project_public_id'] ?? ''));
        if ($projectPublicId === '' && !empty($input['project_id'])) {
            $projectPublicId = (string)$input['project_id'];
        }
        if ($projectPublicId !== '') {
            if (!$this->projects->get($projectPublicId, $actor)) {
                return 'PROJECT_NOT_FOUND';
            }
            $projectId = $this->tasks->projectIdByPublicId($projectPublicId, $organizationId);
        }

        if ($parentTaskPublicId !== '') {
            $parentTask = $this->get($parentTaskPublicId, $actor);
            if (!$parentTask) {
                return 'PARENT_TASK_NOT_FOUND';
            }
            $projectId ??= isset($parentTask['project_id']) ? (int)$parentTask['project_id'] : null;
        }

        // Generate task key
        $taskKeyData = $this->generateTaskKey($projectId, $input);
        $taskKey = $taskKeyData['task_key'] ?? null;
        $taskKeyPrefix = $taskKeyData['task_key_prefix'] ?? null;
        $taskSequenceNumber = $taskKeyData['task_sequence_number'] ?? null;

        $createdAt = !empty($input['created_at']) ? (string)$input['created_at'] : gmdate('Y-m-d H:i:s');
        $updatedAt = !empty($input['updated_at']) ? (string)$input['updated_at'] : $createdAt;

        $directClientPublicId = trim((string)($input['client_public_id'] ?? ''));

        // External guests describe work but do not pick who does it — an
        // assignee_user_id in the payload would leak internal user ids and
        // let a guest hand work to a staff member outside their project.
        if ($isExternalActor) {
            unset($input['assignee_user_id'], $input['assignee_user_public_id']);
        }

        $assigneeInput = $this->normalizeAssigneeInput($input, $this->organizationId($actor), !empty($actor['is_root']));
        if (is_string($assigneeInput)) {
            return $assigneeInput;
        }
        $input = $assigneeInput;

        $input['description'] = $this->sanitizeDescription((string)($input['description'] ?? ''));
        if (mb_strlen($input['description']) > 65000) {
            return 'DESCRIPTION_TOO_LONG';
        }

        if (!$this->actorCanManageRates($actor)) {
            unset($input['override_cost_rate'], $input['override_bill_rate'], $input['override_payout_rate']);
        }

        $createPayload = [
            'public_id' => $publicId,
            'project_id' => $projectId,
            'client_public_id' => $directClientPublicId !== '' ? $directClientPublicId : null,
            'task_key' => $taskKey,
            'task_key_prefix' => $taskKeyPrefix,
            'task_sequence_number' => $taskSequenceNumber,
            'title' => trim((string)$input['title']),
            'description' => trim((string)($input['description'] ?? '')),
            'status_code' => (string)($input['status'] ?? $input['status_code'] ?? ($projectId !== null ? $this->tasks->defaultStatusCode($projectId) : null) ?? $this->tasks->defaultStatusCode() ?? 'new'),
            'priority_code' => (string)($input['priority'] ?? 'normal'),
            'activity_code' => !empty($input['activity_code']) ? (string)$input['activity_code'] : null,
            'override_cost_rate' => $this->normalizeRateInput($input['override_cost_rate'] ?? null),
            'override_bill_rate' => $this->normalizeRateInput($input['override_bill_rate'] ?? null),
            'override_payout_rate' => $this->normalizeRateInput($input['override_payout_rate'] ?? null),
            'due_at' => $this->normalizeTaskDate($input['due_at'] ?? null),
            'start_at' => $this->normalizeTaskDate($input['start_at'] ?? null),
            'end_at' => $this->normalizeTaskDate($input['end_at'] ?? null),
            'assignee_user_id' => $this->resolveAssigneeUserId($input),
            'creator_user_id' => $creatorUserId,
            'source_type' => !empty($input['source_type']) ? substr(trim((string)$input['source_type']), 0, 64) : null,
            'source_id' => !empty($input['source_id']) ? substr(trim((string)$input['source_id']), 0, 255) : null,
            'source_url' => !empty($input['source_url']) ? substr(trim((string)$input['source_url']), 0, 2048) : null,
            'source_payload_json' => $this->normalizeSourcePayload($input['source_payload_json'] ?? null),
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'row_version' => 1,
        ];

        // The task row, its subtask relation and the module journal fact must
        // commit or roll back together. A journal failure for an active
        // module aborts the whole mutation instead of losing the fact.
        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // A taken `task_key` can only be detected by the unique index, because the key
            // is assigned before the row exists. That is exactly the "Controller
            // invocation failed" a project without a prefix used to answer with, and a
            // bare 500 is the wrong answer for a key counter that simply needed to move
            // on: the counter has already advanced, so assigning the next key is enough.
            // Retry a couple of times, then let a genuinely broken table surface as is.
            for ($attempt = 1; ; $attempt++) {
                try {
                    $this->tasks->create($createPayload, $organizationId);
                    break;
                } catch (PDOException $e) {
                    if (!$this->isDuplicateTaskKey($e) || $attempt >= 10) {
                        throw $e;
                    }

                    AppLog::warning('[TaskService::create] task key already taken, assigning the next one: ' . (string)$taskKey);
                    $taskKeyData = $this->generateTaskKey($projectId, $input);
                    $taskKey = $taskKeyData['task_key'] ?? null;
                    $createPayload['task_key'] = $taskKey;
                    $createPayload['task_key_prefix'] = $taskKeyData['task_key_prefix'] ?? null;
                    $createPayload['task_sequence_number'] = $taskKeyData['task_sequence_number'] ?? null;
                }
            }

            if ($parentTask) {
                $createdTaskId = $this->tasks->taskIdByPublicId($publicId, $organizationId);
                if ($createdTaskId !== null) {
                    $sortOrder = isset($input['sort_order'])
                        ? max(0, (int)$input['sort_order'])
                        : $this->tasks->nextSortOrderForParentTaskId((int)$parentTask['id']);

                    $this->tasks->createRelation([
                        'public_id' => Ulid::generate('trl'),
                        'parent_task_id' => (int)$parentTask['id'],
                        'child_task_id' => $createdTaskId,
                        'relation_type' => 'subtask',
                        'sort_order' => $sortOrder,
                        'legacy_subtask_public_id' => null,
                        'created_at' => $createdAt,
                        'updated_at' => $updatedAt,
                    ], $organizationId);
                }
            }

            $createdTask = $this->tasks->findByPublicId($publicId, $organizationId) ?: ['public_id' => $publicId];
            $assignmentVersion = 1;
            if ($this->pdo !== null && $organizationId !== null && $organizationId > 0
                && class_exists(\Api\System\Library\Module\TaskAssignmentVersions::class)) {
                $assignmentVersion = \Api\System\Library\Module\TaskAssignmentVersions::initialize(
                    $this->pdo,
                    $organizationId,
                    $publicId,
                    1
                );
            }
            if (is_array($createdTask) && !$historical && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    'task',
                    $publicId,
                    (int)$organizationId,
                    'create',
                    'create:' . $publicId,
                    [
                        'old_assignee_id' => null,
                        'new_assignee_id' => (int)($createdTask['assignee_user_id'] ?? 0),
                        'assignment_version' => $assignmentVersion,
                        'actor_id' => $creatorUserId,
                        'author_id' => $creatorUserId,
                        'changed_fields' => [],
                        'origin' => 'task_service',
                    ]
                );
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($ownTransaction && $this->pdo !== null && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }

        if (is_array($createdTask)) {
            $this->notifications?->notifyTaskCreated($createdTask, $actor);
            $this->activity?->recordTaskCreated($createdTask, $actor, ['source_type' => $input['source_type'] ?? 'web']);
        }

        return $this->sanitizeTask($createdTask, $actor);
    }

    public function get(string $publicId, array $actor): ?array
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $task = $this->tasks->findByPublicId($publicId, $organizationId);
        if (!$task) {
            return null;
        }
        if ((string)($task['deleted_at'] ?? '') !== '') {
            return null;
        }

        if (!$this->canAccess($task, $actor)) {
            return null;
        }

        return $this->sanitizeTask($task, $actor);
    }

    /**
     * Batch task read with single SQL query and per-item RBAC/tenant checks.
     *
     * @param list<string> $publicIds
     * @return array{items:list<array<string,mixed>>,missing:list<string>}
     */
    public function getManyByPublicIds(array $publicIds, array $actor): array
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $ordered = [];
        $seen = [];
        foreach ($publicIds as $rawId) {
            $pid = trim((string)$rawId);
            if ($pid === '' || isset($seen[$pid])) {
                continue;
            }
            $seen[$pid] = true;
            $ordered[] = $pid;
        }
        if ($ordered === []) {
            return ['items' => [], 'missing' => []];
        }
        $rowsById = $this->tasks->findManyByPublicIds($ordered, $organizationId);
        $items = [];
        $missing = [];
        foreach ($ordered as $pid) {
            $task = $rowsById[$pid] ?? null;
            if (!is_array($task) || (string)($task['deleted_at'] ?? '') !== '' || !$this->canAccess($task, $actor)) {
                $missing[] = $pid;
                continue;
            }
            $items[] = $this->sanitizeTask($task, $actor);
        }
        return ['items' => $items, 'missing' => $missing];
    }

    public function getByTaskKey(string $taskKey, array $actor): ?array
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $normalized = strtoupper(trim($taskKey));

        // Validate format
        if (preg_match('/^[A-Z][A-Z0-9]{1,9}-[1-9][0-9]*$/', $normalized) !== 1) {
            return null;
        }

        $task = $this->tasks->findByTaskKey($normalized, $organizationId);
        if (!$task) {
            return null;
        }
        if ((string)($task['deleted_at'] ?? '') !== '') {
            return null;
        }

        if (!$this->canAccess($task, $actor)) {
            return null;
        }

        return $this->sanitizeTask($task, $actor);
    }

    /** @return array<string,mixed>|null|string */
    public function update(string $publicId, array $input, int $actorUserId, array $actor): array|string|null
    {
        return $this->updateInternal($publicId, $input, $actorUserId, $actor, null);
    }

    /**
     * Update task fields and a related repository mutation under the same task
     * lease and database transaction. The callback must use the same PDO-backed
     * repositories and return true only after all related writes succeed.
     *
     * @return array<string,mixed>|null|string
     */
    public function updateWithMutation(string $publicId, array $input, int $actorUserId, array $actor, callable $mutation): array|string|null
    {
        return $this->updateInternal($publicId, $input, $actorUserId, $actor, $mutation);
    }

    /** @return array<string,mixed>|null|string */
    private function updateInternal(string $publicId, array $input, int $actorUserId, array $actor, ?callable $mutation): array|string|null
    {
        $driver = $this->pdo?->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $context = $input['agent_lease_context'] ?? null;
        unset($input['agent_lease_context']);
        if ($driver !== 'mysql') {
            if ($context !== null || $mutation !== null) {
                return 'TASK_WRITE_FENCING_UNAVAILABLE';
            }
            $result = $this->updateWithinTransaction($publicId, $input, $actorUserId, $actor);
            if (is_array($result)) {
                $this->removeTaskFromSemanticIndexBestEffort($publicId);
            }
            return $result;
        }
        if ($this->agentLeases === null || $this->pdo === null || $this->pdo->inTransaction()) {
            return 'TASK_WRITE_FENCING_UNAVAILABLE';
        }

        $actorOrganizationId = (int)($actor['organization_id'] ?? 0);
        if ($actorOrganizationId < 1 && empty($actor['is_root'])) {
            return 'TASK_WRITE_FENCING_UNAVAILABLE';
        }
        if ($context !== null && (!is_array($context)
            || array_diff(array_keys($context), ['agent_id', 'run_id', 'token', 'generation']) !== [])) {
            return 'TASK_LEASE_OWNERSHIP_LOST';
        }

        // Parent-chain reads must see the latest committed graph after the
        // organization mutex is acquired. SET TRANSACTION applies only to this
        // transaction and avoids a stale REPEATABLE READ snapshot after waiting.
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->pdo->beginTransaction();
        try {
            // This first read only discovers the old relation endpoints. The task
            // lease serializes updates; after all lease rows are locked, the task
            // rows and relationship are re-read with current locking reads.
            $discovered = $this->tasks->findByPublicId($publicId, $actorOrganizationId > 0 ? $actorOrganizationId : null);
            if (!$discovered || (string)($discovered['deleted_at'] ?? '') !== '' || !$this->canAccess($discovered, $actor)) {
                $this->pdo->rollBack();
                return null;
            }
            $organizationId = $actorOrganizationId > 0
                ? $actorOrganizationId
                : (int)($discovered['organization_id'] ?? $discovered['project_organization_id'] ?? 0);
            if ($organizationId < 1) {
                $this->pdo->rollBack();
                return 'TASK_WRITE_FENCING_UNAVAILABLE';
            }
            if (array_key_exists('parent_task_public_id', $input)
                && !$this->tasks->lockOrganizationTaskGraph($organizationId)) {
                $this->pdo->rollBack();
                return 'TASK_WRITE_FENCING_UNAVAILABLE';
            }
            if (array_key_exists('parent_task_public_id', $input)) {
                // A previous hierarchy update may have committed while this
                // request waited for the mutex. Refresh the relation endpoints
                // before acquiring their leases; READ COMMITTED makes this a
                // fresh view, and the graph mutex keeps it stable afterwards.
                $discovered = $this->tasks->findByPublicId($publicId, $organizationId);
                if (!$discovered || (string)($discovered['deleted_at'] ?? '') !== '' || !$this->canAccess($discovered, $actor)) {
                    $this->pdo->rollBack();
                    return null;
                }
            }
            $taskPublicIds = [$publicId];
            $oldParentPublicId = trim((string)($discovered['parent_task_public_id'] ?? ''));
            if ($oldParentPublicId !== '') {
                $taskPublicIds[] = $oldParentPublicId;
            }
            $newParentPublicId = trim((string)($input['parent_task_public_id'] ?? ''));
            if (array_key_exists('parent_task_public_id', $input) && $newParentPublicId !== '') {
                if ($newParentPublicId === $publicId) {
                    $this->pdo->rollBack();
                    return 'INVALID_PARENT_TASK';
                }
                $newParent = $this->tasks->findByPublicId($newParentPublicId, $organizationId);
                if ($newParent === null || !$this->canAccess($newParent, $actor)) {
                    $this->pdo->rollBack();
                    return 'PARENT_TASK_NOT_FOUND';
                }
                $taskPublicIds[] = $newParentPublicId;
            }
            $leaseConflict = $this->agentLeases->lockTaskLeasesForWrite(
                $organizationId,
                $actorUserId,
                $publicId,
                $taskPublicIds,
                is_array($context) ? $context : null
            );
            if ($leaseConflict !== null) {
                $this->pdo->rollBack();
                return $leaseConflict;
            }
            $lockedIds = $this->tasks->lockRowsForMutation($taskPublicIds, $organizationId);
            if (count($lockedIds) !== count(array_unique($taskPublicIds))) {
                $this->pdo->rollBack();
                return 'TASK_WRITE_CONFLICT';
            }
            $this->mutationLockedTasks = [];
            foreach (array_keys($lockedIds) as $lockedPublicId) {
                $locked = $this->tasks->findByPublicIdForUpdate($lockedPublicId, $organizationId);
                if ($locked !== null) {
                    $this->mutationLockedTasks[$lockedPublicId] = $locked;
                }
            }
            $current = $this->mutationLockedTasks[$publicId] ?? null;
            if ($current === null || (string)($current['deleted_at'] ?? '') !== '' || !$this->canAccess($current, $actor)) {
                $this->mutationLockedTasks = null;
                $this->pdo->rollBack();
                return null;
            }
            if ((string)($current['parent_task_public_id'] ?? '') !== $oldParentPublicId) {
                $this->mutationLockedTasks = null;
                $this->pdo->rollBack();
                return 'TASK_WRITE_CONFLICT';
            }
            if ($newParentPublicId !== '' && !isset($this->mutationLockedTasks[$newParentPublicId])) {
                $this->mutationLockedTasks = null;
                $this->pdo->rollBack();
                return 'PARENT_TASK_NOT_FOUND';
            }

            $result = $this->updateWithinTransaction($publicId, $input, $actorUserId, $actor);
            $this->mutationLockedTasks = null;
            if (!is_array($result)) {
                $this->pdo->rollBack();
                return $result;
            }
            // The REST controller uses this transactionally captured snapshot
            // for workflow change detection; it removes the private field before
            // building the public response.
            $result['_fenced_before'] = $current;
            if ($mutation !== null) {
                $mutationResult = $mutation($result);
                if ($mutationResult !== true) {
                    $this->pdo->rollBack();
                    return is_string($mutationResult) ? $mutationResult : 'TASK_WRITE_CONFLICT';
                }
            }
            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            // The task and its status-reason activity are committed. Search-index
            // maintenance is optional and must not turn that successful mutation
            // into an HTTP 500, which makes a retry fail with a stale row_version.
            $this->removeTaskFromSemanticIndexBestEffort($publicId);
            return $result;
        } catch (\Throwable $error) {
            $this->mutationLockedTasks = null;
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function removeTaskFromSemanticIndexBestEffort(string $publicId): void
    {
        if ($this->semanticIndex === null) {
            return;
        }
        try {
            $this->semanticIndex->removeEntityDocument('task', $publicId);
        } catch (\Throwable $error) {
            AppLog::error('[TaskService] post-commit semantic-index cleanup failed for task '
                . $publicId . ': ' . $error->getMessage());
        }
    }

    /** @var array<string,array<string,mixed>>|null Rows locked by the update transaction. */
    private ?array $mutationLockedTasks = null;

    /** @return array<string,mixed>|null|string */
    private function updateWithinTransaction(string $publicId, array $input, int $actorUserId, array $actor): array|string|null
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $task = $this->mutationLockedTasks[$publicId] ?? $this->tasks->findByPublicId($publicId, $organizationId);
        if (!$task) {
            return null;
        }
        if ((string)($task['deleted_at'] ?? '') !== '') {
            return null;
        }
        if (!$this->canAccess($task, $actor)) {
            return null;
        }

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input)) {
            $expected = (int)$input['row_version'];
            $current = (int)($task['row_version'] ?? 0);
            if ($expected > 0 && $expected !== $current) {
                return 'ROW_VERSION_CONFLICT';
            }
            if ($expected > 0) {
                $expectedRowVersion = $expected;
            }
        }

        $isAuthor = (int)($task['creator_user_id'] ?? 0) === $actorUserId;
        $isAssignee = (int)($task['assignee_user_id'] ?? 0) === $actorUserId;
        $allowAssigneeEdit = $this->isAssigneeEditIdentityAllowed();
        if (!$isAuthor && !($allowAssigneeEdit && $isAssignee) && (array_key_exists('title', $input) || array_key_exists('description', $input))
            && !ActorPermission::canManageTasks($actor)) {
            return 'FORBIDDEN_TASK_IDENTITY_EDIT';
        }

        if (array_key_exists('description', $input)) {
            $input['description'] = $this->sanitizeDescription((string)$input['description']);
            if (mb_strlen($input['description']) > 65000) {
                return 'DESCRIPTION_TOO_LONG';
            }
        }

        $set = [];
        if (array_key_exists('title', $input)) {
            $title = trim((string)$input['title']);
            if ($title === '') {
                return 'TITLE_REQUIRED';
            }
            $set['title'] = $title;
        }
        if (array_key_exists('description', $input)) {
            $set['description'] = trim((string)$input['description']);
        }
        if (array_key_exists('status', $input)) {
            $set['status_code'] = (string)$input['status'];
        } elseif (array_key_exists('status_code', $input)) {
            $set['status_code'] = (string)$input['status_code'];
        }
        if (array_key_exists('priority', $input)) {
            $set['priority_code'] = (string)$input['priority'];
        }
        if (array_key_exists('activity_code', $input)) {
            $set['activity_code'] = $input['activity_code'] !== null && $input['activity_code'] !== ''
                ? (string)$input['activity_code']
                : null;
        }
        if (!$this->actorCanManageRates($actor)) {
            unset($input['override_cost_rate'], $input['override_bill_rate'], $input['override_payout_rate']);
        }
        if (array_key_exists('override_cost_rate', $input)) {
            $set['override_cost_rate'] = $this->normalizeRateInput($input['override_cost_rate']);
        }
        if (array_key_exists('override_bill_rate', $input)) {
            $set['override_bill_rate'] = $this->normalizeRateInput($input['override_bill_rate']);
        }
        if (array_key_exists('override_payout_rate', $input)) {
            $set['override_payout_rate'] = $this->normalizeRateInput($input['override_payout_rate']);
        }
        if (array_key_exists('due_at', $input)) {
            $set['due_at'] = $this->normalizeTaskDate($input['due_at']);
        }
        if (array_key_exists('start_at', $input)) {
            $set['start_at'] = $this->normalizeTaskDate($input['start_at']);
        }
        if (array_key_exists('end_at', $input)) {
            $set['end_at'] = $this->normalizeTaskDate($input['end_at']);
        }
        $assigneeInput = $this->normalizeAssigneeInput($input, (int)($task['organization_id'] ?? 0) ?: $this->organizationId($actor), !empty($actor['is_root']));
        if (is_string($assigneeInput)) {
            return $assigneeInput;
        }
        $input = $assigneeInput;
        if (array_key_exists('assignee_user_id', $input)) {
            $set['assignee_user_id'] = $this->resolveAssigneeUserId($input);
        }
        // task_key is not editable
        if (array_key_exists('task_key', $input) || array_key_exists('task_key_prefix', $input) || array_key_exists('task_sequence_number', $input)) {
            return 'TASK_KEY_FIELD_NOT_EDITABLE';
        }

        if (array_key_exists('project_public_id', $input)) {
            $projectPublicId = trim((string)$input['project_public_id']);
            if ($projectPublicId === '') {
                $set['project_id'] = null;
            } else {
                if (!$this->projects->get($projectPublicId, $actor)) {
                    return 'PROJECT_NOT_FOUND';
                }
                $projectId = $this->tasks->projectIdByPublicId($projectPublicId, $organizationId);
                if ($projectId === null) {
                    return 'PROJECT_NOT_FOUND';
                }
                $set['project_id'] = $projectId;
            }
        }
        if (array_key_exists('client_public_id', $input)) {
            $directClientPublicId = trim((string)$input['client_public_id']);
            $set['client_public_id'] = $directClientPublicId !== '' ? $directClientPublicId : null;
        }
        if (array_key_exists('archived', $input)) {
            $set['archived_at'] = (bool)$input['archived'] ? gmdate('Y-m-d H:i:s') : null;
        }

        $parentRelationChange = null;
        if (array_key_exists('parent_task_public_id', $input)) {
            $parentTaskPublicId = trim((string)$input['parent_task_public_id']);
            if ($parentTaskPublicId === '') {
                $parentRelationChange = ['mode' => 'delete'];
            } else {
                if ($parentTaskPublicId === $publicId) {
                    return 'INVALID_PARENT_TASK';
                }
                $parentTask = $this->mutationLockedTasks[$parentTaskPublicId] ?? $this->get($parentTaskPublicId, $actor);
                if (!$parentTask) {
                    return 'PARENT_TASK_NOT_FOUND';
                }
                if (!$this->canAccess($parentTask, $actor)) {
                    return 'PARENT_TASK_NOT_FOUND';
                }
                if ($this->tasks->hasCycleAncestor((int)($task['id'] ?? 0), (int)($parentTask['id'] ?? 0))) {
                    return 'CYCLIC_DEPENDENCY_DETECTED';
                }
                $parentRelationChange = [
                    'mode' => 'upsert',
                    'parent_task' => $parentTask,
                    'sort_order' => array_key_exists('sort_order', $input) ? max(0, (int)$input['sort_order']) : null,
                ];
            }
        }

        $set['updated_at'] = gmdate('Y-m-d H:i:s');

        $oldStatus = (string)$task['status_code'];
        $inlineEvidence = null;
        if (isset($set['status_code']) && $set['status_code'] !== $oldStatus
            && $this->pdo !== null && $organizationId !== null && $organizationId > 0) {
            $inlineEvidence = isset($input['verification_evidence']) && is_array($input['verification_evidence'])
                ? $input['verification_evidence']
                : null;
            $evProjectId = array_key_exists('project_id', $set)
                ? ($set['project_id'] !== null ? (int)$set['project_id'] : null)
                : (isset($task['project_id']) ? (int)$task['project_id'] : null);
            $evService = new VerificationEvidenceService($this->pdo);
            $evCheck = $evService->checkTransition(
                $organizationId,
                (int)$task['id'],
                $evProjectId,
                (string)$set['status_code'],
                $inlineEvidence
            );
            if (!$evCheck['ok']) {
                return 'VERIFICATION_EVIDENCE_REQUIRED';
            }
        }
        $assignmentChanged = array_key_exists('assignee_user_id', $set)
            && (int)($task['assignee_user_id'] ?? 0) !== (int)($set['assignee_user_id'] ?? 0);
        $updated = $this->tasks->updateByPublicId($publicId, $set, $expectedRowVersion, $organizationId);
        if (!$updated && $expectedRowVersion !== null) {
            return 'ROW_VERSION_CONFLICT';
        }
        if (!$updated) {
            return $task;
        }

        if ($parentRelationChange !== null) {
            $childTaskId = (int)($task['id'] ?? 0);
            if (($parentRelationChange['mode'] ?? '') === 'delete') {
                $this->tasks->deleteSubtaskRelationByChildTaskId($childTaskId);
            } else {
                $parentTask = (array)$parentRelationChange['parent_task'];

                $relationSet = [
                    'parent_task_id' => (int)$parentTask['id'],
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ];
                if ($parentRelationChange['sort_order'] !== null) {
                    $relationSet['sort_order'] = (int)$parentRelationChange['sort_order'];
                }

                $relationUpdated = $this->tasks->updateSubtaskRelationByChildTaskId($childTaskId, $relationSet);
                if (!$relationUpdated) {
                    $this->tasks->createRelation([
                        'public_id' => Ulid::generate('trl'),
                        'parent_task_id' => (int)$parentTask['id'],
                        'child_task_id' => $childTaskId,
                        'relation_type' => 'subtask',
                        'sort_order' => $parentRelationChange['sort_order'] !== null
                            ? (int)$parentRelationChange['sort_order']
                            : $this->tasks->nextSortOrderForParentTaskId((int)$parentTask['id']),
                        'legacy_subtask_public_id' => null,
                        'created_at' => gmdate('Y-m-d H:i:s'),
                        'updated_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
        if (isset($set['status_code']) && $set['status_code'] !== $oldStatus) {
            $this->tasks->createStatusHistory([
                'public_id' => Ulid::generate('tsh'),
                'task_id' => (int)$task['id'],
                'old_status' => $oldStatus,
                'new_status' => (string)$set['status_code'],
                'changed_by_user_id' => $actorUserId,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            if ($inlineEvidence !== null && $this->pdo !== null && $organizationId !== null && $organizationId > 0) {
                try {
                    (new VerificationEvidenceService($this->pdo))->record(
                        $organizationId,
                        (int)$task['id'],
                        $actorUserId,
                        (string)$set['status_code'],
                        $inlineEvidence
                    );
                } catch (\Throwable) {
                }
            }
            if (strtolower($oldStatus) === 'review'
                && strtolower((string)$set['status_code']) === 'in_progress'
                && $this->pdo !== null
                && $organizationId !== null
                && $organizationId > 0) {
                try {
                    (new AgentAntiLoopService($this->pdo))->recordBounce($organizationId, (int)$task['id']);
                } catch (\Throwable) {
                }
            }
        }

        $updatedTask = $this->mutationLockedTasks !== null
            ? ($this->tasks->findByPublicIdForUpdate($publicId, $organizationId)
                ?? $this->tasks->findByPublicId($publicId, $organizationId))
            : $this->tasks->findByPublicId($publicId, $organizationId);
        if (!$updatedTask || !$this->canAccess($updatedTask, $actor)) {
            return null;
        }

        $changedFields = [];
        if (array_key_exists('assignee_user_id', $set) && (int)($task['assignee_user_id'] ?? 0) !== (int)($updatedTask['assignee_user_id'] ?? 0)) {
            $changedFields[] = 'assignee';
        }
        if (array_key_exists('status_code', $set) && (string)($updatedTask['status_code'] ?? '') !== $oldStatus) {
            $changedFields[] = 'status';
        }
        if (array_key_exists('title', $set) && (string)($task['title'] ?? '') !== (string)($updatedTask['title'] ?? '')) {
            $changedFields[] = 'title';
        }
        if (array_key_exists('description', $set) && (string)($task['description'] ?? '') !== (string)($updatedTask['description'] ?? '')) {
            $changedFields[] = 'description';
        }
        if (array_key_exists('priority_code', $set) && (string)($task['priority_code'] ?? '') !== (string)($updatedTask['priority_code'] ?? '')) {
            $changedFields[] = 'priority';
        }
        foreach (['due_at', 'start_at', 'end_at'] as $dateField) {
            if (array_key_exists($dateField, $set) && (string)($task[$dateField] ?? '') !== (string)($updatedTask[$dateField] ?? '')) {
                $changedFields[] = 'dates';
                break;
            }
        }
        if (array_key_exists('project_id', $set) && (int)($task['project_id'] ?? 0) !== (int)($updatedTask['project_id'] ?? 0)) {
            $changedFields[] = 'project';
        }
        if (array_key_exists('client_public_id', $set) && (string)($task['client_public_id'] ?? '') !== (string)($updatedTask['client_public_id'] ?? '')) {
            $changedFields[] = 'client';
        }
        if ($changedFields !== [] && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
            $journalOrganizationId = (int)($updatedTask['organization_id'] ?? ($task['organization_id'] ?? ($actor['organization_id'] ?? 0)));
            $assignmentVersion = (int)($updatedTask['row_version'] ?? 0);
            if ($this->pdo !== null && $journalOrganizationId > 0
                && class_exists(\Api\System\Library\Module\TaskAssignmentVersions::class)) {
                $assignmentVersion = $assignmentChanged
                    ? \Api\System\Library\Module\TaskAssignmentVersions::bump(
                        $this->pdo,
                        $journalOrganizationId,
                        $publicId,
                        (int)($task['row_version'] ?? 0)
                    )
                    : \Api\System\Library\Module\TaskAssignmentVersions::current(
                        $this->pdo,
                        $journalOrganizationId,
                        $publicId,
                        $assignmentVersion
                    );
            }
            \Api\System\Library\Module\ModuleEventJournal::record(
                $this->pdo,
                'task',
                $publicId,
                $journalOrganizationId,
                'update',
                'v' . (int)($updatedTask['row_version'] ?? 0),
                [
                    'old_assignee_id' => (int)($task['assignee_user_id'] ?? 0),
                    'new_assignee_id' => (int)($updatedTask['assignee_user_id'] ?? 0),
                    'assignment_version' => $assignmentVersion,
                    'actor_id' => $actorUserId,
                    'changed_fields' => array_values(array_unique($changedFields)),
                    'origin' => 'task_service',
                ]
            );
        }

        if (array_key_exists('status_code', $set) && (string)($updatedTask['status_code'] ?? '') !== $oldStatus) {
            $this->notifications?->notifyTaskStatusChanged($task, $updatedTask, $actor);
        }

        if (array_key_exists('assignee_user_id', $set) && (int)($task['assignee_user_id'] ?? 0) !== (int)($updatedTask['assignee_user_id'] ?? 0)) {
            $this->notifications?->notifyTaskAssignmentChanged($task, $updatedTask, $actor);
        }

        if (array_key_exists('due_at', $set) && (string)($task['due_at'] ?? '') !== (string)($updatedTask['due_at'] ?? '')) {
            $this->notifications?->notifyTaskDueChanged($task, $updatedTask, $actor);
        }

        // Record activity for relevant field changes
        if ($this->activity !== null) {
            $changes = $this->activity->detectChanges($task, $updatedTask);
            if ($changes !== []) {
                $activityContext = ['source_type' => $input['source_type'] ?? 'web'];
                if (array_key_exists('status_code', $set) && (string)$set['status_code'] !== $oldStatus) {
                    $reason = trim((string)($input['status_reason'] ?? ''));
                    if ($reason !== '') {
                        $activityContext['status_reason'] = $reason;
                    }
                }
                $this->activity->recordManyFieldChanges($updatedTask, $changes, $actor, $activityContext);
            }
        }        return $this->sanitizeTask($updatedTask, $actor);
    }


    public function delete(string $publicId, array $actor, ?int $expectedRowVersion = null): bool|string
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $task = $this->tasks->findByPublicId($publicId, $organizationId);
        if (!$task) {
            return false;
        }
        if (!$this->canAccess($task, $actor)) {
            return false;
        }
        if ($expectedRowVersion !== null && ($expectedRowVersion !== (int)($task['row_version'] ?? 0) || !empty($task['deleted_at']))) {
            return 'ROW_VERSION_CONFLICT';
        }
        // DELETE is idempotent: an already deleted task counts as deleted instead of
        // reporting "not found", so a repeated cleanup (e2e sweeps, recycle bin) can
        // always confirm the row is gone (PRJ-426). Access is checked first, so this
        // never confirms the existence of a task the actor may not see.
        if ((string)($task['deleted_at'] ?? '') !== '') {
            $deletedAt = (string)$task['deleted_at'];
            $this->deleteSubtasksForTask($publicId, $deletedAt);
            if ($this->taskRelations !== null) {
                $this->taskRelations->softDeleteForTaskId((int)($task['id'] ?? 0), $deletedAt);
            }
            return true;
        }

        $own = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $deletedAt = gmdate('Y-m-d H:i:s');
            $deleted = $this->tasks->softDeleteByPublicId($publicId, $deletedAt, $organizationId, $expectedRowVersion);
            if ($deleted) {
                // Subtasks are separate task rows linked through task_relations: without
                // this cascade they survived their parent, kept showing up in task lists
                // and could no longer be removed (delete_subtask needs a live parent).
                $this->deleteSubtasksForTask($publicId, $deletedAt);
                if ($this->taskRelations !== null) {
                    $this->taskRelations->softDeleteForTaskId((int)($task['id'] ?? 0), $deletedAt);
                }

                $this->semanticIndex?->removeEntityDocument('task', $publicId);
                $this->activity?->recordFieldChanged($task, 'archived_at', null, gmdate('Y-m-d H:i:s'), $actor, ['source_type' => 'web']);
            }
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return !$deleted && $expectedRowVersion !== null ? 'ROW_VERSION_CONFLICT' : $deleted;
    }

    /** Soft-delete every subtask of the task and drop its subtask relations. */
    private function deleteSubtasksForTask(string $taskPublicId, string $deletedAt): void
    {
        if ($this->subtasks === null) {
            return;
        }

        foreach ($this->subtasks->listByTaskPublicId($taskPublicId) as $subtask) {
            $childPublicId = (string)($subtask['public_id'] ?? '');
            if ($childPublicId === '') {
                continue;
            }
            $this->subtasks->deleteRelationByChildTaskPublicId($childPublicId);
            $this->subtasks->softDeleteTaskByPublicId($childPublicId, $deletedAt);
        }
    }

    /** @param array<string,mixed> $task */
    /** @param array<string,mixed> $actor */
    private function canAccess(array $task, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        // RLS: external users can only access tasks belonging to their
        // counterparty's projects (observer) or their explicitly granted
        // projects (executor — grants are project-level, so a task is in
        // scope purely by living in a granted project).
        if (!empty((int)($actor['is_external'] ?? 0))) {
            // Fail closed on a missing service too: without it the actor would
            // fall through to the internal ownership checks below and be judged
            // as if they were an employee.
            if (!$this->externalUsers) {
                return false;
            }

            if ($this->externalUsers->getExternalRole($actorId) === ExternalUserService::ROLE_EXECUTOR) {
                return $this->externalUsers->hasExecutorProjectAccess($actorId, (int)($task['project_id'] ?? 0));
            }

            $cpPublicId = $this->externalUsers->getCounterpartyPublicId($actorId);
            if ($cpPublicId === '') {
                return false;
            }
            $taskClientPublicId = (string)($task['task_client_public_id'] ?? '');
            $projectClientPublicId = (string)($task['client_public_id'] ?? '');
            // L-9: Use canonical client: task-level if set, otherwise project-level.
            // This prevents a task with client X in project of client Y from being
            // visible to observers of both.
            $effectiveClient = $taskClientPublicId !== '' ? $taskClientPublicId : $projectClientPublicId;
            if ($effectiveClient !== '' && $effectiveClient === $cpPublicId) {
                return true;
            }
            return false;
        }

        // Permission = capability (internal actors only): the client-portal
        // branch above has already returned for every external guest, so only
        // internal holders reach this point. The workspace stays the boundary:
        // root/superadmin may access across workspaces, but regular actors
        // must stay strictly inside their active organization.
        if (!ActorPermission::sameOrganization($actor, $task)) {
            return false;
        }

        if (ActorPermission::canManageTasks($actor)) {
            return true;
        }

        return (int)($task['creator_user_id'] ?? 0) === $actorId
            || (int)($task['assignee_user_id'] ?? 0) === $actorId
            || (int)($task['project_creator_user_id'] ?? 0) === $actorId
            || (int)($task['project_manager_user_id'] ?? 0) === $actorId
            || (int)($task['project_team_manager_user_id'] ?? 0) === $actorId
            || in_array($actorId, $this->decodeTeamMemberIds($task['project_team_member_user_ids'] ?? null), true);
    }

    private function sanitizeDescription(string $description): string
    {
        return ($this->htmlSanitizer ?? new HtmlSanitizer())->sanitize($description);
    }

    /**
     * Keep the source payload only when it is a valid JSON object/array,
     * capped at a sane size so the JSON column cannot be abused.
     */
    private function normalizeSourcePayload(mixed $payload): ?string
    {
        if (!is_string($payload) && !is_array($payload)) {
            return null;
        }

        if (is_array($payload)) {
            $payload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                return null;
            }
        }

        $trimmed = trim($payload);
        if ($trimmed === '' || mb_strlen($trimmed) > 16000) {
            return null;
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * PRJ-434: the REST API names the assignee `assignee_user_public_id` — that is
     * what the responses, the docs and the MCP schema all use — but create/update
     * only ever read `assignee_user_id`, so the documented field was silently
     * ignored (36 tasks created through REST ended up with no assignee, and a
     * repeated PATCH changed nothing while still answering `TASK_UPDATED`).
     *
     * The alias is accepted now, an explicit `assignee_user_id` keeps priority, and
     * an unknown reference becomes `ASSIGNEE_NOT_FOUND` instead of silence: a caller
     * who names somebody has to learn that nobody was assigned. Clearing still works
     * (`assignee_user_id: null` stays a deliberate unassign).
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|string normalized input, or 'ASSIGNEE_NOT_FOUND'
     */
    public function normalizeAssigneeInput(array $input, ?int $organizationId, bool $isRoot): array|string
    {
        if (!array_key_exists('assignee_user_id', $input)
            && array_key_exists('assignee_user_public_id', $input)) {
            $input['assignee_user_id'] = $input['assignee_user_public_id'];
        }

        if (!array_key_exists('assignee_user_id', $input)) {
            return $input;
        }

        $raw = $input['assignee_user_id'];
        if (is_bool($raw) || is_float($raw) || is_array($raw) || is_object($raw)) {
            return 'ASSIGNEE_NOT_FOUND';
        }
        if (is_int($raw) && $raw < 0) {
            return 'ASSIGNEE_NOT_FOUND';
        }
        if (is_string($raw)) {
            $trimmedRaw = trim($raw);
            if ($trimmedRaw !== '' && is_numeric($trimmedRaw) && !ctype_digit($trimmedRaw)) {
                return 'ASSIGNEE_NOT_FOUND';
            }
        }
        $named = $raw !== null && $raw !== '' && $raw !== 0;
        if ($named && ($organizationId === null || $organizationId < 1) && !$isRoot) {
            return 'ASSIGNEE_NOT_FOUND';
        }
        $resolved = $this->resolveAssigneeUserId($input);
        if ($named && ($resolved === null || $this->teams->activeAssignableUserId($resolved, $organizationId) === null)) {
            return 'ASSIGNEE_NOT_FOUND';
        }

        $input['assignee_user_id'] = $resolved;

        return $input;
    }

    /**
     * INST-8 fix: Resolve assignee_user_id from either integer ID or public_id string.
     * The API accepts both formats but the DB column is integer.
     */
    private function resolveAssigneeUserId(array $input): ?int
    {
        if (!isset($input['assignee_user_id'])) {
            return null;
        }
        $raw = $input['assignee_user_id'];
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }
        $str = trim((string)$raw);
        if ($str === '') {
            return null;
        }
        // Numeric string — direct integer ID
        if (ctype_digit($str)) {
            return (int)$str > 0 ? (int)$str : null;
        }
        // Public ID string (e.g. "usr_XXX") — resolve to integer
        return $this->teams->userIdByPublicId($str);
    }

    /**
     * Adds the current active estimates to every task of a list page.
     * Delta consumers replace their stored per-task estimates with this
     * array, so an empty array means "no estimates left".
     *
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    private function attachEstimates(array $items): array
    {
        $publicIds = [];
        foreach ($items as $item) {
            $publicId = (string)($item['public_id'] ?? '');
            if ($publicId !== '') {
                $publicIds[] = $publicId;
            }
        }

        $grouped = ($this->taskEstimates !== null && $publicIds !== [])
            ? $this->taskEstimates->listActiveByTaskPublicIds($publicIds)
            : [];

        foreach ($items as &$item) {
            $publicId = (string)($item['public_id'] ?? '');
            $item['estimates'] = $grouped[$publicId] ?? [];
        }
        unset($item);

        return $items;
    }

    /** @param array<string,mixed> $task */
    private function sanitizeTask(array $task, array $actor = []): array
    {
        if (array_key_exists('description', $task)) {
            $task['description'] = $this->sanitizeDescription((string)$task['description']);
        }

        // Strip internal staff names, logins, and IDs for external users. A
        // guest must not see internal staff identities via the network tab.
        // Logins are email-equivalent for guests and usernames for staff —
        // exposing them gives an attacker half of the credential pair.
        if (!empty((int)($actor['is_external'] ?? 0))) {
            unset($task['assignee_name'], $task['assignee_user_public_id'], $task['assignee_login']);
            unset($task['project_manager_name'], $task['project_manager_user_public_id'], $task['project_manager_login']);
            unset($task['project_team_manager_name'], $task['project_team_manager_user_public_id'], $task['project_team_manager_login']);
            unset($task['project_team_member_user_ids']);
            unset($task['creator_user_name'], $task['creator_user_public_id']);
            unset($task['assignee_user_id'], $task['creator_user_id']);
            unset($task['project_manager_user_id'], $task['project_team_manager_user_id']);
        }

        return $task;
    }

    /** @return string[] */
    private function accessibleTeamPublicIds(array $actor): array
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return [];
        }

        return $this->teams->listAccessiblePublicIdsForUser((int)($actor['id'] ?? 0), $this->organizationId($actor));
    }

    private function organizationId(array $actor): ?int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    /** @return int[] */
    private function decodeTeamMemberIds(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn(int $value): bool => $value > 0)));
    }

    /**
     * Is this exception the task_key unique index `uq_tasks_task_key`?
     *
     * Matched narrowly on purpose: the same insert can also fail on the public_id or
     * row-version indexes, and retrying those with a new key would be useless noise.
     */
    private function isDuplicateTaskKey(PDOException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return (string)$exception->getCode() === '23000'
            && (str_contains($message, 'uq_tasks_task_key') || str_contains($message, 'task_key'));
    }

    /** @return array{task_key: string|null, task_key_prefix: string|null, task_sequence_number: int|null} */
    private function generateTaskKey(?int $projectId, array $input): array
    {
        if ($this->taskKeys === null) {
            return ['task_key' => null, 'task_key_prefix' => null, 'task_sequence_number' => null];
        }

        // Determine project prefix
        $projectPrefix = null;
        if ($projectId !== null && $projectId > 0 && $this->projectRepo !== null) {
            $projectPrefix = $this->projectRepo->taskKeyPrefixById($projectId);
            if ($projectPrefix === null || $projectPrefix === '') {
                // Try to get from project
                if (!empty($input['project_public_id'])) {
                    $project = $this->projects->get((string)$input['project_public_id'], []);
                    if ($project && !empty($project['task_key_prefix'])) {
                        $projectPrefix = (string)$project['task_key_prefix'];
                    }
                }
            }
        }

        $result = $this->taskKeys->assignNextTaskKey($projectId, $projectPrefix);
        if ($result === null) {
            throw new \RuntimeException('Failed to generate task key');
        }

        return $result;
    }

    private function isAssigneeEditIdentityAllowed(): bool
    {
        if ($this->settings === null) {
            return false;
        }
        $val = $this->settings->get('system', 'tasks.allow_assignee_edit_identity');
        if ($val === null) {
            return false;
        }
        $v = is_array($val) ? ($val['value'] ?? false) : $val;
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }
}
