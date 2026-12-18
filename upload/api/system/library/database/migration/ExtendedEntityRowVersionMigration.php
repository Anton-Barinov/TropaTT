<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to the remaining mutable core tables
 * that are updated from REST/MCP flows: ideas, calendar events, milestones,
 * chat messages, work logs, webhook subscriptions, automation rules and
 * custom field definitions.
 */
final class ExtendedEntityRowVersionMigration implements MigrationInterface
{
    private const TABLES = [
        'ideas',
        'calendar_events',
        'milestones',
        'chat_messages',
        'work_logs',
        'webhook_subscriptions',
        'automation_rules',
        'custom_fields',
    ];

    public function key(): string
    {
        return '20261218_000011_extended_entity_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking columns to ideas, calendar_events, milestones, chat_messages, work_logs, webhook_subscriptions, automation_rules and custom_fields';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            foreach (self::TABLES as $table) {
                IndexHelper::addColumnIfNotExists($pdo, $table, 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
                if (!IndexHelper::columnExists($pdo, 'mysql', $table, 'row_version')) {
                    throw new \RuntimeException('Unable to add row_version to ' . $table);
                }
            }
            return;
        }
        if ($driver === 'sqlite') {
            foreach (self::TABLES as $table) {
                IndexHelper::addColumnIfNotExists($pdo, $table, 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
                if (!IndexHelper::columnExists($pdo, 'sqlite', $table, 'row_version')) {
                    throw new \RuntimeException('Unable to add row_version to ' . $table);
                }
            }
            return;
        }
        throw new \RuntimeException('Extended entity row version migration supports MySQL and SQLite');
    }
}
