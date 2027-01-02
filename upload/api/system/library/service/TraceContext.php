<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Lightweight 32-hex trace_id resolver for end-to-end correlation across
 * REST, MCP, pull queue, cron watchdog, handoffs and webhooks.
 */
final class TraceContext
{
    public static function resolve(?string $incoming): string
    {
        $candidate = strtolower(trim((string)$incoming));
        if (preg_match('/\A[a-f0-9]{32}\z/D', $candidate) === 1) {
            return $candidate;
        }
        return bin2hex(random_bytes(16));
    }
}
