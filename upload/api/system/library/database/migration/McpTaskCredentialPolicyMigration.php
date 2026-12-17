<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Encrypted credential policy snapshot for MCP Tasks: preserves restricted API
 * key/OAuth scopes and the credential identity so deferred execution cannot
 * widen permissions or outlive a revoked credential.
 */
final class McpTaskCredentialPolicyMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000013_mcp_task_credential_policy';
    }

    public function description(): string
    {
        return 'Add encrypted credential policy column to MCP Tasks';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver !== 'mysql' && $driver !== 'sqlite') {
            throw new \RuntimeException('MCP task credential policy migration supports MySQL and SQLite');
        }
        $definition = $driver === 'mysql' ? 'MEDIUMTEXT NULL' : 'TEXT NULL';
        IndexHelper::addColumnIfNotExists($pdo, 'mcp_tasks', 'credential_payload', $definition);
    }
}
