<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Internal CODEOWNERS-style path policies for swarm claim_paths protection.
 */
final class SwarmFinalPolishMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000008_swarm_final_polish';
    }

    public function description(): string
    {
        return 'Add repo_path_policies table for protected path prefixes in swarm coordination';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS repo_path_policies (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                repo_scope VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
                path_prefix VARCHAR(255) NOT NULL,
                required_role VARCHAR(64) NULL DEFAULT NULL,
                require_human_approval TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_rpp_org_scope_prefix (organization_id, repo_scope, path_prefix)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS repo_path_policies (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                repo_scope TEXT NOT NULL DEFAULT '',
                path_prefix TEXT NOT NULL,
                required_role TEXT NULL,
                require_human_approval INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                UNIQUE (organization_id, repo_scope, path_prefix)
            )");
            return;
        }

        throw new RuntimeException('Swarm final polish migration supports MySQL and SQLite');
    }
}
