<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Seed the optional project.own_only permission.
 *
 * project.manage normally grants workspace-wide visibility and editing of
 * projects (AI worker roles rely on it). Adding project.own_only keeps API
 * access but scopes lists and reads to projects the user created, manages,
 * shares a team with, or has tasks in; edits stay limited to managed projects.
 */
final class ProjectOwnOnlyPermissionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261214_000003_project_own_only_permission';
    }

    public function description(): string
    {
        return 'Seed project.own_only permission for scoped human roles';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $stmt = $pdo->prepare('SELECT id FROM permissions WHERE code = :code');
        $stmt->execute([':code' => 'project.own_only']);
        if ($stmt->fetchColumn()) {
            return;
        }

        $pdo->prepare(
            'INSERT INTO permissions (public_id, code, title, created_at)
             VALUES (:public_id, :code, :title, :created_at)'
        )->execute([
            ':public_id' => 'prm_project_own_only',
            ':code' => 'project.own_only',
            ':title' => 'Проекты: ограничить видимость своими проектами',
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
