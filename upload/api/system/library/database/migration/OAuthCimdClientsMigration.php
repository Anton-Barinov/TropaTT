<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Widen OAuth client identifiers so Client ID Metadata Documents (HTTPS URL
 * client_id values) fit in oauth_clients, authorization codes and tokens.
 */
final class OAuthCimdClientsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000011_oauth_cimd_clients';
    }

    public function description(): string
    {
        return 'Widen OAuth client_id columns to support HTTPS Client ID Metadata Document identifiers';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec('ALTER TABLE oauth_clients MODIFY COLUMN client_id VARCHAR(512) NOT NULL');
            $pdo->exec('ALTER TABLE oauth_authorization_codes MODIFY COLUMN client_id VARCHAR(512) NOT NULL');
            $pdo->exec('ALTER TABLE oauth_tokens MODIFY COLUMN client_id VARCHAR(512) NOT NULL');
            return;
        }

        if ($driver === 'sqlite') {
            // SQLite TEXT columns already store arbitrary-length URLs.
            return;
        }

        throw new \RuntimeException('OAuth CIMD migration supports MySQL and SQLite');
    }
}
