<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Fail-closed progressive discovery over the MCP tool catalog.
 * Filters strictly by the caller's RBAC permissions before ranking by tokens.
 */
final class McpToolDiscoveryService
{
    /**
     * @param list<array<string,mixed>> $allToolDefs
     * @param array<string,array<string,mixed>> $permissionRegistry
     * @param callable(string):bool $canCallTool
     * @param array<string,array<string,mixed>> $toolsets
     * @return list<array<string,mixed>>
     */
    public function discover(
        array $allToolDefs,
        array $permissionRegistry,
        callable $canCallTool,
        array $toolsets,
        string $query,
        ?string $domain = null,
        int $limit = 5,
        bool $includeSchema = true
    ): array {
        $limit = max(1, min(10, $limit));
        $tokens = $this->tokenize($query);
        $domain = $domain !== null ? strtolower(trim($domain)) : null;

        // Build reverse tool -> toolsets map.
        $toolToSets = [];
        foreach ($toolsets as $setName => $setConfig) {
            foreach ((array)($setConfig['tools'] ?? []) as $tName) {
                $toolToSets[(string)$tName][] = (string)$setName;
            }
        }

        $scored = [];
        foreach ($allToolDefs as $def) {
            $name = (string)($def['name'] ?? '');
            if ($name === '' || !isset($permissionRegistry[$name]) || !$canCallTool($name)) {
                continue;
            }
            $sets = $toolToSets[$name] ?? ['all'];
            if ($domain !== null && $domain !== '' && !in_array($domain, $sets, true) && !str_contains(strtolower($name), $domain)) {
                continue;
            }
            $desc = (string)($def['description'] ?? '');
            $haystack = strtolower($name . ' ' . str_replace('_', ' ', $name) . ' ' . $desc . ' ' . implode(' ', $sets));
            $score = 0;
            if ($tokens === []) {
                $score = 1;
            } else {
                foreach ($tokens as $tok) {
                    if (str_contains(strtolower($name), $tok)) {
                        $score += 5;
                    } elseif (str_contains($haystack, $tok)) {
                        $score += 2;
                    }
                }
            }
            if ($score <= 0) {
                continue;
            }
            $item = [
                'name' => $name,
                'source' => isset($def['source']) ? (string)$def['source'] : 'core',
                'toolset' => $sets[0] ?? 'all',
                'toolsets' => $sets,
                'description' => mb_substr($desc, 0, 260),
            ];
            if ($includeSchema) {
                $item['inputSchema'] = $def['inputSchema'] ?? ['type' => 'object'];
            }
            $scored[] = ['score' => $score, 'item' => $item];
        }

        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['item']['name'], $b['item']['name']));
        return array_map(static fn(array $entry): array => $entry['item'], array_slice($scored, 0, $limit));
    }

    /** @return list<string> */
    private function tokenize(string $query): array
    {
        $parts = preg_split('/[^\p{L}\p{N}_]+/u', strtolower(trim($query))) ?: [];
        $out = [];
        foreach ($parts as $p) {
            if (mb_strlen($p, 'UTF-8') >= 2) {
                $out[] = $p;
            }
        }
        return array_values(array_unique($out));
    }
}
