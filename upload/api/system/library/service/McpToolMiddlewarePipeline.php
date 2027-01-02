<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Compact 5-stage middleware pipeline around MCP tool dispatch.
 * Centralizes cross-cutting guards (Auth/Scope, Taint, Idempotency,
 * Handler execution, Response normalization / token metering).
 */
final class McpToolMiddlewarePipeline
{
    /** @var list<callable(array<string,mixed>,callable):array<string,mixed>> */
    private array $middlewares = [];

    /** @param callable(array<string,mixed>,callable):array<string,mixed> $middleware */
    public function pipe(callable $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /**
     * @param array<string,mixed> $context
     * @param callable(array<string,mixed>):array<string,mixed> $core
     * @return array<string,mixed>
     */
    public function handle(array $context, callable $core): array
    {
        $next = $core;
        for ($i = count($this->middlewares) - 1; $i >= 0; $i--) {
            $mw = $this->middlewares[$i];
            $prevNext = $next;
            $next = static fn(array $ctx): array => $mw($ctx, $prevNext);
        }
        return $next($context);
    }
}
