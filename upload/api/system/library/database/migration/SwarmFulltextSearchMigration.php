<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Native MySQL InnoDB FULLTEXT indexes for fast pre-filtering before PHP re-ranking
 * without requiring external vector databases or large JSON indexes in PHP memory.
 */
final class SwarmFulltextSearchMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000004_swarm_fulltext_search';
    }

    public function description(): string
    {
        return 'Add InnoDB FULLTEXT indexes on tasks, knowledge_pages, agent_experience, and project_lessons';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver !== 'mysql') {
            return;
        }

        $targets = [
            ['tasks', 'ft_tasks_search', ['title', 'description']],
            ['knowledge_pages', 'ft_knowledge_pages_search', ['title', 'content_md']],
            ['agent_experience', 'ft_agent_experience_search', ['title', 'summary']],
            ['project_lessons', 'ft_project_lessons_search', ['title', 'body']],
        ];

        foreach ($targets as [$table, $indexName, $columns]) {
            if (!$this->isInnoDbTable($pdo, $table) || $this->indexExists($pdo, $table, $indexName)) {
                continue;
            }
            $existingCols = [];
            foreach ($columns as $col) {
                if ($this->columnExists($pdo, $table, $col)) {
                    $existingCols[] = '`' . $col . '`';
                }
            }
            if ($existingCols === []) {
                continue;
            }
            try {
                $pdo->exec('ALTER TABLE `' . $table . '` ADD FULLTEXT INDEX `' . $indexName . '` (' . implode(', ', $existingCols) . ')');
            } catch (\Throwable) {
                // Skip gracefully on restricted hosts or incompatible column types.
            }
        }
    }

    private function isInnoDbTable(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1');
        $stmt->execute(['t' => $table]);
        $engine = $stmt->fetchColumn();
        return is_string($engine) && strcasecmp($engine, 'InnoDB') === 0;
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
        $stmt->execute(['t' => $table, 'i' => $index]);
        return (int)$stmt->fetchColumn() > 0;
    }
}
