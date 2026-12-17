<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Seed read-only view permissions for tasks, projects and clients.
 *
 * Before this migration a role could only receive task.manage/project.manage/
 * client.manage, which also grants create/update/delete rights. Read-only
 * agents and scoped API keys need *.view so they can read without mutating.
 */
final class ReadViewPermissionsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000003_read_view_permissions';
    }

    public function description(): string
    {
        return 'Seed read-only *.view permissions for tasks, projects, clients, counterparties, companies and contacts';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $rows = [
            ['prm_task_view', 'task.view', 'Задачи: просмотр'],
            ['prm_project_view', 'project.view', 'Проекты: просмотр'],
            ['prm_client_view', 'client.view', 'Клиенты: просмотр'],
            ['prm_counterparty_view', 'counterparty.view', 'Контрагенты: просмотр'],
            ['prm_company_view', 'company.view', 'Компании: просмотр'],
            ['prm_contact_view', 'contact.view', 'Контакты: просмотр'],
        ];
        $find = $pdo->prepare('SELECT id FROM permissions WHERE code = :code');
        $insert = $pdo->prepare(
            'INSERT INTO permissions (public_id, code, title, created_at)
             VALUES (:public_id, :code, :title, :created_at)'
        );
        foreach ($rows as [$publicId, $code, $title]) {
            $find->execute([':code' => $code]);
            if ($find->fetchColumn() !== false) {
                continue;
            }
            $find->closeCursor();
            $insert->execute([
                ':public_id' => $publicId,
                ':code' => $code,
                ':title' => $title,
                ':created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
        $find->closeCursor();
        $insert->closeCursor();
    }
}
