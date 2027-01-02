<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Per-key auto-throttle / soft quarantine helper to prevent a looping agent
 * from starving healthy swarm workers of shared workspace concurrency slots.
 */
final class AgentCooldownService
{
    public const DEFAULT_FAILURE_THRESHOLD = 10;
    public const DEFAULT_COOLDOWN_SECONDS = 60;

    /**
     * @param array<string,mixed> $state
     * @return array{in_cooldown:bool,retry_after_ms:int,state:array<string,mixed>}
     */
    public function recordOutcome(
        array $state,
        int $httpStatus,
        int $nowTs,
        int $threshold = self::DEFAULT_FAILURE_THRESHOLD,
        int $cooldownSeconds = self::DEFAULT_COOLDOWN_SECONDS
    ): array {
        $cooldownUntil = (int)($state['cooldown_until'] ?? 0);
        if ($cooldownUntil > $nowTs) {
            return [
                'in_cooldown' => true,
                'retry_after_ms' => ($cooldownUntil - $nowTs) * 1000,
                'state' => $state,
            ];
        }

        if ($httpStatus >= 200 && $httpStatus < 400) {
            return [
                'in_cooldown' => false,
                'retry_after_ms' => 0,
                'state' => ['consecutive_errors' => 0, 'cooldown_until' => 0],
            ];
        }

        $countable = in_array($httpStatus, [403, 409, 500, 502, 503], true);
        if (!$countable) {
            return ['in_cooldown' => false, 'retry_after_ms' => 0, 'state' => $state];
        }

        $next = (int)($state['consecutive_errors'] ?? 0) + 1;
        if ($next >= max(1, $threshold)) {
            $until = $nowTs + max(10, $cooldownSeconds);
            return [
                'in_cooldown' => true,
                'retry_after_ms' => ($until - $nowTs) * 1000,
                'state' => ['consecutive_errors' => $next, 'cooldown_until' => $until],
            ];
        }

        return [
            'in_cooldown' => false,
            'retry_after_ms' => 0,
            'state' => ['consecutive_errors' => $next, 'cooldown_until' => 0],
        ];
    }
}
