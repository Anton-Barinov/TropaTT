<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Side-effect-free operation impact preview and approval fingerprint builder (N07).
 * Aggregates recipients, notifications, webhooks, micro-USD cost, irreversible steps,
 * and unknown module effects without dispatching anything.
 */
final class SwarmOperationPreviewService
{
    /**
     * @param list<array<string,mixed>> $steps
     * @return array<string,mixed>
     */
    public function preview(array $steps, ?string $expectedFingerprint = null, bool $governedMode = true): array
    {
        $recipients = [];
        $notifications = [];
        $webhooks = [];
        $irreversible = [];
        $unknownEffects = [];
        $costMicro = 0;
        $canonicalSteps = [];

        foreach ($steps as $idx => $step) {
            if (!is_array($step)) {
                continue;
            }
            $type = strtolower(trim((string)($step['type'] ?? 'unknown')));
            $target = trim((string)($step['target'] ?? ''));
            $version = isset($step['version']) ? (string)$step['version'] : '';
            $isIrreversible = (bool)($step['irreversible'] ?? false);
            $isUnknown = (bool)($step['unknown_effect'] ?? ($type === 'unknown'));
            $stepCostMicro = (int)round(max(0.0, (float)($step['cost_usd'] ?? 0.0)) * 1_000_000);
            $costMicro += $stepCostMicro;

            if (is_array($step['recipients'] ?? null)) {
                foreach ($step['recipients'] as $r) {
                    if (is_string($r) && trim($r) !== '') {
                        $recipients[] = trim($r);
                    }
                }
            }
            if ($type === 'notification') {
                $notifications[] = $target !== '' ? $target : ('notification_' . $idx);
            }
            if ($type === 'webhook') {
                $webhooks[] = $target !== '' ? $target : ('webhook_' . $idx);
            }
            if ($isIrreversible) {
                $irreversible[] = $type . ($target !== '' ? ':' . $target : '');
            }
            if ($isUnknown) {
                $unknownEffects[] = $type . ($target !== '' ? ':' . $target : '');
            }

            $canonicalSteps[] = [
                'type' => $type,
                'target' => $target,
                'version' => $version,
                'cost_micro' => $stepCostMicro,
                'irreversible' => $isIrreversible,
                'recipients' => array_values(array_unique(array_filter(
                    array_map(static fn($v): string => is_string($v) ? trim($v) : '', is_array($step['recipients'] ?? null) ? $step['recipients'] : []),
                    static fn(string $v): bool => $v !== ''
                ))),
            ];
        }

        $recipients = array_values(array_unique($recipients));
        sort($recipients, SORT_STRING);
        $fingerprint = hash('sha256', (string)json_encode($canonicalSteps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $fingerprintValid = $expectedFingerprint === null || $expectedFingerprint === '' || hash_equals($expectedFingerprint, $fingerprint);
        $autoApprovalBlocked = $governedMode && $unknownEffects !== [];

        return [
            'ok' => true,
            'dispatched_count' => 0,
            'step_count' => count($canonicalSteps),
            'recipients' => $recipients,
            'notifications_count' => count($notifications),
            'webhooks_count' => count($webhooks),
            'estimated_cost_usd' => round($costMicro / 1_000_000, 6),
            'irreversible_steps' => $irreversible,
            'unknown_effects' => $unknownEffects,
            'auto_approval_blocked' => $autoApprovalBlocked,
            'approval_fingerprint' => $fingerprint,
            'fingerprint_valid' => $fingerprintValid,
        ];
    }
}
