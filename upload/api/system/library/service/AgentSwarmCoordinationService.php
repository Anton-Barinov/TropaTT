<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use RuntimeException;
use Throwable;

/** Coordinates multi-actor swarm runs with repo_scope isolation and run lifecycle management. */
final class AgentSwarmCoordinationService
{
    public const DEFAULT_MAX_PARTICIPANTS = 32;
    private const EVENT_KINDS = ['intent', 'result', 'checkpoint', 'blocker', 'message', 'decision', 'question', 'conflict', 'qa_result', 'lease_expired'];
    private const VALID_STATUSES = ['active', 'paused', 'completed', 'cancelled'];

    public function __construct(private readonly PDO $pdo) {}

    public function maxParticipants(): int
    {
        $raw = getenv('CRM_SWARM_MAX_PARTICIPANTS');
        if ($raw === false || trim((string)$raw) === '' || !is_numeric(trim((string)$raw))) {
            return self::DEFAULT_MAX_PARTICIPANTS;
        }
        return max(1, min(128, (int)$raw));
    }

    /**
     * @param array{agent_id:string,run_id:string,token:string,generation:int} $lease
     */
    public function createRun(int $organizationId, int $actorId, array $input, array $lease, bool $hasCoordinatePermission = false): array
    {
        $this->assertInputKeys($input, ['run_id', 'parent_task_public_id', 'project_public_id', 'repo_key', 'base_sha', 'run_kind', 'participants']);
        foreach (['run_id', 'parent_task_public_id'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
        }
        $runKind = isset($input['run_kind']) && is_string($input['run_kind']) && trim($input['run_kind']) !== ''
            ? strtolower(trim($input['run_kind']))
            : 'code';
        if (!in_array($runKind, ['code', 'crm', 'research', 'document'], true)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        if ($runKind === 'code') {
            if (!isset($input['base_sha']) || !is_string($input['base_sha'])) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
            $sha = strtolower((string)$input['base_sha']);
        } else {
            $sha = isset($input['base_sha']) && is_string($input['base_sha']) && trim($input['base_sha']) !== ''
                ? strtolower(trim($input['base_sha']))
                : 'non-git';
        }
        if (array_key_exists('project_public_id', $input) && $input['project_public_id'] !== null && !is_string($input['project_public_id'])) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        if (array_key_exists('repo_key', $input) && $input['repo_key'] !== null && !is_string($input['repo_key'])) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        if (!isset($input['participants']) || !is_array($input['participants']) || !array_is_list($input['participants'])) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $runId = (string)$input['run_id'];
        $parentTask = (string)$input['parent_task_public_id'];
        $project = isset($input['project_public_id']) && $input['project_public_id'] !== '' ? (string)$input['project_public_id'] : null;
        $explicitRepoKey = isset($input['repo_key']) && trim((string)$input['repo_key']) !== '' ? trim((string)$input['repo_key']) : null;
        if ($explicitRepoKey !== null && !$this->validRepoScope($explicitRepoKey)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $participants = $input['participants'];
        $this->validateRunInput($organizationId, $actorId, $runId, $parentTask, $sha, $participants, $runKind);
        $this->validateLeaseShape($lease);

        $normalizedParticipants = [];
        $participantUsers = [];
        $participantAgents = [];
        foreach ($participants as $participant) {
            if (!is_array($participant) || array_diff(array_keys($participant), ['task_public_id', 'agent_id', 'participant_user_id', 'participant_user_public_id']) !== []) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
            $task = (string)($participant['task_public_id'] ?? '');
            $agent = (string)($participant['agent_id'] ?? '');
            if (!preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $task) || !$this->validAgentId($agent) || $task === $parentTask) {
                throw new RuntimeException('SWARM_INVALID_PARTICIPANT');
            }
            if (isset($participantAgents[$agent])) {
                throw new RuntimeException('SWARM_DUPLICATE_PARTICIPANT');
            }
            $participantAgents[$agent] = true;
            $normalizedParticipants[$task] = $agent;

            $explicitUserId = null;
            if (isset($participant['participant_user_id']) && is_int($participant['participant_user_id']) && $participant['participant_user_id'] > 0) {
                $explicitUserId = $participant['participant_user_id'];
            } elseif (isset($participant['participant_user_public_id']) && is_string($participant['participant_user_public_id']) && $participant['participant_user_public_id'] !== '') {
                $resolved = $this->resolveUserIdByPublicId($organizationId, $participant['participant_user_public_id']);
                if ($resolved === null) {
                    throw new RuntimeException('SWARM_INVALID_PARTICIPANT');
                }
                $explicitUserId = $resolved;
            }
            $participantUsers[$task] = $explicitUserId;
        }
        if (count($normalizedParticipants) !== count($participants)) {
            throw new RuntimeException('SWARM_DUPLICATE_PARTICIPANT');
        }
        ksort($normalizedParticipants, SORT_STRING);
        $hashPayload = [$parentTask, $project, $explicitRepoKey, $sha, $normalizedParticipants];
        if ($runKind !== 'code') {
            $hashPayload[] = $runKind;
        }
        $inputHash = hash('sha256', json_encode($hashPayload, JSON_THROW_ON_ERROR));

        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $this->assertLease($organizationId, $actorId, $parentTask, $lease);
            $taskIds = array_keys($normalizedParticipants);
            $taskIds[] = $parentTask;
            sort($taskIds, SORT_STRING);
            $taskRows = [];
            foreach ($taskIds as $task) {
                if ($task === $parentTask || !$hasCoordinatePermission) {
                    $taskRows[$task] = $this->lockAssignedTask($organizationId, $actorId, $task);
                } else {
                    $taskRows[$task] = $this->lockOrgTask($organizationId, $task);
                }
            }
            $derivedProject = $this->projectPublicIdForTask($organizationId, $taskRows[$parentTask]);
            if ($project !== null && $project !== $derivedProject) {
                throw new RuntimeException('SWARM_PROJECT_SCOPE_MISMATCH');
            }
            $project = $derivedProject;
            foreach (array_keys($normalizedParticipants) as $task) {
                if ($this->projectPublicIdForTask($organizationId, $taskRows[$task]) !== $project) {
                    throw new RuntimeException('SWARM_PARTICIPANT_SCOPE_MISMATCH');
                }
                if ($participantUsers[$task] === null && !empty($taskRows[$task]['assignee_user_id'])) {
                    $participantUsers[$task] = (int)$taskRows[$task]['assignee_user_id'];
                }
            }
            $repoScope = $explicitRepoKey ?? ($project ?? 'org');
            if (!$this->validRepoScope($repoScope)) {
                $repoScope = 'org';
            }

            $existing = $this->one('SELECT payload_hash, created_by_user_id FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run FOR UPDATE', ['org' => $organizationId, 'run' => $runId]);
            if ($existing) {
                if ((int)$existing['created_by_user_id'] !== $actorId || !hash_equals((string)$existing['payload_hash'], $inputHash)) {
                    throw new RuntimeException('SWARM_RUN_CONFLICT');
                }
                $this->pdo->commit();
                $result = $this->getRun($organizationId, $actorId, $runId);
                $result['replayed'] = true;
                return $result;
            }

            $this->exec(
                'INSERT INTO agent_swarm_runs (organization_id, swarm_run_id, parent_task_public_id, project_public_id, repo_scope, base_sha, created_by_user_id, parent_agent_id, parent_lease_run_id, parent_generation, payload_hash, status, created_at)
                 VALUES (:org, :run, :parent, :project, :repo_scope, :sha, :actor, :agent, :lease_run, :generation, :hash, :status, UTC_TIMESTAMP())',
                [
                    'org' => $organizationId, 'run' => $runId, 'parent' => $parentTask, 'project' => $project,
                    'repo_scope' => $repoScope, 'sha' => $sha, 'actor' => $actorId,
                    'agent' => $lease['agent_id'], 'lease_run' => $lease['run_id'],
                    'generation' => $lease['generation'], 'hash' => $inputHash, 'status' => 'active',
                ]
            );
            $stmt = $this->pdo->prepare($this->dialectSql(
                'INSERT INTO agent_swarm_participants (organization_id, swarm_run_id, task_public_id, agent_id, participant_user_id, registered_by_user_id, created_at)
                 VALUES (:org, :run, :task, :agent, :participant_user_id, :actor, UTC_TIMESTAMP())'
            ));
            foreach ($normalizedParticipants as $task => $agent) {
                $stmt->execute([
                    'org' => $organizationId, 'run' => $runId, 'task' => $task, 'agent' => $agent,
                    'participant_user_id' => $participantUsers[$task], 'actor' => $actorId,
                ]);
            }
            $this->touchWatermark($organizationId, $runId);
            $this->pdo->commit();
            $result = $this->getRun($organizationId, $actorId, $runId);
            $result['replayed'] = false;
            return $result;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function getRun(int $organizationId, int $actorId, string $runId): array
    {
        $run = $this->authorizedRun($organizationId, $actorId, $runId);
        $stmt = $this->pdo->prepare('SELECT task_public_id, agent_id, participant_user_id FROM agent_swarm_participants WHERE organization_id = :org AND swarm_run_id = :run ORDER BY task_public_id');
        $stmt->execute(['org' => $organizationId, 'run' => $runId]);
        $run['participants'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return ['run' => $run];
    }

    /**
     * Compact, redacted Markdown + JSON summary of a swarm run for task comments or PRs.
     *
     * @return array<string,mixed>
     */
    public function exportSummary(int $organizationId, int $actorId, string $runId): array
    {
        $data = $this->getRun($organizationId, $actorId, $runId);
        $run = is_array($data['run'] ?? null) ? $data['run'] : [];
        $participants = is_array($run['participants'] ?? null) ? $run['participants'] : [];

        $claimsCount = 0;
        try {
            $cStmt = $this->pdo->prepare('SELECT COUNT(*) FROM agent_source_path_claims WHERE organization_id = :org AND swarm_run_id = :run');
            $cStmt->execute(['org' => $organizationId, 'run' => $runId]);
            $claimsCount = (int)$cStmt->fetchColumn();
        } catch (Throwable) {
        }

        $keyEvents = [];
        $keyEventsTruncated = false;
        try {
            $eStmt = $this->pdo->prepare(
                "SELECT event_kind, stage, agent_id, task_public_id, body, created_at
                 FROM agent_swarm_events
                 WHERE organization_id = :org AND swarm_run_id = :run
                   AND event_kind IN ('result', 'decision', 'qa_result', 'blocker', 'conflict')
                 ORDER BY id DESC
                 LIMIT 16"
            );
            $eStmt->execute(['org' => $organizationId, 'run' => $runId]);
            $rows = $eStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($rows) > 15) {
                $keyEventsTruncated = true;
                $rows = array_slice($rows, 0, 15);
            }
            $rows = array_reverse($rows);
            foreach ($rows as $row) {
                $rawBody = (string)($row['body'] ?? '');
                $excerpt = mb_substr($rawBody, 0, 240);
                if (mb_strlen($rawBody, 'UTF-8') > 240) {
                    $excerpt .= '…';
                }
                $keyEvents[] = [
                    'event_kind' => (string)($row['event_kind'] ?? ''),
                    'stage' => (string)($row['stage'] ?? ''),
                    'agent_id' => (string)($row['agent_id'] ?? ''),
                    'task_public_id' => (string)($row['task_public_id'] ?? ''),
                    'body' => SecretOutputRedactor::redactString($excerpt),
                    'created_at' => (string)($row['created_at'] ?? ''),
                ];
            }
        } catch (Throwable) {
        }

        $lines = [
            '### Swarm Run Summary: `' . substr($runId, 0, 12) . '`',
            '- **Status:** `' . (string)($run['status'] ?? '') . '`',
            '- **Repo:** `' . (string)($run['repo_scope'] ?? '') . '`',
            '- **Participants:** ' . count($participants) . ' · **Active claims:** ' . $claimsCount,
        ];
        if (!empty($run['trace_id'])) {
            $lines[] = '- **Trace ID:** `' . (string)$run['trace_id'] . '`';
        }
        if (!empty($run['summary'])) {
            $lines[] = '- **Summary:** ' . SecretOutputRedactor::redactString((string)$run['summary']);
        }
        if ($keyEvents !== []) {
            $lines[] = '';
            $lines[] = $keyEventsTruncated ? '#### Key events (latest 15, older events truncated)' : '#### Key events';
            foreach ($keyEvents as $ev) {
                $lines[] = '- `[' . $ev['event_kind'] . '/' . $ev['stage'] . ']` **' . $ev['agent_id'] . '**: ' . $ev['body'];
            }
        }

        return [
            'swarm_run_id' => $runId,
            'status' => (string)($run['status'] ?? ''),
            'participants_count' => count($participants),
            'active_claims_count' => $claimsCount,
            'key_events_count' => count($keyEvents),
            'key_events_truncated' => $keyEventsTruncated,
            'markdown' => implode("\n", $lines),
        ];
    }

    public function completeRun(int $organizationId, int $actorId, string $runId, ?string $summary = null): array
    {
        return $this->transitionRun($organizationId, $actorId, $runId, 'completed', ['active', 'paused'], $summary, true);
    }

    public function cancelRun(int $organizationId, int $actorId, string $runId, ?string $summary = null): array
    {
        return $this->transitionRun($organizationId, $actorId, $runId, 'cancelled', ['active', 'paused'], $summary, true);
    }

    public function pauseRun(int $organizationId, int $actorId, string $runId, ?string $summary = null): array
    {
        return $this->transitionRun($organizationId, $actorId, $runId, 'paused', ['active'], $summary, false);
    }

    public function resumeRun(int $organizationId, int $actorId, string $runId): array
    {
        return $this->transitionRun($organizationId, $actorId, $runId, 'active', ['paused'], null, false);
    }

    public function addParticipant(int $organizationId, int $actorId, string $runId, array $participant, bool $hasCoordinatePermission = false): array
    {
        $task = (string)($participant['task_public_id'] ?? '');
        $agent = (string)($participant['agent_id'] ?? '');
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId) || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $task) || !$this->validAgentId($agent)) {
            throw new RuntimeException('SWARM_INVALID_PARTICIPANT');
        }
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $run = $this->lockRun($organizationId, $actorId, $runId);
            if ((int)$run['created_by_user_id'] !== $actorId && !$hasCoordinatePermission) {
                throw new RuntimeException('SWARM_TASK_ACCESS_DENIED');
            }
            if (!in_array((string)$run['status'], ['active', 'paused'], true)) {
                throw new RuntimeException('SWARM_RUN_NOT_ACTIVE');
            }
            $countRow = $this->one('SELECT COUNT(*) AS cnt FROM agent_swarm_participants WHERE organization_id = :org AND swarm_run_id = :run', ['org' => $organizationId, 'run' => $runId]);
            if ((int)($countRow['cnt'] ?? 0) >= $this->maxParticipants()) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
            $taskRow = $hasCoordinatePermission
                ? $this->lockOrgTask($organizationId, $task)
                : $this->lockAssignedTask($organizationId, $actorId, $task);
            if ($this->projectPublicIdForTask($organizationId, $taskRow) !== ($run['project_public_id'] ?? null)) {
                throw new RuntimeException('SWARM_PARTICIPANT_SCOPE_MISMATCH');
            }
            $participantUserId = null;
            if (isset($participant['participant_user_id']) && is_int($participant['participant_user_id']) && $participant['participant_user_id'] > 0) {
                $participantUserId = $participant['participant_user_id'];
            } elseif (isset($participant['participant_user_public_id']) && is_string($participant['participant_user_public_id']) && $participant['participant_user_public_id'] !== '') {
                $participantUserId = $this->resolveUserIdByPublicId($organizationId, $participant['participant_user_public_id']);
            }
            if ($participantUserId === null && !empty($taskRow['assignee_user_id'])) {
                $participantUserId = (int)$taskRow['assignee_user_id'];
            }
            $this->exec(
                'INSERT INTO agent_swarm_participants (organization_id, swarm_run_id, task_public_id, agent_id, participant_user_id, registered_by_user_id, created_at)
                 VALUES (:org, :run, :task, :agent, :participant_user_id, :actor, UTC_TIMESTAMP())',
                [
                    'org' => $organizationId, 'run' => $runId, 'task' => $task, 'agent' => $agent,
                    'participant_user_id' => $participantUserId, 'actor' => $actorId,
                ]
            );
            $this->touchWatermark($organizationId, $runId);
            $this->pdo->commit();
            return $this->getRun($organizationId, $actorId, $runId);
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function removeParticipant(int $organizationId, int $actorId, string $runId, string $taskPublicId, bool $hasCoordinatePermission = false): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId) || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $run = $this->lockRun($organizationId, $actorId, $runId);
            if ((int)$run['created_by_user_id'] !== $actorId && !$hasCoordinatePermission) {
                throw new RuntimeException('SWARM_TASK_ACCESS_DENIED');
            }
            $this->exec('DELETE FROM agent_source_path_claims WHERE organization_id = :org AND swarm_run_id = :run AND task_public_id = :task', [
                'org' => $organizationId, 'run' => $runId, 'task' => $taskPublicId,
            ]);
            $stmt = $this->pdo->prepare('DELETE FROM agent_swarm_participants WHERE organization_id = :org AND swarm_run_id = :run AND task_public_id = :task');
            $stmt->execute(['org' => $organizationId, 'run' => $runId, 'task' => $taskPublicId]);
            $removed = $stmt->rowCount();
            $this->touchWatermark($organizationId, $runId);
            $this->pdo->commit();
            $result = $this->getRun($organizationId, $actorId, $runId);
            $result['removed'] = $removed > 0;
            return $result;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Atomic, all-or-nothing path acquisition scoped to (organization_id, repo_scope). */
    public function claimPaths(int $organizationId, int $actorId, array $input, array $lease): array
    {
        $this->assertInputKeys($input, ['swarm_run_id', 'task_public_id', 'agent_id', 'base_sha', 'paths']);
        foreach (['swarm_run_id', 'task_public_id', 'agent_id', 'base_sha'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
        }
        if (!isset($input['paths']) || !is_array($input['paths']) || !array_is_list($input['paths'])) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $runId = (string)$input['swarm_run_id'];
        $task = (string)$input['task_public_id'];
        $agent = (string)$input['agent_id'];
        $sha = strtolower((string)$input['base_sha']);
        $paths = $input['paths'];
        if ($organizationId < 1 || $actorId < 1 || !preg_match('/\A[a-f0-9]{32}\z/D', $runId)
            || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $task) || !$this->validAgentId($agent)
            || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/D', $sha) || !$paths || count($paths) > 200) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $this->validateLeaseShape($lease);
        $this->assertLeaseAgent($agent, $lease);
        $normalized = [];
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new RuntimeException('SWARM_INVALID_PATH');
            }
            $normalized[] = $this->normalizePath($path);
        }
        $normalized = array_values(array_unique($normalized));
        if (count($normalized) !== count($paths)) {
            throw new RuntimeException('SWARM_DUPLICATE_PATH');
        }
        sort($normalized, SORT_STRING);
        $this->assertNoInternalOverlap($normalized);
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $run = $this->lockRun($organizationId, $actorId, $runId);
            if ($run['status'] !== 'active' || !hash_equals((string)$run['base_sha'], $sha)) {
                throw new RuntimeException('SWARM_BASE_SHA_MISMATCH');
            }
            $repoScope = (string)($run['repo_scope'] ?? ($run['project_public_id'] ?? 'org'));
            if ($repoScope === '') {
                $repoScope = (string)($run['project_public_id'] ?? 'org');
            }
            $this->lockClaimScope($organizationId, $repoScope);
            $this->assertLease($organizationId, $actorId, $task, $lease);
            $this->assertParticipant($organizationId, $runId, $task, $agent, $actorId);
            $this->pruneStaleClaims($organizationId, $repoScope);
            $claims = $this->all(
                'SELECT path_hash, normalized_path, swarm_run_id, base_sha, task_public_id, agent_id, lease_run_id, lease_generation, owner_user_id
                 FROM agent_source_path_claims
                 WHERE organization_id = :org AND repo_scope = :repo_scope
                 ORDER BY normalized_path',
                ['org' => $organizationId, 'repo_scope' => $repoScope]
            );
            $replay = [];
            foreach ($normalized as $path) {
                foreach ($claims as $claimed) {
                    if (!$this->pathsOverlap($path, (string)$claimed['normalized_path'])) {
                        continue;
                    }
                    $same = $claimed['swarm_run_id'] === $runId && $claimed['task_public_id'] === $task && $claimed['agent_id'] === $agent
                        && $claimed['lease_run_id'] === $lease['run_id'] && (int)$claimed['lease_generation'] === (int)$lease['generation']
                        && (int)$claimed['owner_user_id'] === $actorId && hash_equals((string)$claimed['base_sha'], $sha) && $claimed['normalized_path'] === $path;
                    if ($same) {
                        $replay[$path] = true;
                        continue;
                    }
                    throw new RuntimeException('SWARM_PATH_OVERLAP');
                }
            }
            $policyCheck = (new RepoPathPolicyService($this->pdo))->checkPaths($organizationId, $repoScope, $normalized);
            if (!$policyCheck['allowed']) {
                throw new RuntimeException('SWARM_PATH_PROTECTED');
            }
            $insert = $this->pdo->prepare($this->dialectSql(
                'INSERT INTO agent_source_path_claims (organization_id, repo_scope, path_hash, normalized_path, swarm_run_id, base_sha, task_public_id, agent_id, lease_run_id, lease_generation, owner_user_id, created_at)
                 VALUES (:org, :repo_scope, :hash, :path, :run, :sha, :task, :agent, :lease_run, :generation, :actor, UTC_TIMESTAMP())'
            ));
            foreach ($normalized as $path) {
                if (isset($replay[$path])) {
                    continue;
                }
                $insert->execute([
                    'org' => $organizationId, 'repo_scope' => $repoScope, 'hash' => $this->pathHash($path),
                    'path' => $path, 'run' => $runId, 'sha' => $sha, 'task' => $task, 'agent' => $agent,
                    'lease_run' => $lease['run_id'], 'generation' => $lease['generation'], 'actor' => $actorId,
                ]);
            }
            $this->touchWatermark($organizationId, $runId);
            $this->pdo->commit();
            return ['claimed_paths' => $normalized, 'repo_scope' => $repoScope, 'replayed' => count($replay) === count($normalized)];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function releasePaths(int $organizationId, int $actorId, array $input, array $lease): array
    {
        $this->assertInputKeys($input, ['swarm_run_id', 'task_public_id', 'agent_id', 'paths']);
        foreach (['swarm_run_id', 'task_public_id', 'agent_id'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                throw new RuntimeException('SWARM_INVALID_ARGUMENT');
            }
        }
        if (!isset($input['paths']) || !is_array($input['paths']) || !array_is_list($input['paths'])) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $runId = (string)$input['swarm_run_id'];
        $task = (string)$input['task_public_id'];
        $agent = (string)$input['agent_id'];
        $paths = $input['paths'];
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId) || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $task) || !$this->validAgentId($agent) || !$paths || count($paths) > 200) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $this->validateLeaseShape($lease);
        $this->assertLeaseAgent($agent, $lease);
        $normalized = [];
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new RuntimeException('SWARM_INVALID_PATH');
            }
            $normalized[] = $this->normalizePath($path);
        }
        $unique = array_values(array_unique($normalized));
        if (count($unique) !== count($normalized)) {
            throw new RuntimeException('SWARM_DUPLICATE_PATH');
        }
        $normalized = $unique;
        sort($normalized, SORT_STRING);
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $run = $this->lockRun($organizationId, $actorId, $runId);
            $repoScope = (string)($run['repo_scope'] ?? ($run['project_public_id'] ?? 'org'));
            if ($repoScope === '') {
                $repoScope = (string)($run['project_public_id'] ?? 'org');
            }
            $this->lockClaimScope($organizationId, $repoScope);
            $this->assertLease($organizationId, $actorId, $task, $lease);
            $this->assertParticipant($organizationId, $runId, $task, $agent, $actorId);
            $stmt = $this->pdo->prepare($this->dialectSql(
                'DELETE FROM agent_source_path_claims
                 WHERE organization_id = :org AND repo_scope = :repo_scope AND swarm_run_id = :run
                   AND task_public_id = :task AND agent_id = :agent AND lease_run_id = :lease_run
                   AND lease_generation = :generation AND owner_user_id = :actor AND path_hash = :hash'
            ));
            $deleted = 0;
            foreach ($normalized as $path) {
                $stmt->execute([
                    'org' => $organizationId, 'repo_scope' => $repoScope, 'run' => $runId,
                    'task' => $task, 'agent' => $agent, 'lease_run' => $lease['run_id'],
                    'generation' => $lease['generation'], 'actor' => $actorId, 'hash' => $this->pathHash($path),
                ]);
                $deleted += $stmt->rowCount();
            }
            $this->touchWatermark($organizationId, $runId);
            $this->pdo->commit();
            return ['released_paths' => $deleted, 'base_sha' => $run['base_sha'], 'repo_scope' => $repoScope];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Append run-visible coordination event, fenced by the participant's task lease. */
    public function appendEvent(int $organizationId, int $actorId, array $input, array $lease): array
    {
        $this->assertInputKeys($input, ['swarm_run_id', 'event_id', 'task_public_id', 'agent_id', 'operation_id', 'event_kind', 'stage', 'body', 'usage']);
        $usage = null;
        if (array_key_exists('usage', $input) && $input['usage'] !== null) {
            if (!is_array($input['usage']) || array_is_list($input['usage'])) {
                throw new RuntimeException('SWARM_INVALID_EVENT');
            }
            $usage = [
                'tokens_in' => max(0, (int)($input['usage']['tokens_in'] ?? 0)),
                'tokens_out' => max(0, (int)($input['usage']['tokens_out'] ?? 0)),
                'cost_usd' => max(0.0, (float)($input['usage']['cost_usd'] ?? 0.0)),
            ];
        }
        foreach (['swarm_run_id', 'event_id', 'task_public_id', 'agent_id', 'operation_id', 'event_kind', 'stage', 'body'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                throw new RuntimeException('SWARM_INVALID_EVENT');
            }
        }
        $runId = (string)$input['swarm_run_id'];
        $eventId = (string)$input['event_id'];
        $task = (string)$input['task_public_id'];
        $agent = (string)$input['agent_id'];
        $operation = (string)$input['operation_id'];
        $kind = (string)$input['event_kind'];
        $stage = (string)$input['stage'];
        $body = (string)$input['body'];
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId) || !preg_match('/\A[a-f0-9]{32}\z/D', $eventId)
            || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $task) || !$this->validAgentId($agent)
            || !preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $operation) || !in_array($kind, self::EVENT_KINDS, true)
            || !preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $stage)
            || trim($body) === '' || strlen($body) > 16000 || mb_strlen($body, 'UTF-8') > 4000
            || !mb_check_encoding($body, 'UTF-8') || str_contains($body, (string)($lease['token'] ?? ''))
            || preg_match('/(?:\bapk_[A-Za-z0-9]+|\bBearer\s+\S+|(?:api[_-]?key|access[_-]?token|refresh[_-]?token|password|secret|private[_-]?key|client[_-]?secret)\s*[:=]\s*\S+|-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----|\beyJ[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,})/i', $body)) {
            throw new RuntimeException('SWARM_INVALID_EVENT');
        }
        $this->validateLeaseShape($lease);
        $this->assertLeaseAgent($agent, $lease);
        $usageHashPart = $usage !== null ? [$usage['tokens_in'], $usage['tokens_out'], number_format((float)$usage['cost_usd'], 6, '.', '')] : null;
        $hash = hash('sha256', json_encode([$operation, $kind, $stage, $body, $usageHashPart], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $lockedRun = $this->lockRun($organizationId, $actorId, $runId);
            if (in_array((string)($lockedRun['status'] ?? ''), ['completed', 'cancelled'], true)) {
                throw new RuntimeException('SWARM_RUN_CLOSED');
            }
            $this->assertLease($organizationId, $actorId, $task, $lease);
            $this->assertParticipant($organizationId, $runId, $task, $agent, $actorId);
            $old = $this->one('SELECT id,event_id,operation_id,event_kind,stage,owner_user_id,agent_id,task_public_id,lease_run_id,lease_generation,body,payload_hash,created_at FROM agent_swarm_events WHERE organization_id=:org AND swarm_run_id=:run AND event_id=:event FOR UPDATE', ['org' => $organizationId, 'run' => $runId, 'event' => $eventId]);
            if ($old) {
                if (!hash_equals((string)$old['payload_hash'], $hash) || (int)$old['owner_user_id'] !== $actorId || $old['agent_id'] !== $agent || $old['task_public_id'] !== $task || $old['lease_run_id'] !== $lease['run_id'] || (int)$old['lease_generation'] !== (int)$lease['generation']) {
                    throw new RuntimeException('SWARM_EVENT_CONFLICT');
                }
                $this->pdo->commit();
                return ['event' => $this->publicEvent($old), 'replayed' => true];
            }
            if ($usage !== null) {
                $budgetCheck = (new AgentFinopsService($this->pdo))->checkBudget($organizationId, $runId);
                if (!empty($budgetCheck['exhausted']) && ($budgetCheck['reason'] ?? '') === 'BUDGET_LIMIT_EXCEEDED') {
                    throw new RuntimeException('SWARM_BUDGET_EXHAUSTED');
                }
            }
            $this->exec('INSERT INTO agent_swarm_events (organization_id,swarm_run_id,event_id,operation_id,event_kind,stage,owner_user_id,agent_id,task_public_id,lease_run_id,lease_generation,body,payload_hash,created_at) VALUES (:org,:run,:event,:operation,:kind,:stage,:actor,:agent,:task,:lease_run,:generation,:body,:hash,UTC_TIMESTAMP())', ['org' => $organizationId, 'run' => $runId, 'event' => $eventId, 'operation' => $operation, 'kind' => $kind, 'stage' => $stage, 'actor' => $actorId, 'agent' => $agent, 'task' => $task, 'lease_run' => $lease['run_id'], 'generation' => $lease['generation'], 'body' => $body, 'hash' => $hash]);
            $id = (int)$this->pdo->lastInsertId();
            $row = $this->one('SELECT * FROM agent_swarm_events WHERE id=:id', ['id' => $id]);
            $this->touchWatermark($organizationId, $runId, $id);
            $finops = null;
            if ($usage !== null) {
                $finops = (new AgentFinopsService($this->pdo))->recordUsage(
                    $organizationId,
                    $runId,
                    $usage['tokens_in'],
                    $usage['tokens_out'],
                    $usage['cost_usd']
                );
            }
            $this->pdo->commit();
            $out = ['event' => $this->publicEvent($row ?? []), 'replayed' => false];
            if ($finops !== null) {
                $out['finops'] = $finops;
            }
            return $out;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function listEvents(int $organizationId, int $actorId, string $runId, int $afterId = 0, int $limit = 50, bool $compact = false): array
    {
        if ($afterId < 0 || $limit < 1 || $limit > 100) {
            throw new RuntimeException('SWARM_INVALID_CURSOR');
        }
        $this->authorizedRun($organizationId, $actorId, $runId);
        $selectCols = $compact
            ? 'id,event_id,operation_id,event_kind,stage,owner_user_id,agent_id,task_public_id,lease_run_id,lease_generation,payload_hash,created_at'
            : 'id,event_id,operation_id,event_kind,stage,owner_user_id,agent_id,task_public_id,lease_run_id,lease_generation,body,payload_hash,created_at';
        $rows = $this->all('SELECT ' . $selectCols . ' FROM agent_swarm_events WHERE organization_id=:org AND swarm_run_id=:run AND id>:cursor ORDER BY id LIMIT ' . ((int)$limit + 1), ['org' => $organizationId, 'run' => $runId, 'cursor' => $afterId]);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }
        $events = array_map(function (array $r) use ($compact): array {
            $item = $this->publicEvent($r);
            if ($compact) {
                unset($item['body']);
            }
            return $item;
        }, $rows);
        return ['events' => $events, 'next_cursor' => $rows ? (int)end($rows)['id'] : $afterId, 'has_more' => $hasMore, 'compact' => $compact];
    }

    /**
     * Compact org-scoped digest of stuck swarm work for coordinators:
     * expired unswept leases, paused runs, triage-blocked tasks, and recent handoffs.
     *
     * @return array<string,mixed>
     */
    public function staleSummary(int $organizationId, int $limit = 20): array
    {
        if ($organizationId < 1) {
            throw new RuntimeException('SWARM_ACCESS_DENIED');
        }
        $limit = max(1, min(50, $limit));
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';

        $expiredLeases = [];
        try {
            $expiredLeases = $this->all(
                "SELECT resource_key, agent_id, owner_user_id, generation, expires_at
                 FROM agent_leases
                 WHERE organization_id = :org AND expires_at > 0 AND expires_at <= {$nowExpr}
                   AND generation > COALESCE(watchdog_handled_generation, 0)
                   AND resource_key LIKE 'task:%'
                 ORDER BY expires_at ASC
                 LIMIT {$limit}",
                ['org' => $organizationId]
            );
        } catch (Throwable) {
        }

        $pausedRuns = [];
        try {
            $pausedRuns = $this->all(
                "SELECT swarm_run_id, repo_scope, status, cost_usd, budget_limit_usd, summary, created_at
                 FROM agent_swarm_runs
                 WHERE organization_id = :org AND status = 'paused'
                 ORDER BY id DESC
                 LIMIT {$limit}",
                ['org' => $organizationId]
            );
        } catch (Throwable) {
        }

        $triageTasks = [];
        try {
            $triageTasks = $this->all(
                'SELECT public_id, title, status_code, triage_reason, COALESCE(reassignment_count, 0) AS reassignment_count
                 FROM tasks
                 WHERE organization_id = :org AND needs_human_triage = 1 AND deleted_at IS NULL
                 ORDER BY updated_at DESC
                 LIMIT ' . $limit,
                ['org' => $organizationId]
            );
        } catch (Throwable) {
        }

        $recentHandoffs = [];
        try {
            $recentHandoffs = $this->all(
                'SELECT public_id, task_public_id, from_agent, target_role, created_at
                 FROM agent_handoffs
                 WHERE organization_id = :org
                 ORDER BY id DESC
                 LIMIT ' . $limit,
                ['org' => $organizationId]
            );
        } catch (Throwable) {
        }

        return [
            'server_now' => gmdate('c'),
            'counts' => [
                'expired_leases' => count($expiredLeases),
                'paused_runs' => count($pausedRuns),
                'triage_tasks' => count($triageTasks),
                'recent_handoffs' => count($recentHandoffs),
            ],
            'expired_leases' => $expiredLeases,
            'paused_runs' => $pausedRuns,
            'triage_tasks' => $triageTasks,
            'recent_handoffs' => $recentHandoffs,
        ];
    }

    /**
     * Read-only conflict check for candidate paths within the run's repo_scope.
     *
     * @param list<mixed> $paths
     * @return array<string,mixed>
     */
    public function checkPaths(int $organizationId, int $actorId, string $runId, array $paths): array
    {
        if (!$paths || count($paths) > 200) {
            throw new RuntimeException('SWARM_INVALID_PATH');
        }
        $run = $this->authorizedRun($organizationId, $actorId, $runId);
        $repoScope = (string)($run['repo_scope'] ?? '');
        $normalized = [];
        foreach ($paths as $rawPath) {
            if (!is_string($rawPath)) {
                throw new RuntimeException('SWARM_INVALID_PATH');
            }
            $normalized[] = $this->normalizePath($rawPath);
        }
        $normalized = array_values(array_unique($normalized));
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';
        $resExpr = $driver === 'sqlite' ? "'task:' || c.task_public_id" : "CONCAT('task:', c.task_public_id)";
        $claims = $this->all(
            "SELECT c.normalized_path, c.swarm_run_id, c.task_public_id, c.agent_id, c.lease_generation, c.created_at
             FROM agent_source_path_claims c
             JOIN agent_leases l
               ON l.organization_id = c.organization_id
              AND l.resource_key = {$resExpr}
              AND l.generation = c.lease_generation
              AND l.expires_at > {$nowExpr}
             WHERE c.organization_id = :org AND c.repo_scope = :scope",
            ['org' => $organizationId, 'scope' => $repoScope]
        );
        $conflicts = [];
        foreach ($normalized as $candidate) {
            foreach ($claims as $claim) {
                $existing = (string)($claim['normalized_path'] ?? '');
                if ($existing === '') {
                    continue;
                }
                if ($candidate === $existing
                    || str_starts_with($candidate, $existing . '/')
                    || str_starts_with($existing, $candidate . '/')) {
                    $conflicts[] = [
                        'requested_path' => $candidate,
                        'claimed_path' => $existing,
                        'swarm_run_id' => (string)($claim['swarm_run_id'] ?? ''),
                        'task_public_id' => (string)($claim['task_public_id'] ?? ''),
                        'agent_id' => (string)($claim['agent_id'] ?? ''),
                        'lease_generation' => (int)($claim['lease_generation'] ?? 0),
                    ];
                }
            }
        }
        return [
            'ok' => $conflicts === [],
            'repo_scope' => $repoScope,
            'checked_paths' => $normalized,
            'conflicts' => $conflicts,
        ];
    }

    /** @param list<string> $allowedFrom */
    private function transitionRun(int $org, int $actor, string $runId, string $targetStatus, array $allowedFrom, ?string $summary, bool $releaseClaims): array
    {
        if (!in_array($targetStatus, self::VALID_STATUSES, true)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        if ($summary !== null && strlen($summary) > 4000) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $this->requireMysql();
        $this->pdo->beginTransaction();
        try {
            $run = $this->lockRun($org, $actor, $runId);
            if ((int)$run['created_by_user_id'] !== $actor) {
                throw new RuntimeException('SWARM_TASK_ACCESS_DENIED');
            }
            $current = (string)$run['status'];
            if ($current === $targetStatus) {
                $this->pdo->commit();
                $result = $this->getRun($org, $actor, $runId);
                $result['replayed'] = true;
                return $result;
            }
            if (!in_array($current, $allowedFrom, true)) {
                throw new RuntimeException('SWARM_RUN_CONFLICT');
            }
            $isTerminal = in_array($targetStatus, ['completed', 'cancelled'], true);
            $finishedClause = $isTerminal ? ', finished_at = UTC_TIMESTAMP()' : '';
            $summaryClause = $summary !== null ? ', summary = :summary' : '';
            $params = ['status' => $targetStatus, 'org' => $org, 'run' => $runId];
            if ($summary !== null) {
                $params['summary'] = $summary;
            }
            $this->exec("UPDATE agent_swarm_runs SET status = :status{$finishedClause}{$summaryClause} WHERE organization_id = :org AND swarm_run_id = :run", $params);
            if ($releaseClaims) {
                $this->exec('DELETE FROM agent_source_path_claims WHERE organization_id = :org AND swarm_run_id = :run', ['org' => $org, 'run' => $runId]);
            }
            $this->touchWatermark($org, $runId);
            $this->pdo->commit();
            $result = $this->getRun($org, $actor, $runId);
            $result['replayed'] = false;
            return $result;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    private function lockClaimScope(int $organizationId, string $repoScope): void
    {
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $scopeSql = $driver === 'sqlite'
            ? 'INSERT INTO agent_source_claim_scopes (organization_id, repo_scope, created_at) VALUES (:org, :repo_scope, CURRENT_TIMESTAMP) ON CONFLICT(organization_id, repo_scope) DO NOTHING'
            : 'INSERT INTO agent_source_claim_scopes (organization_id, repo_scope, created_at) VALUES (:org, :repo_scope, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE repo_scope = VALUES(repo_scope)';
        $this->exec($scopeSql, ['org' => $organizationId, 'repo_scope' => $repoScope]);
        $scope = $this->one('SELECT organization_id FROM agent_source_claim_scopes WHERE organization_id = :org AND repo_scope = :repo_scope FOR UPDATE', ['org' => $organizationId, 'repo_scope' => $repoScope]);
        if (!$scope) {
            throw new RuntimeException('SWARM_CLAIM_SCOPE_MISSING');
        }
    }

    private function authorizedRun(int $org, int $actor, string $runId): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $baseSelect = 'r.swarm_run_id, r.parent_task_public_id, r.project_public_id, r.repo_scope, r.base_sha, r.created_by_user_id, r.status, r.created_at, r.finished_at, r.summary';
        $whereSql = ' FROM agent_swarm_runs r
             WHERE r.organization_id = :org AND r.swarm_run_id = :run
               AND (r.created_by_user_id = :actor
                    OR EXISTS (
                        SELECT 1 FROM agent_swarm_participants p
                        JOIN tasks t ON t.public_id = p.task_public_id AND t.organization_id = p.organization_id
                        WHERE p.organization_id = r.organization_id AND p.swarm_run_id = r.swarm_run_id
                          AND t.deleted_at IS NULL
                          AND (t.assignee_user_id = :participant_actor OR p.participant_user_id = :direct_actor)
                    ))';
        $params = ['org' => $org, 'run' => $runId, 'actor' => $actor, 'participant_actor' => $actor, 'direct_actor' => $actor];
        try {
            $row = $this->one('SELECT ' . $baseSelect . ', r.trace_id' . $whereSql, $params);
        } catch (\PDOException $e) {
            $msg = $e->getMessage();
            if ($e->getCode() !== '42S22' && !str_contains($msg, 'no such column') && !str_contains($msg, 'Unknown column')) {
                throw $e;
            }
            $row = $this->one('SELECT ' . $baseSelect . $whereSql, $params);
            if ($row !== null) {
                $row['trace_id'] = null;
            }
        }
        if (!$row) {
            throw new RuntimeException('SWARM_RUN_NOT_FOUND');
        }
        return $row;
    }

    private function lockRun(int $org, int $actor, string $runId): array
    {
        $this->authorizedRun($org, $actor, $runId);
        $row = $this->one(
            'SELECT swarm_run_id, parent_task_public_id, project_public_id, repo_scope, base_sha, created_by_user_id, status, created_at, finished_at, summary
             FROM agent_swarm_runs WHERE organization_id = :org AND swarm_run_id = :run FOR UPDATE',
            ['org' => $org, 'run' => $runId]
        );
        if (!$row) {
            throw new RuntimeException('SWARM_RUN_NOT_FOUND');
        }
        return $row;
    }

    private function assertParticipant(int $org, string $run, string $task, string $agent, int $actor): void
    {
        $row = $this->one(
            'SELECT p.agent_id
             FROM agent_swarm_participants p
             JOIN tasks t ON t.public_id = p.task_public_id AND t.organization_id = p.organization_id
             WHERE p.organization_id = :org AND p.swarm_run_id = :run AND p.task_public_id = :task AND p.agent_id = :agent
               AND t.deleted_at IS NULL
               AND (t.assignee_user_id = :actor OR p.participant_user_id = :direct_actor)
             FOR UPDATE',
            ['org' => $org, 'run' => $run, 'task' => $task, 'agent' => $agent, 'actor' => $actor, 'direct_actor' => $actor]
        );
        if (!$row) {
            throw new RuntimeException('SWARM_PARTICIPANT_DENIED');
        }
    }

    private function lockAssignedTask(int $org, int $actor, string $task): array
    {
        $row = $this->one('SELECT id, public_id, project_id, assignee_user_id FROM tasks WHERE organization_id = :org AND public_id = :task AND assignee_user_id = :actor AND deleted_at IS NULL FOR UPDATE', ['org' => $org, 'task' => $task, 'actor' => $actor]);
        if (!$row) {
            throw new RuntimeException('SWARM_TASK_ACCESS_DENIED');
        }
        return $row;
    }

    private function lockOrgTask(int $org, string $task): array
    {
        $row = $this->one('SELECT id, public_id, project_id, assignee_user_id FROM tasks WHERE organization_id = :org AND public_id = :task AND deleted_at IS NULL FOR UPDATE', ['org' => $org, 'task' => $task]);
        if (!$row) {
            throw new RuntimeException('SWARM_TASK_ACCESS_DENIED');
        }
        return $row;
    }

    private function resolveUserIdByPublicId(int $org, string $publicId): ?int
    {
        $row = $this->one(
            'SELECT u.id
             FROM users u
             JOIN organization_memberships om ON om.user_id = u.id
             WHERE u.public_id = :pid AND om.organization_id = :org
               AND u.deleted_at IS NULL AND COALESCE(u.is_active, 1) = 1
             LIMIT 1',
            ['pid' => $publicId, 'org' => $org]
        );
        return $row ? (int)$row['id'] : null;
    }

    private function projectPublicIdForTask(int $org, array $task): ?string
    {
        if (empty($task['project_id'])) {
            return null;
        }
        $row = $this->one('SELECT public_id FROM projects WHERE id = :id AND organization_id = :org AND deleted_at IS NULL', ['id' => $task['project_id'], 'org' => $org]);
        if (!$row) {
            throw new RuntimeException('SWARM_PROJECT_SCOPE_MISMATCH');
        }
        return (string)$row['public_id'];
    }

    private function assertLease(int $org, int $actor, string $task, array $lease): void
    {
        $row = $this->one('SELECT owner_user_id, agent_id, run_id, token_hash, generation, expires_at, UNIX_TIMESTAMP() server_now FROM agent_leases WHERE organization_id = :org AND resource_key = :resource FOR UPDATE', ['org' => $org, 'resource' => 'task:' . $task]);
        if (!$row || (int)$row['owner_user_id'] !== $actor || $row['agent_id'] !== $lease['agent_id'] || $row['run_id'] !== $lease['run_id'] || (int)$row['generation'] !== (int)$lease['generation'] || (int)$row['expires_at'] <= (int)$row['server_now'] || !hash_equals((string)$row['token_hash'], hash('sha256', (string)$lease['token']))) {
            throw new RuntimeException('LEASE_OWNERSHIP_LOST');
        }
    }

    private function pruneStaleClaims(int $org, string $repoScope): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->exec("DELETE FROM agent_source_path_claims WHERE organization_id=:org AND repo_scope=:repo_scope AND NOT EXISTS (SELECT 1 FROM agent_leases l WHERE l.organization_id=agent_source_path_claims.organization_id AND l.resource_key='task:'||agent_source_path_claims.task_public_id AND l.expires_at>CAST(strftime('%s','now') AS INTEGER) AND l.generation=agent_source_path_claims.lease_generation AND l.run_id=agent_source_path_claims.lease_run_id AND l.agent_id=agent_source_path_claims.agent_id AND l.owner_user_id=agent_source_path_claims.owner_user_id)", ['org' => $org, 'repo_scope' => $repoScope]);
            return;
        }
        $this->exec("DELETE c FROM agent_source_path_claims c LEFT JOIN agent_leases l ON l.organization_id=c.organization_id AND l.resource_key=CONCAT('task:',c.task_public_id) WHERE c.organization_id=:org AND c.repo_scope=:repo_scope AND (l.id IS NULL OR l.expires_at<=UNIX_TIMESTAMP() OR l.generation<>c.lease_generation OR l.run_id<>c.lease_run_id OR l.agent_id<>c.agent_id OR l.owner_user_id<>c.owner_user_id)", ['org' => $org, 'repo_scope' => $repoScope]);
    }

    /** Optional watermark bump; safely ignored before swarm_watermarks migration is applied. */
    private function touchWatermark(int $org, string $runId, ?int $lastEventId = null): void
    {
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->exec(
                    'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                     VALUES (:org, :run, :eid, 1, CURRENT_TIMESTAMP)
                     ON CONFLICT(organization_id, swarm_run_id) DO UPDATE SET
                         state_version = state_version + 1,
                         last_event_id = CASE WHEN :eid2 > last_event_id THEN :eid3 ELSE last_event_id END,
                         updated_at = CURRENT_TIMESTAMP',
                    ['org' => $org, 'run' => $runId, 'eid' => $lastEventId ?? 0, 'eid2' => $lastEventId ?? 0, 'eid3' => $lastEventId ?? 0]
                );
                return;
            }
            $this->exec(
                'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                 VALUES (:org, :run, :eid, 1, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                     state_version = state_version + 1,
                     last_event_id = GREATEST(last_event_id, VALUES(last_event_id)),
                     updated_at = UTC_TIMESTAMP()',
                ['org' => $org, 'run' => $runId, 'eid' => $lastEventId ?? 0]
            );
        } catch (Throwable) {
            // Watermark table is introduced in a companion migration; never break core coordination if absent.
        }
    }

    private function normalizePath(string $path): string
    {
        if ($path === '' || strlen($path) > 512 || !mb_check_encoding($path, 'UTF-8') || str_contains($path, "\0") || str_contains($path, chr(92)) || str_starts_with($path, '/') || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            throw new RuntimeException('SWARM_INVALID_PATH');
        }
        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new RuntimeException('SWARM_INVALID_PATH');
            }
        }
        return $path;
    }

    private function validRepoScope(string $scope): bool
    {
        return (bool)preg_match('/\A[A-Za-z0-9._\/-]{1,64}\z/D', $scope) && !str_contains($scope, '..');
    }

    private function assertNoInternalOverlap(array $paths): void
    {
        for ($i = 0; $i < count($paths); $i++) {
            for ($j = $i + 1; $j < count($paths); $j++) {
                if ($this->pathsOverlap($paths[$i], $paths[$j])) {
                    throw new RuntimeException('SWARM_PATH_OVERLAP');
                }
            }
        }
    }

    private function pathsOverlap(string $a, string $b): bool
    {
        $a = strtolower($a);
        $b = strtolower($b);
        return $a === $b || str_starts_with($a, $b . '/') || str_starts_with($b, $a . '/');
    }

    private function pathHash(string $path): string
    {
        return hash('sha256', strtolower($path));
    }

    private function assertInputKeys(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
    }

    private function validateRunInput(int $org, int $actor, string $run, string $parent, string $sha, mixed $participants, string $runKind = 'code'): void
    {
        $validSha = $runKind !== 'code'
            ? ($sha === 'non-git' || preg_match('/\A(?:[a-f0-9]{7,64})\z/D', $sha) === 1)
            : preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/D', $sha) === 1;
        if ($org < 1 || $actor < 1 || !preg_match('/\A[a-f0-9]{32}\z/D', $run)
            || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $parent)
            || !$validSha
            || !is_array($participants) || count($participants) < 1 || count($participants) > $this->maxParticipants()) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
    }

    private function validateLeaseShape(array $lease): void
    {
        if (array_diff(array_keys($lease), ['agent_id', 'run_id', 'token', 'generation']) !== []
            || !is_string($lease['agent_id'] ?? null) || !is_string($lease['run_id'] ?? null)
            || !is_string($lease['token'] ?? null) || !is_int($lease['generation'] ?? null)
            || !$this->validAgentId($lease['agent_id']) || !$this->validAgentId($lease['run_id'])
            || !preg_match('/\A[a-f0-9]{64}\z/D', $lease['token']) || $lease['generation'] < 1) {
            throw new RuntimeException('LEASE_INVALID_ARGUMENT');
        }
    }

    private function assertLeaseAgent(string $agentId, array $lease): void
    {
        if (!hash_equals((string)$lease['agent_id'], $agentId)) {
            throw new RuntimeException('LEASE_AGENT_MISMATCH');
        }
    }

    private function validAgentId(string $id): bool
    {
        return (bool)preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $id) && !preg_match('/\bapk_/i', $id);
    }

    private function requireMysql(): void
    {
        if (!in_array($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'sqlite'], true) || $this->pdo->inTransaction()) {
            throw new RuntimeException('SWARM_MYSQL_TRANSACTION_REQUIRED');
        }
    }

    private function one(string $sql, array $params): ?array
    {
        $s = $this->pdo->prepare($this->dialectSql($sql));
        $s->execute($params);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private function all(string $sql, array $params): array
    {
        $s = $this->pdo->prepare($this->dialectSql($sql));
        $s->execute($params);
        return $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function exec(string $sql, array $params): void
    {
        $s = $this->pdo->prepare($this->dialectSql($sql));
        $s->execute($params);
    }

    private function dialectSql(string $sql): string
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return $sql;
        }
        $sql = str_replace(' FOR UPDATE', '', $sql);
        $sql = str_replace('UNIX_TIMESTAMP() server_now', "CAST(strftime('%s','now') AS INTEGER) server_now", $sql);
        return str_replace('UTC_TIMESTAMP()', 'CURRENT_TIMESTAMP', $sql);
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function publicEvent(array $r): array
    {
        return [
            'cursor' => (int)$r['id'],
            'event_id' => (string)$r['event_id'],
            'operation_id' => (string)$r['operation_id'],
            'event_kind' => (string)$r['event_kind'],
            'stage' => (string)$r['stage'],
            'owner_user_id' => (int)$r['owner_user_id'],
            'agent_id' => (string)$r['agent_id'],
            'task_public_id' => (string)$r['task_public_id'],
            'lease_run_id' => (string)$r['lease_run_id'],
            'lease_generation' => (int)$r['lease_generation'],
            'body' => array_key_exists('body', $r) ? (string)$r['body'] : '',
            'created_at' => (string)$r['created_at'],
        ];
    }
}
