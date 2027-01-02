<?php
declare(strict_types=1);

namespace Api\Model\ApiClient;

use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;

final class ApiClientRepository
{
    private ?bool $hasBindingCols = null;
    private ?array $apiKeyColumns = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function apiKeyExtraColumns(): array
    {
        if ($this->apiKeyColumns !== null) {
            return $this->apiKeyColumns;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(api_keys)');
                $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                $this->apiKeyColumns = array_map(static fn(array $r): string => (string)($r['name'] ?? ''), $cols);
                return $this->apiKeyColumns;
            }
            $stmt = $this->pdo->query('SHOW COLUMNS FROM api_keys');
            $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $this->apiKeyColumns = array_map(static fn(array $r): string => (string)($r['Field'] ?? ''), $cols);
            return $this->apiKeyColumns;
        } catch (\Throwable) {
            $this->apiKeyColumns = [];
            return [];
        }
    }

    private function hasResourceBindingColumns(): bool
    {
        if ($this->hasBindingCols !== null) {
            return $this->hasBindingCols;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(api_keys)');
                $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                $names = array_map(static fn(array $r): string => (string)($r['name'] ?? ''), $cols);
                $this->hasBindingCols = in_array('bound_resource_type', $names, true)
                    && in_array('bound_resource_public_id', $names, true);
                return $this->hasBindingCols;
            }
            $stmt = $this->pdo->query("SHOW COLUMNS FROM api_keys LIKE 'bound_resource_type'");
            $this->hasBindingCols = $stmt !== false && $stmt->fetch(PDO::FETCH_ASSOC) !== false;
            return $this->hasBindingCols;
        } catch (\Throwable) {
            $this->hasBindingCols = false;
            return false;
        }
    }

    /**
     * Tenant boundary for API clients/keys (TROPATTCRM-606). The columns were
     * missing entirely until ApiClientOrganizationScopeMigration; both tables
     * now carry a nullable organization_id backfilled to the legacy workspace.
     * Actors with an organization only ever see/modify their own clients; a
     * null organization (root operating across orgs) keeps the previous,
     * unscoped behaviour. Returns [sql|null, params].
     *
     * @return array{0:?string,1:array<int|string,mixed>}
     */
    private function organizationScope(?int $organizationId, string $alias = 'api_clients'): array
    {
        if ($organizationId === null) {
            return [null, []];
        }
        if ($organizationId <= 0) {
            return ['0 = 1', []];
        }
        return [$alias . '.organization_id = ?', [$organizationId]];
    }

    public function listClients(array $filters, ?int $organizationId = null): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildClientsListQuery($filters, $organizationId)->count();
        $rows = $this->buildClientsListQuery($filters, $organizationId)
            ->select([
                'public_id',
                'title',
                'scopes',
                'is_active',
                'created_at',
                'updated_at',
                '(SELECT COUNT(*) FROM api_keys ak WHERE ak.client_id = api_clients.id) AS keys_count',
                '(SELECT COUNT(*) FROM api_keys ak WHERE ak.client_id = api_clients.id AND ak.revoked_at IS NULL) AS active_keys_count',
            ])
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();
        foreach ($rows as &$row) {
            $row['scopes'] = $this->decodeScopes($row['scopes'] ?? null);
            $row['is_active'] = (int)($row['is_active'] ?? 0);
            $row['keys_count'] = (int)($row['keys_count'] ?? 0);
            $row['active_keys_count'] = (int)($row['active_keys_count'] ?? 0);
        }
        unset($row);

        return [$rows, $total, $page, $limit];
    }

    private function buildClientsListQuery(array $filters, ?int $organizationId = null): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('api_clients');

        // TROPATTCRM-607/606: hard tenant boundary before any other filter.
        [$orgSql, $orgParams] = $this->organizationScope($organizationId);
        if ($orgSql !== null) {
            $query->whereRaw($orgSql, array_values($orgParams));
        }

        if (!empty($filters['search'])) {
            $search = '%' . LikeEscaper::escape(trim((string)$filters['search'])) . '%';
            $query->whereRaw('(title LIKE ? OR public_id LIKE ?)', [$search, $search]);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $query->where(
                'is_active',
                '=',
                (int)(((string)$filters['is_active'] === '1' || (string)$filters['is_active'] === 'true') ? 1 : 0)
            );
        }

        return $query;
    }

    public function findClientByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('api_clients')
            ->select([
                '*',
                '(SELECT COUNT(*) FROM api_keys ak WHERE ak.client_id = api_clients.id) AS keys_count',
                '(SELECT COUNT(*) FROM api_keys ak WHERE ak.client_id = api_clients.id AND ak.revoked_at IS NULL) AS active_keys_count',
            ])
            ->where('public_id', '=', $publicId);

        // TROPATTCRM-606: another organization's client id must not resolve.
        [$orgSql, $orgParams] = $this->organizationScope($organizationId);
        if ($orgSql !== null) {
            $query->whereRaw($orgSql, array_values($orgParams));
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        $row['scopes'] = $this->decodeScopes($row['scopes'] ?? null);
        $row['is_active'] = (int)($row['is_active'] ?? 0);
        $row['keys_count'] = (int)($row['keys_count'] ?? 0);
        $row['active_keys_count'] = (int)($row['active_keys_count'] ?? 0);
        return $row;
    }

    public function createClient(array $payload): void
    {
        (new QueryBuilder($this->pdo))
            ->from('api_clients')
            ->insert($payload);
    }

    public function updateClientByPublicId(string $publicId, array $set, ?int $organizationId = null): bool
    {
        if ($set === []) {
            return false;
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('api_clients')
            ->where('public_id', '=', $publicId);

        [$orgSql, $orgParams] = $this->organizationScope($organizationId);
        if ($orgSql !== null) {
            $query->whereRaw($orgSql, array_values($orgParams));
        }

        return $query->update($set) > 0;
    }

    public function deleteClientByPublicId(string $publicId, ?int $organizationId = null): bool
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('api_clients')
            ->where('public_id', '=', $publicId);

        [$orgSql, $orgParams] = $this->organizationScope($organizationId);
        if ($orgSql !== null) {
            $query->whereRaw($orgSql, array_values($orgParams));
        }

        return $query->delete() > 0;
    }

    public function listKeysByClientId(int $clientId): array
    {
        $cols = ['public_id', 'name', 'key_preview', 'scopes'];
        if ($this->hasResourceBindingColumns()) {
            $cols[] = 'bound_resource_type';
            $cols[] = 'bound_resource_public_id';
        }
        $cols = array_merge($cols, ['expires_at', 'revoked_at', 'created_at']);
        $rows = (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->select($cols)
            ->where('client_id', '=', $clientId)
            ->orderBy('created_at', 'DESC')
            ->get();
        foreach ($rows as &$row) {
            $row['scopes'] = $this->decodeScopes($row['scopes'] ?? null);
        }
        unset($row);
        return $rows;
    }

    public function activeKeyCountByClientId(int $clientId): int
    {
        return (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->where('client_id', '=', $clientId)
            ->whereNull('revoked_at')
            ->count();
    }

    /**
     * Keys that are not revoked, regardless of expiry. Deleting a client must
     * revoke every usable-or-expired-but-still-issued key, otherwise orphan
     * rows keep pointing at the deleted client forever.
     */
    public function nonRevokedKeyCountByClientId(int $clientId): int
    {
        return (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->where('client_id', '=', $clientId)
            ->whereNull('revoked_at')
            ->count();
    }

    public function createKey(array $payload): void
    {
        if (!$this->hasResourceBindingColumns()) {
            unset($payload['bound_resource_type'], $payload['bound_resource_public_id']);
        }
        (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->insert($payload);
    }

    public function updateKeyByPublicId(string $publicId, array $set): bool
    {
        if ($set === []) {
            return false;
        }
        return (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->where('public_id', '=', $publicId)
            ->update($set) > 0;
    }

    public function findKeyByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $selectCols = ['k.id', 'k.public_id', 'k.client_id', 'k.name', 'k.key_preview', 'k.scopes'];
        if ($this->hasResourceBindingColumns()) {
            $selectCols[] = 'k.bound_resource_type';
            $selectCols[] = 'k.bound_resource_public_id';
        }
        $selectCols = array_merge($selectCols, ['k.expires_at', 'k.revoked_at', 'k.created_at', 'c.public_id AS client_public_id', 'c.title AS client_title', 'c.scopes AS client_scopes']);
        $query = (new QueryBuilder($this->pdo))
            ->from('api_keys k')
            ->join('api_clients c', 'c.id', '=', 'k.client_id')
            ->select($selectCols)
            ->where('k.public_id', '=', $publicId);

        // TROPATTCRM-606: keys are scoped through their owning client. Legacy
        // rows (NULL org on the client) stay visible so pre-migration keys do
        // not break after the upgrade.
        if ($organizationId !== null) {
            if ($organizationId > 0) {
                $query->whereRaw('(c.organization_id = ? OR c.organization_id IS NULL)', [$organizationId]);
            } else {
                $query->whereRaw('0 = 1');
            }
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        $row['scopes'] = $this->decodeScopes($row['scopes'] ?? null);
        $row['client_scopes'] = $this->decodeScopes($row['client_scopes'] ?? null);
        return $row;
    }

    public function findValidKeyByHash(string $keyHash): ?array
    {
        $baseCols = [
            'k.id',
            'k.public_id',
            'k.client_id',
            'k.user_id',
            'k.name',
            'k.scopes',
        ];
        $optionalCols = [
            'k.bound_resource_type',
            'k.bound_resource_public_id',
            'k.default_agent_id',
            'k.default_role',
            'k.proposal_only',
        ];
        $tailCols = [
            'k.expires_at',
            'k.revoked_at',
            'k.created_at',
            'c.public_id AS client_public_id',
            'c.title AS client_title',
            'c.is_active AS client_is_active',
            'c.scopes AS client_scopes',
            'u.public_id AS user_public_id',
            'u.login',
            'u.email',
            'u.full_name',
            'u.locale',
            'u.is_active',
            'u.is_root',
            'u.is_external',
            'u.external_role',
            'u.created_by_user_id',
        ];

        $runQuery = fn(array $cols): ?array => (new QueryBuilder($this->pdo))
            ->from('api_keys k')
            ->join('api_clients c', 'c.id', '=', 'k.client_id')
            ->join('users u', 'u.id', '=', 'k.user_id')
            ->select($cols)
            ->where('k.key_hash', '=', $keyHash)
            ->whereNull('k.revoked_at')
            ->where('c.is_active', '=', 1)
            ->where('u.is_active', '=', 1)
            ->first();

        try {
            // Fast path: 0 SHOW COLUMNS metadata queries on migrated installations.
            $row = $runQuery(array_merge($baseCols, $optionalCols, $tailCols));
        } catch (\PDOException $e) {
            $msg = $e->getMessage();
            if ($e->getCode() !== '42S22' && !str_contains($msg, 'no such column') && !str_contains($msg, 'Unknown column')) {
                throw $e;
            }
            $extraKeyCols = $this->apiKeyExtraColumns();
            $detected = [];
            foreach (['bound_resource_type', 'bound_resource_public_id', 'default_agent_id', 'default_role', 'proposal_only'] as $col) {
                if (in_array($col, $extraKeyCols, true)) {
                    $detected[] = 'k.' . $col;
                }
            }
            $row = $runQuery(array_merge($baseCols, $detected, $tailCols));
        }
        if (!$row) {
            return null;
        }

        $row['scopes'] = $this->decodeScopes($row['scopes'] ?? null);
        $row['client_scopes'] = $this->decodeScopes($row['client_scopes'] ?? null);
        return $row;
    }

    public function revokeKey(string $publicId, string $revokedAt): bool
    {
        return (new QueryBuilder($this->pdo))
            ->from('api_keys')
            ->where('public_id', '=', $publicId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $revokedAt]) > 0;
    }

    public function findBoundResource(string $type, string $publicId, ?int $organizationId = null): ?array
    {
        if ($type === 'project') {
            $query = (new QueryBuilder($this->pdo))
                ->from('projects')
                ->select(['id', 'public_id', 'organization_id'])
                ->where('public_id', '=', $publicId)
                ->whereNull('archived_at');
        } elseif ($type === 'task') {
            $query = (new QueryBuilder($this->pdo))
                ->from('tasks')
                ->select(['id', 'public_id', 'organization_id'])
                ->where('public_id', '=', $publicId)
                ->whereNull('deleted_at');
        } else {
            return null;
        }

        if ($organizationId !== null) {
            if ($organizationId > 0) {
                $query->where('organization_id', '=', $organizationId);
            } else {
                $query->whereRaw('0 = 1');
            }
        }

        $row = $query->first();
        return $row ?: null;
    }

    public function listKeyLogs(string $keyPublicId, int $limit = 50): array
    {
        $limit = min(200, max(1, $limit));

        $auditRows = (new QueryBuilder($this->pdo))
            ->from('audit_logs')
            ->select(['public_id', 'created_at', 'action', 'details'])
            ->where('entity_type', '=', 'api_key')
            ->where('entity_public_id', '=', $keyPublicId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get();

        $securityRows = (new QueryBuilder($this->pdo))
            ->from('security_logs')
            ->select(['public_id', 'created_at', 'event_type', 'details'])
            ->where('event_type', 'LIKE', 'api_key_%')
            ->where('details', 'LIKE', '%"' . $keyPublicId . '"%')
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get();

        return [
            'audit' => $auditRows,
            'security' => $securityRows,
        ];
    }

    /** @return list<string> */
    private function decodeScopes(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $value), static fn(string $v): bool => $v !== ''));
        }

        $raw = trim((string)$value);
        if ($raw === '') {
            return [];
        }

        $json = json_decode($raw, true);
        if (is_array($json)) {
            return array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $json), static fn(string $v): bool => $v !== ''));
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn(string $v): bool => $v !== ''));
    }
}
