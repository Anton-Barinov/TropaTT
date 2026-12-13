<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

final class TaskEstimatesUpdatedAtIndexMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261213_000003_task_estimates_updated_at_index';
    }

    public function description(): string
    {
        return 'Index task estimate update timestamps for delta task sync';
    }

    public function up(PDO $pdo, string $driver): void
    {
        IndexHelper::createIndexIfNotExists(
            $pdo,
            'task_estimates',
            'idx_task_estimates_updated_at',
            'updated_at',
            false,
            $driver
        );
    }
}
