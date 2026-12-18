<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use InvalidArgumentException;
use PDO;

/**
 * Persistence for durable multi-step agent runs and their steps.
 * Every query is workspace/owner scoped; encrypted payloads are handled by
 * AgentRunService and never logged here.
 */
final class AgentRunRepository
{
    private const RUN_UPDATABLE = [
        'status', 'current_step', 'total_steps', 'cancel_requested', 'attempts', 'claim_token',
        'lease_expires_at', 'status_message', 'last_error_code', 'last_error', 'started_at',
        'finished_at', 'expires_at',
    ];
    private const STEP_UPDATABLE = [
        'status', 'attempts', 'result_payload', 'error_code', 'error_message', 'started_at',
        'finished_at', 'next_attempt_at', 'approval_public_id', 'requires_approval',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    public function insertRun(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO agent_runs
             (public_id, organization_id, organization_public_id, actor_user_id, actor_public_id, title,
              status, current_step, total_steps, cancel_requested, attempts, claim_token, lease_expires_at,
              approval_reviewers_json, credential_payload, status_message, last_error_code, last_error,
              row_version, started_at, finished_at, expires_at, created_at, updated_at)
             VALUES
             (:public_id, :organization_id, :organization_public_id, :actor_user_id, :actor_public_id, :title,
              :status, 0, :total_steps, 0, 0, NULL, NULL,
              :approval_reviewers_json, :credential_payload, :status_message, NULL, NULL,
              1, NULL, NULL, :expires_at, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':organization_id' => (int)$data['organization_id'],
            ':organization_public_id' => $data['organization_public_id'] ?? null,
            ':actor_user_id' => (int)$data['actor_user_id'],
            ':actor_public_id' => (string)$data['actor_public_id'],
            ':title' => $data['title'],
            ':status' => $data['status'] ?? 'pending',
            ':total_steps' => (int)$data['total_steps'],
            ':approval_reviewers_json' => $data['approval_reviewers_json'] ?? null,
            ':credential_payload' => $data['credential_payload'] ?? null,
            ':status_message' => $data['status_message'] ?? 'Queued for background execution.',
            ':expires_at' => $data['expires_at'],
            ':created_at' => $data['created_at'],
            ':updated_at' => $data['updated_at'],
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function insertStep(array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO agent_run_steps
             (public_id, run_id, run_public_id, organization_id, step_index, title, tool, action,
              arguments_payload, result_payload, error_code, error_message, status, attempts,
              max_attempts, retry_delay_seconds, requires_approval, approval_public_id,
              next_attempt_at, started_at, finished_at, row_version, created_at, updated_at)
             VALUES
             (:public_id, :run_id, :run_public_id, :organization_id, :step_index, :title, :tool, :action,
              :arguments_payload, NULL, NULL, NULL, :status, 0,
              :max_attempts, :retry_delay_seconds, :requires_approval, NULL,
              NULL, NULL, NULL, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':run_id' => (int)$data['run_id'],
            ':run_public_id' => $data['run_public_id'],
            ':organization_id' => (int)$data['organization_id'],
            ':step_index' => (int)$data['step_index'],
            ':title' => $data['title'] ?? null,
            ':tool' => $data['tool'],
            ':action' => $data['action'] ?? null,
            ':arguments_payload' => $data['arguments_payload'],
            ':status' => $data['status'] ?? 'pending',
            ':max_attempts' => (int)$data['max_attempts'],
            ':retry_delay_seconds' => (int)$data['retry_delay_seconds'],
            ':requires_approval' => (int)($data['requires_approval'] ?? 0),
            ':created_at' => $data['created_at'],
            ':updated_at' => $data['updated_at'],
        ]);
    }

    /** @return array<string,mixed>|null */
    public function findRunById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM agent_runs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findRunByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        if ($publicId === '') {
            return null;
        }
        $sql = 'SELECT * FROM agent_runs WHERE public_id = :public_id';
        $params = [':public_id' => $publicId];
        if ($organizationId !== null && $organizationId > 0) {
            $sql .= ' AND organization_id = :organization_id';
            $params[':organization_id'] = $organizationId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function listRuns(?int $organizationId, ?int $actorUserId, array $filters, int $limit, int $offset): array
    {
        $conditions = [];
        $params = [];
        if ($organizationId !== null && $organizationId > 0) {
            $conditions[] = 'organization_id = :organization_id';
            $params[':organization_id'] = $organizationId;
        }
        if ($actorUserId !== null && $actorUserId > 0) {
            $conditions[] = 'actor_user_id = :actor_user_id';
            $params[':actor_user_id'] = $actorUserId;
        }
        $status = isset($filters['status']) && is_string($filters['status']) ? trim($filters['status']) : '';
        if ($status !== '') {
            $conditions[] = 'status = :status';
            $params[':status'] = $status;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM agent_runs' . $where);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();
        $sql = 'SELECT * FROM agent_runs' . $where . ' ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return ['items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total];
    }

    /** @return list<array<string,mixed>> */
    public function listSteps(int $runId): array
    {
        if ($runId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM agent_run_steps WHERE run_id = :run_id ORDER BY step_index ASC, id ASC');
        $stmt->execute([':run_id' => $runId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findNextOpenStep(int $runId): ?array
    {
        if ($runId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            "SELECT * FROM agent_run_steps
             WHERE run_id = :run_id AND status IN ('pending', 'running', 'waiting_approval', 'failed')
             ORDER BY step_index ASC, id ASC LIMIT 1"
        );
        $stmt->execute([':run_id' => $runId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findStepByPublicId(int $runId, string $publicId): ?array
    {
        if ($runId <= 0 || $publicId === '') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM agent_run_steps WHERE run_id = :run_id AND public_id = :public_id LIMIT 1');
        $stmt->execute([':run_id' => $runId, ':public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function claimNextRun(string $now, string $staleBefore, string $leaseUntil): ?array
    {
        try {
            $select = $this->pdo->prepare(
                "SELECT id FROM agent_runs
                 WHERE expires_at > :now_select
                   AND (status IN ('pending', 'waiting_approval')
                        OR (status = 'running' AND (lease_expires_at IS NULL OR lease_expires_at < :stale)))
                 AND NOT EXISTS (SELECT 1 FROM agent_run_steps s WHERE s.run_id = agent_runs.id
                        AND s.status = 'pending' AND s.next_attempt_at > :ready)
                 ORDER BY updated_at ASC, attempts ASC, id ASC LIMIT 5"
            );
            $select->execute([':now_select' => $now, ':ready' => $now, ':stale' => $now]);
            $ids = $select->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($ids as $id) {
                $claimToken = bin2hex(random_bytes(16));
                $update = $this->pdo->prepare(
                    "UPDATE agent_runs
                     SET status = 'running', claim_token = :claim_token, lease_expires_at = :lease_until,
                         started_at = COALESCE(started_at, :started_at), updated_at = :updated_at,
                         attempts = attempts + 1, row_version = row_version + 1
                     WHERE id = :id
                       AND expires_at > :now_update
                       AND (status IN ('pending', 'waiting_approval')
                            OR (status = 'running' AND (lease_expires_at IS NULL OR lease_expires_at < :stale)))"
                );
                $update->execute([
                    ':claim_token' => $claimToken,
                    ':lease_until' => $leaseUntil,
                    ':started_at' => $now,
                    ':updated_at' => $now,
                    ':id' => (int)$id,
                    ':now_update' => $now,
                    ':stale' => $now,
                ]);
                if ($update->rowCount() !== 1) {
                    continue;
                }
                $row = $this->findRunById((int)$id);
                if ($row !== null && $row['claim_token'] === $claimToken) {
                    return $row;
                }
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    /**
     * Atomically claim one specific run owned by the caller (or any run for root)
     * for an immediate bounded tick without waiting for cron.
     *
     * @return array<string,mixed>|null
     */
    public function claimRunByPublicId(
        string $publicId,
        int $organizationId,
        int $ownerUserId,
        bool $isRoot,
        string $now,
        string $leaseUntil
    ): ?array {
        if ($publicId === '') {
            return null;
        }
        if (!$isRoot && ($organizationId <= 0 || $ownerUserId <= 0)) {
            return null;
        }
        try {
            $claimToken = bin2hex(random_bytes(16));
            $sql = "UPDATE agent_runs
                    SET status = 'running', claim_token = :claim_token, lease_expires_at = :lease_until,
                        started_at = COALESCE(started_at, :started_at), updated_at = :updated_at,
                        attempts = attempts + 1, row_version = row_version + 1
                    WHERE public_id = :public_id
                      AND expires_at > :now_update
                      AND (status IN ('pending', 'waiting_approval')
                           OR (status = 'running' AND (lease_expires_at IS NULL OR lease_expires_at < :stale)))";
            $params = [
                ':claim_token' => $claimToken,
                ':lease_until' => $leaseUntil,
                ':started_at' => $now,
                ':updated_at' => $now,
                ':public_id' => $publicId,
                ':now_update' => $now,
                ':stale' => $now,
            ];
            if (!$isRoot) {
                $sql .= ' AND organization_id = :organization_id AND actor_user_id = :actor_user_id';
                $params[':organization_id'] = $organizationId;
                $params[':actor_user_id'] = $ownerUserId;
            }
            $update = $this->pdo->prepare($sql);
            $update->execute($params);
            if ($update->rowCount() !== 1) {
                return null;
            }
            $row = $this->findRunByPublicId($publicId, $isRoot ? null : $organizationId);
            return ($row !== null && ($row['claim_token'] ?? '') === $claimToken) ? $row : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string,mixed> $fields */
    public function updateRunWithClaim(int $id, string $claimToken, array $fields): bool
    {
        $fields = $this->filterFields($fields, self::RUN_UPDATABLE);
        if ($id <= 0 || $claimToken === '') {
            return false;
        }
        return $this->updateRun($id, $fields, " AND claim_token = :claim_token AND status = 'running' AND lease_expires_at > :live AND expires_at > :active",
            [':claim_token' => $claimToken, ':live' => gmdate('Y-m-d H:i:s'), ':active' => gmdate('Y-m-d H:i:s')], true);
    }

    /** @param array<string,mixed> $fields */
    public function updateRunWithVersion(int $id, int $expectedVersion, array $fields): bool
    {
        $fields = $this->filterFields($fields, self::RUN_UPDATABLE);
        if ($id <= 0 || $expectedVersion < 1) {
            return false;
        }
        return $this->updateRun($id, $fields, ' AND row_version = :expected_row_version', [':expected_row_version' => $expectedVersion], true);
    }

    /** @param array<string,mixed> $fields */
    public function updateRunWithClaimAndStatus(int $id, string $claimToken, string $expectedStatus, array $fields): bool
    {
        $fields = $this->filterFields($fields, self::RUN_UPDATABLE);
        if ($id <= 0 || $claimToken === '') {
            return false;
        }
        return $this->updateRun(
            $id,
            $fields,
            ' AND claim_token = :claim_token AND status = :expected_status',
            [':claim_token' => $claimToken, ':expected_status' => $expectedStatus],
            true
        );
    }

    /**
     * @param array<string,mixed> $fields
     * @param array<string,mixed> $whereParams
     */
    private function updateRun(int $id, array $fields, string $extraWhere, array $whereParams, bool $bumpVersion): bool
    {
        if ($fields === [] && !$bumpVersion) {
            return false;
        }
        $sets = [];
        $params = [':id' => $id, ':updated_at' => gmdate('Y-m-d H:i:s')];
        foreach ($fields as $column => $value) {
            $placeholder = ':set_' . $column;
            $sets[] = $column . ' = ' . $placeholder;
            $params[$placeholder] = $value;
        }
        $sets[] = 'updated_at = :updated_at';
        if ($bumpVersion) {
            $sets[] = 'row_version = row_version + 1';
        }
        foreach ($whereParams as $key => $value) {
            $params[$key] = $value;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE agent_runs SET ' . implode(', ', $sets) . ' WHERE id = :id' . $extraWhere
        );
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    /** @param array<string,mixed> $fields */
    public function updateClaimedStep(array $run, int $stepId, array $fields, ?int $version = null): bool
    {
        return $this->updateStep($stepId, $fields, $run, $version);
    }

    private function updateStep(int $stepId, array $fields, ?array $run = null, ?int $version = null): bool
    {
        $fields = $this->filterFields($fields, self::STEP_UPDATABLE);
        if ($stepId <= 0 || $fields === []) {
            return false;
        }
        $sets = [];
        $params = [':id' => $stepId, ':updated_at' => gmdate('Y-m-d H:i:s')];
        foreach ($fields as $column => $value) {
            $placeholder = ':set_' . $column;
            $sets[] = $column . ' = ' . $placeholder;
            $params[$placeholder] = $value;
        }
        $sets[] = 'updated_at = :updated_at';
        $sets[] = 'row_version = row_version + 1';
        $guard = '';
        if ($run !== null) {
            $guard = " AND run_id = :run AND EXISTS (SELECT 1 FROM agent_runs r
                WHERE r.id = agent_run_steps.run_id AND r.claim_token = :claim AND r.status = 'running'
                  AND r.cancel_requested = 0 AND r.lease_expires_at > :live AND r.expires_at > :active)";
            $params += [':run' => (int)$run['id'], ':claim' => $run['claim_token'] ?? null,
                ':live' => $params[':updated_at'], ':active' => $params[':updated_at']];
            if ($version !== null) {
                $guard .= " AND row_version = :version AND status IN ('pending', 'waiting_approval')";
                $params[':version'] = $version;
            }
        }
        $stmt = $this->pdo->prepare('UPDATE agent_run_steps SET ' . implode(', ', $sets) . ' WHERE id = :id' . $guard);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public function isCancelRequested(int $runId): bool
    {
        if ($runId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT cancel_requested FROM agent_runs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $runId]);
        $value = $stmt->fetchColumn();
        return $value !== false && (int)$value === 1;
    }

    public function cancelOpenSteps(int $runId, ?int $exceptStepId = null, string $now = ''): void
    {
        if ($runId <= 0) {
            return;
        }
        $now = $now !== '' ? $now : gmdate('Y-m-d H:i:s');
        $sql = "UPDATE agent_run_steps
                SET error_code = CASE WHEN status = 'running' THEN 'AGENT_RUN_OUTCOME_UNKNOWN' ELSE 'RUN_CANCELLED' END,
                    error_message = CASE WHEN status = 'running' THEN 'Verify outcome before continuing.' ELSE 'Run cancelled.' END,
                    status = 'cancelled',
                    finished_at = COALESCE(finished_at, :finished_at), updated_at = :updated_at,
                    row_version = row_version + 1
                WHERE run_id = :run_id AND status IN ('pending', 'waiting_approval', 'running')";
        $params = [':finished_at' => $now, ':updated_at' => $now, ':run_id' => $runId];
        if ($exceptStepId !== null && $exceptStepId > 0) {
            $sql .= ' AND id <> :except_step_id';
            $params[':except_step_id'] = $exceptStepId;
        }
        $this->pdo->prepare($sql)->execute($params);
    }

    /** @return array{run:?array<string,mixed>,steps:list<array<string,mixed>>} */
    public function prepareRetry(int $runId, int $expectedVersion, string $now): array
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $this->resetForRetry($runId, $expectedVersion, $now);
            if ($own) {
                $this->pdo->commit();
            }
            return $result;
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function resetForRetry(int $runId, int $expectedVersion, string $now): array
    {
        $run = $this->findRunById($runId);
        if ($run === null || (int)$run['row_version'] !== $expectedVersion) {
            return ['run' => null, 'steps' => []];
        }
        $steps = $this->listSteps($runId);
        if (!in_array($run['status'], ['failed', 'cancelled'], true) || $run['last_error_code'] === 'AGENT_RUN_OUTCOME_UNKNOWN') {
            return ['run' => null, 'steps' => []];
        }
        $firstOpen = null;
        foreach ($steps as $step) {
            if ($step['status'] === 'running' || $step['error_code'] === 'AGENT_RUN_OUTCOME_UNKNOWN') {
                return ['run' => null, 'steps' => []];
            }
            if ($step['status'] !== 'completed') {
                $firstOpen ??= (int)$step['step_index'];
            }
        }
        $updated = $this->updateRunWithVersion($runId, $expectedVersion, [
            'status' => 'pending',
            'current_step' => $firstOpen ?? count($steps),
            'cancel_requested' => 0,
            'claim_token' => null,
            'lease_expires_at' => null,
            'status_message' => 'Queued for retry.',
            'last_error_code' => null,
            'last_error' => null,
            'finished_at' => null,
        ]);
        if (!$updated) {
            return ['run' => null, 'steps' => []];
        }
        foreach ($steps as $step) {
            if ((string)$step['status'] !== 'completed') {
                $this->updateStep((int)$step['id'], [
                    'status' => 'pending',
                    'attempts' => 0,
                    'error_code' => null,
                    'error_message' => null,
                    'approval_public_id' => null,
                    'next_attempt_at' => null,
                    'started_at' => null,
                    'finished_at' => null,
                ]);
            }
        }
        return ['run' => $this->findRunById($runId), 'steps' => $this->listSteps($runId)];
    }

    public function pruneExpired(string $cutoff): int
    {
        try {
            $stepDelete = $this->pdo->prepare(
                'DELETE FROM agent_run_steps WHERE run_id IN (SELECT id FROM agent_runs WHERE expires_at < :cutoff_steps)'
            );
            $stepDelete->execute([':cutoff_steps' => $cutoff]);
            $runDelete = $this->pdo->prepare('DELETE FROM agent_runs WHERE expires_at < :cutoff_runs');
            $runDelete->execute([':cutoff_runs' => $cutoff]);
            return $runDelete->rowCount();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param array<string,mixed> $fields
     * @param list<string> $allowed
     * @return array<string,mixed>
     */
    private function filterFields(array $fields, array $allowed): array
    {
        $filtered = [];
        foreach ($fields as $column => $value) {
            if (!in_array((string)$column, $allowed, true)) {
                throw new InvalidArgumentException('Invalid agent run column: ' . (string)$column);
            }
            $filtered[(string)$column] = $value;
        }
        return $filtered;
    }
}
