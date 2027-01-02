<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic fact-version freshness checker (N05).
 * Marks derived claims as `fresh`, `needs_review` (only for changed referenced fields),
 * or `source_unavailable` when a source is missing/deleted/inaccessible.
 */
final class SwarmFactFreshnessService
{
    /**
     * @param list<array<string,mixed>> $claimRefs
     * @param array<string,array<string,mixed>> $currentSources keyed by source_id
     * @return array<string,mixed>
     */
    public function check(array $claimRefs, array $currentSources): array
    {
        $stale = [];
        $unavailable = [];
        $checked = 0;

        foreach ($claimRefs as $ref) {
            if (!is_array($ref)) {
                continue;
            }
            $sourceId = trim((string)($ref['source_id'] ?? ''));
            if ($sourceId === '') {
                continue;
            }
            $checked++;
            $field = isset($ref['field']) && is_string($ref['field']) ? trim($ref['field']) : null;
            $pinnedRev = isset($ref['revision']) ? (string)$ref['revision'] : '';

            if (!isset($currentSources[$sourceId]) || !is_array($currentSources[$sourceId])) {
                $unavailable[] = ['source_id' => $sourceId, 'field' => $field, 'reason' => 'SOURCE_MISSING_OR_DENIED'];
                continue;
            }
            $cur = $currentSources[$sourceId];
            if (!empty($cur['deleted']) || !empty($cur['unavailable'])) {
                $unavailable[] = ['source_id' => $sourceId, 'field' => $field, 'reason' => 'SOURCE_UNAVAILABLE'];
                continue;
            }

            if ($field !== null && $field !== '' && is_array($cur['field_revisions'] ?? null) && array_key_exists($field, $cur['field_revisions'])) {
                $curRev = (string)$cur['field_revisions'][$field];
            } else {
                $curRev = isset($cur['revision']) ? (string)$cur['revision'] : $pinnedRev;
            }

            if ($pinnedRev !== '' && $curRev !== $pinnedRev) {
                $stale[] = [
                    'source_id' => $sourceId,
                    'field' => $field,
                    'pinned_revision' => $pinnedRev,
                    'current_revision' => $curRev,
                ];
            }
        }

        if ($unavailable !== []) {
            $status = 'source_unavailable';
        } elseif ($stale !== []) {
            $status = 'needs_review';
        } else {
            $status = 'fresh';
        }

        return [
            'ok' => true,
            'status' => $status,
            'checked_refs' => $checked,
            'stale_refs' => $stale,
            'unavailable_refs' => $unavailable,
        ];
    }
}
