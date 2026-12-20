<?php
declare(strict_types=1);

namespace Api\Controller\Subtask;

use Api\Controller\Common\BaseController;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Service\SubtaskService;
use Api\System\Library\Validation\Validator;

final class SubtaskController extends BaseController
{
    public function listByTask(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $auth['user'] = $this->organizationScopedActor((array)$auth['user']);

        /** @var SubtaskService $service */
        $service = $this->container->get('service.subtask');
        $items = $service->listByTask((string)$params['public_id'], $auth['user']);
        if ($items === null) {
            return $this->error('TASK_NOT_FOUND', $this->t('subtask/messages.task_not_found'), 404);
        }

        return $this->success('SUBTASK_LIST', $this->t('subtask/messages.list'), ['items' => $items]);
    }

    public function createByTask(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $auth['user'] = $this->organizationScopedActor((array)$auth['user']);

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'title', 255, $this->t('subtask/messages.max_255'))
            ->enum($input, 'status', ['new', 'todo', 'in_progress', 'review', 'blocked', 'done', 'completed', 'canceled', 'cancelled'], $this->t('subtask/messages.invalid_status'))
            ->enum($input, 'priority', ['low', 'normal', 'high', 'urgent'], $this->t('subtask/messages.invalid_priority'))
            ->date($input, 'due_at', $this->t('subtask/messages.invalid_due_at'))
            ->date($input, 'start_at', $this->t('subtask/messages.invalid_start_at'))
            ->date($input, 'end_at', $this->t('subtask/messages.invalid_end_at'));

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = (new HtmlSanitizer())->sanitize((string)$input['description']);
            if (mb_strlen($input['description']) > 8000) {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'description' => [$this->t('subtask/messages.max_8000')],
                ]);
            }
        }

        /** @var SubtaskService $service */
        $service = $this->container->get('service.subtask');
        $parentPublicId = (string)$params['public_id'];
        return $this->withIdempotency(function () use ($service, $parentPublicId, $input, $auth): \Api\System\Library\Http\JsonResponse {
            $item = $service->create($parentPublicId, $input, $auth['user']);
            if ($item === 'ASSIGNEE_NOT_FOUND') {
                return $this->error('ASSIGNEE_NOT_FOUND', $this->t('task/messages.assignee_not_found'), 404);
            }
            if ($item === 'DESCRIPTION_TOO_LONG') {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'description' => [$this->t('subtask/messages.max_8000')],
                ]);
            }
            if ($item === 'PROJECT_NOT_FOUND') {
                return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                    'project' => [$this->t('common/messages.project_not_found')],
                ]);
            }
            if (!$item) {
                return $this->error('TASK_NOT_FOUND', $this->t('subtask/messages.task_not_found'), 404);
            }

            return $this->success('SUBTASK_CREATED', $this->t('subtask/messages.created'), ['subtask' => $item], 201);
        });
    }

    public function get(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $auth['user'] = $this->organizationScopedActor((array)$auth['user']);

        /** @var SubtaskService $service */
        $service = $this->container->get('service.subtask');
        $item = $service->get((string)$params['public_id'], $auth['user']);
        if (!$item) {
            return $this->error('SUBTASK_NOT_FOUND', $this->t('subtask/messages.not_found'), 404);
        }

        return $this->success('SUBTASK_DETAIL', $this->t('subtask/messages.detail'), ['subtask' => $item]);
    }

    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $auth['user'] = $this->organizationScopedActor((array)$auth['user']);

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->maxLen($input, 'title', 255, $this->t('subtask/messages.max_255'))
            ->enum($input, 'status', ['new', 'todo', 'in_progress', 'review', 'blocked', 'done', 'completed', 'canceled', 'cancelled'], $this->t('subtask/messages.invalid_status'))
            ->enum($input, 'priority', ['low', 'normal', 'high', 'urgent'], $this->t('subtask/messages.invalid_priority'))
            ->date($input, 'due_at', $this->t('subtask/messages.invalid_due_at'))
            ->date($input, 'start_at', $this->t('subtask/messages.invalid_start_at'))
            ->date($input, 'end_at', $this->t('subtask/messages.invalid_end_at'));

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = (new HtmlSanitizer())->sanitize((string)$input['description']);
            if (mb_strlen($input['description']) > 8000) {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'description' => [$this->t('subtask/messages.max_8000')],
                ]);
            }
        }

        $precondition = $this->enforceRowVersionPrecondition($input, $auth['user'], 'subtask');
        if ($precondition !== null) {
            return $precondition;
        }
        /** @var SubtaskService $service */
        $service = $this->container->get('service.subtask');
        $item = $service->update((string)$params['public_id'], $input, $auth['user']);
        if ($item === 'ASSIGNEE_NOT_FOUND') {
            return $this->error('ASSIGNEE_NOT_FOUND', $this->t('task/messages.assignee_not_found'), 404);
        }
        if ($item === 'ROW_VERSION_CONFLICT') {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), $service->get((string)$params['public_id'], $auth['user']));
        }
        if ($item === 'DESCRIPTION_TOO_LONG') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'description' => [$this->t('subtask/messages.max_8000')],
            ]);
        }
        if ($item === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }
        if (!$item) {
            return $this->error('SUBTASK_NOT_FOUND', $this->t('subtask/messages.not_found'), 404);
        }

        return $this->success('SUBTASK_UPDATED', $this->t('subtask/messages.updated'), ['subtask' => $item]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $auth['user'] = $this->organizationScopedActor((array)$auth['user']);

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $auth['user'], 'subtask');
        if ($precondition !== null) {
            return $precondition;
        }
        /** @var SubtaskService $service */
        $service = $this->container->get('service.subtask');
        $ok = $service->delete((string)$params['public_id'], $auth['user'], $input['row_version'] ?? null);
        if ($ok === 'ROW_VERSION_CONFLICT') {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), $service->get((string)$params['public_id'], $auth['user']));
        }
        if (!$ok) {
            return $this->error('SUBTASK_NOT_FOUND', $this->t('subtask/messages.not_found'), 404);
        }

        return $this->success('SUBTASK_DELETED', $this->t('subtask/messages.deleted'));
    }
}
