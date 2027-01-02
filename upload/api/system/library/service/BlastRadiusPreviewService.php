<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Builds deterministic dry-run / blast-radius previews for destructive or bulk
 * operations and issues a SHA-256 confirmation_hash for two-step execution.
 */
final class BlastRadiusPreviewService
{
    /**
     * @param list<string> $affectedIds
     * @param list<string> $blockedOrLeasedIds
     * @param list<string> $cascadingEffects
     * @return array<string,mixed>
     */
    public function preview(
        string $operation,
        array $affectedIds,
        array $blockedOrLeasedIds = [],
        array $cascadingEffects = [],
        bool $reversible = true
    ): array {
        $affectedIds = array_values(array_unique(array_map('strval', $affectedIds)));
        sort($affectedIds, SORT_STRING);
        $blockedOrLeasedIds = array_values(array_unique(array_map('strval', $blockedOrLeasedIds)));
        $confirmationHash = hash('sha256', json_encode([
            $operation,
            $affectedIds,
            $reversible,
        ], JSON_UNESCAPED_SLASHES));

        return [
            'dry_run' => true,
            'blast_radius' => [
                'operation' => $operation,
                'affected_count' => count($affectedIds),
                'affected_ids' => array_slice($affectedIds, 0, 50),
                'blocked_or_leased_ids' => array_slice($blockedOrLeasedIds, 0, 50),
                'cascading_effects' => array_values(array_slice($cascadingEffects, 0, 20)),
                'reversible' => $reversible,
            ],
            'requires_confirmation' => !$reversible || count($affectedIds) >= 5,
            'confirmation_hash' => 'sha256:' . $confirmationHash,
        ];
    }

    /** @param list<string> $affectedIds */
    public function verifyConfirmation(string $operation, array $affectedIds, bool $reversible, string $providedHash): bool
    {
        $expected = $this->preview($operation, $affectedIds, [], [], $reversible)['confirmation_hash'];
        return hash_equals($expected, trim($providedHash));
    }
}
