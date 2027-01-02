<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Exports anonymized MCP tool-call transcripts (no argument values, secrets, or PII)
 * suitable for replay and decision regression evaluation.
 */
final class McpReplayExportService
{
    /**
     * @param list<array<string,mixed>> $rawCalls
     * @return array{schema_version:int,count:int,calls:list<array<string,mixed>>}
     */
    public function export(array $rawCalls): array
    {
        $out = [];
        foreach (array_slice($rawCalls, 0, 500) as $call) {
            if (!is_array($call)) {
                continue;
            }
            $args = is_array($call['arguments'] ?? null) ? array_keys($call['arguments']) : [];
            sort($args, SORT_STRING);
            $out[] = [
                'tool_name' => (string)($call['tool_name'] ?? ''),
                'arg_keys' => array_values(array_map('strval', $args)),
                'status' => (string)($call['status'] ?? 'unknown'),
                'error_code' => isset($call['error_code']) && $call['error_code'] !== '' ? (string)$call['error_code'] : null,
                'duration_ms' => isset($call['duration_ms']) ? max(0, (int)$call['duration_ms']) : 0,
                'trace_id' => isset($call['trace_id']) ? (string)$call['trace_id'] : null,
            ];
        }
        return [
            'schema_version' => 1,
            'count' => count($out),
            'calls' => $out,
        ];
    }
}
