<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Store a safe, reviewer-visible preview of the target action arguments and
 * bind destructive action approvals to the credential that requested them.
 */
final class McpActionApprovalPreviewMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000006_mcp_action_approval_preview';
    }

    public function description(): string
    {
        return 'Add action preview JSON and credential fingerprint columns to approval_requests';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->addColumn($pdo, 'action_preview_json', 'TEXT NULL DEFAULT NULL');
            $this->addColumn($pdo, 'action_credential_hash', 'VARCHAR(64) NULL DEFAULT NULL');
            return;
        }
        if ($driver === 'sqlite') {
            $this->addColumn($pdo, 'action_preview_json', 'TEXT NULL');
            $this->addColumn($pdo, 'action_credential_hash', 'TEXT NULL');
            return;
        }

        throw new \RuntimeException('MCP action approval preview migration supports MySQL and SQLite');
    }

    private function addColumn(PDO $pdo, string $column, string $definition): void
    {
        IndexHelper::addColumnIfNotExists($pdo, 'approval_requests', $column, $definition);
        if (!IndexHelper::columnExists($pdo, (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'approval_requests', $column)) {
            throw new \RuntimeException('Unable to add approval_requests.' . $column);
        }
    }
}
