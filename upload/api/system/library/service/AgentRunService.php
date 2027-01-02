<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Agent\AgentRunRepository;
use PDO;
use Throwable;

/**
 * Durable multi-step agent runs with bounded cron execution, retries,
 * cancellation and human approval gates. Tool arguments/results are encrypted
 * at rest with APP_KEY (AES-256-GCM); runs stay owned by the submitting actor
 * and workspace.
 */
final class AgentRunService
{
    private const RESERVED_TOOLS = ['crm_agent_run', 'crm_action_approval'];
    private const MAX_STEPS = 20;
    private const DEFAULT_TTL_SECONDS = 604800;
    private const MAX_RESULT_BYTES = 262144;
    private const RETRYABLE_CODES = [
        'RATE_LIMITED', 'CONCURRENCY_LIMITED', 'CONCURRENCY_UNAVAILABLE', 'TOOL_EXECUTION_FAILED',
        'INTERNAL_ERROR', 'TIMEOUT', 'NETWORK_ERROR', 'TEMPORARILY_UNAVAILABLE', 'SERVICE_UNAVAILABLE',
        'AI_BUSY', 'AI_RATE_LIMITED',
    ];

    private readonly ?string $encryptionKey;
    private readonly int $ttlSeconds;

    public function __construct(
        private readonly AgentRunRepository $repo,
        private readonly PDO $pdo,
        ?string $appKey = null,
        ?int $ttlSeconds = null
    ) {
        if ($appKey === null) {
            $envKey = getenv('APP_KEY');
            $appKey = is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
        } elseif (trim($appKey) === '') {
            $appKey = null;
        }
        $this->encryptionKey = $appKey !== null ? hash('sha256', $appKey, true) : null;
        $rawTtl = $ttlSeconds ?? (int)(getenv('CRM_AGENT_RUN_TTL_SECONDS') ?: self::DEFAULT_TTL_SECONDS);
        $this->ttlSeconds = max(3600, min(2592000, $rawTtl));
    }

