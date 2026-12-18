<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Workspace-scoped custom MCP engineering playbooks (prompts).
 *
 * Built-in playbooks stay in code; custom playbooks are admin-managed and
 * exposed to authenticated MCP clients through prompts/list and prompts/get.
 */
final class AgentPlaybookMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000004_agent_playbooks';
    }

    public function description(): string
    {
        return 'Create agent_playbooks table for workspace-scoped custom MCP prompts';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_playbooks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                name VARCHAR(64) NOT NULL,
                title VARCHAR(160) NOT NULL,
                description VARCHAR(500) NOT NULL,
                body_markdown MEDIUMTEXT NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                created_by_user_id BIGINT UNSIGNED NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agent_playbooks_public_id (public_id),
                UNIQUE KEY uq_agent_playbooks_org_name (organization_id, name),
                KEY idx_agent_playbooks_org_enabled (organization_id, is_enabled, updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_playbooks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                name TEXT NOT NULL,
                title TEXT NOT NULL,
                description TEXT NOT NULL,
                body_markdown TEXT NOT NULL,
                is_enabled INTEGER NOT NULL DEFAULT 1,
                row_version INTEGER NOT NULL DEFAULT 1,
                created_by_user_id INTEGER NULL,
                updated_by_user_id INTEGER NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (organization_id, name)
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_playbooks_org_enabled ON agent_playbooks (organization_id, is_enabled, updated_at)');
            return;
        }

        throw new \RuntimeException('Agent playbook migration supports MySQL and SQLite');
    }
}
