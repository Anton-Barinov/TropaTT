<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Container;
use Throwable;

/**
 * Bounded cron worker for durable agent runs. Executes steps as the original
 * actor (with fresh account/role checks and credential restrictions), retries
 * transient failures, pauses for human approvals and honors cancellation.
 */
final class AgentRunRunner
{
    public function __construct(
        private readonly AgentRunService $runs,
        private readonly McpTaskRunner $taskRunner
    ) {
    }

    /** @return array{processed:int,completed:int,failed:int,waiting_approval:int,cancelled:int,retried:int,pruned:int} */
    public function runBatch(Container $container, int $limit = 1, float $maxSeconds = 8.0): array
    {
        $summary = [
            'processed' => 0, 'completed' => 0, 'failed' => 0,
            'waiting_approval' => 0, 'cancelled' => 0, 'retried' => 0, 'pruned' => 0,
        ];
        if (!$this->runs->available()) {
            return $summary;
        }
        $summary['pruned'] = $this->runs->pruneExpired();
        $limit = max(1, min(10, $limit));
        $startedAt = microtime(true);
        for ($i = 0; $i < $limit; $i++) {
            if ((microtime(true) - $startedAt) >= $maxSeconds) {
                break;
            }
            $run = $this->runs->claimNextRun();
            if ($run === null) {
                break;
            }
            $summary['processed']++;
            try {
                $outcome = $this->processRun($container, $run, $startedAt, $maxSeconds);
                if (isset($summary[$outcome])) {
                    $summary[$outcome]++;
                }
            } catch (Throwable $e) {
                $currentStep = $this->runs->findNextOpenStep((int)$run['id']);
                if (($currentStep['status'] ?? '') === 'running') {
                    $this->unknownOutcome($run, $currentStep);
                } else {
                    $this->runs->failRun($run, (int)($currentStep['step_index'] ?? ($run['current_step'] ?? 0)), 'AGENT_RUN_INTERNAL_ERROR', 'Internal worker error.');
                }
                $summary['failed']++;
                $this->log($container, 'agent_run_worker_failed', [
                    'run_public_id' => (string)($run['public_id'] ?? ''),
                    'error' => get_class($e),
                ]);
            }
        }
        return $summary;
    }

