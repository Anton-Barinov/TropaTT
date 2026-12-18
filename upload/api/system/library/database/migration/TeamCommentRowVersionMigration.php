<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optimistic-concurrency row_version to teams (including departments,
 * stored with team_type='department') and task comments.
 */
final class TeamCommentRowVersionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000005_team_comment_row_version';
    }

    public function description(): string
    {
        return 'Add row_version optimistic locking columns to teams and comments';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'teams', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            IndexHelper::addColumnIfNotExists($pdo, 'comments', 'row_version', 'INT UNSIGNED NOT NULL DEFAULT 1', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'teams', 'row_version')
                || !IndexHelper::columnExists($pdo, 'mysql', 'comments', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to teams/comments');
            }
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'teams', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            IndexHelper::addColumnIfNotExists($pdo, 'comments', 'row_version', 'INTEGER NOT NULL DEFAULT 1', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'teams', 'row_version')
                || !IndexHelper::columnExists($pdo, 'sqlite', 'comments', 'row_version')) {
                throw new \RuntimeException('Unable to add row_version to teams/comments');
            }
            return;
        }
        throw new \RuntimeException('Team/comment row version migration supports MySQL and SQLite');
    }
}
