<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Lightweight registry and heartbeat tracker for agents connected to a workspace.
 */
final class AgentRosterService
{
    public const ONLINE_THRESHOLD_SECONDS = 300;

    public function __construct(private readonly PDO $pdo) {}

    /** @param list<string> $capabilities */
    public function heartbeat(
        int $organizationId,
        int $userId,
        string $agentId,
        ?string $model = null,
        array $capabilities = [],
        int $maxParallelTasks = 1
    ): bool {
        if ($organizationId < 1 || $userId < 1 || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $agentId)) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $model = $model !== null ? mb_substr(trim($model), 0, 96) : null;
        $capJson = json_encode(array_values(array_slice(array_filter($capabilities, 'is_string'), 0, 32)), JSON_UNESCAPED_SLASHES);
        $maxParallelTasks = max(1, min(32, $maxParallelTasks));
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        try {
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO agent_roster (public_id, organization_id, user_id, agent_id, model, capabilities_json, max_parallel_tasks, last_heartbeat_at, status)
                     VALUES (:pid, :org, :uid, :agent, :model, :caps, :max_p, :hb, 'online')
                     ON DUPLICATE KEY UPDATE
                         user_id = VALUES(user_id),
                         model = COALESCE(VALUES(model), model),
                         capabilities_json = COALESCE(VALUES(capabilities_json), capabilities_json),
                         max_parallel_tasks = VALUES(max_parallel_tasks),
                         last_heartbeat_at = VALUES(last_heartbeat_at),
                         status = 'online'"
                );
            } else {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO agent_roster (public_id, organization_id, user_id, agent_id, model, capabilities_json, max_parallel_tasks, last_heartbeat_at, status)
                     VALUES (:pid, :org, :uid, :agent, :model, :caps, :max_p, :hb, 'online')
                     ON CONFLICT(organization_id, agent_id) DO UPDATE SET
                         user_id = excluded.user_id,
                         model = COALESCE(excluded.model, model),
                         capabilities_json = COALESCE(excluded.capabilities_json, capabilities_json),
                         max_parallel_tasks = excluded.max_parallel_tasks,
                         last_heartbeat_at = excluded.last_heartbeat_at,
                         status = 'online'"
                );
            }
            $stmt->execute([
                'pid' => 'agt_' . bin2hex(random_bytes(10)),
                'org' => $organizationId,
                'uid' => $userId,
                'agent' => $agentId,
                'model' => $model,
                'caps' => is_string($capJson) ? $capJson : '[]',
                'max_p' => $maxParallelTasks,
                'hb' => $now,
            ]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function deregister(int $organizationId, int $userId, string $agentId): bool
    {
        if ($organizationId < 1 || $userId < 1 || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $agentId)) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE agent_roster
                 SET status = 'offline'
                 WHERE organization_id = :org AND user_id = :uid AND agent_id = :agent"
            );
            $stmt->execute(['org' => $organizationId, 'uid' => $userId, 'agent' => $agentId]);
            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<array<string,mixed>> */
    public function list(int $organizationId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $cutoff = gmdate('Y-m-d H:i:s', time() - self::ONLINE_THRESHOLD_SECONDS);
        try {
            $stmt = $this->pdo->prepare(
                'SELECT public_id, user_id, agent_id, model, capabilities_json, max_parallel_tasks, last_heartbeat_at, status
                 FROM agent_roster
                 WHERE organization_id = :org
                 ORDER BY last_heartbeat_at DESC
                 LIMIT ' . $limit
            );
            $stmt->execute(['org' => $organizationId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return array_map(static function (array $row) use ($cutoff): array {
                $row['is_online'] = (string)($row['last_heartbeat_at'] ?? '') >= $cutoff;
                $caps = json_decode((string)($row['capabilities_json'] ?? '[]'), true);
                $row['capabilities'] = is_array($caps) ? $caps : [];
                return $row;
            }, $rows);
        } catch (Throwable) {
            return [];
        }
    }
}
