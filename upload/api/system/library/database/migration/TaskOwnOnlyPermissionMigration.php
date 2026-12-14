<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Seed the optional task.own_only permission.
 *
 * task.manage grants access to task endpoints and, by default, workspace-wide
 * task visibility (the behaviour AI worker roles rely on). A human role can add
 * task.own_only to keep endpoint access but scope lists, search and edits to
 * tasks the user owns, is assigned to, manages or shares a project team with.
 */
final class TaskOwnOnlyPermissionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261214_000002_task_own_only_permission';
    }

    public function description(): string
    {
        return 'Seed task.own_only permission for scoped human roles';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $stmt = $pdo->prepare('SELECT id FROM permissions WHERE code = :code');
        $stmt->execute([':code' => 'task.own_only']);
        if ($stmt->fetchColumn()) {
            return;
        }

        $pdo->prepare(
            'INSERT INTO permissions (public_id, code, title, created_at)
             VALUES (:public_id, :code, :title, :created_at)'
        )->execute([
            ':public_id' => 'prm_task_own_only',
            ':code' => 'task.own_only',
            ':title' => 'Задачи: ограничить видимость своими задачами',
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
