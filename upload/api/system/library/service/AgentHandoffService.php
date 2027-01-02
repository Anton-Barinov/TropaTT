<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Atomic handoff contract between agents (`qa`, `reviewer`, `devops`, etc.).
 * In a single transaction: stores the handoff card, releases active leases
 * and path claims for the task, and optionally moves the task to `review`.
 */
final class AgentHandoffService
{
    private const ALLOWED_ROLES = ['developer', 'qa', 'reviewer', 'devops', 'coordinator', 'analyst'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(int $organizationId, int $actorId, array $input): array
    {
        $taskPublicId = trim((string)($input['task_public_id'] ?? ''));
        $fromAgent = trim((string)($input['from_agent'] ?? ''));
        $targetRole = strtolower(trim((string)($input['target_role'] ?? '')));
        $summary = trim((string)($input['summary'] ?? ''));

        if ($organizationId < 1 || $actorId < 1
            || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)
            || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $fromAgent)
            || !in_array($targetRole, self::ALLOWED_ROLES, true)
            || $summary === '' || strlen($summary) > 16000) {
            return ['error' => 'HANDOFF_INVALID_ARGUMENT'];
        }

        $gitBranch = isset($input['git_branch']) && is_string($input['git_branch']) ? mb_substr(trim($input['git_branch']), 0, 128) : null;
        $commitSha = isset($input['commit_sha']) && is_string($input['commit_sha']) ? strtolower(trim($input['commit_sha'])) : null;
        if ($commitSha !== null && $commitSha !== '' && !preg_match('/\A[a-f0-9]{7,64}\z/D', $commitSha)) {
            return ['error' => 'HANDOFF_INVALID_ARGUMENT'];
        }
        $changedFiles = $this->normalizeStringList($input['changed_files'] ?? []);
        $verification = $this->normalizeStringList($input['verification_commands'] ?? []);
        $openQuestions = $this->normalizeStringList($input['open_questions'] ?? []);

        $publicId = 'hnd_' . bin2hex(random_bytes(10));
        $now = gmdate('Y-m-d H:i:s');
        $traceId = null;
        if (isset($input['trace_id']) && is_string($input['trace_id'])) {
            $candidate = strtolower(trim($input['trace_id']));
            if (preg_match('/\A[a-f0-9]{32}\z/D', $candidate)) {
                $traceId = $candidate;
            }
        }
        $ownTx = !$this->pdo->inTransaction();

