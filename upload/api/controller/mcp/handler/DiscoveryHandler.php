<?php
declare(strict_types=1);

namespace Api\Controller\Mcp\Handler;

use Api\System\Library\Service\AgentContextPackService;
use Api\System\Library\Service\AgentWhoamiService;
use PDO;

/**
 * Extracted domain handler for agent identity and context-pack discovery
 * (progressive McpController decomposition for OPcache/RAM efficiency).
 */
final class DiscoveryHandler
{
    public function __construct(private readonly PDO $pdo) {}

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function handleWhoami(array $actor, string $toolset = 'core'): array
    {
        return (new AgentWhoamiService($this->pdo))->build($actor, ['toolset' => $toolset]);
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function handleContextPack(array $actor, array $arguments): array
    {
        $actorId = (int)($actor['id'] ?? 0);
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if (!empty((int)($actor['is_external'] ?? 0)) || $actorId < 1 || $organizationId < 1) {
            return ['error' => 'CONTEXT_PACK_ACCESS_DENIED'];
        }
        return (new AgentContextPackService($this->pdo))->pack(
            $organizationId,
            $actorId,
            trim((string)($arguments['task_public_id'] ?? '')),
            (string)($arguments['role'] ?? 'coder'),
            (int)($arguments['max_tokens'] ?? AgentContextPackService::DEFAULT_TOKENS),
            is_array($arguments['include'] ?? null) ? $arguments['include'] : null
        );
    }
}
