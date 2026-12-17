<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Optional coarse progress counters for durable MCP Tasks responses.
 */
final class McpTaskProgressMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000012_mcp_task_progress';
    }

    public function description(): string
    {
        return 'Add progress counters to MCP Tasks for status updates on long-running operations';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver !== 'mysql' && $driver !== 'sqlite') {
            throw new \RuntimeException('MCP task progress migration supports MySQL and SQLite');
        }
        IndexHelper::addColumnIfNotExists($pdo, 'mcp_tasks', 'progress_current', 'INT NULL');
        IndexHelper::addColumnIfNotExists($pdo, 'mcp_tasks', 'progress_total', 'INT NULL');
    }
}
