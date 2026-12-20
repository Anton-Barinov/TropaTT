<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use Api\Model\Subtask\SubtaskRepository;
use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Support\Ulid;

final class SubtaskService
{
    /** @param TaskService|object $tasks */
    public function __construct(
        private readonly SubtaskRepository $subtasks,
        private readonly object $tasks,
        private readonly ?TaskKeyService $taskKeys = null,
        private readonly ?HtmlSanitizer $htmlSanitizer = null,
        private readonly ?ProjectService $projects = null,
        private readonly ?SettingService $settings = null
    ) {
    }

    public function listByTask(string $taskPublicId, array $actor): ?array
    {
        $task = $this->tasks->get($taskPublicId, $actor);
        if (!$task) {
            return null;
        }

        return array_map(fn(array $item): array => $this->sanitizeSubtask($item), $this->subtasks->listByTaskPublicId($taskPublicId));
    }

    /** @return array<string,mixed>|'DESCRIPTION_TOO_LONG'|'PROJECT_NOT_FOUND'|null */
    public function create(string $taskPublicId, array $input, array $actor): array|string|null
    {
        $task = $this->tasks->get($taskPublicId, $actor);
        if (!$task) {
            return null;
        }

        $parentTask = $this->subtasks->parentTaskByPublicId($taskPublicId);
        if (!$parentTask) {
            return null;
        }

        $organizationId = (int)($task['organization_id'] ?? 0) ?: ((int)($actor['organization_id'] ?? 0) ?: null);
        $assigneeUserId = null;
        if (($input['assignee_user_id'] ?? $input['assignee_user_public_id'] ?? '') !== '') {
            $assigneeInput = $this->tasks->normalizeAssigneeInput(
                array_intersect_key($input, array_flip(['assignee_user_id', 'assignee_user_public_id'])),
                $organizationId,
                !empty($actor['is_root'])
            );
            if (is_string($assigneeInput)) {
                return $assigneeInput;
            }
            $assigneeUserId = $assigneeInput['assignee_user_id'];
        }

        $childPublicId = Ulid::generate('tsk');
        $now = !empty($input['created_at']) ? (string)$input['created_at'] : gmdate('Y-m-d H:i:s');
        $updatedAt = !empty($input['updated_at']) ? (string)$input['updated_at'] : $now;

        $sortOrder = isset($input['sort_order'])
            ? max(0, (int)$input['sort_order'])
            : $this->subtasks->nextSortOrderForParentTaskId((int)$parentTask['id']);

        // ТЗ 4.3: subtasks must always get a key. The prefix is inherited from
        // the parent task (TASK-1 -> TASK-2, PRJ-1 -> PRJ-2), falling back to
        // the project prefix and then to the global TASK prefix. Without this a
        // subtask would be created with an empty task_key.
        $parentProjectId = (int)($parentTask['project_id'] ?? 0) ?: null;
        $childProjectId = $parentProjectId;
        // The create form offers the full project list, so the author may point
        // the subtask at another project. An explicit, accessible project wins;
        // an empty or absent field keeps the historical inheritance from the
        // parent task (the field is pre-filled with the parent's project).
        if ($this->hasExplicitProject($input)) {
            $explicitProjectId = $this->resolveProjectId((string)$input['project_public_id'], $actor);
            if ($explicitProjectId === null) {
                return 'PROJECT_NOT_FOUND';
            }
            $childProjectId = $explicitProjectId;
        }

        $taskKeyData = null;
        if ($this->taskKeys !== null) {
            // parentTaskByPublicId() selects a minimal column set, so read the
            // prefix from the fully-loaded task row (same task) instead.
            $inheritedPrefix = trim((string)($task['task_key_prefix'] ?? $parentTask['task_key_prefix'] ?? ''));
            // The parent's prefix only describes the parent's project: a subtask
            // deliberately moved elsewhere is keyed by the project it lands in.
            $keyPrefix = $childProjectId === $parentProjectId && $inheritedPrefix !== '' ? $inheritedPrefix : null;
            $taskKeyData = $this->taskKeys->assignNextTaskKey($childProjectId, $keyPrefix);
        }

        $description = $this->sanitizeDescription((string)($input['description'] ?? ''));
        if (mb_strlen($description) > 8000) {
            return 'DESCRIPTION_TOO_LONG';
        }


        $directClientPublicId = !empty($input['client_public_id']) ? trim((string)$input['client_public_id']) : null;
        $parentClientPublicId = !empty($parentTask['client_public_id'])
            ? (string)$parentTask['client_public_id']
            : (!empty($task['task_client_public_id']) ? (string)$task['task_client_public_id'] : null);
        if ($parentClientPublicId === null && !empty($task['client_public_id'])) {
            $parentClientPublicId = (string)$task['client_public_id'];
        }
        $clientPublicId = $directClientPublicId ?? ($parentClientPublicId ?? ($parentTask['client_public_id'] ?? null));

        $startAt = !empty($input['start_at'])
            ? $this->normalizeDueAt((string)$input['start_at'])
            : (!array_key_exists('start_at', $input) && !empty($parentTask['start_at']) ? (string)$parentTask['start_at'] : (!array_key_exists('start_at', $input) && !empty($task['start_at']) ? (string)$task['start_at'] : null));

        $dueAt = !empty($input['due_at'])
            ? $this->normalizeDueAt((string)$input['due_at'])
            : (!empty($parentTask['due_at']) ? (string)$parentTask['due_at'] : (!empty($task['due_at']) ? (string)$task['due_at'] : null));

        $endAt = !empty($input['end_at'])
            ? $this->normalizeDueAt((string)$input['end_at'])
            : null;

        for ($attempt = 1; ; $attempt++) {
            try {
                $this->subtasks->createTask([
                    'public_id' => $childPublicId,
                    'organization_id' => $organizationId,
                    'project_id' => $childProjectId,
                    // A subtask belongs to the same work context as its parent: the
                    // project was already inherited above, and the parent's own client
                    // must travel with it — otherwise the child shows up in the task
                    // lists as a loose task with no client even though its parent has
                    // one (the project's client is a read-time join and does not count
                    // as the task's own client). Can be overridden via explicit client_public_id.
                    'client_public_id' => $clientPublicId,
                    'task_key' => $taskKeyData['task_key'] ?? null,
                    'task_key_prefix' => $taskKeyData['task_key_prefix'] ?? null,
                    'task_sequence_number' => $taskKeyData['task_sequence_number'] ?? null,
                    'title' => trim((string)$input['title']),
                    'description' => $description,
                    'status_code' => (string)($input['status'] ?? 'new'),
                    'priority_code' => (string)($input['priority'] ?? ($parentTask['priority_code'] ?? 'normal')),
                    'due_at' => $dueAt,
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                    'assignee_user_id' => $assigneeUserId,
                    'creator_user_id' => (int)($actor['id'] ?? 0) ?: (int)($parentTask['creator_user_id'] ?? 0),
                    'archived_at' => null,
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $updatedAt,
                    'row_version' => 1,
                ]);
                break;
            } catch (\PDOException $e) {
                if (!$this->isDuplicateTaskKey($e) || $attempt >= 10) {
                    throw $e;
                }

                AppLog::warning('[SubtaskService::create] task key already taken, assigning the next one: ' . ($taskKeyData['task_key'] ?? 'null'));
                if ($this->taskKeys !== null) {
                    $taskKeyData = $this->taskKeys->assignNextTaskKey($childProjectId, $keyPrefix);
                }
            }
        }

        $childTaskId = $this->subtasks->taskIdByPublicId($childPublicId);
        if ($childTaskId === null) {
            return null;
        }

        $this->subtasks->createRelation([
            'public_id' => Ulid::generate('trl'),
            'parent_task_id' => (int)$parentTask['id'],
            'child_task_id' => $childTaskId,
            'relation_type' => 'subtask',
            'sort_order' => $sortOrder,
            'legacy_subtask_public_id' => null,
            'created_at' => $now,
            'updated_at' => $updatedAt,
        ]);

        if ($this->shouldSyncParentDates($input)) {
            $this->syncParentDateBounds((int)$parentTask['id'], (string)$taskPublicId);
        }

        $created = $this->subtasks->findByPublicId($childPublicId);
        return $created ? $this->sanitizeSubtask($created) : null;
    }

