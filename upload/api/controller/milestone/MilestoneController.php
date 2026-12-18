<?php
declare(strict_types=1);

namespace Api\Controller\Milestone;

use Api\Controller\Common\BaseController;
use Api\System\Library\Service\MilestoneService;
use Api\System\Library\Validation\Validator;

final class MilestoneController extends BaseController
{
    public function list(): \Api\System\Library\Http\JsonResponse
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
        $projectPublicIds = $input['project_public_ids'] ?? null;

        // Accept both array (proper ?project_public_ids[]=a&project_public_ids[]=b) and
        // comma-separated string (URLSearchParams.set serialization: ?project_public_ids=a,b)
        if (is_string($projectPublicIds) && $projectPublicIds !== '') {
            $projectPublicIds = explode(',', $projectPublicIds);
        }

        if (is_array($projectPublicIds) && $projectPublicIds !== []) {
            $projectPublicIds = array_values(array_filter(array_map('trim', $projectPublicIds)));
            // SEC: cap the batch size to bound per-project access checks.
            $projectPublicIds = array_slice(array_values(array_unique($projectPublicIds)), 0, 100);

            $cache = $this->cacheApi();
            if ($cache !== null) {
                $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($projectPublicIds));
                $byProject = $cache->remember('milestone', $cacheKey, 60, function () use ($projectPublicIds, $auth) {
                    /** @var MilestoneService $service */
                    $service = $this->container->get('service.milestone');
                    return $service->listByProjectIds($projectPublicIds, $auth['user']);
                });
            } else {
                /** @var MilestoneService $service */
                $service = $this->container->get('service.milestone');
                $byProject = $service->listByProjectIds($projectPublicIds, $auth['user']);
            }

            return $this->success('MILESTONE_LIST', $this->t('milestone/messages.list'), ['by_project' => $byProject]);
        }

        $projectPublicId = trim((string)($input['project_public_id'] ?? ''));
        if ($projectPublicId === '') {
            /** @var \Api\System\Library\Service\ProjectService $projectService */
            $projectService = $this->container->get('service.project');
            $projectsResult = $projectService->list(['status' => 'active', 'limit' => 50], $auth['user']);
            $activeIds = array_column($projectsResult['items'] ?? [], 'public_id');
            if (empty($activeIds)) {
                return $this->success('MILESTONE_LIST', $this->t('milestone/messages.list'), ['items' => [], 'by_project' => []]);
            }
            /** @var MilestoneService $service */
            $service = $this->container->get('service.milestone');
            $byProject = $service->listByProjectIds($activeIds, $auth['user']);
            $allItems = [];
            foreach ($byProject as $pItems) {
                foreach ($pItems as $m) {
                    $allItems[] = $m;
                }
            }
            return $this->success('MILESTONE_LIST', $this->t('milestone/messages.list'), ['items' => $allItems, 'by_project' => $byProject]);
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . $projectPublicId;
            $items = $cache->remember('milestone', $cacheKey, 60, function () use ($projectPublicId, $auth) {
                /** @var MilestoneService $service */
                $service = $this->container->get('service.milestone');
                return $service->list($projectPublicId, $auth['user']);
            });
        } else {
            /** @var MilestoneService $service */
            $service = $this->container->get('service.milestone');
            $items = $service->list($projectPublicId, $auth['user']);
        }
        if ($items === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('milestone/messages.project_not_found'), 404);
        }

        return $this->success('MILESTONE_LIST', $this->t('milestone/messages.list'), ['items' => $items]);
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

        /** @var MilestoneService $service */
        $service = $this->container->get('service.milestone');
        $item = $service->get((string)$params['public_id'], $auth['user']);
        if (!$item) {
            return $this->error('MILESTONE_NOT_FOUND', $this->t('milestone/messages.not_found'), 404);
        }

        return $this->success('MILESTONE_DETAIL', $this->t('milestone/messages.detail'), ['milestone' => $item]);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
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
        $v->require($input, 'project_public_id', $this->t('common/messages.field_required'))
            ->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'title', 255, $this->t('milestone/messages.max_255'))
            ->date($input, 'due_at', $this->t('common/messages.invalid_date'));

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var MilestoneService $service */
        $service = $this->container->get('service.milestone');
        $item = $service->create($input, $auth['user']);
        if ($item === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('milestone/messages.project_not_found'), 404);
        }

        $this->invalidateCache('milestone');

        return $this->success('MILESTONE_CREATED', $this->t('milestone/messages.created'), ['milestone' => $item], 201);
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
        $precondition = $this->enforceRowVersionPrecondition($input, $auth['user'], 'milestone');
        if ($precondition !== null) {
            return $precondition;
        }
        $v = new Validator();
        $v->maxLen($input, 'title', 255, $this->t('milestone/messages.max_255'))
            ->date($input, 'due_at', $this->t('common/messages.invalid_date'));

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var MilestoneService $service */
        $service = $this->container->get('service.milestone');
        $item = $service->update((string)$params['public_id'], $input, $auth['user']);
        if ($item === 'ROW_VERSION_CONFLICT') {
            $current = $service->get((string)$params['public_id'], $auth['user']);
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), is_array($current) ? $current : null);
        }
        if ($item === 'INVALID_ROW_VERSION') {
            return $this->error('INVALID_ROW_VERSION', $this->t('common/messages.invalid_row_version'), 400);
        }
        if ($item === null) {
            return $this->error('MILESTONE_NOT_FOUND', $this->t('milestone/messages.not_found'), 404);
        }
        if ($item === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('milestone/messages.project_not_found'), 404);
        }

        $this->invalidateCache('milestone');

        return $this->success('MILESTONE_UPDATED', $this->t('milestone/messages.updated'), ['milestone' => $item]);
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

        /** @var MilestoneService $service */
        $service = $this->container->get('service.milestone');
        $ok = $service->delete((string)$params['public_id'], $auth['user']);
        if ($ok === false) {
            return $this->error('MILESTONE_NOT_FOUND', $this->t('milestone/messages.not_found'), 404);
        }
        if ($ok === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('milestone/messages.project_not_found'), 404);
        }

        $this->invalidateCache('milestone');

        return $this->success('MILESTONE_DELETED', $this->t('milestone/messages.deleted'));
    }
}
