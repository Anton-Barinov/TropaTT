<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use Api\System\Library\Support\LikeEscaper;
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
        ?array $metadata = null
    ): array {
        $existing = $this->get($organizationId, $ownerUserId, $scope, $keyName);
        $metadataJson = $metadata !== null
            ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        if ($existing !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE agent_memory
                 SET value_text = :value_text,
                     value_type = :value_type,
                     metadata_json = :metadata_json,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND organization_id = :organization_id
                   AND owner_user_id = :owner_user_id'
            );
            $stmt->execute([
                ':value_text' => $valueText,
                ':value_type' => $valueType,
                ':metadata_json' => $metadataJson,
                ':updated_at' => gmdate('Y-m-d H:i:s'),
                ':id' => (int)$existing['id'],
                ':organization_id' => $organizationId,
                ':owner_user_id' => $ownerUserId,
            ]);
            return (array)$this->get($organizationId, $ownerUserId, $scope, $keyName);
        }

        $publicId = 'mem_' . bin2hex(random_bytes(8));
        $now = gmdate('Y-m-d H:i:s');
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO agent_memory
                 (public_id, organization_id, owner_user_id, scope, key_name, value_text, value_type, metadata_json, created_at, updated_at)
                 VALUES
                 (:public_id, :organization_id, :owner_user_id, :scope, :key_name, :value_text, :value_type, :metadata_json, :created_at, :updated_at)'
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
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        } catch (PDOException $e) {
            // Concurrent first-writer race on the same owner/scope/key: retry as update.
            if ((string)$e->getCode() !== '23000' && (int)($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            return $this->set($organizationId, $ownerUserId, $scope, $keyName, $valueText, $valueType, $metadata);
        }

        return (array)$this->get($organizationId, $ownerUserId, $scope, $keyName);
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
        $conditions = ['organization_id = :organization_id', 'owner_user_id = :owner_user_id'];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
        ];

        if ($scope !== null && $scope !== '') {
            $conditions[] = 'scope = :scope';
            $params[':scope'] = $scope;
        }
        if ($prefix !== null && $prefix !== '') {
            $conditions[] = "key_name LIKE :prefix ESCAPE '\\'";
            $params[':prefix'] = LikeEscaper::escape($prefix) . '%';
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT public_id, scope, key_name, value_type, metadata_json, created_at, updated_at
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
        $conditions = ['organization_id = :organization_id', 'owner_user_id = :owner_user_id'];
        $params = [
            ':organization_id' => $organizationId,
            ':owner_user_id' => $ownerUserId,
        ];

        if ($scope !== null && $scope !== '' && $scope !== 'all') {
            $conditions[] = 'scope = :scope';
            $params[':scope'] = $scope;
        }

        if ($query !== null && trim($query) !== '') {
            $like = '%' . LikeEscaper::escape(trim($query)) . '%';
            $conditions[] = "(key_name LIKE :q1 ESCAPE '\\' OR value_text LIKE :q2 ESCAPE '\\' OR metadata_json LIKE :q3 ESCAPE '\\')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        if ($entityType !== null && trim($entityType) !== '') {
            $conditions[] = "metadata_json LIKE :ent_type ESCAPE '\\'";
            $params[':ent_type'] = '%' . LikeEscaper::escape('"entity_type":"' . trim($entityType) . '"') . '%';
        }

        if ($entityPublicId !== null && trim($entityPublicId) !== '') {
            $conditions[] = "metadata_json LIKE :ent_id ESCAPE '\\'";
            $params[':ent_id'] = '%' . LikeEscaper::escape('"entity_public_id":"' . trim($entityPublicId) . '"') . '%';
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT public_id, scope, key_name, value_text, value_type, metadata_json, created_at, updated_at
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
        $pattern1 = '%' . LikeEscaper::escape('"entity_type":"' . trim($entityType) . '"') . '%';
        $pattern2 = '%' . LikeEscaper::escape('"entity_public_id":"' . trim($entityPublicId) . '"') . '%';

        $sql = "SELECT public_id, scope, key_name, value_text, value_type, metadata_json, created_at, updated_at
                FROM agent_memory
                WHERE organization_id = :organization_id
                  AND owner_user_id = :owner_user_id
                  AND metadata_json LIKE :p1 ESCAPE '\\'
                  AND metadata_json LIKE :p2 ESCAPE '\\'
                ORDER BY updated_at ASC, id ASC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':organization_id', $organizationId, PDO::PARAM_INT);
        $stmt->bindValue(':owner_user_id', $ownerUserId, PDO::PARAM_INT);
        $stmt->bindValue(':p1', $pattern1);
        $stmt->bindValue(':p2', $pattern2);
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
