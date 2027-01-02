<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Platform hardening extensions for multi-agent shared-hosting installs:
 * - mcp_idempotency_keys table for safe retries across 502/504 timeouts
 * - api_keys.default_agent_id / default_role for sub-identities without polluting users
 * - trace_id correlation columns across swarm events, handoffs and verification evidences
 */
final class AgentPlatformHardeningMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000007_agent_platform_hardening';
    }

    public function description(): string
    {
        return 'Add mcp_idempotency_keys, api_keys agent identity columns, and trace_id correlation columns';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_idempotency_keys (
                organization_id BIGINT UNSIGNED NOT NULL,
                actor_user_id BIGINT UNSIGNED NOT NULL,
                idempotency_key VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                tool_name VARCHAR(96) NOT NULL,
                request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                response_json MEDIUMTEXT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'in_progress',
                created_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (organization_id, actor_user_id, idempotency_key),
                KEY idx_mik_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->addMysqlColumnIfMissing($pdo, 'api_keys', 'default_agent_id', 'VARCHAR(96) NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'api_keys', 'default_role', 'VARCHAR(32) NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'trace_id', 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_events', 'trace_id', 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'agent_handoffs', 'trace_id', 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'task_verification_evidences', 'trace_id', 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mcp_idempotency_keys (
                organization_id INTEGER NOT NULL,
                actor_user_id INTEGER NOT NULL,
                idempotency_key TEXT NOT NULL,
                tool_name TEXT NOT NULL,
                request_hash TEXT NOT NULL,
                response_json TEXT NULL,
                status TEXT NOT NULL DEFAULT 'in_progress',
                created_at TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                PRIMARY KEY (organization_id, actor_user_id, idempotency_key)
            )");

            $this->addSqliteColumnIfMissing($pdo, 'api_keys', 'default_agent_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'api_keys', 'default_role', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'trace_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_events', 'trace_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'agent_handoffs', 'trace_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'task_verification_evidences', 'trace_id', 'TEXT NULL');
            return;
        }

        throw new RuntimeException('Agent platform hardening migration supports MySQL and SQLite');
    }

    private function tableExistsMysql(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function addMysqlColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!$this->tableExistsMysql($pdo, $table)) {
            return;
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute(['t' => $table, 'c' => $column]);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private function tableExistsSqlite(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=:t");
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function addSqliteColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!$this->tableExistsSqlite($pdo, $table)) {
            return;
        }
        $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $row) {
            if (($row['name'] ?? '') === $column) {
                return;
            }
        }
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}
