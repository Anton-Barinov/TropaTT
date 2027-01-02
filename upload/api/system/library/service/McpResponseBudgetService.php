<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Projects MCP list/get payloads according to `preset=slim|standard|full` or explicit
 * field allowlists and computes lightweight `meta.estimated_tokens` + `compact_hint`.
 */
final class McpResponseBudgetService
{
    public const SLIM_TASK_FIELDS = ['public_id', 'task_key', 'title', 'status_code', 'priority_code', 'row_version'];
    public const LARGE_RESPONSE_TOKEN_THRESHOLD = 1500;

    /**
     * @param list<array<string,mixed>> $items
     * @param list<string>|null $fields
     * @return list<array<string,mixed>>
     */
    public function projectItems(array $items, string $preset = 'standard', ?array $fields = null): array
    {
        $preset = strtolower(trim($preset));
        if ($preset === 'full' && ($fields === null || $fields === [])) {
            return $items;
        }
        $allow = ($fields !== null && $fields !== [])
            ? array_values(array_filter($fields, 'is_string'))
            : ($preset === 'slim' ? self::SLIM_TASK_FIELDS : null);
        if ($allow === null) {
            return $items;
        }
        $allowMap = array_flip($allow);
        return array_map(static fn(array $item): array => array_intersect_key($item, $allowMap), $items);
    }

    /**
     * @param mixed $payload
     * @return array{estimated_tokens:int,compact_hint:?string}
     */
    public function meter(mixed $payload): array
    {
        $json = is_string($payload) ? $payload : (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tokens = (int)ceil(mb_strlen($json, 'UTF-8') / 3.5);
        return [
            'estimated_tokens' => $tokens,
            'compact_hint' => $tokens >= self::LARGE_RESPONSE_TOKEN_THRESHOLD
                ? "Pass preset='slim' or fields=[...] to reduce payload tokens."
                : null,
        ];
    }
}
