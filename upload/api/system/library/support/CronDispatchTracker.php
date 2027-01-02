<?php
declare(strict_types=1);

namespace Api\System\Library\Support;

/**
 * Shared monotonic budget and per-job progress tracker for both HTTP
 * (web/cron.php) and CLI (api/scripts/scheduler.php) entrypoints (A18).
 * Rotates the starting index across runs using a small lock-dir state file
 * so tail jobs are never starved on rare shared-hosting cron ticks.
 */
final class CronDispatchTracker
{
    private float $startedAt;
    private float $deadline;
    /** @var array<string,array{status:string,elapsed_ms:int,error?:string}> */
    private array $timings = [];
    /** @var list<string> */
    private array $skippedBudget = [];
    private int $rotationOffset = 0;

    public function __construct(
        private readonly float $budgetSeconds,
        private readonly string $stateFile = ''
    ) {
        $this->startedAt = microtime(true);
        $this->deadline = $this->startedAt + max(2.0, $budgetSeconds);
        $this->rotationOffset = $this->loadRotationOffset();
    }

    public function hasBudget(float $minRemaining = 1.5): bool
    {
        return ($this->deadline - microtime(true)) >= $minRemaining;
    }

    public function remainingSeconds(): float
    {
        return max(0.0, $this->deadline - microtime(true));
    }

    public function rotationOffset(): int
    {
        return $this->rotationOffset;
    }

    /**
     * @param list<string> $jobNames
     * @return list<string>
     */
    public function rotate(array $jobNames): array
    {
        $count = count($jobNames);
        if ($count <= 1) {
            return $jobNames;
        }
        $offset = $this->rotationOffset % $count;
        return array_merge(array_slice($jobNames, $offset), array_slice($jobNames, 0, $offset));
    }

    /**
     * @param callable():void $fn
     */
    public function runJob(string $name, callable $fn, float $minRemaining = 1.5): bool
    {
        if (!$this->hasBudget($minRemaining)) {
            $this->skippedBudget[] = $name;
            $this->timings[$name] = ['status' => 'skipped_budget', 'elapsed_ms' => 0];
            return false;
        }
        $t0 = microtime(true);
        try {
            $fn();
            $this->timings[$name] = [
                'status' => 'ok',
                'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
            ];
            return true;
        } catch (\Throwable $e) {
            $this->timings[$name] = [
                'status' => 'error',
                'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
                'error' => $e::class,
            ];
            throw $e;
        }
    }

    public function record(string $name, string $status, int $elapsedMs): void
    {
        $this->timings[$name] = ['status' => $status, 'elapsed_ms' => max(0, $elapsedMs)];
        if ($status === 'skipped_budget' && !in_array($name, $this->skippedBudget, true)) {
            $this->skippedBudget[] = $name;
        }
    }

    public function advanceRotation(int $jobCount): void
    {
        if ($this->stateFile === '' || $jobCount <= 1 || is_link($this->stateFile)) {
            return;
        }
        $next = ($this->rotationOffset + 1) % $jobCount;
        @file_put_contents($this->stateFile, (string)json_encode(['offset' => $next, 'updated_at' => gmdate('c')]), LOCK_EX);
    }

    /** @return array<string,array{status:string,elapsed_ms:int,error?:string}> */
    public function timings(): array
    {
        return $this->timings;
    }

    /** @return list<string> */
    public function skippedBudget(): array
    {
        return $this->skippedBudget;
    }

    public function elapsedMs(): int
    {
        return (int)round((microtime(true) - $this->startedAt) * 1000);
    }

    public function budgetSeconds(): float
    {
        return $this->budgetSeconds;
    }

    private function loadRotationOffset(): int
    {
        if ($this->stateFile === '' || !is_file($this->stateFile) || is_link($this->stateFile)) {
            return 0;
        }
        $raw = @file_get_contents($this->stateFile);
        if (!is_string($raw) || $raw === '') {
            return 0;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? max(0, (int)($decoded['offset'] ?? 0)) : 0;
    }
}
