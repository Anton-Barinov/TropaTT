<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * The installer created the default knowledge space without organization_id,
 * while the knowledge ACL requires an editable space in the actor's workspace.
 * As a result "create page" failed on fresh installations (`Knowledge space
 * with edit access is required`) and knowledge notifications could never fire.
 */
final class KnowledgeSpaceOrganizationBackfillMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261212_000002_knowledge_space_organization_backfill';
    }

    public function description(): string
    {
        return 'Backfill knowledge_spaces.organization_id from the default workspace';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if (!$this->tableExists($pdo, $driver, 'knowledge_spaces')) {
            return;
        }
        $default = $pdo->query('SELECT id FROM organizations ORDER BY id ASC LIMIT 1')->fetchColumn();
        if ($default === false || $default === null) {
            return;
        }

        IndexHelper::addColumnIfNotExists($pdo, 'knowledge_spaces', 'organization_id', 'INTEGER NULL', $driver);
        if (!IndexHelper::columnExists($pdo, $driver, 'knowledge_spaces', 'organization_id')) {
            return;
        }

        $pdo->prepare('UPDATE knowledge_spaces SET organization_id = :organization_id WHERE organization_id IS NULL OR organization_id = 0')
            ->execute(['organization_id' => (int)$default]);
        IndexHelper::createIndexIfNotExists(
            $pdo,
            'knowledge_spaces',
            'idx_knowledge_spaces_organization',
            'organization_id',
            false,
            $driver
        );
    }

    private function tableExists(PDO $pdo, string $driver, string $table): bool
    {
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
                $stmt->execute(['table' => $table]);
                return (bool)$stmt->fetchColumn();
            }

            $stmt = $pdo->prepare(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1'
            );
            $stmt->execute(['table' => $table]);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable) {
            return false;
        }
    }
}
