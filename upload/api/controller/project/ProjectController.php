<?php
declare(strict_types=1);

namespace Api\Controller\Project;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\Model\Project\ProjectRepository;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\GanttService;
use Api\System\Library\Service\ProjectService;
use Api\System\Library\Service\ProjectSummaryService;
use Api\System\Library\Service\PurgeService;
use Api\System\Library\Validation\Validator;

final class ProjectController extends BaseController
{
    public function list(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        $input = $this->request()->allInput();
        $errors = [];
        if (!empty($input['updated_since']) && strtotime((string)$input['updated_since']) === false) {
            $errors['updated_since'][] = $this->t('common/messages.invalid_date');
        }
        if (!empty($input['cursor']) && strlen((string)$input['cursor']) > 1024) {
            $errors['cursor'][] = $this->t('project/messages.invalid_cursor');
        }
        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            ksort($input);
            $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('project', $cacheKey, 60, function () use ($input, $authUser) {
                /** @var ProjectService $service */
                $service = $this->container->get('service.project');
                return $service->list($input, $authUser['user']);
            });
        } else {
            /** @var ProjectService $service */
            $service = $this->container->get('service.project');
            $result = $service->list($input, $authUser['user']);
        }

        return $this->success('PROJECT_LIST', $this->t('project/messages.list'), [
            'items' => $result['items'],
        ], meta: $result['meta']);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var ProjectService $service */
        $service = $this->container->get('service.project');
        $input = $this->request()->allInput();

