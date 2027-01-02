<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Packs task context into a strict token budget in <= 6 indexed SQL queries,
 * separating trusted instructions from untrusted external content and returning
 * `truncated_refs` for any omitted history.
 */
final class AgentContextPackService
{
    public const MIN_TOKENS = 500;
    public const MAX_TOKENS = 16000;
    public const DEFAULT_TOKENS = 4000;
    private const ALLOWED_ROLES = ['coder', 'reviewer', 'qa', 'coordinator'];
    private const ALLOWED_SECTIONS = ['spec', 'subtasks', 'comments', 'lessons', 'swarm', 'dependencies', 'git', 'evidence'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<string>|null $include
     * @return array<string,mixed>
     */
    public function pack(
        int $organizationId,
        int $actorId,
        string $taskPublicId,
        string $role = 'coder',
        int $maxTokens = self::DEFAULT_TOKENS,
        ?array $include = null
    ): array {
        if ($organizationId < 1 || $actorId < 1 || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            return ['error' => 'CONTEXT_PACK_INVALID_ARGUMENT'];
        }
        $role = in_array(strtolower($role), self::ALLOWED_ROLES, true) ? strtolower($role) : 'coder';
        $budget = max(self::MIN_TOKENS, min(self::MAX_TOKENS, $maxTokens));
        $sections = $include !== null
            ? array_values(array_intersect(array_map('strtolower', $include), self::ALLOWED_SECTIONS))
            : self::ALLOWED_SECTIONS;

        // 1. Core task row (mandatory, never truncated)
        $taskStmt = $this->pdo->prepare(
            'SELECT t.id, t.public_id, t.task_key, t.title, t.description, t.project_id, p.public_id AS project_public_id,
                    t.status_code AS status, pr.weight AS priority_weight, t.assignee_user_id, t.row_version,
                    t.state_snapshot_json, t.state_snapshot_checkpoint_id, t.state_snapshot_updated_at,
                    t.origin_trust, t.needs_human_triage, t.triage_reason, t.updated_at
             FROM tasks t
             LEFT JOIN projects p ON p.id = t.project_id AND p.organization_id = t.organization_id AND p.deleted_at IS NULL
             LEFT JOIN priorities pr ON pr.code = t.priority_code
             WHERE t.organization_id = :org AND t.public_id = :pid AND t.deleted_at IS NULL
             LIMIT 1'
        );
        $taskStmt->execute(['org' => $organizationId, 'pid' => $taskPublicId]);
        $task = $taskStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($task)) {
            return ['error' => 'TASK_NOT_FOUND'];
        }

        $taskId = (int)$task['id'];
        $projectPublicId = isset($task['project_public_id']) ? (string)$task['project_public_id'] : '';
        $originTrust = strtolower((string)($task['origin_trust'] ?? 'trusted')) === 'untrusted' ? 'untrusted' : 'trusted';
        $checkpointId = isset($task['state_snapshot_checkpoint_id']) && $task['state_snapshot_checkpoint_id'] !== null
            ? (int)$task['state_snapshot_checkpoint_id']
            : 0;

        $snapshot = null;
        if (is_string($task['state_snapshot_json'] ?? null) && $task['state_snapshot_json'] !== '') {
            $decoded = json_decode($task['state_snapshot_json'], true);
            if (is_array($decoded)) {
                $snapshot = $decoded;
            }
        }

        // Active lease info (no secret token ever exposed)
        $lease = $this->fetchLease($organizationId, $taskPublicId);
        $blockers = in_array('dependencies', $sections, true) ? $this->fetchBlockers($organizationId, $taskId) : [];

        $core = [
            'public_id' => (string)$task['public_id'],
            'task_key' => $task['task_key'] ?? null,
            'title' => (string)$task['title'],
            'project_public_id' => $task['project_public_id'] ?? null,
            'status' => $task['status'] ?? null,
            'priority_weight' => (int)($task['priority_weight'] ?? 0),
            'row_version' => (int)($task['row_version'] ?? 1),
            'origin_trust' => $originTrust,
            'needs_human_triage' => !empty($task['needs_human_triage']),
            'triage_reason' => $task['triage_reason'] ?? null,
            'active_lease' => $lease,
            'open_blockers' => $blockers,
        ];

        $result = [
            'role' => $role,
            'budget_tokens' => $budget,
            'task' => $core,
            'trusted_instructions' => [],
            'untrusted_content' => [],
            'truncated_refs' => [],
        ];

        $usedTokens = $this->estimateTokens($result);

        // 2. Working contract: description + snapshot
        $desc = trim((string)($task['description'] ?? ''));
        if ($desc !== '') {
            if ($originTrust === 'untrusted') {
                $entry = ['trust' => 'untrusted', 'source' => 'task_description', 'text' => $desc];
                $t = $this->estimateTokens($entry);
                if ($usedTokens + $t <= $budget) {
                    $result['untrusted_content'][] = $entry;
                    $usedTokens += $t;
                } else {
                    $result['truncated_refs'][] = ['section' => 'description', 'fetch_tool' => 'crm_get_task', 'args' => ['public_id' => $taskPublicId]];
                }
            } else {
                $t = $this->estimateTokens($desc);
                if ($usedTokens + $t <= $budget) {
                    $result['trusted_instructions']['description'] = $desc;
                    $usedTokens += $t;
                } else {
                    $result['truncated_refs'][] = ['section' => 'description', 'fetch_tool' => 'crm_get_task', 'args' => ['public_id' => $taskPublicId]];
                }
            }
        }
        if ($snapshot !== null) {
            $t = $this->estimateTokens($snapshot);
            if ($usedTokens + $t <= $budget) {
                $result['trusted_instructions']['state_snapshot'] = $snapshot;
                $result['trusted_instructions']['state_snapshot_checkpoint_id'] = $checkpointId;
                $usedTokens += $t;
            }
        }

        // Priority 3/4 ordering by role
        $optionalOrder = match ($role) {
            'reviewer', 'qa' => ['evidence', 'git', 'lessons', 'comments', 'swarm'],
            'coordinator' => ['swarm', 'git', 'evidence', 'comments', 'lessons'],
            default => ['lessons', 'swarm', 'evidence', 'git', 'comments'],
        };

        foreach ($optionalOrder as $section) {
            if (!in_array($section, $sections, true)) {
                continue;
            }
            $remaining = $budget - $usedTokens;
            if ($remaining <= 64) {
                $result['truncated_refs'][] = ['section' => $section, 'omitted_reason' => 'budget_exhausted'];
                continue;
            }
            if ($section === 'lessons' && $projectPublicId !== '') {
                $lessons = $this->fetchLessons($organizationId, $projectPublicId, 5);
                if ($lessons !== []) {
                    $t = $this->estimateTokens($lessons);
                    if ($t <= $remaining) {
                        $result['trusted_instructions']['project_lessons'] = $lessons;
                        $usedTokens += $t;
                    } else {
                        $result['truncated_refs'][] = ['section' => 'lessons', 'omitted_count' => count($lessons), 'fetch_tool' => 'crm_project_lesson', 'args' => ['action' => 'list']];
                    }
                }
            } elseif ($section === 'evidence') {
                $evidences = $this->fetchEvidences($organizationId, $taskId, 3);
                if ($evidences !== []) {
                    $t = $this->estimateTokens($evidences);
                    if ($t <= $remaining) {
                        $result['trusted_instructions']['verification_evidences'] = $evidences;
                        $usedTokens += $t;
                    } else {
                        $result['truncated_refs'][] = ['section' => 'evidence', 'omitted_count' => count($evidences)];
                    }
                }
            } elseif ($section === 'git') {
                $gitLinks = $this->fetchGitLinks($organizationId, $taskId, 5);
                if ($gitLinks !== []) {
                    $t = $this->estimateTokens($gitLinks);
                    if ($t <= $remaining) {
                        $result['trusted_instructions']['git_links'] = $gitLinks;
                        $usedTokens += $t;
                    }
                }
            } elseif ($section === 'swarm') {
                $claims = $this->fetchSwarmClaims($organizationId, $taskPublicId, 10);
                if ($claims !== []) {
                    $t = $this->estimateTokens($claims);
                    if ($t <= $remaining) {
                        $result['trusted_instructions']['swarm_path_claims'] = $claims;
                        $usedTokens += $t;
                    }
                }
            } elseif ($section === 'comments') {
                [$included, $omittedCount, $firstId] = $this->fetchCommentsWithinBudget($organizationId, $taskId, $checkpointId, $remaining);
                foreach ($included as $c) {
                    if ($c['trust'] === 'untrusted') {
                        $result['untrusted_content'][] = $c;
                    } else {
                        $result['trusted_instructions']['comments'][] = $c;
                    }
                    $usedTokens += $this->estimateTokens($c);
                }
                if ($omittedCount > 0) {
                    $result['truncated_refs'][] = [
                        'section' => 'comments',
                        'has_more' => true,
                        'omitted_count' => $omittedCount,
                        'included_count' => count($included),
                        'before_id' => $firstId,
                        'fetch_tool' => 'crm_list_task_comments',
                        'args' => ['task_public_id' => $taskPublicId, 'page' => 1, 'limit' => 50],
                    ];
                }
            }
        }

        // Enforce max_tokens ceiling on open_blockers (A14): keep full count, trim titles/items if needed.
        $rawBlockers = $result['task']['open_blockers'] ?? [];
        $blockerTotal = is_array($rawBlockers) ? count($rawBlockers) : 0;
        if ($blockerTotal > 0 && $this->estimateTokens($result) > $maxTokens) {
            $result['task']['open_blockers_total'] = $blockerTotal;
            $compactBlockers = [];
            $result['task']['open_blockers'] = [];
            $result['truncated_refs'][] = [
                'section' => 'open_blockers',
                'has_more' => true,
                'omitted_count' => $blockerTotal,
                'fetch_tool' => 'crm_get_task',
                'args' => ['public_id' => $taskPublicId],
            ];
            $tRefIdx = count($result['truncated_refs']) - 1;
            foreach ($rawBlockers as $blk) {
                $candidate = [
                    'public_id' => (string)($blk['public_id'] ?? ''),
                    'status' => (string)($blk['status'] ?? ''),
                ];
                $result['task']['open_blockers'][] = $candidate;
                $result['truncated_refs'][$tRefIdx]['omitted_count'] = max(0, $blockerTotal - count($result['task']['open_blockers']));
                if ($this->estimateTokens($result) > $maxTokens) {
                    array_pop($result['task']['open_blockers']);
                    $result['truncated_refs'][$tRefIdx]['omitted_count'] = max(0, $blockerTotal - count($result['task']['open_blockers']));
                    break;
                }
                $compactBlockers[] = $candidate;
            }
            $result['task']['open_blockers'] = $compactBlockers;
        }

        // Final post-metadata budget enforcement (A14): measure actual redacted payload.
        $result['estimated_tokens'] = 0;
        /** @var array<string,mixed> $redacted */
        $redacted = SecretOutputRedactor::redactValue($result);
        while ($this->estimateTokens($redacted) > $maxTokens && !empty($redacted['untrusted_content'])) {
            array_pop($redacted['untrusted_content']);
        }
        while ($this->estimateTokens($redacted) > $maxTokens && !empty($redacted['trusted_instructions']['comments'])) {
            array_pop($redacted['trusted_instructions']['comments']);
        }
        while ($this->estimateTokens($redacted) > $maxTokens && !empty($redacted['task']['open_blockers'])) {
            array_pop($redacted['task']['open_blockers']);
        }
        $redacted['estimated_tokens'] = $this->estimateTokens($redacted);
        return $redacted;
    }

