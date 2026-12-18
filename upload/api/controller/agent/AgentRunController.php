<?php
declare(strict_types=1);

namespace Api\Controller\Agent;

use Api\Controller\Common\BaseController;
use Api\Model\Agent\AgentRunRepository;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\AgentRunService;

/**
 * Self-scoped REST API for durable multi-step agent runs.
 */
final class AgentRunController extends BaseController
{
    public function create(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($actor): JsonResponse {
            $input = $this->request()->allInput();
            $data = [];
            foreach (['title', 'steps', 'approval_reviewers'] as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            $result = $this->service()->create($data, $actor);
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $run = $result['run'] ?? null;
            return $this->success(
                'AGENT_RUN_CREATED',
                $this->t('agent_run/messages.created', 'Durable agent run queued'),
                ['run' => $run],
                201,
                ['row_version' => (int)($run['row_version'] ?? 1)]
            );
        });
    }

    public function list(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $filters = [];
        if (isset($input['status']) && is_string($input['status']) && trim($input['status']) !== '') {
            $filters['status'] = $input['status'];
        }
        $limit = isset($input['limit']) && is_numeric($input['limit']) ? max(1, min(100, (int)$input['limit'])) : 20;
        $page = isset($input['page']) && is_numeric($input['page']) ? max(1, (int)$input['page']) : 1;
        $offset = ($page - 1) * $limit;
        $result = $this->service()->list($actor, $filters, $limit, $offset);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $total = (int)($result['total'] ?? 0);
        return $this->success(
            'AGENT_RUN_LIST',
            $this->t('agent_run/messages.list', 'Agent runs loaded'),
            [
                'items' => $result['items'] ?? [],
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
                'page' => $page,
            ],
            200,
            ['pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int)ceil($total / max(1, $limit)),
            ]]
        );
    }

    public function get(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->get((string)($params['public_id'] ?? ''), $actor);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $run = $result['run'] ?? null;
        return $this->success(
            'AGENT_RUN_DETAIL',
            $this->t('agent_run/messages.detail', 'Agent run loaded'),
            ['run' => $run],
            200,
            ['row_version' => (int)($run['row_version'] ?? 1)]
        );
    }

    public function cancel(array $params): JsonResponse
    {
        return $this->mutateRun($params, 'cancel');
    }

    public function retry(array $params): JsonResponse
    {
        return $this->mutateRun($params, 'retry');
    }

    public function tick(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $maxSeconds = isset($input['max_seconds']) && is_numeric($input['max_seconds'])
            ? max(1.0, min(10.0, (float)$input['max_seconds']))
            : 5.0;
        $publicId = (string)($params['public_id'] ?? '');
        /** @var \Api\System\Library\Service\AgentRunRunner $runner */
        $runner = $this->container->get('service.agent_run_runner');
        $result = $runner->runOne($this->container, $publicId, $actor, $maxSeconds);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $run = $result['run'] ?? null;
        return $this->success(
            'AGENT_RUN_TICKED',
            $this->t('agent_run/messages.ticked', 'Agent run tick processed.'),
            [
                'tick_status' => (string)($result['tick_status'] ?? 'processed'),
                'run' => $run,
            ],
            200,
            ['row_version' => (int)($run['row_version'] ?? 1)]
        );
    }

    private function mutateRun(array $params, string $action): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor, $action): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'agent_run');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent_run/messages.version_required', 'The current record version (row_version) is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $publicId = (string)($params['public_id'] ?? '');
            $result = $action === 'cancel'
                ? $this->service()->cancel($publicId, $actor, $rowVersion)
                : $this->service()->retry($publicId, $actor, $rowVersion);
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $run = $result['run'] ?? null;
            return $this->success(
                $action === 'cancel' ? 'AGENT_RUN_CANCELLED' : 'AGENT_RUN_RETRIED',
                $action === 'cancel'
                    ? $this->t('agent_run/messages.cancelled', 'Agent run cancelled')
                    : $this->t('agent_run/messages.retried', 'Agent run queued for retry'),
                ['run' => $run],
                200,
                ['row_version' => (int)($run['row_version'] ?? 1)]
            );
        });
    }

    private function authenticatedActor(): array|JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)($auth['user'] ?? []));
        if (!empty($actor['is_external'])) {
            return $this->error('FORBIDDEN', $this->t('agent_run/messages.access_denied', 'Access denied.'), 403);
        }
        if ((int)($actor['id'] ?? 0) < 1 || (int)($actor['organization_id'] ?? 0) < 1) {
            return $this->error('AGENT_RUN_ACCESS_DENIED', $this->t('agent_run/messages.access_denied', 'Access denied.'), 403);
        }
        return $actor;
    }

    private function service(): AgentRunService
    {
        if ($this->container->has('service.agent_run')) {
            $service = $this->container->get('service.agent_run');
            if ($service instanceof AgentRunService) {
                return $service;
            }
        }
        $pdo = $this->container->get('db.pdo');
        return new AgentRunService(new AgentRunRepository($pdo), $pdo);
    }

    /** @param array<string,mixed> $result */
    private function serviceError(array $result): JsonResponse
    {
        $code = (string)($result['error'] ?? 'AGENT_RUN_FAILED');
        $message = match ($code) {
            'AGENT_RUN_NOT_FOUND' => $this->t('agent_run/messages.not_found', 'Agent run not found.'),
            'AGENT_RUN_ACCESS_DENIED' => $this->t('agent_run/messages.access_denied', 'Access denied.'),
            'AGENT_RUN_VERSION_CONFLICT' => $this->t('agent_run/messages.version_conflict', 'The run was changed by another request. Reload and try again.'),
            'AGENT_RUN_FINALIZED' => $this->t('agent_run/messages.finalized', 'The run is already finalized.'),
            'AGENT_RUN_NOT_RETRYABLE' => $this->t('agent_run/messages.not_retryable', 'Only failed or cancelled runs can be retried.'),
            default => str_starts_with($code, 'INVALID_AGENT_RUN_') || str_starts_with($code, 'AGENT_RUN_') && in_array($code, [
                'AGENT_RUN_UNKNOWN_TOOL', 'AGENT_RUN_TOOL_FORBIDDEN', 'AGENT_RUN_REVIEWERS_REQUIRED',
                'AGENT_RUN_SELF_REVIEW_FORBIDDEN', 'AGENT_RUN_RESERVED_ARGUMENT', 'AGENT_RUN_ARGUMENTS_TOO_LARGE',
            ], true)
                ? $this->t('agent_run/messages.validation_error', 'Validation error.')
                : $this->t('agent_run/messages.operation_failed', 'Agent run operation failed.'),
        };
        $status = match (true) {
            $code === 'AGENT_RUN_NOT_FOUND' => 404,
            $code === 'AGENT_RUN_ACCESS_DENIED' => 403,
            $code === 'AGENT_RUN_VERSION_CONFLICT', $code === 'AGENT_RUN_FINALIZED', $code === 'AGENT_RUN_NOT_RETRYABLE' => 409,
            str_starts_with($code, 'INVALID_AGENT_RUN_') || in_array($code, [
                'AGENT_RUN_UNKNOWN_TOOL', 'AGENT_RUN_TOOL_FORBIDDEN', 'AGENT_RUN_REVIEWERS_REQUIRED',
                'AGENT_RUN_SELF_REVIEW_FORBIDDEN', 'AGENT_RUN_RESERVED_ARGUMENT', 'AGENT_RUN_ARGUMENTS_TOO_LARGE',
            ], true) => 422,
            $code === 'INVALID_AGENT_RUN_ROW_VERSION' => 422,
            default => 400,
        };
        $meta = [];
        if ($code === 'AGENT_RUN_VERSION_CONFLICT' && isset($result['current_row_version'])) {
            $meta['current_row_version'] = (int)$result['current_row_version'];
        }
        return $this->error($code, $message, $status, $status === 422 ? ['run' => [$message]] : [], $meta);
    }
}
