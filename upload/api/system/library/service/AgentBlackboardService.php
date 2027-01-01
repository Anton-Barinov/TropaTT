<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use RuntimeException;

/**
 * Multi-tier blackboard memory for swarm runs and projects backed by `agent_memory`.
 * - `private`: remains strictly isolated in AgentMemoryService
 * - `swarm_run`: shared by participants/creator of the run with mandatory TTL (default 7 days)
 * - `project`: shared within the organization's project scope
 */
final class AgentBlackboardService
{
    public const DEFAULT_SWARM_TTL_SECONDS = 604800; // 7 days
    public const MAX_SWARM_TTL_SECONDS = 604800;
    public const MAX_PROJECT_TTL_SECONDS = 2592000; // 30 days
    public const MAX_VALUE_BYTES = 262144;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array<string,mixed>
     */
    public function put(
        int $organizationId,
        int $actorId,
        string $visibility,
        string $targetId,
        string $scope,
        string $key,
        mixed $value,
        ?int $ttlSeconds = null
    ): array {
        if ($organizationId < 1 || $actorId < 1) {
            return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
        }
        $visibility = strtolower(trim($visibility));
        if (!in_array($visibility, ['swarm_run', 'project'], true)) {
            return ['error' => 'BLACKBOARD_INVALID_VISIBILITY'];
        }
        $scope = trim($scope) !== '' ? trim($scope) : 'blackboard';
        $key = trim($key);
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,63}\z/', $scope) || $key === '' || strlen($key) > 190) {
            return ['error' => 'BLACKBOARD_INVALID_KEY'];
        }

        if ($visibility === 'swarm_run') {
            if (!$this->canAccessSwarmRun($organizationId, $actorId, $targetId)) {
                return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
            }
            $ttl = $ttlSeconds !== null ? max(60, min(self::MAX_SWARM_TTL_SECONDS, $ttlSeconds)) : self::DEFAULT_SWARM_TTL_SECONDS;
            $swarmRunId = $targetId;
            $projectPublicId = null;
        } else {
            if (!$this->canAccessProject($organizationId, $targetId)) {
                return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
            }
            $ttl = $ttlSeconds !== null ? max(60, min(self::MAX_PROJECT_TTL_SECONDS, $ttlSeconds)) : null;
            $swarmRunId = null;
            $projectPublicId = $targetId;
        }

        $valueType = 'string';
        if (is_array($value) || is_object($value)) {
            $valueType = 'json';
            $valueText = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($valueText)) {
                return ['error' => 'BLACKBOARD_VALUE_INVALID'];
            }
        } elseif (is_bool($value)) {
            $valueType = 'bool';
            $valueText = $value ? '1' : '0';
        } elseif (is_int($value) || is_float($value)) {
            $valueType = 'number';
            $valueText = (string)$value;
        } else {
            $valueText = (string)($value ?? '');
        }
        if (strlen($valueText) > self::MAX_VALUE_BYTES) {
            return ['error' => 'BLACKBOARD_VALUE_TOO_LARGE'];
        }

        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = $ttl !== null ? gmdate('Y-m-d H:i:s', time() + $ttl) : null;
        $publicId = 'mem_' . bin2hex(random_bytes(10));

        $whereTarget = $visibility === 'swarm_run'
            ? 'swarm_run_id = :target'
            : 'project_public_id = :target';
        $find = $this->pdo->prepare(
            "SELECT id, public_id FROM agent_memory
             WHERE organization_id = :org AND visibility = :vis AND {$whereTarget}
               AND scope = :scope AND key_name = :key
             LIMIT 1"
        );
        $find->execute(['org' => $organizationId, 'vis' => $visibility, 'target' => $targetId, 'scope' => $scope, 'key' => $key]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $this->pdo->prepare(
                'UPDATE agent_memory
                 SET value_text = :val, value_type = :vtype, expires_at = :exp, updated_at = :now
                 WHERE id = :id'
            )->execute([
                'val' => $valueText, 'vtype' => $valueType, 'exp' => $expiresAt, 'now' => $now, 'id' => (int)$existing['id'],
            ]);
            $publicId = (string)$existing['public_id'];
        } else {
            $this->pdo->prepare(
                'INSERT INTO agent_memory
                    (public_id, organization_id, owner_user_id, scope, visibility, swarm_run_id, project_public_id, key_name, value_text, value_type, expires_at, created_at, updated_at)
                 VALUES (:pid, :org, :owner, :scope, :vis, :srun, :proj, :key, :val, :vtype, :exp, :created, :updated)'
            )->execute([
                'pid' => $publicId, 'org' => $organizationId, 'owner' => $actorId,
                'scope' => $scope, 'vis' => $visibility, 'srun' => $swarmRunId, 'proj' => $projectPublicId,
                'key' => $key, 'val' => $valueText, 'vtype' => $valueType, 'exp' => $expiresAt,
                'created' => $now, 'updated' => $now,
            ]);
        }

        return [
            'ok' => true,
            'public_id' => $publicId,
            'visibility' => $visibility,
            'scope' => $scope,
            'key' => $key,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function list(int $organizationId, int $actorId, string $visibility, string $targetId, ?string $scope = null, int $limit = 50): array
    {
        if ($organizationId < 1 || $actorId < 1) {
            return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
        }
        $visibility = strtolower(trim($visibility));
        if ($visibility === 'swarm_run') {
            if (!$this->canAccessSwarmRun($organizationId, $actorId, $targetId)) {
                return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
            }
            $whereTarget = 'swarm_run_id = :target';
        } elseif ($visibility === 'project') {
            if (!$this->canAccessProject($organizationId, $targetId)) {
                return ['error' => 'BLACKBOARD_ACCESS_DENIED'];
            }
            $whereTarget = 'project_public_id = :target';
        } else {
            return ['error' => 'BLACKBOARD_INVALID_VISIBILITY'];
        }

        $limit = max(1, min(100, $limit));
        $now = gmdate('Y-m-d H:i:s');
        $params = ['org' => $organizationId, 'vis' => $visibility, 'target' => $targetId, 'now' => $now];
        $scopeSql = '';
        if ($scope !== null && trim($scope) !== '') {
            $scopeSql = ' AND scope = :scope';
            $params['scope'] = trim($scope);
        }

        $stmt = $this->pdo->prepare(
            "SELECT public_id, scope, visibility, swarm_run_id, project_public_id, key_name, value_text, value_type, expires_at, updated_at
             FROM agent_memory
             WHERE organization_id = :org AND visibility = :vis AND {$whereTarget}{$scopeSql}
               AND (expires_at IS NULL OR expires_at > :now)
             ORDER BY updated_at DESC
             LIMIT {$limit}"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = [];
        foreach ($rows as $row) {
            $type = (string)($row['value_type'] ?? 'string');
            $raw = (string)($row['value_text'] ?? '');
            $val = match ($type) {
                'json' => json_decode($raw, true) ?? $raw,
                'bool' => $raw === '1',
                'number' => is_numeric($raw) ? (str_contains($raw, '.') ? (float)$raw : (int)$raw) : $raw,
                default => $raw,
            };
            $items[] = [
                'public_id' => (string)$row['public_id'],
                'scope' => (string)$row['scope'],
                'key' => (string)$row['key_name'],
                'value' => $val,
                'visibility' => (string)$row['visibility'],
                'expires_at' => $row['expires_at'] ?? null,
                'updated_at' => (string)$row['updated_at'],
            ];
        }
        return ['items' => $items, 'count' => count($items)];
    }

    private function canAccessSwarmRun(int $orgId, int $actorId, string $runId): bool
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId)) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM agent_swarm_runs r
                 WHERE r.organization_id = :org AND r.swarm_run_id = :run
                   AND (r.created_by_user_id = :actor
                        OR EXISTS (
                            SELECT 1 FROM agent_swarm_participants p
                            JOIN tasks t ON t.public_id = p.task_public_id AND t.organization_id = p.organization_id
                            WHERE p.organization_id = r.organization_id AND p.swarm_run_id = r.swarm_run_id
                              AND t.deleted_at IS NULL
                              AND (t.assignee_user_id = :pa OR p.participant_user_id = :da)
                        ))
                 LIMIT 1'
            );
            $stmt->execute(['org' => $orgId, 'run' => $runId, 'actor' => $actorId, 'pa' => $actorId, 'da' => $actorId]);
            return $stmt->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    private function canAccessProject(int $orgId, string $projectPublicId): bool
    {
        if ($projectPublicId === '' || strlen($projectPublicId) > 64) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT 1 FROM projects WHERE organization_id = :org AND public_id = :pid AND deleted_at IS NULL LIMIT 1');
            $stmt->execute(['org' => $orgId, 'pid' => $projectPublicId]);
            return $stmt->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
