<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Adds immutable resource-level binding columns (bound_resource_type and
 * bound_resource_public_id) to api_keys so keys can be restricted to a single
 * project or task.
 */
final class ApiKeyResourceBindingMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000014_api_key_resource_binding';
    }

    public function description(): string
    {
        return 'Add bound_resource_type and bound_resource_public_id columns and index to api_keys';
    }

    public function up(PDO $pdo, string $driver): void
    {
        IndexHelper::addColumnIfNotExists($pdo, 'api_keys', 'bound_resource_type', 'VARCHAR(32) NULL', $driver);
        IndexHelper::addColumnIfNotExists($pdo, 'api_keys', 'bound_resource_public_id', 'VARCHAR(64) NULL', $driver);
        IndexHelper::createIndexIfNotExists(
            $pdo,
            'api_keys',
            'idx_api_keys_bound_resource',
            'bound_resource_type, bound_resource_public_id',
            false,
            $driver
        );
    }
}
