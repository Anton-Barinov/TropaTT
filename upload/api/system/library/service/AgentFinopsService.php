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

    /**
     * Atomically reserve estimated USD cost before executing a paid step (A16).
     * Uses integer micro-USD arithmetic to avoid float rounding drift.
     *
     * @return array<string,mixed>
     */
    public function reserve(int $organizationId, string $swarmRunId, string $operationId, float $amountUsd): array
    {
        if ($organizationId < 1
            || !preg_match('/\A[a-f0-9]{32}\z/D', $swarmRunId)
            || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $operationId)
            || $amountUsd < 0.0) {
            return ['ok' => false, 'reason' => 'INVALID_ARGUMENT'];
        }
        $amountMicro = (int)round($amountUsd * 1_000_000);
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ownTx = !$this->pdo->inTransaction();
        $now = gmdate('Y-m-d H:i:s');
        try {
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }
            $sql = 'SELECT cost_usd, budget_limit_usd, status FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run';
            if ($driver === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['org' => $organizationId, 'run' => $swarmRunId]);
            $run = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($run)) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'SWARM_RUN_NOT_FOUND'];
            }
            if (in_array((string)($run['status'] ?? ''), ['completed', 'cancelled'], true)) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'SWARM_RUN_CLOSED'];
            }

            $existingStmt = $this->pdo->prepare(
                'SELECT amount_usd, settled_usd, state FROM agent_budget_reservations
                 WHERE organization_id = :org AND swarm_run_id = :run AND operation_id = :op'
            );
            $existingStmt->execute(['org' => $organizationId, 'run' => $swarmRunId, 'op' => $operationId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($existing)) {
                $existingMicro = (int)round(((float)$existing['amount_usd']) * 1_000_000);
                if ($existingMicro !== $amountMicro) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'reason' => 'BUDGET_OPERATION_CONFLICT'];
                }
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
                return [
                    'ok' => true,
                    'replayed' => true,
                    'state' => (string)$existing['state'],
                    'amount_usd' => $existingMicro / 1_000_000,
                ];
            }

            $spentMicro = (int)round(((float)($run['cost_usd'] ?? 0.0)) * 1_000_000);
            $resStmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(amount_usd), 0) FROM agent_budget_reservations
                 WHERE organization_id = :org AND swarm_run_id = :run AND state = 'reserved'"
            );
            $resStmt->execute(['org' => $organizationId, 'run' => $swarmRunId]);
            $reservedMicro = (int)round(((float)$resStmt->fetchColumn()) * 1_000_000);

            $budgetMicro = $run['budget_limit_usd'] !== null
                ? (int)round(((float)$run['budget_limit_usd']) * 1_000_000)
                : null;
            if ($budgetMicro !== null) {
                $availableMicro = $budgetMicro - $spentMicro - $reservedMicro;
                if ($budgetMicro === 0 || $amountMicro > $availableMicro) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return [
                        'ok' => false,
                        'reason' => 'BUDGET_LIMIT_EXCEEDED',
                        'available_usd' => max(0, $availableMicro) / 1_000_000,
                        'reserved_usd' => $reservedMicro / 1_000_000,
                        'spent_usd' => $spentMicro / 1_000_000,
                    ];
                }
            }

            $this->pdo->prepare(
                "INSERT INTO agent_budget_reservations (organization_id, swarm_run_id, operation_id, amount_usd, state, created_at, updated_at)
                 VALUES (:org, :run, :op, :amt, 'reserved', :now1, :now2)"
            )->execute([
                'org' => $organizationId,
                'run' => $swarmRunId,
                'op' => $operationId,
                'amt' => number_format($amountMicro / 1_000_000, 6, '.', ''),
                'now1' => $now,
                'now2' => $now,
            ]);
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            $newReservedMicro = $reservedMicro + $amountMicro;
            return [
                'ok' => true,
                'replayed' => false,
                'state' => 'reserved',
                'amount_usd' => $amountMicro / 1_000_000,
                'reserved_usd' => $newReservedMicro / 1_000_000,
                'available_usd' => $budgetMicro !== null ? max(0, $budgetMicro - $spentMicro - $newReservedMicro) / 1_000_000 : null,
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

    /**
     * Settle an existing budget reservation with actual USD cost (A16).
     *
     * @return array<string,mixed>
     */
    public function settle(int $organizationId, string $swarmRunId, string $operationId, float $actualUsd): array
    {
        if ($organizationId < 1
            || !preg_match('/\A[a-f0-9]{32}\z/D', $swarmRunId)
            || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $operationId)
            || $actualUsd < 0.0) {
            return ['ok' => false, 'reason' => 'INVALID_ARGUMENT'];
        }
        $actualMicro = (int)round($actualUsd * 1_000_000);
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ownTx = !$this->pdo->inTransaction();
        $now = gmdate('Y-m-d H:i:s');
        try {
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }
            $sql = 'SELECT cost_usd, budget_limit_usd, status FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run';
            if ($driver === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $runStmt = $this->pdo->prepare($sql);
            $runStmt->execute(['org' => $organizationId, 'run' => $swarmRunId]);
            $run = $runStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($run)) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'SWARM_RUN_NOT_FOUND'];
            }

            $resSql = 'SELECT amount_usd, settled_usd, state FROM agent_budget_reservations WHERE organization_id = :org AND swarm_run_id = :run AND operation_id = :op';
            if ($driver === 'mysql') {
                $resSql .= ' FOR UPDATE';
            }
            $resStmt = $this->pdo->prepare($resSql);
            $resStmt->execute(['org' => $organizationId, 'run' => $swarmRunId, 'op' => $operationId]);
            $res = $resStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($res)) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'RESERVATION_NOT_FOUND'];
            }
            if ((string)$res['state'] === 'settled') {
                $prevMicro = (int)round(((float)($res['settled_usd'] ?? 0.0)) * 1_000_000);
                if ($prevMicro !== $actualMicro) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'reason' => 'BUDGET_OPERATION_CONFLICT'];
                }
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
                return ['ok' => true, 'replayed' => true, 'state' => 'settled', 'settled_usd' => $prevMicro / 1_000_000];
            }
            if ((string)$res['state'] !== 'reserved') {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'reason' => 'RESERVATION_ALREADY_RELEASED'];
            }

            $actualFormatted = number_format($actualMicro / 1_000_000, 6, '.', '');
            $this->pdo->prepare(
                "UPDATE agent_budget_reservations SET state = 'settled', settled_usd = :settled, updated_at = :now
                 WHERE organization_id = :org AND swarm_run_id = :run AND operation_id = :op"
            )->execute(['settled' => $actualFormatted, 'now' => $now, 'org' => $organizationId, 'run' => $swarmRunId, 'op' => $operationId]);

            $this->pdo->prepare(
                'UPDATE agent_swarm_runs SET cost_usd = cost_usd + :cost WHERE organization_id = :org AND swarm_run_id = :run'
            )->execute(['cost' => $actualFormatted, 'org' => $organizationId, 'run' => $swarmRunId]);

            $newSpentMicro = (int)round(((float)($run['cost_usd'] ?? 0.0)) * 1_000_000) + $actualMicro;
            $budgetMicro = $run['budget_limit_usd'] !== null ? (int)round(((float)$run['budget_limit_usd']) * 1_000_000) : null;
            $tripped = false;
            if ($budgetMicro !== null && $budgetMicro > 0 && $newSpentMicro >= $budgetMicro && (string)($run['status'] ?? '') === 'active') {
                $this->pdo->prepare(
                    "UPDATE agent_swarm_runs SET status = 'paused', summary = :summary WHERE organization_id = :org AND swarm_run_id = :run"
                )->execute([
                    'summary' => sprintf('Circuit breaker tripped: cost %.4f USD exceeded budget %.4f USD.', $newSpentMicro / 1_000_000, $budgetMicro / 1_000_000),
                    'org' => $organizationId,
                    'run' => $swarmRunId,
                ]);
                $this->bumpWatermark($organizationId, $swarmRunId);
                $tripped = true;
            }
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return [
                'ok' => true,
                'replayed' => false,
                'state' => 'settled',
                'settled_usd' => $actualMicro / 1_000_000,
                'cost_usd' => $newSpentMicro / 1_000_000,
                'tripped' => $tripped,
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

    /**
     * Release an unused budget reservation without charging the run (A16).
     *
     * @return array<string,mixed>
     */
    public function release(int $organizationId, string $swarmRunId, string $operationId): array
    {
        if ($organizationId < 1
            || !preg_match('/\A[a-f0-9]{32}\z/D', $swarmRunId)
            || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $operationId)) {
            return ['ok' => false, 'reason' => 'INVALID_ARGUMENT'];
        }
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE agent_budget_reservations SET state = 'released', updated_at = :now
                 WHERE organization_id = :org AND swarm_run_id = :run AND operation_id = :op AND state = 'reserved'"
            );
            $stmt->execute(['now' => gmdate('Y-m-d H:i:s'), 'org' => $organizationId, 'run' => $swarmRunId, 'op' => $operationId]);
            return ['ok' => true, 'released' => $stmt->rowCount() === 1];
        } catch (Throwable) {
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
