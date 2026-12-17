<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Extend approval_requests so destructive MCP actions can be confirmed through
 * the existing Approvals workflow, bound to actor, workspace, tool, canonical
 * arguments hash and expiry (single-use).
 */
final class McpActionApprovalMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000004_mcp_action_approval';
    }

    public function description(): string
    {
        return 'Add action tool/hash, expiry and single-use marker columns to approval_requests for MCP destructive action approvals';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->column($pdo, 'action_tool', 'VARCHAR(128) NULL DEFAULT NULL');
            $this->column($pdo, 'action_hash', 'VARCHAR(64) NULL DEFAULT NULL');
            $this->column($pdo, 'expires_at', 'DATETIME NULL DEFAULT NULL');
            $this->column($pdo, 'used_at', 'DATETIME NULL DEFAULT NULL');
            IndexHelper::createIndexIfNotExists(
                $pdo,
                'approval_requests',
                'idx_approval_requests_action',
                'entity_type, action_tool',
                false,
                'mysql'
            );
            return;
        }
        if ($driver === 'sqlite') {
            $this->column($pdo, 'action_tool', 'TEXT NULL');
            $this->column($pdo, 'action_hash', 'TEXT NULL');
            $this->column($pdo, 'expires_at', 'DATETIME NULL');
            $this->column($pdo, 'used_at', 'DATETIME NULL');
            IndexHelper::createIndexIfNotExists(
                $pdo,
                'approval_requests',
                'idx_approval_requests_action',
                'entity_type, action_tool',
                false,
                'sqlite'
            );
            return;
        }

        throw new \RuntimeException('MCP action approval migration supports MySQL and SQLite');
    }

    private function column(PDO $pdo, string $column, string $definition): void
    {
        IndexHelper::addColumnIfNotExists($pdo, 'approval_requests', $column, $definition);
        if (!IndexHelper::columnExists($pdo, (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'approval_requests', $column)) {
            throw new \RuntimeException('Unable to add approval_requests.' . $column);
        }
    }
}
