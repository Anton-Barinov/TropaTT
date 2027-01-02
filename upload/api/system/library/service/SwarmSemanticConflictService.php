<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic cross-field semantic conflict checker for parallel patches
 * targeting the same base version (N12). Pure in-memory, zero DB writes.
 */
final class SwarmSemanticConflictService
{
    public const MAX_PATCHES = 20;

    /**
     * @param array<string,mixed> $baseState
     * @param list<array<string,mixed>> $patches
     * @return array<string,mixed>
     */
    public function check(array $baseState, array $patches, string|int|null $baseVersion = null): array
    {
        if (count($patches) > self::MAX_PATCHES) {
            return ['ok' => false, 'error' => 'TOO_MANY_PATCHES', 'max_patches' => self::MAX_PATCHES];
        }

        $merged = $baseState;
        /** @var array<string,list<array{branch:string,value:mixed}>> $touches */
        $touches = [];
        $conflicts = [];

        foreach ($patches as $idx => $patch) {
            if (!is_array($patch)) {
                return ['ok' => false, 'error' => 'INVALID_PATCH_ENTRY'];
            }
            $branch = trim((string)($patch['branch'] ?? ('branch_' . $idx)));
            if ($branch === '' || strlen($branch) > 96) {
                $branch = 'branch_' . $idx;
            }
            $fields = $patch['fields'] ?? null;
            if (!is_array($fields)) {
                return ['ok' => false, 'error' => 'INVALID_PATCH_FIELDS'];
            }
            foreach ($fields as $field => $value) {
                if (!is_string($field) || $field === '') {
                    continue;
                }
                $touches[$field][] = ['branch' => $branch, 'value' => $value];
                $merged[$field] = $value;
            }
        }

        // Duplicate conflicting writes to the same field.
        foreach ($touches as $field => $writes) {
            if (count($writes) < 2) {
                continue;
            }
            $firstSerialized = json_encode($writes[0]['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $branches = [];
            $diverges = false;
            foreach ($writes as $w) {
                $branches[] = $w['branch'];
                if (json_encode($w['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !== $firstSerialized) {
                    $diverges = true;
                }
            }
            if ($diverges) {
                $conflicts[] = [
                    'rule_id' => 'rule_duplicate_field',
                    'fields' => [$field],
                    'branches' => array_values(array_unique($branches)),
                    'reason' => "Field '{$field}' was modified to different values by multiple branches.",
                ];
            }
        }

        // Currency changed without recalculating price/amount.
        if (isset($touches['currency'])) {
            $oldCurrency = $baseState['currency'] ?? null;
            $newCurrency = $merged['currency'] ?? null;
            $priceFields = array_values(array_filter(['price', 'amount', 'total_amount', 'unit_price'], static fn(string $f): bool => array_key_exists($f, $baseState) || array_key_exists($f, $merged)));
            if ($priceFields !== [] && $oldCurrency !== $newCurrency) {
                $updatedAnyPrice = false;
                foreach ($priceFields as $pf) {
                    if (isset($touches[$pf])) {
                        $updatedAnyPrice = true;
                        break;
                    }
                }
                if (!$updatedAnyPrice) {
                    $conflicts[] = [
                        'rule_id' => 'rule_currency_price',
                        'fields' => array_merge(['currency'], $priceFields),
                        'branches' => $this->branchesFor($touches, ['currency']),
                        'reason' => 'Currency changed without updating corresponding price/amount fields.',
                    ];
                }
            }
        }

        // Unit changed without recalculating quantity.
        if (isset($touches['unit']) && ($baseState['unit'] ?? null) !== ($merged['unit'] ?? null)) {
            $hasQty = array_key_exists('quantity', $baseState) || array_key_exists('quantity', $merged) || array_key_exists('qty', $baseState) || array_key_exists('qty', $merged);
            if ($hasQty && !isset($touches['quantity']) && !isset($touches['qty'])) {
                $conflicts[] = [
                    'rule_id' => 'rule_unit_quantity',
                    'fields' => ['unit', 'quantity'],
                    'branches' => $this->branchesFor($touches, ['unit']),
                    'reason' => 'Unit changed without confirming quantity recalculation.',
                ];
            }
        }

        // Start date must not exceed end/due date.
        $datePairs = [
            ['start_date', 'due_date'],
            ['start_date', 'end_date'],
            ['starts_at', 'ends_at'],
        ];
        foreach ($datePairs as [$startKey, $endKey]) {
            if (!isset($merged[$startKey], $merged[$endKey])) {
                continue;
            }
            if (!isset($touches[$startKey]) && !isset($touches[$endKey])) {
                continue;
            }
            $sTs = is_string($merged[$startKey]) ? strtotime($merged[$startKey]) : false;
            $eTs = is_string($merged[$endKey]) ? strtotime($merged[$endKey]) : false;
            if ($sTs !== false && $eTs !== false && $sTs > $eTs) {
                $conflicts[] = [
                    'rule_id' => 'rule_date_order',
                    'fields' => [$startKey, $endKey],
                    'branches' => $this->branchesFor($touches, [$startKey, $endKey]),
                    'reason' => "'{$startKey}' is later than '{$endKey}'.",
                ];
            }
        }

        return [
            'ok' => $conflicts === [],
            'base_version' => $baseVersion,
            'conflict_count' => count($conflicts),
            'conflicts' => $conflicts,
            'merged_preview' => $merged,
        ];
    }

    /**
     * @param array<string,list<array{branch:string,value:mixed}>> $touches
     * @param list<string> $fields
     * @return list<string>
     */
    private function branchesFor(array $touches, array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            foreach ($touches[$f] ?? [] as $w) {
                $out[] = $w['branch'];
            }
        }
        return array_values(array_unique($out));
    }
}