    /**
     * Immediately advance one owned durable run within a strict shared-hosting
     * time budget (1..10 seconds), without waiting for the next cron tick.
     *
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    public function runOne(Container $container, string $publicId, array $actor, float $maxSeconds = 5.0): array
    {
        if (!$this->runs->available()) {
            return ['error' => 'AGENT_RUN_UNAVAILABLE'];
        }
        $existing = $this->runs->get($publicId, $actor);
        if (isset($existing['error'])) {
            return $existing;
        }
        $runRow = is_array($existing['run'] ?? null) ? $existing['run'] : [];
        $currentStatus = (string)($runRow['status'] ?? '');
        if (in_array($currentStatus, ['completed', 'failed', 'cancelled'], true)) {
            return ['tick_status' => 'already_terminal', 'run' => $runRow];
        }
        $expiresAt = trim((string)($runRow['expires_at'] ?? ''));
        if ($expiresAt !== '') {
            $expTs = strtotime($expiresAt . ' UTC');
            if ($expTs !== false && $expTs <= time()) {
                return ['tick_status' => 'expired', 'run' => $runRow];
            }
        }
        $maxSeconds = max(1.0, min(10.0, $maxSeconds));
        $claim = $this->runs->claimRunByPublicId($publicId, $actor, max(20, (int)ceil($maxSeconds) + 15));
        if ($claim === null) {
            $refreshed = $this->runs->get($publicId, $actor);
            $refreshedRow = is_array($refreshed['run'] ?? null) ? $refreshed['run'] : $runRow;
            $refStatus = (string)($refreshedRow['status'] ?? '');
            if (in_array($refStatus, ['completed', 'failed', 'cancelled'], true)) {
                return ['tick_status' => 'already_terminal', 'run' => $refreshedRow];
            }
            $refExp = trim((string)($refreshedRow['expires_at'] ?? ''));
            if ($refExp !== '') {
                $refExpTs = strtotime($refExp . ' UTC');
                if ($refExpTs !== false && $refExpTs <= time()) {
                    return ['tick_status' => 'expired', 'run' => $refreshedRow];
                }
            }
            return [
                'tick_status' => 'busy',
                'run' => $refreshedRow,
            ];
        }
        $startedAt = microtime(true);
        try {
            $outcome = $this->processRun($container, $claim, $startedAt, $maxSeconds);
        } catch (Throwable $e) {
            $currentStep = $this->runs->findNextOpenStep((int)$claim['id']);
            if (($currentStep['status'] ?? '') === 'running') {
                $this->unknownOutcome($claim, $currentStep);
            } else {
                $this->runs->failRun($claim, (int)($currentStep['step_index'] ?? ($claim['current_step'] ?? 0)), 'AGENT_RUN_INTERNAL_ERROR', 'Internal worker error.');
            }
            $outcome = 'failed';
            $this->log($container, 'agent_run_tick_failed', [
                'run_public_id' => $publicId,
                'error' => get_class($e),
            ]);
        }
        $after = $this->runs->get($publicId, $actor);
        return [
            'tick_status' => $outcome,
            'run' => is_array($after['run'] ?? null) ? $after['run'] : $runRow,
        ];
    }

    /** @param array<string,mixed> $run */
    private function processRun(Container $container, array $run, float $batchStartedAt, float $maxSeconds): string
    {
        $runId = (int)$run['id'];
        if (!empty($run['cancel_requested']) || $this->runs->isCancelRequested($runId)) {
            $this->runs->cancelRunAndSteps($run, (int)($run['current_step'] ?? 0), 'Cancelled by actor.');
            return 'cancelled';
        }
        $policy = new McpSafetyPolicyService();
        $approvalService = null;
        if ($container->has('service.approval')) {
            $candidate = $container->get('service.approval');
            if ($candidate instanceof ApprovalService) {
                $approvalService = $candidate;
            }
        }
        $stepsCount = (int)($run['total_steps'] ?? 0);
        /** @var array<int,mixed> $stepOutputs */
        $stepOutputs = $this->runs->completedStepOutputs($runId);
        while (true) {
            if ((microtime(true) - $batchStartedAt) >= $maxSeconds) {
                $next = $this->runs->findNextOpenStep($runId);
                $this->runs->releaseRun($run, (int)($next['step_index'] ?? ($run['current_step'] ?? 0)), 'pending', 'Rescheduled for the next worker pass.');
                return 'processed';
            }
            if ($this->runs->isCancelRequested($runId)) {
                $this->runs->cancelRunAndSteps($run, (int)($run['current_step'] ?? 0), 'Cancelled by actor.');
                return 'cancelled';
            }
            $step = $this->runs->findNextOpenStep($runId);
            if ($step === null) {
                $this->runs->completeRun($run, $stepsCount);
                return 'completed';
            }
            $stepIndex = (int)$step['step_index'];
            $stepId = (int)$step['id'];
            if ($step['status'] === 'running') {
                return $this->unknownOutcome($run, $step);
            }
            if ($step['status'] === 'failed') {
                $this->runs->failRun($run, $stepIndex, (string)$step['error_code'], (string)$step['error_message']);
                return 'failed';
            }
            $tool = (string)$step['tool'];
            if (!empty($step['next_attempt_at'])) {
                $nextTs = strtotime((string)$step['next_attempt_at'] . ' UTC');
                if ($nextTs !== false && $nextTs > time()) {
                    $this->runs->releaseRun($run, $stepIndex, 'pending', 'Retry scheduled for ' . (string)$step['next_attempt_at'] . ' UTC.');
                    return 'processed';
                }
            }
            $actor = $this->taskRunner->resolveActor($container, $run, 'run_' . (string)($run['public_id'] ?? ''));
            if ($actor === null) {
                $this->runs->failRun($run, (int)($run['current_step'] ?? 0), 'AGENT_RUN_ACTOR_UNAVAILABLE', 'Run actor or workspace is no longer active.');
                return 'failed';
            }
            $arguments = $this->runs->decodeArguments($step);
            if ($arguments === null) {
                $this->runs->failStep($run, $stepId, 'AGENT_RUN_ARGUMENTS_UNAVAILABLE', 'Step arguments could not be decoded.');
                $this->runs->failRun($run, $stepIndex, 'AGENT_RUN_ARGUMENTS_UNAVAILABLE', 'Step arguments could not be decoded.');
                return 'failed';
            }
            try {
                $arguments = $this->resolveStepTemplates($arguments, $stepOutputs);
            } catch (\RuntimeException $refErr) {
                $this->runs->failStep($run, $stepId, 'AGENT_RUN_UNRESOLVED_REFERENCE', $refErr->getMessage());
                $this->runs->failRun($run, $stepIndex, 'AGENT_RUN_UNRESOLVED_REFERENCE', $refErr->getMessage());
                return 'failed';
            }
            if (!ResourceKeyBindingPolicy::allowsMcpTool($actor, $tool, $arguments)) {
                $this->runs->failStep($run, $stepId, 'RESOURCE_KEY_SCOPE_DENIED', 'API key is bound to a specific resource and cannot execute this step.');
                $this->runs->failRun($run, $stepIndex, 'RESOURCE_KEY_SCOPE_DENIED', 'API key is bound to a specific resource and cannot execute this step.');
                return 'failed';
            }

            $policyRequires = $policy->requiresApproval($tool, $arguments);
            $storedRequires = ((int)($step['requires_approval'] ?? 0)) === 1;
            $executionArgs = $arguments;
            $approvalPublicId = trim((string)($step['approval_public_id'] ?? ''));
            if ($policyRequires || $storedRequires) {
                if ($approvalService === null) {
                    $this->runs->failStep($run, $stepId, 'APPROVAL_UNAVAILABLE', 'Approval service is unavailable.');
                    $this->runs->failRun($run, $stepIndex, 'APPROVAL_UNAVAILABLE', 'Approval service is unavailable.');
                    return 'failed';
                }
                $argumentsHash = $policy->actionArgumentsHash($tool, $arguments);
                if ($approvalPublicId === '') {
                    $reviewers = $this->runs->reviewersForRun($run);
                    if ($reviewers === []) {
                        $this->runs->failStep($run, $stepId, 'AGENT_RUN_REVIEWERS_REQUIRED', 'Approval reviewers are required for this step.');
                        $this->runs->failRun($run, $stepIndex, 'AGENT_RUN_REVIEWERS_REQUIRED', 'Approval reviewers are required for this step.');
                        return 'failed';
                    }
                    $requested = $approvalService->requestActionApproval(
                        $tool,
                        $argumentsHash,
                        [
                            'reviewer_public_ids' => $reviewers,
                            'title' => 'Agent run: ' . mb_substr((string)($run['title'] ?? ''), 0, 180),
                            'comment' => 'Step ' . ($stepIndex + 1) . ' of run ' . (string)($run['public_id'] ?? '') . ' awaits approval before ' . $tool . '.',
                        ],
                        $policy->approvalTtlSeconds(),
                        $actor,
                        $policy->approvalPreview($tool, $arguments),
                        null
                    );
                    if (empty($requested['ok'])) {
                        $code = (string)($requested['code'] ?? 'AGENT_RUN_APPROVAL_REQUEST_FAILED');
                        $this->runs->failStep($run, $stepId, $code, 'Approval request could not be created.');
                        $this->runs->failRun($run, $stepIndex, $code, 'Approval request could not be created.');
                        return 'failed';
                    }
                    $approvalPublicId = (string)($requested['approval']['public_id'] ?? '');
                    if ($approvalPublicId === '') {
                        $this->runs->failStep($run, $stepId, 'AGENT_RUN_APPROVAL_REQUEST_FAILED', 'Approval request did not return an id.');
                        $this->runs->failRun($run, $stepIndex, 'AGENT_RUN_APPROVAL_REQUEST_FAILED', 'Approval request did not return an id.');
                        return 'failed';
                    }
                    $this->runs->setStepWaitingApproval($run, $stepId, $approvalPublicId);
                    $this->runs->updateRunWithClaim($run, [
                        'status' => 'waiting_approval',
                        'claim_token' => null,
                        'lease_expires_at' => null,
                        'current_step' => $stepIndex,
                        'status_message' => 'Waiting for human approval (' . $approvalPublicId . ').',
                    ]);
                    return 'waiting_approval';
                }
                $check = $approvalService->validateActionApproval($approvalPublicId, $tool, $argumentsHash, $actor, null);
                if (!(bool)($check['ok'] ?? false)) {
                    $code = (string)($check['code'] ?? 'APPROVAL_NOT_APPROVED');
                    if ($code === 'APPROVAL_NOT_APPROVED') {
                        $this->runs->updateRunWithClaim($run, [
                            'status' => 'waiting_approval',
                            'claim_token' => null,
                            'lease_expires_at' => null,
                            'current_step' => $stepIndex,
                            'status_message' => 'Waiting for human approval (' . $approvalPublicId . ').',
                        ]);
                        return 'waiting_approval';
                    }
                    $this->runs->failStep($run, $stepId, $code, 'Approval validation failed: ' . $code);
                    $this->runs->failRun($run, $stepIndex, $code, 'Approval validation failed: ' . $code);
                    return 'failed';
                }
                if ($policyRequires) {
                    $executionArgs['approval_public_id'] = $approvalPublicId;
                } else {
                    $consumed = $approvalService->consumeActionApproval($approvalPublicId, $tool, $argumentsHash, $actor, null);
                    if (!(bool)($consumed['ok'] ?? false)) {
                        $code = (string)($consumed['code'] ?? 'APPROVAL_ALREADY_USED');
                        $this->runs->failStep($run, $stepId, $code, 'Approval could not be consumed.');
                        $this->runs->failRun($run, $stepIndex, $code, 'Approval could not be consumed.');
                        return 'failed';
                    }
                }
            }

            if (!$this->runs->startStepAttempt($run, $step)) {
                $this->runs->failRun($run, $stepIndex, 'AGENT_RUN_STEP_CLAIM_FAILED', 'Could not start step attempt.');
                return 'failed';
            }
            if (!$this->runs->updateRunWithClaim($run, [
                'status' => 'running',
                'lease_expires_at' => gmdate('Y-m-d H:i:s', time() + 120),
                'current_step' => $stepIndex,
                'status_message' => 'Running step ' . ($stepIndex + 1) . '/' . max(1, $stepsCount) . ': ' . $tool,
            ])) {
                return 'failed';
            }
            $rowForExecution = $run;
            $rowForExecution['tool'] = $tool;
            $rowForExecution['task_id'] = (string)$step['public_id'];
            $result = $this->taskRunner->executeAsActor($container, $rowForExecution, $actor, $executionArgs);

            if ($this->runs->isCancelRequested($runId)) {
                $this->runs->cancelRunAndSteps($run, $stepIndex, 'Cancelled by actor.');
                return 'cancelled';
            }

            [$ok, $errorCode, $errorMessage, $payload] = $this->interpretToolResult($result);
            if ($ok) {
                $stepOutputs[$stepIndex] = $payload;
            }
            $attempts = (int)($step['attempts'] ?? 0) + 1;
            if ($ok) {
                if (!$this->runs->completeStep($run, $stepId, $payload)) {
                    return $this->unknownOutcome($run, $step);
                }
                continue;
            }
            if (!in_array($tool, ['crm_get_current_user', 'crm_get_agent_updates', 'crm_get_task', 'crm_get_project'], true)
                && !in_array($errorCode, [
                    'VALIDATION_ERROR',
                    'FORBIDDEN',
                    'UNAUTHORIZED',
                    'VERSION_CONFLICT',
                    'ROW_VERSION_CONFLICT',
                    'PRECONDITION_REQUIRED',
                    'RESOURCE_KEY_SCOPE_DENIED',
                    'ROOT_MCP_ACCESS_DENIED',
                ], true)) {
                return $this->unknownOutcome($run, $step);
            }
            $maxAttempts = max(1, (int)($step['max_attempts'] ?? 1));
            if (AgentRunService::isRetryableCode($errorCode) && $attempts < $maxAttempts) {
                $delay = max(0, (int)($step['retry_delay_seconds'] ?? 0));
                $backoff = $delay > 0 ? min(3600, $delay * max(1, $attempts)) : 0;
                $nextAttemptAt = gmdate('Y-m-d H:i:s', time() + $backoff);
                $this->runs->scheduleStepRetry($run, $stepId, $errorCode, $errorMessage, $nextAttemptAt);
                $this->runs->releaseRun($run, $stepIndex, 'pending', 'Retrying step in ' . $backoff . 's (' . $errorCode . ').');
                return 'retried';
            }
            $this->runs->failStep($run, $stepId, $errorCode, $errorMessage);
            $this->runs->failRun($run, $stepIndex, $errorCode, $errorMessage);
            return 'failed';
        }
    }

