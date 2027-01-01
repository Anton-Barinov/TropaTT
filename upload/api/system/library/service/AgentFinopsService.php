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
}
