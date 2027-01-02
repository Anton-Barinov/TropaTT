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

    /**
     * Persist isolated drill progress in existing `agent_memory` table (visibility='private', zero new tables).
     *
     * @param array<string,mixed> $progress
     * @return array<string,mixed>
     */
    public function saveProgress(\PDO $pdo, int $organizationId, int $userId, string $sessionId, array $progress, int $ttlSeconds = 86400): array
    {
        if ($organizationId < 1 || $userId < 1 || !preg_match('/\A[A-Za-z0-9._:-]{1,64}\z/D', $sessionId)) {
            return ['ok' => false, 'error' => 'INVALID_DRILL_SESSION'];
        }
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(60, min(604800, $ttlSeconds)));
        $json = json_encode($progress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return ['ok' => false, 'error' => 'DRILL_SERIALIZE_FAILED'];
        }
        $find = $pdo->prepare(
            "SELECT id, public_id FROM agent_memory
             WHERE organization_id = :org AND owner_user_id = :uid AND visibility = 'private'
               AND scope = 'onboarding_drill' AND key_name = :key
             LIMIT 1"
        );
        $find->execute(['org' => $organizationId, 'uid' => $userId, 'key' => $sessionId]);
        $existing = $find->fetch(\PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            $pdo->prepare(
                'UPDATE agent_memory SET value_text = :val, value_type = \'json\', expires_at = :exp, updated_at = :now WHERE id = :id'
            )->execute(['val' => $json, 'exp' => $expiresAt, 'now' => $now, 'id' => (int)$existing['id']]);
            return ['ok' => true, 'public_id' => (string)$existing['public_id'], 'expires_at' => $expiresAt];
        }
        $pid = 'mem_' . bin2hex(random_bytes(10));
        $pdo->prepare(
            "INSERT INTO agent_memory
                (public_id, organization_id, owner_user_id, scope, visibility, swarm_run_id, project_public_id, key_name, value_text, value_type, expires_at, created_at, updated_at)
             VALUES (:pid, :org, :uid, 'onboarding_drill', 'private', NULL, NULL, :key, :val, 'json', :exp, :created, :updated)"
        )->execute([
            'pid' => $pid, 'org' => $organizationId, 'uid' => $userId, 'key' => $sessionId,
            'val' => $json, 'exp' => $expiresAt, 'created' => $now, 'updated' => $now,
        ]);
        return ['ok' => true, 'public_id' => $pid, 'expires_at' => $expiresAt];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function loadProgress(\PDO $pdo, int $organizationId, int $userId, string $sessionId): ?array
    {
        if ($organizationId < 1 || $userId < 1 || $sessionId === '') {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $pdo->prepare(
            "SELECT value_text FROM agent_memory
             WHERE organization_id = :org AND owner_user_id = :uid AND visibility = 'private'
               AND scope = 'onboarding_drill' AND key_name = :key
               AND (expires_at IS NULL OR expires_at > :now)
             LIMIT 1"
        );
        $stmt->execute(['org' => $organizationId, 'uid' => $userId, 'key' => $sessionId, 'now' => $now]);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
