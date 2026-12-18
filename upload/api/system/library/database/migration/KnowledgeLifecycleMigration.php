<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Knowledge lifecycle: version history for custom playbooks and
 * deduplication/decay fields for agent experience and team project lessons.
 */
final class KnowledgeLifecycleMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261218_000012_knowledge_lifecycle';
    }

    public function description(): string
    {
        return 'Create agent_playbook_versions and add superseded/task link lifecycle columns to agent_experience and project_lessons';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_playbook_versions (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                playbook_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                version INT UNSIGNED NOT NULL,
                name VARCHAR(64) NOT NULL,
                title VARCHAR(160) NOT NULL,
                description VARCHAR(500) NOT NULL,
                body_markdown MEDIUMTEXT NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                change_note VARCHAR(500) NULL,
                created_by_user_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agent_playbook_versions_public_id (public_id),
                UNIQUE KEY uq_agent_playbook_versions_version (playbook_id, version),
                KEY idx_agent_playbook_versions_org (organization_id, playbook_id, version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if ($this->tableExists($pdo, 'mysql', 'agent_experience')) {
                IndexHelper::addColumnIfNotExists($pdo, 'agent_experience', 'superseded_by_public_id', 'VARCHAR(64) NULL', 'mysql');
                IndexHelper::addColumnIfNotExists($pdo, 'agent_experience', 'superseded_at', 'DATETIME NULL', 'mysql');
            }
            if ($this->tableExists($pdo, 'mysql', 'project_lessons')) {
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'superseded_by_public_id', 'VARCHAR(64) NULL', 'mysql');
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'superseded_at', 'DATETIME NULL', 'mysql');
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'task_public_id', 'VARCHAR(64) NULL', 'mysql');
                IndexHelper::createIndexIfNotExists($pdo, 'project_lessons', 'idx_project_lessons_task', 'organization_id, project_public_id, task_public_id', false, 'mysql');
            }
            return;
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS agent_playbook_versions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id TEXT NOT NULL UNIQUE,
                playbook_id INTEGER NOT NULL,
                organization_id INTEGER NOT NULL DEFAULT 0,
                version INTEGER NOT NULL,
                name TEXT NOT NULL,
                title TEXT NOT NULL,
                description TEXT NOT NULL,
                body_markdown TEXT NOT NULL,
                is_enabled INTEGER NOT NULL DEFAULT 1,
                change_note TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NOT NULL,
                UNIQUE (playbook_id, version)
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_playbook_versions_org ON agent_playbook_versions (organization_id, playbook_id, version)');
            if ($this->tableExists($pdo, 'sqlite', 'agent_experience')) {
                IndexHelper::addColumnIfNotExists($pdo, 'agent_experience', 'superseded_by_public_id', 'TEXT NULL', 'sqlite');
                IndexHelper::addColumnIfNotExists($pdo, 'agent_experience', 'superseded_at', 'TEXT NULL', 'sqlite');
            }
            if ($this->tableExists($pdo, 'sqlite', 'project_lessons')) {
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'superseded_by_public_id', 'TEXT NULL', 'sqlite');
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'superseded_at', 'TEXT NULL', 'sqlite');
                IndexHelper::addColumnIfNotExists($pdo, 'project_lessons', 'task_public_id', 'TEXT NULL', 'sqlite');
                IndexHelper::createIndexIfNotExists($pdo, 'project_lessons', 'idx_project_lessons_task', 'organization_id, project_public_id, task_public_id', false, 'sqlite');
            }
            return;
        }

        throw new \RuntimeException('Knowledge lifecycle migration supports MySQL and SQLite');
    }

    private function tableExists(PDO $pdo, string $driver, string $table): bool
    {
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
            $stmt->execute([':table' => $table]);
            return (bool)$stmt->fetchColumn();
        }
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1');
            $stmt->execute([':table' => $table]);
            return (bool)$stmt->fetchColumn();
        }
        return false;
    }
}
