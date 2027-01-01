<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Parent lock rows for MCP concurrency budgets so InnoDB serializes slot checks
 * per scope without range-DELETE gap locks on the hot path.
 */
final class McpConcurrencyScopesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000001_mcp_concurrency_scopes';
    }

    public function description(): string
    {
        return 'Add parent lock rows table for MCP concurrency scopes';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_concurrency_scopes (
                scope_key VARCHAR(190) NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (scope_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_concurrency_scopes (
                scope_key TEXT NOT NULL PRIMARY KEY,
                updated_at TEXT NOT NULL
            )");
            return;
        }

        throw new RuntimeException('MCP concurrency scopes migration supports MySQL and SQLite');
    }
}
