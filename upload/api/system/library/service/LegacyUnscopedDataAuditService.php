<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Diagnostics for legacy records with `organization_id IS NULL`.
 * Newer multi-tenant swarm services fail closed on unscoped rows; this audit
 * lets administrators spot and reconcile them explicitly.
 */
final class LegacyUnscopedDataAuditService
{
    private const TABLES = ['tasks', 'projects', 'comments', 'agent_memory'];

    public function __construct(private readonly PDO $pdo) {}

    /** @return array{total_unscoped:int,by_table:array<string,int>} */
    public function countUnscoped(): array
    {
        $byTable = [];
        $total = 0;
        foreach (self::TABLES as $table) {
            try {
                $stmt = $this->pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE organization_id IS NULL OR organization_id = 0");
                $cnt = (int)($stmt?->fetchColumn() ?? 0);
                $byTable[$table] = $cnt;
                $total += $cnt;
            } catch (Throwable) {
                $byTable[$table] = 0;
            }
        }
        return ['total_unscoped' => $total, 'by_table' => $byTable];
    }
}
