<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Sprint 4 swarm enterprise capabilities:
 * - FinOps & circuit breaker columns on agent_swarm_runs
 * - agent_roster table for active agents and heartbeat tracking
 * - agent_handoffs table for atomic task handoff contracts
 * - api_keys.proposal_only flag for shadow/sandbox agent keys
 */
final class SwarmEnterpriseP3Migration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000005_swarm_enterprise_p3';
    }

    public function description(): string
    {
        return 'Add FinOps columns, agent_roster, agent_handoffs, and api_keys.proposal_only';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'tokens_in', 'BIGINT UNSIGNED NOT NULL DEFAULT 0');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'tokens_out', 'BIGINT UNSIGNED NOT NULL DEFAULT 0');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'cost_usd', 'DECIMAL(12,6) NOT NULL DEFAULT 0.000000');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'budget_limit_usd', 'DECIMAL(12,6) NULL DEFAULT NULL');
            $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'max_events_without_progress', 'INT UNSIGNED NOT NULL DEFAULT 20');
            $this->addMysqlColumnIfMissing($pdo, 'api_keys', 'proposal_only', 'TINYINT(1) NOT NULL DEFAULT 0');

            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_roster (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                agent_id VARCHAR(96) NOT NULL,
                model VARCHAR(96) NULL DEFAULT NULL,
                capabilities_json TEXT NULL,
                max_parallel_tasks INT UNSIGNED NOT NULL DEFAULT 1,
                last_heartbeat_at DATETIME NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'online',
                UNIQUE KEY uq_agent_roster_org_agent (organization_id, agent_id),
                UNIQUE KEY uq_agent_roster_public_id (public_id),
                KEY idx_agent_roster_heartbeat (organization_id, last_heartbeat_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_handoffs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                task_public_id VARCHAR(64) NOT NULL,
                from_agent VARCHAR(96) NOT NULL,
                target_role VARCHAR(32) NOT NULL,
                summary TEXT NOT NULL,
                git_branch VARCHAR(128) NULL DEFAULT NULL,
                commit_sha VARCHAR(64) NULL DEFAULT NULL,
                changed_files_json TEXT NULL,
                verification_commands_json TEXT NULL,
                open_questions_json TEXT NULL,
                created_by_user_id BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_agent_handoff_public_id (public_id),
                KEY idx_agent_handoff_task (organization_id, task_public_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'tokens_in', 'INTEGER NOT NULL DEFAULT 0');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'tokens_out', 'INTEGER NOT NULL DEFAULT 0');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'cost_usd', 'REAL NOT NULL DEFAULT 0');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'budget_limit_usd', 'REAL NULL');
            $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'max_events_without_progress', 'INTEGER NOT NULL DEFAULT 20');
            $this->addSqliteColumnIfMissing($pdo, 'api_keys', 'proposal_only', 'INTEGER NOT NULL DEFAULT 0');

            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_roster (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                agent_id TEXT NOT NULL,
                model TEXT NULL,
                capabilities_json TEXT NULL,
                max_parallel_tasks INTEGER NOT NULL DEFAULT 1,
                last_heartbeat_at TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'online',
                UNIQUE (organization_id, agent_id)
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_handoffs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL,
                task_public_id TEXT NOT NULL,
                from_agent TEXT NOT NULL,
                target_role TEXT NOT NULL,
                summary TEXT NOT NULL,
                git_branch TEXT NULL,
                commit_sha TEXT NULL,
                changed_files_json TEXT NULL,
                verification_commands_json TEXT NULL,
                open_questions_json TEXT NULL,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT NOT NULL
            )");
            return;
        }

        throw new RuntimeException('Swarm enterprise P3 migration supports MySQL and SQLite');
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
