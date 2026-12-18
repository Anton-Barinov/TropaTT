<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use PDO;

/**
 * Owner- and workspace-scoped persistence for structured agent experience
 * episodes. Every query filters by organization_id and owner_user_id.
 */
final class AgentExperienceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Aggregate counters for the caller's own experience workspace.
     *
     * @return array{total:int,applied_success:int,applied_failure:int,outcomes:array<string,int>,contexts:list<array{context_type:string,count:int}>}
     */
    public function overviewStats(int $organizationId, int $ownerUserId): array
    {
        $empty = ['total' => 0, 'applied_success' => 0, 'applied_failure' => 0, 'outcomes' => [], 'contexts' => []];
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return $empty;
        }
        $params = [':organization_id' => $organizationId, ':owner_user_id' => $ownerUserId];

        $totals = $this->pdo->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(applications_success), 0) AS applied_success,
                    COALESCE(SUM(applications_failure), 0) AS applied_failure
             FROM agent_experience
             WHERE organization_id = :organization_id AND owner_user_id = :owner_user_id'
        );
        $totals->execute($params);
        $row = $totals->fetch(PDO::FETCH_ASSOC) ?: [];

        $outcomesStmt = $this->pdo->prepare(
            'SELECT outcome, COUNT(*) AS cnt
             FROM agent_experience
             WHERE organization_id = :organization_id AND owner_user_id = :owner_user_id
             GROUP BY outcome'
        );
        $outcomesStmt->execute($params);
        $outcomes = [];
        foreach ($outcomesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $item) {
            $outcomes[(string)$item['outcome']] = (int)$item['cnt'];
        }

        $contextsStmt = $this->pdo->prepare(
            'SELECT context_type, COUNT(*) AS cnt
             FROM agent_experience
             WHERE organization_id = :organization_id AND owner_user_id = :owner_user_id
             GROUP BY context_type
             ORDER BY cnt DESC, context_type ASC
             LIMIT 50'
        );
        $contextsStmt->execute($params);
        $contexts = [];
        foreach ($contextsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $item) {
            $contexts[] = ['context_type' => (string)$item['context_type'], 'count' => (int)$item['cnt']];
        }

        return [
            'total' => (int)($row['total'] ?? 0),
            'applied_success' => (int)($row['applied_success'] ?? 0),
            'applied_failure' => (int)($row['applied_failure'] ?? 0),
            'outcomes' => $outcomes,
            'contexts' => $contexts,
        ];
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): string
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO agent_experience
             (public_id, organization_id, owner_user_id, context_type, transfer_key, outcome, confidence,
              situation, action_taken, expected_result, actual_result, lesson, tags_json,
              project_public_id, task_public_id, metadata_json, row_version,
              applications_success, applications_failure, last_feedback_at, last_feedback_note,
              created_at, updated_at)
             VALUES
             (:public_id, :organization_id, :owner_user_id, :context_type, :transfer_key, :outcome, :confidence,
              :situation, :action_taken, :expected_result, :actual_result, :lesson, :tags_json,
              :project_public_id, :task_public_id, :metadata_json, 1,
              0, 0, NULL, NULL, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':organization_id' => $data['organization_id'],
            ':owner_user_id' => $data['owner_user_id'],
            ':context_type' => $data['context_type'],
            ':transfer_key' => $data['transfer_key'],
            ':outcome' => $data['outcome'],
            ':confidence' => $data['confidence'],
            ':situation' => $data['situation'],
            ':action_taken' => $data['action_taken'],
            ':expected_result' => $data['expected_result'],
            ':actual_result' => $data['actual_result'],
            ':lesson' => $data['lesson'],
            ':tags_json' => $data['tags_json'],
            ':project_public_id' => $data['project_public_id'],
            ':task_public_id' => $data['task_public_id'],
            ':metadata_json' => $data['metadata_json'],
            ':created_at' => $data['created_at'],
            ':updated_at' => $data['updated_at'],
        ]);
        return (string)$data['public_id'];
    }

    /** @return array<string,mixed>|null */
    public function findByPublicId(int $organizationId, int $ownerUserId, string $publicId): ?array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_experience
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND public_id = :public_id
             LIMIT 1'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':public_id' => $publicId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string,string|int|null> $fields validated column => value pairs
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function updateByPublicId(
        int $organizationId,
        int $ownerUserId,
        string $publicId,
        int $expectedRowVersion,
        array $fields,
        string $updatedAt
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        if ($fields === []) {
            $current = $this->findByPublicId($organizationId, $ownerUserId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            if ((int)$current['row_version'] !== $expectedRowVersion) {
                return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
            }
            return ['status' => 'ok', 'row' => $current, 'current_row_version' => $expectedRowVersion];
        }

        $sets = [];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':public_id' => $publicId,
            ':expected_row_version' => $expectedRowVersion,
            ':updated_at' => $updatedAt,
        ];
        foreach ($fields as $column => $value) {
            $placeholder = ':set_' . $column;
            $sets[] = $column . ' = ' . $placeholder;
            $params[$placeholder] = $value;
        }
        $sets[] = 'row_version = row_version + 1';
        $sets[] = 'updated_at = :updated_at';
        $sql = 'UPDATE agent_experience SET ' . implode(', ', $sets)
            . ' WHERE organization_id = :organization_id AND owner_user_id = :owner_user_id'
            . ' AND public_id = :public_id AND row_version = :expected_row_version';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByPublicId($organizationId, $ownerUserId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
        }
        return [
            'status' => 'ok',
            'row' => $this->findByPublicId($organizationId, $ownerUserId, $publicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    /**
     * Atomically record whether a retrieved episode proved applicable.
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function feedbackByPublicId(
        int $organizationId,
        int $ownerUserId,
        string $publicId,
        int $expectedRowVersion,
        bool $applied,
        ?string $note,
        string $now
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        $counterColumn = $applied ? 'applications_success' : 'applications_failure';
        $stmt = $this->pdo->prepare(
            'UPDATE agent_experience
             SET ' . $counterColumn . ' = ' . $counterColumn . ' + 1,
                 last_feedback_at = :last_feedback_at,
                 last_feedback_note = :last_feedback_note,
                 row_version = row_version + 1,
                 updated_at = :updated_at
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND public_id = :public_id
               AND row_version = :expected_row_version'
        );
        $stmt->execute([
            ':last_feedback_at' => $now,
            ':last_feedback_note' => $note,
            ':updated_at' => $now,
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':public_id' => $publicId,
            ':expected_row_version' => $expectedRowVersion,
        ]);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByPublicId($organizationId, $ownerUserId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
        }
        return [
            'status' => 'ok',
            'row' => $this->findByPublicId($organizationId, $ownerUserId, $publicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function listForLifecycle(int $organizationId, int $ownerUserId, bool $includeSuperseded = false): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return [];
        }
        $sql = 'SELECT * FROM agent_experience WHERE organization_id = :organization_id AND owner_user_id = :owner_user_id';
        if (!$includeSuperseded) {
            $sql .= ' AND superseded_by_public_id IS NULL';
        }
        $sql .= ' ORDER BY updated_at DESC, id DESC LIMIT 500';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':organization_id' => $organizationId, ':owner_user_id' => $ownerUserId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Mark a duplicate episode as superseded by the canonical one.
     *
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function mergeInto(
        int $organizationId,
        int $ownerUserId,
        string $canonicalPublicId,
        string $duplicatePublicId,
        int $expectedRowVersion,
        string $now
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0 || $canonicalPublicId === '' || $duplicatePublicId === '') {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        $stmt = $this->pdo->prepare(
            'UPDATE agent_experience
             SET superseded_by_public_id = :canonical,
                 superseded_at = :now,
                 row_version = row_version + 1,
                 updated_at = :updated_at
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND public_id = :duplicate
               AND row_version = :expected_row_version
               AND superseded_by_public_id IS NULL'
        );
        $stmt->execute([
            ':canonical' => $canonicalPublicId,
            ':now' => $now,
            ':updated_at' => $now,
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':duplicate' => $duplicatePublicId,
            ':expected_row_version' => $expectedRowVersion,
        ]);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByPublicId($organizationId, $ownerUserId, $duplicatePublicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            if (($current['superseded_by_public_id'] ?? null) !== null) {
                return ['status' => 'already_superseded', 'row' => null, 'current_row_version' => (int)$current['row_version']];
            }
            return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
        }
        return [
            'status' => 'ok',
            'row' => $this->findByPublicId($organizationId, $ownerUserId, $duplicatePublicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    public function deleteByPublicId(int $organizationId, int $ownerUserId, string $publicId): bool
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'DELETE FROM agent_experience
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND public_id = :public_id'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':public_id' => $publicId,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @param array{query?:?string,transfer_key?:?string,outcome?:?string,context_type?:?string,tag?:?string,project_public_id?:?string,task_public_id?:?string} $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function search(int $organizationId, int $ownerUserId, array $filters, int $limit, int $offset): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['items' => [], 'total' => 0];
        }
        $conditions = [
            'organization_id = :organization_id',
            'owner_user_id = :owner_user_id',
        ];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
        ];
        if (empty($filters['include_superseded'])) {
            $conditions[] = 'superseded_by_public_id IS NULL';
        }
        $this->appendExactFilter($conditions, $params, 'context_type', $filters['context_type'] ?? null);
        $this->appendExactFilter($conditions, $params, 'transfer_key', $filters['transfer_key'] ?? null);
        $this->appendExactFilter($conditions, $params, 'outcome', $filters['outcome'] ?? null);
        $this->appendExactFilter($conditions, $params, 'project_public_id', $filters['project_public_id'] ?? null);
        $this->appendExactFilter($conditions, $params, 'task_public_id', $filters['task_public_id'] ?? null);

        $tag = isset($filters['tag']) && is_string($filters['tag']) ? trim($filters['tag']) : '';
        if ($tag !== '') {
            $conditions[] = "tags_json LIKE :filter_tag ESCAPE '!'";
            $params[':filter_tag'] = '%"' . $this->escapeLike($tag) . '"%';
        }

        $query = isset($filters['query']) && is_string($filters['query']) ? trim($filters['query']) : '';
        if ($query !== '') {
            $like = '%' . $this->escapeLike($query) . '%';
            $conditions[] = "(situation LIKE :q1 ESCAPE '!' OR action_taken LIKE :q2 ESCAPE '!' OR lesson LIKE :q3 ESCAPE '!'"
                . " OR expected_result LIKE :q4 ESCAPE '!' OR actual_result LIKE :q5 ESCAPE '!'"
                . " OR transfer_key LIKE :q6 ESCAPE '!' OR context_type LIKE :q7 ESCAPE '!' OR tags_json LIKE :q8 ESCAPE '!')";
            for ($i = 1; $i <= 8; $i++) {
                $params[':q' . $i] = $like;
            }
        }

        $where = implode(' AND ', $conditions);
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM agent_experience WHERE ' . $where);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = 'SELECT * FROM agent_experience WHERE ' . $where
            . ' ORDER BY ((applications_success + 1.0) / (applications_success + applications_failure + 2.0)) DESC,'
            . ' confidence DESC, updated_at DESC, id DESC'
            . ' LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
        ];
    }

    /**
     * Fetch a bounded tenant- and owner-scoped candidate pool for local
     * semantic ranking without transferring records to any external provider.
     *
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public function searchCandidates(int $organizationId, int $ownerUserId, array $filters, int $maxCandidates = 250): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return [];
        }
        $conditions = [
            'organization_id = :organization_id',
            'owner_user_id = :owner_user_id',
        ];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
        ];
        if (empty($filters['include_superseded'])) {
            $conditions[] = 'superseded_by_public_id IS NULL';
        }
        $this->appendExactFilter($conditions, $params, 'context_type', $filters['context_type'] ?? null);
        $this->appendExactFilter($conditions, $params, 'transfer_key', $filters['transfer_key'] ?? null);
        $this->appendExactFilter($conditions, $params, 'outcome', $filters['outcome'] ?? null);
        $this->appendExactFilter($conditions, $params, 'project_public_id', $filters['project_public_id'] ?? null);
        $this->appendExactFilter($conditions, $params, 'task_public_id', $filters['task_public_id'] ?? null);

        $tag = isset($filters['tag']) && is_string($filters['tag']) ? trim($filters['tag']) : '';
        if ($tag !== '') {
            $conditions[] = "tags_json LIKE :filter_tag ESCAPE '!'";
            $params[':filter_tag'] = '%"' . $this->escapeLike($tag) . '"%';
        }

        $sql = 'SELECT * FROM agent_experience WHERE ' . implode(' AND ', $conditions)
            . ' ORDER BY updated_at DESC, id DESC LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(500, $maxCandidates)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param list<string> $conditions @param array<string,mixed> $params */
    private function appendExactFilter(array &$conditions, array &$params, string $column, mixed $value): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }
        $placeholder = ':filter_' . $column;
        $conditions[] = $column . ' = ' . $placeholder;
        $params[$placeholder] = trim($value);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
