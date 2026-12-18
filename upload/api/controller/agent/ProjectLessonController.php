<?php
declare(strict_types=1);

namespace Api\Controller\Agent;

use Api\Controller\Common\BaseController;
use Api\Model\Agent\AgentExperienceRepository;
use Api\Model\Agent\ProjectLessonRepository;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\ProjectLessonService;

/**
 * REST API for moderated team project lessons.
 *
 * Project members propose and read approved lessons; project moderators
 * approve or reject proposals. Every endpoint requires an internal actor with
 * an active workspace; ProjectLessonService enforces project object access and
 * moderation rights.
 */
final class ProjectLessonController extends BaseController
{
    private const MUTABLE_FIELDS = ['title', 'situation', 'lesson', 'tags', 'transfer_key', 'source_experience_public_id'];

    public function list(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $filters = [];
        foreach (['status', 'query', 'tag', 'transfer_key'] as $field) {
            if (isset($input[$field]) && is_string($input[$field]) && trim($input[$field]) !== '') {
                $filters[$field] = $input[$field];
            }
        }
        $limit = isset($input['limit']) && is_numeric($input['limit'])
            ? max(1, min(100, (int)$input['limit']))
            : 20;
        $page = isset($input['page']) && is_numeric($input['page']) ? max(1, (int)$input['page']) : 1;
        $offset = ($page - 1) * $limit;
        $result = $this->service()->list(
            (int)$actor['organization_id'],
            $actor,
            (string)($params['project_public_id'] ?? ''),
            $filters,
            $limit,
            $offset
        );
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $total = (int)($result['total'] ?? 0);
        return $this->success(
            'PROJECT_LESSON_LIST',
            $this->t('project_lesson/messages.list', 'Project lessons loaded'),
            [
                'items' => $result['items'] ?? [],
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
                'page' => $page,
                'project_public_id' => (string)($params['project_public_id'] ?? ''),
                'can_moderate' => (bool)($result['can_moderate'] ?? false),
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

    public function create(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $data = [];
            foreach (self::MUTABLE_FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            $result = $this->service()->propose(
                (int)$actor['organization_id'],
                $actor,
                (string)($params['project_public_id'] ?? ''),
                $data
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $lesson = $result['lesson'] ?? null;
            return $this->success(
                'PROJECT_LESSON_CREATED',
                $this->t('project_lesson/messages.created', 'Project lesson proposal created'),
                ['lesson' => $lesson],
                201,
                ['row_version' => (int)($lesson['row_version'] ?? 1)]
            );
        });
    }

    public function get(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->get(
            (int)$actor['organization_id'],
            $actor,
            (string)($params['public_id'] ?? '')
        );
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        $lesson = $result['lesson'] ?? null;
        return $this->success(
            'PROJECT_LESSON_DETAIL',
            $this->t('project_lesson/messages.detail', 'Project lesson loaded'),
            ['lesson' => $lesson],
            200,
            ['row_version' => (int)($lesson['row_version'] ?? 1)]
        );
    }

    public function update(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'lesson');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('project_lesson/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $data = [];
            foreach (self::MUTABLE_FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            $result = $this->service()->update(
                (int)$actor['organization_id'],
                $actor,
                (string)($params['public_id'] ?? ''),
                $rowVersion,
                $data
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $lesson = $result['lesson'] ?? null;
            return $this->success(
                'PROJECT_LESSON_UPDATED',
                $this->t('project_lesson/messages.updated', 'Project lesson updated'),
                ['lesson' => $lesson],
                200,
                ['row_version' => (int)($lesson['row_version'] ?? 1)]
            );
        });
    }

    public function approve(array $params): JsonResponse
    {
        return $this->review($params, true);
    }

    public function reject(array $params): JsonResponse
    {
        return $this->review($params, false);
    }

    public function delete(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $result = $this->service()->delete(
                (int)$actor['organization_id'],
                $actor,
                (string)($params['public_id'] ?? '')
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            return $this->success(
                'PROJECT_LESSON_DELETED',
                $this->t('project_lesson/messages.deleted', 'Project lesson deleted'),
                ['deleted' => true]
            );
        });
    }

    /** @param array<string,mixed> $params */
    private function review(array $params, bool $approve): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor, $approve): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'lesson');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('project_lesson/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $note = null;
            if (array_key_exists('note', $input) && $input['note'] !== null) {
                if (!is_string($input['note'])) {
                    $message = $this->t('project_lesson/messages.validation_error', 'Validation error.');
                    return $this->error('INVALID_LESSON_NOTE', $message, 422, ['note' => [$message]]);
                }
                $note = $input['note'];
            }
            $service = $this->service();
            $result = $approve
                ? $service->approve((int)$actor['organization_id'], $actor, (string)($params['public_id'] ?? ''), $rowVersion, $note)
                : $service->reject((int)$actor['organization_id'], $actor, (string)($params['public_id'] ?? ''), $rowVersion, $note);
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $lesson = $result['lesson'] ?? null;
            return $this->success(
                $approve ? 'PROJECT_LESSON_APPROVED' : 'PROJECT_LESSON_REJECTED',
                $this->t(
                    $approve ? 'project_lesson/messages.approved' : 'project_lesson/messages.rejected',
                    $approve ? 'Project lesson approved' : 'Project lesson rejected'
                ),
                ['lesson' => $lesson],
                200,
                ['row_version' => (int)($lesson['row_version'] ?? 1)]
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
                $this->t('project_lesson/messages.access_denied', 'Access denied.'),
                403,
                ['access' => [$this->t('project_lesson/messages.access_denied', 'Access denied.')]]
            );
        }
        if ((int)($actor['id'] ?? 0) < 1 || (int)($actor['organization_id'] ?? 0) < 1) {
            return $this->error(
                'LESSON_ACCESS_DENIED',
                $this->t('project_lesson/messages.access_denied', 'Access denied.'),
                403,
                ['workspace' => [$this->t('project_lesson/messages.access_denied', 'Access denied.')]]
            );
        }
        return $actor;
    }

    private function service(): ProjectLessonService
    {
        if ($this->container->has('service.project_lesson')) {
            $service = $this->container->get('service.project_lesson');
            if ($service instanceof ProjectLessonService) {
                return $service;
            }
        }
        $pdo = $this->container->get('db.pdo');
        $experience = $this->container->has('repository.agent_experience')
            ? $this->container->get('repository.agent_experience')
            : new AgentExperienceRepository($pdo);
        return new ProjectLessonService(
            new ProjectLessonRepository($pdo),
            $this->container->get('service.project'),
            $this->container->get('logger') instanceof JsonLogger
                ? $this->container->get('logger')
                : new JsonLogger([]),
            $this->request()->requestId,
            $experience instanceof AgentExperienceRepository ? $experience : null
        );
    }

    /** @param array<string,mixed> $result */
    private function serviceError(array $result): JsonResponse
    {
        $code = (string)($result['error'] ?? 'LESSON_FAILED');
        $message = match ($code) {
            'LESSON_PROJECT_NOT_FOUND' => $this->t('project_lesson/messages.project_not_found', 'Project not found.'),
            'LESSON_NOT_FOUND' => $this->t('project_lesson/messages.not_found', 'Project lesson not found.'),
            'LESSON_ACCESS_DENIED', 'LESSON_FORBIDDEN' => $this->t('project_lesson/messages.access_denied', 'Access denied.'),
            'LESSON_MODERATOR_REQUIRED' => $this->t('project_lesson/messages.moderator_required', 'Only a project moderator can review lessons.'),
            'LESSON_SOURCE_EXPERIENCE_NOT_FOUND' => $this->t('project_lesson/messages.source_experience_not_found', 'Linked experience episode was not found or is not owned by you.'),
            'LESSON_SOURCE_FORBIDDEN' => $this->t('project_lesson/messages.source_experience_forbidden', 'Only the lesson author can change its linked experience episode.'),
            'LESSON_INVALID_STATE' => $this->t('project_lesson/messages.invalid_state', 'The lesson is not awaiting moderation.'),
            'LESSON_VERSION_CONFLICT' => $this->t('project_lesson/messages.version_conflict', 'The lesson was changed by another request. Reload and try again.'),
            default => str_starts_with($code, 'INVALID_LESSON_') || $code === 'INVALID_LESSON_UPDATE'
                ? $this->t('project_lesson/messages.validation_error', 'Validation error.')
                : $this->t('project_lesson/messages.operation_failed', 'Project lesson operation failed.'),
        };
        $status = match (true) {
            $code === 'LESSON_PROJECT_NOT_FOUND', $code === 'LESSON_NOT_FOUND' => 404,
            $code === 'LESSON_ACCESS_DENIED', $code === 'LESSON_FORBIDDEN', $code === 'LESSON_MODERATOR_REQUIRED', $code === 'LESSON_SOURCE_FORBIDDEN' => 403,
            $code === 'LESSON_VERSION_CONFLICT', $code === 'LESSON_INVALID_STATE' => 409,
            str_starts_with($code, 'INVALID_LESSON_') || in_array($code, ['INVALID_LESSON_UPDATE', 'LESSON_SOURCE_EXPERIENCE_NOT_FOUND'], true) => 422,
            default => 400,
        };
        $meta = [];
        if ($code === 'LESSON_VERSION_CONFLICT' && isset($result['current_row_version'])) {
            $meta['current_row_version'] = (int)$result['current_row_version'];
        }
        if ($code === 'LESSON_INVALID_STATE' && isset($result['current_status'])) {
            $meta['current_status'] = (string)$result['current_status'];
        }
        $errors = $status === 422 ? ['lesson' => [$message]] : [];
        return $this->error($code, $message, $status, $errors, $meta);
    }
}