    public function get(string $publicId, array $actor): ?array
    {
        $item = $this->subtasks->findByPublicId($publicId);
        if (!$item) {
            return null;
        }

        $parentTask = $this->tasks->get((string)$item['parent_task_public_id'], $actor);
        if (!$parentTask) {
            return null;
        }

        return $this->sanitizeSubtask($item);
    }

    /** @return array<string,mixed>|'DESCRIPTION_TOO_LONG'|'PROJECT_NOT_FOUND'|null */
    public function update(string $publicId, array $input, array $actor): array|string|null
    {
        $current = $this->subtasks->findByPublicId($publicId);
        if (!$current) {
            return null;
        }

        $parentTask = $this->tasks->get((string)$current['parent_task_public_id'], $actor);
        if (!$parentTask) {
            return null;
        }

        if (array_key_exists('description', $input)) {
            $input['description'] = $this->sanitizeDescription((string)$input['description']);
            if (mb_strlen($input['description']) > 8000) {
                return 'DESCRIPTION_TOO_LONG';
            }
        }

        $taskSet = [];
        if (!isset($input['status']) && isset($input['status_code']) && is_string($input['status_code'])) {
            $input['status'] = trim($input['status_code']);
        }
        if (array_key_exists('title', $input)) {
            $taskSet['title'] = trim((string)$input['title']);
        }
        if (array_key_exists('description', $input)) {
            $taskSet['description'] = trim((string)$input['description']);
        }
        if (array_key_exists('status', $input)) {
            $taskSet['status_code'] = (string)$input['status'];
        }
        if (array_key_exists('client_public_id', $input)) {
            $clientPublicId = trim((string)$input['client_public_id']);
            $taskSet['client_public_id'] = $clientPublicId !== '' ? $clientPublicId : null;
        }
        if (array_key_exists('priority', $input)) {
            $taskSet['priority_code'] = (string)$input['priority'];
        }
        if (array_key_exists('due_at', $input)) {
            $taskSet['due_at'] = $input['due_at'] !== '' ? $this->normalizeDueAt((string)$input['due_at']) : null;
        }
        if (array_key_exists('start_at', $input)) {
            $taskSet['start_at'] = $input['start_at'] !== '' ? $this->normalizeDueAt((string)$input['start_at']) : null;
        }
        if (array_key_exists('end_at', $input)) {
            $taskSet['end_at'] = $input['end_at'] !== '' ? $this->normalizeDueAt((string)$input['end_at']) : null;
        }
        if (array_key_exists('assignee_user_public_id', $input) || array_key_exists('assignee_user_id', $input)) {
            $organizationId = (int)($parentTask['organization_id'] ?? 0) ?: ((int)($actor['organization_id'] ?? 0) ?: null);
            $assigneeInput = $this->tasks->normalizeAssigneeInput(
                array_intersect_key($input, array_flip(['assignee_user_id', 'assignee_user_public_id'])),
                $organizationId,
                !empty($actor['is_root'])
            );
            if (is_string($assigneeInput)) {
                return $assigneeInput;
            }
            $taskSet['assignee_user_id'] = $assigneeInput['assignee_user_id'];
        }
        if (array_key_exists('project_public_id', $input)) {
            $projectPublicId = trim((string)$input['project_public_id']);
            if ($projectPublicId === '') {
                // Empty puts the subtask back where it started: the parent's
                // project. A subtask is never left dangling while its parent
                // still sits in a project.
                $parentProjectId = (int)($parentTask['project_id'] ?? 0) ?: null;
                if ($parentProjectId !== null) {
                    $taskSet['project_id'] = $parentProjectId;
                }
            } else {
                $projectId = $this->resolveProjectId($projectPublicId, $actor);
                if ($projectId === null) {
                    return 'PROJECT_NOT_FOUND';
                }
                $taskSet['project_id'] = $projectId;
            }
        }
        $expected = (int)($input['row_version'] ?? $current['row_version']);
        if ($expected !== (int)$current['row_version']) {
            return 'ROW_VERSION_CONFLICT';
        }
        if ($taskSet !== [] || array_key_exists('sort_order', $input)) {
            $written = $this->subtasks->atomic(function () use ($current, $taskSet, $input, $expected): bool {
                $id = (string)$current['public_id'];
                $taskSet['updated_at'] = gmdate('Y-m-d H:i:s');
                if (!$this->subtasks->updateTaskByPublicId($id, $taskSet, $expected)) {
                    return false;
                }
                if (array_key_exists('sort_order', $input)) {
                    $this->subtasks->updateRelationByChildTaskPublicId($id, [
                        'sort_order' => max(0, (int)$input['sort_order']),
                        'updated_at' => $taskSet['updated_at'],
                    ]);
                }
                if ($this->shouldSyncParentDates($input) && !empty($current['parent_task_id']) && !empty($current['parent_task_public_id'])) {
                    $this->syncParentDateBounds((int)$current['parent_task_id'], (string)$current['parent_task_public_id']);
                }
                return true;
            });
            if (!$written) {
                return 'ROW_VERSION_CONFLICT';
            }
        }

        $updated = $this->subtasks->findByPublicId((string)$current['public_id']);
        return $updated ? $this->sanitizeSubtask($updated) : null;
    }

