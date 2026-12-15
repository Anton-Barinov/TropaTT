<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

use PDO;
use Throwable;

/**
 * Monotonic assignment versions for tasks.
 *
 * The version changes only when the assignee changes (including removal and
 * A -> B -> A), so stale pending notifications can be cancelled without
 * cancelling deliveries because of unrelated title/status edits.
 */
final class TaskAssignmentVersions
{
    private const TABLE = 'task_assignment_versions';

    public static function initialize(PDO $pdo, int $organizationId, string $taskPublicId, int $version = 1): int
    {
        $organizationId = (int)$organizationId;
        $taskPublicId = trim($taskPublicId);
        $version = max(1, $version);
        if ($organizationId <= 0 || $taskPublicId === '') {
            return $version;
        }
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $now = gmdate('Y-m-d H:i:s');
            if ($driver === 'mysql') {
                $pdo->prepare('INSERT IGNORE INTO ' . self::TABLE . '
                    (organization_id, task_public_id, version, updated_at)
                    VALUES (:org, :task, :version, :now)')
                    ->execute(['org' => $organizationId, 'task' => $taskPublicId, 'version' => $version, 'now' => $now]);
            } else {
                $pdo->prepare('INSERT OR IGNORE INTO ' . self::TABLE . '
                    (organization_id, task_public_id, version, updated_at)
                    VALUES (:org, :task, :version, :now)')
                    ->execute(['org' => $organizationId, 'task' => $taskPublicId, 'version' => $version, 'now' => $now]);
            }
            return self::current($pdo, $organizationId, $taskPublicId, $version);
        } catch (Throwable) {
            return $version;
        }
    }

    public static function bump(PDO $pdo, int $organizationId, string $taskPublicId, int $fallbackBase = 0): int
    {
        $organizationId = (int)$organizationId;
        $taskPublicId = trim($taskPublicId);
        $fallbackBase = max(0, $fallbackBase);
        if ($organizationId <= 0 || $taskPublicId === '') {
            return $fallbackBase + 1;
        }
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $now = gmdate('Y-m-d H:i:s');
            $initial = max(1, $fallbackBase + 1);
            if ($driver === 'mysql') {
                $pdo->prepare('INSERT INTO ' . self::TABLE . '
                    (organization_id, task_public_id, version, updated_at)
                    VALUES (:org, :task, :version, :now)
                    ON DUPLICATE KEY UPDATE version = version + 1, updated_at = VALUES(updated_at)')
                    ->execute(['org' => $organizationId, 'task' => $taskPublicId, 'version' => $initial, 'now' => $now]);
            } else {
                $select = $pdo->prepare('SELECT id FROM ' . self::TABLE . '
                    WHERE organization_id = :org AND task_public_id = :task LIMIT 1');
                $select->execute(['org' => $organizationId, 'task' => $taskPublicId]);
                $id = $select->fetchColumn();
                if ($id !== false) {
                    $pdo->prepare('UPDATE ' . self::TABLE . ' SET version = version + 1, updated_at = :now WHERE id = :id')
                        ->execute(['now' => $now, 'id' => (int)$id]);
                } else {
                    $pdo->prepare('INSERT INTO ' . self::TABLE . '
                        (organization_id, task_public_id, version, updated_at)
                        VALUES (:org, :task, :version, :now)')
                        ->execute(['org' => $organizationId, 'task' => $taskPublicId, 'version' => $initial, 'now' => $now]);
                }
            }
            return self::current($pdo, $organizationId, $taskPublicId, $fallbackBase + 1);
        } catch (Throwable) {
            return $fallbackBase + 1;
        }
    }

    public static function current(PDO $pdo, int $organizationId, string $taskPublicId, int $fallback = 0): int
    {
        $organizationId = (int)$organizationId;
        $taskPublicId = trim($taskPublicId);
        if ($organizationId <= 0 || $taskPublicId === '') {
            return $fallback;
        }
        try {
            $stmt = $pdo->prepare('SELECT version FROM ' . self::TABLE . '
                WHERE organization_id = :org AND task_public_id = :task LIMIT 1');
            $stmt->execute(['org' => $organizationId, 'task' => $taskPublicId]);
            $value = $stmt->fetchColumn();
            return $value !== false ? (int)$value : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }
}
