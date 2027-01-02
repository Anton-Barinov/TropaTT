<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic autonomy boundary evaluator (N01).
 * Evaluates actions into `allow`, `require_approval`, or `forbid`.
 * Hard prohibitions cannot be overridden by an approval button.
 */
final class SwarmAutonomyPolicyService
{
    /**
     * @param array<string,mixed> $policy
     * @param array<string,mixed> $action
     * @return array<string,mixed>
     */
    public function evaluate(array $policy, array $action): array
    {
        $actionName = strtolower(trim((string)($action['name'] ?? '')));
        if ($actionName === '') {
            return ['ok' => false, 'error' => 'INVALID_ACTION_NAME'];
        }
        $normalizeList = static fn(mixed $raw): array => array_values(array_unique(array_filter(
            array_map(static fn($v): string => is_string($v) ? strtolower(trim($v)) : '', is_array($raw) ? $raw : []),
            static fn(string $v): bool => $v !== ''
        )));

        $forbidden = $normalizeList($policy['forbidden_actions'] ?? []);
        $approvalRequired = $normalizeList($policy['approval_required_actions'] ?? []);
        $allowed = $normalizeList($policy['allowed_actions'] ?? []);
        $hasApproval = (bool)($action['has_approval'] ?? false);
        $approvalInvalidated = false;

        $approvedDigest = isset($action['approved_terms_hash']) && is_string($action['approved_terms_hash']) ? trim($action['approved_terms_hash']) : '';
        $currentDigest = isset($action['current_terms_hash']) && is_string($action['current_terms_hash']) ? trim($action['current_terms_hash']) : '';
        if ($hasApproval && $approvedDigest !== '' && $currentDigest !== '' && !hash_equals($approvedDigest, $currentDigest)) {
            $hasApproval = false;
            $approvalInvalidated = true;
        }

        if (in_array($actionName, $forbidden, true)) {
            return [
                'ok' => true,
                'action' => $actionName,
                'decision' => 'forbid',
                'permitted' => false,
                'approval_override_allowed' => false,
                'approval_invalidated' => $approvalInvalidated,
                'reason' => 'HARD_PROHIBITION',
            ];
        }

        if (in_array($actionName, $approvalRequired, true)) {
            return [
                'ok' => true,
                'action' => $actionName,
                'decision' => $hasApproval ? 'allow' : 'require_approval',
                'permitted' => $hasApproval,
                'approval_override_allowed' => true,
                'approval_invalidated' => $approvalInvalidated,
                'reason' => $approvalInvalidated
                    ? 'APPROVAL_INVALIDATED_TERMS_CHANGED'
                    : ($hasApproval ? 'APPROVED' : 'APPROVAL_REQUIRED'),
            ];
        }

        if ($allowed !== [] && !in_array($actionName, $allowed, true)) {
            return [
                'ok' => true,
                'action' => $actionName,
                'decision' => 'require_approval',
                'permitted' => $hasApproval,
                'approval_override_allowed' => true,
                'approval_invalidated' => $approvalInvalidated,
                'reason' => $approvalInvalidated ? 'APPROVAL_INVALIDATED_TERMS_CHANGED' : 'NOT_IN_ALLOWLIST',
            ];
        }

        return [
            'ok' => true,
            'action' => $actionName,
            'decision' => 'allow',
            'permitted' => true,
            'approval_override_allowed' => true,
            'approval_invalidated' => $approvalInvalidated,
            'reason' => 'ALLOWED_BY_POLICY',
        ];
    }
}
