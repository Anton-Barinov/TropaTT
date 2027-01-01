<?php
declare(strict_types=1);

namespace Api\Controller\Mcp\Handler;

use Api\System\Library\Service\AgentHandoffService;
use Api\System\Library\Service\AgentQueueService;
use Api\System\Library\Service\AgentRosterService;
use PDO;

/**
 * Extracted domain handler for swarm coordination, pull queue, handoffs,
 * and roster heartbeats (first step of progressive McpController decomposition).
 */
final class SwarmHandler
{
    public function __construct(private readonly PDO $pdo) {}

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handleHandoff(int $organizationId, int $actorId, array $arguments): array
    {
        $action = (string)($arguments['action'] ?? 'create');
        $service = new AgentHandoffService($this->pdo);
        if ($action === 'list') {
            $taskId = trim((string)($arguments['task_public_id'] ?? ''));
            $limit = max(1, min(100, (int)($arguments['limit'] ?? 20)));
            return ['handoffs' => $service->listForTask($organizationId, $taskId, $limit)];
        }
        if ($action === 'create') {
            return $service->create($organizationId, $actorId, $arguments);
        }
        return ['error' => 'HANDOFF_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handleRoster(int $organizationId, int $actorId, array $arguments): array
    {
        $action = (string)($arguments['action'] ?? 'list');
        $service = new AgentRosterService($this->pdo);
        if ($action === 'heartbeat') {
            $ok = $service->heartbeat(
                $organizationId,
                $actorId,
                trim((string)($arguments['agent_id'] ?? '')),
                isset($arguments['model']) ? (string)$arguments['model'] : null,
                is_array($arguments['capabilities'] ?? null) ? $arguments['capabilities'] : [],
                (int)($arguments['max_parallel_tasks'] ?? 1)
            );
            return ['ok' => $ok];
        }
        if ($action === 'list') {
            return ['agents' => $service->list($organizationId, (int)($arguments['limit'] ?? 100))];
        }
        return ['error' => 'ROSTER_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function handleQueuePeek(int $organizationId, array $filters, int $limit): array
    {
        $service = new AgentQueueService($this->pdo);
        return ['tasks' => $service->peek($organizationId, $filters, $limit)];
    }
}
