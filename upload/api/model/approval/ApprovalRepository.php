<?php
declare(strict_types=1);

namespace Api\Model\Approval;

use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;

final class ApprovalRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function listRequests(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildRequestsListQuery($filters)->count();
        $items = $this->buildRequestsListQuery($filters)
            ->select([
                'ar.id',
                'ar.public_id',
                'ar.entity_type',
                'ar.entity_public_id',
                'ar.title',
                'ar.comment',
                'ar.requester_user_id',
                'ar.status',
                'ar.created_at',
                'ar.updated_at',
                'ru.public_id AS requester_public_id',
                'ru.login AS requester_login',
                'ru.full_name AS requester_full_name',
                '(SELECT COUNT(*) FROM approval_steps aps WHERE aps.request_id = ar.id) AS reviewers_total',
                "(SELECT COUNT(*) FROM approval_steps aps WHERE aps.request_id = ar.id AND aps.status = 'pending') AS pending_steps",
                "(SELECT COUNT(*) FROM approval_steps aps WHERE aps.request_id = ar.id AND aps.status = 'approved') AS approved_steps",
                "(SELECT COUNT(*) FROM approval_steps aps WHERE aps.request_id = ar.id AND aps.status = 'rejected') AS rejected_steps",
            ])
            ->orderBy('ar.updated_at', 'DESC')
            ->orderBy('ar.public_id', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [$items, $total, $page, $limit];
    }

    private function buildRequestsListQuery(array $filters): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('approval_requests ar')
            ->join('users ru', 'ru.id', '=', 'ar.requester_user_id');

        if (!empty($filters['status'])) {
            $query->where('ar.status', '=', (string)$filters['status']);
        }
        if ((int)($filters['organization_id'] ?? 0) > 0 && $this->hasOrganizationColumn()) {
            $query->where('ar.organization_id', '=', (int)$filters['organization_id']);
        }

        if (!empty($filters['entity_type'])) {
            $query->where('ar.entity_type', '=', (string)$filters['entity_type']);
        }

        if (!empty($filters['entity_public_id'])) {
            $query->where('ar.entity_public_id', '=', (string)$filters['entity_public_id']);
        }

        if (!empty($filters['requester_public_id'])) {
            $query->where('ru.public_id', '=', (string)$filters['requester_public_id']);
        }

        if (!empty($filters['reviewer_public_id'])) {
            $query->whereRaw(
                'EXISTS (SELECT 1
                         FROM approval_steps aps
                         INNER JOIN users rv ON rv.id = aps.reviewer_user_id
                         WHERE aps.request_id = ar.id AND rv.public_id = ?)',
                [(string)$filters['reviewer_public_id']]
            );
        }

        if (!empty($filters['involved_user_public_id'])) {
            $involved = (string)$filters['involved_user_public_id'];
            $query->whereRaw(
                '(ru.public_id = ?
                  OR EXISTS (SELECT 1
                             FROM approval_steps aps
                             INNER JOIN users rv ON rv.id = aps.reviewer_user_id
                             WHERE aps.request_id = ar.id AND rv.public_id = ?))',
                [$involved, $involved]
            );
        }

        if (!empty($filters['search'])) {
            $search = '%' . LikeEscaper::escape(trim((string)$filters['search'])) . '%';
            $query->whereRaw(
                '(ar.entity_public_id LIKE ? OR ru.login LIKE ? OR ru.full_name LIKE ?)',
                [$search, $search, $search]
            );
        }

        return $query;
    }

    /**
     * $organizationId, when given and > 0, restricts the lookup to that
     * organization's own request (direct WHERE guard on
     * approval_requests.organization_id, unlike listRequests() this used to
     * be missing entirely — TROPATTCRM-557). null skips the guard, for root
     * actors operating outside any single organization.
     */
    public function findRequestByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('approval_requests ar')
            ->join('users ru', 'ru.id', '=', 'ar.requester_user_id')
            ->select([
                'ar.id',
                'ar.public_id',
                'ar.entity_type',
                'ar.entity_public_id',
                'ar.title',
                'ar.comment',
                'ar.requester_user_id',
                'ar.status',
                'ar.created_at',
                'ar.updated_at',
                'ru.public_id AS requester_public_id',
                'ru.login AS requester_login',
                'ru.full_name AS requester_full_name',
            ])
            ->where('ar.public_id', '=', $publicId);

        if ($organizationId !== null && $organizationId > 0 && $this->hasOrganizationColumn()) {
            $query->where('ar.organization_id', '=', $organizationId);
        }

        $row = $query->first();

        return $row ?: null;
    }

    public function createRequest(array $payload): int
    {
        // Older installations and isolated unit-test schemas may predate the
        // workspace column. Keep request creation compatible while upgraded
        // databases use the column for tenant isolation.
        if (!$this->hasOrganizationColumn()) {
            unset($payload['organization_id']);
        }

        return (new QueryBuilder($this->pdo))
            ->from('approval_requests')
            ->insertGetId($payload);
    }

    private function hasOrganizationColumn(): bool
    {
        try {
            $this->pdo->query('SELECT organization_id FROM approval_requests LIMIT 0');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function updateRequestById(int $requestId, array $set): bool
    {
        if ($set === []) {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('approval_requests')
            ->where('id', '=', $requestId)
            ->update($set) > 0;
    }

    public function createStep(array $payload): int
    {
        return (new QueryBuilder($this->pdo))
            ->from('approval_steps')
            ->insertGetId($payload);
    }

    public function findStepByRequestIdAndReviewerId(int $requestId, int $reviewerUserId): ?array
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('approval_steps')
            ->select(['id', 'public_id', 'request_id', 'reviewer_user_id', 'status', 'comment', 'created_at', 'updated_at'])
            ->where('request_id', '=', $requestId)
            ->where('reviewer_user_id', '=', $reviewerUserId)
            ->first();

        return $row ?: null;
    }

    public function updateStepById(int $stepId, array $set): bool
    {
        if ($set === []) {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('approval_steps')
            ->where('id', '=', $stepId)
            ->update($set) > 0;
    }

    public function stepsByRequestId(int $requestId): array
    {
        return (new QueryBuilder($this->pdo))
            ->from('approval_steps aps')
            ->join('users rv', 'rv.id', '=', 'aps.reviewer_user_id')
            ->select([
                'aps.public_id',
                'aps.status',
                'aps.comment',
                'aps.created_at',
                'aps.updated_at',
                'rv.public_id AS reviewer_public_id',
                'rv.login AS reviewer_login',
                'rv.full_name AS reviewer_full_name',
            ])
            ->where('aps.request_id', '=', $requestId)
            ->orderBy('aps.created_at', 'ASC')
            ->orderBy('aps.public_id', 'ASC')
            ->get();
    }

    public function stepStatsByRequestId(int $requestId): array
    {
        $row = (new QueryBuilder($this->pdo))
            ->from('approval_steps')
            ->select([
                'COUNT(*) AS total',
                "SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_steps",
                "SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_steps",
                "SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected_steps",
            ])
            ->where('request_id', '=', $requestId)
            ->first() ?: [];

        return [
            'total' => (int)($row['total'] ?? 0),
            'pending_steps' => (int)($row['pending_steps'] ?? 0),
            'approved_steps' => (int)($row['approved_steps'] ?? 0),
            'rejected_steps' => (int)($row['rejected_steps'] ?? 0),
        ];
    }

    /**
     * Action-confirmation record for a destructive MCP tool call. Organization
     * scoping is a direct WHERE guard when organizationId > 0 (null skips it
     * for root actors operating outside a single organization).
     */
    public function findActionRequestByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $sql = 'SELECT ar.id, ar.public_id, ar.entity_type, ar.entity_public_id, ar.title, ar.comment,
                       ar.requester_user_id, ar.status, ar.created_at, ar.updated_at, ar.organization_id,
                       ar.action_tool, ar.action_hash, ar.action_preview_json, ar.action_credential_hash, ar.expires_at, ar.used_at,
                       ru.public_id AS requester_public_id, ru.login AS requester_login, ru.full_name AS requester_full_name
                FROM approval_requests ar
                INNER JOIN users ru ON ru.id = ar.requester_user_id
                WHERE ar.public_id = :public_id';
        $params = [':public_id' => $publicId];
        if ($organizationId !== null && $organizationId > 0) {
            $sql .= ' AND ar.organization_id = :organization_id';
            $params[':organization_id'] = $organizationId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Atomically mark a single-use action approval as consumed. The WHERE
     * predicate makes concurrent retries race safely: only one caller gets
     * a row count of 1.
     */
    public function markActionApprovalUsed(int $requestId, string $now): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE approval_requests
             SET used_at = :used_at, updated_at = :updated_at
             WHERE id = :id
               AND status = :approved_status
               AND used_at IS NULL
               AND expires_at IS NOT NULL
               AND expires_at >= :now_check'
        );
        $stmt->execute([
            ':used_at' => $now,
            ':updated_at' => $now,
            ':id' => $requestId,
            ':approved_status' => 'approved',
            ':now_check' => $now,
        ]);
        return $stmt->rowCount() === 1;
    }
}
