<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Common\UserRepository;
use Api\Model\Tag\TagRepository;

final class TaskBulkService
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly TagRepository $tags,
        private readonly UserRepository $users
    ) {
    }

    public static function versionError(array $payload, bool $required): ?string
    {
        if (!array_key_exists('row_versions', $payload)) {
            return $required ? 'ROW_VERSION_REQUIRED' : null;
        }
        $ids = $payload['task_public_ids'] ?? null;
        $versions = $payload['row_versions'];
        if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 100
            || !is_array($versions) || !array_is_list($versions) || count($ids) !== count($versions)) {
            return 'INVALID_ROW_VERSION';
        }
        $seen = [];
        foreach ($ids as $i => $id) {
            if (!is_string($id) || $id === '' || $id !== trim($id) || isset($seen[$id])
                || !is_int($versions[$i]) || $versions[$i] < 1) {
                return 'INVALID_ROW_VERSION';
            }
            $seen[$id] = true;
        }
        return null;
    }

    public function apply(array $payload, array $actor): array|string
    {
        $error = self::versionError($payload, trim((string)($actor['api_key_public_id'] ?? '')) !== '');
        if ($error !== null) {
            return $error;
        }
        $taskPublicIds = array_values(array_unique(array_filter(
            array_map(static fn($id): string => trim((string)$id), (array)($payload['task_public_ids'] ?? [])),
            static fn(string $id): bool => $id !== ''
        )));

        if ($taskPublicIds === []) {
            return 'TASK_IDS_REQUIRED';
        }

        $changes = (array)($payload['changes'] ?? []);

        $assigneeProvided = array_key_exists('assignee_user_public_id', $changes)
            || array_key_exists('assignee_user_id', $changes);
        $assigneeUserId = null;
        if ($assigneeProvided) {
            $assigneeRaw = array_key_exists('assignee_user_public_id', $changes)
                ? $changes['assignee_user_public_id']
                : $changes['assignee_user_id'];
            if (is_array($assigneeRaw) || is_object($assigneeRaw)) {
                return 'ASSIGNEE_NOT_FOUND';
            }
            $assigneeRaw = is_string($assigneeRaw) ? trim($assigneeRaw) : $assigneeRaw;
            if ($assigneeRaw === null || $assigneeRaw === '') {
                $assigneeUserId = null;
            } elseif (is_int($assigneeRaw) || (is_string($assigneeRaw) && ctype_digit($assigneeRaw))) {
                $candidateId = (int)$assigneeRaw;
                if ($candidateId < 0) {
                    return 'ASSIGNEE_NOT_FOUND';
                }
                if ($candidateId === 0) {
                    $assigneeUserId = null;
                } else {
                    $orgId = (int)($actor['organization_id'] ?? 0);
                    $isRoot = !empty($actor['is_root']);
                    if (!$isRoot && $orgId <= 0) {
                        return 'ASSIGNEE_NOT_FOUND';
                    }
                    $assignee = $this->users->findByIdInOrganization($candidateId, $orgId > 0 ? $orgId : null);
                    if (!$assignee || (int)($assignee['is_active'] ?? 0) !== 1) {
                        return 'ASSIGNEE_NOT_FOUND';
                    }
                    $assigneeUserId = (int)$assignee['id'];
                }
            } elseif (is_float($assigneeRaw) || is_bool($assigneeRaw) || (is_string($assigneeRaw) && is_numeric($assigneeRaw))) {
                return 'ASSIGNEE_NOT_FOUND';
            } else {
                $assigneePublicId = trim((string)$assigneeRaw);
                if ($assigneePublicId !== '') {
                    $orgId = (int)($actor['organization_id'] ?? 0);
                    $isRoot = !empty($actor['is_root']);
                    if (!$isRoot && $orgId <= 0) {
                        return 'ASSIGNEE_NOT_FOUND';
                    }
                    $assignee = $this->users->findByPublicIdInOrganization($assigneePublicId, $orgId > 0 ? $orgId : null);
                    if (!$assignee || (int)($assignee['is_active'] ?? 0) !== 1) {
                        return 'ASSIGNEE_NOT_FOUND';
                    }
                    $assigneeUserId = (int)$assignee['id'];
                }
            }
        }

        $addTagIds = $this->resolveTagIds((array)($changes['add_tag_public_ids'] ?? []));
        $removeTagIds = $this->resolveTagIds((array)($changes['remove_tag_public_ids'] ?? []));

        $updated = [];
        $skipped = [];

        foreach ($taskPublicIds as $index => $taskPublicId) {
            $task = $this->tasks->get($taskPublicId, $actor);
            if (!$task) {
                $skipped[] = [
                    'task_public_id' => $taskPublicId,
                    'reason' => 'TASK_NOT_FOUND_OR_FORBIDDEN',
                ];
                continue;
            }

            $updateInput = [];
            if (isset($payload['row_versions'])) {
                $updateInput['row_version'] = $payload['row_versions'][$index];
            }
            if (array_key_exists('status', $changes)) {
                $updateInput['status'] = (string)$changes['status'];
            }
            if (array_key_exists('priority', $changes)) {
                $updateInput['priority'] = (string)$changes['priority'];
            }
            if (array_key_exists('archived', $changes)) {
                $updateInput['archived'] = (bool)$changes['archived'];
            }
            if ($assigneeProvided) {
                $updateInput['assignee_user_id'] = $assigneeUserId;
            }

            if ($assigneeUserId !== null && $assigneeUserId > 0) {
            $assignee = $this->users->findById($assigneeUserId);
            $orgId = (int)($actor['organization_id'] ?? 0);
            if (!$assignee || (int)($assignee['is_active'] ?? 0) !== 1) {
                return 'ASSIGNEE_NOT_FOUND';
            }
            if ($orgId > 0 && (int)($this->users->findOrganizationIdForUser($assigneeUserId) ?? 0) !== $orgId) {
                return 'ASSIGNEE_NOT_FOUND';
            }
        }

        $hasTagChanges = $addTagIds !== [] || $removeTagIds !== [];
            $leaseContext = $payload['agent_lease_context'] ?? null;
            if ($leaseContext !== null) {
                $updateInput['agent_lease_context'] = $leaseContext;
            }

            if ($updateInput !== [] || $hasTagChanges) {
                if ($hasTagChanges) {
                    // TaskService owns the transaction and keeps its task lease
                    // row lock until both task fields and entity_tags are written.
                    $result = $this->tasks->updateWithMutation(
                        $taskPublicId,
                        $updateInput,
                        (int)($actor['id'] ?? 0),
                        $actor,
                        function (array $_task) use ($taskPublicId, $addTagIds, $removeTagIds): bool {
                            foreach ($addTagIds as $tagId) {
                                $this->tags->assignToEntity('task', $taskPublicId, $tagId);
                            }
                            foreach ($removeTagIds as $tagId) {
                                $this->tags->detachFromEntity('task', $taskPublicId, $tagId);
                            }
                            return true;
                        }
                    );
                } else {
                    $result = $this->tasks->update($taskPublicId, $updateInput, (int)($actor['id'] ?? 0), $actor);
                }

                if (is_string($result)) {
                    $skipped[] = [
                        'task_public_id' => $taskPublicId,
                        'reason' => $result,
                    ];
                    continue;
                }
                if (!is_array($result)) {
                    $skipped[] = [
                        'task_public_id' => $taskPublicId,
                        'reason' => 'TASK_UPDATE_FAILED',
                    ];
                    continue;
                }
            }

            $updated[] = [
                'task_public_id' => $taskPublicId,
                'status' => 'updated',
            ];
        }

        return [
            'updated' => $updated,
            'skipped' => $skipped,
            'summary' => [
                'requested' => count($taskPublicIds),
                'updated' => count($updated),
                'skipped' => count($skipped),
            ],
        ];
    }

    /** @return int[] */
    private function resolveTagIds(array $publicIds): array
    {
        $ids = [];
        foreach ($publicIds as $publicIdRaw) {
            $publicId = trim((string)$publicIdRaw);
            if ($publicId === '') {
                continue;
            }

            $tag = $this->tags->findByPublicId($publicId);
            if ($tag) {
                $ids[] = (int)$tag['id'];
            }
        }

        return array_values(array_unique($ids));
    }
}
