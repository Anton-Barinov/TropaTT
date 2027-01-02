<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Standardizes MCP error responses with an actionable `recovery` object
 * while stripping secrets, lease tokens, and sensitive financial fields.
 */
final class McpErrorFormatter
{
    private const HIDDEN_FIELDS = [
        'cost_rate', 'bill_rate', 'cost_amount', 'bill_amount', 'payout_rate',
        'token', 'token_hash', 'password', 'password_hash', 'secret', 'api_key',
    ];

    /**
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public static function format(string $code, string $message, array $context = []): array
    {
        $code = strtoupper(trim($code));
        $recovery = match ($code) {
            'ROW_VERSION_CONFLICT' => [
                'retryable' => true,
                'idempotent_safe' => true,
                'backoff' => 'none',
                'retry_after_ms' => 0,
                'current_row_version' => isset($context['current_row_version']) ? (int)$context['current_row_version'] : null,
                'changed_fields' => self::sanitizeDiff($context['changed_fields'] ?? []),
                'suggested_action' => isset($context['current_row_version'])
                    ? 'Merge changed_fields and retry with expected_row_version=' . (int)$context['current_row_version'] . '.'
                    : 'Reload the entity to obtain the current row_version and retry.',
            ],
            'TASK_LEASED' => [
                'retryable' => true,
                'idempotent_safe' => true,
                'backoff' => 'fixed',
                'retry_after_ms' => max(1000, ((int)($context['expires_in_seconds'] ?? 30)) * 1000),
                'holder_agent_id' => $context['holder_agent_id'] ?? null,
                'expires_in_seconds' => isset($context['expires_in_seconds']) ? (int)$context['expires_in_seconds'] : null,
                'suggested_action' => 'Wait for the lease to expire or call crm_agent_queue(action="claim_next").',
            ],
            'SWARM_PATH_OVERLAP' => [
                'retryable' => false,
                'idempotent_safe' => false,
                'backoff' => 'after_human',
                'conflicting_paths' => array_values(array_map('strval', (array)($context['conflicting_paths'] ?? []))),
                'holder_agent_id' => $context['holder_agent_id'] ?? null,
                'holder_task_public_id' => $context['holder_task_public_id'] ?? null,
                'suggested_action' => 'Coordinate via crm_agent_swarm(action="append_event", event_kind="conflict") or wait until holder releases paths.',
            ],
            'SWARM_PATH_PROTECTED' => [
                'retryable' => false,
                'idempotent_safe' => false,
                'backoff' => 'after_human',
                'suggested_tool' => 'crm_action_approval',
                'protected_paths' => array_values(array_map('strval', (array)($context['protected_paths'] ?? []))),
                'suggested_action' => 'Protected path prefix requires role authorization or human approval.',
            ],
            'CONCURRENCY_LIMITED', 'RATE_LIMITED', 'AGENT_COOLDOWN', 'DB_BUSY' => [
                'retryable' => true,
                'idempotent_safe' => true,
                'backoff' => 'exponential_jitter',
                'retry_after_ms' => max(250, ((int)($context['retry_after'] ?? 1)) * 1000),
                'scope' => $context['scope'] ?? null,
                'in_flight' => isset($context['in_flight']) ? (int)$context['in_flight'] : null,
                'limit' => isset($context['limit']) ? (int)$context['limit'] : null,
                'suggested_action' => 'Back off for retry_after_ms milliseconds and retry the call.',
            ],
            'APPROVAL_REQUIRED', 'TAINT_APPROVAL_REQUIRED' => [
                'retryable' => false,
                'idempotent_safe' => false,
                'backoff' => 'after_human',
                'suggested_tool' => 'crm_action_approval',
                'arguments_hash' => isset($context['arguments_hash']) ? (string)$context['arguments_hash'] : null,
                'suggested_action' => 'Request human approval via crm_action_approval before retrying this action.',
            ],
            'VERIFICATION_EVIDENCE_REQUIRED' => [
                'retryable' => false,
                'idempotent_safe' => false,
                'backoff' => 'none',
                'missing_checks' => array_values(array_map('strval', (array)($context['missing_checks'] ?? []))),
                'suggested_action' => 'Complete the missing checks and attach verification_evidence before changing status.',
            ],
            default => [
                'retryable' => false,
                'idempotent_safe' => false,
                'backoff' => 'none',
            ],
        };

        return [
            'error' => $code,
            'code' => $code,
            'message' => $message,
            'recovery' => $recovery,
        ];
    }

    /**
     * @param mixed $diff
     * @return array<string,mixed>
     */
    private static function sanitizeDiff(mixed $diff): array
    {
        if (!is_array($diff)) {
            return [];
        }
        $clean = [];
        foreach ($diff as $field => $value) {
            $name = strtolower((string)$field);
            if (in_array($name, self::HIDDEN_FIELDS, true)) {
                continue;
            }
            $clean[(string)$field] = $value;
        }
        return $clean;
    }
}