    public function delete(string $publicId, array $actor, ?int $expected = null): bool|string
    {
        $current = $this->subtasks->findByPublicId($publicId);
        if (!$current) {
            return false;
        }

        // The parent lookup authorises the call. When the parent task itself is
        // gone the subtask is an orphan left by an older build (deleting a task
        // did not cascade) — it must still be removable, otherwise it stays in
        // task lists forever. Ownership of the subtask row is the fallback check.
        $parentTask = $this->tasks->get((string)$current['parent_task_public_id'], $actor);
        if (!$parentTask && !$this->canDeleteOrphanSubtask($current, $actor)) {
            return false;
        }

        return $this->subtasks->atomic(function () use ($current, $expected): bool|string {
            $id = (string)$current['public_id'];
            if (!$this->subtasks->softDeleteTaskByPublicId($id, gmdate('Y-m-d H:i:s'), $expected ?? (int)$current['row_version'])) {
                return 'ROW_VERSION_CONFLICT';
            }
            $this->subtasks->deleteRelationByChildTaskPublicId($id);
            return true;
        });
    }

    /** @param array<string,mixed> $subtask */
    /** @param array<string,mixed> $actor */
    private function canDeleteOrphanSubtask(array $subtask, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        // Permission = capability: an orphan has no parent task left to reason
        // about, so task.manage is the only sensible grant left.
        if (ActorPermission::canManageTasks($actor) && ActorPermission::sameOrganization($actor, $subtask)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        return $actorId === (int)($subtask['creator_user_id'] ?? 0)
            || $actorId === (int)($subtask['assignee_user_id'] ?? 0);
    }

    private function sanitizeDescription(string $description): string
    {
        return ($this->htmlSanitizer ?? new HtmlSanitizer())->sanitize($description);
    }

    private function hasExplicitProject(array $input): bool
    {
        return array_key_exists('project_public_id', $input)
            && trim((string)$input['project_public_id']) !== '';
    }

    /**
     * Numeric id of an explicitly chosen project, or null when it cannot be used.
     *
     * Validation mirrors TaskService::create()/update(): the project must exist,
     * belong to the actor's organization and pass ProjectService::canAccess().
     * External guests stay pinned to the parent's work context, so for them any
     * attempt to name a project fails closed instead of silently landing
     * somewhere the parent task does not belong to.
     */
    private function resolveProjectId(string $projectPublicId, array $actor): ?int
    {
        if ($this->projects === null || !empty($actor['is_external'])) {
            return null;
        }

        return $this->projects->resolveProjectIdForActor($projectPublicId, $actor);
    }

    /** @param array<string,mixed> $item */
    private function sanitizeSubtask(array $item): array
    {
        if (array_key_exists('description', $item)) {
            $item['description'] = $this->sanitizeDescription((string)$item['description']);
        }

        $parentDue = $item['parent_due_at'] ?? null;
        $dueAt = $item['due_at'] ?? null;
        $item['is_overdue_vs_parent'] = false;
        if (!empty($dueAt) && !empty($parentDue)) {
            $subDueTime = strtotime((string)$dueAt);
            $parentDueTime = strtotime((string)$parentDue);
            if ($subDueTime !== false && $parentDueTime !== false && $subDueTime > $parentDueTime) {
                $item['is_overdue_vs_parent'] = true;
            }
        }

        return $item;
    }

    public function shouldSyncParentDates(array $input): bool
    {
        if (isset($input['sync_parent_dates'])) {
            return filter_var($input['sync_parent_dates'], FILTER_VALIDATE_BOOLEAN);
        }

        if ($this->settings !== null) {
            $setting = $this->settings->get('tasks', 'cascade_subtask_dates');
            if (!empty($setting['value'])) {
                return true;
            }
        }

        return false;
    }

    public function syncParentDateBounds(int $parentTaskId, string $parentTaskPublicId): void
    {
        $bounds = $this->subtasks->calculateSubtaskDateBounds($parentTaskId);
        if (!$bounds) {
            return;
        }

        $parent = $this->subtasks->parentTaskByPublicId($parentTaskPublicId);
        if (!$parent) {
            return;
        }

        $updates = [];
        if (!empty($bounds['max_due_at'])) {
            $parentDue = !empty($parent['due_at']) ? (string)$parent['due_at'] : null;
            if ($parentDue === null || strtotime((string)$bounds['max_due_at']) > strtotime($parentDue)) {
                $updates['due_at'] = (string)$bounds['max_due_at'];
            }
        }

        if (!empty($bounds['min_start_at'])) {
            $parentStart = !empty($parent['start_at']) ? (string)$parent['start_at'] : null;
            if ($parentStart === null || strtotime((string)$bounds['min_start_at']) < strtotime($parentStart)) {
                $updates['start_at'] = (string)$bounds['min_start_at'];
            }
        }

        if (!empty($bounds['max_end_at'])) {
            $parentEnd = !empty($parent['end_at']) ? (string)$parent['end_at'] : null;
            if ($parentEnd === null || strtotime((string)$bounds['max_end_at']) > strtotime($parentEnd)) {
                $updates['end_at'] = (string)$bounds['max_end_at'];
            }
        }

        if ($updates !== []) {
            $updates['updated_at'] = gmdate('Y-m-d H:i:s');
            $this->subtasks->updateTaskByPublicId($parentTaskPublicId, $updates);
        }
    }

    private function isDuplicateTaskKey(\PDOException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return (string)$exception->getCode() === '23000'
            && (str_contains($message, 'uq_tasks_task_key') || str_contains($message, 'task_key'));
    }

    private function normalizeDueAt(string $value): string
    {
        $raw = trim($value);
        if ($raw === '') {
            return $raw;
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
            AppLog::error('[SubtaskService::normalizeDueAt] ' . $e->getMessage());
            return $raw;
        }
    }
}
