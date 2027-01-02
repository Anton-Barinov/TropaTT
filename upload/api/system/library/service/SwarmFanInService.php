<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic fan-in aggregator for multi-branch swarm work (N04).
 * Evaluates `all`, `any`, and `quorum` rules alongside mandatory roles.
 * Pure in-memory, zero DB writes.
 */
final class SwarmFanInService
{
    public const MAX_BRANCHES = 64;

    /**
     * @param array<string,mixed> $rule
     * @param list<array<string,mixed>> $expectedBranches
     * @param list<array<string,mixed>> $submissions
     * @return array<string,mixed>
     */
    public function evaluate(array $rule, array $expectedBranches, array $submissions): array
    {
        if (count($expectedBranches) > self::MAX_BRANCHES) {
            return ['ok' => false, 'error' => 'TOO_MANY_BRANCHES', 'max_branches' => self::MAX_BRANCHES];
        }
        $mode = strtolower(trim((string)($rule['mode'] ?? 'all')));
        if (!in_array($mode, ['all', 'any', 'quorum'], true)) {
            return ['ok' => false, 'error' => 'INVALID_FAN_IN_MODE'];
        }
        $requiredRevision = isset($rule['revision']) && (is_int($rule['revision']) || is_string($rule['revision']))
            ? (string)$rule['revision']
            : null;
        $mandatoryRoles = array_values(array_unique(array_filter(array_map(
            static fn($r): string => is_string($r) ? strtolower(trim($r)) : '',
            is_array($rule['mandatory_roles'] ?? null) ? $rule['mandatory_roles'] : []
        ), static fn(string $r): bool => $r !== '')));

        /** @var array<string,string> $expectedMap branch_id => role */
        $expectedMap = [];
        $availableRoles = [];
        foreach ($expectedBranches as $b) {
            if (!is_array($b)) {
                continue;
            }
            $bid = trim((string)($b['id'] ?? ''));
            if ($bid === '') {
                continue;
            }
            $role = strtolower(trim((string)($b['role'] ?? 'worker')));
            $expectedMap[$bid] = $role !== '' ? $role : 'worker';
            $availableRoles[$expectedMap[$bid]] = true;
        }
        $totalExpected = count($expectedMap);
        if ($totalExpected === 0) {
            return ['ok' => false, 'error' => 'EMPTY_EXPECTED_BRANCHES'];
        }

        $quorum = match ($mode) {
            'all' => $totalExpected,
            'any' => 1,
            'quorum' => max(1, (int)($rule['quorum'] ?? 1)),
        };
        if ($quorum > $totalExpected) {
            return [
                'ok' => false,
                'ready' => false,
                'error' => 'UNREACHABLE_QUORUM',
                'quorum' => $quorum,
                'expected_count' => $totalExpected,
            ];
        }

        $unreachableRoles = array_values(array_filter(
            $mandatoryRoles,
            static fn(string $role): bool => !isset($availableRoles[$role])
        ));

        $accepted = [];
        $lateOrStale = [];
        foreach ($submissions as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $bid = trim((string)($sub['branch_id'] ?? ''));
            if ($bid === '' || !isset($expectedMap[$bid])) {
                continue;
            }
            $status = strtolower(trim((string)($sub['status'] ?? 'accepted')));
            if ($status !== 'accepted' && $status !== 'verified') {
                continue;
            }
            $subRev = isset($sub['revision']) && (is_int($sub['revision']) || is_string($sub['revision']))
                ? (string)$sub['revision']
                : null;
            if ($requiredRevision !== null && $subRev !== $requiredRevision) {
                $lateOrStale[] = ['branch_id' => $bid, 'reason' => 'REVISION_MISMATCH', 'revision' => $subRev];
                continue;
            }
            if (isset($accepted[$bid])) {
                continue;
            }
            $accepted[$bid] = [
                'branch_id' => $bid,
                'role' => $expectedMap[$bid],
                'revision' => $subRev,
                'status' => $status,
            ];
        }

        $coveredRoles = [];
        foreach ($accepted as $row) {
            $coveredRoles[$row['role']] = true;
        }
        $missingMandatoryRoles = array_values(array_filter(
            $mandatoryRoles,
            static fn(string $role): bool => !isset($coveredRoles[$role])
        ));
        $acceptedCount = count($accepted);
        $quorumMet = $acceptedCount >= $quorum;
        $ready = $quorumMet && $missingMandatoryRoles === [] && $unreachableRoles === [];

        $reasons = [];
        if (!$quorumMet) {
            $reasons[] = 'QUORUM_NOT_MET';
        }
        if ($missingMandatoryRoles !== []) {
            $reasons[] = 'MISSING_MANDATORY_ROLES';
        }
        if ($unreachableRoles !== []) {
            $reasons[] = 'UNREACHABLE_MANDATORY_ROLES';
        }

        return [
            'ok' => true,
            'ready' => $ready,
            'mode' => $mode,
            'quorum' => $quorum,
            'expected_count' => $totalExpected,
            'accepted_count' => $acceptedCount,
            'accepted_branches' => array_values(array_keys($accepted)),
            'missing_mandatory_roles' => $missingMandatoryRoles,
            'unreachable_mandatory_roles' => $unreachableRoles,
            'rejected_submissions' => $lateOrStale,
            'reasons' => $reasons,
        ];
    }
}
