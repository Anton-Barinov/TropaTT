<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Dead-agent recovery watchdog intended to run inside the existing 1-minute
 * shared-hosting `web/cron.php` tick. Reclaims expired task leases, frees
 * orphaned path claims, records `lease_expired` events, and requeues tasks
 * (or marks them blocked after exceeding max reassignments).
 */
final class AgentSwarmWatchdogService
{
    public const MAX_REASSIGNMENTS = 2;

    private ?bool $hasAgentReassignmentCount = null;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array{expired_leases:int,claims_released:int,requeued:int,blocked:int,events_recorded:int}
     */
    public function sweep(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $stats = [
            'expired_leases' => 0,
            'claims_released' => 0,
            'requeued' => 0,
            'blocked' => 0,
            'events_recorded' => 0,
        ];

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';

        try {
            $stmt = $this->pdo->query(
                "SELECT id, organization_id, resource_key, owner_user_id, agent_id, run_id, generation, expires_at
                 FROM agent_leases
                 WHERE expires_at > 0
                   AND expires_at <= {$nowExpr}
                   AND generation > COALESCE(watchdog_handled_generation, 0)
                   AND resource_key LIKE 'task:%'
                 ORDER BY expires_at ASC
                 LIMIT {$limit}"
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable) {
            return $stats;
        }

        foreach ($rows as $row) {
            $ownTx = !$this->pdo->inTransaction();
            try {
                if ($ownTx) {
                    $this->pdo->beginTransaction();
                }
                $orgId = (int)$row['organization_id'];
                $leaseId = (int)$row['id'];
                $gen = (int)$row['generation'];
                $taskPublicId = substr((string)$row['resource_key'], 5);
                $agentId = (string)$row['agent_id'];
                $ownerId = (int)$row['owner_user_id'];
                $runId = (string)$row['run_id'];

                // Mark handled atomically so parallel cron ticks don't double-process.
                $mark = $this->pdo->prepare(
                    'UPDATE agent_leases SET watchdog_handled_generation = :gen
                     WHERE id = :id AND generation = :gen2 AND COALESCE(watchdog_handled_generation, 0) < :gen3'
                );
                $mark->execute(['gen' => $gen, 'id' => $leaseId, 'gen2' => $gen, 'gen3' => $gen]);
                if ($mark->rowCount() !== 1) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    continue;
                }
                $stats['expired_leases']++;

                // Release path claims tied to this expired lease.
                $delClaims = $this->pdo->prepare(
                    'DELETE FROM agent_source_path_claims
                     WHERE organization_id = :org AND task_public_id = :task AND lease_generation <= :gen'
                );
                $delClaims->execute(['org' => $orgId, 'task' => $taskPublicId, 'gen' => $gen]);
                $stats['claims_released'] += $delClaims->rowCount();

                // Emit lease_expired events only into active or paused swarm runs containing this task.
                $runsStmt = $this->pdo->prepare(
                    "SELECT p.swarm_run_id
                     FROM agent_swarm_participants p
                     JOIN agent_swarm_runs r ON r.organization_id = p.organization_id AND r.swarm_run_id = p.swarm_run_id
                     WHERE p.organization_id = :org AND p.task_public_id = :task AND r.status IN ('active', 'paused')"
                );
                $runsStmt->execute(['org' => $orgId, 'task' => $taskPublicId]);
                $swarmRunIds = $runsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                foreach ($swarmRunIds as $swarmRunId) {
                    $eventId = bin2hex(random_bytes(16));
                    $body = 'Lease expired for task ' . $taskPublicId . ' (agent ' . $agentId . ', gen ' . $gen . ')';
                    $hash = hash('sha256', $eventId . $body);
                    try {
                        $this->pdo->prepare(
                            "INSERT INTO agent_swarm_events
                                (organization_id, swarm_run_id, event_id, operation_id, event_kind, stage, owner_user_id, agent_id, task_public_id, lease_run_id, lease_generation, body, payload_hash, created_at)
                             VALUES (:org, :srun, :eid, :op, 'lease_expired', 'watchdog', :owner, :agent, :task, :lrun, :gen, :body, :hash, {$nowSql})"
                        )->execute([
                            'org' => $orgId, 'srun' => (string)$swarmRunId, 'eid' => $eventId,
                            'op' => 'watchdog_' . $gen, 'owner' => $ownerId, 'agent' => $agentId !== '' ? $agentId : 'watchdog',
                            'task' => $taskPublicId, 'lrun' => $runId !== '' ? $runId : 'watchdog',
                            'gen' => $gen, 'body' => $body, 'hash' => $hash,
                        ]);
                        $this->bumpWatermark($orgId, (string)$swarmRunId);
                        $stats['events_recorded']++;
                    } catch (Throwable) {
                    }
                }

                // Increment reassignment_count and agent_reassignment_count only on open tasks.
                $taskStmt = $this->pdo->prepare(
                    'SELECT t.id, t.assignee_user_id, COALESCE(t.reassignment_count, 0) AS rc,
                            COALESCE((SELECT s2.is_closed FROM statuses s2 WHERE s2.code = t.status_code AND (s2.organization_id = t.organization_id OR s2.organization_id IS NULL) ORDER BY CASE WHEN s2.organization_id = t.organization_id THEN 0 ELSE 1 END LIMIT 1), 0) AS is_closed
                     FROM tasks t
                     WHERE t.organization_id = :org AND t.public_id = :task AND t.deleted_at IS NULL
                     LIMIT 1'
                );
                $taskStmt->execute(['org' => $orgId, 'task' => $taskPublicId]);
                $taskRow = $taskStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($taskRow) && (int)($taskRow['is_closed'] ?? 0) === 0) {
                    $currentAssignee = $taskRow['assignee_user_id'] !== null ? (int)$taskRow['assignee_user_id'] : null;
                    // Never strip a manual reassignment belonging to a different user (A03).
                    if ($currentAssignee !== null && $currentAssignee > 0 && $currentAssignee !== $ownerId) {
                        if ($ownTx && $this->pdo->inTransaction()) {
                            $this->pdo->commit();
                        }
                        continue;
                    }
                    $nextCount = (int)$taskRow['rc'] + 1;
                    $hasAgentRc = $this->hasAgentReassignmentCountColumn();
                    $agentRcClause = $hasAgentRc ? ', agent_reassignment_count = :arc' : '';
                    if ($nextCount <= self::MAX_REASSIGNMENTS) {
                        $updTask = $this->pdo->prepare(
                            "UPDATE tasks SET reassignment_count = :rc{$agentRcClause}, assignee_user_id = NULL, row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE id = :id AND organization_id = :org"
                        );
                        $updTask->bindValue(':rc', $nextCount, PDO::PARAM_INT);
                        if ($hasAgentRc) {
                            $updTask->bindValue(':arc', $nextCount, PDO::PARAM_INT);
                        }
                        $updTask->bindValue(':id', (int)$taskRow['id'], PDO::PARAM_INT);
                        $updTask->bindValue(':org', $orgId, PDO::PARAM_INT);
                        $updTask->execute();
                        $stats['requeued']++;
                    } else {
                        $updTask = $this->pdo->prepare(
                            "UPDATE tasks SET reassignment_count = :rc{$agentRcClause}, needs_human_triage = 1, triage_reason = 'lease_reassignment_limit_reached', row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE id = :id AND organization_id = :org"
                        );
                        $updTask->bindValue(':rc', $nextCount, PDO::PARAM_INT);
                        if ($hasAgentRc) {
                            $updTask->bindValue(':arc', $nextCount, PDO::PARAM_INT);
                        }
                        $updTask->bindValue(':id', (int)$taskRow['id'], PDO::PARAM_INT);
                        $updTask->bindValue(':org', $orgId, PDO::PARAM_INT);
                        $updTask->execute();
                        $stats['blocked']++;
                    }
                }

                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
            } catch (Throwable) {
                try {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                } catch (Throwable) {
                }
            }
        }

