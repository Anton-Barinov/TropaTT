<?php
declare(strict_types=1);

namespace Api\Model\Organization;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;
use Api\System\Library\Organization\OrganizationMembershipReader;

final class OrganizationRepository implements OrganizationMembershipReader
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(array $filters, int $actorUserId, bool $actorIsRoot): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildListQuery($filters, $actorUserId, $actorIsRoot)->count();
        $items = $this->buildListQuery($filters, $actorUserId, $actorIsRoot)
            ->select([
                'o.public_id',
                'o.title',
                'o.slug',
                'o.created_at',
                'o.updated_at',
                'o.row_version',
                '(SELECT COUNT(*) FROM organization_memberships om JOIN users u ON u.id = om.user_id WHERE om.organization_id = o.id) AS members_count',
            ])
            ->orderBy('o.created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [$items, $total, $page, $limit];
    }

    private function buildListQuery(array $filters, int $actorUserId, bool $actorIsRoot): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('organizations o');

        if (!empty($filters['search'])) {
            $search = '%' . LikeEscaper::escape((string)$filters['search']) . '%';
            $query->whereRaw('(o.title LIKE ? OR o.slug LIKE ?)', [$search, $search]);
        }

        if (!$actorIsRoot) {
            $query->whereRaw(
                'EXISTS (SELECT 1 FROM organization_memberships omf WHERE omf.organization_id = o.id AND omf.user_id = ?)',
                [$actorUserId]
            );
        }

        return $query;
    }

    /** @return array<int,array<string,mixed>> */
    public function listForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        return (new QueryBuilder($this->pdo))
            ->from('organization_memberships om')
            ->join('organizations o', 'o.id', '=', 'om.organization_id')
            ->select([
                // Keep the internal id in the context reader so an explicitly
                // selected workspace is converted to organization_id before
                // domain services run their tenant-scoped queries.
                'o.id',
                'o.public_id',
                'o.title',
                'o.slug',
                'om.role_code',
                'om.created_at AS membership_created_at',
            ])
            ->where('om.user_id', '=', $userId)
            ->orderBy('o.title', 'ASC')
            ->get();
    }

    /** @return array<int,array<string,mixed>> */
    public function listAll(): array
    {
        return (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->select(['id', 'public_id', 'title', 'slug', 'row_version', 'created_at', 'updated_at'])
            ->orderBy('title', 'ASC')
            ->get();
    }

    public function findById(int $id): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->select(['id', 'public_id', 'title', 'slug', 'row_version', 'created_at', 'updated_at'])
            ->where('id', '=', $id)
            ->first();
    }

    public function findByPublicId(string $publicId): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->select(['id', 'public_id', 'title', 'slug', 'row_version', 'created_at', 'updated_at'])
            ->where('public_id', '=', $publicId)
            ->first();
    }

    public function findBySlug(string $slug): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->select(['id', 'public_id', 'title', 'slug', 'row_version', 'created_at', 'updated_at'])
            ->where('slug', '=', $slug)
            ->first();
    }

    public function create(array $payload): void
    {
        if (!array_key_exists('row_version', $payload)) {
            $payload['row_version'] = 1;
        }
        (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->insert($payload);
    }

    public function updateByPublicId(string $publicId, array $set, ?int $expectedRowVersion = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');
        $query = (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->where('public_id', '=', $publicId);
        if ($expectedRowVersion !== null) {
            $query->where('row_version', '=', $expectedRowVersion);
        }
        return $query->update($set) > 0;
    }

    public function deleteByPublicId(string $publicId): bool
    {
        $org = $this->findByPublicId($publicId);
        if (!$org) {
            return false;
        }

        $orgId = (int)$org['id'];
        (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->where('organization_id', '=', $orgId)
            ->delete();

        return (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->where('id', '=', $orgId)
            ->delete() > 0;
    }

    public function listMembers(string $organizationPublicId, array $filters = []): array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('organization_memberships om')
            ->join('organizations o', 'o.id', '=', 'om.organization_id')
            ->join('users u', 'u.id', '=', 'om.user_id')
            ->select([
                'om.public_id',
                'om.role_code',
                'om.created_at',
                'u.public_id AS user_public_id',
                'u.login',
                'u.email',
                'u.full_name',
                'u.is_active',
            ])
            ->where('o.public_id', '=', $organizationPublicId);
        if (!empty($filters['search'])) {
            $term = '%' . LikeEscaper::escape((string)$filters['search']) . '%';
            $query->whereRaw('(u.login LIKE ? OR u.email LIKE ? OR u.full_name LIKE ?)', [$term, $term, $term]);
        }
        return $query->orderBy('om.created_at', 'ASC')
            ->limit(min(500, max(1, (int)($filters['limit'] ?? 500))))
            ->offset(max(0, ((int)($filters['page'] ?? 1) - 1) * min(500, max(1, (int)($filters['limit'] ?? 500)))))
            ->get();
    }

    public function addOrUpdateMember(string $organizationPublicId, string $userPublicId, string $roleCode, string $membershipPublicId, string $createdAt): bool
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        $userId = $this->resolveUserId($userPublicId);
        if ($organizationId <= 0 || $userId <= 0) {
            return false;
        }

        return $this->transactional(function () use ($organizationId, $userId, $roleCode, $membershipPublicId, $createdAt): bool {
            $existing = $this->membershipByOrgAndUser($organizationId, $userId);
            if ($existing) {
                return (new QueryBuilder($this->pdo))
                    ->from('organization_memberships')
                    ->where('id', '=', (int)$existing['id'])
                    ->update(['role_code' => $roleCode]) > 0;
            }

            (new QueryBuilder($this->pdo))->from('organization_memberships')->insert([
                'public_id' => $membershipPublicId,
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'role_code' => $roleCode,
                'created_at' => $createdAt,
            ]);
            return true;
        });
    }

    public function updateMemberRole(string $organizationPublicId, string $userPublicId, string $roleCode, string $updatedAt): bool
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        $userId = $this->resolveUserId($userPublicId);
        if ($organizationId <= 0 || $userId <= 0) return false;
        return $this->transactional(function () use ($organizationId, $userId, $roleCode, $updatedAt): bool {
            $existing = $this->membershipByOrgAndUser($organizationId, $userId);
            if (!$existing) return false;
            if ((string)$existing['role_code'] === 'owner' && $roleCode !== 'owner' && $this->countOwnersById($organizationId) <= 1) return false;
            return (new QueryBuilder($this->pdo))->from('organization_memberships')
                ->where('id', '=', (int)$existing['id'])
                ->update(['role_code' => $roleCode]) > 0;
        });
    }

    public function removeMember(string $organizationPublicId, string $userPublicId): bool
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        $userId = $this->resolveUserId($userPublicId);
        if ($organizationId <= 0 || $userId <= 0) {
            return false;
        }

        return $this->transactional(function () use ($organizationId, $userId): bool {
            $membership = $this->membershipByOrgAndUser($organizationId, $userId);
            if (!$membership) return false;
            if ((string)$membership['role_code'] === 'owner' && $this->countOwnersById($organizationId) <= 1) return false;
            return (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->where('organization_id', '=', $organizationId)
            ->where('user_id', '=', $userId)
            ->delete() > 0;
        });
    }

    public function isMember(string $organizationPublicId, int $userId): bool
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        if ($organizationId <= 0 || $userId <= 0) {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->select(['id'])
            ->where('organization_id', '=', $organizationId)
            ->where('user_id', '=', $userId)
            ->first() !== null;
    }

    public function memberRole(string $organizationPublicId, int $userId): ?string
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        if ($organizationId <= 0 || $userId <= 0) {
            return null;
        }

        $row = (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->select(['role_code'])
            ->where('organization_id', '=', $organizationId)
            ->where('user_id', '=', $userId)
            ->first();

        return isset($row['role_code']) ? (string)$row['role_code'] : null;
    }

    public function countOwners(string $organizationPublicId): int
    {
        $organizationId = $this->resolveOrganizationId($organizationPublicId);
        if ($organizationId <= 0) {
            return 0;
        }

        return (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->where('organization_id', '=', $organizationId)
            ->where('role_code', '=', 'owner')
            ->count();
    }

    private function resolveOrganizationId(string $organizationPublicId): int
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('organizations')
            ->select(['id'])
            ->where('public_id', '=', $organizationPublicId)
            ->first();

        return isset($row['id']) ? (int)$row['id'] : 0;
    }

    private function resolveUserId(string $userPublicId): int
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['id'])
            ->where('public_id', '=', $userPublicId)
            ->whereNull('deleted_at')
            ->first();

        return isset($row['id']) ? (int)$row['id'] : 0;
    }

    private function membershipByOrgAndUser(int $organizationId, int $userId): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->select(['id', 'public_id', 'role_code'])
            ->where('organization_id', '=', $organizationId)
            ->where('user_id', '=', $userId)
            ->first();
    }

    private function countOwnersById(int $organizationId): int
    {
        return (new QueryBuilder($this->pdo))->from('organization_memberships')
            ->where('organization_id', '=', $organizationId)->where('role_code', '=', 'owner')->count();
    }

    private function transactional(callable $operation): bool
    {
        $nested = $this->pdo->inTransaction();
        if (!$nested) $this->pdo->beginTransaction();
        try {
            $result = (bool)$operation();
            if (!$nested) $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if (!$nested && $this->pdo->inTransaction()) $this->pdo->rollBack();
            return false;
        }
    }
}
