<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Close already-expired session rows so they no longer look "active" in
 * operational queries and admin diagnostics. Runtime logins also expire
 * overdue sessions and replace same-device sessions going forward.
 */
final class SessionHygieneMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261214_000004_session_hygiene';
    }

    public function description(): string
    {
        return 'Mark expired user_sessions rows as revoked';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare(
            'UPDATE user_sessions
             SET revoked_at = :now
             WHERE revoked_at IS NULL AND expires_at <= :now_2'
        )->execute([':now' => $now, ':now_2' => $now]);
    }
}