    /** @param array<string,mixed> $result @return array{0:bool,1:string,2:string,3:array<string,mixed>} */
    private function interpretToolResult(array $result): array
    {
        if (!isset($result['structuredContent']) && !isset($result['content']) && !isset($result['jsonrpc_error'])) {
            return [false, 'INVALID_TOOL_RESPONSE', 'Missing tool result.', []];
        }
        if (isset($result['jsonrpc_error'])) {
            $code = (int)($result['code'] ?? -32603);
            return [false, 'MCP_JSONRPC_' . abs($code), (string)($result['message'] ?? 'MCP protocol error.'), []];
        }
        $structured = is_array($result['structuredContent'] ?? null) ? $result['structuredContent'] : [];
        $isError = !empty($result['isError'])
            || array_key_exists('error', $structured)
            || (array_key_exists('ok', $structured) && $structured['ok'] === false)
            || (array_key_exists('success', $structured) && $structured['success'] === false);
        if (!$isError) {
            return [true, '', '', $structured !== [] ? $structured : ['result' => $result]];
        }
        $codeCandidate = $structured['code'] ?? null;
        if (!is_string($codeCandidate) || preg_match('/\A[A-Z][A-Z0-9_]{2,63}\z/', trim($codeCandidate)) !== 1) {
            $errCandidate = $structured['error'] ?? null;
            $codeCandidate = is_string($errCandidate) && preg_match('/\A[A-Z][A-Z0-9_]{2,63}\z/', trim($errCandidate)) === 1
                ? $errCandidate
                : 'TOOL_ERROR';
        }
        $message = '';
        foreach (['message', 'error'] as $field) {
            if (isset($structured[$field]) && is_string($structured[$field]) && trim($structured[$field]) !== '') {
                $message = trim($structured[$field]);
                break;
            }
        }
        return [false, trim($codeCandidate), $message !== '' ? $message : 'Tool execution failed.', $structured];
    }

