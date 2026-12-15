<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Stores module event occurrence time with microsecond precision so policy
 * transitions and role revocations within the same second are ordered
 * deterministically.
 */
final class ModuleEventJournalMicrosecondsMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261215_000003_module_event_journal_microseconds';
    }

    public function description(): string
    {
        return 'Store module event occurrence time with microsecond precision';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver !== 'mysql') {
            return;
        }
        try {
            $column = $pdo->query("SHOW COLUMNS FROM `module_event_journal` LIKE 'occurred_at'")->fetch(PDO::FETCH_ASSOC);
            $type = strtolower((string)($column['Type'] ?? ''));
            if ($type !== '' && !str_contains($type, '(6)')) {
                $pdo->exec('ALTER TABLE `module_event_journal` MODIFY COLUMN `occurred_at` DATETIME(6) NOT NULL');
            }
        } catch (\Throwable) {
        }
    }
}
