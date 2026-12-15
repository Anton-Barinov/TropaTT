<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Seed the optional knowledge.own_only permission.
 *
 * knowledge.view opens every public space of the workspace. Roles that already
 * scope tasks and projects to their own work should not receive the whole
 * company knowledge base by default: it can contain client notes, private
 * regulations and drafts. knowledge.own_only keeps the knowledge endpoints
 * available but limits lists, search and reads to resources the actor owns or
 * was explicitly granted through user, role, team or department permissions.
 *
 * The backfill applies the same least-privilege scope to existing roles that
 * already carry task.own_only + project.own_only + knowledge.view. An admin can
 * remove the permission or grant broader space/page access at any time.
 */
final class KnowledgeOwnOnlyPermissionMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261215_000001_knowledge_own_only_permission';
    }

    public function description(): string
    {
        return 'Seed knowledge.own_only permission for scoped human roles';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $stmt = $pdo->prepare('SELECT id FROM permissions WHERE code = :code');
        $stmt->execute([':code' => 'knowledge.own_only']);
        $permissionId = (int)($stmt->fetchColumn() ?: 0);

        if ($permissionId <= 0) {
            $pdo->prepare(
                'INSERT INTO permissions (public_id, code, title, created_at)
                 VALUES (:public_id, :code, :title, :created_at)'
            )->execute([
                ':public_id' => 'prm_knowledge_own_only',
                ':code' => 'knowledge.own_only',
                ':title' => 'База знаний: ограничить видимость своими и выданными разделами',
                ':created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $stmt->execute([':code' => 'knowledge.own_only']);
            $permissionId = (int)($stmt->fetchColumn() ?: 0);
        }

        if ($permissionId <= 0 || !$this->tableExists($pdo, 'role_permissions')) {
            return;
        }

        // One-time least-privilege backfill: a role that already scopes both
        // tasks and projects and can read knowledge should inherit the same
        // scope for the knowledge base instead of silently seeing public data.
        $roles = $pdo->query(
            'SELECT rp.role_id
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code IN (\'task.own_only\', \'project.own_only\', \'knowledge.view\')
             GROUP BY rp.role_id
             HAVING COUNT(DISTINCT p.code) = 3'
        )->fetchAll(PDO::FETCH_COLUMN);

        $check = $pdo->prepare(
            'SELECT 1 FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id'
        );
        $insert = $pdo->prepare(
            'INSERT INTO role_permissions (role_id, permission_id, created_at)
             VALUES (:role_id, :permission_id, :created_at)'
        );

        foreach (array_unique(array_map('intval', $roles)) as $roleId) {
            if ($roleId <= 0) {
                continue;
            }
            $check->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);
            if ($check->fetchColumn()) {
                continue;
            }
            $insert->execute([
                ':role_id' => $roleId,
                ':permission_id' => $permissionId,
                ':created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
                $stmt->execute([':table' => $table]);
                return $stmt->fetchColumn() !== false;
            }
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1');
                $stmt->execute([':table' => $table]);
                return $stmt->fetchColumn() !== false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }
}
