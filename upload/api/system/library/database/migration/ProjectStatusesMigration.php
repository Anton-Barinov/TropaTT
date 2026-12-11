<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Adds per-project workflow statuses (`project_statuses` table and nullable
 * `statuses.project_id` for project-local status codes).
 */
final class ProjectStatusesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261211_000001_project_statuses';
    }

    public function description(): string
    {
        return 'Create project_statuses table and add project_id column to statuses';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `project_statuses` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `organization_id` INT NULL DEFAULT NULL,
                    `project_id` BIGINT UNSIGNED NOT NULL,
                    `status_code` VARCHAR(64) NOT NULL,
                    `title_override` VARCHAR(255) NULL DEFAULT NULL,
                    `color_override` VARCHAR(32) NULL DEFAULT NULL,
                    `sort_order` INT NOT NULL DEFAULT 100,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    UNIQUE KEY `uq_project_status_code` (`project_id`, `status_code`),
                    KEY `idx_project_statuses_org_project` (`organization_id`, `project_id`, `sort_order`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } else {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS project_statuses (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    organization_id INTEGER NULL,
                    project_id INTEGER NOT NULL,
                    status_code TEXT NOT NULL,
                    title_override TEXT NULL,
                    color_override TEXT NULL,
                    sort_order INTEGER NOT NULL DEFAULT 100,
                    is_active INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )"
            );
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_project_status_code ON project_statuses(project_id, status_code)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_project_statuses_org_project ON project_statuses(organization_id, project_id, sort_order)");
        }

        IndexHelper::addColumnIfNotExists(
            $pdo,
            'statuses',
            'project_id',
            $driver === 'mysql' ? 'BIGINT UNSIGNED NULL DEFAULT NULL' : 'INTEGER NULL',
            $driver
        );
        IndexHelper::createIndexIfNotExists($pdo, 'statuses', 'idx_statuses_project', 'project_id', false, $driver);
    }
}
