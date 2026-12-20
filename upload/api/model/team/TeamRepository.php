<?php
declare(strict_types=1);

namespace Api\Model\Team;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;

final class TeamRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function list(array $filters, ?int $actorUserId = null, bool $actorIsRoot = false, ?int $organizationId = null): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $rows = $this->buildListQuery($filters, $organizationId)
            ->select([
                't.public_id',
                't.title',
                't.team_type',
                't.parent_id',
                't.code',
                't.manager_user_id',
                't.created_by_user_id',
                't.member_user_ids',
                't.created_at',
                't.updated_at',
                't.row_version',
                'u.public_id AS manager_user_public_id',
                'u.full_name AS manager_name',
                'u.login AS manager_login',
                'cu.public_id AS creator_user_public_id',
                'cu.full_name AS creator_name',
                'cu.login AS creator_login',
                'pt.public_id AS parent_team_public_id',
                'pt.title AS parent_team_title',
            ])
            ->orderBy('t.created_at', 'DESC')
            ->get();

        $items = array_map(fn(array $row): array => $this->hydrateTeamRow($row), $rows);

        if (!$actorIsRoot && $actorUserId !== null && $actorUserId > 0) {
            $items = array_values(array_filter($items, fn(array $item): bool => $this->userHasAccessToTeam($item, $actorUserId)));
        }

        $total = count($items);
        $offset = ($page - 1) * $limit;
        $items = array_slice($items, $offset, $limit);

        return [$items, $total, $page, $limit];
    }

    private function buildListQuery(array $filters, ?int $organizationId = null): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('teams t')
            ->leftJoin('users u', 'u.id', '=', 't.manager_user_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.created_by_user_id')
            ->leftJoin('teams pt', 'pt.id', '=', 't.parent_id');

        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(t.organization_id = ? OR t.organization_id IS NULL)', [$organizationId]);
        }

        if (!empty($filters['search'])) {
            $query->where('t.title', 'LIKE', '%' . (string)$filters['search'] . '%');
        }

        if (!empty($filters['team_type'])) {
            $query->where('t.team_type', '=', (string)$filters['team_type']);
        }

        if (!empty($filters['parent_public_id'])) {
            $query->where('pt.public_id', '=', (string)$filters['parent_public_id']);
        }

        return $query;
    }

    public function findByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('teams t')
            ->leftJoin('users u', 'u.id', '=', 't.manager_user_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.created_by_user_id')
            ->leftJoin('teams pt', 'pt.id', '=', 't.parent_id')
            ->select([
                't.*',
                'u.public_id AS manager_user_public_id',
                'u.full_name AS manager_name',
                'u.login AS manager_login',
                'cu.public_id AS creator_user_public_id',
                'cu.full_name AS creator_name',
                'cu.login AS creator_login',
                'pt.public_id AS parent_team_public_id',
                'pt.title AS parent_team_title',
            ])
            ->where('t.public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(t.organization_id = ? OR t.organization_id IS NULL)', [$organizationId]);
        }
        $row = $query->first();

        return $row ? $this->hydrateTeamRow($row) : null;
    }

    /**
     * Find a team by its raw numeric id, scoped to an organization exactly
     * like findByPublicId(). Used to validate raw-integer parent_id input
     * so it cannot reference another organization's team (TROPATTCRM-555).
     */
    public function findById(int $id, ?int $organizationId = null): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('teams t')
            ->leftJoin('users u', 'u.id', '=', 't.manager_user_id')
            ->leftJoin('users cu', 'cu.id', '=', 't.created_by_user_id')
            ->leftJoin('teams pt', 'pt.id', '=', 't.parent_id')
            ->select([
                't.*',
                'u.public_id AS manager_user_public_id',
                'u.full_name AS manager_name',
                'u.login AS manager_login',
                'cu.public_id AS creator_user_public_id',
                'cu.full_name AS creator_name',
                'cu.login AS creator_login',
                'pt.public_id AS parent_team_public_id',
                'pt.title AS parent_team_title',
            ])
            ->where('t.id', '=', $id);
        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(t.organization_id = ? OR t.organization_id IS NULL)', [$organizationId]);
        }
        $row = $query->first();

        return $row ? $this->hydrateTeamRow($row) : null;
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
            ->from('teams')
            ->insert($payload);
    }

    public function updateByPublicId(string $publicId, array $set, ?int $organizationId = null, bool $allowGlobal = false, ?int $expectedRowVersion = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');
        $query = (new QueryBuilder($this->pdo))
            ->from('teams')
            ->where('public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            if ($allowGlobal) {
                $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            } else {
                $query->where('organization_id', '=', $organizationId);
            }
        }
        if ($expectedRowVersion !== null) {
            $query->where('row_version', '=', $expectedRowVersion);
        }
        return $query->update($set) > 0;
    }

    public function deleteByPublicId(string $publicId, ?int $organizationId = null, bool $allowGlobal = false): bool
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('teams')
            ->where('public_id', '=', $publicId);
        if ($organizationId !== null && $organizationId > 0) {
            if ($allowGlobal) {
                $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            } else {
                $query->where('organization_id', '=', $organizationId);
            }
        }
        return $query->delete() > 0;
    }

    /**
     * Get all member user IDs from teams where the given user is the manager.
     * Returns unique, deduplicated array of user IDs (integers).
     */
    public function findMemberIdsByManager(int $managerUserId): array
    {
        if ($managerUserId <= 0) {
            return [];
        }

        $rows = (new QueryBuilder($this->pdo))
            ->from('teams')
            ->select(['member_user_ids'])
            ->where('manager_user_id', '=', $managerUserId)
            ->get();

        $allMemberIds = [];
        foreach ($rows as $row) {
            $memberIds = $this->decodeMemberIds($row['member_user_ids'] ?? null);
            foreach ($memberIds as $id) {
                $allMemberIds[] = $id;
            }
        }

        return array_values(array_unique($allMemberIds));
    }

    /** @return string[] */
    public function listAccessiblePublicIdsForUser(int $actorUserId, ?int $organizationId = null): array
    {
        if ($actorUserId <= 0) {
            return [];
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('teams')
            ->select(['public_id', 'manager_user_id', 'member_user_ids'])
            ;
        if ($organizationId !== null && $organizationId > 0) {
            $query->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
        }
        $rows = $query->get();

        $result = [];
        foreach ($rows as $row) {
            if ($this->userHasAccessToTeam($row, $actorUserId)) {
                $publicId = trim((string)($row['public_id'] ?? ''));
                if ($publicId !== '') {
                    $result[] = $publicId;
                }
            }
        }

        return array_values(array_unique($result));
    }

    public function teamExists(string $publicId): bool
    {
        return (new QueryBuilder($this->pdo))
            ->from('teams')
            ->where('public_id', '=', $publicId)
            ->value('public_id') !== false;
    }

    public function userHasAccessToTeam(array $team, int $actorUserId): bool
    {
        if ($actorUserId <= 0) {
            return false;
        }

        if ((int)($team['manager_user_id'] ?? 0) === $actorUserId) {
            return true;
        }

        if ((int)($team['created_by_user_id'] ?? 0) === $actorUserId) {
            return true;
        }

        return in_array($actorUserId, $this->decodeMemberIds($team['member_user_ids'] ?? null), true);
    }

    public function userCanManageTeam(array $team, int $actorUserId, bool $actorIsRoot = false): bool
    {
        if ($actorIsRoot) {
            return true;
        }

        if ($actorUserId <= 0) {
            return false;
        }

        return (int)($team['created_by_user_id'] ?? 0) === $actorUserId;
    }

    /**
     * Resolve a user's numeric id by public_id, optionally scoped to an
     * organization via organization_memberships (TROPATTCRM-555).
     */
    public function userIdByPublicId(string $publicId, ?int $organizationId = null): ?int
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('users u')
            ->where('u.public_id', '=', $publicId)
            ->whereNull('u.deleted_at');

        if ($organizationId !== null && $organizationId > 0) {
            $query->join('organization_memberships om', 'om.user_id', '=', 'u.id')
                ->where('om.organization_id', '=', $organizationId);
        }

        $id = $query->value('u.id');

        return $id !== false && $id !== null ? (int)$id : null;
    }

    public function activeAssignableUserId(int $userId, ?int $organizationId): ?int
    {
        if ($userId < 1) {
            return null;
        }
        $query = (new QueryBuilder($this->pdo))
            ->from('users u')
            ->select(['u.id'])
            ->where('u.id', '=', $userId)
            ->where('u.is_active', '=', 1)
            ->whereNull('u.deleted_at');
        if ($organizationId !== null && $organizationId > 0) {
            $query->join('organization_memberships om', 'om.user_id', '=', 'u.id')
                ->where('om.organization_id', '=', $organizationId);
        }
        $id = $query->value('u.id');
        return $id !== false && $id !== null ? (int)$id : null;
    }

    public function taskAssigneeOptions(int $organizationId, int $limit = 500): array
    {
        if ($organizationId < 1) {
            return [];
        }
        return (new QueryBuilder($this->pdo))
            ->from('users u')
            ->select(['u.public_id', 'u.full_name', 'u.login'])
            ->join('organization_memberships om', 'om.user_id', '=', 'u.id')
            ->where('om.organization_id', '=', $organizationId)
            ->where('u.is_active', '=', 1)
            ->whereNull('u.deleted_at')
            ->orderBy('u.full_name', 'ASC')
            ->limit(max(1, min(500, $limit)))
            ->get();
    }

    /**
     * Verify a raw numeric user id exists and, when an organization is
     * given, belongs to it (via organization_memberships). Used to close
     * the raw-integer-id IDOR on manager_user_id (TROPATTCRM-555): unlike
     * the *_public_id lookup, a bare integer previously skipped this check
     * entirely and could reference another organization's user.
     */
    public function userIdInOrganization(int $userId, ?int $organizationId = null): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('users u')
            ->where('u.id', '=', $userId)
            ->whereNull('u.deleted_at');

        if ($organizationId !== null && $organizationId > 0) {
            $query->join('organization_memberships om', 'om.user_id', '=', 'u.id')
                ->where('om.organization_id', '=', $organizationId);
        }

        $id = $query->value('u.id');

        return $id !== false && $id !== null ? (int)$id : null;
    }

    /** @param string[] $publicIds @return int[] */
    public function userIdsByPublicIds(array $publicIds, ?int $organizationId = null): array
    {
        $normalized = array_values(array_unique(array_filter(array_map(static fn($v): string => trim((string)$v), $publicIds), static fn(string $v): bool => $v !== '')));
        if ($normalized === []) {
            return [];
        }

        $query = (new QueryBuilder($this->pdo))
            ->from('users u')
            ->select(['u.id'])
            ->whereIn('u.public_id', $normalized)
            ->whereNull('u.deleted_at');

        if ($organizationId !== null && $organizationId > 0) {
            $query->join('organization_memberships om', 'om.user_id', '=', 'u.id')
                ->where('om.organization_id', '=', $organizationId);
        }

        $rows = $query->get();

        return array_values(array_map(static fn(array $row): int => (int)$row['id'], $rows));
    }

    /** @param int[] $userIds @return array<int,array{public_id:string,full_name:string,login:string}> */
    public function usersByIds(array $userIds): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $v): bool => $v > 0)));
        if ($normalized === []) {
            return [];
        }

        $rows = (new QueryBuilder($this->pdo))
            ->from('users')
            ->select(['id', 'public_id', 'full_name', 'login'])
            ->whereIn('id', $normalized)
            ->whereNull('deleted_at')
            ->get();

        $mapped = [];
        foreach ($rows as $row) {
            $mapped[(int)$row['id']] = [
                'public_id' => (string)($row['public_id'] ?? ''),
                'full_name' => (string)($row['full_name'] ?? ''),
                'login' => (string)($row['login'] ?? ''),
            ];
        }

        $result = [];
        foreach ($normalized as $userId) {
            if (isset($mapped[$userId])) {
                $result[] = $mapped[$userId];
            }
        }

        return $result;
    }

    /**
     * Return all teams mapped by user id.
     * For each user id, returns an array of team info:
     * [
     *   'id' => int,
     *   'public_id' => string,
     *   'title' => string,
     *   'is_manager' => bool,
     * ]
     *
     * @param int[] $userIds
     * @param int|null $organizationId
     * @return array<int, list<array{id: int, public_id: string, title: string, is_manager: bool}>>
     */
    public function teamsByUserIds(array $userIds, ?int $organizationId = null): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        if ($normalized === []) {
            return [];
        }

        try {
            $qb = (new QueryBuilder($this->pdo))
                ->from('teams')
                ->select(['id', 'public_id', 'title', 'manager_user_id', 'member_user_ids']);

            if ($organizationId !== null && $organizationId > 0 && $this->hasOrganizationColumn()) {
                $qb->whereRaw('(organization_id = ? OR organization_id IS NULL)', [$organizationId]);
            }

            $teams = $qb->get();
        } catch (\Throwable) {
            return [];
        }
        $map = [];

        foreach ($teams as $team) {
            $teamId = (int)$team['id'];
            $teamPublicId = (string)$team['public_id'];
            $teamTitle = (string)$team['title'];
            $mgrId = (int)($team['manager_user_id'] ?? 0);
            $members = $this->decodeMemberIds($team['member_user_ids'] ?? null);
            $memberSet = array_flip($members);

            $teamData = [
                'id' => $teamId,
                'public_id' => $teamPublicId,
                'title' => $teamTitle,
            ];

            foreach ($normalized as $uid) {
                $isMgr = ($uid === $mgrId);
                $isMember = isset($memberSet[$uid]);
                if ($isMgr || $isMember) {
                    $map[$uid][] = $teamData + ['is_manager' => $isMgr];
                }
            }
        }

        return $map;
    }

    private function hasOrganizationColumn(): bool
    {
        try {
            $this->pdo->query('SELECT organization_id FROM teams LIMIT 0');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function hydrateTeamRow(array $row): array
    {
        $memberIds = $this->decodeMemberIds($row['member_user_ids'] ?? null);
        $memberUsers = $this->usersByIds($memberIds);

        $row['member_user_public_ids'] = array_values(array_map(static fn(array $item): string => (string)$item['public_id'], $memberUsers));
        $row['member_users'] = $memberUsers;

        if (!array_key_exists('manager_user_public_id', $row)) {
            $row['manager_user_public_id'] = null;
        }

        if (!array_key_exists('creator_user_public_id', $row)) {
            $row['creator_user_public_id'] = null;
        }

        return $row;
    }

    /** @return int[] */
    private function decodeMemberIds(mixed $raw): array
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
}
