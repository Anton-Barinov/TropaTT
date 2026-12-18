<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to recurring_rules and organizations.
 */
final class RecurringOrganizationRowVersionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000007_recurring_organization_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking columns to recurring_rules and organizations';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'recurring_rules', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            IndexHelper::addColumnIfNotExists($pdo, 'organizations', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'recurring_rules', 'row_version')
                || !IndexHelper::columnExists($pdo, 'mysql', 'organizations', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to recurring_rules/organizations');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'recurring_rules', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            IndexHelper::addColumnIfNotExists($pdo, 'organizations', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'recurring_rules', 'row_version')
                || !IndexHelper::columnExists($pdo, 'sqlite', 'organizations', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to recurring_rules/organizations');
            }
            return;
        }
        throw new \RuntimeException('Recurring/organization row version migration supports MySQL and SQLite');
    }
}