        return $stats;
    }

    private function hasAgentReassignmentCountColumn(): bool
    {
        if ($this->hasAgentReassignmentCount !== null) {
            return $this->hasAgentReassignmentCount;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME = 'agent_reassignment_count'");
                return $this->hasAgentReassignmentCount = ((int)($stmt?->fetchColumn() ?? 0) > 0);
            }
            $stmt = $this->pdo->query('PRAGMA table_info(tasks)');
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $col) {
                if (($col['name'] ?? '') === 'agent_reassignment_count') {
                    return $this->hasAgentReassignmentCount = true;
                }
            }
            return $this->hasAgentReassignmentCount = false;
        } catch (Throwable) {
            return $this->hasAgentReassignmentCount = false;
        }
    }

    private function bumpWatermark(int $orgId, string $runId): void
    {
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->pdo->prepare(
                    'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                     VALUES (:org, :run, 0, 1, CURRENT_TIMESTAMP)
                     ON CONFLICT(organization_id, swarm_run_id) DO UPDATE SET state_version = state_version + 1, updated_at = CURRENT_TIMESTAMP'
                )->execute(['org' => $orgId, 'run' => $runId]);
            } else {
                $this->pdo->prepare(
                    'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                     VALUES (:org, :run, 0, 1, UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE state_version = state_version + 1, updated_at = UTC_TIMESTAMP()'
                )->execute(['org' => $orgId, 'run' => $runId]);
            }
        } catch (Throwable) {
        }
    }
}
