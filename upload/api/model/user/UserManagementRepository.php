<?php
declare(strict_types=1);

namespace Api\Model\User;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;

final class UserManagementRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $items = $this->buildListQuery($filters)
            ->select(['users.id', 'users.public_id', 'users.login', 'users.email', 'users.full_name', 'users.locale', 'users.is_active', 'users.is_root', 'users.cost_rate', 'users.bill_rate', 'users.payout_rate', 'users.created_by_user_id', 'users.created_at', 'users.updated_at', 'users.row_version'])
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        $total = $this->buildListQuery($filters)->count();

        return [$items, $total, $page, $limit];
    }

    public function findByPublicId(string $publicId): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['id', 'public_id', 'login', 'email', 'full_name', 'locale', 'is_active', 'is_root', 'is_external', 'external_role', 'cost_rate', 'bill_rate', 'payout_rate', 'created_by_user_id', 'created_at', 'updated_at', 'row_version'])
            ->where('public_id', '=', $publicId)
            ->whereNull('deleted_at')
            ->first();
    }

    public function findById(int $id): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['id', 'public_id', 'login', 'email', 'full_name', 'locale', 'is_active', 'is_root', 'is_external', 'external_role', 'cost_rate', 'bill_rate', 'payout_rate', 'created_by_user_id', 'created_at', 'updated_at', 'row_version'])
            ->where('id', '=', $id)
            ->first();
    }

    /**
     * Read only the password hash for a self-service password verification.
     * Keep it out of findById(), whose result is used for profile/API payloads.
     */
    public function findPasswordHashById(int $id): ?string
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['password_hash'])
            ->where('id', '=', $id)
            ->first();

        $hash = $row['password_hash'] ?? null;
        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * Avatar columns for one user.
     *
     * Queried separately from findById()/findByPublicId() on purpose: their
     * explicit column list must stay valid on an installation that has not run
     * the avatar migration yet, so schema drift cannot break login/profile.
     * Returns [] when the columns are absent.
     *
     * @return array{avatar_path?:?string,avatar_mime?:?string,avatar_updated_at?:?string}
     */
    public function avatarInfoById(int $id): array
    {
        return $this->avatarInfo('id', $id);
    }

    /** @return array{avatar_path?:?string,avatar_mime?:?string,avatar_updated_at?:?string} */
    public function avatarInfoByPublicId(string $publicId): array
    {
        return $this->avatarInfo('public_id', $publicId);
    }

    /** @return array<string,mixed> */
    private function avatarInfo(string $column, int|string $value): array
    {
        if (!in_array($column, ['id', 'public_id'], true)) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare("SELECT avatar_path, avatar_mime, avatar_updated_at FROM users WHERE {$column} = :value LIMIT 1");
            $stmt->execute(['value' => $value]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function create(array $payload): int
    {
        if (!array_key_exists('row_version', $payload)) {
            $payload['row_version'] = 1;
        }
        return (new QueryBuilder($this->pdo))
            ->from('users')
            ->insertGetId($payload);
    }

    public function updateByPublicId(string $publicId, array $set, ?int $expectedRowVersion = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');
        $query = (new QueryBuilder($this->pdo))
            ->from('users')
            ->where('public_id', '=', $publicId);
        if ($expectedRowVersion !== null) {
            $query->where('row_version', '=', $expectedRowVersion);
        }
        return $query->update($set) > 0;
    }

    public function softDelete(string $publicId, string $deletedAt): bool
    {
        return (new QueryBuilder($this->pdo))
            ->from('users')
            ->where('public_id', '=', $publicId)
            ->whereNull('deleted_at')
            ->update([
                'is_active' => 0,
                'deleted_at' => $deletedAt,
                'updated_at' => $deletedAt,
                'row_version' => new Expression('row_version + 1'),
            ]) > 0;
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function roleCodesByUserId(int $userId): array
    {
        $rows = (new QueryBuilder($this->pdo))
            ->from('user_roles ur')
            ->join('roles r', 'r.id', '=', 'ur.role_id')
            ->select(['r.code'])
            ->where('ur.user_id', '=', $userId)
            ->get();

        return array_map(static fn(array $row): string => (string)$row['code'], $rows);
    }

    /**
     * Batch-fetch role public IDs for multiple user IDs.
     * Returns map[userId => string[]].
     */
    public function rolePublicIdsByUserIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $rows = (new QueryBuilder($this->pdo))
            ->from('user_roles ur')
            ->join('roles r', 'r.id', '=', 'ur.role_id')
            ->select(['ur.user_id', 'r.public_id'])
            ->whereIn('ur.user_id', $userIds)
            ->get();
        $map = array_fill_keys($userIds, []);
        foreach ($rows as $row) {
            $uid = (int)$row['user_id'];
            $map[$uid][] = (string)$row['public_id'];
        }
        return $map;
    }

    public function replaceRoles(int $userId, array $rolePublicIds): void
    {
        $this->pdo->beginTransaction();
        try {
            (new QueryBuilder($this->pdo))
                ->from('user_roles')
                ->where('user_id', '=', $userId)
                ->delete();

            if ($rolePublicIds !== []) {
                foreach ($rolePublicIds as $publicId) {
                    $roleId = (new QueryBuilder($this->pdo))
                        ->from('roles')
                        ->where('public_id', '=', $publicId)
                        ->value('id');
                    if ($roleId === false) {
                        continue;
                    }

                    (new QueryBuilder($this->pdo))
                        ->from('user_roles')
                        ->insert([
                        'user_id' => $userId,
                        'role_id' => (int)$roleId,
                        'created_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return int[] */
    public function descendantIds(int $ancestorId): array
    {
        if ($ancestorId <= 0) {
            return [];
        }

        $rows = (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['id', 'created_by_user_id'])
            ->whereNull('deleted_at')
            ->get();
        $children = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            $parentId = $row['created_by_user_id'] !== null ? (int)$row['created_by_user_id'] : 0;
            if ($id <= 0 || $parentId <= 0) {
                continue;
            }
            $children[$parentId][] = $id;
        }

        $result = [];
        $stack = [$ancestorId];
        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current === null || isset($result[$current])) {
                continue;
            }

            $result[$current] = true;
            foreach ($children[$current] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }

        return array_map('intval', array_keys($result));
    }

    /**
     * Whether the user belongs to the organization (organization_memberships).
     * Used by HierarchyPolicy to keep user management inside the actor's
     * active workspace (TROPATTCRM-608).
     */
    public function isOrganizationMember(int $userId, int $organizationId): bool
    {
        if ($userId <= 0 || $organizationId <= 0) {
            return false;
        }
        $row = (new QueryBuilder($this->pdo))
            ->from('organization_memberships')
            ->select(['user_id'])
            ->where('user_id', '=', $userId)
            ->where('organization_id', '=', $organizationId)
            ->first();

        return $row !== null && $row !== false && $row !== [];
    }

    /** @return int[] */
    public function organizationMemberIds(int $organizationId): array
    {
        if ($organizationId <= 0) {
            return [];
        }
        $rows = (new QueryBuilder($this->pdo))
            ->from('users u')
            ->join('organization_memberships om', 'om.user_id', '=', 'u.id')
            ->select(['u.id'])
            ->where('om.organization_id', '=', $organizationId)
            ->whereNull('u.deleted_at')
            ->get();
        return array_values(array_unique(array_map(static fn(array $row): int => (int)$row['id'], $rows)));
    }

    private function buildListQuery(array $filters): QueryBuilder
    {
        $qb = (new QueryBuilder($this->pdo))
            ->from('users')
            ->whereNull('deleted_at');

        $organizationId = (int)($filters['organization_id'] ?? 0);
        if ($organizationId > 0) {
            $qb->join('organization_memberships om', 'om.user_id', '=', 'users.id')
                ->where('om.organization_id', '=', $organizationId);
        }

        if (!empty($filters['search'])) {
            $term = '%' . $this->escapeLikeValue((string)$filters['search']) . '%';
            $qb->whereRaw('(login LIKE ? OR email LIKE ? OR full_name LIKE ?)', [$term, $term, $term]);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== '') {
            $qb->where('is_active', '=', (int)((string)$filters['is_active'] === '1'));
        }

        // C-1 fix: apply hierarchy filter — non-root callers pass created_by_user_id
        // to limit results to users in their subtree (see UserController::list).
        if (!empty($filters['created_by_user_id'])) {
            $qb->where('created_by_user_id', '=', (int)$filters['created_by_user_id']);
        }

        return $qb;
    }

    private function escapeLikeValue(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
