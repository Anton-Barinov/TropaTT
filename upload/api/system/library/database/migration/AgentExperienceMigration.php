<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Structured, workspace- and owner-isolated agent experience episodes.
 *
 * An episode captures a reusable engineering lesson: the situation, the
 * action taken, expected and actual outcomes, the transferable lesson, a
 * cross-task transfer key, tags and applicability feedback counters.
 */
final class AgentExperienceMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000002_agent_experience';
    }

    public function description(): string
    {
        return 'Create agent_experience table for structured transferable agent experience episodes';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_experience (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                owner_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                context_type VARCHAR(64) NOT NULL DEFAULT 'general',
                transfer_key VARCHAR(160) NOT NULL DEFAULT '',
                outcome VARCHAR(16) NOT NULL DEFAULT 'success',
                confidence TINYINT UNSIGNED NOT NULL DEFAULT 3,
                situation TEXT NOT NULL,
                action_taken TEXT NOT NULL,
                expected_result TEXT NULL,
                actual_result TEXT NULL,
                lesson TEXT NOT NULL,
                tags_json MEDIUMTEXT NULL,
                project_public_id VARCHAR(64) NULL,
                task_public_id VARCHAR(64) NULL,
                metadata_json MEDIUMTEXT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                applications_success INT UNSIGNED NOT NULL DEFAULT 0,
                applications_failure INT UNSIGNED NOT NULL DEFAULT 0,
                last_feedback_at DATETIME NULL,
                last_feedback_note VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agent_experience_public_id (public_id),
                KEY idx_agent_experience_owner_updated (organization_id, owner_user_id, updated_at),
                KEY idx_agent_experience_owner_outcome (organization_id, owner_user_id, outcome),
                KEY idx_agent_experience_owner_transfer (organization_id, owner_user_id, transfer_key),
                KEY idx_agent_experience_owner_context (organization_id, owner_user_id, context_type),
                KEY idx_agent_experience_owner_task (organization_id, owner_user_id, task_public_id),
                KEY idx_agent_experience_owner_project (organization_id, owner_user_id, project_public_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_experience (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                context_type TEXT NOT NULL DEFAULT 'general',
                transfer_key TEXT NOT NULL DEFAULT '',
                outcome TEXT NOT NULL DEFAULT 'success',
                confidence INTEGER NOT NULL DEFAULT 3,
                situation TEXT NOT NULL,
                action_taken TEXT NOT NULL,
                expected_result TEXT NULL,
                actual_result TEXT NULL,
                lesson TEXT NOT NULL,
                tags_json TEXT NULL,
                project_public_id TEXT NULL,
                task_public_id TEXT NULL,
                metadata_json TEXT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                applications_success INTEGER NOT NULL DEFAULT 0,
                applications_failure INTEGER NOT NULL DEFAULT 0,
                last_feedback_at TEXT NULL,
                last_feedback_note TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_updated ON agent_experience (organization_id, owner_user_id, updated_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_outcome ON agent_experience (organization_id, owner_user_id, outcome)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_transfer ON agent_experience (organization_id, owner_user_id, transfer_key)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_context ON agent_experience (organization_id, owner_user_id, context_type)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_task ON agent_experience (organization_id, owner_user_id, task_public_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_experience_owner_project ON agent_experience (organization_id, owner_user_id, project_public_id)');
            return;
        }

        throw new \RuntimeException('Agent experience migration supports MySQL and SQLite');
    }
}
