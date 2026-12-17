<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * OAuth 2.1 resource/authorization server storage for MCP clients:
 * dynamically registered public clients, single-use PKCE authorization codes
 * and hashed short-lived access/refresh tokens.
 */
final class OAuthServerMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000007_oauth_server';
    }

    public function description(): string
    {
        return 'Create OAuth 2.1 clients, authorization codes and hashed token tables for MCP authorization';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_clients (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                client_id VARCHAR(128) NOT NULL,
                client_name VARCHAR(255) NOT NULL,
                redirect_uris LONGTEXT NOT NULL,
                grant_types VARCHAR(255) NOT NULL DEFAULT 'authorization_code refresh_token',
                scopes LONGTEXT NULL,
                token_endpoint_auth_method VARCHAR(32) NOT NULL DEFAULT 'none',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_oauth_clients_public_id (public_id),
                UNIQUE KEY uq_oauth_clients_client_id (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_authorization_codes (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                code_hash VARCHAR(128) NOT NULL,
                client_id VARCHAR(128) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                redirect_uri VARCHAR(1000) NOT NULL,
                scope TEXT NOT NULL,
                code_challenge VARCHAR(128) NOT NULL,
                code_challenge_method VARCHAR(16) NOT NULL DEFAULT 'S256',
                resource VARCHAR(255) NOT NULL,
                expires_at DATETIME NOT NULL,
                consumed_at DATETIME NULL DEFAULT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_oauth_codes_public_id (public_id),
                UNIQUE KEY uq_oauth_codes_hash (code_hash),
                KEY idx_oauth_codes_client (client_id),
                KEY idx_oauth_codes_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_tokens (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                client_id VARCHAR(128) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                access_token_hash VARCHAR(128) NOT NULL,
                refresh_token_hash VARCHAR(128) NULL DEFAULT NULL,
                scope TEXT NOT NULL,
                resource VARCHAR(255) NOT NULL,
                access_expires_at DATETIME NOT NULL,
                refresh_expires_at DATETIME NULL DEFAULT NULL,
                revoked_at DATETIME NULL DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_oauth_tokens_public_id (public_id),
                UNIQUE KEY uq_oauth_tokens_access (access_token_hash),
                UNIQUE KEY uq_oauth_tokens_refresh (refresh_token_hash),
                KEY idx_oauth_tokens_user (user_id),
                KEY idx_oauth_tokens_client (client_id),
                KEY idx_oauth_tokens_access_expires (access_expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                client_id TEXT NOT NULL UNIQUE,
                client_name TEXT NOT NULL,
                redirect_uris TEXT NOT NULL,
                grant_types TEXT NOT NULL DEFAULT 'authorization_code refresh_token',
                scopes TEXT NULL,
                token_endpoint_auth_method TEXT NOT NULL DEFAULT 'none',
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_authorization_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                code_hash TEXT NOT NULL UNIQUE,
                client_id TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                redirect_uri TEXT NOT NULL,
                scope TEXT NOT NULL,
                code_challenge TEXT NOT NULL,
                code_challenge_method TEXT NOT NULL DEFAULT 'S256',
                resource TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                consumed_at TEXT NULL,
                created_at TEXT NOT NULL
            )");
            $pdo->exec("CREATE TABLE IF NOT EXISTS oauth_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                client_id TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                access_token_hash TEXT NOT NULL UNIQUE,
                refresh_token_hash TEXT NULL UNIQUE,
                scope TEXT NOT NULL,
                resource TEXT NOT NULL,
                access_expires_at TEXT NOT NULL,
                refresh_expires_at TEXT NULL,
                revoked_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_oauth_codes_client ON oauth_authorization_codes (client_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_oauth_codes_expires ON oauth_authorization_codes (expires_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_oauth_tokens_user ON oauth_tokens (user_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_oauth_tokens_client ON oauth_tokens (client_id)');
            return;
        }

        throw new \RuntimeException('OAuth server migration supports MySQL and SQLite');
    }
}
