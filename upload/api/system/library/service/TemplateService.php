<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Template\TemplateRepository;
use Api\Model\User\UserManagementRepository;
use Api\System\Library\Policy\HierarchyPolicy;
use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Support\Ulid;

if (!class_exists(ActorPermission::class)) {
    require_once __DIR__ . '/../security/ActorPermission.php';
}

final class TemplateService
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly UserManagementRepository $users,
        private readonly HierarchyPolicy $hierarchy,
        private readonly ?\PDO $pdo = null
    ) {
    }

    public function list(string $kind, array $filters, array $actor): array
    {
        // Workspace boundary (TROPATTCRM-603): every actor, root included, is
        // confined to their own organization before any other filter applies.
        $organizationId = $this->organizationId($actor);
        if ($organizationId !== null) {
            $filters['organization_id'] = $organizationId;
        } elseif (!ActorPermission::isPrivileged($actor)) {
            return [
                'items' => [],
                'meta' => [
                    'pagination' => [
                        'page' => 1,
                        'limit' => 20,
                        'total' => 0,
                        'pages' => 0,
                    ],
                ],
            ];
        }

        $scope = $this->accessScope($actor);
        if ($scope['limit_to_creator_ids'] !== null) {
            $filters['created_by_user_ids'] = $scope['limit_to_creator_ids'];
        }

        [$items, $total, $page, $limit] = $this->templates->list($kind, $filters);
        $items = array_map([$this, 'decodeItem'], $items);

        return [
            'items' => $items,
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int)ceil($total / max(1, $limit)),
                ],
            ],
        ];
    }

    public function create(string $kind, array $input, array $actor): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $publicId = Ulid::generate($kind === 'task' ? 'ttm' : 'ptm');
        $this->templates->create($kind, [
            'public_id' => $publicId,
            'title' => trim((string)$input['title']),
            'payload' => json_encode((array)($input['payload'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_active' => isset($input['is_active']) && (int)$input['is_active'] === 0 ? 0 : 1,
            'created_by_user_id' => (int)($actor['id'] ?? 0) ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->organizationId($actor));

        return $this->get($kind, $publicId, $actor) ?? ['public_id' => $publicId];
    }

    public function get(string $kind, string $publicId, array $actor): ?array
    {
        $item = $this->templates->findByPublicId($kind, $publicId, $this->organizationId($actor));
        if (!$item || !$this->canAccess($item, $actor)) {
            return null;
        }

        return $this->decodeItem($item);
    }

    public function update(string $kind, string $publicId, array $input, array $actor): ?array
    {
        $current = $this->templates->findByPublicId($kind, $publicId, $this->organizationId($actor));
        if (!$current || !$this->canAccess($current, $actor)) {
            return null;
        }

        $set = ['updated_at' => gmdate('Y-m-d H:i:s')];
        if (array_key_exists('title', $input)) {
            $set['title'] = trim((string)$input['title']);
        }
        if (array_key_exists('payload', $input)) {
            $set['payload'] = json_encode((array)$input['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (array_key_exists('is_active', $input)) {
            $set['is_active'] = ((int)$input['is_active'] === 0) ? 0 : 1;
        }

        $this->templates->updateByPublicId($kind, $publicId, $set, $this->organizationId($actor));
        return $this->get($kind, $publicId, $actor);
    }

    public function delete(string $kind, string $publicId, array $actor): bool
    {
        $current = $this->templates->findByPublicId($kind, $publicId, $this->organizationId($actor));
        if (!$current || !$this->canAccess($current, $actor)) {
            return false;
        }

        return $this->templates->deleteByPublicId($kind, $publicId, $this->organizationId($actor));
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function apply(string $kind, string $publicId, array $actor): ?array
    {
        $organizationId = $this->organizationId($actor);
        $template = $this->templates->findByPublicId($kind, $publicId, $organizationId);
        if (!$template || !$this->canAccess($template, $actor)) {
            return null;
        }

        $payload = $template;
        $payload = $this->decodeItem($payload);
        $templateData = $payload['payload'] ?? [];

        // Templates store the payload as task/project input fields (title,
        // description, status, priority, ...) — accept both the canonical
        // *_code names and the plain field names used by the template UI.
        $statusCode = (string)($templateData['status_code'] ?? $templateData['status'] ?? ($kind === 'task' ? 'new' : 'planned'));
        $priorityCode = (string)($templateData['priority_code'] ?? $templateData['priority'] ?? 'normal');
        $publicId = Ulid::generate($kind === 'task' ? 'tsk' : 'prj');
        $now = gmdate('Y-m-d H:i:s');
        $userId = (int)($actor['id'] ?? 0);

        $insert = [
            'public_id' => $publicId,
            'title' => $templateData['title'] ?? $template['title'] ?? 'From template',
            'description' => (string)($templateData['description'] ?? ''),
            'status_code' => $statusCode,
            'priority_code' => $priorityCode,
            'created_at' => $now,
            'updated_at' => $now,
            'row_version' => 1,
        ];
        if ($organizationId !== null) {
            // Applying a template must create the entity inside the actor's
            // workspace, otherwise the new task/project lands unscoped.
            $insert['organization_id'] = $organizationId;
        }

        if ($kind === 'task') {
            // tasks stores the author in creator_user_id (not created_by_user_id).
            $insert['creator_user_id'] = $userId;
            if (isset($templateData['assignee_user_id'])) {
                $insert['assignee_user_id'] = (int)$templateData['assignee_user_id'];
            }
            if (!empty($templateData['project_public_id'])) {
                $projectId = $this->templates->projectIdByPublicId(
                    (string)$templateData['project_public_id'],
                    $organizationId
                );
                if ($projectId !== null) {
                    $insert['project_id'] = $projectId;
                }
            } elseif (isset($templateData['project_id'])) {
                $insert['project_id'] = (int)$templateData['project_id'];
            }
        } else {
            // projects stores the author in created_by_user_id.
            $insert['created_by_user_id'] = $userId;
            if (!empty($templateData['manager_user_public_id'])) {
                $managerId = $this->templates->userIdByPublicId((string)$templateData['manager_user_public_id']);
                if ($managerId !== null) {
                    $insert['manager_user_id'] = $managerId;
                }
            } elseif (isset($templateData['manager_user_id'])) {
                $insert['manager_user_id'] = (int)$templateData['manager_user_id'];
            }
        }

        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->templates->insertEntity($kind, $insert);

            if ($this->pdo !== null && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                $snapshotOrgId = (int)($organizationId ?? 0);
                $roleSnapshot = [];
                if ($kind === 'project' && $snapshotOrgId > 0 && class_exists(\Api\System\Library\Module\ModuleRoleVersions::class)) {
                    \Api\System\Library\Module\ModuleRoleVersions::bumpProjectCreate($this->pdo, $snapshotOrgId, $publicId);
                    $roleSnapshot = \Api\System\Library\Module\ModuleRoleVersions::snapshotProject($this->pdo, $snapshotOrgId, $publicId);
                }
                $taskAssignmentVersion = 1;
                if ($kind === 'task' && $snapshotOrgId > 0
                    && class_exists(\Api\System\Library\Module\TaskAssignmentVersions::class)) {
                    $taskAssignmentVersion = \Api\System\Library\Module\TaskAssignmentVersions::initialize(
                        $this->pdo,
                        $snapshotOrgId,
                        $publicId,
                        1
                    );
                }
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    $kind === 'project' ? 'project' : 'task',
                    $publicId,
                    $snapshotOrgId,
                    'create',
                    'create:' . $publicId,
                    [
                        'new_assignee_id' => $kind === 'task' ? (int)($insert['assignee_user_id'] ?? 0) : null,
                        'assignment_version' => $taskAssignmentVersion,
                        'actor_id' => $userId,
                        'author_id' => $userId,
                        'changed_fields' => [],
                        'role_snapshot' => $roleSnapshot,
                        'origin' => 'template',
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

        return ['public_id' => $publicId, 'kind' => $kind];
    }

    private function decodeItem(array $item): array
    {
        $payload = [];
        if (isset($item['payload']) && is_string($item['payload']) && $item['payload'] !== '') {
            $decoded = json_decode($item['payload'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $item['payload'] = $payload;
        $item['is_active'] = (int)($item['is_active'] ?? 1) === 1;
        return $item;
    }

    /**
     * Object access follows list(): the workspace check keeps rows inside the
     * actor's organization, then an internal actor who already holds the
     * endpoint permission may read the record (visibility = permission).
     *
     * Client-portal accounts stay fail-closed — they never resolve an internal
     * CRM record, keeping the behaviour the route gate already enforces.
     */
    private function canAccess(array $item, array $actor): bool
    {
        if (!ActorPermission::sameOrganization($actor, $item)) {
            return false;
        }

        if (ActorPermission::isPrivileged($actor)) {
            return true;
        }

        if ((bool)($actor['is_external'] ?? false) || (int)($actor['id'] ?? 0) <= 0) {
            return false;
        }

        return true;
    }

    /**
     * The actor's active workspace, or null when the caller has no organization
     * context (pre-organization installations and internal calls). Callers that
     * must be fail-closed resolve the organization at the controller layer via
     * organizationScopedActor().
     */
    private function organizationId(array $actor): ?int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    /**
     * Visibility = permission: the permission that gates the template endpoint
     * already grants the view, and organizationId() confines rows to the
     * workspace (TROPATTCRM-603 — root included). The legacy creator-subtree
     * restriction is gone on purpose: it left non-root holders of the
     * permission with an empty list.
     *
     * Fail-closed leftovers: no usable id and client-portal accounts match
     * nothing (defence in depth behind the external_ok route gate).
     *
     * @return array{limit_to_creator_ids:int[]|null}
     */
    private function accessScope(array $actor): array
    {
        if ((int)($actor['is_root'] ?? 0) === 1) {
            return ['limit_to_creator_ids' => null];
        }

        if ((bool)($actor['is_external'] ?? false) || (int)($actor['id'] ?? 0) <= 0) {
            return ['limit_to_creator_ids' => [-1]];
        }

        return ['limit_to_creator_ids' => null];
    }
}
