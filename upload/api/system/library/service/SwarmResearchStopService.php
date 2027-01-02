<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Research sufficiency / diminishing-returns stopping evaluator (N14).
 * Pure in-memory, zero DB writes.
 */
final class SwarmResearchStopService
{
    /**
     * @param list<array<string,mixed>> $rounds
     * @return array<string,mixed>
     */
    public function evaluate(array $rounds, int $maxStaleRounds = 2, float $minNoveltyRatio = 0.2): array
    {
        $maxStaleRounds = max(1, min(10, $maxStaleRounds));
        $minNoveltyRatio = max(0.0, min(1.0, $minNoveltyRatio));
        if ($rounds === []) {
            return [
                'ok' => true,
                'should_stop' => false,
                'reason' => null,
                'rounds_analyzed' => 0,
                'consecutive_low_novelty' => 0,
                'last_novelty_ratio' => null,
            ];
        }

        $seen = [];
        $consecutiveLow = 0;
        $lastNovelty = 1.0;
        foreach ($rounds as $round) {
            if (!is_array($round)) {
                continue;
            }
            $findings = is_array($round['findings'] ?? null) ? $round['findings'] : [];
            $normalized = [];
            foreach ($findings as $f) {
                if (is_string($f) && trim($f) !== '') {
                    $normalized[] = mb_strtolower(trim($f));
                }
            }
            $uniqueRound = array_values(array_unique($normalized));
            if ($uniqueRound === []) {
                $novelty = 0.0;
            } else {
                $newCount = 0;
                foreach ($uniqueRound as $item) {
                    if (!isset($seen[$item])) {
                        $newCount++;
                        $seen[$item] = true;
                    }
                }
                $novelty = $newCount / count($uniqueRound);
            }
            $lastNovelty = round($novelty, 4);
            if ($novelty < $minNoveltyRatio) {
                $consecutiveLow++;
            } else {
                $consecutiveLow = 0;
            }
        }

        $shouldStop = $consecutiveLow >= $maxStaleRounds;
        return [
            'ok' => true,
            'should_stop' => $shouldStop,
            'reason' => $shouldStop ? 'DIMINISHING_RETURNS' : null,
            'rounds_analyzed' => count($rounds),
            'unique_findings_total' => count($seen),
            'consecutive_low_novelty' => $consecutiveLow,
            'last_novelty_ratio' => $lastNovelty,
        ];
    }
}
