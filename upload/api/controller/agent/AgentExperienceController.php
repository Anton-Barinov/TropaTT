<?php
declare(strict_types=1);

namespace Api\Controller\Agent;

use Api\Controller\Common\BaseController;
use Api\Model\Agent\AgentExperienceRepository;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\AgentExperienceService;

/**
 * Self-scoped REST API for structured agent experience episodes.
 *
 * Every endpoint is isolated to the authenticated user and active workspace
 * by AgentExperienceService; external client-portal users are rejected.
 */
final class AgentExperienceController extends BaseController
{
    private const MUTABLE_FIELDS = [
        'context_type', 'transfer_key', 'outcome', 'confidence',
        'situation', 'action_taken', 'expected_result', 'actual_result',
        'lesson', 'tags', 'project_public_id', 'task_public_id', 'metadata',
    ];

    public function overview(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->overview((int)$actor['organization_id'], (int)$actor['id']);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'AGENT_EXPERIENCE_OVERVIEW',
            $this->t('agent/messages.overview', 'Experience overview loaded'),
            ['overview' => $result]
        );
    }

    public function list(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $filters = [];
        foreach (['query', 'search_mode', 'transfer_key', 'outcome', 'context_type', 'tag', 'project_public_id', 'task_public_id'] as $field) {
            if (isset($input[$field]) && is_string($input[$field]) && trim($input[$field]) !== '') {
                $filters[$field] = $input[$field];
            }
        }
        if (array_key_exists('semantic', $input)) {
            $filters['semantic'] = $input['semantic'];
        }
        if (!empty($input['include_superseded'])) {
            $filters['include_superseded'] = true;
        }
        $limit = isset($input['limit']) && is_numeric($input['limit'])
            ? max(1, min(100, (int)$input['limit']))
            : 20;
        $page = isset($input['page']) && is_numeric($input['page']) ? max(1, (int)$input['page']) : 1;
        $offset = ($page - 1) * $limit;
        $result = $this->service()->search((int)$actor['organization_id'], (int)$actor['id'], $filters, $limit, $offset);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $total = (int)($result['total'] ?? 0);
        return $this->success(
            'AGENT_EXPERIENCE_LIST',
            $this->t('agent/messages.list', 'Experience episodes loaded'),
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
        $episode = $this->service()->get(
            (int)$actor['organization_id'],
            (int)$actor['id'],
            (string)($params['public_id'] ?? '')
        );
        if ($episode === null) {
            return $this->serviceError(['error' => 'EXPERIENCE_NOT_FOUND']);
        }
        return $this->success(
            'AGENT_EXPERIENCE_DETAIL',
            $this->t('agent/messages.detail', 'Experience episode loaded'),
            ['episode' => $episode],
            200,
            ['row_version' => (int)($episode['row_version'] ?? 1)]
        );
    }

    public function create(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($actor): JsonResponse {
            $input = $this->request()->allInput();
            $data = [];
            foreach (self::MUTABLE_FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            $linkError = $this->validateEntityLinks($data, $actor);
            if ($linkError !== null) {
                return $linkError;
            }
            $result = $this->service()->record((int)$actor['organization_id'], (int)$actor['id'], $data);
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $episode = $result['episode'] ?? null;
            return $this->success(
                'AGENT_EXPERIENCE_CREATED',
                $this->t('agent/messages.created', 'Experience episode recorded'),
                ['episode' => $episode, 'possible_duplicates' => $result['possible_duplicates'] ?? []],
                201,
                ['row_version' => (int)($episode['row_version'] ?? 1)]
            );
        });
    }

    public function update(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'experience');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $data = [];
            foreach (self::MUTABLE_FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            if ($data === []) {
                $message = $this->t('agent/messages.validation_error', 'Validation error.');
                return $this->error('EXPERIENCE_VALIDATION_ERROR', $message, 422, ['fields' => [$message]]);
            }
            $linkError = $this->validateEntityLinks($data, $actor);
            if ($linkError !== null) {
                return $linkError;
            }
            $result = $this->service()->update(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                (string)($params['public_id'] ?? ''),
                $rowVersion,
                $data
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $episode = $result['episode'] ?? null;
            return $this->success(
                'AGENT_EXPERIENCE_UPDATED',
                $this->t('agent/messages.updated', 'Experience episode updated'),
                ['episode' => $episode],
                200,
                ['row_version' => (int)($episode['row_version'] ?? 1)]
            );
        });
    }

    public function feedback(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'experience');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $appliedRaw = array_key_exists('applied', $input) ? $input['applied'] : null;
            if (is_bool($appliedRaw)) {
                $applied = $appliedRaw;
            } elseif ($appliedRaw === 1 || $appliedRaw === '1') {
                $applied = true;
            } elseif ($appliedRaw === 0 || $appliedRaw === '0') {
                $applied = false;
            } else {
                $message = $this->t('agent/messages.applied_required', 'applied must be true or false.');
                return $this->error('EXPERIENCE_VALIDATION_ERROR', $this->t('agent/messages.validation_error', 'Validation error.'), 422, [
                    'applied' => [$message],
                ]);
            }
            $note = null;
            if (array_key_exists('note', $input) && $input['note'] !== null) {
                if (!is_string($input['note'])) {
                    $message = $this->t('agent/messages.validation_error', 'Validation error.');
                    return $this->error('EXPERIENCE_VALIDATION_ERROR', $message, 422, ['note' => [$message]]);
                }
                $note = $input['note'];
            }
            $result = $this->service()->feedback(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                (string)($params['public_id'] ?? ''),
                $rowVersion,
                $applied,
                $note
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $episode = $result['episode'] ?? null;
            return $this->success(
                'AGENT_EXPERIENCE_FEEDBACK_UPDATED',
                $this->t('agent/messages.feedback_updated', 'Applicability feedback saved'),
                ['episode' => $episode],
                200,
                ['row_version' => (int)($episode['row_version'] ?? 1)]
            );
        });
    }

    public function duplicates(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $threshold = isset($input['threshold']) && is_numeric($input['threshold']) ? (float)$input['threshold'] : 0.65;
        $result = $this->service()->duplicates((int)$actor['organization_id'], (int)$actor['id'], $threshold);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'AGENT_EXPERIENCE_DUPLICATES',
            $this->t('agent/messages.duplicates', 'Experience duplicate candidates loaded'),
            $result
        );
    }

    public function merge(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'experience');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $duplicateId = trim((string)($input['duplicate_public_id'] ?? ''));
            if ($duplicateId === '') {
                $message = $this->t('agent/messages.validation_error', 'Validation error.');
                return $this->error('EXPERIENCE_VALIDATION_ERROR', $message, 422, ['duplicate_public_id' => [$message]]);
            }
            $note = array_key_exists('note', $input) && $input['note'] !== null ? (string)$input['note'] : null;
            $result = $this->service()->merge(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                (string)($params['public_id'] ?? ''),
                $duplicateId,
                $rowVersion,
                $note
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            return $this->success(
                'AGENT_EXPERIENCE_MERGED',
                $this->t('agent/messages.merged', 'Experience duplicate merged'),
                $result
            );
        });
    }

    public function delete(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $deleted = $this->service()->delete(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                (string)($params['public_id'] ?? '')
            );
            if (!$deleted) {
                return $this->serviceError(['error' => 'EXPERIENCE_NOT_FOUND']);
            }
            return $this->success(
                'AGENT_EXPERIENCE_DELETED',
                $this->t('agent/messages.deleted', 'Experience episode deleted'),
                ['deleted' => true]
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
            return $this->error(
                'FORBIDDEN',
                $this->t('agent/messages.access_denied', 'Access denied.'),
                403,
                ['access' => [$this->t('agent/messages.access_denied', 'Access denied.')]]
            );
        }
        if ((int)($actor['id'] ?? 0) < 1 || (int)($actor['organization_id'] ?? 0) < 1) {
            return $this->error(
                'EXPERIENCE_ACCESS_DENIED',
                $this->t('agent/messages.access_denied', 'Access denied.'),
                403,
                ['workspace' => [$this->t('agent/messages.access_denied', 'Access denied.')]]
            );
        }
        return $actor;
    }

    private function service(): AgentExperienceService
    {
        if ($this->container->has('service.agent_experience')) {
            $service = $this->container->get('service.agent_experience');
            if ($service instanceof AgentExperienceService) {
                return $service;
            }
        }
        return new AgentExperienceService(
            new AgentExperienceRepository($this->container->get('db.pdo')),
            $this->container->get('logger') instanceof JsonLogger
                ? $this->container->get('logger')
                : new JsonLogger([]),
            $this->request()->requestId
        );
    }

    /** @param array<string,mixed> $data @param array<string,mixed> $actor */
    private function validateEntityLinks(array $data, array $actor): ?JsonResponse
    {
        $checks = [
            'project_public_id' => ['prj', 'project', 'project.manage', 'project.view'],
            'task_public_id' => ['tsk', 'task', 'task.manage', 'task.view'],
        ];
        foreach ($checks as $field => [$prefix, $entity, $managePermission, $viewPermission]) {
            if (!array_key_exists($field, $data) || !is_string($data[$field]) || trim($data[$field]) === '') {
                continue;
            }
            $id = trim($data[$field]);
            if (preg_match('/\A' . $prefix . '_[A-Za-z0-9]{1,60}\z/', $id) !== 1) {
                continue;
            }
            $accessible = false;
            try {
                $authz = $this->container->has('service.authz') ? $this->container->get('service.authz') : null;
                $allowedByPermission = !empty($actor['is_root'])
                    || ($authz !== null && method_exists($authz, 'hasAnyPermissions')
                        && $authz->hasAnyPermissions($actor, [$managePermission, $viewPermission]));
                if ($allowedByPermission && $entity === 'project' && $this->container->has('service.project')) {
                    $project = $this->container->get('service.project')->get($id, $actor);
                    $accessible = is_array($project) && $project !== [];
                } elseif ($allowedByPermission && $entity === 'task' && $this->container->has('service.task')) {
                    $task = $this->container->get('service.task')->get($id, $actor);
                    $accessible = is_array($task) && $task !== [];
                }
            } catch (\Throwable) {
                $accessible = false;
            }
            if (!$accessible) {
                $message = $this->t('agent/messages.entity_not_found', 'Linked CRM entity was not found or access is denied.');
                return $this->error('EXPERIENCE_ENTITY_NOT_FOUND', $message, 422, [$field => [$message]]);
            }
        }
        return null;
    }

    /** @param array<string,mixed> $result */
    private function serviceError(array $result): JsonResponse
    {
        $code = (string)($result['error'] ?? 'EXPERIENCE_FAILED');
        $message = match ($code) {
            'EXPERIENCE_NOT_FOUND' => $this->t('agent/messages.not_found', 'Experience episode not found.'),
            'EXPERIENCE_ACCESS_DENIED' => $this->t('agent/messages.access_denied', 'Access denied.'),
            'EXPERIENCE_VERSION_CONFLICT' => $this->t('agent/messages.version_conflict', 'The episode was changed by another request. Reload and try again.'),
            'EXPERIENCE_ALREADY_SUPERSEDED' => $this->t('agent/messages.already_superseded', 'The episode was already superseded by a canonical episode.'),
            'EXPERIENCE_SUPERSEDED_TARGET' => $this->t('agent/messages.superseded_target', 'Cannot merge into an episode that was itself superseded.'),
            'EXPERIENCE_ENTITY_NOT_FOUND' => $this->t('agent/messages.entity_not_found', 'Linked CRM entity was not found or access is denied.'),
            default => str_starts_with($code, 'INVALID_EXPERIENCE_') || str_starts_with($code, 'EXPERIENCE_VALIDATION')
                ? $this->t('agent/messages.validation_error', 'Validation error.')
                : $this->t('agent/messages.operation_failed', 'Experience operation failed.'),
        };
        $status = match (true) {
            $code === 'EXPERIENCE_NOT_FOUND' => 404,
            $code === 'EXPERIENCE_ACCESS_DENIED' => 403,
            $code === 'EXPERIENCE_VERSION_CONFLICT', $code === 'EXPERIENCE_ALREADY_SUPERSEDED', $code === 'EXPERIENCE_SUPERSEDED_TARGET' => 409,
            $code === 'EXPERIENCE_ENTITY_NOT_FOUND' => 422,
            str_starts_with($code, 'INVALID_EXPERIENCE_') => 422,
            default => 400,
        };
        $meta = [];
        if ($code === 'EXPERIENCE_VERSION_CONFLICT' && isset($result['current_row_version'])) {
            $meta['current_row_version'] = (int)$result['current_row_version'];
        }
        $errors = $status === 422 ? ['experience' => [$message]] : [];
        return $this->error($code, $message, $status, $errors, $meta);
    }
}
