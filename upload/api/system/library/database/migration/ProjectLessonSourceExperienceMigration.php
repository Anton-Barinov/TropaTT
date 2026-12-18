<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optional provenance link from a project lesson to the author's personal
 * experience episode.
 */
final class ProjectLessonSourceExperienceMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000009_project_lesson_source_experience';
    }

    public function description(): string
    {
        return 'Add source_experience_public_id provenance column to project_lessons';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'source_experience_public_id', 'VARCHAR(64) NULL', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'project_lessons', 'source_experience_public_id')) {
                throw new \RuntimeException('Unable to add source_experience_public_id to project_lessons');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'source_experience_public_id', 'TEXT NULL', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'project_lessons', 'source_experience_public_id')) {
                throw new \RuntimeException('Unable to add source_experience_public_id to project_lessons');
            }
            return;
        }
        throw new \RuntimeException('Project lesson source experience migration supports MySQL and SQLite');
    }
}
