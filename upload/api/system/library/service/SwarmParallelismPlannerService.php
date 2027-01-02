<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic slot-constrained DAG parallelism planner (N13).
 * Uses integer micro-USD arithmetic and zero DB writes.
 */
final class SwarmParallelismPlannerService
{
    public const MAX_BRANCHES = 32;
    public const MAX_SLOTS = 32;

    /**
     * @param list<array<string,mixed>> $branches
     * @return array<string,mixed>
     */
    public function estimate(array $branches, int $maxSlots = 1, ?float $budgetUsd = null): array
    {
        $maxSlots = max(1, min(self::MAX_SLOTS, $maxSlots));
        if ($branches === []) {
            return [
                'ok' => true,
                'branch_count' => 0,
                'max_slots' => $maxSlots,
                'makespan_sec' => 0.0,
                'critical_path_sec' => 0.0,
                'sequential_sec' => 0.0,
                'estimated_cost_usd' => 0.0,
                'estimated_calls' => 0,
                'budget_ok' => true,
                'recommended_parallelism' => 1,
                'reasons' => [],
            ];
        }
        if (count($branches) > self::MAX_BRANCHES) {
            return ['ok' => false, 'error' => 'TOO_MANY_BRANCHES', 'max_branches' => self::MAX_BRANCHES];
        }

        /** @var array<string,array{id:string,duration:float,cost_micro:int,calls:int,deps:list<string>}> $nodes */
        $nodes = [];
        $totalMicro = 0;
        $totalCalls = 0;
        $seqSec = 0.0;

        foreach ($branches as $row) {
            if (!is_array($row)) {
                return ['ok' => false, 'error' => 'INVALID_BRANCH'];
            }
            $id = trim((string)($row['id'] ?? ''));
            if ($id === '' || isset($nodes[$id])) {
                return ['ok' => false, 'error' => 'INVALID_OR_DUPLICATE_BRANCH_ID'];
            }
            $duration = max(0.0, (float)($row['duration_sec'] ?? 0.0));
            $costMicro = (int)round(max(0.0, (float)($row['cost_usd'] ?? 0.0)) * 1_000_000);
            $calls = max(0, (int)($row['calls'] ?? 1));
            $deps = is_array($row['depends_on'] ?? null)
                ? array_values(array_unique(array_filter(array_map('strval', $row['depends_on']), static fn(string $d): bool => $d !== '')))
                : [];
            $nodes[$id] = [
                'id' => $id,
                'duration' => $duration,
                'cost_micro' => $costMicro,
                'calls' => $calls,
                'deps' => $deps,
            ];
            $totalMicro += $costMicro;
            $totalCalls += $calls;
            $seqSec += $duration;
        }

        // Validate dependencies exist.
        foreach ($nodes as $id => $node) {
            foreach ($node['deps'] as $dep) {
                if ($dep === $id || !isset($nodes[$dep])) {
                    return ['ok' => false, 'error' => 'INVALID_DEPENDENCY', 'branch_id' => $id, 'dependency' => $dep];
                }
            }
        }

        // Topological sort & cycle check (Kahn's algorithm).
        $inDegree = [];
        $dependents = [];
        foreach ($nodes as $id => $node) {
            $inDegree[$id] = count($node['deps']);
            $dependents[$id] = $dependents[$id] ?? [];
            foreach ($node['deps'] as $dep) {
                $dependents[$dep][] = $id;
            }
        }
        $queue = [];
        foreach ($inDegree as $id => $deg) {
            if ($deg === 0) {
                $queue[] = $id;
            }
        }
        $topo = [];
        while ($queue !== []) {
            $curr = array_shift($queue);
            $topo[] = $curr;
            foreach ($dependents[$curr] ?? [] as $next) {
                $inDegree[$next]--;
                if ($inDegree[$next] === 0) {
                    $queue[] = $next;
                }
            }
        }
        if (count($topo) !== count($nodes)) {
            return ['ok' => false, 'error' => 'PLAN_CYCLE_DETECTED'];
        }

        // Critical path (earliest finish) + bottom-level priority for scheduling.
        $earliestFinish = [];
        $criticalPath = 0.0;
        foreach ($topo as $id) {
            $maxDepEnd = 0.0;
            foreach ($nodes[$id]['deps'] as $dep) {
                if ($earliestFinish[$dep] > $maxDepEnd) {
                    $maxDepEnd = $earliestFinish[$dep];
                }
            }
            $earliestFinish[$id] = $maxDepEnd + $nodes[$id]['duration'];
            if ($earliestFinish[$id] > $criticalPath) {
                $criticalPath = $earliestFinish[$id];
            }
        }
        $tailLength = [];
        foreach (array_reverse($topo) as $id) {
            $maxChild = 0.0;
            foreach ($dependents[$id] ?? [] as $next) {
                if ($tailLength[$next] > $maxChild) {
                    $maxChild = $tailLength[$next];
                }
            }
            $tailLength[$id] = $nodes[$id]['duration'] + $maxChild;
        }

        // Simulate slot-constrained execution.
        $slotFreeAt = array_fill(0, $maxSlots, 0.0);
        $finishAt = [];
        $remaining = array_fill_keys(array_keys($nodes), true);
        $peakActive = 0;

        while ($remaining !== []) {
            $ready = [];
            foreach (array_keys($remaining) as $id) {
                $allDone = true;
                $readyTime = 0.0;
                foreach ($nodes[$id]['deps'] as $dep) {
                    if (!isset($finishAt[$dep])) {
                        $allDone = false;
                        break;
                    }
                    if ($finishAt[$dep] > $readyTime) {
                        $readyTime = $finishAt[$dep];
                    }
                }
                if ($allDone) {
                    $ready[] = ['id' => $id, 'ready_at' => $readyTime, 'tail' => $tailLength[$id]];
                }
            }
            usort($ready, static function (array $a, array $b): int {
                return ($a['ready_at'] <=> $b['ready_at']) ?: ($b['tail'] <=> $a['tail']) ?: strcmp((string)$a['id'], (string)$b['id']);
            });

            $pick = $ready[0];
            sort($slotFreeAt);
            $start = max($pick['ready_at'], $slotFreeAt[0]);
            $end = $start + $nodes[$pick['id']]['duration'];
            $slotFreeAt[0] = $end;
            $finishAt[$pick['id']] = $end;
            unset($remaining[$pick['id']]);

            $activeNow = 0;
            foreach ($finishAt as $doneId => $doneEnd) {
                if ($doneEnd > $start && ($doneEnd - $nodes[$doneId]['duration']) <= $start) {
                    $activeNow++;
                }
            }
            if ($activeNow > $peakActive) {
                $peakActive = $activeNow;
            }
        }

        $makespan = max($finishAt);
        $budgetOk = true;
        $reasons = [];
        if ($budgetUsd !== null) {
            $budgetMicro = (int)round(max(0.0, $budgetUsd) * 1_000_000);
            if ($totalMicro > $budgetMicro) {
                $budgetOk = false;
                $reasons[] = 'BUDGET_EXCEEDED';
            }
        }
        $recommended = max(1, min($maxSlots, $peakActive));
        if (!$budgetOk) {
            $recommended = 1;
        }

        return [
            'ok' => $budgetOk,
            'branch_count' => count($nodes),
            'max_slots' => $maxSlots,
            'makespan_sec' => round($makespan, 4),
            'critical_path_sec' => round($criticalPath, 4),
            'sequential_sec' => round($seqSec, 4),
            'estimated_cost_usd' => round($totalMicro / 1_000_000, 6),
            'estimated_calls' => $totalCalls,
            'budget_ok' => $budgetOk,
            'recommended_parallelism' => $recommended,
            'reasons' => $reasons,
        ];
    }
}
