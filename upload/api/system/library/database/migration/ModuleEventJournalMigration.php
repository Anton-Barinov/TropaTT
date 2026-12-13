<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Durable, workspace-scoped journal of domain facts for installed modules.
 *
 * Core mutations write one row per interested module inside the same database
 * transaction as the mutation itself. A module later transfers its rows into
 * its own outbox; the journal therefore guarantees that a committed task,
 * comment or project change is never lost just because a post-commit hook or
 * an HTTP request failed. No message body is stored.
 */
final class ModuleEventJournalMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261213_000001_module_event_journal';
    }

    public function description(): string
    {
        return 'Create the transactional module event journal and quota ledger';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `module_event_journal` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `module_name` VARCHAR(190) NOT NULL,
            `organization_id` INT NOT NULL,
            `operation_id` CHAR(32) NOT NULL,
            `entity_type` VARCHAR(16) NOT NULL,
            `entity_public_id` VARCHAR(64) NOT NULL,
            `kind` VARCHAR(16) NOT NULL,
            `action_key` VARCHAR(64) NOT NULL,
            `old_assignee_id` INT NULL,
            `new_assignee_id` INT NULL,
            `assignment_version` INT UNSIGNED NOT NULL DEFAULT 0,
            `actor_id` INT NULL,
            `author_id` INT NULL,
            `comment_public_id` VARCHAR(64) NULL,
            `changed_fields` TEXT NULL,
            `origin` VARCHAR(32) NOT NULL DEFAULT 'web',
            `occurred_at` DATETIME NOT NULL,
            `state` VARCHAR(16) NOT NULL DEFAULT 'pending',
            `transferred_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_module_event_fact` (`module_name`,`organization_id`,`entity_type`,`entity_public_id`,`kind`,`action_key`),
            KEY `idx_module_event_scan` (`module_name`,`organization_id`,`state`,`occurred_at`,`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `module_api_quota_usage` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `account_key` CHAR(64) NOT NULL,
            `scope_key` VARCHAR(190) NOT NULL,
            `bucket` VARCHAR(16) NOT NULL,
            `used_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_module_quota_scan` (`account_key`,`bucket`,`used_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // IndexHelper keeps the migration idempotent on hosts where the table
        // already exists without one of the indexes.
        if (!IndexHelper::indexExists($pdo, $driver, 'module_event_journal', 'idx_module_event_scan')) {
            $pdo->exec('CREATE INDEX `idx_module_event_scan` ON `module_event_journal` (`module_name`,`organization_id`,`state`,`occurred_at`,`id`)');
        }
    }
}
