<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Sprint 2 swarm coordination tables and columns:
 * - swarm_watermarks for lightweight 304 Not Modified sync polling
 * - agent_memory visibility / swarm_run_id / project_public_id for blackboard memory
 * - tasks.reassignment_count and agent_leases.watchdog_handled_generation for dead-agent recovery
 */
final class SwarmCoordinationP1Migration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000003_swarm_coordination_p1';
    }

    public function description(): string
    {
        return 'Add swarm_watermarks, agent_memory blackboard columns, and dead-agent recovery columns';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS swarm_watermarks (
                organization_id BIGINT UNSIGNED NOT NULL,
                swarm_run_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                state_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (organization_id, swarm_run_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->addMysqlColumnIfMissing($pdo, 'agent_memory', 'visibility', "ENUM('private','swarm_run','project') NOT NULL DEFAULT 'private' AFTER scope");
            $this->addMysqlColumnIfMissing($pdo, 'agent_memory', 'swarm_run_id', 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER visibility');
            $this->addMysqlColumnIfMissing($pdo, 'agent_memory', 'project_public_id', 'VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER swarm_run_id');
            if (!$this->mysqlIndexExists($pdo, 'agent_memory', 'idx_agent_memory_swarm_run')) {
                $pdo->exec('CREATE INDEX idx_agent_memory_swarm_run ON agent_memory (organization_id, visibility, swarm_run_id)');
            }
            if (!$this->mysqlIndexExists($pdo, 'agent_memory', 'idx_agent_memory_project')) {
                $pdo->exec('CREATE INDEX idx_agent_memory_project ON agent_memory (organization_id, visibility, project_public_id)');
            }

            $this->addMysqlColumnIfMissing($pdo, 'tasks', 'reassignment_count', 'INT UNSIGNED NOT NULL DEFAULT 0');
            $this->addMysqlColumnIfMissing($pdo, 'agent_leases', 'watchdog_handled_generation', 'BIGINT UNSIGNED NOT NULL DEFAULT 0');
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS swarm_watermarks (
                organization_id INTEGER NOT NULL,
                swarm_run_id TEXT NOT NULL,
                last_event_id INTEGER NOT NULL DEFAULT 0,
                state_version INTEGER NOT NULL DEFAULT 1,
                updated_at TEXT NOT NULL,
                PRIMARY KEY (organization_id, swarm_run_id)
            )");

            $this->addSqliteColumnIfMissing($pdo, 'agent_memory', 'visibility', "TEXT NOT NULL DEFAULT 'private'");
            $this->addSqliteColumnIfMissing($pdo, 'agent_memory', 'swarm_run_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'agent_memory', 'project_public_id', 'TEXT NULL');
            $this->addSqliteColumnIfMissing($pdo, 'tasks', 'reassignment_count', 'INTEGER NOT NULL DEFAULT 0');
            $this->addSqliteColumnIfMissing($pdo, 'agent_leases', 'watchdog_handled_generation', 'INTEGER NOT NULL DEFAULT 0');
            return;
        }

        throw new RuntimeException('Swarm coordination P1 migration supports MySQL and SQLite');
    }

    private function tableExistsMysql(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function mysqlColumnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function addMysqlColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if ($this->tableExistsMysql($pdo, $table) && !$this->mysqlColumnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private function mysqlIndexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
        $stmt->execute(['t' => $table, 'i' => $index]);
        return (int)$stmt->fetchColumn() > 0;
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
