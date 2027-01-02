<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Exact-once search/replace document patch engine with optional clean rebase
 * for large specifications and knowledge base pages.
 */
final class DocumentPatchService
{
    /**
     * Apply ordered exact-once search/replace patches to `$content`.
     *
     * @param list<array{search:string,replace:string}> $patches
     * @return array{ok:bool,content?:string,applied?:int,error?:string,patch_index?:int}
     */
    public function applyPatches(string $content, array $patches): array
    {
        if ($patches === [] || count($patches) > 50) {
            return ['ok' => false, 'error' => 'PATCH_INVALID_ARGUMENT'];
        }
        $current = $content;
        foreach ($patches as $idx => $patch) {
            if (!is_array($patch) || !isset($patch['search'], $patch['replace'])
                || !is_string($patch['search']) || !is_string($patch['replace'])
                || $patch['search'] === '') {
                return ['ok' => false, 'error' => 'PATCH_INVALID_ARGUMENT', 'patch_index' => (int)$idx];
            }
            $count = substr_count($current, $patch['search']);
            if ($count === 0) {
                return ['ok' => false, 'error' => 'PATCH_TARGET_NOT_FOUND', 'patch_index' => (int)$idx];
            }
            if ($count > 1) {
                return ['ok' => false, 'error' => 'PATCH_TARGET_AMBIGUOUS', 'patch_index' => (int)$idx];
            }
            $pos = strpos($current, $patch['search']);
            if ($pos === false) {
                return ['ok' => false, 'error' => 'PATCH_TARGET_NOT_FOUND', 'patch_index' => (int)$idx];
            }
            $current = substr_replace($current, $patch['replace'], $pos, strlen($patch['search']));
        }

        return ['ok' => true, 'content' => $current, 'applied' => count($patches)];
    }
}
