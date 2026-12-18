<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Support\AppLog;
use Api\Model\Common\UserRepository;
use Api\Model\Project\ProjectRepository;
use Api\Model\Team\TeamRepository;
use Api\Model\Task\TaskKeyCounterRepository;
use Api\System\Library\Support\TaskStatusSemantics;
use Api\System\Library\Support\Ulid;
use PDOException;

final class ProjectService
{
    public function __construct(
        private readonly ProjectRepository $projects,
        private readonly UserRepository $users,
        private readonly TeamRepository $teams,
        private readonly ?NotificationService $notifications = null,
        private readonly ?AiSemanticIndexService $semanticIndex = null,
        private readonly ?ChatService $chats = null,
        private readonly ?TaskKeyService $taskKeys = null,
        private readonly ?TaskKeyCounterRepository $keyCounters = null,
        private readonly ?ExternalUserService $externalUsers = null,
        private readonly ?\PDO $pdo = null
    )
    {
    }

    public function list(array $filters, array $actor): array
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $filters['accessible_team_public_ids'] = $this->accessibleTeamPublicIds($actor);
        // Permission = capability: assigned from the actor's envelope so the
        // repository can drop the ownership gate for project managers and for
        // task.manage holders (the task create screen needs the project list).
        $filters['can_manage_all_projects'] = ActorPermission::canReadAllProjects($actor);

        // RLS: external users can only see projects for their counterparty.
        // Fail closed. An external actor whose counterparty cannot be resolved
        // (missing/broken contact link, or the service not wired) must see
        // nothing. Previously the scoping filter was simply skipped in that
        // case, leaving the query unscoped and returning every counterparty's
        // projects to a client-portal user.
        $rlsScoped = false;
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $actorId = (int)($actor['id'] ?? 0);
            $externalRole = $this->externalUsers ? $this->externalUsers->getExternalRole($actorId) : ExternalUserService::ROLE_OBSERVER;

