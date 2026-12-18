<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Durable multi-step agent runs with bounded cron execution, retries,
 * cancellation and human approval gates.
 */
final class AgentRunsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000013_agent_runs';
    }

    public function description(): string
    {
        return 'Create agent_runs and agent_run_steps tables for durable asynchronous agent orchestration';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_runs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                organization_public_id VARCHAR(64) NULL,
                actor_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                actor_public_id VARCHAR(64) NOT NULL DEFAULT '',
                title VARCHAR(255) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                current_step INT UNSIGNED NOT NULL DEFAULT 0,
                total_steps INT UNSIGNED NOT NULL DEFAULT 0,
                cancel_requested TINYINT(1) NOT NULL DEFAULT 0,
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                claim_token VARCHAR(64) NULL,
                lease_expires_at DATETIME NULL,
                approval_reviewers_json MEDIUMTEXT NULL,
                credential_payload MEDIUMTEXT NULL,
                status_message VARCHAR(255) NULL,
                last_error_code VARCHAR(64) NULL,
                last_error VARCHAR(255) NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                started_at DATETIME NULL,
                finished_at DATETIME NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agent_runs_public_id (public_id),
                KEY idx_agent_runs_owner_status (organization_id, actor_user_id, status, created_at),
                KEY idx_agent_runs_status_lease (status, lease_expires_at),
                KEY idx_agent_runs_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_run_steps (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                run_id BIGINT UNSIGNED NOT NULL,
                run_public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                step_index INT UNSIGNED NOT NULL,
                title VARCHAR(255) NULL,
                tool VARCHAR(128) NOT NULL,
                action VARCHAR(64) NULL,
                arguments_payload MEDIUMTEXT NOT NULL,
                result_payload MEDIUMTEXT NULL,
                error_code VARCHAR(64) NULL,
                error_message VARCHAR(255) NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
                retry_delay_seconds INT UNSIGNED NOT NULL DEFAULT 30,
                requires_approval TINYINT(1) NOT NULL DEFAULT 0,
                approval_public_id VARCHAR(64) NULL,
                next_attempt_at DATETIME NULL,
                started_at DATETIME NULL,
                finished_at DATETIME NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agent_run_steps_public_id (public_id),
                UNIQUE KEY uq_agent_run_steps_index (run_id, step_index),
                KEY idx_agent_run_steps_run_status (run_id, status, step_index),
                KEY idx_agent_run_steps_approval (approval_public_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                organization_public_id TEXT NULL,
                actor_user_id INTEGER NOT NULL DEFAULT 0,
                actor_public_id TEXT NOT NULL DEFAULT '',
                title TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                current_step INTEGER NOT NULL DEFAULT 0,
                total_steps INTEGER NOT NULL DEFAULT 0,
                cancel_requested INTEGER NOT NULL DEFAULT 0,
                attempts INTEGER NOT NULL DEFAULT 0,
                claim_token TEXT NULL,
                lease_expires_at TEXT NULL,
                approval_reviewers_json TEXT NULL,
                credential_payload TEXT NULL,
                status_message TEXT NULL,
                last_error_code TEXT NULL,
                last_error TEXT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                started_at TEXT NULL,
                finished_at TEXT NULL,
                expires_at TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_runs_owner_status ON agent_runs (organization_id, actor_user_id, status, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_runs_status_lease ON agent_runs (status, lease_expires_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_runs_expires ON agent_runs (expires_at)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_run_steps (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                run_id INTEGER NOT NULL,
                run_public_id TEXT NOT NULL,
                organization_id INTEGER NOT NULL DEFAULT 0,
                step_index INTEGER NOT NULL,
                title TEXT NULL,
                tool TEXT NOT NULL,
                action TEXT NULL,
                arguments_payload TEXT NOT NULL,
                result_payload TEXT NULL,
                error_code TEXT NULL,
                error_message TEXT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                attempts INTEGER NOT NULL DEFAULT 0,
                max_attempts INTEGER NOT NULL DEFAULT 3,
                retry_delay_seconds INTEGER NOT NULL DEFAULT 30,
                requires_approval INTEGER NOT NULL DEFAULT 0,
                approval_public_id TEXT NULL,
                next_attempt_at TEXT NULL,
                started_at TEXT NULL,
                finished_at TEXT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (run_id, step_index)
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_run_steps_run_status ON agent_run_steps (run_id, status, step_index)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_run_steps_approval ON agent_run_steps (approval_public_id)');
            return;
        }

        throw new \RuntimeException('Agent runs migration supports MySQL and SQLite');
    }
}
