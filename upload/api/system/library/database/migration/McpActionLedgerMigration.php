<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Durable per-call ledger for MCP activity: actor/credential/workspace
 * identity, tool/action, canonical arguments hash, outcome, duration,
 * approval and request correlation metadata. Raw arguments are never stored.
 */
final class McpActionLedgerMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000008_mcp_action_ledger';
    }

    public function description(): string
    {
        return 'Create indexed MCP action ledger table for audit, quotas and observability';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_action_ledger (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                request_id VARCHAR(64) NULL DEFAULT NULL,
                correlation_id VARCHAR(64) NULL DEFAULT NULL,
                actor_public_id VARCHAR(64) NULL DEFAULT NULL,
                credential_public_id VARCHAR(80) NULL DEFAULT NULL,
                organization_public_id VARCHAR(64) NULL DEFAULT NULL,
                oauth_client_id VARCHAR(128) NULL DEFAULT NULL,
                transport VARCHAR(32) NULL DEFAULT NULL,
                tool VARCHAR(128) NOT NULL,
                action VARCHAR(64) NULL DEFAULT NULL,
                method VARCHAR(64) NOT NULL DEFAULT 'tools/call',
                arguments_sha256 VARCHAR(64) NULL DEFAULT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'ok',
                is_error TINYINT(1) NOT NULL DEFAULT 0,
                result_code VARCHAR(64) NULL DEFAULT NULL,
                error_code VARCHAR(64) NULL DEFAULT NULL,
                dry_run TINYINT(1) NOT NULL DEFAULT 0,
                approval_public_id VARCHAR(64) NULL DEFAULT NULL,
                duration_ms INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mcp_ledger_public_id (public_id),
                KEY idx_mcp_ledger_created (created_at),
                KEY idx_mcp_ledger_tool_created (tool, created_at),
                KEY idx_mcp_ledger_actor_created (actor_public_id, created_at),
                KEY idx_mcp_ledger_org_created (organization_public_id, created_at),
                KEY idx_mcp_ledger_status_created (status, created_at),
                KEY idx_mcp_ledger_request (request_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_action_ledger (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                request_id TEXT NULL,
                correlation_id TEXT NULL,
                actor_public_id TEXT NULL,
                credential_public_id TEXT NULL,
                organization_public_id TEXT NULL,
                oauth_client_id TEXT NULL,
                transport TEXT NULL,
                tool TEXT NOT NULL,
                action TEXT NULL,
                method TEXT NOT NULL DEFAULT 'tools/call',
                arguments_sha256 TEXT NULL,
                status TEXT NOT NULL DEFAULT 'ok',
                is_error INTEGER NOT NULL DEFAULT 0,
                result_code TEXT NULL,
                error_code TEXT NULL,
                dry_run INTEGER NOT NULL DEFAULT 0,
                approval_public_id TEXT NULL,
                duration_ms INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_created ON mcp_action_ledger (created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_tool_created ON mcp_action_ledger (tool, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_actor_created ON mcp_action_ledger (actor_public_id, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_org_created ON mcp_action_ledger (organization_public_id, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_status_created ON mcp_action_ledger (status, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mcp_ledger_request ON mcp_action_ledger (request_id)');
            return;
        }

        throw new \RuntimeException('MCP action ledger migration supports MySQL and SQLite');
    }
}
