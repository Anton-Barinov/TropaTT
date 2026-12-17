<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Short-lived leases for bounding concurrent in-flight MCP tool executions
 * per workspace and per credential on shared hosting.
 */
final class McpConcurrencyLeasesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000009_mcp_concurrency_leases';
    }

    public function description(): string
    {
        return 'Create MCP concurrency lease table for bounded in-flight workspace and credential calls';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_concurrency_leases (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                scope_key VARCHAR(190) NOT NULL,
                actor_public_id VARCHAR(64) NULL DEFAULT NULL,
                tool VARCHAR(128) NULL DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mcp_concurrency_public_id (public_id),
                KEY idx_mcp_concurrency_scope_expires (scope_key, expires_at),
                KEY idx_mcp_concurrency_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_concurrency_leases (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                scope_key TEXT NOT NULL,
                actor_public_id TEXT NULL,
                tool TEXT NULL,
                expires_at TEXT NOT NULL,
                created_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_concurrency_scope_expires ON mcp_concurrency_leases (scope_key, expires_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_concurrency_expires ON mcp_concurrency_leases (expires_at)');
            return;
        }

        throw new \RuntimeException('MCP concurrency leases migration supports MySQL and SQLite');
    }
}
