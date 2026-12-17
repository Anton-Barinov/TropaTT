<?php
declare(strict_types=1);

namespace Api\Controller\Status;

use Api\Controller\Common\BaseController;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\StatusService;
use Api\System\Library\Validation\Validator;

final class StatusController extends BaseController
{
    public function list(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $scopedActor = $this->organizationScopedActor((array)($auth['user'] ?? []));
        if (!empty($scopedActor['organization_id'])) {
            $input['organization_id'] = (int)$scopedActor['organization_id'];
        }

        // External executors (client portal) may list only the work-type dictionary
        // needed to fill the time-entry form (TZ 8.6). Any requested scope is forced
        // to worklog_activity so no internal status dictionaries leak to a guest.
        $actor = $auth['user'] ?? [];
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $input['scope'] = 'worklog_activity';
            unset($input['project_public_id'], $input['project_id']);
        } elseif (!empty($input['project_public_id'])) {
            $projectPublicId = trim((string)$input['project_public_id']);
            /** @var \Api\System\Library\Service\ProjectService $projectService */
            $projectService = $this->container->get('service.project');
            $projectId = $projectService->resolveProjectIdForActor($projectPublicId, $scopedActor);
            if ($projectId === null) {
                return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.not_found'), 404);
            }
            $input['project_id'] = $projectId;
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            ksort($input);
            $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('status', $cacheKey, 60, function () use ($input) {
                /** @var StatusService $service */
                $service = $this->container->get('service.status');
                return $service->list($input);
            });
        } else {
            /** @var StatusService $service */
            $service = $this->container->get('service.status');
            $result = $service->list($input);
        }

