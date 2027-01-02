<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Anti-Loop / Thrashing Detector: tracks review bounces, lease reassignments,
 * and repeated identical failure hashes on tasks. When a threshold is reached,
 * marks `needs_human_triage = 1` so `crm_agent_queue` stops handing the task out.
 */
final class AgentAntiLoopService
{
    public const DEFAULT_MAX_BOUNCES = 3;
    public const DEFAULT_MAX_REASSIGNMENTS = 2;
    public const DEFAULT_MAX_CONSECUTIVE_FAILURES = 3;

    public function __construct(private readonly PDO $pdo) {}

    /** @return array{tripped:bool,count:int,reason:?string} */
    public function recordBounce(int $organizationId, int $taskId, int $threshold = self::DEFAULT_MAX_BOUNCES): array
    {
        return $this->incrementCounter($organizationId, $taskId, 'agent_bounce_count', $threshold, 'review_bounce_limit_reached');
    }

    /** @return array{tripped:bool,count:int,reason:?string} */
    public function recordReassignment(int $organizationId, int $taskId, int $threshold = self::DEFAULT_MAX_REASSIGNMENTS): array
    {
        return $this->incrementCounter($organizationId, $taskId, 'agent_reassignment_count', $threshold, 'lease_reassignment_limit_reached');
    }

    /** @return array{tripped:bool,count:int,reason:?string} */
    public function recordFailure(int $organizationId, int $taskId, string $errorSignature, int $threshold = self::DEFAULT_MAX_CONSECUTIVE_FAILURES): array
    {
        $hash = hash('sha256', trim($errorSignature));
        $stmt = $this->pdo->prepare('SELECT agent_last_failure_hash, COALESCE(agent_consecutive_failures, 0) AS cnt FROM tasks WHERE id = :id AND organization_id = :org LIMIT 1');
        $stmt->execute(['id' => $taskId, 'org' => $organizationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['tripped' => false, 'count' => 0, 'reason' => null];
        }
        $nextCount = hash_equals((string)($row['agent_last_failure_hash'] ?? ''), $hash)
            ? ((int)$row['cnt'] + 1)
            : 1;
        $tripped = $nextCount >= max(1, $threshold);
        $reason = $tripped ? 'repeated_failure_limit_reached' : null;
        $upd = $this->pdo->prepare(
            'UPDATE tasks SET agent_last_failure_hash = :h, agent_consecutive_failures = :cnt, needs_human_triage = CASE WHEN :tripped = 1 THEN 1 ELSE needs_human_triage END, triage_reason = CASE WHEN :tripped2 = 1 THEN :reason ELSE triage_reason END WHERE id = :id AND organization_id = :org'
        );
        $upd->bindValue(':h', $hash, PDO::PARAM_STR);
        $upd->bindValue(':cnt', $nextCount, PDO::PARAM_INT);
        $upd->bindValue(':tripped', $tripped ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':tripped2', $tripped ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':reason', $reason, $reason === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $upd->bindValue(':id', $taskId, PDO::PARAM_INT);
        $upd->bindValue(':org', $organizationId, PDO::PARAM_INT);
        $upd->execute();
        return ['tripped' => $tripped, 'count' => $nextCount, 'reason' => $reason];
    }

    /** @return array<string,mixed> */
    public function getState(int $organizationId, string $taskPublicId): array
    {
        $taskPublicId = trim($taskPublicId);
        if ($organizationId < 1 || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            return ['ok' => false, 'error' => 'ANTILOOP_INVALID_TASK'];
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT public_id,
                        COALESCE(agent_bounce_count, 0) AS bounce_count,
                        COALESCE(agent_reassignment_count, 0) AS reassignment_count,
                        COALESCE(agent_consecutive_failures, 0) AS consecutive_failures,
                        COALESCE(needs_human_triage, 0) AS needs_human_triage,
                        triage_reason
                 FROM tasks
                 WHERE organization_id = :org AND public_id = :pid AND deleted_at IS NULL
                 LIMIT 1'
            );
            $stmt->execute(['org' => $organizationId, 'pid' => $taskPublicId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['ok' => false, 'error' => 'TASK_NOT_FOUND'];
            }
            return [
                'ok' => true,
                'task_public_id' => (string)$row['public_id'],
                'bounce_count' => (int)$row['bounce_count'],
                'reassignment_count' => (int)$row['reassignment_count'],
                'consecutive_failures' => (int)$row['consecutive_failures'],
                'needs_human_triage' => ((int)$row['needs_human_triage']) === 1,
                'triage_reason' => $row['triage_reason'] ?? null,
            ];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'ANTILOOP_UNAVAILABLE'];
        }
    }

    public function resetTriage(int $organizationId, int $taskId): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE tasks
                 SET agent_bounce_count = 0,
                     agent_reassignment_count = 0,
                     reassignment_count = 0,
                     agent_consecutive_failures = 0,
                     agent_last_failure_hash = NULL,
                     needs_human_triage = 0,
                     triage_reason = NULL
                 WHERE id = :id AND organization_id = :org'
            );
            $stmt->execute(['id' => $taskId, 'org' => $organizationId]);
            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            try {
                $stmt = $this->pdo->prepare(
                    'UPDATE tasks
                     SET agent_bounce_count = 0,
                         agent_reassignment_count = 0,
                         agent_consecutive_failures = 0,
                         agent_last_failure_hash = NULL,
                         needs_human_triage = 0,
                         triage_reason = NULL
                     WHERE id = :id AND organization_id = :org'
                );
                $stmt->execute(['id' => $taskId, 'org' => $organizationId]);
                return $stmt->rowCount() > 0;
            } catch (Throwable) {
                return false;
            }
        }
    }

    /** @return array{tripped:bool,count:int,reason:?string} */
    private function incrementCounter(int $organizationId, int $taskId, string $column, int $threshold, string $reasonText): array
    {
        if (!in_array($column, ['agent_bounce_count', 'agent_reassignment_count'], true)) {
            return ['tripped' => false, 'count' => 0, 'reason' => null];
        }
        $stmt = $this->pdo->prepare("SELECT COALESCE({$column}, 0) AS cnt FROM tasks WHERE id = :id AND organization_id = :org LIMIT 1");
        $stmt->execute(['id' => $taskId, 'org' => $organizationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['tripped' => false, 'count' => 0, 'reason' => null];
        }
        $nextCount = (int)$row['cnt'] + 1;
        $tripped = $nextCount >= max(1, $threshold);
        $reason = $tripped ? $reasonText : null;
        $upd = $this->pdo->prepare(
            "UPDATE tasks
             SET {$column} = :cnt,
                 needs_human_triage = CASE WHEN :tripped = 1 THEN 1 ELSE needs_human_triage END,
                 triage_reason = CASE WHEN :tripped2 = 1 THEN :reason ELSE triage_reason END
             WHERE id = :id AND organization_id = :org"
        );
        $upd->bindValue(':cnt', $nextCount, PDO::PARAM_INT);
        $upd->bindValue(':tripped', $tripped ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':tripped2', $tripped ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':reason', $reason, $reason === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $upd->bindValue(':id', $taskId, PDO::PARAM_INT);
        $upd->bindValue(':org', $organizationId, PDO::PARAM_INT);
        $upd->execute();
        return ['tripped' => $tripped, 'count' => $nextCount, 'reason' => $reason];
    }
}
