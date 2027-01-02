<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Isolated onboarding drill validator for new swarm workers (N15).
 * Runs purely in memory with zero side effects on real tasks or notifications.
 */
final class SwarmOnboardingDrillService
{
    public const FIXTURE_VERSION = '1.0';
    private const REQUIRED_STEPS = ['claim', 'snapshot', 'blackboard', 'decision', 'handoff'];

    /**
     * @param array<string,mixed> $session
     * @param list<string> $completedSteps
     * @return array<string,mixed>
     */
    public function evaluate(array $session, array $completedSteps): array
    {
        $orgId = (int)($session['organization_id'] ?? 0);
        $userId = (int)($session['user_id'] ?? 0);
        $sessionId = trim((string)($session['session_id'] ?? ''));
        $fixtureVersion = trim((string)($session['fixture_version'] ?? self::FIXTURE_VERSION));

        if ($orgId < 1 || $userId < 1 || $sessionId === '') {
            return ['ok' => false, 'error' => 'INVALID_DRILL_SESSION'];
        }
        if ($fixtureVersion !== self::FIXTURE_VERSION) {
            return [
                'ok' => false,
                'error' => 'DRILL_FIXTURE_VERSION_MISMATCH',
                'expected' => self::FIXTURE_VERSION,
                'received' => $fixtureVersion,
            ];
        }

        $unique = array_values(array_unique(array_filter(
            array_map(static fn($s): string => is_string($s) ? strtolower(trim($s)) : '', $completedSteps),
            static fn(string $s): bool => $s !== ''
        )));
        $missing = array_values(array_diff(self::REQUIRED_STEPS, $unique));
        $duplicateCount = max(0, count($completedSteps) - count($unique));

        return [
            'ok' => true,
            'isolated' => true,
            'real_tasks_touched' => 0,
            'notifications_sent' => 0,
            'session_id' => $sessionId,
            'fixture_version' => self::FIXTURE_VERSION,
            'completed_steps' => array_values(array_intersect(self::REQUIRED_STEPS, $unique)),
            'missing_steps' => $missing,
            'duplicate_steps_ignored' => $duplicateCount,
            'passed' => $missing === [],
        ];
    }
}
