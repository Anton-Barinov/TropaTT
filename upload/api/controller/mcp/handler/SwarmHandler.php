<?php
declare(strict_types=1);

namespace Api\Controller\Mcp\Handler;

use Api\System\Library\Service\AgentAntiLoopService;
use Api\System\Library\Service\AgentBlackboardService;
use Api\System\Library\Service\AgentHandoffService;
use Api\System\Library\Service\AgentQueueService;
use Api\System\Library\Service\AgentRosterService;
use Api\System\Library\Service\AgentStateSnapshotService;
use Api\System\Library\Service\SwarmAutonomyPolicyService;
use Api\System\Library\Service\SwarmBlindReviewService;
use Api\System\Library\Service\SwarmConsultationService;
use Api\System\Library\Service\SwarmDecisionGroupingService;
use Api\System\Library\Service\SwarmDecisionService;
use Api\System\Library\Service\SwarmDuplicateIntentService;
use Api\System\Library\Service\SwarmFactFreshnessService;
use Api\System\Library\Service\SwarmFanInService;
use Api\System\Library\Service\SwarmOnboardingDrillService;
use Api\System\Library\Service\SwarmOperationPreviewService;
use Api\System\Library\Service\SwarmOutcomeMetricsService;
use Api\System\Library\Service\SwarmParallelismPlannerService;
use Api\System\Library\Service\SwarmResearchStopService;
use Api\System\Library\Service\SwarmResultCardService;
use Api\System\Library\Service\SwarmSearchOutcomeService;
use Api\System\Library\Service\SwarmSemanticConflictService;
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
        if ($action === 'deregister') {
            return ['ok' => $service->deregister($organizationId, $actorId, trim((string)($arguments['agent_id'] ?? '')))];
        }
        return ['error' => 'ROSTER_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handleSnapshot(int $organizationId, int $actorId, array $arguments): array
    {
        $action = (string)($arguments['action'] ?? 'update');
        if ($action !== 'update') {
            return ['error' => 'SNAPSHOT_INVALID_ACTION'];
        }
        $taskPublicId = trim((string)($arguments['task_public_id'] ?? ''));
        if (!preg_match('/\Atsk_[A-Za-z0-9]{1,60}\z/D', $taskPublicId)) {
            return ['error' => 'SNAPSHOT_INVALID_TASK'];
        }
        $snapshot = is_array($arguments['snapshot'] ?? null) ? $arguments['snapshot'] : [];
        $checkpointId = max(0, (int)($arguments['checkpoint_comment_id'] ?? 0));
        $expectedRowVersion = isset($arguments['expected_row_version']) && is_int($arguments['expected_row_version'])
            ? $arguments['expected_row_version']
            : null;
        return (new AgentStateSnapshotService($this->pdo))->updateTaskSnapshot(
            $organizationId,
            $actorId,
            $taskPublicId,
            $snapshot,
            $checkpointId,
            $expectedRowVersion
        );
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handleBlackboard(int $organizationId, int $actorId, array $arguments): array
    {
        $action = (string)($arguments['action'] ?? 'list');
        $service = new AgentBlackboardService($this->pdo);
        $visibility = (string)($arguments['visibility'] ?? 'swarm_run');
        $targetId = trim((string)($arguments['target_id'] ?? ''));
        $scope = isset($arguments['scope']) && is_string($arguments['scope']) ? $arguments['scope'] : 'blackboard';
        if ($action === 'list') {
            $limit = max(1, min(100, (int)($arguments['limit'] ?? 50)));
            return $service->list($organizationId, $actorId, $visibility, $targetId, $scope !== '' ? $scope : null, $limit);
        }
        if ($action === 'put') {
            $key = (string)($arguments['key'] ?? '');
            $ttl = isset($arguments['ttl_seconds']) && is_int($arguments['ttl_seconds']) ? $arguments['ttl_seconds'] : null;
            return $service->put($organizationId, $actorId, $visibility, $targetId, $scope, $key, $arguments['value'] ?? '', $ttl);
        }
        return ['error' => 'BLACKBOARD_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handleDecision(int $organizationId, int $actorId, array $arguments): array
    {
        $action = (string)($arguments['action'] ?? 'list');
        $service = new SwarmDecisionService($this->pdo);
        if ($action === 'create') {
            return $service->create($organizationId, $actorId, $arguments);
        }
        if ($action === 'list') {
            $runId = isset($arguments['swarm_run_id']) && is_string($arguments['swarm_run_id']) ? trim($arguments['swarm_run_id']) : null;
            $status = isset($arguments['status']) && is_string($arguments['status']) ? trim($arguments['status']) : null;
            $limit = max(1, min(100, (int)($arguments['limit'] ?? 50)));
            return ['decisions' => $service->list($organizationId, $runId !== '' ? $runId : null, $status !== '' ? $status : null, $limit)];
        }
        if ($action === 'resolve') {
            return $service->resolve(
                $organizationId,
                $actorId,
                trim((string)($arguments['decision_public_id'] ?? '')),
                (string)($arguments['chosen_option_key'] ?? ''),
                isset($arguments['note']) && is_string($arguments['note']) ? $arguments['note'] : null
            );
        }
        return ['error' => 'DECISION_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function handlePlan(array $arguments, int $organizationId = 0): array
    {
        $action = (string)($arguments['action'] ?? '');
        if ($action === 'estimate_parallelism') {
            $branches = is_array($arguments['branches'] ?? null) ? $arguments['branches'] : [];
            $maxSlots = max(1, min(32, (int)($arguments['max_slots'] ?? 1)));
            $budgetUsd = isset($arguments['budget_usd']) && (is_int($arguments['budget_usd']) || is_float($arguments['budget_usd']))
                ? (float)$arguments['budget_usd']
                : null;
            return (new SwarmParallelismPlannerService())->estimate($branches, $maxSlots, $budgetUsd);
        }
        if ($action === 'check_patch_conflicts') {
            $baseState = is_array($arguments['base_state'] ?? null) ? $arguments['base_state'] : [];
            $patches = is_array($arguments['patches'] ?? null) ? $arguments['patches'] : [];
            $baseVersion = isset($arguments['base_version']) && (is_int($arguments['base_version']) || is_string($arguments['base_version']))
                ? $arguments['base_version']
                : null;
            return (new SwarmSemanticConflictService())->check($baseState, $patches, $baseVersion);
        }
        if ($action === 'evaluate_fan_in') {
            $rule = is_array($arguments['rule'] ?? null) ? $arguments['rule'] : [];
            $expected = is_array($arguments['expected_branches'] ?? null) ? $arguments['expected_branches'] : [];
            $submissions = is_array($arguments['submissions'] ?? null) ? $arguments['submissions'] : [];
            return (new SwarmFanInService())->evaluate($rule, $expected, $submissions);
        }
        if ($action === 'format_result_card') {
            $card = is_array($arguments['card'] ?? null) ? $arguments['card'] : [];
            $format = isset($arguments['format']) && is_string($arguments['format']) ? $arguments['format'] : 'json';
            return (new SwarmResultCardService())->format($card, $format);
        }
        if ($action === 'evaluate_blind_review') {
            $round = is_array($arguments['round'] ?? null) ? $arguments['round'] : [];
            $submissions = is_array($arguments['submissions'] ?? null) ? $arguments['submissions'] : [];
            $nowTs = isset($arguments['now_ts']) && is_int($arguments['now_ts']) ? $arguments['now_ts'] : null;
            return (new SwarmBlindReviewService())->evaluate($round, $submissions, $nowTs);
        }
        if ($action === 'compute_outcome_metrics') {
            $outcomes = is_array($arguments['outcomes'] ?? null) ? $arguments['outcomes'] : [];
            return (new SwarmOutcomeMetricsService())->compute($outcomes);
        }
        if ($action === 'classify_search_outcome') {
            $meta = is_array($arguments['search_meta'] ?? null) ? $arguments['search_meta'] : [];
            return (new SwarmSearchOutcomeService())->classify($meta);
        }
        if ($action === 'check_research_stop') {
            $rounds = is_array($arguments['rounds'] ?? null) ? $arguments['rounds'] : [];
            $maxStale = max(1, min(10, (int)($arguments['max_stale_rounds'] ?? 2)));
            $minNovelty = isset($arguments['min_novelty_ratio']) && (is_int($arguments['min_novelty_ratio']) || is_float($arguments['min_novelty_ratio']))
                ? (float)$arguments['min_novelty_ratio']
                : 0.2;
            return (new SwarmResearchStopService())->evaluate($rounds, $maxStale, $minNovelty);
        }
        if ($action === 'check_autonomy_policy') {
            $policy = is_array($arguments['policy'] ?? null) ? $arguments['policy'] : [];
            $act = is_array($arguments['policy_action'] ?? null) ? $arguments['policy_action'] : [];
            return (new SwarmAutonomyPolicyService())->evaluate($policy, $act);
        }
        if ($action === 'preview_operation_impact') {
            $steps = is_array($arguments['steps'] ?? null) ? $arguments['steps'] : [];
            $expectedFp = isset($arguments['expected_fingerprint']) && is_string($arguments['expected_fingerprint']) ? $arguments['expected_fingerprint'] : null;
            $governed = array_key_exists('governed_mode', $arguments) ? (bool)$arguments['governed_mode'] : true;
            return (new SwarmOperationPreviewService())->preview($steps, $expectedFp, $governed);
        }
        if ($action === 'detect_duplicate_intents') {
            $candidate = is_array($arguments['candidate'] ?? null) ? $arguments['candidate'] : [];
            $existing = is_array($arguments['existing_items'] ?? null) ? $arguments['existing_items'] : [];
            return (new SwarmDuplicateIntentService())->detect($candidate, $existing);
        }
        if ($action === 'check_fact_freshness') {
            $refs = is_array($arguments['claim_refs'] ?? null) ? $arguments['claim_refs'] : [];
            $sources = is_array($arguments['current_sources'] ?? null) ? $arguments['current_sources'] : [];
            return (new SwarmFactFreshnessService())->check($refs, $sources);
        }
        if ($action === 'group_decisions') {
            $requests = is_array($arguments['decision_requests'] ?? null) ? $arguments['decision_requests'] : [];
            return (new SwarmDecisionGroupingService())->group($requests);
        }
        if ($action === 'transition_consultation') {
            $consultation = is_array($arguments['consultation'] ?? null) ? $arguments['consultation'] : [];
            $event = isset($arguments['event']) && is_string($arguments['event']) ? $arguments['event'] : '';
            $input = is_array($arguments['event_input'] ?? null) ? $arguments['event_input'] : [];
            $nowTs = isset($arguments['now_ts']) && is_int($arguments['now_ts']) ? $arguments['now_ts'] : null;
            return (new SwarmConsultationService())->transition($consultation, $event, $input, $nowTs);
        }
        if ($action === 'evaluate_onboarding_drill') {
            $session = is_array($arguments['drill_session'] ?? null) ? $arguments['drill_session'] : [];
            $steps = is_array($arguments['completed_steps'] ?? null) ? $arguments['completed_steps'] : [];
            return (new SwarmOnboardingDrillService())->evaluate($session, $steps);
        }
        if ($action === 'get_antiloop_state') {
            $taskPublicId = trim((string)($arguments['task_public_id'] ?? ''));
            return (new AgentAntiLoopService($this->pdo))->getState($organizationId, $taskPublicId);
        }
        return ['error' => 'PLAN_INVALID_ACTION'];
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function handleQueuePeek(int $organizationId, array $filters, int $limit): array
    {
        $service = new AgentQueueService($this->pdo);
        return ['tasks' => $service->peek($organizationId, $filters, $limit)];
    }
}
