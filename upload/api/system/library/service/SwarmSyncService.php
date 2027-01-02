<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use RuntimeException;

/**
 * Lightweight pseudo-realtime sync endpoint for multi-agent swarms on shared hosting.
 * Checks a single PK watermark row (`swarm_watermarks`) to return 304 Not Modified
 * immediately when state has not changed, freeing the PHP-FPM worker in <5ms.
 */
final class SwarmSyncService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array{not_modified:bool,state_version:int,etag:string,payload?:array<string,mixed>}
     */
    public function sync(
        int $organizationId,
        int $actorId,
        string $runId,
        int $afterEventId = 0,
        ?string $ifNoneMatch = null,
        int $limit = 50
    ): array {
        if ($organizationId < 1 || $actorId < 1 || !preg_match('/\A[a-f0-9]{32}\z/D', $runId)) {
            throw new RuntimeException('SWARM_INVALID_ARGUMENT');
        }
        $afterEventId = max(0, $afterEventId);
        $limit = max(1, min(100, $limit));

        // Verify caller is authorized and fetch watermark in a single query.
        $runStmt = $this->pdo->prepare(
            'SELECT r.swarm_run_id, r.parent_task_public_id, r.project_public_id, r.repo_scope, r.status, r.base_sha, r.finished_at,
                    w.last_event_id AS wm_last_event_id, w.state_version AS wm_state_version
             FROM agent_swarm_runs r
             LEFT JOIN swarm_watermarks w ON w.organization_id = r.organization_id AND w.swarm_run_id = r.swarm_run_id
             WHERE r.organization_id = :org AND r.swarm_run_id = :run
               AND (r.created_by_user_id = :actor
                    OR EXISTS (
                        SELECT 1 FROM agent_swarm_participants p
                        JOIN tasks t ON t.public_id = p.task_public_id AND t.organization_id = p.organization_id
                        WHERE p.organization_id = r.organization_id AND p.swarm_run_id = r.swarm_run_id
                          AND t.deleted_at IS NULL
                          AND (t.assignee_user_id = :pa OR p.participant_user_id = :da)
                    ))
             LIMIT 1'
        );
        $runStmt->execute(['org' => $organizationId, 'run' => $runId, 'actor' => $actorId, 'pa' => $actorId, 'da' => $actorId]);
        $run = $runStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($run)) {
            throw new RuntimeException('SWARM_RUN_NOT_FOUND');
        }

        $stateVersion = isset($run['wm_state_version']) && $run['wm_state_version'] !== null
            ? (int)$run['wm_state_version']
            : 1;
        unset($run['wm_last_event_id'], $run['wm_state_version']);
        $etag = '"' . $stateVersion . ':' . $afterEventId . ':' . $limit . '"';

        if ($ifNoneMatch !== null && trim($ifNoneMatch) !== '') {
            $normalized = trim($ifNoneMatch);
            if ($normalized === $etag || $normalized === 'W/' . $etag || ($afterEventId === 0 && trim($normalized, '"') === (string)$stateVersion)) {
                $statusForHint = (string)($run['status'] ?? 'active');
                $pollAfterMs = match ($statusForHint) {
                    'completed', 'cancelled' => 0,
                    'paused' => 60000,
                    default => 15000,
                };
                return [
                    'not_modified' => true,
                    'state_version' => $stateVersion,
                    'etag' => $etag,
                    'poll_after_ms' => $pollAfterMs,
                ];
            }
        }

        $fetchLimit = $limit + 1;
        $eventsStmt = $this->pdo->prepare(
            'SELECT id, event_id, operation_id, event_kind, stage, owner_user_id, agent_id, task_public_id, lease_run_id, lease_generation, body, created_at
             FROM agent_swarm_events
             WHERE organization_id = :org AND swarm_run_id = :run AND id > :after_id
             ORDER BY id ASC
             LIMIT ' . $fetchLimit
        );
        $eventsStmt->execute(['org' => $organizationId, 'run' => $runId, 'after_id' => $afterEventId]);
        $events = $eventsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasMore = count($events) > $limit;
        if ($hasMore) {
            $events = array_slice($events, 0, $limit);
        }

        $claimsStmt = $this->pdo->prepare(
            'SELECT repo_scope, normalized_path, task_public_id, agent_id, lease_generation, created_at
             FROM agent_source_path_claims
             WHERE organization_id = :org AND swarm_run_id = :run
             ORDER BY normalized_path ASC'
        );
        $claimsStmt->execute(['org' => $organizationId, 'run' => $runId]);
        $claims = $claimsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $tasksStmt = $this->pdo->prepare(
            'SELECT p.task_public_id, p.agent_id, t.status_code AS status, t.updated_at
             FROM agent_swarm_participants p
             JOIN tasks t ON t.public_id = p.task_public_id AND t.organization_id = p.organization_id
             WHERE p.organization_id = :org AND p.swarm_run_id = :run AND t.deleted_at IS NULL
             ORDER BY p.task_public_id ASC'
        );
        $tasksStmt->execute(['org' => $organizationId, 'run' => $runId]);
        $tasks = $tasksStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $nextCursor = $events !== [] ? (int)end($events)['id'] : $afterEventId;
        $status = (string)($run['status'] ?? 'active');
        $terminal = in_array($status, ['completed', 'cancelled'], true);
        $stopPolling = $terminal && !$hasMore;
        if ($stopPolling) {
            $pollAfterMs = null;
        } elseif ($hasMore) {
            $pollAfterMs = 0;
        } elseif ($status === 'paused') {
            $pollAfterMs = 60000;
        } elseif ($events !== []) {
            $lastCreatedRaw = (string)(end($events)['created_at'] ?? '');
            $lastTs = $lastCreatedRaw !== '' ? strtotime($lastCreatedRaw . ' UTC') : false;
            $ageSec = $lastTs !== false ? max(0, time() - $lastTs) : 0;
            $pollAfterMs = $ageSec < 30 ? 3000 : 15000;
        } else {
            $pollAfterMs = 15000;
        }

        return [
            'not_modified' => false,
            'state_version' => $stateVersion,
            'etag' => $etag,
            'payload' => [
                'run' => $run,
                'state_version' => $stateVersion,
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'poll_after_ms' => $pollAfterMs,
                'stop_polling' => $stopPolling,
                'events' => $events,
                'path_claims' => $claims,
                'tasks' => $tasks,
            ],
        ];
    }
}
