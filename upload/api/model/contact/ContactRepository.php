<?php
declare(strict_types=1);

namespace Api\Model\Contact;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;

final class ContactRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(array $filters): array
    {
        // Fail-closed scope: keep the -1 sentinel from accessScope() so an actor
        // without a valid id (id <= 0) matches nothing instead of widening to
        // "no scope". Empty array = root (no restriction). See applyCreatorScope
        // in SearchRepository for the same convention.
        $creatorIds = is_array($filters['created_by_user_ids'] ?? null)
            ? array_values(array_unique(array_map('intval', $filters['created_by_user_ids'])))
            : [];

        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildListQuery($filters, $creatorIds)->count();
        $items = $this->buildListQuery($filters, $creatorIds)
            ->select([
                'ct.id',
                'ct.public_id',
                'ct.company_id',
                'ct.client_id',
                'ct.counterparty_id',
                'ct.user_id',
                'ct.full_name',
                'ct.email',
                'ct.phone',
                'ct.role',
                'ct.is_primary',
                'ct.created_by_user_id',
                'ct.created_at',
                'ct.updated_at',
                'ct.row_version',
                'co.public_id AS company_public_id',
                'co.title AS company_title',
                'cl.public_id AS client_public_id',
                'cl.title AS client_title',
                'cp.public_id AS counterparty_public_id',
                'cp.title AS counterparty_title',
                'cp.counterparty_type AS counterparty_type',
                'eu.public_id AS external_user_public_id',
                'eu.is_active AS external_user_is_active',
                'eu.external_invitation_expires_at AS external_invitation_expires_at',
                'eu.external_role AS external_user_role',
            ])
            ->orderBy('ct.created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [$items, $total, $page, $limit];
    }

    /** @param array<int,int> $creatorIds */
    private function buildListQuery(array $filters, array $creatorIds): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('contacts ct')
            ->leftJoin('companies co', 'co.id', '=', 'ct.company_id')
            ->leftJoin('clients cl', 'cl.id', '=', 'ct.client_id')
            ->leftJoin('counterparties cp', 'cp.id', '=', 'ct.counterparty_id')
            ->leftJoin('users eu', 'eu.id', '=', 'ct.user_id')
            ->whereNull('eu.deleted_at');

        if (!empty($filters['search'])) {
            $search = '%' . $this->escapeLikeValue((string)$filters['search']) . '%';
            $query->whereRaw('(ct.full_name LIKE ? OR ct.email LIKE ? OR ct.phone LIKE ?)', [$search, $search, $search]);
        }

        if (!empty($filters['company_public_id'])) {
            $query->where('co.public_id', '=', (string)$filters['company_public_id']);
        }

        if (!empty($filters['client_public_id'])) {
            $query->where('cl.public_id', '=', (string)$filters['client_public_id']);
        }

        if (!empty($filters['counterparty_public_id'])) {
            $query->where('cp.public_id', '=', (string)$filters['counterparty_public_id']);
        }
        if ((int)($filters['organization_id'] ?? 0) > 0) {
            $query->where('ct.organization_id', '=', (int)$filters['organization_id']);
        }

        if ($creatorIds !== []) {
            if (!empty($filters['include_unowned'])) {
                $placeholders = implode(',', array_fill(0, count($creatorIds), '?'));
                $query->whereRaw('(ct.created_by_user_id IS NULL OR ct.created_by_user_id IN (' . $placeholders . '))', $creatorIds);
            } else {
                $query->whereIn('ct.created_by_user_id', $creatorIds);
            }
        }

        return $query;
    }

    public function findByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('contacts ct')
            ->leftJoin('companies co', 'co.id', '=', 'ct.company_id')
            ->leftJoin('clients cl', 'cl.id', '=', 'ct.client_id')
            ->leftJoin('counterparties cp', 'cp.id', '=', 'ct.counterparty_id')
            ->select([
                'ct.*',
                'co.public_id AS company_public_id',
                'co.title AS company_title',
                'cl.public_id AS client_public_id',
                'cl.title AS client_title',
                'cp.public_id AS counterparty_public_id',
                'cp.title AS counterparty_title',
                'cp.counterparty_type AS counterparty_type',
            ])
            ->where('ct.public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('ct.organization_id', '=', $organizationId);
        }

        return $query->first();
    }

    public function companyIdByPublicId(string $publicId): ?int
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('companies')
            ->select(['id'])
            ->where('public_id', '=', $publicId)
            ->first();
        $id = $row['id'] ?? false;

        return $id !== false ? (int)$id : null;
    }

    public function clientIdByPublicId(string $publicId): ?int
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('clients')
            ->select(['id'])
            ->where('public_id', '=', $publicId)
            ->first();
        $id = $row['id'] ?? false;

        return $id !== false ? (int)$id : null;
    }

    public function create(array $payload, ?int $organizationId = null): void
    {
        if ($organizationId !== null && $organizationId > 0) {
            $payload['organization_id'] = $organizationId;
        }
        if (!array_key_exists('row_version', $payload)) {
            $payload['row_version'] = 1;
        }
        (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->insert($payload);
    }

    public function updateByPublicId(string $publicId, array $set, ?int $organizationId = null, ?int $expectedRowVersion = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');
        $query = (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->where('public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        }
        if ($expectedRowVersion !== null) {
            $query->where('row_version', '=', $expectedRowVersion);
        }

        return $query->update($set) > 0;
    }

    public function deleteByPublicId(string $publicId, ?int $organizationId = null): bool
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->where('public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        }

        return $query->delete() > 0;
    }

    public function findById(int $id): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->where('id', '=', $id)
            ->first();
    }

    /**
     * Load a contact while holding its row lock for a surrounding transaction.
     * SQLite has no FOR UPDATE; its transaction-level write lock is the closest
     * portable equivalent, while MySQL/PostgreSQL use the row-level lock.
     */
    public function findByIdForUpdate(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = 'SELECT * FROM contacts WHERE id = :id';
        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function findByUserId(int $userId): ?array
    {
        return (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->where('user_id', '=', $userId)
            ->first();
    }

    /** @return list<array{id:int,user_id:int|null}> */
    public function findByCounterpartyId(int $counterpartyId): array
    {
        if ($counterpartyId <= 0) {
            return [];
        }

        $rows = (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->select(['id', 'user_id'])
            ->where('counterparty_id', '=', $counterpartyId)
            ->get();

        return array_values(array_map(
            static fn(array $row): array => [
                'id' => (int)($row['id'] ?? 0),
                'user_id' => isset($row['user_id']) ? (int)$row['user_id'] : null,
            ],
            $rows
        ));
    }

    public function updateById(int $id, array $set): bool
    {
        if ($set === []) {
            return false;
        }
        return (new QueryBuilder($this->pdo))
            ->from('contacts')
            ->where('id', '=', $id)
            ->update($set) > 0;
    }

    private function escapeLikeValue(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
