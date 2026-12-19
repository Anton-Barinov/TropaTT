<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

final class SnapshotDriftRepairMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261219_000001_snapshot_drift_repair';
    }

    public function description(): string
    {
        return 'Repair clean-install snapshot drift for statuses.progress_percent, webhook_deliveries.source_event_id, knowledge_comment_sources and install permissions';
    }

    public function up(PDO $pdo, string $driver): void
    {
        (new StatusProgressPercentMigration())->up($pdo, $driver);
        (new WebhookSourceEventIdMigration())->up($pdo, $driver);
        (new KnowledgeCommentSourcesMigration())->up($pdo, $driver);
        (new InstallGranularPermissionsMigration())->up($pdo, $driver);
    }
}
