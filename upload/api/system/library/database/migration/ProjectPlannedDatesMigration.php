<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Optional planned calendar dates for a project.
 *
 * They are independent of task dates and of the Gantt scale: a project may
 * carry a plan even when its tasks do not. DATE (not DATETIME) keeps the
 * value timezone-free, as the project card edits YYYY-MM-DD strings.
 */
final class ProjectPlannedDatesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261213_000002_project_planned_dates';
    }

    public function description(): string
    {
        return 'Add optional planned_start_date and planned_end_date to projects';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if (!IndexHelper::columnExists($pdo, $driver, 'projects', 'planned_start_date')) {
            $pdo->exec('ALTER TABLE projects ADD COLUMN planned_start_date DATE DEFAULT NULL AFTER priority_code');
        }
        if (!IndexHelper::columnExists($pdo, $driver, 'projects', 'planned_end_date')) {
            $pdo->exec('ALTER TABLE projects ADD COLUMN planned_end_date DATE DEFAULT NULL AFTER planned_start_date');
        }
    }
}
