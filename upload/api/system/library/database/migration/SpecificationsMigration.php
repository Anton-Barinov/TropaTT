<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Native spec-driven development workspace: living specifications,
 * structured requirements/scenarios, change proposals with delta operations,
 * implementation task checklists, conflict-safe archive and audit events.
 */
final class SpecificationsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000001_specifications';
    }

    public function description(): string
    {
        return 'Create specifications, requirements, changes, delta specs, tasks and events tables';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $this->createMysql($pdo);
        } else {
            $this->createPortable($pdo);
        }
        $this->seedPermissions($pdo);
    }

    private function createMysql(PDO $pdo): void
    {
        $tables = [
            "CREATE TABLE IF NOT EXISTS specifications (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                project_id BIGINT UNSIGNED NULL,
                slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NOT NULL,
                purpose_markdown MEDIUMTEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                revision INT UNSIGNED NOT NULL DEFAULT 1,
                requirement_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_by_user_id BIGINT UNSIGNED NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY uq_specifications_public_id (public_id),
                UNIQUE KEY uq_specifications_org_slug (organization_id, slug),
                KEY idx_specifications_org_project (organization_id, project_id, status, updated_at),
                KEY idx_specifications_org_updated (organization_id, updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_requirements (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                spec_id BIGINT UNSIGNED NOT NULL,
                requirement_key VARCHAR(96) NOT NULL,
                title VARCHAR(255) NOT NULL,
                strength VARCHAR(16) NOT NULL DEFAULT 'must',
                statement_markdown MEDIUMTEXT NOT NULL,
                scenarios_json MEDIUMTEXT NULL,
                position INT UNSIGNED NOT NULL DEFAULT 0,
                revision INT UNSIGNED NOT NULL DEFAULT 1,
                source_change_id BIGINT UNSIGNED NULL,
                created_by_user_id BIGINT UNSIGNED NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_requirements_public_id (public_id),
                UNIQUE KEY uq_spec_requirements_key (spec_id, requirement_key),
                KEY idx_spec_requirements_spec_pos (spec_id, position),
                KEY idx_spec_requirements_org_spec (organization_id, spec_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_changes (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                project_id BIGINT UNSIGNED NULL,
                slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NOT NULL,
                summary VARCHAR(500) NULL,
                intent MEDIUMTEXT NULL,
                scope_in MEDIUMTEXT NULL,
                scope_out MEDIUMTEXT NULL,
                approach MEDIUMTEXT NULL,
                design_markdown MEDIUMTEXT NULL,
                labels_json TEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'draft',
                created_by_user_id BIGINT UNSIGNED NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                archived_by_user_id BIGINT UNSIGNED NULL,
                archived_at DATETIME NULL,
                archive_json LONGTEXT NULL,
                archive_markdown LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_changes_public_id (public_id),
                UNIQUE KEY uq_spec_changes_org_slug (organization_id, slug),
                KEY idx_spec_changes_org_status (organization_id, status, updated_at),
                KEY idx_spec_changes_org_project (organization_id, project_id, updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_change_targets (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                change_id BIGINT UNSIGNED NOT NULL,
                spec_id BIGINT UNSIGNED NULL,
                target_slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NULL,
                purpose_markdown MEDIUMTEXT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_change_targets_public_id (public_id),
                UNIQUE KEY uq_spec_change_targets_slug (change_id, target_slug),
                KEY idx_spec_change_targets_change (change_id, sort_order),
                KEY idx_spec_change_targets_spec (spec_id),
                KEY idx_spec_change_targets_org (organization_id, change_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_change_deltas (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                change_id BIGINT UNSIGNED NOT NULL,
                target_id BIGINT UNSIGNED NOT NULL,
                op VARCHAR(16) NOT NULL,
                requirement_key VARCHAR(96) NOT NULL,
                title VARCHAR(255) NOT NULL,
                strength VARCHAR(16) NOT NULL DEFAULT 'must',
                statement_markdown MEDIUMTEXT NULL,
                scenarios_json MEDIUMTEXT NULL,
                base_requirement_id BIGINT UNSIGNED NULL,
                base_requirement_revision INT UNSIGNED NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_change_deltas_public_id (public_id),
                UNIQUE KEY uq_spec_change_deltas_target_key (target_id, requirement_key),
                KEY idx_spec_change_deltas_change (change_id, target_id, sort_order),
                KEY idx_spec_change_deltas_org (organization_id, change_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_change_tasks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                change_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(255) NOT NULL,
                details TEXT NULL,
                is_done TINYINT(1) NOT NULL DEFAULT 0,
                linked_task_id BIGINT UNSIGNED NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by_user_id BIGINT UNSIGNED NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_change_tasks_public_id (public_id),
                KEY idx_spec_change_tasks_change (change_id, sort_order, id),
                KEY idx_spec_change_tasks_org (organization_id, change_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS spec_change_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id VARCHAR(64) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                change_id BIGINT UNSIGNED NULL,
                spec_id BIGINT UNSIGNED NULL,
                actor_user_id BIGINT UNSIGNED NULL,
                event_type VARCHAR(64) NOT NULL,
                payload_json MEDIUMTEXT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_spec_change_events_public_id (public_id),
                KEY idx_spec_change_events_change (change_id, id),
                KEY idx_spec_change_events_spec (spec_id, id),
                KEY idx_spec_change_events_org (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($tables as $sql) {
            $pdo->exec($sql);
        }
    }

    private function createPortable(PDO $pdo): void
    {
        $tables = [
            'CREATE TABLE IF NOT EXISTS specifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                project_id INTEGER NULL,
                slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NOT NULL,
                purpose_markdown TEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'active\',
                revision INTEGER NOT NULL DEFAULT 1,
                requirement_count INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NULL,
                updated_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                UNIQUE (organization_id, slug)
            )',
            'CREATE TABLE IF NOT EXISTS spec_requirements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                spec_id INTEGER NOT NULL,
                requirement_key VARCHAR(96) NOT NULL,
                title VARCHAR(255) NOT NULL,
                strength VARCHAR(16) NOT NULL DEFAULT \'must\',
                statement_markdown TEXT NOT NULL,
                scenarios_json TEXT NULL,
                position INTEGER NOT NULL DEFAULT 0,
                revision INTEGER NOT NULL DEFAULT 1,
                source_change_id INTEGER NULL,
                created_by_user_id INTEGER NULL,
                updated_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (spec_id, requirement_key)
            )',
            'CREATE TABLE IF NOT EXISTS spec_changes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                project_id INTEGER NULL,
                slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NOT NULL,
                summary VARCHAR(500) NULL,
                intent TEXT NULL,
                scope_in TEXT NULL,
                scope_out TEXT NULL,
                approach TEXT NULL,
                design_markdown TEXT NULL,
                labels_json TEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'draft\',
                created_by_user_id INTEGER NULL,
                updated_by_user_id INTEGER NULL,
                archived_by_user_id INTEGER NULL,
                archived_at DATETIME NULL,
                archive_json TEXT NULL,
                archive_markdown TEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                row_version INTEGER NOT NULL DEFAULT 1,
                UNIQUE (organization_id, slug)
            )',
            'CREATE TABLE IF NOT EXISTS spec_change_targets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                change_id INTEGER NOT NULL,
                spec_id INTEGER NULL,
                target_slug VARCHAR(120) NOT NULL,
                title VARCHAR(255) NULL,
                purpose_markdown TEXT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (change_id, target_slug)
            )',
            'CREATE TABLE IF NOT EXISTS spec_change_deltas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                change_id INTEGER NOT NULL,
                target_id INTEGER NOT NULL,
                op VARCHAR(16) NOT NULL,
                requirement_key VARCHAR(96) NOT NULL,
                title VARCHAR(255) NOT NULL,
                strength VARCHAR(16) NOT NULL DEFAULT \'must\',
                statement_markdown TEXT NULL,
                scenarios_json TEXT NULL,
                base_requirement_id INTEGER NULL,
                base_requirement_revision INTEGER NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (target_id, requirement_key)
            )',
            'CREATE TABLE IF NOT EXISTS spec_change_tasks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                change_id INTEGER NOT NULL,
                title VARCHAR(255) NOT NULL,
                details TEXT NULL,
                is_done INTEGER NOT NULL DEFAULT 0,
                linked_task_id INTEGER NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NULL,
                updated_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS spec_change_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                public_id VARCHAR(64) NOT NULL UNIQUE,
                organization_id INTEGER NOT NULL DEFAULT 0,
                change_id INTEGER NULL,
                spec_id INTEGER NULL,
                actor_user_id INTEGER NULL,
                event_type VARCHAR(64) NOT NULL,
                payload_json TEXT NULL,
                created_at DATETIME NOT NULL
            )',
        ];
        foreach ($tables as $sql) {
            $pdo->exec($sql);
        }
        foreach ([
            'CREATE INDEX IF NOT EXISTS idx_specifications_org_project ON specifications (organization_id, project_id, status, updated_at)',
            'CREATE INDEX IF NOT EXISTS idx_specifications_org_updated ON specifications (organization_id, updated_at)',
            'CREATE INDEX IF NOT EXISTS idx_spec_requirements_spec_pos ON spec_requirements (spec_id, position)',
            'CREATE INDEX IF NOT EXISTS idx_spec_requirements_org_spec ON spec_requirements (organization_id, spec_id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_changes_org_status ON spec_changes (organization_id, status, updated_at)',
            'CREATE INDEX IF NOT EXISTS idx_spec_changes_org_project ON spec_changes (organization_id, project_id, updated_at)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_targets_change ON spec_change_targets (change_id, sort_order)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_targets_spec ON spec_change_targets (spec_id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_targets_org ON spec_change_targets (organization_id, change_id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_deltas_change ON spec_change_deltas (change_id, target_id, sort_order)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_deltas_org ON spec_change_deltas (organization_id, change_id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_tasks_change ON spec_change_tasks (change_id, sort_order, id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_tasks_org ON spec_change_tasks (organization_id, change_id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_events_change ON spec_change_events (change_id, id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_events_spec ON spec_change_events (spec_id, id)',
            'CREATE INDEX IF NOT EXISTS idx_spec_change_events_org ON spec_change_events (organization_id, id)',
        ] as $sql) {
            $pdo->exec($sql);
        }
    }

    private function seedPermissions(PDO $pdo): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $permissions = [
            'spec.view' => 'Спецификации: просмотр',
            'spec.manage' => 'Спецификации: управление и архивирование',
        ];
        $find = $pdo->prepare('SELECT id FROM permissions WHERE code = :code');
        $insert = $pdo->prepare('INSERT INTO permissions (public_id, code, title, created_at) VALUES (:public_id, :code, :title, :created_at)');
        $ids = [];
        foreach ($permissions as $code => $title) {
            $find->execute(['code' => $code]);
            $id = $find->fetchColumn();
            if ($id === false) {
                $insert->execute([
                    'public_id' => 'prm_' . str_replace('.', '_', $code),
                    'code' => $code,
                    'title' => $title,
                    'created_at' => $now,
                ]);
                $id = $pdo->lastInsertId();
            }
            $ids[$code] = (int)$id;
        }

        $adminStmt = $pdo->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1");
        $adminRoleId = $adminStmt ? (int)($adminStmt->fetchColumn() ?: 0) : 0;
        if ($adminRoleId <= 0) {
            return;
        }
        $check = $pdo->prepare('SELECT id FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id');
        $link = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id, created_at) VALUES (:role_id, :permission_id, :created_at)');
        foreach ($ids as $permId) {
            if ($permId <= 0) {
                continue;
            }
            $check->execute(['role_id' => $adminRoleId, 'permission_id' => $permId]);
            if ($check->fetchColumn() !== false) {
                continue;
            }
            $link->execute(['role_id' => $adminRoleId, 'permission_id' => $permId, 'created_at' => $now]);
        }
    }
}
