<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to saved_views.
 */
final class SavedViewRowVersionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000010_saved_view_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking column to saved_views';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'saved_views', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'saved_views', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to saved_views');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'saved_views', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'saved_views', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to saved_views');
            }
            return;
        }
        throw new \RuntimeException('Saved view row version migration supports MySQL and SQLite');
    }
}
