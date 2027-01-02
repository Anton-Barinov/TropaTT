<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use PDO;
use RuntimeException;

/**
 * Adds agent_budget_reservations table for two-phase FinOps budget reservations (A16).
 */
final class SwarmBudgetLedgerMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20270102_000012_swarm_budget_ledger';
    }

    public function description(): string
    {
        return 'Add agent_budget_reservations table for atomic reserve/settle/release swarm FinOps accounting';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `agent_budget_reservations` (
                  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  `organization_id` bigint(20) unsigned NOT NULL,
                  `swarm_run_id` char(32) NOT NULL,
                  `operation_id` varchar(96) NOT NULL,
                  `amount_usd` decimal(12,6) NOT NULL DEFAULT 0.000000,
                  `settled_usd` decimal(12,6) DEFAULT NULL,
                  `state` varchar(16) NOT NULL DEFAULT 'reserved',
                  `created_at` datetime NOT NULL,
                  `updated_at` datetime NOT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_abr_org_run_op` (`organization_id`,`swarm_run_id`,`operation_id`),
                  KEY `idx_abr_org_run_state` (`organization_id`,`swarm_run_id`,`state`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            return;
        }
        if ($driver === 'sqlite') {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS agent_budget_reservations (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  organization_id INTEGER NOT NULL,
                  swarm_run_id TEXT NOT NULL,
                  operation_id TEXT NOT NULL,
                  amount_usd REAL NOT NULL DEFAULT 0,
                  settled_usd REAL NULL,
                  state TEXT NOT NULL DEFAULT 'reserved',
                  created_at TEXT NOT NULL,
                  updated_at TEXT NOT NULL,
                  UNIQUE(organization_id, swarm_run_id, operation_id)
                )"
            );
            return;
        }
        throw new RuntimeException('Swarm budget ledger migration supports MySQL and SQLite');
    }
}
