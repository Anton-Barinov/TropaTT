<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use InvalidArgumentException;
use PDO;

/**
 * Workspace- and project-scoped persistence for moderated team project lessons.
 *
 * Queries never trust a caller-supplied organization: every statement filters
 * by organization_id, and visibility of pending/rejected proposals is limited
 * to their author and project moderators.
 */
final class ProjectLessonRepository
{
    private const UPDATABLE_COLUMNS = [
        'title', 'situation', 'lesson', 'tags_json', 'transfer_key', 'source_experience_public_id', 'task_public_id', 'status',
        'reviewed_by_user_id', 'reviewed_at', 'review_note',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): string
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO project_lessons
             (public_id, organization_id, project_public_id, title, situation, lesson, tags_json,
              transfer_key, source_experience_public_id, task_public_id, status, proposed_by_user_id, reviewed_by_user_id, reviewed_at, review_note,
              row_version, superseded_by_public_id, superseded_at, deleted_at, created_at, updated_at)
             VALUES
             (:public_id, :organization_id, :project_public_id, :title, :situation, :lesson, :tags_json,
              :transfer_key, :source_experience_public_id, :task_public_id, :status, :proposed_by_user_id, NULL, NULL, NULL,
              1, NULL, NULL, NULL, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':organization_id' => $data['organization_id'],
            ':project_public_id' => $data['project_public_id'],
            ':title' => $data['title'],
            ':situation' => $data['situation'],
            ':lesson' => $data['lesson'],
            ':tags_json' => $data['tags_json'],
            ':transfer_key' => $data['transfer_key'],
            ':source_experience_public_id' => $data['source_experience_public_id'] ?? null,
            ':task_public_id' => $data['task_public_id'] ?? null,
            ':status' => $data['status'],
            ':proposed_by_user_id' => $data['proposed_by_user_id'],
            ':created_at' => $data['created_at'],
            ':updated_at' => $data['updated_at'],
        ]);
        return (string)$data['public_id'];
    }

    /** @return array<string,mixed>|null */
    public function findByPublicId(int $organizationId, string $publicId): ?array
    {
        if ($organizationId <= 0 || $publicId === '') {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT l.*, pu.public_id AS proposed_by_user_public_id, pu.full_name AS proposed_by_name,
                    ru.public_id AS reviewed_by_user_public_id, ru.full_name AS reviewed_by_name
             FROM project_lessons l
             LEFT JOIN users pu ON pu.id = l.proposed_by_user_id
             LEFT JOIN users ru ON ru.id = l.reviewed_by_user_id
             WHERE l.organization_id = :organization_id
               AND l.public_id = :public_id
               AND l.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':public_id' => $publicId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array{status?:?string,query?:?string,tag?:?string,transfer_key?:?string} $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function listByProject(
        int $organizationId,
        string $projectPublicId,
        array $filters,
        int $actorId,
        bool $isModerator,
        int $limit,
        int $offset
    ): array {
        if ($organizationId <= 0 || $projectPublicId === '' || $actorId <= 0) {
            return ['items' => [], 'total' => 0];
        }

        $conditions = [
            'l.organization_id = :organization_id',
            'l.project_public_id = :project_public_id',
            'l.deleted_at IS NULL',
            'l.superseded_by_public_id IS NULL',
        ];
        $params = [
            ':organization_id' => $organizationId,
            ':project_public_id' => $projectPublicId,
        ];

        if (!$isModerator) {
            $conditions[] = '(l.status = \'approved\' OR l.proposed_by_user_id = :actor_id)';
            $params[':actor_id'] = $actorId;
        }

        $status = isset($filters['status']) && is_string($filters['status']) ? trim($filters['status']) : '';
        if (in_array($status, ['approved', 'pending', 'rejected'], true)) {
            $conditions[] = 'l.status = :status';
            $params[':status'] = $status;
        }

        $transferKey = isset($filters['transfer_key']) && is_string($filters['transfer_key']) ? trim($filters['transfer_key']) : '';
        if ($transferKey !== '') {
            $conditions[] = 'l.transfer_key = :transfer_key';
            $params[':transfer_key'] = $transferKey;
        }

        $tag = isset($filters['tag']) && is_string($filters['tag']) ? trim($filters['tag']) : '';
        if ($tag !== '') {
            $conditions[] = "l.tags_json LIKE :filter_tag ESCAPE '!'";
            $params[':filter_tag'] = '%"' . $this->escapeLike($tag) . '"%';
        }

        $query = isset($filters['query']) && is_string($filters['query']) ? trim($filters['query']) : '';
        if ($query !== '') {
            $like = '%' . $this->escapeLike($query) . '%';
            $conditions[] = "(l.title LIKE :q1 ESCAPE '!' OR l.situation LIKE :q2 ESCAPE '!'"
                . " OR l.lesson LIKE :q3 ESCAPE '!' OR l.transfer_key LIKE :q4 ESCAPE '!'"
                . " OR l.tags_json LIKE :q5 ESCAPE '!')";
            for ($i = 1; $i <= 5; $i++) {
                $params[':q' . $i] = $like;
            }
        }

        $where = implode(' AND ', $conditions);
        $countStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM project_lessons l WHERE ' . $where
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = 'SELECT l.*, pu.public_id AS proposed_by_user_public_id, pu.full_name AS proposed_by_name,
                       ru.public_id AS reviewed_by_user_public_id, ru.full_name AS reviewed_by_name
                FROM project_lessons l
                LEFT JOIN users pu ON pu.id = l.proposed_by_user_id
                LEFT JOIN users ru ON ru.id = l.reviewed_by_user_id
                WHERE ' . $where . '
                ORDER BY l.updated_at DESC, l.id DESC
                LIMIT :limit OFFSET :offset';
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

    /** @return list<array<string,mixed>> */
    public function listForLifecycle(int $organizationId, string $projectPublicId): array
    {
        if ($organizationId <= 0 || $projectPublicId === '') {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT l.*, pu.public_id AS proposed_by_user_public_id, pu.full_name AS proposed_by_name
             FROM project_lessons l
             LEFT JOIN users pu ON pu.id = l.proposed_by_user_id
             WHERE l.organization_id = :organization_id
               AND l.project_public_id = :project_public_id
               AND l.deleted_at IS NULL
             ORDER BY l.updated_at DESC, l.id DESC
             LIMIT 500'
        );
        $stmt->execute([':organization_id' => $organizationId, ':project_public_id' => $projectPublicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function mergeInto(
        int $organizationId,
        string $duplicatePublicId,
        string $canonicalPublicId,
        int $expectedRowVersion,
        string $now
    ): array {
        if ($organizationId <= 0 || $duplicatePublicId === '' || $canonicalPublicId === '') {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        $stmt = $this->pdo->prepare(
            'UPDATE project_lessons
             SET superseded_by_public_id = :canonical,
                 superseded_at = :now,
                 row_version = row_version + 1,
                 updated_at = :updated_at
             WHERE organization_id = :organization_id
               AND public_id = :duplicate
               AND deleted_at IS NULL
               AND row_version = :expected_row_version
               AND superseded_by_public_id IS NULL'
        );
        $stmt->execute([
            ':canonical' => $canonicalPublicId,
            ':now' => $now,
            ':updated_at' => $now,
            ':organization_id' => $organizationId,
            ':duplicate' => $duplicatePublicId,
            ':expected_row_version' => $expectedRowVersion,
        ]);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByPublicId($organizationId, $duplicatePublicId);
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
            'row' => $this->findByPublicId($organizationId, $duplicatePublicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    /**
     * @param array<string,mixed> $fields validated column => value pairs
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function updateByPublicId(
        int $organizationId,
        string $publicId,
        int $expectedRowVersion,
        array $fields,
        string $updatedAt
    ): array {
        if ($organizationId <= 0 || $publicId === '') {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        if ($fields === []) {
            $current = $this->findByPublicId($organizationId, $publicId);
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
            ':public_id' => $publicId,
            ':expected_row_version' => $expectedRowVersion,
            ':updated_at' => $updatedAt,
        ];
        foreach ($fields as $column => $value) {
            if (!in_array($column, self::UPDATABLE_COLUMNS, true)) {
                throw new InvalidArgumentException('INVALID_LESSON_COLUMN');
            }
            $placeholder = ':set_' . $column;
            $sets[] = $column . ' = ' . $placeholder;
            $params[$placeholder] = $value;
        }
        $sets[] = 'row_version = row_version + 1';
        $sets[] = 'updated_at = :updated_at';
        $sql = 'UPDATE project_lessons SET ' . implode(', ', $sets)
            . ' WHERE organization_id = :organization_id AND public_id = :public_id'
            . ' AND deleted_at IS NULL AND row_version = :expected_row_version';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByPublicId($organizationId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
        }
        return [
            'status' => 'ok',
            'row' => $this->findByPublicId($organizationId, $publicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    public function softDeleteByPublicId(int $organizationId, string $publicId, string $deletedAt): bool
    {
        if ($organizationId <= 0 || $publicId === '') {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE project_lessons
             SET deleted_at = :deleted_at, updated_at = :updated_at, row_version = row_version + 1
             WHERE organization_id = :organization_id AND public_id = :public_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':deleted_at' => $deletedAt,
            ':updated_at' => $deletedAt,
            ':organization_id' => $organizationId,
            ':public_id' => $publicId,
        ]);
        return $stmt->rowCount() > 0;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
