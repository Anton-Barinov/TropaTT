<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to CRM core entity tables:
 * counterparties (clients, companies and counterparties) and contacts.
 */
final class CoreEntityRowVersionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000003_core_entity_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking columns to counterparties and contacts';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'counterparties', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            IndexHelper::addColumnIfNotExists($pdo, 'contacts', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'counterparties', 'row_version')
                || !IndexHelper::columnExists($pdo, 'mysql', 'contacts', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to counterparties/contacts');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'counterparties', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            IndexHelper::addColumnIfNotExists($pdo, 'contacts', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'counterparties', 'row_version')
                || !IndexHelper::columnExists($pdo, 'sqlite', 'contacts', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to counterparties/contacts');
            }
            return;
        }
        throw new \RuntimeException('Core entity row version migration supports MySQL and SQLite');
    }
}
