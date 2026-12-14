<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;

/**
 * Cron commands redirect their stdout to storage/logs and storage_api/logs.
 * A missing directory makes the shell fail before PHP starts, so the whole
 * periodic workload silently stops. Create both directories on install and on
 * update (the installer creates them for fresh installs; this migration heals
 * existing installations).
 */
final class CronLogDirectoriesMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261214_000001_cron_log_directories';
    }

    public function description(): string
    {
        return 'Ensure storage/logs and storage_api/logs exist for scheduled CLI jobs';
    }

    public function up(PDO $pdo, string $driver): void
    {
        $appRoot = dirname(__DIR__, 5);
        foreach ([
            $appRoot . '/storage/logs',
            $appRoot . '/storage_api/logs',
        ] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }
}
