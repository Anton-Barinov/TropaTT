<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Team project lessons with approval moderation.
 *
 * Anyone with project read access may propose a reusable lesson; a project
 * moderator (creator, manager or team manager) approves or rejects it. Only
 * approved lessons are visible to the project team, while authors and
 * moderators can inspect pending/rejected proposals.
 */
final class ProjectLessonMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000006_project_lessons';
    }

    public function description(): string
    {
        return 'Create project_lessons table for moderated team project lessons';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS project_lessons (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                project_public_id VARCHAR(64) NOT NULL,
                title VARCHAR(200) NOT NULL,
                situation TEXT NULL,
                lesson TEXT NOT NULL,
                tags_json MEDIUMTEXT NULL,
                transfer_key VARCHAR(160) NOT NULL DEFAULT '',
                status VARCHAR(16) NOT NULL DEFAULT 'pending',
                proposed_by_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                reviewed_by_user_id BIGINT UNSIGNED NULL,
                reviewed_at DATETIME NULL,
                review_note VARCHAR(1000) NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                deleted_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_project_lessons_public_id (public_id),
                KEY idx_project_lessons_project_status (organization_id, project_public_id, status, updated_at),
                KEY idx_project_lessons_project_updated (organization_id, project_public_id, updated_at),
                KEY idx_project_lessons_author (organization_id, proposed_by_user_id),
                KEY idx_project_lessons_transfer (organization_id, project_public_id, transfer_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS project_lessons (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                project_public_id TEXT NOT NULL,
                title TEXT NOT NULL,
                situation TEXT NULL,
                lesson TEXT NOT NULL,
                tags_json TEXT NULL,
                transfer_key TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'pending',
                proposed_by_user_id INTEGER NOT NULL DEFAULT 0,
                reviewed_by_user_id INTEGER NULL,
                reviewed_at TEXT NULL,
                review_note TEXT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                deleted_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_project_lessons_project_status ON project_lessons (organization_id, project_public_id, status, updated_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_project_lessons_project_updated ON project_lessons (organization_id, project_public_id, updated_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_project_lessons_author ON project_lessons (organization_id, proposed_by_user_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_project_lessons_transfer ON project_lessons (organization_id, project_public_id, transfer_key)');
            return;
        }

        throw new \RuntimeException('Project lessons migration supports MySQL and SQLite');
    }
}
