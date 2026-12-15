<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Adds monotonic task assignment versions used to cancel stale pending
 * notifications after reassignment (including A -> B -> A).
 */
final class TaskAssignmentVersionsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261215_000002_task_assignment_versions';
    }

    public function description(): string
    {
        return 'Create task assignment versions table and backfill existing tasks';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS `task_assignment_versions` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `organization_id` INT NOT NULL,
                `task_public_id` VARCHAR(64) NOT NULL,
                `version` BIGINT UNSIGNED NOT NULL DEFAULT 1,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_task_assignment_version` (`organization_id`,`task_public_id`),
                KEY `idx_task_assignment_versions_task` (`task_public_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('INSERT IGNORE INTO `task_assignment_versions`
                (`organization_id`, `task_public_id`, `version`, `updated_at`)
                SELECT COALESCE(`organization_id`, 0), `public_id`, GREATEST(1, COALESCE(`row_version`, 1)), COALESCE(`updated_at`, UTC_TIMESTAMP())
                FROM `tasks`
                WHERE `public_id` IS NOT NULL AND `public_id` <> \'\'');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS task_assignment_versions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                task_public_id VARCHAR(64) NOT NULL,
                version INTEGER NOT NULL DEFAULT 1,
                updated_at TEXT NOT NULL,
                UNIQUE (organization_id, task_public_id)
            )');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_task_assignment_versions_task ON task_assignment_versions (task_public_id)');
            $pdo->exec('INSERT OR IGNORE INTO task_assignment_versions
                (organization_id, task_public_id, version, updated_at)
                SELECT COALESCE(organization_id, 0), public_id, MAX(1, COALESCE(row_version, 1)), COALESCE(updated_at, CURRENT_TIMESTAMP)
                FROM tasks
                WHERE public_id IS NOT NULL AND public_id <> \'\'');
        }
    }
}
