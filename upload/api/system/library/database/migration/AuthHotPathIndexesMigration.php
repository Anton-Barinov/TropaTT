<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Adds hot-path lookup indexes for API key authentication and RBAC role/permission resolution.
 */
final class AuthHotPathIndexesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000010_auth_hot_path_indexes';
    }

    public function description(): string
    {
        return 'Add lookup indexes for api_keys.key_hash, api_keys(client_id, revoked_at), user_roles(user_id, role_id), and role_permissions(role_id, permission_id)';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->addMysqlIndexIfMissing($pdo, 'api_keys', 'idx_api_keys_key_hash', '`key_hash`(191)');
            $this->addMysqlIndexIfMissing($pdo, 'api_keys', 'idx_api_keys_client_revoked', '`client_id`, `revoked_at`');
            $this->addMysqlIndexIfMissing($pdo, 'user_roles', 'idx_user_roles_user_role', '`user_id`, `role_id`');
            $this->addMysqlIndexIfMissing($pdo, 'role_permissions', 'idx_role_permissions_role_perm', '`role_id`, `permission_id`');
            return;
        }
        if ($driver === 'sqlite') {
            $this->addSqliteIndexIfTableExists($pdo, 'api_keys', 'idx_api_keys_key_hash', 'key_hash');
            $this->addSqliteIndexIfTableExists($pdo, 'api_keys', 'idx_api_keys_client_revoked', 'client_id, revoked_at');
            $this->addSqliteIndexIfTableExists($pdo, 'user_roles', 'idx_user_roles_user_role', 'user_id, role_id');
            $this->addSqliteIndexIfTableExists($pdo, 'role_permissions', 'idx_role_permissions_role_perm', 'role_id, permission_id');
            return;
        }
        throw new RuntimeException('Auth hot-path indexes migration supports MySQL and SQLite');
    }

    private function addMysqlIndexIfMissing(PDO $pdo, string $table, string $indexName, string $columnsSql): void
    {
        $tableCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $tableCheck->execute(['table' => $table]);
        if ((int)($tableCheck->fetchColumn() ?? 0) === 0) {
            return;
        }
        $idxCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :idx'
        );
        $idxCheck->execute(['table' => $table, 'idx' => $indexName]);
        if ((int)($idxCheck->fetchColumn() ?? 0) > 0) {
            return;
        }
        $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columnsSql})");
    }

    private function addSqliteIndexIfTableExists(PDO $pdo, string $table, string $indexName, string $columnsSql): void
    {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table");
        $stmt->execute(['table' => $table]);
        if ($stmt->fetchColumn() === false) {
            return;
        }
        $pdo->exec("CREATE INDEX IF NOT EXISTS {$indexName} ON {$table} ({$columnsSql})");
    }
}
