<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Explicit empty-search outcome classifier (N11).
 * Prevents agents from treating partial, denied, failed, or stale searches as global absence.
 */
final class SwarmSearchOutcomeService
{
    /**
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    public function classify(array $meta): array
    {
        $itemsCount = max(0, (int)($meta['items_count'] ?? 0));
        $pagesScanned = max(0, (int)($meta['pages_scanned'] ?? 0));
        $totalPages = isset($meta['total_pages']) ? max(0, (int)$meta['total_pages']) : null;
        $denied = (bool)($meta['denied'] ?? false);
        $failed = (bool)($meta['failed'] ?? false);
        $stale = (bool)($meta['stale'] ?? false);
        $serverConfirmed = (bool)($meta['server_confirmed'] ?? false);
        $hasMore = (bool)($meta['has_more'] ?? false);
        $scope = trim((string)($meta['scope'] ?? 'accessible_scope'));

        if ($denied) {
            $status = 'denied';
            $reusable = false;
            $note = 'Access denied; cannot infer absence.';
        } elseif ($failed) {
            $status = 'failed';
            $reusable = false;
            $note = 'Search failed; retry required before concluding absence.';
        } elseif ($stale) {
            $status = 'stale';
            $reusable = false;
            $note = 'Snapshot is stale; rerun search against current version.';
        } elseif ($itemsCount > 0) {
            $status = 'found';
            $reusable = true;
            $note = "Found {$itemsCount} item(s) in '{$scope}'.";
        } elseif ($serverConfirmed && !$hasMore && ($totalPages === null || $pagesScanned >= $totalPages)) {
            $status = 'complete_empty';
            $reusable = true;
            $note = "Complete empty scan within '{$scope}' at current snapshot; not a global absence proof.";
        } else {
            $status = 'partial';
            $reusable = false;
            $note = 'Scan is incomplete or unconfirmed; do not treat as complete_empty.';
        }

        return [
            'ok' => true,
            'status' => $status,
            'scope' => $scope,
            'items_count' => $itemsCount,
            'pages_scanned' => $pagesScanned,
            'reusable_as_empty' => $reusable,
            'note' => $note,
        ];
    }
}
