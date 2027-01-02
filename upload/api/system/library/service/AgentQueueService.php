<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Dependency-aware pull queue for multi-agent swarms.
 * Uses FOR UPDATE SKIP LOCKED on MySQL 8.0+ / MariaDB 10.6+ with an automatic
 * optimistic row_version fallback on older MariaDB / SQLite installs.
 */
final class AgentQueueService
{
    public const DEFAULT_TTL_SECONDS = 300;
    public const MIN_TTL_SECONDS = 30;
    public const MAX_TTL_SECONDS = 1800;
    public const MAX_REASSIGNMENTS = 3;

    private ?bool $hasNeedsHumanTriage = null;
    private ?bool $hasReassignmentCount = null;
    private ?bool $hasTaskDependencies = null;
    private ?bool $hasTaskArchivedAt = null;
    private ?bool $skipLockedSupported = null;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * Peek available tasks without acquiring a lease.
     *
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public function peek(int $organizationId, array $filters = [], int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $candidates = $this->findCandidates($organizationId, $filters, $limit, false);
        return array_map(fn(array $row): array => $this->publicTaskRow($row), $candidates);
    }

    /**
     * Atomically claim the next unblocked task and issue an agent lease.
     *
     * @param array<string,mixed> $filters
     * @return array{ok:bool,task?:array<string,mixed>,lease?:array<string,mixed>,empty?:bool,error?:string}
     */
    public function claimNext(
        int $organizationId,
        int $actorId,
        string $agentId,
        string $runId,
        array $filters = [],
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS
    ): array {
        if ($organizationId < 1 || $actorId < 1 || !$this->validId($agentId) || !$this->validId($runId)) {
            return ['ok' => false, 'error' => 'QUEUE_INVALID_ARGUMENT'];
        }
        $ttlSeconds = max(self::MIN_TTL_SECONDS, min(self::MAX_TTL_SECONDS, $ttlSeconds));
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $useSkipLocked = $driver === 'mysql' && $this->supportsSkipLocked();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ownTx = !$this->pdo->inTransaction();
            try {
                if ($ownTx) {
                    $this->pdo->beginTransaction();
                }
                $candidates = $this->findCandidates($organizationId, $filters, 1, $useSkipLocked);
                if ($candidates === []) {
                    if ($useSkipLocked) {
                        $unlocked = $this->findCandidates($organizationId, $filters, 1, false);
                        if ($unlocked !== []) {
                            if ($ownTx && $this->pdo->inTransaction()) {
                                $this->pdo->commit();
                            }
                            return [
                                'ok' => true,
                                'empty' => false,
                                'busy' => true,
                                'reason' => 'contention',
                                'poll_after_ms' => random_int(1200, 3000),
                            ];
                        }
                    }
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->commit();
                    }
                    return ['ok' => true, 'empty' => true, 'poll_after_ms' => 30000];
                }
                $task = $candidates[0];
                $taskId = (int)$task['id'];
                $taskPublicId = (string)$task['public_id'];
                $rowVersion = isset($task['row_version']) ? (int)$task['row_version'] : 1;

                // Optimistic claim guard for older MariaDB / SQLite or when SKIP LOCKED is unavailable.
                if (!$useSkipLocked) {
                    $upd = $this->pdo->prepare(
                        'UPDATE tasks SET row_version = COALESCE(row_version, 1) + 1
                         WHERE id = :id AND organization_id = :org AND COALESCE(row_version, 1) = :ver AND deleted_at IS NULL AND assignee_user_id IS NULL'
                    );
                    $upd->bindValue(':id', $taskId, PDO::PARAM_INT);
                    $upd->bindValue(':org', $organizationId, PDO::PARAM_INT);
                    $upd->bindValue(':ver', $rowVersion, PDO::PARAM_INT);
                    $upd->execute();
                    if ($upd->rowCount() !== 1) {
                        if ($ownTx && $this->pdo->inTransaction()) {
                            $this->pdo->rollBack();
                        }
                        continue;
                    }
                }

                $nowTs = time();
                $expiresAt = $nowTs + $ttlSeconds;
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $resourceKey = 'task:' . $taskPublicId;

                if ($driver === 'mysql') {
                    $this->pdo->prepare(
                        "INSERT INTO agent_leases (organization_id, resource_key, owner_user_id, agent_id, run_id, token_hash, generation, expires_at, heartbeat_at)
                         VALUES (:org, :res, 0, '', '', '', 0, 0, 0)
                         ON DUPLICATE KEY UPDATE id = id"
                    )->execute(['org' => $organizationId, 'res' => $resourceKey]);
                    $leaseStmt = $this->pdo->prepare(
                        'SELECT generation, expires_at, UNIX_TIMESTAMP() AS server_now FROM agent_leases WHERE organization_id = :org AND resource_key = :res FOR UPDATE'
                    );
                } else {
                    $this->pdo->prepare(
                        "INSERT OR IGNORE INTO agent_leases (organization_id, resource_key, owner_user_id, agent_id, run_id, token_hash, generation, expires_at, heartbeat_at)
                         VALUES (:org, :res, 0, '', '', '', 0, 0, 0)"
                    )->execute(['org' => $organizationId, 'res' => $resourceKey]);
                    $leaseStmt = $this->pdo->prepare(
                        "SELECT generation, expires_at, CAST(strftime('%s','now') AS INTEGER) AS server_now FROM agent_leases WHERE organization_id = :org AND resource_key = :res"
                    );
                }
                $leaseStmt->execute(['org' => $organizationId, 'res' => $resourceKey]);
                $leaseRow = $leaseStmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($leaseRow) || (int)$leaseRow['expires_at'] > (int)$leaseRow['server_now']) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    continue;
                }
                $nextGeneration = max(1, (int)$leaseRow['generation'] + 1);

                $this->pdo->prepare(
                    'UPDATE agent_leases
                     SET owner_user_id = :actor, agent_id = :agent, run_id = :run, token_hash = :token_hash,
                         generation = :gen, expires_at = :expires, heartbeat_at = :heartbeat
                     WHERE organization_id = :org AND resource_key = :res'
                )->execute([
                    'actor' => $actorId,
                    'agent' => $agentId,
                    'run' => $runId,
                    'token_hash' => $tokenHash,
                    'gen' => $nextGeneration,
                    'expires' => $expiresAt,
                    'heartbeat' => $nowTs,
                    'org' => $organizationId,
                    'res' => $resourceKey,
                ]);

                // Assign task to the claiming worker so downstream permissions match and bump row_version.
                $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                $this->pdo->prepare(
                    "UPDATE tasks SET assignee_user_id = :actor, row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE id = :id AND organization_id = :org"
                )->execute(['actor' => $actorId, 'id' => $taskId, 'org' => $organizationId]);

                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }

                return [
                    'ok' => true,
                    'empty' => false,
                    'task' => $this->publicTaskRow($task),
                    'lease' => [
                        'resource_key' => $resourceKey,
                        'agent_id' => $agentId,
                        'run_id' => $runId,
                        'token' => $token,
                        'generation' => $nextGeneration,
                        'expires_at' => $expiresAt,
                        'ttl_seconds' => $ttlSeconds,
                    ],
                ];
            } catch (Throwable $e) {
                try {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                } catch (Throwable) {
                }
                AppLog::error('[AgentQueue] claimNext failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'QUEUE_CLAIM_FAILED'];
            }
        }

        return ['ok' => true, 'empty' => true];
    }

    /**
     * Release a claimed task lease and optionally return it to the queue.
     *
     * @param array{agent_id:string,run_id:string,token:string,generation:int} $lease
     * @return array{ok:bool,released?:bool,error?:string}
     */
    public function releaseAndRequeue(
        int $organizationId,
        int $actorId,
        string $taskPublicId,
        array $lease,
        bool $requeue = true
    ): array {
        if ($organizationId < 1 || $actorId < 1 || !preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            return ['ok' => false, 'error' => 'QUEUE_INVALID_ARGUMENT'];
        }
        $resourceKey = 'task:' . $taskPublicId;
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ownTx = !$this->pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }
            $sql = 'SELECT owner_user_id, agent_id, run_id, token_hash, generation FROM agent_leases WHERE organization_id = :org AND resource_key = :res';
            if ($driver === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['org' => $organizationId, 'res' => $resourceKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)
                || (int)$row['owner_user_id'] !== $actorId
                || (string)$row['agent_id'] !== (string)($lease['agent_id'] ?? '')
                || (string)$row['run_id'] !== (string)($lease['run_id'] ?? '')
                || (int)$row['generation'] !== (int)($lease['generation'] ?? -1)
                || !hash_equals((string)$row['token_hash'], hash('sha256', (string)($lease['token'] ?? '')))) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'error' => 'LEASE_OWNERSHIP_LOST'];
            }

            $this->pdo->prepare('UPDATE agent_leases SET expires_at = 0, heartbeat_at = 0 WHERE organization_id = :org AND resource_key = :res')
                ->execute(['org' => $organizationId, 'res' => $resourceKey]);
            $delClaims = $this->pdo->prepare('DELETE FROM agent_source_path_claims WHERE organization_id = :org AND task_public_id = :task AND owner_user_id = :actor');
            $delClaims->execute(['org' => $organizationId, 'task' => $taskPublicId, 'actor' => $actorId]);

            // Bump swarm_watermarks for every run containing this task so conditional ETags invalidate (A09).
            if ($delClaims->rowCount() > 0 || $requeue) {
                try {
                    $rStmt = $this->pdo->prepare('SELECT DISTINCT swarm_run_id FROM agent_swarm_participants WHERE organization_id = :org AND task_public_id = :task');
                    $rStmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
                    $nowExpr = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                    foreach (($rStmt->fetchAll(PDO::FETCH_COLUMN) ?: []) as $srunId) {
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
            }

            if ($requeue) {
                $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                $this->pdo->prepare("UPDATE tasks SET assignee_user_id = NULL, row_version = COALESCE(row_version, 1) + 1, updated_at = {$nowSql} WHERE organization_id = :org AND public_id = :task AND deleted_at IS NULL")
                    ->execute(['org' => $organizationId, 'task' => $taskPublicId]);
            }

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return ['ok' => true, 'released' => true];
        } catch (Throwable $e) {
            try {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            AppLog::error('[AgentQueue] releaseAndRequeue failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'QUEUE_RELEASE_FAILED'];
        }
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    private function findCandidates(int $organizationId, array $filters, int $limit, bool $forUpdateSkipLocked): array
    {
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';
        $params = ['org' => $organizationId];
        $where = [
            't.organization_id = :org',
            't.deleted_at IS NULL',
            't.assignee_user_id IS NULL',
            'COALESCE((SELECT s2.is_closed FROM statuses s2 WHERE s2.code = t.status_code AND (s2.organization_id = t.organization_id OR s2.organization_id IS NULL) ORDER BY CASE WHEN s2.organization_id = t.organization_id THEN 0 ELSE 1 END LIMIT 1), 0) = 0',
            '(t.project_id IS NULL OR p.id IS NOT NULL)',
        ];
        if ($this->hasProjectArchivedAtColumn()) {
            $where[] = '(t.project_id IS NULL OR p.archived_at IS NULL)';
        }
        if ($this->hasTaskArchivedAtColumn()) {
            $where[] = 't.archived_at IS NULL';
        }
        if ($this->hasNeedsHumanTriageColumn()) {
            $where[] = 'COALESCE(t.needs_human_triage, 0) = 0';
        }
        if ($this->hasReassignmentCountColumn()) {
            $where[] = 'COALESCE(t.agent_reassignment_count, 0) < ' . self::MAX_REASSIGNMENTS;
        }

        $statusCode = isset($filters['status']) && is_string($filters['status']) && trim($filters['status']) !== ''
            ? trim($filters['status'])
            : 'new';
        $where[] = 't.status_code = :status_code';
        $params['status_code'] = $statusCode;

        if (!empty($filters['project_public_id']) && is_string($filters['project_public_id'])) {
            $where[] = 'p.public_id = :project_public_id';
            $params['project_public_id'] = trim($filters['project_public_id']);
        }

        if (!empty($filters['tags']) && is_array($filters['tags'])) {
            $tags = array_values(array_filter(array_map(static fn($t): string => is_string($t) ? trim($t) : '', $filters['tags']), static fn(string $t): bool => $t !== ''));
            if ($tags !== []) {
                $codePlaceholders = [];
                $titlePlaceholders = [];
                foreach ($tags as $idx => $tag) {
                    $cPh = ':tag_code_' . $idx;
                    $tPh = ':tag_title_' . $idx;
                    $codePlaceholders[] = $cPh;
                    $titlePlaceholders[] = $tPh;
                    $params['tag_code_' . $idx] = $tag;
                    $params['tag_title_' . $idx] = $tag;
                }
                $codeIn = implode(',', $codePlaceholders);
                $titleIn = implode(',', $titlePlaceholders);
                $where[] = "EXISTS (
                    SELECT 1 FROM entity_tags et
                    JOIN tags tg ON tg.id = et.tag_id
                    WHERE et.entity_type = 'task'
                      AND et.entity_public_id = t.public_id
                      AND et.organization_id = t.organization_id
                      AND (tg.code IN ({$codeIn}) OR tg.title IN ({$titleIn}))
                )";
            }
        }

        // Exclude tasks blocked by any unfinished incoming BLOCKS relation.
        $where[] = "NOT EXISTS (
            SELECT 1 FROM task_relations_v2 tr
            JOIN tasks blocker ON blocker.id = tr.source_task_id
            LEFT JOIN statuses bs ON bs.code = blocker.status_code AND (bs.organization_id = blocker.organization_id OR bs.organization_id IS NULL)
            WHERE tr.target_task_id = t.id
              AND tr.organization_id = t.organization_id
              AND LOWER(tr.relation_type) = 'blocks'
              AND tr.deleted_at IS NULL
              AND blocker.deleted_at IS NULL
              AND COALESCE(bs.is_closed, 0) = 0
        )";

        // Also exclude tasks blocked by any unfinished row in task_dependencies.
        if ($this->hasTaskDependenciesTable()) {
            $where[] = "NOT EXISTS (
                SELECT 1 FROM task_dependencies td
                JOIN tasks dep ON dep.id = td.depends_on_task_id
                LEFT JOIN statuses ds ON ds.code = dep.status_code AND (ds.organization_id = dep.organization_id OR ds.organization_id IS NULL)
                WHERE td.task_id = t.id
                  AND td.organization_id = t.organization_id
                  AND dep.deleted_at IS NULL
                  AND COALESCE(ds.is_closed, 0) = 0
            )";
        }

        // Exclude tasks with an active unexpired lease.
        $resExpr = $driver === 'sqlite' ? "'task:' || t.public_id" : "CONCAT('task:', t.public_id)";
        $where[] = "NOT EXISTS (
            SELECT 1 FROM agent_leases al
            WHERE al.organization_id = t.organization_id
              AND al.resource_key = {$resExpr}
              AND al.expires_at > {$nowExpr}
        )";

        $sql = 'SELECT t.id, t.public_id, t.title, t.project_id, p.public_id AS project_public_id,
                       t.status_code, t.priority_code, pr.weight AS priority_weight,
                       t.assignee_user_id, t.row_version
                FROM tasks t
                LEFT JOIN projects p ON p.id = t.project_id AND p.organization_id = t.organization_id AND p.deleted_at IS NULL
                LEFT JOIN priorities pr ON pr.code = t.priority_code
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY COALESCE(pr.weight, 0) DESC, t.id ASC
                LIMIT ' . (int)$limit;

        if ($forUpdateSkipLocked) {
            $sql .= ' FOR UPDATE SKIP LOCKED';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function hasNeedsHumanTriageColumn(): bool
    {
        if ($this->hasNeedsHumanTriage !== null) {
            return $this->hasNeedsHumanTriage;
        }
        return $this->hasNeedsHumanTriage = $this->hasTaskColumn('needs_human_triage');
    }

    private function hasReassignmentCountColumn(): bool
    {
        if ($this->hasReassignmentCount !== null) {
            return $this->hasReassignmentCount;
        }
        return $this->hasReassignmentCount = $this->hasTaskColumn('agent_reassignment_count');
    }

    private ?bool $hasProjectArchivedAt = null;

    private function hasTaskArchivedAtColumn(): bool
    {
        if ($this->hasTaskArchivedAt !== null) {
            return $this->hasTaskArchivedAt;
        }
        return $this->hasTaskArchivedAt = $this->hasTaskColumn('archived_at');
    }

    private function hasProjectArchivedAtColumn(): bool
    {
        if ($this->hasProjectArchivedAt !== null) {
            return $this->hasProjectArchivedAt;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'projects\' AND COLUMN_NAME = \'archived_at\'');
                $stmt->execute();
                return $this->hasProjectArchivedAt = (int)($stmt->fetchColumn() ?? 0) > 0;
            }
            $stmt = $this->pdo->query('PRAGMA table_info(projects)');
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $col) {
                if (($col['name'] ?? '') === 'archived_at') {
                    return $this->hasProjectArchivedAt = true;
                }
            }
            return $this->hasProjectArchivedAt = false;
        } catch (Throwable) {
            return $this->hasProjectArchivedAt = false;
        }
    }

    private function hasTaskColumn(string $column): bool
    {
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'tasks\' AND COLUMN_NAME = :col');
                $stmt->execute(['col' => $column]);
                return (int)($stmt->fetchColumn() ?? 0) > 0;
            }
            $stmt = $this->pdo->query('PRAGMA table_info(tasks)');
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $col) {
                if (($col['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            return false;
        }
    }

    private function hasTaskDependenciesTable(): bool
    {
        if ($this->hasTaskDependencies !== null) {
            return $this->hasTaskDependencies;
        }
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'task_dependencies'");
                return $this->hasTaskDependencies = ((int)($stmt?->fetchColumn() ?? 0) > 0);
            }
            $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'task_dependencies'");
            return $this->hasTaskDependencies = ($stmt && $stmt->fetchColumn() !== false);
        } catch (Throwable) {
            return $this->hasTaskDependencies = false;
        }
    }

    private function supportsSkipLocked(): bool
    {
        if ($this->skipLockedSupported !== null) {
            return $this->skipLockedSupported;
        }
        try {
            $version = (string)$this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            if (stripos($version, 'mariadb') !== false) {
                if (preg_match('/(\d+\.\d+)/', $version, $m)) {
                    return $this->skipLockedSupported = version_compare($m[1], '10.6', '>=');
                }
                return $this->skipLockedSupported = false;
            }
            if (preg_match('/(\d+\.\d+)/', $version, $m)) {
                return $this->skipLockedSupported = version_compare($m[1], '8.0', '>=');
            }
            return $this->skipLockedSupported = false;
        } catch (Throwable) {
            return $this->skipLockedSupported = false;
        }
    }

    private function validId(string $id): bool
    {
        return (bool)preg_match('/\A[A-Za-z0-9._-]{1,96}\z/D', $id) && !preg_match('/\bapk_/i', $id);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function publicTaskRow(array $row): array
    {
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'project_public_id' => isset($row['project_public_id']) ? (string)$row['project_public_id'] : null,
            'status' => isset($row['status_code']) ? (string)$row['status_code'] : null,
            'priority_weight' => (int)($row['priority_weight'] ?? 0),
        ];
    }
}
