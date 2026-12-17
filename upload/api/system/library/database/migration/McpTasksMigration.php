<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Durable MCP Tasks extension storage (io.modelcontextprotocol/tasks):
 * encrypted tool arguments/results, actor/workspace binding, status,
 * cancellation flag, worker claim token and expiry.
 */
final class McpTasksMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000010_mcp_tasks';
    }

    public function description(): string
    {
        return 'Create durable MCP Tasks table for asynchronous task-augmented tool calls';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_tasks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                task_id VARCHAR(80) NOT NULL,
                tool VARCHAR(128) NOT NULL,
                arguments_payload MEDIUMTEXT NOT NULL,
                result_payload MEDIUMTEXT NULL,
                error_payload MEDIUMTEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                status_message VARCHAR(255) NULL DEFAULT NULL,
                actor_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
                actor_public_id VARCHAR(64) NULL DEFAULT NULL,
                organization_id BIGINT UNSIGNED NULL DEFAULT NULL,
                organization_public_id VARCHAR(64) NULL DEFAULT NULL,
                cancel_requested TINYINT(1) NOT NULL DEFAULT 0,
                attempts INT NOT NULL DEFAULT 0,
                claim_token VARCHAR(64) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                started_at DATETIME NULL DEFAULT NULL,
                finished_at DATETIME NULL DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mcp_tasks_task_id (task_id),
                KEY idx_mcp_tasks_status_created (status, created_at),
                KEY idx_mcp_tasks_expires (expires_at),
                KEY idx_mcp_tasks_actor (actor_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_tasks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                task_id TEXT NOT NULL UNIQUE,
                tool TEXT NOT NULL,
                arguments_payload TEXT NOT NULL,
                result_payload TEXT NULL,
                error_payload TEXT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                status_message TEXT NULL,
                actor_user_id INTEGER NULL,
                actor_public_id TEXT NULL,
                organization_id INTEGER NULL,
                organization_public_id TEXT NULL,
                cancel_requested INTEGER NOT NULL DEFAULT 0,
                attempts INTEGER NOT NULL DEFAULT 0,
                claim_token TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                started_at TEXT NULL,
                finished_at TEXT NULL,
                expires_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_tasks_status_created ON mcp_tasks (status, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_tasks_expires ON mcp_tasks (expires_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_tasks_actor ON mcp_tasks (actor_user_id)');
            return;
        }

        throw new \RuntimeException('MCP tasks migration supports MySQL and SQLite');
    }
}
