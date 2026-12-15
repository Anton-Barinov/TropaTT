<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Adds monotonic role-assignment versions and the route snapshot column used
 * by project notification recipients (revoked+re-granted role guard).
 */
final class ModuleRoleVersionsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261215_000001_module_role_versions';
    }

    public function description(): string
    {
        return 'Create module role versions table and add route snapshot column to the module event journal';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS `module_role_versions` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `organization_id` INT NOT NULL,
                `scope` VARCHAR(16) NOT NULL,
                `scope_key` VARCHAR(64) NOT NULL,
                `role` VARCHAR(32) NOT NULL,
                `user_id` INT NOT NULL DEFAULT 0,
                `version` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_module_role_version` (`organization_id`,`scope`,`scope_key`,`role`,`user_id`),
                KEY `idx_module_role_version_scope` (`organization_id`,`scope`,`scope_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS module_role_versions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                scope VARCHAR(16) NOT NULL,
                scope_key VARCHAR(64) NOT NULL,
                role VARCHAR(32) NOT NULL,
                user_id INTEGER NOT NULL DEFAULT 0,
                version INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL,
                UNIQUE (organization_id, scope, scope_key, role, user_id)
            )');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_module_role_version_scope ON module_role_versions (organization_id, scope, scope_key)');
        }
        IndexHelper::addColumnIfNotExists($pdo, 'module_event_journal', 'role_snapshot', 'TEXT NULL', $driver);
    }
}
