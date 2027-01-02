<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Tracks remaining wall-clock budget from `X-Request-Deadline-Ms` capped by
 * PHP's `max_execution_time - 2s` so long batches stop before holding locks
 * past the caller's timeout.
 */
final class RequestDeadlineGuard
{
    private readonly float $deadlineTs;

    public function __construct(?int $headerDeadlineMs = null, float $defaultBudgetSeconds = 8.0)
    {
        $maxExec = (int)ini_get('max_execution_time');
        $phpCap = $maxExec > 4 ? (float)($maxExec - 2) : 25.0;
        $requested = ($headerDeadlineMs !== null && $headerDeadlineMs > 0)
            ? max(0.5, min($phpCap, $headerDeadlineMs / 1000.0))
            : min($phpCap, max(0.5, $defaultBudgetSeconds));
        $this->deadlineTs = microtime(true) + $requested;
    }

    public function remainingMs(): int
    {
        return max(0, (int)round(($this->deadlineTs - microtime(true)) * 1000));
    }

    public function hasBudget(int $minMs = 250): bool
    {
        return $this->remainingMs() >= $minMs;
    }
}
