<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use PDO;
use PDOException;

final class AgentMemoryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get(int $organizationId, int $ownerUserId, string $scope, string $keyName): ?array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_memory
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND scope = :scope
               AND key_name = :key_name
               AND (expires_at IS NULL OR expires_at > :now_expires)
             LIMIT 1'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':scope' => $scope,
            ':key_name' => $keyName,
            ':now_expires' => gmdate('Y-m-d H:i:s'),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Raw lookup used by set(): an expired row still occupies the unique
     * (organization, owner, scope, key) slot and must be updated in place
     * rather than inserted again.
     */
    private function findForMutation(int $organizationId, int $ownerUserId, string $scope, string $keyName): ?array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_memory
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND scope = :scope
               AND key_name = :key_name
             LIMIT 1'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':scope' => $scope,
            ':key_name' => $keyName,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string,mixed>|null $metadata
     * @return array<string,mixed>
     */
    public function set(
        int $organizationId,
        int $ownerUserId,
        string $scope,
        string $keyName,
        string $valueText,
        string $valueType = 'string',
        ?array $metadata = null,
        ?string $expiresAt = null
    ): array {
        $existing = $this->findForMutation($organizationId, $ownerUserId, $scope, $keyName);
        $metadataJson = $metadata !== null
            ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $now = gmdate('Y-m-d H:i:s');

        if ($existing !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE agent_memory
                 SET value_text = :value_text,
                     value_type = :value_type,
                     metadata_json = :metadata_json,
                     expires_at = :expires_at,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND organization_id = :organization_id
                   AND owner_user_id = :owner_user_id'
            );
            $stmt->execute([
                ':value_text' => $valueText,
                ':value_type' => $valueType,
                ':metadata_json' => $metadataJson,
                ':expires_at' => $expiresAt,
                ':updated_at' => $now,
                ':id' => (int)$existing['id'],
                ':organization_id' => $organizationId,
                ':owner_user_id' => $ownerUserId,
            ]);
            return $this->get($organizationId, $ownerUserId, $scope, $keyName) ?? [];
        }

        $publicId = 'mem_' . bin2hex(random_bytes(8));
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO agent_memory
                 (public_id, organization_id, owner_user_id, scope, key_name, value_text, value_type, metadata_json, expires_at, created_at, updated_at)
                 VALUES
                 (:public_id, :organization_id, :owner_user_id, :scope, :key_name, :value_text, :value_type, :metadata_json, :expires_at, :created_at, :updated_at)'
            );
            $stmt->execute([
                ':public_id' => $publicId,
                ':organization_id' => $organizationId,
                ':owner_user_id' => $ownerUserId,
                ':scope' => $scope,
                ':key_name' => $keyName,
                ':value_text' => $valueText,
                ':value_type' => $valueType,
                ':metadata_json' => $metadataJson,
                ':expires_at' => $expiresAt,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        } catch (PDOException $e) {
            // Concurrent first-writer race on the same owner/scope/key: retry as update.
            if ((string)$e->getCode() !== '23000' && (int)($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            return $this->set($organizationId, $ownerUserId, $scope, $keyName, $valueText, $valueType, $metadata, $expiresAt);
        }

        return $this->get($organizationId, $ownerUserId, $scope, $keyName) ?? [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function list(
        int $organizationId,
        int $ownerUserId,
        ?string $scope = null,
        ?string $prefix = null,
        int $limit = 50,
        int $offset = 0
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return [];
        }
        $conditions = [
            'organization_id = :organization_id',
            'owner_user_id = :owner_user_id',
            '(expires_at IS NULL OR expires_at > :now_expires)',
        ];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':now_expires' => gmdate('Y-m-d H:i:s'),
        ];

        if ($scope !== null && $scope !== '') {
            $conditions[] = 'scope = :scope';
            $params[':scope'] = $scope;
        }
        if ($prefix !== null && $prefix !== '') {
            $conditions[] = "key_name LIKE :prefix ESCAPE '!'";
            $params[':prefix'] = $this->escapeLike($prefix) . '%';
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT public_id, scope, key_name, value_type, metadata_json, expires_at, created_at, updated_at
                FROM agent_memory
                WHERE {$where}
                ORDER BY updated_at DESC, id DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function delete(int $organizationId, int $ownerUserId, string $scope, string $keyName): bool
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'DELETE FROM agent_memory
             WHERE organization_id = :organization_id
               AND owner_user_id = :owner_user_id
               AND scope = :scope
               AND key_name = :key_name'
        );
        $stmt->execute([
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':scope' => $scope,
            ':key_name' => $keyName,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function search(
        int $organizationId,
        int $ownerUserId,
        ?string $query = null,
        ?string $scope = null,
        ?string $entityType = null,
        ?string $entityPublicId = null,
        int $limit = 50,
        int $offset = 0
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return [];
        }
        $conditions = [
            'organization_id = :organization_id',
            'owner_user_id = :owner_user_id',
            '(expires_at IS NULL OR expires_at > :now_expires)',
        ];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
            ':now_expires' => gmdate('Y-m-d H:i:s'),
        ];

        if ($scope !== null && $scope !== '' && $scope !== 'all') {
            $conditions[] = 'scope = :scope';
            $params[':scope'] = $scope;
        }

        if ($query !== null && trim($query) !== '') {
            $like = '%' . $this->escapeLike(trim($query)) . '%';
            $conditions[] = "(key_name LIKE :q1 ESCAPE '!' OR value_text LIKE :q2 ESCAPE '!' OR metadata_json LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        if ($entityType !== null && trim($entityType) !== '') {
            $conditions[] = "metadata_json LIKE :ent_type ESCAPE '!'";
            $params[':ent_type'] = '%' . $this->escapeLike('"entity_type":"' . trim($entityType) . '"') . '%';
        }

        if ($entityPublicId !== null && trim($entityPublicId) !== '') {
            $conditions[] = "metadata_json LIKE :ent_id ESCAPE '!'";
            $params[':ent_id'] = '%' . $this->escapeLike('"entity_public_id":"' . trim($entityPublicId) . '"') . '%';
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT public_id, scope, key_name, value_text, value_type, metadata_json, expires_at, created_at, updated_at
                FROM agent_memory
                WHERE {$where}
                ORDER BY updated_at DESC, id DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function exportGraph(int $organizationId, int $ownerUserId, string $entityType, string $entityPublicId, int $limit = 100): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return [];
        }
        $pattern1 = '%' . $this->escapeLike('"entity_type":"' . trim($entityType) . '"') . '%';
        $pattern2 = '%' . $this->escapeLike('"entity_public_id":"' . trim($entityPublicId) . '"') . '%';

        $sql = "SELECT public_id, scope, key_name, value_text, value_type, metadata_json, expires_at, created_at, updated_at
                FROM agent_memory
                WHERE organization_id = :organization_id
                  AND owner_user_id = :owner_user_id
                  AND (expires_at IS NULL OR expires_at > :now_expires)
                  AND metadata_json LIKE :p1 ESCAPE '!'
                  AND metadata_json LIKE :p2 ESCAPE '!'
                ORDER BY updated_at ASC, id ASC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':organization_id', $organizationId, PDO::PARAM_INT);
        $stmt->bindValue(':owner_user_id', $ownerUserId, PDO::PARAM_INT);
        $stmt->bindValue(':now_expires', gmdate('Y-m-d H:i:s'));
        $stmt->bindValue(':p1', $pattern1);
        $stmt->bindValue(':p2', $pattern2);
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Escape LIKE wildcards using `!` as the explicit escape character. The
     * single-character `ESCAPE '!'` clause works identically on MySQL and
     * SQLite (a backslash literal is not portable across both parsers).
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /** Remove expired memory rows (bounded batch; used opportunistically). */
    public function deleteExpired(string $now, int $limit = 100): int
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT id FROM agent_memory
             WHERE expires_at IS NOT NULL AND expires_at <= :now_expires
             ORDER BY id ASC
             LIMIT :limit'
        );
        $stmt->bindValue(':now_expires', $now);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $ids = array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'id'));
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $delete = $this->pdo->prepare("DELETE FROM agent_memory WHERE id IN ({$placeholders}) AND expires_at IS NOT NULL AND expires_at <= ?");
        $delete->execute([...$ids, $now]);
        return $delete->rowCount();
    }
}