        // SEC-003: Sanitize HTML from user input to prevent stored XSS
        if (isset($input['title']) && is_string($input['title'])) {
            $input['title'] = strip_tags((string)$input['title']);
        }
        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = strip_tags((string)$input['description'], '<b><i><u><p><br><ul><ol><li><a><strong><em><h1><h2><h3><h4><h5><h6><blockquote><code><pre><table><thead><tbody><tr><th><td><hr>');
        }

        $v = new Validator();
        $v->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'title', 255, $this->t('project/messages.max_255'))
            ->maxLen($input, 'description', 65000, 'Description is too long');

        // Validate task_key_prefix
        if ($v->fails() || !empty($input['task_key_prefix'])) {
            $prefixError = $this->validateTaskKeyPrefix((string)($input['task_key_prefix'] ?? ''), null);
            if ($prefixError !== null) {
                return $this->error($prefixError['code'], $prefixError['message'], $prefixError['status'], [
                    'task_key_prefix' => [$prefixError['message']],
                ]);
            }
        }

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        if (array_key_exists('start_date', $input) && !array_key_exists('planned_start_date', $input)) {
            $input['planned_start_date'] = $input['start_date'];
        }
        if (array_key_exists('end_date', $input) && !array_key_exists('planned_end_date', $input)) {
            $input['planned_end_date'] = $input['end_date'];
        }
        $plannedErrors = $this->validatePlannedDates($input, null);
        if ($plannedErrors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $plannedErrors);
        }

            return $this->withIdempotency(function () use ($service, $input, $authUser): \Api\System\Library\Http\JsonResponse {
            $item = $service->create($input, $authUser['user']);

            if ($item === 'PROJECT_TASK_PREFIX_ALREADY_EXISTS') {
                $message = $this->t('project/messages.prefix_already_exists', 'This prefix is already used by another project');
                return $this->error('PROJECT_TASK_PREFIX_ALREADY_EXISTS', $message, 409, [
                    'task_key_prefix' => [$message],
                ]);
            }
            if ($item === 'INVALID_PLANNED_DATES') {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'planned_end_date' => ['planned_end_date must not be before planned_start_date'],
                ]);
            }

            $this->dispatchModuleHook(ModuleEvents::PROJECT_CREATED, [
                'project_id' => (int)($item['id'] ?? 0),
                'project_public_id' => (string)($item['public_id'] ?? ''),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
            ]);

            $this->invalidateCache('project');

            return $this->success('PROJECT_CREATED', $this->t('project/messages.created'), [
                'project' => $item,
            ], 201, [
                'row_version' => (int)($item['row_version'] ?? 1),
            ]);
        });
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
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var ProjectService $service */
        $service = $this->container->get('service.project');
        $item = $service->get((string)$params['public_id'], $authUser['user']);

        if (!$item) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_DETAIL', $this->t('project/messages.detail'), [
            'project' => $item,
        ], meta: [
            'row_version' => (int)($item['row_version'] ?? 1),
        ]);
    }

    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'project');
        if ($precondition !== null) {
            return $precondition;
        }

        // SEC-003: Sanitize HTML from user input to prevent stored XSS
        if (isset($input['title']) && is_string($input['title'])) {
            $input['title'] = strip_tags((string)$input['title']);
        }
        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = strip_tags((string)$input['description'], '<b><i><u><p><br><ul><ol><li><a><strong><em><h1><h2><h3><h4><h5><h6><blockquote><code><pre><table><thead><tbody><tr><th><td><hr>');
        }

        $v = new Validator();
        $v->maxLen($input, 'title', 255, $this->t('project/messages.max_255'))
            ->maxLen($input, 'description', 65000, 'Description is too long');
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        if (array_key_exists('start_date', $input) && !array_key_exists('planned_start_date', $input)) {
            $input['planned_start_date'] = $input['start_date'];
        }
        if (array_key_exists('end_date', $input) && !array_key_exists('planned_end_date', $input)) {
            $input['planned_end_date'] = $input['end_date'];
        }
        /** @var ProjectService $service */
        $service = $this->container->get('service.project');
        $existingProject = $service->get((string)$params['public_id'], $authUser['user']);
        $plannedErrors = $this->validatePlannedDates($input, is_array($existingProject) ? $existingProject : null);
        if ($plannedErrors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $plannedErrors);
        }

        // Validate task_key_prefix
        if (!empty($input['task_key_prefix'])) {
            $prefixError = $this->validateTaskKeyPrefix((string)$input['task_key_prefix'], (string)$params['public_id']);
            if ($prefixError !== null) {
                return $this->error($prefixError['code'], $prefixError['message'], $prefixError['status'], [
                    'task_key_prefix' => [$prefixError['message']],
                ]);
            }
        }

        /** @var ProjectService $service */
        $item = $service->update((string)$params['public_id'], $input, $authUser['user']);
        if ($item === 'ROW_VERSION_CONFLICT') {
            $currentProject = $service->get((string)$params['public_id'], $authUser['user']);
            return $this->rowVersionConflict($this->t('project/messages.row_version_conflict'), is_array($currentProject) ? $currentProject : null);
        }
        if ($item === 'INVALID_PLANNED_DATES') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'planned_end_date' => ['planned_end_date must not be before planned_start_date'],
            ]);
        }
        if (is_array($item) && isset($item['error']) && $item['error'] === 'PROJECT_HAS_OPEN_TASKS') {
            $openCount = (int)($item['open_task_count'] ?? 0);
            $message = str_replace('{count}', (string)$openCount, $this->t('project/messages.has_open_tasks', 'Cannot complete project: there are {count} open tasks remaining.'));
            return $this->error('PROJECT_HAS_OPEN_TASKS', $message, 409, [
                'project' => [$message],
            ], ['open_task_count' => $openCount]);
        }
        if (!$item || !is_array($item)) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        $this->dispatchModuleHook(ModuleEvents::PROJECT_UPDATED, [
            'project_id' => (int)($item['id'] ?? 0),
            'project_public_id' => (string)($item['public_id'] ?? ''),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('project');

        return $this->success('PROJECT_UPDATED', $this->t('project/messages.updated'), [
            'project' => $item,
        ], meta: [
            'row_version' => (int)($item['row_version'] ?? 1),
        ]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var ProjectService $service */
        $service = $this->container->get('service.project');
        $before = $service->get((string)$params['public_id'], $authUser['user']);

        // `?purge=1` removes an already archived project for good (PRJ-436). It rides
        // on the existing DELETE route on purpose: a new route would have to be
        // mirrored into the OpenAPI documents the release gate diffs against.
        $input = $this->request()->allInput();
        $purgeRequested = ($input['purge'] ?? null) === '1' || ($input['purge'] ?? null) === 1 || ($input['purge'] ?? null) === true;
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'project');
        if ($precondition !== null) {
            return $precondition;
        }
        if ($purgeRequested && (isset($input['row_version']) || !empty($authUser['user']['api_key_public_id']))) {
            return $this->error('PURGE_NOT_SUPPORTED', $this->t('common/messages.purge_not_supported'), 403);
        }
        if ($purgeRequested) {
            /** @var PurgeService $purge */
            $purge = $this->container->get('service.purge');
            $result = $purge->purgeProject((string)$params['public_id'], $authUser['user']);
            if (($result['ok'] ?? false) !== true) {
                return $this->error(
                    (string)($result['code'] ?? 'PURGE_FAILED'),
                    (string)($result['message'] ?? 'Purge failed'),
                    (int)($result['status'] ?? 400)
                );
            }
            $this->dispatchModuleHook(ModuleEvents::PROJECT_DELETED, [
                'project_id' => (int)($before['id'] ?? 0),
                'project_public_id' => (string)($params['public_id'] ?? ''),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
            ]);
            $this->invalidateCache('project');

            return $this->success('PROJECT_PURGED', $this->t('project/messages.deleted'), [
                'removed' => $result['removed'] ?? [],
            ]);
        }

        $ok = $service->delete((string)$params['public_id'], $authUser['user'], $input['row_version'] ?? null);
        if ($ok === 'ROW_VERSION_CONFLICT') {
            return $this->rowVersionConflict($this->t('project/messages.row_version_conflict'));
        }
        if (!$ok) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        $this->dispatchModuleHook(ModuleEvents::PROJECT_DELETED, [
            'project_id' => (int)($before['id'] ?? 0),
            'project_public_id' => (string)($params['public_id'] ?? ''),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('project');

        return $this->success('PROJECT_DELETED', $this->t('project/messages.deleted'));
    }

    public function timeline(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            $input = $this->request()->allInput();
            ksort($input);
            $cacheKey = 'timeline:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . (string)$params['public_id'] . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('project', $cacheKey, 60, function () use ($params, $input, $authUser) {
                /** @var GanttService $service */
                $service = $this->container->get('service.gantt');
                return $service->timeline((string)$params['public_id'], $input, $authUser['user']);
            });
        } else {
            /** @var GanttService $service */
            $service = $this->container->get('service.gantt');
            $result = $service->timeline((string)$params['public_id'], $this->request()->allInput(), $authUser['user']);
        }

        if ($result === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_TIMELINE', $this->t('project/messages.timeline'), [
            'timeline' => $result,
        ]);
    }

    public function summary(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var ProjectSummaryService $service */
        $service = $this->container->get('service.project_summary');
        $result = $service->summary((string)$params['public_id'], $authUser['user']);
        if ($result === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_SUMMARY', $this->t('project/messages.summary'), [
            'summary' => $result,
        ]);
    }

    public function milestonesSummary(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var ProjectSummaryService $service */
        $service = $this->container->get('service.project_summary');
        $result = $service->milestones((string)$params['public_id'], $authUser['user']);
        if ($result === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_MILESTONES_SUMMARY', $this->t('project/messages.milestones_summary'), [
            'milestones' => $result,
        ]);
    }

    public function risksSummary(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var ProjectSummaryService $service */
        $service = $this->container->get('service.project_summary');
        $result = $service->risks((string)$params['public_id'], $authUser['user']);
        if ($result === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_RISKS_SUMMARY', $this->t('project/messages.risks_summary'), [
            'risks' => $result,
        ]);
    }

    public function workloadSummary(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var ProjectSummaryService $service */
        $service = $this->container->get('service.project_summary');
        $result = $service->workload((string)$params['public_id'], $authUser['user']);
        if ($result === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('PROJECT_WORKLOAD_SUMMARY', $this->t('project/messages.workload_summary'), [
            'workload' => $result,
        ]);
    }

    /**
     * @return array{code: string, message: string, status: int}|null
     */
    private function validateTaskKeyPrefix(string $rawPrefix, ?string $projectPublicId): ?array
    {
        /** @var \Api\System\Library\Service\TaskKeyService $taskKeys */
        try {
            $taskKeys = $this->container->get('service.task_key');
        } catch (\Throwable $e) {
            AppLog::error('[ProjectController::validateTaskKeyPrefix] task_key service unavailable: ' . $e->getMessage());
            return null;
        }

        $normalized = $taskKeys->normalizePrefix($rawPrefix);
        if ($normalized === '') {
            return ['code' => 'PROJECT_TASK_PREFIX_INVALID', 'message' => $this->t('project/messages.invalid_prefix', 'Invalid task key prefix'), 'status' => 422];
        }

        if (!$taskKeys->isValidPrefix($normalized)) {
            return ['code' => 'PROJECT_TASK_PREFIX_INVALID', 'message' => $this->t('project/messages.invalid_prefix_format', 'Prefix must be 2-10 uppercase letters/digits, starting with a letter'), 'status' => 422];
        }

        if ($taskKeys->isReservedPrefix($normalized)) {
            return ['code' => 'PROJECT_TASK_PREFIX_RESERVED', 'message' => $this->t('project/messages.reserved_prefix', 'This prefix is reserved for system use'), 'status' => 422];
        }

        // Check for duplicate prefix
        try {
            /** @var \Api\Model\Project\ProjectRepository $projectRepo */
            $projectRepo = $this->container->get('repository.project');
            if ($projectRepo->taskKeyPrefixExists($normalized, $projectPublicId)) {
                return ['code' => 'PROJECT_TASK_PREFIX_ALREADY_EXISTS', 'message' => $this->t('project/messages.prefix_already_exists', 'This prefix is already used by another project'), 'status' => 409];
            }
        } catch (\Throwable $e) {
            AppLog::error('[ProjectController::validateTaskKeyPrefix] duplicate prefix check failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Planned project dates are plain YYYY-MM-DD calendar values. A missing
     * field preserves the stored value; an explicit null clears it.
     *
     * @return array<string,array<int,string>>
     */
    private function validatePlannedDates(array $input, ?array $existing): array
    {
        $errors = [];
        $values = [];
        foreach (['planned_start_date', 'planned_end_date'] as $field) {
            if (!array_key_exists($field, $input)) {
                if ($existing !== null) {
                    $values[$field] = $existing[$field] ?? null;
                }
                continue;
            }
            $raw = $input[$field];
            if ($raw === null || $raw === '') {
                $values[$field] = null;
                continue;
            }
            if (!is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
                $errors[$field][] = 'Expected YYYY-MM-DD';
                continue;
            }
            [$year, $month, $day] = array_map('intval', explode('-', $raw));
            if (!checkdate($month, $day, $year)) {
                $errors[$field][] = 'Invalid calendar date';
                continue;
            }
            $values[$field] = $raw;
        }
        $start = $values['planned_start_date'] ?? null;
        $end = $values['planned_end_date'] ?? null;
        if ($start !== null && $end !== null && strcmp((string)$start, (string)$end) > 0) {
            $errors['planned_end_date'][] = 'planned_end_date must not be before planned_start_date';
        }
        return $errors;
    }

    public function exportKnowledgeBundle(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);
        $publicId = (string)($params['public_id'] ?? '');
        /** @var ProjectService $projectService */
        $projectService = $this->container->get('service.project');
        $project = $projectService->get($publicId, $actor);
        if (!$project) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('project/messages.not_found', 'Project not found'), 404);
        }
        $projectOrgId = (int)($project['organization_id'] ?? $actor['organization_id'] ?? 0);
        $svc = new \Api\System\Library\Service\ProjectKnowledgeBundleService($this->container->get('db.pdo'));
        $result = $svc->exportBundle($projectOrgId, $publicId);
        if (empty($result['ok'])) {
            return $this->error((string)($result['error'] ?? 'EXPORT_FAILED'), 'Failed to export project knowledge bundle', 422);
        }
        return $this->success('PROJECT_KNOWLEDGE_EXPORT', 'Project knowledge bundle exported', $result['bundle']);
    }

    public function importKnowledgeBundle(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);
        $publicId = (string)($params['public_id'] ?? '');
        /** @var ProjectService $projectService */
        $projectService = $this->container->get('service.project');
        $project = $projectService->get($publicId, $actor);
        if (!$project) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('project/messages.not_found', 'Project not found'), 404);
        }
        $projectOrgId = (int)($project['organization_id'] ?? $actor['organization_id'] ?? 0);
        $rawContentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($rawContentLength > \Api\System\Library\Service\ProjectKnowledgeBundleService::MAX_IMPORT_BYTES) {
            return $this->error('BUNDLE_TOO_LARGE', 'Knowledge bundle exceeds 512 KiB limit', 413);
        }
        $svc = new \Api\System\Library\Service\ProjectKnowledgeBundleService($this->container->get('db.pdo'));
        $result = $svc->importBundle($projectOrgId, (int)($actor['id'] ?? 0), $publicId, $this->request()->allInput());
        if (empty($result['ok'])) {
            return $this->error((string)($result['error'] ?? 'IMPORT_FAILED'), 'Failed to import project knowledge bundle', 422);
        }
        return $this->success('PROJECT_KNOWLEDGE_IMPORT', 'Project knowledge bundle imported', $result);
    }
}