        return $this->success('STATUS_LIST', $this->t('status/messages.list'), ['items' => $result['items']], meta: $result['meta']);
    }

    public function get(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $item = $service->get((string)$params['public_id'], !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null);
        if (!$item) {
            return $this->error('STATUS_NOT_FOUND', $this->t('status/messages.not_found'), 404, [
                'status' => [$this->t('status/messages.not_found')],
            ]);
        }

        return $this->success('STATUS_DETAIL', $this->t('status/messages.detail'), ['status' => $item]);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'scope', $this->t('common/messages.field_required'))
            ->require($input, 'code', $this->t('common/messages.field_required'))
            ->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'scope', 64, $this->t('status/messages.max_64'))
            ->maxLen($input, 'code', 64, $this->t('status/messages.max_64'))
            ->maxLen($input, 'title', 255, $this->t('status/messages.max_255'));

        if (isset($input['progress_percent']) && $input['progress_percent'] !== '' && $input['progress_percent'] !== null) {
            $pct = is_numeric($input['progress_percent']) ? (int)$input['progress_percent'] : -1;
            if ($pct < 0 || $pct > 100) {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'progress_percent' => ['Progress percent must be between 0 and 100'],
                ]);
            }
        }

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $item = $service->create($input, !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null);
        if (is_string($item) && $item === 'STATUS_CODE_EXISTS') {
            return $this->error('STATUS_CODE_EXISTS', $this->t('status/messages.code_exists'), 409, [
                'code' => [$this->t('status/messages.code_exists_scope')],
            ]);
        }

        $this->invalidateCache('status');


        $this->dispatchModuleHook(ModuleEvents::STATUS_CREATED, [
            'status_public_id' => (string)($item['public_id'] ?? ''),
            'scope' => (string)($item['scope'] ?? ''),
            'code' => (string)($item['code'] ?? ''),
            'title' => (string)($item['title'] ?? ''),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);
        return $this->success('STATUS_CREATED', $this->t('status/messages.created'), ['status' => $item], 201);
    }

    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        $input = $this->request()->allInput();
        $v = new Validator();
        $v->maxLen($input, 'scope', 64, $this->t('status/messages.max_64'))
            ->maxLen($input, 'code', 64, $this->t('status/messages.max_64'))
            ->maxLen($input, 'title', 255, $this->t('status/messages.max_255'));

        if (array_key_exists('progress_percent', $input) && $input['progress_percent'] !== '' && $input['progress_percent'] !== null) {
            $pct = is_numeric($input['progress_percent']) ? (int)$input['progress_percent'] : -1;
            if ($pct < 0 || $pct > 100) {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'progress_percent' => ['Progress percent must be between 0 and 100'],
                ]);
            }
        }

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $item = $service->update((string)$params['public_id'], $input, !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null, !empty($actor['is_root']));
        if ($item === null) {
            return $this->error('STATUS_NOT_FOUND', $this->t('status/messages.not_found'), 404, [
                'status' => [$this->t('status/messages.not_found')],
            ]);
        }
        if (is_string($item) && $item === 'STATUS_CODE_EXISTS') {
            return $this->error('STATUS_CODE_EXISTS', $this->t('status/messages.code_exists'), 409, [
                'code' => [$this->t('status/messages.code_exists_scope')],
            ]);
        }

        $this->invalidateCache('status');


        $this->dispatchModuleHook(ModuleEvents::STATUS_UPDATED, [
            'status_public_id' => (string)($item['public_id'] ?? ''),
            'scope' => (string)($item['scope'] ?? ''),
            'code' => (string)($item['code'] ?? ''),
            'title' => (string)($item['title'] ?? ''),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);
        return $this->success('STATUS_UPDATED', $this->t('status/messages.updated'), ['status' => $item]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        $input = $this->request()->allInput();
        $remapToPublicId = isset($input['remap_to_public_id']) ? trim((string)$input['remap_to_public_id']) : null;
        if ($remapToPublicId === '') {
            $remapToPublicId = null;
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $result = $service->delete((string)$params['public_id'], $remapToPublicId, !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null, !empty($actor['is_root']));
        if (!(bool)($result['ok'] ?? false)) {
            $code = (string)($result['code'] ?? 'STATUS_NOT_FOUND');
            $status = match ($code) {
                'STATUS_NOT_FOUND', 'REMAP_STATUS_NOT_FOUND' => 404,
                'STATUS_IN_USE', 'REMAP_STATUS_SAME', 'REMAP_SCOPE_MISMATCH' => 409,
                default => 422,
            };

            $message = match ($code) {
                'STATUS_NOT_FOUND' => $this->t('status/messages.not_found'),
                'REMAP_STATUS_NOT_FOUND' => $this->t('status/messages.remap_not_found'),
                'STATUS_IN_USE' => $this->t('status/messages.in_use'),
                'REMAP_STATUS_SAME' => $this->t('status/messages.remap_same'),
                'REMAP_SCOPE_MISMATCH' => $this->t('status/messages.remap_scope_mismatch'),
                default => $this->t('status/messages.delete_failed'),
            };

            $errors = ['status' => [$message]];
            if (isset($result['usage_count'])) {
                $errors['usage_count'] = [(string)$result['usage_count']];
            }

            return $this->error($code, $this->t('status/messages.delete_failed'), $status, $errors);
        }


        $this->dispatchModuleHook(ModuleEvents::STATUS_DELETED, [
            'status_public_id' => (string)$params['public_id'],
            'remapped' => (bool)($result['remapped'] ?? false),
            'actor_id' => (int)($this->user()['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('status');

        return $this->success('STATUS_DELETED', $this->t('status/messages.deleted'), [
            'remapped' => (bool)($result['remapped'] ?? false),
            'usage_count' => (int)($result['usage_count'] ?? 0),
        ]);
    }

    public function remapDelete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $input = $this->request()->allInput();
        if (!isset($input['remap_to_public_id']) || trim((string)$input['remap_to_public_id']) === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'remap_to_public_id' => [$this->t('status/messages.remap_required')],
            ]);
        }

        return $this->delete($params);
    }

    public function projectList(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var \Api\System\Library\Service\ProjectService $projectService */
        $projectService = $this->container->get('service.project');
        $projectId = $projectService->resolveProjectIdForActor((string)($params['public_id'] ?? ''), $actor);
        if ($projectId === null) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $orgId = !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $workflow = $service->getProjectWorkflow($projectId, $orgId);

        return $this->success('PROJECT_STATUSES_LIST', $this->t('status/messages.list'), $workflow);
    }

    public function projectSave(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var \Api\System\Library\Service\ProjectService $projectService */
        $projectService = $this->container->get('service.project');
        $projectId = $projectService->resolveProjectIdForActor((string)($params['public_id'] ?? ''), $actor);
        if ($projectId === null) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        $input = $this->request()->allInput();
        $mode = strtolower(trim((string)($input['mode'] ?? 'custom')));
        if (!in_array($mode, ['default', 'custom'], true)) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'mode' => ['Mode must be default or custom'],
            ]);
        }
        $items = is_array($input['items'] ?? null) ? $input['items'] : [];
        if ($mode === 'custom' && $items === []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'items' => ['Select at least one status for custom project workflow'],
            ]);
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $orgId = !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $workflow = $service->saveProjectWorkflow($projectId, $items, $mode, $orgId);

        $this->invalidateCache('status');
        $this->invalidateCache('task');

        return $this->success('PROJECT_STATUSES_UPDATED', $this->t('status/messages.updated'), $workflow);
    }

    public function projectCreate(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$authUser['user']);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var \Api\System\Library\Service\ProjectService $projectService */
        $projectService = $this->container->get('service.project');
        $projectId = $projectService->resolveProjectIdForActor((string)($params['public_id'] ?? ''), $actor);
        if ($projectId === null) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        $input = $this->request()->allInput();
        $input['scope'] = 'task';
        $title = trim((string)($input['title'] ?? ''));
        $code = trim((string)($input['code'] ?? ''));
        if ($code === '' && $title !== '') {
            $code = 'prj_' . substr(bin2hex(random_bytes(6)), 0, 8);
            $input['code'] = $code;
        }

        $v = new Validator();
        $v->require($input, 'code', $this->t('common/messages.field_required'))
            ->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'code', 64, $this->t('status/messages.max_64'))
            ->maxLen($input, 'title', 255, $this->t('status/messages.max_255'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var StatusService $service */
        $service = $this->container->get('service.status');
        $orgId = !empty($actor['organization_id']) ? (int)$actor['organization_id'] : null;
        $item = $service->create($input, $orgId, $projectId);
        if (is_string($item) && $item === 'STATUS_CODE_EXISTS') {
            return $this->error('STATUS_CODE_EXISTS', $this->t('status/messages.code_exists'), 409, [
                'code' => [$this->t('status/messages.code_exists_scope')],
            ]);
        }

        $this->invalidateCache('status');
        $this->invalidateCache('task');

        $workflow = $service->getProjectWorkflow($projectId, $orgId);
        return $this->success('PROJECT_STATUS_CREATED', $this->t('status/messages.created'), [
            'status' => $item,
            'workflow' => $workflow,
        ], 201);
    }
}
