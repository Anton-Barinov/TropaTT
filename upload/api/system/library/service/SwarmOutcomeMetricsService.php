<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic outcome economics aggregator for swarm ROI (N09).
 * Uses integer micro-USD arithmetic and handles zero denominators safely.
 */
final class SwarmOutcomeMetricsService
{
    /**
     * @param list<array<string,mixed>> $outcomes
     * @return array<string,mixed>
     */
    public function compute(array $outcomes): array
    {
        $totalMicro = 0;
        $unknownCostCount = 0;
        $firstDecisionTotal = 0;
        $firstPassAccepted = 0;
        $acceptedUnique = [];
        $counts = [
            'accepted' => 0,
            'rework' => 0,
            'rejected' => 0,
            'cancelled' => 0,
        ];

        foreach ($outcomes as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $resultId = trim((string)($row['result_id'] ?? ('r_' . $idx)));
            $status = strtolower(trim((string)($row['outcome'] ?? '')));
            if (!array_key_exists($status, $counts)) {
                continue;
            }
            $counts[$status]++;

            if (!array_key_exists('cost_usd', $row) || $row['cost_usd'] === null) {
                $unknownCostCount++;
            } else {
                $totalMicro += (int)round(max(0.0, (float)$row['cost_usd']) * 1_000_000);
            }

            $isFirstDecision = (bool)($row['is_first_decision'] ?? false);
            if ($isFirstDecision) {
                $firstDecisionTotal++;
                if ($status === 'accepted') {
                    $firstPassAccepted++;
                }
            }
            if ($status === 'accepted') {
                $acceptedUnique[$resultId] = true;
            }
        }

        $acceptedCount = count($acceptedUnique);
        $firstPassRate = $firstDecisionTotal > 0 ? round($firstPassAccepted / $firstDecisionTotal, 4) : null;
        $costPerAccepted = $acceptedCount > 0 ? round(($totalMicro / 1_000_000) / $acceptedCount, 6) : null;

        return [
            'ok' => true,
            'sample_size' => array_sum($counts),
            'counts' => $counts,
            'accepted_unique_count' => $acceptedCount,
            'first_pass_acceptance_rate' => $firstPassRate,
            'total_cost_usd' => round($totalMicro / 1_000_000, 6),
            'cost_per_accepted_result_usd' => $costPerAccepted,
            'unknown_cost_count' => $unknownCostCount,
            'incomplete_cost' => $unknownCostCount > 0,
        ];
    }
}
