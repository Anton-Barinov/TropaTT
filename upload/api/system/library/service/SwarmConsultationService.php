<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Stateless consultation transition validator without transferring task ownership (N10).
 * Enforces single-taker semantics, expiry without cron, and source-revision freshness.
 */
final class SwarmConsultationService
{
    /**
     * @param array<string,mixed> $consultation
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function transition(array $consultation, string $event, array $input = [], ?int $nowTs = null): array
    {
        $nowTs ??= time();
        $status = strtolower(trim((string)($consultation['status'] ?? 'open')));
        $expiresAt = isset($consultation['expires_at_ts']) ? (int)$consultation['expires_at_ts'] : null;
        $takenBy = isset($consultation['taken_by_user_id']) ? (int)$consultation['taken_by_user_id'] : 0;
        $sourceRevision = isset($consultation['source_revision']) ? (string)$consultation['source_revision'] : '';
        $event = strtolower(trim($event));

        if (in_array($status, ['open', 'taken'], true) && $expiresAt !== null && $nowTs >= $expiresAt) {
            return [
                'ok' => false,
                'status' => 'expired',
                'error' => 'CONSULTATION_EXPIRED',
                'task_lease_transferred' => false,
            ];
        }

        if ($event === 'take') {
            $actorId = (int)($input['actor_user_id'] ?? 0);
            if ($actorId < 1) {
                return ['ok' => false, 'status' => $status, 'error' => 'INVALID_ACTOR', 'task_lease_transferred' => false];
            }
            if ($status !== 'open') {
                return [
                    'ok' => false,
                    'status' => $status,
                    'error' => $status === 'taken' ? 'CONSULTATION_ALREADY_TAKEN' : 'CONSULTATION_CLOSED',
                    'task_lease_transferred' => false,
                ];
            }
            return [
                'ok' => true,
                'status' => 'taken',
                'taken_by_user_id' => $actorId,
                'task_lease_transferred' => false,
                'can_mutate_source_task' => false,
            ];
        }

        if ($event === 'answer') {
            $actorId = (int)($input['actor_user_id'] ?? 0);
            $fact = trim((string)($input['fact'] ?? ''));
            $currentRev = isset($input['current_source_revision']) ? (string)$input['current_source_revision'] : $sourceRevision;
            if ($status !== 'taken' || $takenBy < 1 || $actorId !== $takenBy) {
                return ['ok' => false, 'status' => $status, 'error' => 'CONSULTATION_NOT_OWNER', 'task_lease_transferred' => false];
            }
            if ($fact === '') {
                return ['ok' => false, 'status' => $status, 'error' => 'CONSULTATION_EMPTY_ANSWER', 'task_lease_transferred' => false];
            }
            $stale = $sourceRevision !== '' && $currentRev !== $sourceRevision;
            return [
                'ok' => true,
                'status' => 'answered',
                'fact' => $fact,
                'unit' => isset($input['unit']) && is_string($input['unit']) ? trim($input['unit']) : null,
                'stale_source' => $stale,
                'task_lease_transferred' => false,
                'can_mutate_source_task' => false,
            ];
        }

        if ($event === 'cancel') {
            if (!in_array($status, ['open', 'taken'], true)) {
                return ['ok' => false, 'status' => $status, 'error' => 'CONSULTATION_CLOSED', 'task_lease_transferred' => false];
            }
            return [
                'ok' => true,
                'status' => 'cancelled',
                'task_lease_transferred' => false,
            ];
        }

        return ['ok' => false, 'status' => $status, 'error' => 'CONSULTATION_INVALID_EVENT', 'task_lease_transferred' => false];
    }

    /**
     * Persist consultation state in existing `agent_memory` table (zero new tables).
     *
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    public function saveState(\PDO $pdo, int $organizationId, int $actorId, string $projectPublicId, string $consultationId, array $state, int $ttlSeconds = 86400): array
    {
        if (!preg_match('/\A[A-Za-z0-9._:-]{1,64}\z/D', $consultationId)) {
            return ['ok' => false, 'error' => 'CONSULTATION_INVALID_ID'];
        }
        return (new AgentBlackboardService($pdo))->put(
            $organizationId,
            $actorId,
            'project',
            $projectPublicId,
            'consultations',
            $consultationId,
            $state,
            max(60, min(604800, $ttlSeconds))
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function loadState(\PDO $pdo, int $organizationId, int $actorId, string $projectPublicId, string $consultationId): ?array
    {
        $res = (new AgentBlackboardService($pdo))->list($organizationId, $actorId, 'project', $projectPublicId, 'consultations', 100);
        foreach ((array)($res['items'] ?? []) as $item) {
            if (is_array($item) && ($item['key'] ?? '') === $consultationId && is_array($item['value'] ?? null)) {
                return $item['value'];
            }
        }
        return null;
    }
}
