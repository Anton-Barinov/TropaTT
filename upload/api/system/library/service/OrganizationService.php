<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Common\UserRepository;
use Api\Model\Organization\OrganizationRepository;
use Api\System\Library\Language\LanguageManager;
use Api\System\Library\Language\TranslatableTrait;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Support\Ulid;

final class OrganizationService
{
    use TranslatableTrait;

    private string $lastMemberError = 'ORGANIZATION_MEMBER_MUTATION_FAILED';

    public function __construct(
        private readonly OrganizationRepository $organizations,
        private readonly UserRepository $users,
        private readonly JsonLogger $logger,
        ?LanguageManager $lang = null
    )
    {
        $this->lang = $lang ?? new LanguageManager(__DIR__ . '/../../language');
    }

    public function list(array $filters, array $actor): array
    {
        $actorId = (int)($actor['id'] ?? 0);
        $isRoot = (bool)($actor['is_root'] ?? false);
        $this->ensureRootDefaultWorkspace($actorId, $isRoot);

        [$items, $total, $page, $limit] = $this->organizations->list($filters, $actorId, $isRoot);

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

    /**
     * Workspaces available for the global switcher. Unlike the management
     * list, this endpoint is available to every authenticated member and
     * intentionally returns only public display fields.
     *
     * @return array{items:array<int,array<string,mixed>>,is_root:bool}
     */
    public function availableForActor(array $actor): array
    {
        $isRoot = (bool)($actor['is_root'] ?? false);
        $items = $isRoot
            ? $this->organizations->listAll()
            : $this->organizations->listForUser((int)($actor['id'] ?? 0));

        $items = array_map(static function (array $item): array {
            return [
                'public_id' => (string)($item['public_id'] ?? ''),
                'title' => (string)($item['title'] ?? ''),
                'slug' => (string)($item['slug'] ?? ''),
            ];
        }, $items);

        return ['items' => $items, 'is_root' => $isRoot];
    }

    public function get(string $publicId, array $actor): ?array
    {
        $organization = $this->organizations->findByPublicId($publicId);
        if (!$organization || !$this->canAccess($publicId, $actor)) {
            return null;
        }

        return $organization;
    }

    public function create(array $input, array $actor): array
    {
        $publicId = Ulid::generate('org');
        $now = gmdate('Y-m-d H:i:s');
        $title = trim((string)$input['title']);
        $slug = $this->resolveUniqueSlug($input['slug'] ?? $title, null);

        $this->organizations->create([
            'public_id' => $publicId,
            'title' => $title,
            'slug' => $slug,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->organizations->addOrUpdateMember(
            $publicId,
            (string)$actor['public_id'],
            'owner',
            Ulid::generate('orm'),
            $now
        );

        $this->logger->audit([
            'action' => 'organization_created',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'organization',
            'entity_public_id' => $publicId,
        ]);

        return $this->organizations->findByPublicId($publicId) ?: ['public_id' => $publicId];
    }

    /** @return array<string,mixed>|string|null */
    public function update(string $publicId, array $input, array $actor): array|string|null
    {
        $organization = $this->organizations->findByPublicId($publicId);
        if (!$organization || !$this->canManage($publicId, $actor)) {
            return null;
        }

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input) && (int)$input['row_version'] > 0) {
            $expectedRowVersion = (int)$input['row_version'];
            if ($expectedRowVersion !== (int)($organization['row_version'] ?? 0)) {
                return 'ROW_VERSION_CONFLICT';
            }
        }

        $set = [];
        if (array_key_exists('title', $input)) {
            $set['title'] = trim((string)$input['title']);
        }
        if (array_key_exists('slug', $input)) {
            $set['slug'] = $this->resolveUniqueSlug((string)$input['slug'], $publicId);
        }

        if ($set === []) {
            return $organization;
        }

        $set['updated_at'] = gmdate('Y-m-d H:i:s');
        $updated = $this->organizations->updateByPublicId($publicId, $set, $expectedRowVersion);
        if (!$updated && $expectedRowVersion !== null) {
            return 'ROW_VERSION_CONFLICT';
        }

        $this->logger->audit([
            'action' => 'organization_updated',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'organization',
            'entity_public_id' => $publicId,
            'payload' => $set,
        ]);

        return $this->organizations->findByPublicId($publicId);
    }

    public function delete(string $publicId, array $actor): bool
    {
        if (!$this->canManage($publicId, $actor)) {
            return false;
        }

        $deleted = $this->organizations->deleteByPublicId($publicId);
        if ($deleted) {
            $this->logger->audit([
                'action' => 'organization_deleted',
                'actor_public_id' => $actor['public_id'] ?? null,
                'entity_type' => 'organization',
                'entity_public_id' => $publicId,
            ]);
        }

        return $deleted;
    }

    public function listMembers(string $publicId, array $actor, array $filters = []): ?array
    {
        if (!$this->canAccess($publicId, $actor)) {
            return null;
        }

        return $this->organizations->listMembers($publicId, $filters);
    }

    public function memberError(): string
    {
        return $this->lastMemberError;
    }

    public function addMember(string $publicId, string $userPublicId, string $roleCode, array $actor): bool
    {
        $this->lastMemberError = 'ORGANIZATION_MEMBER_UPSERT_FAILED';
        if (!$this->canManage($publicId, $actor)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_FORBIDDEN';
            return false;
        }

        if (!in_array($roleCode, ['owner', 'admin', 'member'], true)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_INVALID_ROLE';
            return false;
        }

        $user = $this->users->findByPublicId($userPublicId);
        if (!$user) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_NOT_FOUND';
            return false;
        }
        if (!(bool)($user['is_active'] ?? false)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_DISABLED';
            return false;
        }

        $beforeRole = $this->organizations->memberRole($publicId, (int)$user['id']);
        $added = $this->organizations->addOrUpdateMember(
            $publicId,
            $userPublicId,
            $roleCode,
            Ulid::generate('orm'),
            gmdate('Y-m-d H:i:s')
        );

        if ($added) {
            $this->logger->audit([
                'action' => 'organization_member_upserted',
                'actor_public_id' => $actor['public_id'] ?? null,
                'entity_type' => 'organization',
                'entity_public_id' => $publicId,
                'target_user_public_id' => $userPublicId,
                'before' => ['role_code' => $beforeRole],
                'after' => ['role_code' => $roleCode],
                'request_id' => $actor['request_id'] ?? null,
            ]);
        }

        return $added;
    }

