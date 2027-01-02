<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Rolling state snapshot / checkpoint for long-running tasks and swarm runs.
 * Strictly validated JSON <= 8 KB with `newer_comments_exist` warning.
 */
final class AgentStateSnapshotService
{
    public const MAX_SNAPSHOT_BYTES = 8192;
    private const ALLOWED_KEYS = ['done', 'in_progress', 'decisions', 'open_risks', 'next_step'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string,mixed> $snapshot
     * @return array<string,mixed>
     */
    public function updateTaskSnapshot(
        int $organizationId,
        int $actorId,
        string $taskPublicId,
        array $snapshot,
        int $checkpointCommentId = 0,
        ?int $expectedRowVersion = null
    ): array {
        $validated = $this->validateSnapshot($snapshot);
        if (isset($validated['error'])) {
            return $validated;
        }
        $json = (string)$validated['json'];
        $checkpointCommentId = max(0, $checkpointCommentId);
        $now = gmdate('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare('SELECT id, row_version FROM tasks WHERE organization_id = :org AND public_id = :pid AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['org' => $organizationId, 'pid' => $taskPublicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['error' => 'TASK_NOT_FOUND'];
        }
        $taskId = (int)$row['id'];
        $currentVersion = (int)($row['row_version'] ?? 1);
        if ($expectedRowVersion !== null && $expectedRowVersion !== $currentVersion) {
            return McpErrorFormatter::format('ROW_VERSION_CONFLICT', 'Task was modified since row_version ' . $expectedRowVersion . '.', [
                'current_row_version' => $currentVersion,
            ]);
        }

        $upd = $this->pdo->prepare(
            'UPDATE tasks
             SET state_snapshot_json = :json,
                 state_snapshot_checkpoint_id = :cp,
                 state_snapshot_updated_at = :now,
                 state_snapshot_updated_by = :actor,
                 updated_at = :now2,
                 row_version = COALESCE(row_version, 1) + 1
             WHERE id = :id AND organization_id = :org AND COALESCE(row_version, 1) = :ver'
        );
        $upd->bindValue(':json', $json, PDO::PARAM_STR);
        $upd->bindValue(':cp', $checkpointCommentId, PDO::PARAM_INT);
        $upd->bindValue(':now', $now, PDO::PARAM_STR);
        $upd->bindValue(':actor', $actorId, PDO::PARAM_INT);
        $upd->bindValue(':now2', $now, PDO::PARAM_STR);
        $upd->bindValue(':id', $taskId, PDO::PARAM_INT);
        $upd->bindValue(':org', $organizationId, PDO::PARAM_INT);
        $upd->bindValue(':ver', $currentVersion, PDO::PARAM_INT);
        $upd->execute();

        if ($upd->rowCount() !== 1) {
            return McpErrorFormatter::format('ROW_VERSION_CONFLICT', 'Concurrent task update detected.', [
                'current_row_version' => $currentVersion + 1,
            ]);
        }

        $newerComments = false;
        try {
            $cStmt = $this->pdo->prepare('SELECT COUNT(*) FROM comments WHERE task_id = :tid AND organization_id = :org AND id > :cp AND deleted_at IS NULL');
            $cStmt->execute(['tid' => $taskId, 'org' => $organizationId, 'cp' => $checkpointCommentId]);
            $newerComments = ((int)$cStmt->fetchColumn()) > 0;
        } catch (Throwable) {
        }

        return [
            'ok' => true,
            'task_public_id' => $taskPublicId,
            'checkpoint_id' => $checkpointCommentId,
            'new_row_version' => $currentVersion + 1,
            'newer_comments_exist' => $newerComments,
            'updated_at' => $now,
        ];
    }

    /**
     * @param array<string,mixed> $snapshot
     * @return array{json?:string,error?:string}
     */
    private function validateSnapshot(array $snapshot): array
    {
        if (array_diff(array_keys($snapshot), self::ALLOWED_KEYS) !== []) {
            return ['error' => 'SNAPSHOT_INVALID_KEYS'];
        }
        $normalized = [];
        foreach (['done', 'in_progress', 'decisions', 'open_risks'] as $listKey) {
            if (!array_key_exists($listKey, $snapshot)) {
                continue;
            }
            if (!is_array($snapshot[$listKey])) {
                return ['error' => 'SNAPSHOT_INVALID_VALUE'];
            }
            $normalized[$listKey] = array_values(array_slice(array_filter(array_map(
                static fn($v): string => is_string($v) ? trim($v) : '',
                $snapshot[$listKey]
            ), static fn(string $v): bool => $v !== ''), 0, 50));
        }
        if (array_key_exists('next_step', $snapshot)) {
            if (!is_string($snapshot['next_step'])) {
                return ['error' => 'SNAPSHOT_INVALID_VALUE'];
            }
            $normalized['next_step'] = trim($snapshot['next_step']);
        }
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > self::MAX_SNAPSHOT_BYTES) {
            return ['error' => 'SNAPSHOT_TOO_LARGE'];
        }
        return ['json' => $json];
    }
}
