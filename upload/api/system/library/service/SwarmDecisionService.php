<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Structured decision & arbitration cards (`swarm_decisions`) for resolving
 * conflicts between agents or ambiguous specs in a single click.
 */
final class SwarmDecisionService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(int $organizationId, int $actorId, array $input): array
    {
        $title = trim((string)($input['title'] ?? ''));
        $context = trim((string)($input['context'] ?? ''));
        $options = $input['options'] ?? null;
        if ($organizationId < 1 || $actorId < 1 || $title === '' || strlen($title) > 200
            || $context === '' || !is_array($options) || count($options) < 2 || count($options) > 10) {
            return ['error' => 'DECISION_INVALID_ARGUMENT'];
        }
        $optionKeys = [];
        foreach ($options as $opt) {
            if (!is_array($opt) || trim((string)($opt['key'] ?? '')) === '' || trim((string)($opt['label'] ?? '')) === '') {
                return ['error' => 'DECISION_INVALID_ARGUMENT'];
            }
            $optionKeys[] = trim((string)$opt['key']);
        }
        if (count($optionKeys) !== count(array_unique($optionKeys))) {
            return ['error' => 'DECISION_INVALID_ARGUMENT'];
        }

        $publicId = 'dec_' . bin2hex(random_bytes(10));
        $now = gmdate('Y-m-d H:i:s');
        $runId = isset($input['swarm_run_id']) && is_string($input['swarm_run_id']) && preg_match('/\A[a-f0-9]{32}\z/D', $input['swarm_run_id'])
            ? $input['swarm_run_id']
            : null;
        $projectId = isset($input['project_public_id']) && is_string($input['project_public_id']) ? mb_substr(trim($input['project_public_id']), 0, 64) : null;
        $agentId = isset($input['agent_id']) && is_string($input['agent_id']) ? mb_substr(trim($input['agent_id']), 0, 96) : null;
        $recommended = isset($input['recommended_option_key']) && is_string($input['recommended_option_key']) ? mb_substr(trim($input['recommended_option_key']), 0, 32) : null;
        $blockingIds = is_array($input['blocking_task_ids'] ?? null) ? array_values(array_slice(array_filter($input['blocking_task_ids'], 'is_string'), 0, 50)) : [];

        $this->pdo->prepare(
            'INSERT INTO swarm_decisions
                (public_id, organization_id, swarm_run_id, project_public_id, created_by_user_id, created_by_agent_id, title, context, options_json, recommended_option_key, blocking_task_ids_json, status, row_version, created_at, updated_at)
             VALUES (:pid, :org, :srun, :proj, :uid, :aid, :title, :ctx, :opts, :rec, :blocking, \'open\', 1, :created, :updated)'
        )->execute([
            'pid' => $publicId,
            'org' => $organizationId,
            'srun' => $runId,
            'proj' => $projectId,
            'uid' => $actorId,
            'aid' => $agentId,
            'title' => $title,
            'ctx' => $context,
            'opts' => json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rec' => $recommended,
            'blocking' => json_encode($blockingIds, JSON_UNESCAPED_SLASHES),
            'created' => $now,
            'updated' => $now,
        ]);

        if ($runId !== null) {
            $this->bumpWatermark($organizationId, $runId);
        }

        return [
            'ok' => true,
            'decision' => [
                'public_id' => $publicId,
                'title' => $title,
                'status' => 'open',
                'swarm_run_id' => $runId,
                'recommended_option_key' => $recommended,
                'created_at' => $now,
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function resolve(
        int $organizationId,
        int $actorId,
        string $decisionPublicId,
        string $chosenOptionKey,
        ?string $note = null
    ): array {
        $chosenOptionKey = trim($chosenOptionKey);
        if ($organizationId < 1 || $actorId < 1 || $decisionPublicId === '' || $chosenOptionKey === '') {
            return ['error' => 'DECISION_INVALID_ARGUMENT'];
        }
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'SELECT id, swarm_run_id, status, title, options_json FROM swarm_decisions WHERE organization_id = :org AND public_id = :pid LIMIT 1'
        );
        $stmt->execute(['org' => $organizationId, 'pid' => $decisionPublicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['error' => 'DECISION_NOT_FOUND'];
        }
        if ((string)$row['status'] === 'resolved') {
            return ['ok' => true, 'replayed' => true, 'public_id' => $decisionPublicId];
        }
        $declaredOptions = json_decode((string)($row['options_json'] ?? '[]'), true);
        $allowedKeys = [];
        if (is_array($declaredOptions)) {
            foreach ($declaredOptions as $opt) {
                if (is_array($opt) && isset($opt['key']) && is_string($opt['key'])) {
                    $allowedKeys[] = trim($opt['key']);
                }
            }
        }
        if ($allowedKeys !== [] && !in_array($chosenOptionKey, $allowedKeys, true)) {
            return ['error' => 'DECISION_INVALID_OPTION'];
        }

        $upd = $this->pdo->prepare(
            "UPDATE swarm_decisions
             SET status = 'resolved', chosen_option_key = :opt, resolution_note = :note,
                 resolved_by_user_id = :uid, resolved_at = :now, updated_at = :now2, row_version = row_version + 1
             WHERE id = :id AND organization_id = :org AND status = 'open'"
        );
        $upd->execute([
            'opt' => mb_substr($chosenOptionKey, 0, 32),
            'note' => $note !== null ? mb_substr(trim($note), 0, 4000) : null,
            'uid' => $actorId,
            'now' => $now,
            'now2' => $now,
            'id' => (int)$row['id'],
            'org' => $organizationId,
        ]);
        if ($upd->rowCount() !== 1) {
            return ['ok' => true, 'replayed' => true, 'public_id' => $decisionPublicId];
        }

        $runId = isset($row['swarm_run_id']) && is_string($row['swarm_run_id']) ? $row['swarm_run_id'] : null;
        if ($runId !== null && $runId !== '') {
            try {
                $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
                $eid = bin2hex(random_bytes(16));
                $body = 'Decision resolved: ' . (string)$row['title'] . ' -> ' . $chosenOptionKey;
                $this->pdo->prepare(
                    "INSERT INTO agent_swarm_events
                        (organization_id, swarm_run_id, event_id, operation_id, event_kind, stage, owner_user_id, agent_id, task_public_id, lease_run_id, lease_generation, body, payload_hash, created_at)
                     VALUES (:org, :srun, :eid, :op, 'decision', 'arbitration', :uid, 'human', 'tsk_decision', 'decision', 1, :body, :hash, {$nowSql})"
                )->execute([
                    'org' => $organizationId, 'srun' => $runId, 'eid' => $eid,
                    'op' => 'decision_' . $decisionPublicId, 'uid' => $actorId,
                    'body' => $body, 'hash' => hash('sha256', $body),
                ]);
            } catch (Throwable) {
            }
            $this->bumpWatermark($organizationId, $runId);
        }

        return [
            'ok' => true,
            'public_id' => $decisionPublicId,
            'chosen_option_key' => $chosenOptionKey,
            'resolved_at' => $now,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function list(int $organizationId, ?string $runId = null, ?string $status = null, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $where = ['organization_id = :org'];
        $params = ['org' => $organizationId];
        if ($runId !== null && $runId !== '') {
            $where[] = 'swarm_run_id = :srun';
            $params['srun'] = $runId;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'status = :status';
            $params['status'] = $status;
        }
        $stmt = $this->pdo->prepare(
            'SELECT public_id, swarm_run_id, project_public_id, title, context, options_json, recommended_option_key, status, chosen_option_key, resolution_note, resolved_at, created_at
             FROM swarm_decisions
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY id DESC LIMIT ' . $limit
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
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
