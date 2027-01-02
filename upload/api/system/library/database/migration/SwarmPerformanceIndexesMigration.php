<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Adds composite indexes for hourly heartbeat compaction on agent_swarm_events
 * and project-scoped knowledge bundle queries on swarm_decisions.
 */
final class SwarmPerformanceIndexesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000009_swarm_performance_indexes';
    }

    public function description(): string
    {
        return 'Add composite indexes for agent_swarm_events compaction and swarm_decisions project bundle queries';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->addMysqlIndexIfMissing($pdo, 'agent_swarm_events', 'idx_agent_swarm_event_kind_created', '`event_kind`, `created_at`, `id`');
            $this->addMysqlIndexIfMissing($pdo, 'swarm_decisions', 'idx_sd_org_project', '`organization_id`, `project_public_id`, `id`');
            return;
        }
        if ($driver === 'sqlite') {
            $this->addSqliteIndexIfTableExists($pdo, 'agent_swarm_events', 'idx_agent_swarm_event_kind_created', 'event_kind, created_at, id');
            $this->addSqliteIndexIfTableExists($pdo, 'swarm_decisions', 'idx_sd_org_project', 'organization_id, project_public_id, id');
            return;
        }
        throw new RuntimeException('Swarm performance indexes migration supports MySQL and SQLite');
    }

    private function addMysqlIndexIfMissing(PDO $pdo, string $table, string $indexName, string $columnsSql): void
    {
        $tableCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $tableCheck->execute(['table' => $table]);
        if ((int)($tableCheck->fetchColumn() ?? 0) === 0) {
            return;
        }
        $idxCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :idx'
        );
        $idxCheck->execute(['table' => $table, 'idx' => $indexName]);
        if ((int)($idxCheck->fetchColumn() ?? 0) > 0) {
            return;
        }
        $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columnsSql})");
    }

    private function addSqliteIndexIfTableExists(PDO $pdo, string $table, string $indexName, string $columnsSql): void
    {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table");
        $stmt->execute(['table' => $table]);
        if ($stmt->fetchColumn() === false) {
            return;
        }
        $pdo->exec("CREATE INDEX IF NOT EXISTS {$indexName} ON {$table} ({$columnsSql})");
    }
}
