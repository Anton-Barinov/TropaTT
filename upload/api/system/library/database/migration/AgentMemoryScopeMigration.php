<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;
use Throwable;

/**
 * Scope agent memory to a workspace and an owner.
 *
 * Earlier builds stored agent_memory globally by (scope, key_name), so any
 * authenticated MCP caller could read, search, overwrite or delete memory
 * written by another user or another workspace. The unique identity of a
 * memory item is now (organization_id, owner_user_id, scope, key_name).
 */
final class AgentMemoryScopeMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000002_agent_memory_scope';
    }

    public function description(): string
    {
        return 'Scope agent_memory by organization and owner; replace global scope/key uniqueness';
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

        throw new \RuntimeException('Agent memory scope migration supports MySQL and SQLite');
    }

    private function upMysql(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'agent_memory')) {
            return;
        }

        IndexHelper::addColumnIfNotExists($pdo, 'agent_memory', 'organization_id', 'BIGINT UNSIGNED NOT NULL DEFAULT 0', 'mysql');
        if (!IndexHelper::columnExists($pdo, 'mysql', 'agent_memory', 'organization_id')) {
            throw new \RuntimeException('Unable to add agent_memory.organization_id');
        }

        try {
            $pdo->exec('ALTER TABLE agent_memory MODIFY COLUMN owner_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0');
        } catch (Throwable $e) {
            // A driver/schema state where the column is already NOT NULL is fine.
            if (!str_contains($e->getMessage(), 'Duplicate') && !str_contains($e->getMessage(), 'same')) {
                throw $e;
            }
        }
        $pdo->exec('UPDATE agent_memory SET owner_user_id = 0 WHERE owner_user_id IS NULL');

        $defaultOrgId = $this->defaultOrganizationId($pdo);
        if ($defaultOrgId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE agent_memory
                 SET organization_id = COALESCE(
                     (SELECT om.organization_id FROM organization_memberships om
                      WHERE om.user_id = agent_memory.owner_user_id
                      ORDER BY om.organization_id ASC LIMIT 1),
                     :default_org
                 )
                 WHERE organization_id = 0 AND owner_user_id > 0'
            );
            $stmt->execute([':default_org' => $defaultOrgId]);
        }

        try {
            $pdo->exec('DROP INDEX uq_agent_memory_scope_key ON agent_memory');
        } catch (Throwable $e) {
            if (!str_contains($e->getMessage(), '1091') && !str_contains($e->getMessage(), "Can't DROP")) {
                throw $e;
            }
        }

        IndexHelper::createIndexIfNotExists(
            $pdo,
            'agent_memory',
            'uq_agent_memory_owner_scope_key',
            'organization_id, owner_user_id, scope, key_name',
            true,
            'mysql'
        );
        IndexHelper::createIndexIfNotExists(
            $pdo,
            'agent_memory',
            'idx_agent_memory_org_owner_scope',
            'organization_id, owner_user_id, scope',
            false,
            'mysql'
        );
    }

    private function upSqlite(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'agent_memory')) {
            return;
        }

        $columns = $this->sqliteColumns($pdo, 'agent_memory');
        if (in_array('organization_id', $columns, true)
            && $this->sqliteIndexExists($pdo, 'uq_agent_memory_owner_scope_key')) {
            return;
        }

        $rows = $pdo->query('SELECT * FROM agent_memory ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasMemberships = $this->tableExists($pdo, 'organization_memberships');
        $membershipStmt = $hasMemberships
            ? $pdo->prepare('SELECT organization_id FROM organization_memberships WHERE user_id = :user_id ORDER BY organization_id ASC LIMIT 1')
            : null;
        $defaultOrgId = $this->defaultOrganizationId($pdo);

        $pdo->exec('DROP TABLE IF EXISTS agent_memory_scope_tmp');
        $pdo->exec('CREATE TABLE agent_memory_scope_tmp (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            public_id VARCHAR(64) NOT NULL,
            organization_id INTEGER NOT NULL DEFAULT 0,
            owner_user_id INTEGER NOT NULL DEFAULT 0,
            scope VARCHAR(64) NOT NULL DEFAULT \'global\',
            key_name VARCHAR(190) NOT NULL,
            value_text TEXT NOT NULL,
            value_type VARCHAR(32) NOT NULL DEFAULT \'string\',
            metadata_json TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )');

        $insert = $pdo->prepare(
            'INSERT INTO agent_memory_scope_tmp
             (id, public_id, organization_id, owner_user_id, scope, key_name, value_text, value_type, metadata_json, created_at, updated_at)
             VALUES (:id, :public_id, :organization_id, :owner_user_id, :scope, :key_name, :value_text, :value_type, :metadata_json, :created_at, :updated_at)'
        );
        foreach ($rows as $row) {
            $ownerId = max(0, (int)($row['owner_user_id'] ?? 0));
            $organizationId = isset($row['organization_id']) ? max(0, (int)$row['organization_id']) : 0;
            if ($organizationId === 0 && $ownerId > 0) {
                $organizationId = $defaultOrgId;
                if ($membershipStmt !== null) {
                    $membershipStmt->execute([':user_id' => $ownerId]);
                    $memberOrg = $membershipStmt->fetchColumn();
                    if ($memberOrg !== false && $memberOrg !== null && (int)$memberOrg > 0) {
                        $organizationId = (int)$memberOrg;
                    }
                }
            }
            $insert->execute([
                ':id' => (int)($row['id'] ?? 0),
                ':public_id' => (string)($row['public_id'] ?? ''),
                ':organization_id' => $organizationId,
                ':owner_user_id' => $ownerId,
                ':scope' => (string)($row['scope'] ?? 'global'),
                ':key_name' => (string)($row['key_name'] ?? ''),
                ':value_text' => (string)($row['value_text'] ?? ''),
                ':value_type' => (string)($row['value_type'] ?? 'string'),
                ':metadata_json' => $row['metadata_json'] ?? null,
                ':created_at' => (string)($row['created_at'] ?? gmdate('Y-m-d H:i:s')),
                ':updated_at' => (string)($row['updated_at'] ?? gmdate('Y-m-d H:i:s')),
            ]);
        }
        // SQLite holds a schema/table lock while any statement cursor remains open.
        $insert->closeCursor();
        unset($insert);
        if ($membershipStmt !== null) {
            $membershipStmt->closeCursor();
            unset($membershipStmt);
        }

        $pdo->exec('DROP TABLE agent_memory');
        $pdo->exec('ALTER TABLE agent_memory_scope_tmp RENAME TO agent_memory');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'uq_agent_memory_public_id', 'public_id', true, 'sqlite');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'uq_agent_memory_owner_scope_key', 'organization_id, owner_user_id, scope, key_name', true, 'sqlite');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_scope', 'scope', false, 'sqlite');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_owner', 'owner_user_id', false, 'sqlite');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_org_owner_scope', 'organization_id, owner_user_id, scope', false, 'sqlite');
        IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_updated', 'updated_at', false, 'sqlite');
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                return (bool)$stmt->fetchColumn();
            }
            $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name LIMIT 1');
            $stmt->execute([':name' => $table]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private function defaultOrganizationId(PDO $pdo): int
    {
        if (!$this->tableExists($pdo, 'organizations')) {
            return 0;
        }
        try {
            $id = $pdo->query('SELECT id FROM organizations ORDER BY id ASC LIMIT 1')->fetchColumn();
            return $id === false || $id === null ? 0 : max(0, (int)$id);
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return list<string> */
    private function sqliteColumns(PDO $pdo, string $table): array
    {
        $rows = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn(array $row): string => (string)($row['name'] ?? ''), $rows);
    }

    private function sqliteIndexExists(PDO $pdo, string $index): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $index]);
        return (bool)$stmt->fetchColumn();
    }
}