    /**
     * Resolve `{{$steps.<index>.<dot.path>}}` placeholders using previously completed step outputs.
     *
     * @param array<string,mixed> $arguments
     * @param array<int,mixed> $stepOutputs
     * @return array<string,mixed>
     */
    public function resolveStepTemplates(array $arguments, array $stepOutputs, bool $strict = true): array
    {
        $resolver = function (mixed $value) use (&$resolver, $stepOutputs, $strict): mixed {
            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    $out[$k] = $resolver($v);
                }
                return $out;
            }
            if (!is_string($value) || !str_contains($value, '{{$steps.')) {
                return $value;
            }
            if (preg_match('/\A\{\{\$steps\.(\d+)\.([A-Za-z0-9_.-]+)\}\}\z/', $value, $m) === 1) {
                return $this->lookupStepValue($stepOutputs, (int)$m[1], $m[2], $value, $strict);
            }
            return (string)preg_replace_callback(
                '/\{\{\$steps\.(\d+)\.([A-Za-z0-9_.-]+)\}\}/',
                function (array $m) use ($stepOutputs, $strict): string {
                    $resolved = $this->lookupStepValue($stepOutputs, (int)$m[1], $m[2], $m[0], $strict);
                    return is_scalar($resolved) ? (string)$resolved : $m[0];
                },
                $value
            );
        };
        /** @var array<string,mixed> */
        return $resolver($arguments);
    }

    /** @param array<int,mixed> $stepOutputs */
    private function lookupStepValue(array $stepOutputs, int $stepIndex, string $dotPath, mixed $fallback, bool $strict = true): mixed
    {
        if (!array_key_exists($stepIndex, $stepOutputs)) {
            if ($strict) {
                throw new \RuntimeException("UNRESOLVED_STEP_REFERENCE: step {$stepIndex} path {$dotPath}");
            }
            return $fallback;
        }
        $current = $stepOutputs[$stepIndex];
        foreach (explode('.', $dotPath) as $segment) {
            if ($segment === '' || !is_array($current) || !array_key_exists($segment, $current)) {
                if ($strict) {
                    throw new \RuntimeException("UNRESOLVED_STEP_REFERENCE: step {$stepIndex} path {$dotPath}");
                }
                return $fallback;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    private function unknownOutcome(array $run, array $step): string
    {
        $message = 'Check the target system before creating a new run. Automatic and manual retries are disabled.';
        $this->runs->failStep($run, (int)$step['id'], 'AGENT_RUN_OUTCOME_UNKNOWN', $message);
        $this->runs->failRun($run, (int)$step['step_index'], 'AGENT_RUN_OUTCOME_UNKNOWN', $message);
        return 'failed';
    }

    /** @param array<string,mixed> $context */
    private function log(Container $container, string $event, array $context): void
    {
        if (!$container->has('logger')) {
            return;
        }
        try {
            $logger = $container->get('logger');
            if (is_object($logger) && method_exists($logger, 'info')) {
                $logger->info($event, $context);
            }
        } catch (Throwable) {
        }
    }
}
