<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Seed baseline permissions for the built-in manager and user roles.
 *
 * Fresh installations created both roles without any permission row, so a new
 * employee could sign in but every page and API call was denied until an
 * administrator configured the matrix manually. Existing installations that
 * already configured these roles are left untouched: the migration only fills
 * a role while it has no permissions at all.
 */
final class DefaultRolePermissionsMigration implements MigrationInterface
{
    /** @var array<string, list<string>> */
    private const ROLE_GRANTS = [
        'manager' => [
            'task.manage', 'task.view',
            'project.manage', 'project.view',
            'client.manage', 'client.view',
            'counterparty.manage', 'counterparty.view',
            'company.manage', 'company.view',
            'contact.manage', 'contact.view',
            'team.manage', 'department.manage',
            'user.view',
            'chat.use',
            'idea.view', 'idea.manage',
            'knowledge.view', 'knowledge.create', 'knowledge.edit', 'knowledge.comment', 'knowledge.export',
            'approval.manage',
            'intake.view',
            'spec.view',
        ],
        'user' => [
            'task.manage', 'task.view',
            'project.view',
            'client.view', 'counterparty.view', 'company.view', 'contact.view',
            'user.view',
            'chat.use',
            'idea.view',
            'knowledge.view', 'knowledge.create', 'knowledge.edit', 'knowledge.comment',
        ],
    ];

    public function key(): string
    {
        return '20261218_000001_default_role_permissions';
    }

    public function description(): string
    {
        return 'Seed baseline permissions for built-in manager and user roles when they are empty';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach (self::ROLE_GRANTS as $roleCode => $permissionCodes) {
            $roleStmt = $pdo->prepare('SELECT id FROM roles WHERE code = :code LIMIT 1');
            $roleStmt->execute([':code' => $roleCode]);
            $roleId = (int)($roleStmt->fetchColumn() ?: 0);
            $roleStmt->closeCursor();
            if ($roleId <= 0) {
                continue;
            }

            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM role_permissions WHERE role_id = :role_id');
            $countStmt->execute([':role_id' => $roleId]);
            if ((int)$countStmt->fetchColumn() > 0) {
                $countStmt->closeCursor();
                continue;
            }
            $countStmt->closeCursor();

            $permStmt = $pdo->prepare('SELECT id FROM permissions WHERE code = :code LIMIT 1');
            $linkStmt = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id, created_at) VALUES (:role_id, :permission_id, :created_at)');
            foreach ($permissionCodes as $code) {
                $permStmt->execute([':code' => $code]);
                $permissionId = (int)($permStmt->fetchColumn() ?: 0);
                $permStmt->closeCursor();
                if ($permissionId <= 0) {
                    continue;
                }
                $linkStmt->execute([
                    ':role_id' => $roleId,
                    ':permission_id' => $permissionId,
                    ':created_at' => $now,
                ]);
            }
        }
    }
}