            if ($externalRole === ExternalUserService::ROLE_EXECUTOR) {
                // Executor: explicit per-project grants, never a counterparty
                // filter. Empty grant set is handled by the repository (fail
                // closed on the mere presence of this filter key).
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

        $result = $this->projects->list(
            $filters,
            (int)($actor['id'] ?? 0),
            (bool)($actor['is_root'] ?? false),
            $rlsScoped,
            $organizationId
        );

        $items = (array)($result['items'] ?? []);
        // Normalize the per-project task counters computed by the repository and
        // derive the progress percentage shown in the projects list/cards.
        foreach ($items as &$item) {
            $total = (int)($item['total_tasks_count'] ?? 0);
            $done = (int)($item['done_tasks_count'] ?? 0);
            $item['total_tasks_count'] = $total;
            $item['done_tasks_count'] = $done;
            $item['open_tasks_count'] = max(0, $total - $done);
            $item['progress_percent'] = $total > 0 ? (int)round(($done / $total) * 100) : 0;
            $item = $this->sanitizeProject($item, $actor);
        }
        unset($item);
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
                'pages' => (int)ceil((int)$total / max(1, $limit)),
            ];
        }

        if (!empty($filters['updated_since'])) {
            $meta['sync'] = [
                'updated_since' => (string)$filters['updated_since'],
            ];
        }

        return [
            'items' => $items,
            'meta' => $meta,
        ];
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

    /** @return array<string,mixed>|'PROJECT_TASK_PREFIX_ALREADY_EXISTS' */
    public function create(array $input, array $actor): array|string
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $now = gmdate('Y-m-d H:i:s');
        $publicId = Ulid::generate('prj');
        $creatorUserId = (int)($actor['id'] ?? 0);
        $teamPublicId = $this->resolveTeamPublicId($input, $actor);
        $managerUserId = null;

        if (array_key_exists('manager_user_public_id', $input)) {
            $managerPublicId = trim((string)$input['manager_user_public_id']);
            if ($managerPublicId !== '') {
                $manager = $this->users->findByPublicIdInOrganization($managerPublicId, $organizationId);
                if ($manager && (int)($manager['is_active'] ?? 0) === 1) {
                    $managerUserId = (int)$manager['id'];
                }
            }
        } elseif (isset($input['manager_user_id'])) {
            $rawMgr = $input['manager_user_id'];
            if (is_int($rawMgr) || (is_string($rawMgr) && ctype_digit(trim($rawMgr)))) {
                $candidateMgrId = (int)(is_string($rawMgr) ? trim($rawMgr) : $rawMgr);
                if ($candidateMgrId < 0) {
                    return null;
                }
                if ($candidateMgrId === 0) {
                    $managerUserId = null;
                } else {
                    if (empty($actor['is_root']) && ($organizationId === null || $organizationId <= 0)) {
                        return null;
                    }
                    $manager = $this->users->findByIdInOrganization($candidateMgrId, $organizationId);
                    if (!$manager || (int)($manager['is_active'] ?? 0) !== 1) {
                        return null;
                    }
                    $managerUserId = (int)$manager['id'];
                }
            } elseif ($rawMgr === '' || $rawMgr === null) {
                $managerUserId = null;
            } else {
                return null;
            }
        }

        // Resolve task_key_prefix. The database remains the final authority: two
        // simultaneous requests can both observe a free prefix before either insert.
        $prefixWasGenerated = empty($input['task_key_prefix']);
        $taskKeyPrefix = null;
        if (!empty($input['task_key_prefix'])) {
            $taskKeyPrefix = $this->resolveTaskKeyPrefix((string)$input['task_key_prefix'], null);
            if ($taskKeyPrefix === null) {
                // Fail closed: a NULL prefix insert would succeed silently because
                // NULLs are exempt from uq_projects_task_key_prefix, dropping the
                // requested key instead of reporting the conflict.
                return 'PROJECT_TASK_PREFIX_ALREADY_EXISTS';
            }
        } else {
            $taskKeyPrefix = $this->taskKeys?->generateProjectPrefix((string)($input['title'] ?? ''));
            $taskKeyPrefix = $this->taskKeys?->ensureUniqueProjectPrefix($taskKeyPrefix ?? 'PRJ', null) ?? 'PRJ';
        }

        $plannedDates = [];
        if (array_key_exists('planned_start_date', $input)) {
            $plannedDates['planned_start_date'] = $this->normalizePlannedDate($input['planned_start_date']);
            if ($plannedDates['planned_start_date'] === null && $input['planned_start_date'] !== null && trim((string)$input['planned_start_date']) !== '') {
                return 'INVALID_PLANNED_DATES';
            }
        }
        if (array_key_exists('planned_end_date', $input)) {
            $plannedDates['planned_end_date'] = $this->normalizePlannedDate($input['planned_end_date']);
            if ($plannedDates['planned_end_date'] === null && $input['planned_end_date'] !== null && trim((string)$input['planned_end_date']) !== '') {
                return 'INVALID_PLANNED_DATES';
            }
        }
        if (isset($plannedDates['planned_start_date'], $plannedDates['planned_end_date'])
            && $plannedDates['planned_start_date'] !== null && $plannedDates['planned_end_date'] !== null
            && $plannedDates['planned_start_date'] > $plannedDates['planned_end_date']) {
            return 'INVALID_PLANNED_DATES';
        }

        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                try {
                    $this->projects->create(array_merge([
                        'public_id' => $publicId,
                        'title' => trim((string)$input['title']),
                        'description' => trim((string)($input['description'] ?? '')),
                        'status_code' => (string)($input['status'] ?? 'active'),
                        'priority_code' => (string)($input['priority'] ?? 'normal'),
                        'client_public_id' => (string)($input['client_public_id'] ?? ''),
                        'task_key_prefix' => $taskKeyPrefix,
                        'manager_user_id' => $managerUserId,
                        'team_public_id' => $teamPublicId,
                        'created_by_user_id' => $creatorUserId,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'row_version' => 1,
                    ], $plannedDates), $organizationId);
                    break;
                } catch (PDOException $e) {
                    AppLog::error('[ProjectService::create] task_key_prefix conflict: ' . $e->getMessage());
                    if (!$this->isTaskKeyPrefixDuplicate($e)) {
                        throw $e;
                    }

                    if (!$prefixWasGenerated || $attempt === 2) {
                        if ($ownTransaction && $this->pdo->inTransaction()) {
                            $this->pdo->rollBack();
                        }
                        return 'PROJECT_TASK_PREFIX_ALREADY_EXISTS';
                    }

                    $taskKeyPrefix = $this->taskKeys?->ensureUniqueProjectPrefix($taskKeyPrefix ?? 'PRJ', null) ?? 'PRJ';
                }
            }

            $project = $this->projects->findByPublicId($publicId, $organizationId);
            if (is_array($project)) {
                // Initialize task key counter for this project
                if ($taskKeyPrefix !== null && $this->keyCounters !== null) {
                    $this->keyCounters->ensureProjectCounter((int)$project['id'], $taskKeyPrefix);
                }
                if (class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                    $snapshotOrgId = (int)($organizationId ?? ($project['organization_id'] ?? 0));
                    $roleSnapshot = [];
                    if ($snapshotOrgId > 0 && $this->pdo !== null && class_exists(\Api\System\Library\Module\ModuleRoleVersions::class)) {
                        \Api\System\Library\Module\ModuleRoleVersions::bumpProjectCreate($this->pdo, $snapshotOrgId, $publicId);
                        $roleSnapshot = \Api\System\Library\Module\ModuleRoleVersions::snapshotProject($this->pdo, $snapshotOrgId, $publicId);
                    }
                    \Api\System\Library\Module\ModuleEventJournal::record(
                        $this->pdo,
                        'project',
                        $publicId,
                        $snapshotOrgId,
                        'create',
                        'create:' . $publicId,
                        [
                            'actor_id' => $creatorUserId,
                            'changed_fields' => [],
                            'role_snapshot' => $roleSnapshot,
                            'origin' => 'project_service',
                        ]
                    );
                }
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

        if (is_array($project)) {
            if ($managerUserId !== null && $managerUserId > 0) {
                $this->notifications?->notifyProjectManagerAssigned($project, $managerUserId, $actor);
            }
            $memberIds = $this->extractTeamMemberIdsByPublicId($teamPublicId);
            if ($memberIds !== []) {
                $this->notifications?->notifyProjectMembersAdded($project, $memberIds, $actor);
            }
            $this->chats?->ensureProjectChat($project, $actor);
        }

        return $project ?: ['public_id' => $publicId];
    }

    private function isTaskKeyPrefixDuplicate(PDOException $exception): bool
    {
        $message = strtolower($exception->getMessage());
        return (string)$exception->getCode() === '23000'
            && (str_contains($message, 'task_key_prefix') || str_contains($message, 'uq_projects_task_key_prefix'));
    }

    public function get(string $publicId, array $actor): ?array
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $project = $this->projects->findByPublicId($publicId, $organizationId);
        if (!$project) {
            return null;
        }

        if (!$this->canAccess($project, $actor)) {
            return null;
        }

        return $this->sanitizeProject($project, $actor);
    }

    /**
     * Numeric id of a project the actor is allowed to work with, or null when the
     * project does not exist, is out of the actor's organization, or is otherwise
     * invisible to them.
     *
     * sanitizeProject() deliberately strips the internal id, so a caller that has
     * to write `tasks.project_id` cannot use get() — this resolver keeps the very
     * same findByPublicId() + canAccess() pair instead of re-implementing the
     * permission model (used by SubtaskService for an explicitly chosen project).
     */
    public function resolveProjectIdForActor(string $publicId, array $actor): ?int
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $project = $this->projects->findByPublicId($publicId, $organizationId);
        if (!$project || !$this->canAccess($project, $actor)) {
            return null;
        }

        return isset($project['id']) ? (int)$project['id'] : null;
    }

    /** @return array<string,mixed>|null|'ROW_VERSION_CONFLICT' */
    public function update(string $publicId, array $input, array $actor): array|string|null
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $project = $this->projects->findByPublicId($publicId, $organizationId);
        if (!$project) {
            return null;
        }
        if (!$this->canManage($project, $actor)) {
            return null;
        }

        $beforeManagerUserId = (int)($project['manager_user_id'] ?? 0);
        $beforeTeamPublicId = trim((string)($project['team_public_id'] ?? ''));

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input)) {
            $expected = (int)$input['row_version'];
            $current = (int)($project['row_version'] ?? 0);
            if ($expected > 0 && $expected !== $current) {
                return 'ROW_VERSION_CONFLICT';
            }
            if ($expected > 0) {
                $expectedRowVersion = $expected;
            }
        }

        $set = [];
        if (array_key_exists('title', $input)) {
            $set['title'] = trim((string)$input['title']);
        }
        if (array_key_exists('description', $input)) {
            $set['description'] = trim((string)$input['description']);
        }
        if (array_key_exists('status', $input)) {
            $set['status_code'] = (string)$input['status'];
            // ТЗ 7.3: нельзя завершить проект, пока есть незакрытые задачи
            $oldStatus = (string)($project['status_code'] ?? '');
            if ($set['status_code'] !== $oldStatus && TaskStatusSemantics::isSuccessfulCompletion($this->pdo, $set['status_code'])) {
                $openTasks = $this->projects->countOpenTasksByProjectId((int)$project['id']);
                if ($openTasks > 0) {
                    return ['error' => 'PROJECT_HAS_OPEN_TASKS', 'open_task_count' => $openTasks];
                }
            }
        }
        if (array_key_exists('priority', $input)) {
            $set['priority_code'] = (string)$input['priority'];
        }
        if (array_key_exists('planned_start_date', $input)) {
            $set['planned_start_date'] = $this->normalizePlannedDate($input['planned_start_date']);
            if ($set['planned_start_date'] === null && $input['planned_start_date'] !== null && trim((string)$input['planned_start_date']) !== '') {
                return 'INVALID_PLANNED_DATES';
            }
        }
        if (array_key_exists('planned_end_date', $input)) {
            $set['planned_end_date'] = $this->normalizePlannedDate($input['planned_end_date']);
            if ($set['planned_end_date'] === null && $input['planned_end_date'] !== null && trim((string)$input['planned_end_date']) !== '') {
                return 'INVALID_PLANNED_DATES';
            }
        }
        if (array_key_exists('planned_start_date', $set) || array_key_exists('planned_end_date', $set)) {
            $finalStart = array_key_exists('planned_start_date', $set) ? $set['planned_start_date'] : ($project['planned_start_date'] ?? null);
            $finalEnd = array_key_exists('planned_end_date', $set) ? $set['planned_end_date'] : ($project['planned_end_date'] ?? null);
            if ($finalStart !== null && $finalEnd !== null && $finalStart !== '' && $finalEnd !== '' && (string)$finalStart > (string)$finalEnd) {
                return 'INVALID_PLANNED_DATES';
            }
        }
        if (array_key_exists('client_public_id', $input)) {
            $set['client_public_id'] = (string)$input['client_public_id'];
        }
        if (array_key_exists('manager_user_id', $input)) {
            $rawMgr = $input['manager_user_id'];
            if ($rawMgr === null || $rawMgr === '') {
                $set['manager_user_id'] = null;
            } elseif (is_int($rawMgr) || (is_string($rawMgr) && ctype_digit(trim($rawMgr)))) {
                $candidateMgrId = (int)(is_string($rawMgr) ? trim($rawMgr) : $rawMgr);
                if ($candidateMgrId < 0) {
                    return null;
                }
                if ($candidateMgrId === 0) {
                    $set['manager_user_id'] = null;
                } else {
                    if (empty($actor['is_root']) && ($organizationId === null || $organizationId <= 0)) {
                        return null;
                    }
                    $manager = $this->users->findByIdInOrganization($candidateMgrId, $organizationId);
                    if (!$manager || (int)($manager['is_active'] ?? 0) !== 1) {
                        return null;
                    }
                    $set['manager_user_id'] = (int)$manager['id'];
                }
            } else {
                return null;
            }
        }
        if (array_key_exists('manager_user_public_id', $input)) {
            $managerPublicId = trim((string)$input['manager_user_public_id']);
            if ($managerPublicId === '') {
                $set['manager_user_id'] = null;
            } else {
                $manager = $this->users->findByPublicIdInOrganization($managerPublicId, $organizationId);
                if (!$manager || (int)($manager['is_active'] ?? 0) !== 1) {
                    return null;
                }
                $set['manager_user_id'] = (int)$manager['id'];
            }
        }
        if (array_key_exists('team_public_id', $input)) {
            $set['team_public_id'] = $this->resolveTeamPublicId($input, $actor);
        }
        $set['updated_at'] = gmdate('Y-m-d H:i:s');

        if (array_key_exists('task_key_prefix', $input)) {
            $resolved = $this->resolveTaskKeyPrefix((string)$input['task_key_prefix'], $publicId);
            if ($resolved === null) {
                return null;
            }
            $set['task_key_prefix'] = $resolved;
        }

        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $updated = $this->projects->updateByPublicId($publicId, $set, $expectedRowVersion, $organizationId);
            if (!$updated && $expectedRowVersion !== null) {
                if ($ownTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return 'ROW_VERSION_CONFLICT';
            }

            // Sync counter prefix when project prefix changes
            if (array_key_exists('task_key_prefix', $set) && $this->keyCounters !== null) {
                $projectId = (int)($project['id'] ?? 0);
                if ($projectId > 0) {
                    $this->keyCounters->ensureProjectCounter($projectId, (string)$set['task_key_prefix']);
                }
            }

            $updated = $this->projects->findByPublicId($publicId, $organizationId);
            if (!$updated || !$this->canAccess($updated, $actor)) {
                if ($ownTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return null;
            }

            $afterTeamPublicId = trim((string)($updated['team_public_id'] ?? ''));
            $addedMembers = [];
            if ($afterTeamPublicId !== '' && $afterTeamPublicId !== $beforeTeamPublicId) {
                $beforeMembers = $this->extractTeamMemberIdsByPublicId($beforeTeamPublicId);
                $afterMembers = $this->extractTeamMemberIdsByPublicId($afterTeamPublicId);
                $addedMembers = array_values(array_diff($afterMembers, $beforeMembers));
            }

            $changedFields = [];
            $fieldMap = [
                'title' => 'title',
                'description' => 'description',
                'priority_code' => 'priority',
                'client_public_id' => 'client',
                'task_key_prefix' => 'prefix',
                'planned_start_date' => 'dates',
                'planned_end_date' => 'dates',
                'manager_user_id' => 'manager',
                'team_public_id' => 'team',
                'status_code' => 'status',
            ];
            foreach ($fieldMap as $column => $reason) {
                $beforeValue = $project[$column] ?? null;
                $afterValue = $updated[$column] ?? null;
                if ((string)$beforeValue !== (string)$afterValue && !in_array($reason, $changedFields, true)) {
                    $changedFields[] = $reason;
                }
            }
            if ($addedMembers !== []) {
                try {
                    $lookup = $this->pdo->prepare('SELECT id FROM users WHERE public_id = :public LIMIT 1');
                    foreach ($addedMembers as $memberPublicId) {
                        $lookup->execute(['public' => (string)$memberPublicId]);
                        $memberId = (int)$lookup->fetchColumn();
                        if ($memberId > 0) {
                            $changedFields[] = 'member_added:' . $memberId;
                        }
                    }
                } catch (\Throwable) {
                }
            }
            if ($changedFields !== [] && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                $snapshotOrgId = (int)($organizationId ?? ($updated['organization_id'] ?? 0));
                $roleSnapshot = [];
                if ($snapshotOrgId > 0 && $this->pdo !== null && class_exists(\Api\System\Library\Module\ModuleRoleVersions::class)) {
                    \Api\System\Library\Module\ModuleRoleVersions::bumpProjectAssignmentChanges(
                        $this->pdo,
                        $snapshotOrgId,
                        $publicId,
                        (int)($project['manager_user_id'] ?? 0),
                        trim((string)($project['team_public_id'] ?? ''))
                    );
                    $roleSnapshot = \Api\System\Library\Module\ModuleRoleVersions::snapshotProject($this->pdo, $snapshotOrgId, $publicId);
                }
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    'project',
                    $publicId,
                    $snapshotOrgId,
                    'update',
                    'v' . (int)($updated['row_version'] ?? 0),
                    [
                        'actor_id' => (int)($actor['id'] ?? 0),
                        'changed_fields' => array_values(array_unique($changedFields)),
                        'role_snapshot' => $roleSnapshot,
                        'origin' => 'project_service',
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

        $this->semanticIndex?->removeEntityDocument('project', $publicId);
        $afterManagerUserId = (int)($updated['manager_user_id'] ?? 0);
        if ($afterManagerUserId > 0 && $afterManagerUserId !== $beforeManagerUserId) {
            $this->notifications?->notifyProjectManagerAssigned($updated, $afterManagerUserId, $actor);
        }
        if ($addedMembers !== []) {
            $this->notifications?->notifyProjectMembersAdded($updated, $addedMembers, $actor);
        }
        $this->chats?->ensureProjectChat($updated, $actor);

        return $updated;
    }

    public function delete(string $publicId, array $actor, ?int $expectedRowVersion = null): bool|string
    {
        $organizationId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $project = $this->projects->findByPublicId($publicId, $organizationId);
        if (!$project) {
            return false;
        }
        if (!$this->canManage($project, $actor)) {
            return false;
        }

        if ($expectedRowVersion !== null && ($expectedRowVersion !== (int)($project['row_version'] ?? 0) || !empty($project['archived_at']))) {
            return 'ROW_VERSION_CONFLICT';
        }
        // DELETE is idempotent: a project that is already archived counts as deleted.
        // The archive statement carries `whereNull('archived_at')`, so a repeated
        // DELETE used to answer 404 and nobody could confirm the project was gone —
        // recycle-bin scripts and the e2e sweeps ended up unable to clean up after
        // themselves (PRJ-426). The permission check stays first, so an actor without
        // manage rights still learns nothing about an unreadable project.
        if ((string)($project['archived_at'] ?? '') !== '') {
            return true;
        }

        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $archived = $this->projects->archiveByPublicId($publicId, gmdate('Y-m-d H:i:s'), $organizationId, $expectedRowVersion);
            if ($archived && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                $snapshotOrgId = (int)($organizationId ?? ($project['organization_id'] ?? 0));
                $roleSnapshot = ($snapshotOrgId > 0 && $this->pdo !== null && class_exists(\Api\System\Library\Module\ModuleRoleVersions::class))
                    ? \Api\System\Library\Module\ModuleRoleVersions::snapshotProject($this->pdo, $snapshotOrgId, $publicId)
                    : [];
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    'project',
                    $publicId,
                    $snapshotOrgId,
                    'archive',
                    'archive:' . $publicId,
                    [
                        'actor_id' => (int)($actor['id'] ?? 0),
                        'changed_fields' => ['archive'],
                        'role_snapshot' => $roleSnapshot,
                        'origin' => 'project_service',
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
        if ($archived) {
            $this->semanticIndex?->removeEntityDocument('project', $publicId);
            // the project's system chat must not outlive the project
            $this->chats?->archiveSystemChatFor(null, (int)($project['id'] ?? 0));
        }

        return !$archived && $expectedRowVersion !== null ? 'ROW_VERSION_CONFLICT' : $archived;
    }

    /** @param array<string,mixed> $project */
    /** @param array<string,mixed> $actor */
    private function canAccess(array $project, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        // RLS: external users can only access projects for their counterparty
        // (observer) or their explicitly granted projects (executor).
        if (!empty((int)($actor['is_external'] ?? 0))) {
            // Fail closed on a missing service too: without it the actor would
            // fall through to the internal ownership checks below and be judged
            // as if they were an employee.
            if (!$this->externalUsers) {
                return false;
            }

            if ($this->externalUsers->getExternalRole($actorId) === ExternalUserService::ROLE_EXECUTOR) {
                return $this->externalUsers->hasExecutorProjectAccess($actorId, (int)($project['id'] ?? 0));
            }

            $cpPublicId = $this->externalUsers->getCounterpartyPublicId($actorId);
            if ($cpPublicId === '') {
                return false;
            }
            return (string)($project['client_public_id'] ?? '') === $cpPublicId;
        }

        // Permission = capability (internal actors only): holders of
        // project.manage or task.manage may read any project of their
        // workspace — task create/move/list filters depend on it. Relations
        // below stay the fallback for actors without either permission.
        if (!ActorPermission::sameOrganization($actor, $project)) {
            return false;
        }

        if (ActorPermission::canReadAllProjects($actor)) {
            return true;
        }

        return (int)($project['created_by_user_id'] ?? 0) === $actorId
            || (int)($project['manager_user_id'] ?? 0) === $actorId
            || (int)($project['team_manager_user_id'] ?? 0) === $actorId
            || in_array($actorId, $this->decodeTeamMemberIds($project['team_member_user_ids'] ?? null), true)
            || $this->projects->hasTaskForUser((int)($project['id'] ?? 0), $actorId);
    }

    /**
     * Manager-level check, stricter than canAccess(): the project's creator,
     * assigned manager or the project's team manager. Reused by other
     * services (e.g. ProjectModuleService) that gate destructive project-scoped
     * actions on the same standard used for project-level writes here.
     */
    public function canManage(array $project, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        if (!ActorPermission::sameOrganization($actor, $project)) {
            return false;
        }

        if (ActorPermission::canManageAllProjects($actor)) {
            return true;
        }

        return (int)($project['created_by_user_id'] ?? 0) === $actorId
            || (int)($project['manager_user_id'] ?? 0) === $actorId
            || (int)($project['team_manager_user_id'] ?? 0) === $actorId;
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

    private function resolveTeamPublicId(array $input, array $actor): ?string
    {
        if (!array_key_exists('team_public_id', $input)) {
            return null;
        }

        $teamPublicId = trim((string)$input['team_public_id']);
        if ($teamPublicId === '') {
            return null;
        }

        if (!$this->teams->teamExists($teamPublicId)) {
            return null;
        }

        if ((bool)($actor['is_root'] ?? false)) {
            return $teamPublicId;
        }

        $accessibleTeamIds = $this->accessibleTeamPublicIds($actor);
        return in_array($teamPublicId, $accessibleTeamIds, true) ? $teamPublicId : null;
    }

    /** @return int[] */
    private function extractTeamMemberIdsByPublicId(?string $teamPublicId): array
    {
        $publicId = trim((string)$teamPublicId);
        if ($publicId === '') {
            return [];
        }

        $team = $this->teams->findByPublicId($publicId);
        if (!$team) {
            return [];
        }

        $raw = $team['member_user_ids'] ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn(int $value): bool => $value > 0)));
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

    private function resolveTaskKeyPrefix(string $rawPrefix, ?string $exceptProjectPublicId): ?string
    {
        if ($this->taskKeys === null) {
            return null;
        }

        $normalized = $this->taskKeys->normalizePrefix($rawPrefix);

        if ($normalized === '') {
            return null;
        }

        if (!$this->taskKeys->isValidPrefix($normalized)) {
            return null;
        }

        if ($this->taskKeys->isReservedPrefix($normalized)) {
            return null;
        }

        // Check for duplicate prefix - return null so controller can return PROJECT_TASK_PREFIX_ALREADY_EXISTS
        if ($this->projects->taskKeyPrefixExists($normalized, $exceptProjectPublicId)) {
            return null;
        }

        return $normalized;
    }

    /**
     * Strip internal staff identities from project data for external users.
     * Mirrors TaskService::sanitizeTask() so external users cannot see staff
     * public IDs, names, or internal IDs even through the projects endpoint (M-6).
     */
    private function sanitizeProject(array $project, array $actor): array
    {
        if (empty((int)($actor['is_external'] ?? 0))) {
            return $project;
        }

        unset($project['manager_user_public_id'], $project['manager_user_name']);
        unset($project['creator_user_public_id'], $project['creator_user_name']);
        unset($project['team_manager_user_id'], $project['team_member_user_ids']);
        unset($project['manager_user_id'], $project['created_by_user_id']);
        unset($project['id']);

        return $project;
    }

    private function normalizePlannedDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string)$value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $raw));
        return checkdate($month, $day, $year) ? $raw : null;
    }

}