    public function estimateTokens(mixed $value): int
    {
        $text = is_string($value) ? $value : (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return (int)ceil(mb_strlen($text, 'UTF-8') / 3.5);
    }

    /** @return array<string,mixed>|null */
    private function fetchLease(int $orgId, string $taskPublicId): ?array
    {
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';
            $stmt = $this->pdo->prepare(
                "SELECT agent_id, run_id, generation, expires_at, ({$nowExpr}) AS server_now
                 FROM agent_leases
                 WHERE organization_id = :org AND resource_key = :res AND expires_at > {$nowExpr}
                 LIMIT 1"
            );
            $stmt->execute(['org' => $orgId, 'res' => 'task:' . $taskPublicId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            return [
                'agent_id' => (string)$row['agent_id'],
                'generation' => (int)$row['generation'],
                'expires_in_seconds' => max(0, (int)$row['expires_at'] - (int)$row['server_now']),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<array<string,mixed>> */
    private function fetchBlockers(int $orgId, int $taskId): array
    {
        $byId = [];
        try {
            $stmt = $this->pdo->prepare(
                "SELECT blocker.public_id, blocker.title, blocker.status_code AS status
                 FROM task_relations_v2 tr
                 JOIN tasks blocker ON blocker.id = tr.source_task_id
                 LEFT JOIN statuses s ON s.code = blocker.status_code AND (s.organization_id = blocker.organization_id OR s.organization_id IS NULL)
                 WHERE tr.target_task_id = :tid AND tr.organization_id = :org
                   AND LOWER(tr.relation_type) = 'blocks' AND tr.deleted_at IS NULL
                   AND blocker.deleted_at IS NULL AND COALESCE(s.is_closed, 0) = 0
                 LIMIT 20"
            );
            $stmt->execute(['tid' => $taskId, 'org' => $orgId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $pid = (string)($row['public_id'] ?? '');
                if ($pid !== '') {
                    $byId[$pid] = $row;
                }
            }
        } catch (Throwable) {
        }
        try {
            $stmt = $this->pdo->prepare(
                "SELECT dep.public_id, dep.title, dep.status_code AS status
                 FROM task_dependencies td
                 JOIN tasks dep ON dep.id = td.depends_on_task_id
                 LEFT JOIN statuses s ON s.code = dep.status_code AND (s.organization_id = dep.organization_id OR s.organization_id IS NULL)
                 WHERE td.task_id = :tid AND td.organization_id = :org
                   AND dep.deleted_at IS NULL AND COALESCE(s.is_closed, 0) = 0
                 LIMIT 20"
            );
            $stmt->execute(['tid' => $taskId, 'org' => $orgId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $pid = (string)($row['public_id'] ?? '');
                if ($pid !== '' && !isset($byId[$pid])) {
                    $byId[$pid] = $row;
                }
            }
        } catch (Throwable) {
        }
        return array_slice(array_values($byId), 0, 20);
    }

    /** @return list<array<string,mixed>> */
    private function fetchLessons(int $orgId, string $projectPublicId, int $limit): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT public_id, title, situation, lesson FROM project_lessons
                 WHERE organization_id = :org AND project_public_id = :pid AND status = 'approved' AND deleted_at IS NULL
                 ORDER BY id DESC LIMIT " . (int)$limit
            );
            $stmt->execute(['org' => $orgId, 'pid' => $projectPublicId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private function fetchEvidences(int $orgId, int $taskId, int $limit): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT public_id, target_status, commit_sha, branch_name, exit_code, summary, created_at
                 FROM task_verification_evidences
                 WHERE organization_id = :org AND task_id = :tid
                 ORDER BY id DESC LIMIT ' . (int)$limit
            );
            $stmt->execute(['org' => $orgId, 'tid' => $taskId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private function fetchGitLinks(int $orgId, int $taskId, int $limit): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT repo_full_name, branch_name, pr_number, pr_url, head_sha, ci_status, ci_summary, updated_at
                 FROM task_git_links
                 WHERE organization_id = :org AND task_id = :tid
                 ORDER BY id DESC LIMIT ' . (int)$limit
            );
            $stmt->execute(['org' => $orgId, 'tid' => $taskId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private function fetchSwarmClaims(int $orgId, string $taskPublicId, int $limit): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT repo_scope, normalized_path, task_public_id, agent_id
                 FROM agent_source_path_claims
                 WHERE organization_id = :org AND task_public_id <> :task
                 ORDER BY id DESC LIMIT ' . (int)$limit
            );
            $stmt->execute(['org' => $orgId, 'task' => $taskPublicId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{0:list<array<string,mixed>>,1:int,2:?int} */
    private function fetchCommentsWithinBudget(int $orgId, int $taskId, int $checkpointId, int $remainingTokens): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT c.id, c.public_id, c.body, c.created_at, u.public_id AS author_public_id, COALESCE(u.is_external, 0) AS is_external
                 FROM comments c
                 LEFT JOIN users u ON u.id = c.author_user_id
                 WHERE c.task_id = :tid AND c.organization_id = :org AND c.id > :cp AND c.deleted_at IS NULL
                 ORDER BY c.id DESC
                 LIMIT 51'
            );
            $stmt->execute(['tid' => $taskId, 'org' => $orgId, 'cp' => $checkpointId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [[], 0, null];
        }

        $hasMoreBeyondCap = count($rows) > 50;
        if ($hasMoreBeyondCap) {
            $rows = array_slice($rows, 0, 50);
        }

        $included = [];
        $used = 0;
        $omitted = $hasMoreBeyondCap ? 1 : 0;
        $firstId = null;
        foreach ($rows as $row) {
            $isExt = !empty($row['is_external']);
            $entry = [
                'id' => (int)$row['id'],
                'public_id' => (string)($row['public_id'] ?? ''),
                'author' => (string)($row['author_public_id'] ?? ''),
                'trust' => $isExt ? 'untrusted' : 'trusted',
                'text' => (string)($row['body'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
            ];
            $t = $this->estimateTokens($entry);
            if ($used + $t <= $remainingTokens) {
                $included[] = $entry;
                $used += $t;
                $firstId = (int)$row['id'];
            } else {
                $omitted++;
            }
        }
        $included = array_reverse($included);
        return [$included, $omitted, $firstId];
    }
}