        try {
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }
            $taskStmt = $this->pdo->prepare('SELECT id FROM tasks WHERE organization_id = :org AND public_id = :task AND deleted_at IS NULL LIMIT 1');
            $taskStmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
            $taskId = $taskStmt->fetchColumn();
            if ($taskId === false) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['error' => 'HANDOFF_TASK_NOT_FOUND'];
            }

            try {
                $this->pdo->prepare(
                    'INSERT INTO agent_handoffs
                        (public_id, organization_id, task_public_id, from_agent, target_role, summary, git_branch, commit_sha, changed_files_json, verification_commands_json, open_questions_json, created_by_user_id, trace_id, created_at)
                     VALUES (:pid, :org, :task, :from_agent, :target_role, :summary, :branch, :sha, :files, :cmds, :questions, :actor, :trace_id, :created)'
                )->execute([
                    'pid' => $publicId,
                    'org' => $organizationId,
                    'task' => $taskPublicId,
                    'from_agent' => $fromAgent,
                    'target_role' => $targetRole,
                    'summary' => $summary,
                    'branch' => $gitBranch,
                    'sha' => $commitSha,
                    'files' => json_encode($changedFiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'cmds' => json_encode($verification, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'questions' => json_encode($openQuestions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'actor' => $actorId,
                    'trace_id' => $traceId,
                    'created' => $now,
                ]);
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                if (!str_contains($msg, 'trace_id') && !str_contains($msg, '42S22') && !str_contains($msg, 'no column named')) {
                    throw $e;
                }
                $this->pdo->prepare(
                    'INSERT INTO agent_handoffs
                        (public_id, organization_id, task_public_id, from_agent, target_role, summary, git_branch, commit_sha, changed_files_json, verification_commands_json, open_questions_json, created_by_user_id, created_at)
                     VALUES (:pid, :org, :task, :from_agent, :target_role, :summary, :branch, :sha, :files, :cmds, :questions, :actor, :created)'
                )->execute([
                    'pid' => $publicId,
                    'org' => $organizationId,
                    'task' => $taskPublicId,
                    'from_agent' => $fromAgent,
                    'target_role' => $targetRole,
                    'summary' => $summary,
                    'branch' => $gitBranch,
                    'sha' => $commitSha,
                    'files' => json_encode($changedFiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'cmds' => json_encode($verification, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'questions' => json_encode($openQuestions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'actor' => $actorId,
                    'created' => $now,
                ]);
            }

            // Fail closed if another user or another active agent/run/generation holds the lease.
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';
            $leaseCheck = $this->pdo->prepare(
                "SELECT owner_user_id, agent_id, run_id, generation FROM agent_leases
                 WHERE organization_id = :org AND resource_key = :res AND expires_at > {$nowExpr}
                 LIMIT 1"
            );
            $leaseCheck->execute(['org' => $organizationId, 'res' => 'task:' . $taskPublicId]);
            $activeLease = $leaseCheck->fetch(PDO::FETCH_ASSOC);
            if (is_array($activeLease)) {
                $leaseOwner = (int)($activeLease['owner_user_id'] ?? 0);
                $leaseAgent = (string)($activeLease['agent_id'] ?? '');
                $leaseRun = (string)($activeLease['run_id'] ?? '');
                $leaseGen = (int)($activeLease['generation'] ?? 0);
                $expectedRun = isset($input['from_run_id']) && is_string($input['from_run_id']) ? trim($input['from_run_id']) : '';
                $expectedGen = isset($input['from_generation']) ? (int)$input['from_generation'] : 0;
                // Fail closed when an active lease exists: require explicit matching run_id + generation (A04).
                if ($leaseOwner !== $actorId
                    || ($leaseAgent !== '' && $leaseAgent !== $fromAgent)
                    || $expectedRun === ''
                    || $expectedGen < 1
                    || $leaseRun !== $expectedRun
                    || $leaseGen !== $expectedGen) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return ['error' => 'LEASE_OWNERSHIP_LOST'];
                }
            }

            // Release caller's matching fenced lease and path claims atomically.
            if (is_array($activeLease)) {
                $this->pdo->prepare('UPDATE agent_leases SET expires_at = 0, heartbeat_at = 0 WHERE organization_id = :org AND resource_key = :res AND owner_user_id = :actor AND (agent_id = :agent OR agent_id = \'\') AND run_id = :run AND generation = :gen')
                    ->execute([
                        'org' => $organizationId,
                        'res' => 'task:' . $taskPublicId,
                        'actor' => $actorId,
                        'agent' => $fromAgent,
                        'run' => (string)($activeLease['run_id'] ?? ''),
                        'gen' => (int)($activeLease['generation'] ?? 0),
                    ]);
            }
            $this->pdo->prepare('DELETE FROM agent_source_path_claims WHERE organization_id = :org AND task_public_id = :task AND owner_user_id = :actor AND agent_id = :agent')
                ->execute(['org' => $organizationId, 'task' => $taskPublicId, 'actor' => $actorId, 'agent' => $fromAgent]);

            // Bump swarm_watermarks for every run containing this task so old ETags invalidate (A09).
            try {
                $rStmt = $this->pdo->prepare('SELECT swarm_run_id FROM agent_swarm_participants WHERE organization_id = :org AND task_public_id = :task');
                $rStmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
                $runIds = $rStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $nowExpr = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                foreach ($runIds as $srunId) {
                    if ($driver === 'sqlite') {
                        $this->pdo->prepare(
                            "INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                             VALUES (:org, :run, 0, 1, {$nowExpr})
                             ON CONFLICT(organization_id, swarm_run_id) DO UPDATE SET state_version = state_version + 1, updated_at = {$nowExpr}"
                        )->execute(['org' => $organizationId, 'run' => (string)$srunId]);
                    } else {
                        $this->pdo->prepare(
                            "INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                             VALUES (:org, :run, 0, 1, {$nowExpr})
                             ON DUPLICATE KEY UPDATE state_version = state_version + 1, updated_at = {$nowExpr}"
                        )->execute(['org' => $organizationId, 'run' => (string)$srunId]);
                    }
                }
            } catch (Throwable) {
            }

            // Move task status to `review` if that status exists; always release assignee so next role can pick up (A05).
            $reviewStmt = $this->pdo->prepare("SELECT code FROM statuses WHERE code = 'review' AND (organization_id = :org OR organization_id IS NULL) LIMIT 1");
            $reviewStmt->execute(['org' => $organizationId]);
            $reviewCode = $reviewStmt->fetchColumn();
            $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
            if ($reviewCode !== false) {
                $this->pdo->prepare("UPDATE tasks SET status_code = :scode, assignee_user_id = NULL, row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE id = :tid AND organization_id = :org")
                    ->execute(['scode' => (string)$reviewCode, 'tid' => (int)$taskId, 'org' => $organizationId]);
            } else {
                $this->pdo->prepare("UPDATE tasks SET assignee_user_id = NULL, row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE id = :tid AND organization_id = :org")
                    ->execute(['tid' => (int)$taskId, 'org' => $organizationId]);
            }

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return [
                'ok' => true,
                'handoff' => [
                    'public_id' => $publicId,
                    'task_public_id' => $taskPublicId,
                    'from_agent' => $fromAgent,
                    'target_role' => $targetRole,
                    'summary' => $summary,
                    'git_branch' => $gitBranch,
                    'commit_sha' => $commitSha,
                    'changed_files' => $changedFiles,
                    'verification_commands' => $verification,
                    'open_questions' => $openQuestions,
                    'trace_id' => $traceId,
                    'created_at' => $now,
                ],
            ];
        } catch (Throwable) {
            try {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return ['error' => 'HANDOFF_STORAGE_UNAVAILABLE'];
        }
    }

    /** @return list<array<string,mixed>> */
    public function listForTask(int $organizationId, string $taskPublicId, int $limit = 20): array
    {
        if ($organizationId < 1 || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->prepare(
                'SELECT public_id, task_public_id, from_agent, target_role, summary, git_branch, commit_sha, changed_files_json, verification_commands_json, open_questions_json, trace_id, created_at
                 FROM agent_handoffs
                 WHERE organization_id = :org AND task_public_id = :task
                 ORDER BY id DESC
                 LIMIT ' . $limit
            );
            $stmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            try {
                $stmt = $this->pdo->prepare(
                    'SELECT public_id, task_public_id, from_agent, target_role, summary, git_branch, commit_sha, changed_files_json, verification_commands_json, open_questions_json, created_at
                     FROM agent_handoffs
                     WHERE organization_id = :org AND task_public_id = :task
                     ORDER BY id DESC
                     LIMIT ' . $limit
                );
                $stmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {
                return [];
            }
        }
    }

    /** @return list<string> */
    private function normalizeStringList(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }
        $out = [];
        foreach (array_slice($items, 0, 100) as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = mb_substr(trim($item), 0, 512);
            }
        }
        return $out;
    }
}