    public function available(): bool
    {
        return $this->encryptionKey !== null;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $actor @return array<string,mixed> */
    public function create(array $input, array $actor): array
    {
        if (!$this->available()) {
            return ['error' => 'AGENT_RUN_STORAGE_UNAVAILABLE'];
        }
        $actorId = (int)($actor['id'] ?? 0);
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        if ($actorId <= 0 || $organizationId <= 0 || $actorPublicId === '' || !empty($actor['is_external'])) {
            return ['error' => 'AGENT_RUN_ACCESS_DENIED'];
        }
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 200 || !mb_check_encoding($title, 'UTF-8') || str_contains($title, "\0")) {
            return ['error' => 'INVALID_AGENT_RUN_TITLE'];
        }
        $rawSteps = $input['steps'] ?? null;
        if (!is_array($rawSteps) || !array_is_list($rawSteps) || $rawSteps === [] || count($rawSteps) > self::MAX_STEPS) {
            return ['error' => 'INVALID_AGENT_RUN_STEPS'];
        }
        $reviewers = $this->normalizeReviewers($input['approval_reviewers'] ?? [], $actorPublicId);
        if (isset($reviewers['error'])) {
            return $reviewers;
        }
        $reviewerIds = $reviewers['items'];
        $permissions = require dirname(__DIR__, 3) . '/config/mcp_permissions.php';
        if (!is_array($permissions)) {
            $permissions = [];
        }
        $policy = new McpSafetyPolicyService();
        $steps = [];
        $anyApproval = false;
        foreach ($rawSteps as $index => $raw) {
            if (!is_array($raw)) {
                return ['error' => 'INVALID_AGENT_RUN_STEPS'];
            }
            $tool = trim((string)($raw['tool'] ?? ''));
            if (preg_match('/\A[a-z][a-z0-9_]{1,127}\z/', $tool) !== 1 || !isset($permissions[$tool])) {
                return ['error' => 'AGENT_RUN_UNKNOWN_TOOL'];
            }
            if (in_array($tool, self::RESERVED_TOOLS, true)) {
                return ['error' => 'AGENT_RUN_TOOL_FORBIDDEN'];
            }
            if (!empty($permissions[$tool]['root_only']) && empty($actor['is_root'])) {
                return ['error' => 'AGENT_RUN_TOOL_FORBIDDEN'];
            }
            $arguments = $raw['arguments'] ?? [];
            if ($arguments instanceof \stdClass) {
                $arguments = (array)$arguments;
            }
            if (!is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
                return ['error' => 'INVALID_AGENT_RUN_ARGUMENTS'];
            }
            if (array_key_exists('approval_public_id', $arguments) || array_key_exists('dry_run', $arguments)) {
                return ['error' => 'AGENT_RUN_RESERVED_ARGUMENT'];
            }
            $argumentsJson = json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($argumentsJson) || strlen($argumentsJson) > 32768) {
                return ['error' => 'AGENT_RUN_ARGUMENTS_TOO_LARGE'];
            }
            $stepTitle = array_key_exists('title', $raw) && $raw['title'] !== null ? trim((string)$raw['title']) : null;
            if ($stepTitle !== null && ($stepTitle === '' || mb_strlen($stepTitle, 'UTF-8') > 200 || str_contains($stepTitle, "\0"))) {
                return ['error' => 'INVALID_AGENT_RUN_STEP_TITLE'];
            }
            $maxAttempts = array_key_exists('max_attempts', $raw) ? (int)$raw['max_attempts'] : 3;
            $maxAttempts = max(1, min(10, $maxAttempts));
            $retryDelay = array_key_exists('retry_delay_seconds', $raw) ? (int)$raw['retry_delay_seconds'] : 30;
            $retryDelay = max(0, min(3600, $retryDelay));
            $explicitApproval = array_key_exists('requires_approval', $raw)
                ? filter_var($raw['requires_approval'], FILTER_VALIDATE_BOOLEAN)
                : false;
            $needsApproval = $explicitApproval || $policy->requiresApproval($tool, $arguments);
            if ($needsApproval) {
                $anyApproval = true;
            }
            $action = is_string($arguments['action'] ?? null) ? mb_substr(trim($arguments['action']), 0, 64) : null;
            if ($action === '') {
                $action = null;
            }
            $steps[] = [
                'step_index' => $index,
                'title' => $stepTitle !== null ? mb_substr($stepTitle, 0, 200) : null,
                'tool' => $tool,
                'action' => $action,
                'arguments' => $arguments,
                'max_attempts' => $maxAttempts,
                'retry_delay_seconds' => $retryDelay,
                'requires_approval' => $needsApproval ? 1 : 0,
            ];
        }
        if ($anyApproval && $reviewerIds === []) {
            return ['error' => 'AGENT_RUN_REVIEWERS_REQUIRED'];
        }
        $credentialPolicy = ['scope_restricted' => (bool)($actor['scope_restricted'] ?? false)];
        if ($credentialPolicy['scope_restricted'] && is_array($actor['permission_codes'] ?? null)) {
            $credentialPolicy['permission_codes'] = array_values(array_map('strval', $actor['permission_codes']));
        }
        $credentialPublicId = trim((string)($actor['api_key_public_id'] ?? ''));
        if ($credentialPublicId !== '') {
            $credentialPolicy['credential_public_id'] = $credentialPublicId;
        }
        $encryptedCredential = $credentialPolicy !== ['scope_restricted' => false]
            ? $this->encrypt($credentialPolicy)
            : null;
        if ($credentialPolicy !== ['scope_restricted' => false] && $encryptedCredential === null) {
            return ['error' => 'AGENT_RUN_STORAGE_UNAVAILABLE'];
        }
        $now = gmdate('Y-m-d H:i:s');
        $publicId = 'agr_' . bin2hex(random_bytes(12));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $this->ttlSeconds);
        $organizationPublicId = trim((string)($actor['organization_public_id'] ?? ''));
        try {
            $ownTransaction = !$this->pdo->inTransaction();
            if ($ownTransaction) {
                $this->pdo->beginTransaction();
            }
            $runId = $this->repo->insertRun([
                'public_id' => $publicId,
                'organization_id' => $organizationId,
                'organization_public_id' => $organizationPublicId !== '' ? $organizationPublicId : null,
                'actor_user_id' => $actorId,
                'actor_public_id' => $actorPublicId,
                'title' => $title,
                'total_steps' => count($steps),
                'approval_reviewers_json' => $reviewerIds !== [] ? json_encode($reviewerIds, JSON_UNESCAPED_SLASHES) : null,
                'credential_payload' => $encryptedCredential,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($steps as $step) {
                $encryptedArgs = $this->encrypt($step['arguments']);
                if ($encryptedArgs === null) {
                    throw new \RuntimeException('AGENT_RUN_ENCRYPT_FAILED');
                }
                $this->repo->insertStep([
                    'public_id' => 'ags_' . bin2hex(random_bytes(12)),
                    'run_id' => $runId,
                    'run_public_id' => $publicId,
                    'organization_id' => $organizationId,
                    'step_index' => $step['step_index'],
                    'title' => $step['title'],
                    'tool' => $step['tool'],
                    'action' => $step['action'],
                    'arguments_payload' => $encryptedArgs,
                    'max_attempts' => $step['max_attempts'],
                    'retry_delay_seconds' => $step['retry_delay_seconds'],
                    'requires_approval' => $step['requires_approval'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable) {
            if (isset($ownTransaction) && $ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['error' => 'AGENT_RUN_CREATE_FAILED'];
        }
        $run = $this->repo->findRunById($runId);
        return ['run' => $this->formatRun($run ?? [], $this->repo->listSteps($runId), true)];
    }

    /** @return array<string,mixed> */
    public function get(string $publicId, array $actor): array
    {
        $resolved = $this->resolveOwnedRun($publicId, $actor);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $run = $resolved['run'];
        return ['run' => $this->formatRun($run, $this->repo->listSteps((int)$run['id']), true)];
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function list(array $actor, array $filters = [], int $limit = 20, int $offset = 0): array
    {
        $ctx = $this->actorContext($actor);
        if ($ctx === null) {
            return ['error' => 'AGENT_RUN_ACCESS_DENIED'];
        }
        $organizationId = $ctx['is_root'] && $ctx['organization_id'] <= 0 ? null : $ctx['organization_id'];
        $actorUserId = $ctx['is_root'] ? null : $ctx['actor_id'];
        if (!$ctx['is_root'] && $organizationId <= 0) {
            return ['items' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        }
        $filters['status'] = in_array(trim((string)($filters['status'] ?? '')), ['pending', 'running', 'waiting_approval', 'completed', 'failed', 'cancelled'], true)
            ? trim((string)$filters['status'])
            : '';
        $limit = max(1, min(100, $limit));
        $offset = max(0, min(100000, $offset));
        $result = $this->repo->listRuns($organizationId, $actorUserId, $filters, $limit, $offset);
        $items = [];
        foreach ($result['items'] as $run) {
            if ($this->canReadCredential($run, $actor)) {
                $items[] = $this->formatRun($run, null, false);
            }
        }
        return ['items' => $items, 'total' => $result['total'], 'limit' => $limit, 'offset' => $offset];
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function cancel(string $publicId, array $actor, int $expectedRowVersion): array
    {
        $resolved = $this->resolveOwnedRun($publicId, $actor);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_AGENT_RUN_ROW_VERSION'];
        }
        $run = $resolved['run'];
        $status = (string)$run['status'];
        if ($status === 'cancelled') {
            return ['run' => $this->formatRun($run, $this->repo->listSteps((int)$run['id']), true)];
        }
        if (in_array($status, ['completed', 'failed'], true)) {
            return ['error' => 'AGENT_RUN_FINALIZED'];
        }
        $now = gmdate('Y-m-d H:i:s');
        $updated = $this->repo->updateRunWithVersion((int)$run['id'], $expectedRowVersion, [
            'status' => 'cancelled',
            'cancel_requested' => 1,
            'claim_token' => null,
            'lease_expires_at' => null,
            'status_message' => 'Cancelled by actor.',
            'finished_at' => $now,
        ]);
        if (!$updated) {
            $current = $this->repo->findRunById((int)$run['id']);
            if ($current !== null && (string)$current['status'] === 'cancelled') {
                return ['run' => $this->formatRun($current, $this->repo->listSteps((int)$run['id']), true)];
            }
            return ['error' => 'AGENT_RUN_VERSION_CONFLICT', 'current_row_version' => (int)($current['row_version'] ?? 0)];
        }
        $this->repo->cancelOpenSteps((int)$run['id'], null, $now);
        $current = $this->repo->findRunById((int)$run['id']);
        return ['run' => $this->formatRun($current ?? [], $this->repo->listSteps((int)$run['id']), true)];
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function retry(string $publicId, array $actor, int $expectedRowVersion): array
    {
        $resolved = $this->resolveOwnedRun($publicId, $actor);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_AGENT_RUN_ROW_VERSION'];
        }
        $run = $resolved['run'];
        if (!in_array((string)$run['status'], ['failed', 'cancelled'], true)) {
            return ['error' => 'AGENT_RUN_NOT_RETRYABLE'];
        }
        $now = gmdate('Y-m-d H:i:s');
        if ($run['last_error_code'] === 'AGENT_RUN_OUTCOME_UNKNOWN') {
            return ['error' => 'AGENT_RUN_NOT_RETRYABLE'];
        }
        foreach ($this->repo->listSteps((int)$run['id']) as $step) {
            if ($step['status'] === 'running' || $step['error_code'] === 'AGENT_RUN_OUTCOME_UNKNOWN') {
                return ['error' => 'AGENT_RUN_NOT_RETRYABLE'];
            }
        }
        $prepared = $this->repo->prepareRetry((int)$run['id'], $expectedRowVersion, $now);
        if ($prepared['run'] === null) {
            $current = $this->repo->findRunById((int)$run['id']);
            return ['error' => 'AGENT_RUN_VERSION_CONFLICT', 'current_row_version' => (int)($current['row_version'] ?? 0)];
        }
        return ['run' => $this->formatRun($prepared['run'], $prepared['steps'], true)];
    }

    /** @return array<string,mixed>|null */
    public function claimNextRun(): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        $stale = gmdate('Y-m-d H:i:s', time() - 120);
        $leaseUntil = gmdate('Y-m-d H:i:s', time() + 120);
        return $this->repo->claimNextRun($now, $stale, $leaseUntil);
    }

    /** @return array<string,mixed>|null */
    public function claimRunByPublicId(string $publicId, array $actor, int $leaseSeconds = 30): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        $leaseUntil = gmdate('Y-m-d H:i:s', time() + max(10, min(120, $leaseSeconds)));
        $isRoot = !empty($actor['is_root']);
        return $this->repo->claimRunByPublicId(
            trim($publicId),
            (int)($actor['organization_id'] ?? 0),
            (int)($actor['id'] ?? 0),
            $isRoot,
            $now,
            $leaseUntil
        );
    }

    public function decodeArguments(array $step): ?array
    {
        $decoded = $this->decrypt((string)($step['arguments_payload'] ?? ''));
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Rehydrate decoded outputs of already-completed steps so {{$steps.N.*}}
     * templates keep resolving across cron ticks, approval pauses and retries (A12).
     *
     * @return array<int,mixed>
     */
    public function completedStepOutputs(int $runId): array
    {
        $outputs = [];
        foreach ($this->repo->listSteps($runId) as $step) {
            if (($step['status'] ?? '') !== 'completed') {
                continue;
            }
            $payload = (string)($step['result_payload'] ?? '');
            if ($payload === '') {
                continue;
            }
            $decoded = $this->decrypt($payload);
            if ($decoded !== null) {
                $outputs[(int)$step['step_index']] = $decoded;
            }
        }
        return $outputs;
    }

    /** @return list<string> */
    public function reviewersForRun(array $run): array
    {
        $raw = (string)($run['approval_reviewers_json'] ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded), static fn(string $v): bool => $v !== '')) : [];
    }

    /** @phpstan-impure */
    public function isCancelRequested(int $runId): bool
    {
        return $this->repo->isCancelRequested($runId);
    }

    public function findNextOpenStep(int $runId): ?array
    {
        return $this->repo->findNextOpenStep($runId);
    }

    public function startStepAttempt(array $run, array $step): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->repo->updateClaimedStep($run, (int)$step['id'], [
            'status' => 'running',
            'attempts' => (int)($step['attempts'] ?? 0) + 1,
            'started_at' => ($step['started_at'] ?? null) ?: $now,
            'error_code' => null,
            'error_message' => null,
            'next_attempt_at' => null,
        ], (int)$step['row_version']);
    }

    public function completeStep(array $run, int $stepId, array $result): bool
    {
        $payload = $result;
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || strlen($encoded) > self::MAX_RESULT_BYTES) {
            $payload = ['truncated' => true, 'message' => 'Tool result exceeded the storage limit.'];
        }
        $encrypted = $this->encrypt($payload);
        if ($encrypted === null) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->repo->updateClaimedStep($run, $stepId, [
            'status' => 'completed',
            'result_payload' => $encrypted,
            'error_code' => null,
            'error_message' => null,
            'finished_at' => $now,
            'next_attempt_at' => null,
        ]);
    }

    public function scheduleStepRetry(array $run, int $stepId, string $errorCode, string $message, string $nextAttemptAt): bool
    {
        return $this->repo->updateClaimedStep($run, $stepId, [
            'status' => 'pending',
            'error_code' => mb_substr($errorCode, 0, 64),
            'error_message' => mb_substr($message, 0, 255),
            'next_attempt_at' => $nextAttemptAt,
        ]);
    }

    public function failStep(array $run, int $stepId, string $errorCode, string $message): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->repo->updateClaimedStep($run, $stepId, [
            'status' => 'failed',
            'error_code' => mb_substr($errorCode, 0, 64),
            'error_message' => mb_substr($message, 0, 255),
            'finished_at' => $now,
            'next_attempt_at' => null,
        ]);
    }

    public function setStepWaitingApproval(array $run, int $stepId, string $approvalPublicId): bool
    {
        return $this->repo->updateClaimedStep($run, $stepId, [
            'status' => 'waiting_approval',
            'approval_public_id' => $approvalPublicId,
            'next_attempt_at' => null,
        ]);
    }

    /** @param array<string,mixed> $fields */
    public function updateRunWithClaim(array $run, array $fields): bool
    {
        return $this->repo->updateRunWithClaim((int)$run['id'], (string)($run['claim_token'] ?? ''), $fields);
    }

    public function releaseRun(array $run, int $currentStep, string $status, string $message): bool
    {
        return $this->repo->updateRunWithClaim((int)$run['id'], (string)($run['claim_token'] ?? ''), [
            'status' => $status,
            'claim_token' => null,
            'lease_expires_at' => null,
            'current_step' => $currentStep,
            'status_message' => mb_substr($message, 0, 255),
        ]);
    }

    public function cancelRunAndSteps(array $run, int $currentStep, string $message): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        $ok = $this->repo->updateRunWithClaim((int)$run['id'], (string)($run['claim_token'] ?? ''), [
            'status' => 'cancelled',
            'cancel_requested' => 1,
            'claim_token' => null,
            'lease_expires_at' => null,
            'current_step' => $currentStep,
            'status_message' => mb_substr($message, 0, 255),
            'finished_at' => $now,
        ]);
        if ($ok) {
            $this->repo->cancelOpenSteps((int)$run['id'], null, $now);
        }
        return $ok;
    }

    public function completeRun(array $run, int $totalSteps): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->repo->updateRunWithClaim((int)$run['id'], (string)($run['claim_token'] ?? ''), [
            'status' => 'completed',
            'claim_token' => null,
            'lease_expires_at' => null,
            'current_step' => $totalSteps,
            'status_message' => 'Completed.',
            'finished_at' => $now,
            'last_error_code' => null,
            'last_error' => null,
        ]);
    }

    public function failRun(array $run, int $currentStep, string $errorCode, string $message): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->repo->updateRunWithClaim((int)$run['id'], (string)($run['claim_token'] ?? ''), [
            'status' => 'failed',
            'claim_token' => null,
            'lease_expires_at' => null,
            'current_step' => $currentStep,
            'status_message' => mb_substr($message, 0, 255),
            'last_error_code' => mb_substr($errorCode, 0, 64),
            'last_error' => mb_substr($message, 0, 255),
            'finished_at' => $now,
        ]);
    }

    public static function isRetryableCode(string $code): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }
        if (in_array($normalized, self::RETRYABLE_CODES, true)) {
            return true;
        }
        return str_contains($normalized, 'TIMEOUT')
            || str_contains($normalized, 'RATE_LIMIT')
            || str_contains($normalized, 'UNAVAILABLE')
            || str_contains($normalized, 'EXHAUSTED');
    }

    public function pruneExpired(): int
    {
        return $this->repo->pruneExpired(gmdate('Y-m-d H:i:s'));
    }

    /** @return array{is_root:bool,actor_id:int,organization_id:int}|null */
    private function actorContext(array $actor): ?array
    {
        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0 || !empty($actor['is_external'])) {
            return null;
        }
        return [
            'is_root' => (bool)($actor['is_root'] ?? false),
            'actor_id' => $actorId,
            'organization_id' => (int)($actor['organization_id'] ?? 0),
        ];
    }

    /** @return array{run:array<string,mixed>}|array{error:string} */
    private function resolveOwnedRun(string $publicId, array $actor): array
    {
        $ctx = $this->actorContext($actor);
        if ($ctx === null || preg_match('/\Aagr_[A-Za-z0-9]{1,60}\z/', $publicId) !== 1) {
            return ['error' => 'AGENT_RUN_NOT_FOUND'];
        }
        $orgId = $ctx['is_root'] && $ctx['organization_id'] <= 0 ? null : $ctx['organization_id'];
        if (!$ctx['is_root'] && $orgId <= 0) {
            return ['error' => 'AGENT_RUN_NOT_FOUND'];
        }
        $run = $this->repo->findRunByPublicId($publicId, $orgId);
        if ($run === null) {
            return ['error' => 'AGENT_RUN_NOT_FOUND'];
        }
        if (!$ctx['is_root'] && (int)$run['actor_user_id'] !== $ctx['actor_id']) {
            return ['error' => 'AGENT_RUN_NOT_FOUND'];
        }
        if (!$this->canReadCredential($run, $actor)) {
            return ['error' => 'AGENT_RUN_NOT_FOUND'];
        }
        return ['run' => $run];
    }

    private function canReadCredential(array $run, array $actor): bool
    {
        $id = trim((string)($actor['api_key_public_id'] ?? ''));
        if ($id === '') {
            return empty($actor['scope_restricted']);
        }
        $policy = $this->decrypt((string)($run['credential_payload'] ?? ''));
        if (!is_array($policy) || ($policy['credential_public_id'] ?? '') !== $id) {
            return false;
        }
        return empty($actor['scope_restricted']) || (!empty($policy['scope_restricted'])
            && !array_diff($policy['permission_codes'] ?? [], $actor['permission_codes'] ?? []));
    }

    /** @return array{items:list<string>}|array{error:string} */
    private function normalizeReviewers(mixed $value, string $actorPublicId): array
    {
        if ($value === null || $value === []) {
            return ['items' => []];
        }
        if (!is_array($value) || !array_is_list($value)) {
            return ['error' => 'INVALID_AGENT_RUN_REVIEWERS'];
        }
        $items = [];
        foreach (array_slice($value, 0, 20) as $reviewer) {
            if (!is_string($reviewer) || preg_match('/\Ausr_[A-Za-z0-9]{1,60}\z/', trim($reviewer)) !== 1) {
                return ['error' => 'INVALID_AGENT_RUN_REVIEWERS'];
            }
            $reviewer = trim($reviewer);
            if ($reviewer === $actorPublicId) {
                return ['error' => 'AGENT_RUN_SELF_REVIEW_FORBIDDEN'];
            }
            if (!in_array($reviewer, $items, true)) {
                $items[] = $reviewer;
            }
        }
        return ['items' => $items];
    }

    /**
     * @param array<string,mixed> $run
     * @param list<array<string,mixed>>|null $steps
     * @return array<string,mixed>
     */
    private function formatRun(array $run, ?array $steps = null, bool $includeResults = false): array
    {
        $formatted = [
            'public_id' => (string)($run['public_id'] ?? ''),
            'title' => (string)($run['title'] ?? ''),
            'status' => (string)($run['status'] ?? 'pending'),
            'current_step' => (int)($run['current_step'] ?? 0),
            'total_steps' => (int)($run['total_steps'] ?? 0),
            'cancel_requested' => ((int)($run['cancel_requested'] ?? 0)) === 1,
            'attempts' => (int)($run['attempts'] ?? 0),
            'row_version' => (int)($run['row_version'] ?? 1),
            'status_message' => ($run['status_message'] ?? null) !== null ? (string)$run['status_message'] : null,
            'last_error_code' => ($run['last_error_code'] ?? null) !== null ? (string)$run['last_error_code'] : null,
            'last_error' => ($run['last_error'] ?? null) !== null ? (string)$run['last_error'] : null,
            'approval_reviewers' => $this->reviewersForRun($run),
            'created_at' => (string)($run['created_at'] ?? ''),
            'updated_at' => (string)($run['updated_at'] ?? ''),
            'started_at' => ($run['started_at'] ?? null) !== null ? (string)$run['started_at'] : null,
            'finished_at' => ($run['finished_at'] ?? null) !== null ? (string)$run['finished_at'] : null,
            'expires_at' => ($run['expires_at'] ?? null) !== null ? (string)$run['expires_at'] : null,
        ];
        if ($steps !== null) {
            $formatted['steps'] = [];
            foreach ($steps as $step) {
                $item = [
                    'public_id' => (string)($step['public_id'] ?? ''),
                    'step_index' => (int)($step['step_index'] ?? 0),
                    'title' => ($step['title'] ?? null) !== null ? (string)$step['title'] : null,
                    'tool' => (string)($step['tool'] ?? ''),
                    'action' => ($step['action'] ?? null) !== null ? (string)$step['action'] : null,
                    'status' => (string)($step['status'] ?? 'pending'),
                    'attempts' => (int)($step['attempts'] ?? 0),
                    'max_attempts' => (int)($step['max_attempts'] ?? 1),
                    'retry_delay_seconds' => (int)($step['retry_delay_seconds'] ?? 0),
                    'requires_approval' => ((int)($step['requires_approval'] ?? 0)) === 1,
                    'approval_public_id' => ($step['approval_public_id'] ?? null) !== null ? (string)$step['approval_public_id'] : null,
                    'next_attempt_at' => ($step['next_attempt_at'] ?? null) !== null ? (string)$step['next_attempt_at'] : null,
                    'started_at' => ($step['started_at'] ?? null) !== null ? (string)$step['started_at'] : null,
                    'finished_at' => ($step['finished_at'] ?? null) !== null ? (string)$step['finished_at'] : null,
                    'error' => ($step['error_code'] ?? null) !== null ? [
                        'code' => (string)$step['error_code'],
                        'message' => (string)($step['error_message'] ?? ''),
                    ] : null,
                    'row_version' => (int)($step['row_version'] ?? 1),
                ];
                if ($includeResults && !empty($step['result_payload'])) {
                    $decoded = $this->decrypt((string)$step['result_payload']);
                    $item['result'] = is_array($decoded) ? $decoded : null;
                } elseif (array_key_exists('result_payload', $step)) {
                    $item['has_result'] = !empty($step['result_payload']);
                }
                $formatted['steps'][] = $item;
            }
        }
        return $formatted;
    }

    private function encrypt(mixed $value): ?string
    {
        if ($this->encryptionKey === null) {
            return null;
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return null;
        }
        try {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($json, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if (!is_string($cipher)) {
                return null;
            }
            return (string)json_encode([
                'v' => 1,
                'iv' => base64_encode($iv),
                'tag' => base64_encode($tag),
                'data' => base64_encode($cipher),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function decrypt(string $payload): mixed
    {
        if ($payload === '' || $this->encryptionKey === null) {
            return null;
        }
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || ($decoded['v'] ?? 0) !== 1) {
            return null;
        }
        try {
            $iv = base64_decode((string)($decoded['iv'] ?? ''), true);
            $tag = base64_decode((string)($decoded['tag'] ?? ''), true);
            $data = base64_decode((string)($decoded['data'] ?? ''), true);
            if ($iv === false || $tag === false || $data === false) {
                return null;
            }
            $plain = openssl_decrypt($data, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag);
            if (!is_string($plain)) {
                return null;
            }
            return json_decode($plain, true);
        } catch (Throwable) {
            return null;
        }
    }
}
