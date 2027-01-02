<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Verification Evidence Gate: records test/build evidence for a task transition
 * and validates project `verification_policy_json` before allowing status changes
 * to review/done.
 */
final class VerificationEvidenceService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string,mixed> $evidence
     * @return array<string,mixed>
     */
    public function record(int $organizationId, int $taskId, int $actorId, string $targetStatus, array $evidence): array
    {
        $summary = trim((string)($evidence['summary'] ?? ''));
        if ($organizationId < 1 || $taskId < 1 || $actorId < 1 || $summary === '' || strlen($summary) > 8000) {
            return ['error' => 'EVIDENCE_INVALID_ARGUMENT'];
        }
        $commitSha = isset($evidence['commit_sha']) && is_string($evidence['commit_sha']) ? strtolower(trim($evidence['commit_sha'])) : null;
        if ($commitSha !== null && $commitSha !== '' && !preg_match('/\A[a-f0-9]{7,64}\z/D', $commitSha)) {
            return ['error' => 'EVIDENCE_INVALID_COMMIT_SHA'];
        }
        $branch = isset($evidence['branch_name']) && is_string($evidence['branch_name']) ? mb_substr(trim($evidence['branch_name']), 0, 128) : null;
        $agentId = isset($evidence['agent_id']) && is_string($evidence['agent_id']) ? mb_substr(trim($evidence['agent_id']), 0, 96) : null;
        $exitCode = isset($evidence['exit_code']) && is_int($evidence['exit_code']) ? $evidence['exit_code'] : null;
        $commands = is_array($evidence['commands'] ?? null) ? array_values(array_slice(array_filter($evidence['commands'], 'is_string'), 0, 50)) : [];
        $artifacts = is_array($evidence['artifacts'] ?? null) ? array_values(array_slice(array_filter($evidence['artifacts'], 'is_string'), 0, 50)) : [];
        $publicId = 'evd_' . bin2hex(random_bytes(10));
        $now = gmdate('Y-m-d H:i:s');

        $this->pdo->prepare(
            'INSERT INTO task_verification_evidences
                (public_id, organization_id, task_id, actor_user_id, agent_id, target_status, commit_sha, branch_name, commands_json, exit_code, summary, artifacts_json, created_at)
             VALUES (:pid, :org, :tid, :actor, :agent, :status, :sha, :branch, :cmds, :exit_code, :summary, :artifacts, :created)'
        )->execute([
            'pid' => $publicId,
            'org' => $organizationId,
            'tid' => $taskId,
            'actor' => $actorId,
            'agent' => $agentId,
            'status' => mb_substr(trim($targetStatus), 0, 32),
            'sha' => $commitSha,
            'branch' => $branch,
            'cmds' => json_encode($commands, JSON_UNESCAPED_SLASHES),
            'exit_code' => $exitCode,
            'summary' => $summary,
            'artifacts' => json_encode($artifacts, JSON_UNESCAPED_SLASHES),
            'created' => $now,
        ]);

        return ['ok' => true, 'public_id' => $publicId, 'created_at' => $now];
    }

    /**
     * Validate whether transitioning a task to `$targetStatus` satisfies the project policy.
     *
     * @param array<string,mixed>|null $inlineEvidence
     * @return array{ok:bool,missing_checks:list<string>}
     */
    public function checkTransition(
        int $organizationId,
        int $taskId,
        ?int $projectId,
        string $targetStatus,
        ?array $inlineEvidence = null
    ): array {
        if ($projectId === null || $projectId < 1) {
            return ['ok' => true, 'missing_checks' => []];
        }
        $policy = $this->loadPolicy($organizationId, $projectId);
        if ($policy === null) {
            return ['ok' => true, 'missing_checks' => []];
        }
        $requiredStatuses = array_map('strtolower', array_map('strval', (array)($policy['require_evidence_for_statuses'] ?? [])));
        if (!in_array(strtolower($targetStatus), $requiredStatuses, true)) {
            return ['ok' => true, 'missing_checks' => []];
        }

        $missing = [];
        if (!empty($policy['require_all_checklists_done']) && $this->hasOpenChecklistItems($organizationId, $taskId)) {
            $missing[] = 'open_checklist_items';
        }

        $latest = $inlineEvidence ?? $this->latestEvidence($organizationId, $taskId, $targetStatus);
        if ($latest === null) {
            $missing[] = 'verification_evidence';
        } else {
            if (trim((string)($latest['summary'] ?? '')) === '') {
                $missing[] = 'evidence_summary';
            }
            $rawSha = isset($latest['commit_sha']) && is_string($latest['commit_sha']) ? strtolower(trim($latest['commit_sha'])) : '';
            if ($rawSha !== '' && !preg_match('/\A[a-f0-9]{7,64}\z/D', $rawSha)) {
                $missing[] = 'invalid_commit_sha';
            }
            if (!empty($policy['require_commit_sha']) && $rawSha === '') {
                $missing[] = 'commit_sha';
            }
            if (!empty($policy['require_zero_exit_code']) && (!isset($latest['exit_code']) || (int)$latest['exit_code'] !== 0)) {
                $missing[] = 'zero_exit_code';
            }
        }

        return ['ok' => $missing === [], 'missing_checks' => $missing];
    }

    /** @return array<string,mixed>|null */
    private function loadPolicy(int $orgId, int $projectId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT verification_policy_json FROM projects WHERE id = :id AND organization_id = :org LIMIT 1');
            $stmt->execute(['id' => $projectId, 'org' => $orgId]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function hasOpenChecklistItems(int $orgId, int $taskId): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM checklist_items ci
                 JOIN checklists c ON c.id = ci.checklist_id
                 WHERE c.task_id = :tid AND c.organization_id = :org AND COALESCE(ci.is_done, 0) = 0
                 LIMIT 1'
            );
            $stmt->execute(['tid' => $taskId, 'org' => $orgId]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string,mixed>|null */
    private function latestEvidence(int $orgId, int $taskId, string $targetStatus): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT commit_sha, exit_code, summary FROM task_verification_evidences
                 WHERE organization_id = :org AND task_id = :tid AND LOWER(target_status) = LOWER(:status)
                 ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute(['org' => $orgId, 'tid' => $taskId, 'status' => $targetStatus]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }
}
