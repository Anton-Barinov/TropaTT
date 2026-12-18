<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to users.
 */
final class UserRowVersionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000008_user_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking column to users';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'users', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'users', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to users');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'users', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'users', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to users');
            }
            return;
        }
        throw new \RuntimeException('User row version migration supports MySQL and SQLite');
    }
}
