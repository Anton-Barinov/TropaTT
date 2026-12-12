<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Restore the workspace for notifications written before the recipient's
 * membership became the fallback organization source.
 *
 * NotificationService::notifyUsers() was called with a skip-user id instead of
 * an actor array, so createRecordForUser() stored organization_id = NULL. The
 * notification feed and counters filter by the active workspace, which made
 * every such row invisible (and the dashboard showed zero events) even though
 * push delivery still happened. New rows are scoped by the service now; this
 * migration repairs the historical rows.
 */
final class NotificationOrganizationBackfillMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261212_000001_notification_organization_backfill';
    }

    public function description(): string
    {
        return 'Backfill notifications.organization_id from the related task or the recipient user workspace';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if (!$this->tableExists($pdo, $driver, 'notifications')) {
            return;
        }

        if ($this->tableExists($pdo, $driver, 'tasks')
            && $this->columnExists($pdo, $driver, 'notifications', 'organization_id')) {
            $pdo->exec(
                "UPDATE notifications
                 SET organization_id = (
                     SELECT t.organization_id FROM tasks t
                     WHERE t.public_id = notifications.entity_public_id
                     LIMIT 1
                 )
                 WHERE (organization_id IS NULL OR organization_id = 0)
                   AND entity_type = 'task'
                   AND EXISTS (
                     SELECT 1 FROM tasks t
                     WHERE t.public_id = notifications.entity_public_id
                       AND t.organization_id IS NOT NULL
                       AND t.organization_id > 0
                   )"
            );
        }

        if ($this->tableExists($pdo, $driver, 'organization_memberships')
            && $this->columnExists($pdo, $driver, 'notifications', 'organization_id')) {
            $pdo->exec(
                "UPDATE notifications
                 SET organization_id = (
                     SELECT MIN(om.organization_id) FROM organization_memberships om
                     WHERE om.user_id = notifications.user_id
                 )
                 WHERE (organization_id IS NULL OR organization_id = 0)
                   AND EXISTS (
                     SELECT 1 FROM organization_memberships om
                     WHERE om.user_id = notifications.user_id
                   )"
            );
        }
    }

    private function tableExists(PDO $pdo, string $driver, string $table): bool
    {
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
                $stmt->execute(['table' => $table]);
                return (bool)$stmt->fetchColumn();
            }

            $stmt = $pdo->prepare(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1'
            );
            $stmt->execute(['table' => $table]);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable) {
            return false;
        }
    }

    private function columnExists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->query("PRAGMA table_info({$table})");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    if (strtolower((string)($row['name'] ?? '')) === strtolower($column)) {
                        return true;
                    }
                }
                return false;
            }

            $stmt = $pdo->prepare(
                'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column LIMIT 1'
            );
            $stmt->execute(['table' => $table, 'column' => $column]);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable) {
            return false;
        }
    }
}
