<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use PDO;
use Throwable;

/**
 * Bounded retention / memory decay pass suitable for 1-minute shared-hosting cron.
 * Cleans stale zero-success experiences and old terminal swarm event logs.
 */
final class AgentMemoryDecayService
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{expired_memory:int,pruned_events:int} */
    public function run(int $limit = 100, int $eventRetentionDays = 90): array
    {
        $limit = max(1, min(500, $limit));
        $eventRetentionDays = max(7, min(365, $eventRetentionDays));
        $stats = ['expired_memory' => 0, 'pruned_events' => 0];
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $now = gmdate('Y-m-d H:i:s');
        $eventCutoff = gmdate('Y-m-d H:i:s', time() - ($eventRetentionDays * 86400));

        try {
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('DELETE FROM agent_memory WHERE expires_at IS NOT NULL AND expires_at <= :now LIMIT ' . $limit);
            } else {
                $stmt = $this->pdo->prepare('DELETE FROM agent_memory WHERE expires_at IS NOT NULL AND expires_at <= :now');
            }
            $stmt->execute(['now' => $now]);
            $stats['expired_memory'] = $stmt->rowCount();
        } catch (Throwable) {
        }

        try {
            if ($driver === 'mysql') {
                // MySQL/MariaDB disallow LIMIT in multi-table DELETE ... JOIN (error 1064).
                // Select bounded IDs first, then delete by primary key.
                $sel = $this->pdo->prepare(
                    "SELECT e.id, e.organization_id, e.swarm_run_id
                     FROM agent_swarm_events e
                     JOIN agent_swarm_runs r ON r.organization_id = e.organization_id AND r.swarm_run_id = e.swarm_run_id
                     WHERE r.status IN ('completed', 'cancelled') AND e.created_at < :cutoff
                     ORDER BY e.id ASC
                     LIMIT " . $limit
                );
                $sel->execute(['cutoff' => $eventCutoff]);
                $rows = $sel->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $ids = array_map(static fn(array $r): int => (int)($r['id'] ?? 0), $rows);
                if ($ids !== []) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $del = $this->pdo->prepare("DELETE FROM agent_swarm_events WHERE id IN ({$ph})");
                    $del->execute($ids);
                    $stats['pruned_events'] = $del->rowCount();
                    // Invalidate ETags for affected runs after pruning history (A09).
                    $affected = [];
                    foreach ($rows as $r) {
                        $affected[(int)$r['organization_id'] . '|' . (string)$r['swarm_run_id']] = [(int)$r['organization_id'], (string)$r['swarm_run_id']];
                    }
                    foreach ($affected as [$aOrg, $aRun]) {
                        try {
                            $this->pdo->prepare(
                                'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                                 VALUES (:org, :run, 0, 1, UTC_TIMESTAMP())
                                 ON DUPLICATE KEY UPDATE state_version = state_version + 1, updated_at = UTC_TIMESTAMP()'
                            )->execute(['org' => $aOrg, 'run' => $aRun]);
                        } catch (Throwable) {
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            AppLog::error('[AgentMemoryDecay] prune events failed: ' . $e->getMessage());
        }

        return $stats;
    }
}
