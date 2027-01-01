<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Multi-actor swarm coordination, lifecycle metadata, repo_scope isolation
 * for source path claims, and swarm.coordinate permission seed.
 */
final class AgentSwarmEvolutionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000002_agent_swarm_evolution';
    }

    public function description(): string
    {
        return 'Add repo_scope, lifecycle columns, participant_user_id, and swarm.coordinate permission';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'sqlite') {
            $this->upSqlite($pdo);
            return;
        }
        if ($driver === 'mysql') {
            $this->upMysql($pdo);
            return;
        }
        throw new RuntimeException('Agent swarm evolution migration supports MySQL and SQLite');
    }

    private function upMysql(PDO $pdo): void
    {
        $this->addMysqlColumnIfMissing(
            $pdo,
            'agent_swarm_runs',
            'repo_scope',
            "VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '' AFTER project_public_id"
        );
        $this->addMysqlColumnIfMissing(
            $pdo,
            'agent_swarm_runs',
            'finished_at',
            'DATETIME NULL DEFAULT NULL AFTER created_at'
        );
        $this->addMysqlColumnIfMissing(
            $pdo,
            'agent_swarm_runs',
            'summary',
            'TEXT NULL AFTER finished_at'
        );
        $this->addMysqlColumnIfMissing(
            $pdo,
            'agent_swarm_participants',
            'participant_user_id',
            'BIGINT UNSIGNED NULL DEFAULT NULL AFTER agent_id'
        );
        if (!$this->mysqlIndexExists($pdo, 'agent_swarm_participants', 'idx_agent_swarm_participant_user')) {
            $pdo->exec('CREATE INDEX idx_agent_swarm_participant_user ON agent_swarm_participants (organization_id, participant_user_id)');
        }

        // Scope mutex by (organization_id, repo_scope) instead of whole org.
        if (!$this->mysqlColumnExists($pdo, 'agent_source_claim_scopes', 'repo_scope')) {
            $pdo->exec("ALTER TABLE agent_source_claim_scopes ADD COLUMN repo_scope VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '' AFTER organization_id");
            $pdo->exec('ALTER TABLE agent_source_claim_scopes DROP PRIMARY KEY, ADD PRIMARY KEY (organization_id, repo_scope)');
        }

        // Scope path claims uniquely by (organization_id, repo_scope, path_hash).
        if (!$this->mysqlColumnExists($pdo, 'agent_source_path_claims', 'repo_scope')) {
            $pdo->exec("ALTER TABLE agent_source_path_claims ADD COLUMN repo_scope VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '' AFTER organization_id");
        }
        if ($this->mysqlIndexExists($pdo, 'agent_source_path_claims', 'uq_agent_source_path')) {
            $cols = $this->mysqlIndexColumns($pdo, 'agent_source_path_claims', 'uq_agent_source_path');
            if ($cols !== ['organization_id', 'repo_scope', 'path_hash']) {
                $pdo->exec('ALTER TABLE agent_source_path_claims DROP INDEX uq_agent_source_path, ADD UNIQUE KEY uq_agent_source_path (organization_id, repo_scope, path_hash)');
            }
        } else {
            $pdo->exec('ALTER TABLE agent_source_path_claims ADD UNIQUE KEY uq_agent_source_path (organization_id, repo_scope, path_hash)');
        }

        $this->seedPermission($pdo, 'mysql');
    }

    private function upSqlite(PDO $pdo): void
    {
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'repo_scope', "TEXT NOT NULL DEFAULT ''");
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'finished_at', 'DATETIME NULL');
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_runs', 'summary', 'TEXT NULL');
        $this->addSqliteColumnIfMissing($pdo, 'agent_swarm_participants', 'participant_user_id', 'INTEGER NULL');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_swarm_participant_user ON agent_swarm_participants (organization_id, participant_user_id)');

        if (!$this->sqliteColumnExists($pdo, 'agent_source_claim_scopes', 'repo_scope')) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS agent_source_claim_scopes_new (
                organization_id INTEGER NOT NULL,
                repo_scope TEXT COLLATE BINARY NOT NULL DEFAULT \'\',
                created_at DATETIME NOT NULL,
                PRIMARY KEY (organization_id, repo_scope)
            )');
            $pdo->exec("INSERT OR IGNORE INTO agent_source_claim_scopes_new (organization_id, repo_scope, created_at)
                SELECT organization_id, '', created_at FROM agent_source_claim_scopes");
            $pdo->exec('DROP TABLE agent_source_claim_scopes');
            $pdo->exec('ALTER TABLE agent_source_claim_scopes_new RENAME TO agent_source_claim_scopes');
        }

        if (!$this->sqliteColumnExists($pdo, 'agent_source_path_claims', 'repo_scope')) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS agent_source_path_claims_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                repo_scope TEXT COLLATE BINARY NOT NULL DEFAULT \'\',
                path_hash TEXT COLLATE BINARY NOT NULL,
                normalized_path TEXT NOT NULL,
                swarm_run_id TEXT COLLATE BINARY NOT NULL,
                base_sha TEXT COLLATE BINARY NOT NULL,
                task_public_id TEXT COLLATE BINARY NOT NULL,
                agent_id TEXT COLLATE BINARY NOT NULL,
                lease_run_id TEXT COLLATE BINARY NOT NULL,
                lease_generation INTEGER NOT NULL,
                owner_user_id INTEGER NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE (organization_id, repo_scope, path_hash)
            )');
            $pdo->exec("INSERT OR IGNORE INTO agent_source_path_claims_new
                (id, organization_id, repo_scope, path_hash, normalized_path, swarm_run_id, base_sha, task_public_id, agent_id, lease_run_id, lease_generation, owner_user_id, created_at)
                SELECT id, organization_id, '', path_hash, normalized_path, swarm_run_id, base_sha, task_public_id, agent_id, lease_run_id, lease_generation, owner_user_id, created_at
                FROM agent_source_path_claims");
            $pdo->exec('DROP TABLE agent_source_path_claims');
            $pdo->exec('ALTER TABLE agent_source_path_claims_new RENAME TO agent_source_path_claims');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_source_claim_owner ON agent_source_path_claims (organization_id, swarm_run_id, task_public_id)');
        }

        $this->seedPermission($pdo, 'sqlite');
    }

    private function seedPermission(PDO $pdo, string $driver): void
    {
        if (!$this->tableExists($pdo, $driver, 'permissions')) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $pdo->prepare('SELECT id FROM permissions WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => 'swarm.coordinate']);
        $permId = $stmt->fetchColumn();
        if ($permId === false || $permId === null) {
            $ins = $pdo->prepare('INSERT INTO permissions (public_id, code, name, group_name, created_at, updated_at) VALUES (:pid, :code, :name, :grp, :created, :updated)');
            try {
                $ins->execute([
                    'pid' => 'perm_swarm_coordinate',
                    'code' => 'swarm.coordinate',
                    'name' => 'Coordinate multi-agent swarm runs',
                    'grp' => 'tasks',
                    'created' => $now,
                    'updated' => $now,
                ]);
            } catch (\Throwable) {
                // Alternate minimal schema in some tests (code/name only).
                $check = $pdo->prepare('SELECT id FROM permissions WHERE code = :code LIMIT 1');
                $check->execute(['code' => 'swarm.coordinate']);
                if ($check->fetchColumn() === false) {
                    return;
                }
            }
            $stmt->execute(['code' => 'swarm.coordinate']);
            $permId = $stmt->fetchColumn();
        }
        if ($permId === false || $permId === null || !$this->tableExists($pdo, $driver, 'roles') || !$this->tableExists($pdo, $driver, 'role_permissions')) {
            return;
        }
        $rolesStmt = $pdo->query("SELECT id FROM roles WHERE code IN ('admin', 'superadmin', 'manager')");
        $roleIds = $rolesStmt ? $rolesStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        foreach ($roleIds as $roleId) {
            $chk = $pdo->prepare('SELECT 1 FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id LIMIT 1');
            $chk->execute(['role_id' => (int)$roleId, 'permission_id' => (int)$permId]);
            if ($chk->fetchColumn() === false) {
                $insRp = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)');
                $insRp->execute(['role_id' => (int)$roleId, 'permission_id' => (int)$permId]);
            }
        }
    }

    private function tableExists(PDO $pdo, string $driver, string $table): bool
    {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
            $stmt->execute(['t' => $table]);
            return (int)$stmt->fetchColumn() > 0;
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=:t");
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
        if (!$this->mysqlColumnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private function mysqlIndexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
        $stmt->execute(['t' => $table, 'i' => $index]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** @return list<string> */
    private function mysqlIndexColumns(PDO $pdo, string $table, string $index): array
    {
        $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i ORDER BY SEQ_IN_INDEX');
        $stmt->execute(['t' => $table, 'i' => $index]);
        return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
    }

    private function sqliteColumnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $row) {
            if (($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    private function addSqliteColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!$this->sqliteColumnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }
}