    public function updateMemberRole(string $publicId, string $userPublicId, string $roleCode, array $actor): bool
    {
        $this->lastMemberError = 'ORGANIZATION_MEMBER_ROLE_UPDATE_FAILED';
        if (!$this->canManage($publicId, $actor)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_FORBIDDEN';
            return false;
        }
        if (!in_array($roleCode, ['owner', 'admin', 'member'], true)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_INVALID_ROLE';
            return false;
        }
        $target = $this->users->findByPublicId($userPublicId);
        if (!$target) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_NOT_FOUND';
            return false;
        }
        if (!(bool)($target['is_active'] ?? false)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_DISABLED';
            return false;
        }
        // MySQL reports zero affected rows when the requested role already
        // matches the stored value. Treat this idempotent update as success;
        // otherwise callers receive a misleading LAST_OWNER error.
        if ($this->organizations->memberRole($publicId, (int)$target['id']) === $roleCode) {
            return true;
        }
        $changed = $this->organizations->updateMemberRole($publicId, $userPublicId, $roleCode, gmdate('Y-m-d H:i:s'));
        if (!$changed) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_LAST_OWNER';
            return false;
        }
        $this->logger->audit([
            'action' => 'organization_member_role_changed',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'organization_membership',
            'entity_public_id' => $publicId,
            'target_user_public_id' => $userPublicId,
            'after' => ['role_code' => $roleCode],
            'request_id' => $actor['request_id'] ?? null,
        ]);
        return true;
    }

    public function removeMember(string $publicId, string $userPublicId, array $actor): bool
    {
        $this->lastMemberError = 'ORGANIZATION_MEMBER_REMOVE_FAILED';
        if (!$this->canManage($publicId, $actor)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_FORBIDDEN';
            return false;
        }

        if ((string)($actor['public_id'] ?? '') === $userPublicId) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_SELF_REMOVE';
            return false;
        }

        $target = $this->users->findByPublicId($userPublicId);
        if (!$target) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_NOT_FOUND';
            return false;
        }
        if (!(bool)($target['is_active'] ?? false)) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_DISABLED';
            return false;
        }

        $targetId = (int)$target['id'];
        $targetRole = $this->organizations->memberRole($publicId, $targetId);
        if ($targetRole === 'owner' && $this->organizations->countOwners($publicId) <= 1) {
            $this->lastMemberError = 'ORGANIZATION_MEMBER_LAST_OWNER';
            return false;
        }

        $removed = $this->organizations->removeMember($publicId, $userPublicId);
        if ($removed) {
            $this->logger->audit([
                'action' => 'organization_member_removed',
                'actor_public_id' => $actor['public_id'] ?? null,
                'entity_type' => 'organization',
                'entity_public_id' => $publicId,
                'target_user_public_id' => $userPublicId,
                'before' => ['role_code' => $targetRole],
                'after' => null,
                'request_id' => $actor['request_id'] ?? null,
            ]);
        }

        return $removed;
    }

    private function canAccess(string $organizationPublicId, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        return $this->organizations->isMember($organizationPublicId, (int)($actor['id'] ?? 0));
    }

    private function canManage(string $organizationPublicId, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $role = $this->organizations->memberRole($organizationPublicId, (int)($actor['id'] ?? 0));
        return in_array($role, ['owner', 'admin'], true);
    }

    private function resolveUniqueSlug(string $raw, ?string $excludePublicId): string
    {
        $base = $this->slugify($raw);
        if ($base === '') {
            $base = 'workspace';
        }

        $candidate = $base;
        for ($i = 0; $i < 50; $i++) {
            $existing = $this->organizations->findBySlug($candidate);
            if (!$existing) {
                return $candidate;
            }

            if ($excludePublicId !== null && (string)$existing['public_id'] === $excludePublicId) {
                return $candidate;
            }

            $candidate = $base . '-' . ($i + 2);
        }

        return $base . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }

    private function slugify(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/u', '-', $value) ?? '';
        return trim($value, '-');
    }

    private function ensureRootDefaultWorkspace(int $actorId, bool $isRoot): void
    {
        if (!$isRoot || $actorId <= 0) {
            return;
        }

        [$items, $total] = $this->organizations->list(['page' => 1, 'limit' => 1], $actorId, true);
        if ($total > 0 || $items !== []) {
            return;
        }

        $root = $this->users->findById($actorId);
        if (!$root) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');
        $publicId = Ulid::generate('org');
        $this->organizations->create([
            'public_id' => $publicId,
            'title' => $this->t('organization/messages.default_workspace_title'),
            'slug' => 'main-workspace',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->organizations->addOrUpdateMember(
            $publicId,
            (string)$root['public_id'],
            'owner',
            Ulid::generate('orm'),
            $now
        );
    }
}
