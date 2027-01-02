<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Agent ergonomics schema extensions:
 * - Rolling state_snapshot columns on tasks and agent_swarm_runs
 * - Anti-loop / thrashing detector counters and origin_trust on tasks
 * - projects.verification_policy_json and task_verification_evidences table
 * - swarm_decisions arbitration cards table
 * - task_git_links table for Git/CI webhook status
 */
final class AgentErgonomicsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000006_agent_ergonomics';
    }

    public function description(): string
    {
        return 'Add state snapshots, anti-loop counters, verification evidences, swarm decisions, taint trust and git links';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->upMysql($pdo);
            return;
        }
        if ($driver === 'sqlite') {
            $this->upSqlite($pdo);
            return;
        }
        throw new RuntimeException('Agent ergonomics migration supports MySQL and SQLite');
    }

    private function upMysql(PDO $pdo): void
    {
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'state_snapshot_json', 'MEDIUMTEXT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'state_snapshot_checkpoint_id', 'BIGINT UNSIGNED NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'state_snapshot_updated_at', 'DATETIME NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'state_snapshot_updated_by', 'BIGINT UNSIGNED NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'agent_bounce_count', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'agent_reassignment_count', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'agent_consecutive_failures', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'agent_last_failure_hash', 'CHAR(64) NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'needs_human_triage', 'TINYINT(1) NOT NULL DEFAULT 0');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'triage_reason', 'VARCHAR(255) NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'tasks', 'origin_trust', "VARCHAR(16) NOT NULL DEFAULT 'trusted'");

        $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_json', 'MEDIUMTEXT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_checkpoint_event_id', 'BIGINT UNSIGNED NULL DEFAULT NULL');
        $this->addMysqlColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_updated_at', 'DATETIME NULL DEFAULT NULL');

        $this->addMysqlColumnIfMissing($pdo, 'projects', 'verification_policy_json', 'TEXT NULL');

        $pdo->exec("CREATE TABLE IF NOT EXISTS task_verification_evidences (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id VARCHAR(64) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            task_id BIGINT UNSIGNED NOT NULL,
            actor_user_id BIGINT UNSIGNED NOT NULL,
            agent_id VARCHAR(96) NULL DEFAULT NULL,
            target_status VARCHAR(32) NOT NULL,
            commit_sha VARCHAR(64) NULL DEFAULT NULL,
            branch_name VARCHAR(128) NULL DEFAULT NULL,
            commands_json TEXT NULL,
            exit_code INT NULL DEFAULT NULL,
            summary TEXT NOT NULL,
            artifacts_json TEXT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_tve_public_id (public_id),
            KEY idx_tve_org_task (organization_id, task_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS swarm_decisions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id VARCHAR(64) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            swarm_run_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
            project_public_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
            created_by_user_id BIGINT UNSIGNED NOT NULL,
            created_by_agent_id VARCHAR(96) NULL DEFAULT NULL,
            title VARCHAR(200) NOT NULL,
            context TEXT NOT NULL,
            options_json TEXT NOT NULL,
            recommended_option_key VARCHAR(32) NULL DEFAULT NULL,
            blocking_task_ids_json TEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            chosen_option_key VARCHAR(32) NULL DEFAULT NULL,
            resolution_note TEXT NULL,
            resolved_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
            resolved_at DATETIME NULL DEFAULT NULL,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_sd_public_id (public_id),
            KEY idx_sd_org_status (organization_id, status, id),
            KEY idx_sd_run (organization_id, swarm_run_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS task_git_links (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            task_id BIGINT UNSIGNED NOT NULL,
            repo_full_name VARCHAR(160) NOT NULL,
            branch_name VARCHAR(160) NULL DEFAULT NULL,
            pr_number INT UNSIGNED NULL DEFAULT NULL,
            pr_url VARCHAR(512) NULL DEFAULT NULL,
            head_sha VARCHAR(64) NULL DEFAULT NULL,
            ci_status VARCHAR(24) NOT NULL DEFAULT 'unknown',
            ci_summary TEXT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_tgl_org_task_repo_pr (organization_id, task_id, repo_full_name, pr_number),
            KEY idx_tgl_org_branch (organization_id, repo_full_name, branch_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function upSqlite(PDO $pdo): void
    {
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'state_snapshot_json', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'state_snapshot_checkpoint_id', 'INTEGER NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'state_snapshot_updated_at', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'state_snapshot_updated_by', 'INTEGER NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'agent_bounce_count', 'INTEGER NOT NULL DEFAULT 0');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'agent_reassignment_count', 'INTEGER NOT NULL DEFAULT 0');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'agent_consecutive_failures', 'INTEGER NOT NULL DEFAULT 0');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'agent_last_failure_hash', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'needs_human_triage', 'INTEGER NOT NULL DEFAULT 0');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'triage_reason', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'tasks', 'origin_trust', "TEXT NOT NULL DEFAULT 'trusted'");

        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_json', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_checkpoint_event_id', 'INTEGER NULL');
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'state_snapshot_updated_at', 'TEXT NULL');

        $this->addSqliteColumnIfMissing($pdo, 'projects', 'verification_policy_json', 'TEXT NULL');

        $pdo->exec("CREATE TABLE IF NOT EXISTS task_verification_evidences (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            public_id TEXT NOT NULL UNIQUE,
            organization_id INTEGER NOT NULL,
            task_id INTEGER NOT NULL,
            actor_user_id INTEGER NOT NULL,
            agent_id TEXT NULL,
            target_status TEXT NOT NULL,
            commit_sha TEXT NULL,
            branch_name TEXT NULL,
            commands_json TEXT NULL,
            exit_code INTEGER NULL,
            summary TEXT NOT NULL,
            artifacts_json TEXT NULL,
            created_at TEXT NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS swarm_decisions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            public_id TEXT NOT NULL UNIQUE,
            organization_id INTEGER NOT NULL,
            swarm_run_id TEXT NULL,
            project_public_id TEXT NULL,
            created_by_user_id INTEGER NOT NULL,
            created_by_agent_id TEXT NULL,
            title TEXT NOT NULL,
            context TEXT NOT NULL,
            options_json TEXT NOT NULL,
            recommended_option_key TEXT NULL,
            blocking_task_ids_json TEXT NULL,
            status TEXT NOT NULL DEFAULT 'open',
            chosen_option_key TEXT NULL,
            resolution_note TEXT NULL,
            resolved_by_user_id INTEGER NULL,
            resolved_at TEXT NULL,
            row_version INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS task_git_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            organization_id INTEGER NOT NULL,
            task_id INTEGER NOT NULL,
            repo_full_name TEXT NOT NULL,
            branch_name TEXT NULL,
            pr_number INTEGER NULL,
            pr_url TEXT NULL,
            head_sha TEXT NULL,
            ci_status TEXT NOT NULL DEFAULT 'unknown',
            ci_summary TEXT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (organization_id, task_id, repo_full_name, pr_number)
        )");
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
