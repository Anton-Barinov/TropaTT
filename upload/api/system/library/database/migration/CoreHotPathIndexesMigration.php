<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Adds lookup indexes for settings(scope, name) and tasks(organization_id, needs_human_triage, deleted_at).
 */
final class CoreHotPathIndexesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000011_core_hot_path_indexes';
    }

    public function description(): string
    {
        return 'Add lookup indexes for settings(scope, name) and tasks(organization_id, needs_human_triage, deleted_at)';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->addMysqlIndexIfMissing($pdo, 'settings', 'idx_settings_scope_name', '`scope`, `name`');
            $this->addMysqlIndexIfMissing($pdo, 'tasks', 'idx_tasks_org_triage_deleted', '`organization_id`, `needs_human_triage`, `deleted_at`');
            return;
        }
        if ($driver === 'sqlite') {
            $this->addSqliteIndexIfTableExists($pdo, 'settings', 'idx_settings_scope_name', 'scope, name');
            $this->addSqliteIndexIfTableExists($pdo, 'tasks', 'idx_tasks_org_triage_deleted', 'organization_id, needs_human_triage, deleted_at');
            return;
        }
        throw new RuntimeException('Core hot-path indexes migration supports MySQL and SQLite');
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
