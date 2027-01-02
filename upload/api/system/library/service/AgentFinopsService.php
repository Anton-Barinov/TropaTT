<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * FinOps token/cost accounting and circuit breaker for swarm runs.
 * Automatically pauses a run when cost exceeds budget_limit_usd.
 */
final class AgentFinopsService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Pre-flight budget check before executing new work for a swarm run.
     *
     * @return array{ok:bool,exhausted:bool,reason:string,cost_usd:float,budget_limit_usd:?float,status:string}
     */
    public function checkBudget(int $organizationId, string $swarmRunId): array
    {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{32}\z/D', $swarmRunId)) {
            return ['ok' => false, 'exhausted' => true, 'reason' => 'INVALID_ARGUMENT', 'cost_usd' => 0.0, 'budget_limit_usd' => null, 'status' => ''];
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT cost_usd, budget_limit_usd, status FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run'
            );
            $stmt->execute(['org' => $organizationId, 'run' => $swarmRunId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['ok' => false, 'exhausted' => true, 'reason' => 'SWARM_RUN_NOT_FOUND', 'cost_usd' => 0.0, 'budget_limit_usd' => null, 'status' => ''];
            }
            $cost = (float)($row['cost_usd'] ?? 0.0);
            $budget = $row['budget_limit_usd'] !== null ? (float)$row['budget_limit_usd'] : null;
            $status = (string)($row['status'] ?? '');
            $exhausted = $budget !== null && $budget > 0 && $cost >= $budget;
            return [
                'ok' => !$exhausted,
                'exhausted' => $exhausted,
                'reason' => $exhausted ? 'BUDGET_LIMIT_EXCEEDED' : '',
                'cost_usd' => $cost,
                'budget_limit_usd' => $budget,
                'status' => $status,
            ];
        } catch (Throwable) {
            return ['ok' => false, 'exhausted' => true, 'reason' => 'STORAGE_UNAVAILABLE', 'cost_usd' => 0.0, 'budget_limit_usd' => null, 'status' => ''];
        }
    }

    /**
     * @return array{ok:bool,tripped?:bool,reason?:string,tokens_in?:int,tokens_out?:int,cost_usd?:float}
     */
    public function recordUsage(
        int $organizationId,
        string $swarmRunId,
        int $tokensIn,
        int $tokensOut,
        float $costUsd
    ): array {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{32}\z/D', $swarmRunId)) {
            return ['ok' => false, 'reason' => 'INVALID_ARGUMENT'];
        }
        $tokensIn = max(0, $tokensIn);
        $tokensOut = max(0, $tokensOut);
        $costUsd = max(0.0, $costUsd);

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ownTx = !$this->pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }
            $this->pdo->prepare(
                'UPDATE agent_swarm_runs
                 SET tokens_in = tokens_in + :ti,
                     tokens_out = tokens_out + :to,
                     cost_usd = cost_usd + :cost
                 WHERE organization_id = :org AND swarm_run_id = :run'
            )->execute([
                'ti' => $tokensIn,
                'to' => $tokensOut,
                'cost' => $costUsd,
                'org' => $organizationId,
                'run' => $swarmRunId,
            ]);

            $sql = 'SELECT tokens_in, tokens_out, cost_usd, budget_limit_usd, status FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run';
            if ($driver === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['org' => $organizationId, 'run' => $swarmRunId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'SWARM_RUN_NOT_FOUND'];
            }

            $totalCost = (float)($row['cost_usd'] ?? 0.0);
            $budget = $row['budget_limit_usd'] !== null ? (float)$row['budget_limit_usd'] : null;
            $tripped = false;
            $reason = '';

            if ($budget !== null && $budget > 0 && $totalCost >= $budget && (string)$row['status'] === 'active') {
                $this->pdo->prepare(
                    "UPDATE agent_swarm_runs SET status = 'paused', summary = :summary WHERE organization_id = :org AND swarm_run_id = :run"
                )->execute([
                    'summary' => sprintf('Circuit breaker tripped: cost %.4f USD exceeded budget %.4f USD.', $totalCost, $budget),
                    'org' => $organizationId,
                    'run' => $swarmRunId,
                ]);
                $this->bumpWatermark($organizationId, $swarmRunId);
                $tripped = true;
                $reason = 'BUDGET_LIMIT_EXCEEDED';
            }

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return [
                'ok' => true,
                'tripped' => $tripped,
                'reason' => $reason,
                'tokens_in' => (int)($row['tokens_in'] ?? 0),
                'tokens_out' => (int)($row['tokens_out'] ?? 0),
                'cost_usd' => $totalCost,
            ];
        } catch (Throwable) {
            try {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return ['ok' => false, 'reason' => 'STORAGE_UNAVAILABLE'];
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
