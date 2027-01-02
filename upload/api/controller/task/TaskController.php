<?php
declare(strict_types=1);

namespace Api\Controller\Task;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\Model\Status\StatusRepository;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\CommentService;
use Api\System\Library\Service\CounterpartyService;
use Api\System\Library\Service\TaskBulkService;
use Api\System\Library\Service\TaskBoardService;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Security\FinancialFieldPolicy;
use Api\System\Library\Service\PurgeService;
use Api\System\Library\Service\TaskService;
use Api\System\Library\Validation\Validator;

final class TaskController extends BaseController
{
    public function assigneeOptions(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth || !empty($auth['user']['is_external'])) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        if (($error = $this->rejectInvalidOrganizationContext()) !== null) {
            return $error;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1) {
            return $this->error('ORGANIZATION_CONTEXT_NOT_FOUND', $this->t('common/messages.forbidden'), 404);
        }
        $limit = (int)($this->request()->allInput()['limit'] ?? 500);
        $items = $this->container->get('repository.team')->taskAssigneeOptions($organizationId, $limit);
        return $this->success('TASK_ASSIGNEES', $this->t('user/messages.list', 'Users'), ['items' => $items]);
    }

    public function board(): \Api\System\Library\Http\JsonResponse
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

        $cache = $this->cacheApi();
        if ($cache !== null) {
            $input = $this->request()->allInput();
            ksort($input);
            $cacheKey = 'board:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('task', $cacheKey, 60, function () use ($input, $authUser) {
                /** @var TaskBoardService $service */
                $service = $this->container->get('service.task_board');
                return $service->board($input, $authUser['user']);
            });
        } else {
            /** @var TaskBoardService $service */
            $service = $this->container->get('service.task_board');
            $result = $service->board($this->request()->allInput(), $authUser['user']);
        }

        return $this->success('TASK_BOARD', $this->t('task/messages.board'), [
            'board' => $result['board'],
        ], meta: $result['meta']);
    }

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
        if (!empty($input['estimates_updated_since']) && strtotime((string)$input['estimates_updated_since']) === false) {
            $errors['estimates_updated_since'][] = $this->t('common/messages.invalid_date');
        }
        $startBounds = [];
        foreach (['start_at_from', 'start_at_to'] as $field) {
            if (!isset($input[$field]) || trim((string)$input[$field]) === '') {
                continue;
            }
            $value = trim((string)$input[$field]);
            $validBound = preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $parts) === 1
                && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
            if ($validBound && isset($parts[4]) && $parts[4] !== '') {
                $validBound = (int)$parts[4] <= 23 && (int)$parts[5] <= 59 && (int)($parts[6] ?? 0) <= 59;
            }
            if (!$validBound) {
                $errors[$field][] = $this->t('common/messages.invalid_date');
                continue;
            }
            $startBounds[$field] = strtotime($value);
        }
        if (isset($startBounds['start_at_from'], $startBounds['start_at_to'])) {
            if ($startBounds['start_at_from'] > $startBounds['start_at_to']) {
                $errors['start_at_to'][] = $this->t('common/messages.invalid_date');
            } elseif ($startBounds['start_at_to'] - $startBounds['start_at_from'] > 62 * 86400) {
                $errors['start_at_to'][] = $this->t('common/messages.invalid_date');
            }
        }
        if (!empty($input['cursor']) && strlen((string)$input['cursor']) > 1024) {
            $errors['cursor'][] = $this->t('task/messages.invalid_cursor');
        }
        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            ksort($input);
            $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('task', $cacheKey, 60, function () use ($input, $authUser) {
                /** @var TaskService $service */
                $service = $this->container->get('service.task');
                return $service->list($input, $authUser['user']);
            });
        } else {
            /** @var TaskService $service */
            $service = $this->container->get('service.task');
            $result = $service->list($input, $authUser['user']);
        }

        $policy = new FinancialFieldPolicy();
        $result['items'] = $policy->filterRows($result['items'], $authUser['user'], 'task.list');

        return $this->success('TASK_LIST', $this->t('task/messages.list'), [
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

        $input = $this->request()->allInput();
        if (!isset($input['status']) && isset($input['status_code']) && is_string($input['status_code'])) {
            $input['status'] = trim($input['status_code']);
        }
        $v = new Validator();
        $v->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'title', 255, $this->t('task/messages.max_255'))
            ->enum($input, 'priority', ['low', 'normal', 'high', 'urgent'], $this->t('task/messages.invalid_priority'))
            ->date($input, 'due_at', $this->t('common/messages.invalid_date'))
            ->date($input, 'start_at', $this->t('common/messages.invalid_date'))
            ->date($input, 'end_at', $this->t('common/messages.invalid_date'));

        // SEC-003: Sanitize HTML from user input to prevent stored XSS
        if (isset($input['title']) && is_string($input['title'])) {
            $input['title'] = strip_tags((string)$input['title']);
        }
        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = (new HtmlSanitizer())->sanitize((string)$input['description']);
        }
        $errors = $v->errors();
        if (isset($input['description']) && mb_strlen((string)$input['description']) > 65000) {
            $errors['description'][] = 'Description is too long';
        }
        if (array_key_exists('status', $input)) {
            $statusCode = trim((string)$input['status']);
            if ($statusCode !== '' && !$this->isAllowedTaskStatus($statusCode, (int)($authUser['user']['organization_id'] ?? 0))) {
                $errors['status'][] = $this->t('task/messages.invalid_status');
            }
        }
        // Source reference (e.g. a chat dialogue the task was created from).
        if (array_key_exists('source_type', $input) && trim((string)$input['source_type']) !== '') {
            $sourceType = trim((string)$input['source_type']);
            if (!in_array($sourceType, ['chat'], true)) {
                $errors['source_type'][] = $this->t('task/messages.invalid_source_type');
            }
        }
        if (array_key_exists('source_id', $input) && mb_strlen((string)$input['source_id']) > 255) {
            $errors['source_id'][] = $this->t('common/messages.max_255');
        }
        if (array_key_exists('source_url', $input) && mb_strlen((string)$input['source_url']) > 2048) {
            $errors['source_url'][] = $this->t('task/messages.source_url_too_long');
        }
        if (array_key_exists('source_payload_json', $input) && is_string($input['source_payload_json']) && trim($input['source_payload_json']) !== '') {
            $decoded = json_decode($input['source_payload_json'], true);
            if (!is_array($decoded)) {
                $errors['source_payload_json'][] = $this->t('task/messages.invalid_source_payload');
            }
        }
        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        $clientCheck = $this->validateDirectClient((string)($input['client_public_id'] ?? ''), $authUser['user']);
        if ($clientCheck !== null) {
            return $clientCheck;
        }

        return $this->withIdempotency(function () use ($authUser, $input): \Api\System\Library\Http\JsonResponse {
            /** @var TaskService $service */
            $service = $this->container->get('service.task');
            $item = $service->create($input, $authUser['user']);
            if ($item === 'PROJECT_NOT_FOUND') {
                return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                    'project' => [$this->t('common/messages.project_not_found')],
                ]);
            }
            if ($item === 'DESCRIPTION_TOO_LONG') {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'description' => ['Description is too long'],
                ]);
            }
            // PRJ-434: naming an assignee that does not exist is an error, not a
            // task created without one.
            if ($item === 'ASSIGNEE_NOT_FOUND') {
                return $this->error('ASSIGNEE_NOT_FOUND', $this->t('task/messages.assignee_not_found'), 404, [
                    'assignee_user_public_id' => [$this->t('task/messages.assignee_not_found')],
                ]);
            }
            if ($item === 'PARENT_TASK_NOT_FOUND') {
                return $this->error('PARENT_TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                    'parent_task_public_id' => [$this->t('common/messages.task_not_found')],
                ]);
            }

            try {
                $this->fireWorkflowTrigger('task_created', $item, $authUser['user']);
                $this->dispatchModuleHook(ModuleEvents::TASK_CREATED, [
                    'task_id' => (int)($item['id'] ?? 0),
                    'task_public_id' => (string)($item['public_id'] ?? ''),
                    'status_code' => (string)($item['status_code'] ?? ''),
                    'assignee_id' => (int)($item['assignee_user_id'] ?? 0),
                    'actor_id' => (int)($authUser['user']['id'] ?? 0),
                ]);
            } catch (\Throwable $error) {
                AppLog::error('[TaskController::create] post-commit trigger/hook dispatch failed: ' . $error->getMessage());
            }

            // Auto-populate Definition of Done (DoD) checklist based on task type prefix
            try {
                $taskTitle = (string)($item['title'] ?? '');
                $taskPublicId = (string)($item['public_id'] ?? '');
                $dodItems = [];
                if (preg_match('/^\[(bug|дефект|ошибка)\]/ui', $taskTitle)) {
                    $dodItems = [
                        'Воспроизвести дефект на чистом стенде / demo',
                        'Локализовать причину (root-cause) без побочных эффектов',
                        'Написать регрессионный тест',
                        'Проверить отсутствие ошибок PHP и JS в консоли',
                        'Проверить исправление на demo стенде',
                    ];
                } elseif (preg_match('/^\[(feature|фича|доработка)\]/ui', $taskTitle)) {
                    $dodItems = [
                        'Реализовать функционал согласно контракту OpenAPI и PSR-12',
                        'Написать Unit и интеграционные тесты',
                        'Актуализировать Базу Знаний / документацию',
                        'Проверить безопасность (RBAC, санитизация входных данных)',
                        'Проверить работу функционала на demo стенде',
                    ];
                } elseif (preg_match('/^\[(audit|аудит)\]/ui', $taskTitle)) {
                    $dodItems = [
                        'Инвентаризация компонентов и эндпоинтов',
                        'Проверка граничных случаев и безопасности',
                        'Фиксация обнаруженных дефектов отдельными задачами в CRM',
                        'Итоговый аналитический отчет в Базу Знаний',
                    ];
                } elseif (preg_match('/^\[(qa|тестирование|test)\]/ui', $taskTitle)) {
                    $dodItems = [
                        'Проверить позитивные сценарии (happy path)',
                        'Проверить негативные сценарии (валидация, права доступа)',
                        'Проверить кросс-браузерность и адаптивность верстки',
                        'Прогон полного тестового сьюта (failed_count == 0)',
                    ];
                } elseif (preg_match('/^\[(refactor|рефакторинг)\]/ui', $taskTitle)) {
                    $dodItems = [
                        'Сохранение полной обратной совместимости',
                        'Упрощение и типизация методов (PHP 8.1+)',
                        '100% прохождение существующих unit и интеграционных тестов',
                        'Проверка отсутствия регрессий на demo стенде',
                    ];
                }

                if (!empty($dodItems) && $this->container->has('service.checklist')) {
                    /** @var \Api\System\Library\Service\ChecklistService $checklistService */
                    $checklistService = $this->container->get('service.checklist');
                    $createdChecklist = $checklistService->create($taskPublicId, [
                        'title' => 'Критерии готовности (Definition of Done)'
                    ], $authUser['user']);
                    if ($createdChecklist && !empty($createdChecklist['public_id'])) {
                        foreach ($dodItems as $idx => $dodItemTitle) {
                            $checklistService->createItem((string)$createdChecklist['public_id'], [
                                'title' => $dodItemTitle,
                                'sort_order' => ($idx + 1) * 10,
                                'is_done' => 0
                            ], $authUser['user']);
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Api\System\Library\Support\AppLog::warning('[TaskController::create] Auto DoD checklist error: ' . $e->getMessage());
            }

            $this->invalidateTaskCaches();

            return $this->success('TASK_CREATED', $this->t('task/messages.created'), [
                'task' => $item,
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

        /** @var TaskService $service */
        $service = $this->container->get('service.task');
        $item = $service->get((string)$params['public_id'], $authUser['user']);

        if (!$item) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        // Task rate overrides are financial fields (TZ 8.5, 6.2) — strip for
        // actors without the corresponding view permission.
        $item = (new FinancialFieldPolicy())->filterRow($item, $authUser['user'], 'task.detail');
        $item = $this->attachCustomFields($item, $authUser['user']);

        return $this->success('TASK_DETAIL', $this->t('task/messages.detail'), [
            'task' => $item,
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
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'task');
        if ($precondition !== null) {
            return $precondition;
        }
        if (!isset($input['status']) && isset($input['status_code']) && is_string($input['status_code'])) {
            $input['status'] = trim($input['status_code']);
        }
        if (array_key_exists('agent_lease_context', $input)
            && (!is_array($input['agent_lease_context'])
                || array_diff(array_keys($input['agent_lease_context']), ['agent_id', 'run_id', 'token', 'generation']) !== []
                || !isset($input['agent_lease_context']['agent_id'], $input['agent_lease_context']['run_id'], $input['agent_lease_context']['token'], $input['agent_lease_context']['generation']))) {
            return $this->error('TASK_LEASE_OWNERSHIP_LOST', $this->t('task/messages.lease_conflict', 'Task is locked or the agent lease is no longer valid.'), 409);
        }
        $v = new Validator();
        $v->maxLen($input, 'title', 255, $this->t('task/messages.max_255'))
            ->enum($input, 'priority', ['low', 'normal', 'high', 'urgent'], $this->t('task/messages.invalid_priority'))
            ->date($input, 'due_at', $this->t('common/messages.invalid_date'))
            ->date($input, 'start_at', $this->t('common/messages.invalid_date'))
            ->date($input, 'end_at', $this->t('common/messages.invalid_date'));

        // SEC-003: Sanitize HTML from user input to prevent stored XSS
        if (isset($input['title']) && is_string($input['title'])) {
            $input['title'] = strip_tags((string)$input['title']);
        }
        if (isset($input['description']) && is_string($input['description'])) {
            $input['description'] = (new HtmlSanitizer())->sanitize((string)$input['description']);
        }
        if (isset($input['description']) && mb_strlen((string)$input['description']) > 65000) {
            $v->addError('description', 'Description is too long');
        }
        if (isset($input['status_reason']) && is_string($input['status_reason'])) {
            $input['status_reason'] = trim(strip_tags($input['status_reason']));
        }

        $errors = $v->errors();
        if (array_key_exists('status', $input)) {
            $statusCode = trim((string)$input['status']);
            if ($statusCode !== '' && !$this->isAllowedTaskStatus($statusCode, (int)($authUser['user']['organization_id'] ?? 0))) {
                $errors['status'][] = $this->t('task/messages.invalid_status');
            }
        }
        if (isset($input['status_reason']) && mb_strlen((string)$input['status_reason']) > 1000) {
            $errors['status_reason'][] = $this->t('common/messages.validation_error');
        }

        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        $clientCheck = $this->validateDirectClient((string)($input['client_public_id'] ?? ''), $authUser['user']);
        if ($clientCheck !== null) {
            return $clientCheck;
        }

        /** @var TaskService $service */
        $service = $this->container->get('service.task');
        $before = $service->get((string)$params['public_id'], $authUser['user']);
        $item = $service->update((string)$params['public_id'], $input, (int)$authUser['user']['id'], $authUser['user']);
        if (is_array($item) && isset($item['_fenced_before']) && is_array($item['_fenced_before'])) {
            $before = $item['_fenced_before'];
            unset($item['_fenced_before']);
        }

        if (in_array($item, ['TASK_LEASED', 'TASK_LEASE_OWNERSHIP_LOST', 'TASK_WRITE_CONFLICT', 'TASK_WRITE_FENCING_UNAVAILABLE'], true)) {
            return $this->error((string)$item, $this->t('task/messages.lease_conflict'), 409);
        }
        if ($item === 'ROW_VERSION_CONFLICT') {
            $currentTask = $service->get((string)$params['public_id'], $authUser['user']);
            return $this->rowVersionConflict($this->t('task/messages.row_version_conflict'), is_array($currentTask) ? $currentTask : null);
        }
        if ($item === 'DESCRIPTION_TOO_LONG') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'description' => ['Description is too long'],
            ]);
        }
        if ($item === 'PROJECT_NOT_FOUND') {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }
        // PRJ-434: `PATCH {assignee_user_public_id}` used to answer TASK_UPDATED
        // while changing nothing; an unknown assignee now fails loudly.
        if ($item === 'ASSIGNEE_NOT_FOUND') {
            return $this->error('ASSIGNEE_NOT_FOUND', $this->t('task/messages.assignee_not_found'), 404, [
                'assignee_user_public_id' => [$this->t('task/messages.assignee_not_found')],
            ]);
        }
        if ($item === 'PARENT_TASK_NOT_FOUND') {
            return $this->error('PARENT_TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'parent_task_public_id' => [$this->t('common/messages.task_not_found')],
            ]);
        }
        if ($item === 'INVALID_PARENT_TASK') {
            return $this->error('INVALID_PARENT_TASK', $this->t('common/messages.validation_error'), 422, [
                'parent_task_public_id' => [$this->t('common/messages.validation_error')],
            ]);
        }
        if ($item === 'CYCLIC_DEPENDENCY_DETECTED') {
            return $this->error('CYCLIC_DEPENDENCY_DETECTED', $this->t('task/messages.cyclic_dependency'), 422, [
                'parent_task_public_id' => [$this->t('task/messages.cyclic_dependency')],
            ]);
        }
        if ($item === 'VERIFICATION_EVIDENCE_REQUIRED') {
            return $this->error('VERIFICATION_EVIDENCE_REQUIRED', $this->t('common/messages.validation_error'), 422, [
                'verification_evidence' => [$this->t('common/messages.validation_error')],
            ]);
        }
        if ($item === 'TASK_KEY_FIELD_NOT_EDITABLE') {
            return $this->error('TASK_KEY_FIELD_NOT_EDITABLE', $this->t('task/messages.not_editable', 'Task key fields are not editable'), 422, [
                'task_key' => [$this->t('task/messages.not_editable', 'Task key fields are not editable')],
            ]);
        }
        if ($item === 'FORBIDDEN_TASK_IDENTITY_EDIT') {
            return $this->error('FORBIDDEN_TASK_IDENTITY_EDIT', $this->t('task/messages.identity_edit_forbidden'), 403, [
                'task' => [$this->t('task/messages.identity_edit_forbidden')],
            ]);
        }
        if (!$item || !is_array($item)) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404);
        }

        try {
            if (isset($input['status']) && (string)$input['status'] !== (string)($before['status_code'] ?? '')) {
                $this->fireWorkflowTrigger('task_status_changed', $item, $authUser['user'], [
                    'previous_status' => $before['status_code'] ?? null,
                    'new_status' => (string)$input['status'],
                ]);
                $this->dispatchModuleHook(ModuleEvents::TASK_STATUS_CHANGED, [
                    'task_id' => (int)($item['id'] ?? 0),
                    'task_public_id' => (string)($item['public_id'] ?? ''),
                    'old_status' => (string)($before['status_code'] ?? ''),
                    'new_status' => (string)$input['status'],
                    'assignee_id' => (int)($item['assignee_user_id'] ?? 0),
                    'actor_id' => (int)($authUser['user']['id'] ?? 0),
                ]);
            }

            if ((int)($item['assignee_user_id'] ?? 0) !== (int)($before['assignee_user_id'] ?? 0)) {
                $this->dispatchModuleHook(ModuleEvents::TASK_ASSIGNEE_CHANGED, [
                    'task_id' => (int)($item['id'] ?? 0),
                    'task_public_id' => (string)($item['public_id'] ?? ''),
                    'old_assignee_id' => (int)($before['assignee_user_id'] ?? 0),
                    'new_assignee_id' => (int)($item['assignee_user_id'] ?? 0),
                    'status_code' => (string)($item['status_code'] ?? ''),
                    'actor_id' => (int)($authUser['user']['id'] ?? 0),
                ]);
            }

            $this->fireWorkflowTrigger('task_updated', $item, $authUser['user']);
            $this->dispatchModuleHook(ModuleEvents::TASK_UPDATED, [
                'task_id' => (int)($item['id'] ?? 0),
                'task_public_id' => (string)($item['public_id'] ?? ''),
                'status_code' => (string)($item['status_code'] ?? ''),
                'assignee_id' => (int)($item['assignee_user_id'] ?? 0),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
            ]);
        } catch (\Throwable $error) {
            AppLog::error('[TaskController::update] post-commit trigger/hook dispatch failed: ' . $error->getMessage());
        }

        // These reads/cache writes happen after TaskService committed the task.
        // A failure here must not report the committed status transition as a
        // failed PATCH: the caller would retry with an old row_version.
        try {
            $this->invalidateTaskCaches();
        } catch (\Throwable $error) {
            AppLog::error('[TaskController::update] post-commit task-cache invalidation failed: ' . $error->getMessage());
        }
        try {
            $item = $this->attachCustomFields($item, $authUser['user']);
        } catch (\Throwable $error) {
            AppLog::error('[TaskController::update] post-commit custom-field read failed for task '
                . (string)($item['public_id'] ?? '') . ': ' . $error->getMessage());
            $item['custom_fields'] = [];
        }

        return $this->success('TASK_UPDATED', $this->t('task/messages.updated'), [
            'task' => $item,
        ], meta: [
            'row_version' => (int)($item['row_version'] ?? 1),
        ]);
    }

    public function getByKey(array $params): \Api\System\Library\Http\JsonResponse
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

        $key = trim((string)($params['task_key'] ?? $this->request()->input('key', '')));
        if ($key === '') {
            return $this->error('TASK_KEY_INVALID', $this->t('task/messages.invalid_task_key', 'Invalid task key'), 422);
        }

        /** @var TaskService $service */
        $service = $this->container->get('service.task');
        $item = $service->getByTaskKey($key, $authUser['user']);

        if (!$item) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404);
        }

        $item = (new FinancialFieldPolicy())->filterRow($item, $authUser['user'], 'task.detail');
        $item = $this->attachCustomFields($item, $authUser['user']);

        return $this->success('TASK_DETAIL', $this->t('task/messages.detail'), [
            'task' => $item,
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

        /** @var TaskService $service */
        $service = $this->container->get('service.task');
        $before = $service->get((string)$params['public_id'], $authUser['user']);

        // `?purge=1` removes an already deleted task for good (PRJ-436); it shares
        // the DELETE route with the soft delete so the OpenAPI documents the gate
        // diffs stay untouched.
        $input = $this->request()->allInput();
        $purgeRequested = ($input['purge'] ?? null) === '1' || ($input['purge'] ?? null) === 1 || ($input['purge'] ?? null) === true;
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'task');
        if ($precondition !== null) {
            return $precondition;
        }
        if ($purgeRequested && (isset($input['row_version']) || !empty($authUser['user']['api_key_public_id']))) {
            return $this->error('PURGE_NOT_SUPPORTED', $this->t('common/messages.purge_not_supported'), 403);
        }
        if ($purgeRequested) {
            /** @var PurgeService $purge */
            $purge = $this->container->get('service.purge');
            $result = $purge->purgeTask((string)$params['public_id'], $authUser['user']);
            if (($result['ok'] ?? false) !== true) {
                return $this->error(
                    (string)($result['code'] ?? 'PURGE_FAILED'),
                    (string)($result['message'] ?? 'Purge failed'),
                    (int)($result['status'] ?? 400)
                );
            }
            $this->dispatchModuleHook(ModuleEvents::TASK_DELETED, [
                'task_id' => (int)($before['id'] ?? 0),
                'task_public_id' => (string)($params['public_id'] ?? ''),
                'status_code' => (string)($before['status_code'] ?? ''),
                'assignee_id' => (int)($before['assignee_user_id'] ?? 0),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
            ]);
            $this->invalidateTaskCaches();

            return $this->success('TASK_PURGED', $this->t('task/messages.deleted'), [
                'removed' => $result['removed'] ?? [],
            ]);
        }

        $ok = $service->delete((string)$params['public_id'], $authUser['user'], $input['row_version'] ?? null);
        if ($ok === 'ROW_VERSION_CONFLICT') {
            return $this->rowVersionConflict($this->t('task/messages.row_version_conflict'));
        }
        if (!$ok) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        $this->dispatchModuleHook(ModuleEvents::TASK_DELETED, [
            'task_id' => (int)($before['id'] ?? 0),
            'task_public_id' => (string)($params['public_id'] ?? ''),
            'status_code' => (string)($before['status_code'] ?? ''),
            'assignee_id' => (int)($before['assignee_user_id'] ?? 0),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);

        $this->invalidateTaskCaches();

        return $this->success('TASK_DELETED', $this->t('task/messages.deleted'));
    }

    public function comments(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var TaskService $taskService */
        $taskService = $this->container->get('service.task');
        $task = $taskService->get((string)$params['public_id'], $authUser['user']);
        if (!$task) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        /** @var CommentService $service */
        $service = $this->container->get('service.comment');
        $result = $service->listByTask((string)$params['public_id'], $this->request()->allInput(), $authUser['user']);

        return $this->success('COMMENT_LIST', $this->t('task/messages.comment_list'), [
            'items' => $result['items'],
        ], meta: $result['meta']);
    }

    public function addComment(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'body', $this->t('common/messages.field_required'))
            ->maxLen($input, 'body', 8000, $this->t('task/messages.max_8000'));
        if (array_key_exists('visibility', $input)) {
            // Optional: lets an internal author mark a reply as client-visible right
            // away instead of posting internal-only and toggling it afterward. A
            // guest's own comments are force-overridden to 'client' regardless of
            // this value by CommentService::createByTask(), so this only actually
            // matters for internal authors.
            $v->enum($input, 'visibility', ['internal', 'client'], $this->t('comment/messages.invalid_visibility'));
        }

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        $input['body'] = (new HtmlSanitizer())->sanitize((string)$input['body']);
        if (trim((string)$input['body']) === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'body' => [$this->t('common/messages.field_required')],
            ]);
        }

        /** @var TaskService $taskService */
        $taskService = $this->container->get('service.task');
        $task = $taskService->get((string)$params['public_id'], $authUser['user']);
        if (!$task) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        /** @var CommentService $service */
        $service = $this->container->get('service.comment');
        $comment = $service->createByTask((string)$params['public_id'], $input, (int)$authUser['user']['id'], $authUser['user']);

        if (!$comment) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        $this->dispatchModuleHook(ModuleEvents::COMMENT_ADDED, [
            'comment_public_id' => (string)($comment['public_id'] ?? ''),
            'task_public_id' => (string)($comment['task_public_id'] ?? (string)$params['public_id']),
            'project_public_id' => (string)($comment['project_public_id'] ?? ''),
            'author_id' => (int)($comment['author_user_id'] ?? 0),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);

        return $this->success('COMMENT_CREATED', $this->t('task/messages.comment_created'), $comment, 201);
    }

    public function bulkUpdate(): \Api\System\Library\Http\JsonResponse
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
        $versionError = TaskBulkService::versionError($input, trim((string)($authUser['user']['api_key_public_id'] ?? '')) !== '');
        if ($versionError !== null) {
            return $this->error($versionError, 'Provide one positive integer in row_versions per distinct task ID.', $versionError === 'ROW_VERSION_REQUIRED' ? 428 : 400);
        }
        $taskPublicIds = (array)($input['task_public_ids'] ?? []);
        $changes = (array)($input['changes'] ?? []);
        if (!isset($changes['status']) && isset($changes['status_code']) && is_string($changes['status_code'])) {
            $changes['status'] = trim($changes['status_code']);
            $input['changes'] = $changes;
        }

        // SEC-013: Limit bulk operations to prevent resource exhaustion
        $maxItems = 100;
        if (count($taskPublicIds) > $maxItems) {
            return $this->error('TOO_MANY_ITEMS', sprintf($this->t('task/messages.too_many_tasks', 'Too many tasks. Maximum %d allowed per bulk operation.'), $maxItems), 422, [
                'task_public_ids' => [sprintf($this->t('task/messages.too_many_ids', 'Up to %d task IDs allowed per request'), $maxItems)],
            ]);
        }

        $errors = [];
        if ($taskPublicIds === []) {
            $errors['task_public_ids'][] = $this->t('task/messages.task_ids_required');
        }

        $hasChange = false;
        foreach (['status', 'priority', 'archived', 'assignee_user_public_id', 'assignee_user_id', 'add_tag_public_ids', 'remove_tag_public_ids'] as $key) {
            if (array_key_exists($key, $changes)) {
                $hasChange = true;
                break;
            }
        }
        if (!$hasChange) {
            $errors['changes'][] = $this->t('task/messages.changes_required');
        }

        $v = new Validator();
        $v->enum($changes, 'priority', ['low', 'normal', 'high', 'urgent'], $this->t('task/messages.invalid_priority'));
        if ($v->fails()) {
            $errors = array_merge($errors, $v->errors());
        }
        if (array_key_exists('status', $changes)) {
            $statusCode = trim((string)$changes['status']);
            if ($statusCode !== '' && !$this->isAllowedTaskStatus($statusCode, (int)($authUser['user']['organization_id'] ?? 0))) {
                $errors['status'][] = $this->t('task/messages.invalid_status');
            }
        }

        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        /** @var TaskService $taskService */
        $taskService = $this->container->get('service.task');
        // Snapshot the previous status and assignee so TASK_STATUS_CHANGED and
        // TASK_ASSIGNEE_CHANGED can be reported truthfully after the bulk apply
        // (the service only returns the new state).
        $previousStatuses = [];
        $previousAssignees = [];
        foreach ($taskPublicIds as $taskPublicId) {
            $before = $taskService->get((string)$taskPublicId, $authUser['user']);
            if (is_array($before)) {
                $previousStatuses[(string)$taskPublicId] = (string)($before['status_code'] ?? '');
                $previousAssignees[(string)$taskPublicId] = (int)($before['assignee_user_id'] ?? 0);
            }
        }

        /** @var TaskBulkService $service */
        $service = $this->container->get('service.task_bulk');
        $result = $service->apply($input, $authUser['user']);
        if ($result === 'TASK_IDS_REQUIRED') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'task_public_ids' => [$this->t('task/messages.task_ids_required')],
            ]);
        }
        if ($result === 'ASSIGNEE_NOT_FOUND') {
            return $this->error('ASSIGNEE_NOT_FOUND', $this->t('task/messages.assignee_not_found'), 404, [
                'assignee_user_public_id' => [$this->t('task/messages.assignee_not_found')],
            ]);
        }

        // A bulk update must be observable exactly like N single updates: fire the
        // per-task module hooks (and with them the webhook subscriptions) and the
        // workflow triggers for every task the service actually changed.
        foreach ((array)($result['updated'] ?? []) as $row) {
            $taskPublicId = (string)($row['task_public_id'] ?? '');
            if ($taskPublicId === '') {
                continue;
            }
            $task = $taskService->get($taskPublicId, $authUser['user']);
            if (!is_array($task)) {
                continue;
            }

            $previousStatus = $previousStatuses[$taskPublicId] ?? null;
            $newStatus = array_key_exists('status', $changes) ? (string)$changes['status'] : null;
            if ($newStatus !== null && $previousStatus !== null && $newStatus !== $previousStatus) {
                $this->fireWorkflowTrigger('task_status_changed', $task, $authUser['user'], [
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus,
                ]);
                $this->dispatchModuleHook(ModuleEvents::TASK_STATUS_CHANGED, [
                    'task_id' => (int)($task['id'] ?? 0),
                    'task_public_id' => $taskPublicId,
                    'old_status' => (string)$previousStatus,
                    'new_status' => $newStatus,
                    'assignee_id' => (int)($task['assignee_user_id'] ?? 0),
                    'actor_id' => (int)($authUser['user']['id'] ?? 0),
                    'bulk' => true,
                ]);
            }

            $previousAssignee = $previousAssignees[$taskPublicId] ?? null;
            $newAssignee = (int)($task['assignee_user_id'] ?? 0);
            if ($previousAssignee !== null && $previousAssignee !== $newAssignee) {
                $this->dispatchModuleHook(ModuleEvents::TASK_ASSIGNEE_CHANGED, [
                    'task_id' => (int)($task['id'] ?? 0),
                    'task_public_id' => $taskPublicId,
                    'old_assignee_id' => $previousAssignee,
                    'new_assignee_id' => $newAssignee,
                    'status_code' => (string)($task['status_code'] ?? ''),
                    'actor_id' => (int)($authUser['user']['id'] ?? 0),
                    'bulk' => true,
                ]);
            }

            $this->fireWorkflowTrigger('task_updated', $task, $authUser['user']);
            $this->dispatchModuleHook(ModuleEvents::TASK_UPDATED, [
                'task_id' => (int)($task['id'] ?? 0),
                'task_public_id' => $taskPublicId,
                'status_code' => (string)($task['status_code'] ?? ''),
                'assignee_id' => (int)($task['assignee_user_id'] ?? 0),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
                'bulk' => true,
            ]);
        }

        $this->invalidateTaskCaches();

        return $this->success('TASK_BULK_UPDATED', $this->t('task/messages.bulk_updated'), [
            'summary' => $result['summary'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ]);
    }

    public function move(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'task');
        if ($precondition !== null) {
            return $precondition;
        }
        $errors = [];
        if (empty($input['to_status']) && empty($input['to_status_public_id'])) {
            $errors['to_status'][] = $this->t('task/messages.to_status_required');
        }
        if ($errors !== []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $errors);
        }

        /** @var TaskBoardService $service */
        $service = $this->container->get('service.task_board');
        $item = $service->move((string)$params['public_id'], $input, $authUser['user']);
        if ($item === null) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404);
        }
        if ($item === 'ROW_VERSION_CONFLICT') {
            $currentTask = $this->container->get('service.task')->get((string)$params['public_id'], $authUser['user']);
            return $this->rowVersionConflict($this->t('task/messages.row_version_conflict'), is_array($currentTask) ? $currentTask : null);
        }
        if ($item === 'STATUS_REQUIRED') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'to_status' => [$this->t('task/messages.to_status_required')],
            ]);
        }
        if ($item === 'INVALID_STATUS') {
            return $this->error('INVALID_STATUS', $this->t('task/messages.invalid_status'), 422, [
                'to_status' => [$this->t('task/messages.invalid_status')],
            ]);
        }
        if ($item === 'WIP_LIMIT_EXCEEDED') {
            return $this->error('WIP_LIMIT_EXCEEDED', $this->t('task/messages.wip_limit_exceeded', 'WIP limit exceeded for this column'), 422);
        }
        if (in_array($item, ['TASK_LEASED', 'TASK_LEASE_OWNERSHIP_LOST', 'TASK_WRITE_CONFLICT', 'TASK_WRITE_FENCING_UNAVAILABLE'], true)) {
            return $this->error((string)$item, $this->t('task/messages.lease_conflict'), 409);
        }
        if (is_string($item)) {
            return $this->error('TASK_MOVE_FAILED', $this->t('task/messages.lease_conflict'), 409);
        }
        if (!is_array($item)) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404);
        }

        $this->invalidateTaskCaches();

        return $this->success('TASK_MOVED', $this->t('task/messages.moved'), [
            'task' => $item,
        ], meta: [
            'row_version' => (int)($item['row_version'] ?? 1),
        ]);
    }

    private function fireWorkflowTrigger(string $trigger, array $task, array $actor, array $extra = []): void
    {
        try {
            // Load task tags
            $taskTagIds = [];
            try {
                $tagService = $this->container->get('service.tag');
                $tags = $tagService->listTaskTags((string)($task['public_id'] ?? ''), $actor);
                if (is_array($tags)) {
                    $taskTagIds = array_map(static fn(array $t): string => (string)($t['public_id'] ?? ''), $tags);
                }
            } catch (\Throwable $e) {
            AppLog::error('[TaskController::fireWorkflowTrigger] tag loading failed: ' . $e->getMessage());
                $taskTagIds = [];
            }
            $wf = $this->container->get('service.workflow');
            $context = array_merge([
                'task_id' => (int)($task['id'] ?? 0),
                'task_public_id' => (string)($task['public_id'] ?? ''),
                'task_title' => (string)($task['title'] ?? ''),
                'task_status' => (string)($task['status_code'] ?? ''),
                'task_assignee_id' => (int)($task['assignee_user_id'] ?? 0),
                'project_id' => (int)($task['project_id'] ?? 0),
                'actor_id' => (int)($actor['id'] ?? 0),
                'actor_public_id' => (string)($actor['public_id'] ?? ''),
                'task_tags' => $taskTagIds,
            ], $extra);
            $wf->fireTrigger($trigger, $context);
        } catch (\Throwable $e) {
            AppLog::error('[TaskController::fireWorkflowTrigger][' . ($task['public_id'] ?? '') . '] Workflow trigger failed: ' . $e->getMessage());
        }
    }

    /**
     * Dispatch a module-level hook (registered through ServiceProviderRegistry /
     * the module HookManager) so optional modules can react to task lifecycle
     * events without touching the core task flow.
     *
     * @param array<string, mixed> $payload
     */
    private function isAllowedTaskStatus(string $statusCode, ?int $organizationId = null): bool
    {
        if (in_array($statusCode, ['new', 'todo', 'in_progress', 'review', 'blocked', 'done', 'completed', 'canceled', 'cancelled'], true)) {
            return true;
        }

        /** @var StatusRepository $statuses */
        $statuses = $this->container->get('repository.status');
        $status = $statuses->findByScopeAndCode('task', $statusCode, $organizationId);

        return $status !== null && (int)($status['is_active'] ?? 1) === 1;
    }

    /**
     * Validate a direct task-to-client link (3.2): the client must exist and be visible to the actor.
     * Returns an error response when the public_id is provided but not resolvable, otherwise null.
     */
    private function validateDirectClient(string $clientPublicId, array $actor): ?\Api\System\Library\Http\JsonResponse
    {
        $clientPublicId = trim($clientPublicId);
        if ($clientPublicId === '') {
            return null;
        }

        /** @var CounterpartyService $counterparties */
        $counterparties = $this->container->get('service.counterparty');
        if ($counterparties->get($clientPublicId, $actor) === null) {
            $message = $this->t('common/messages.client_not_found', 'Client not found');

            return $this->error('CLIENT_NOT_FOUND', $message, 404, [
                'client_public_id' => [$message],
            ]);
        }

        return null;
    }

    /**
     * Invalidate every cache that reflects task data: the task list itself and
     * the page payloads (kanban board, dashboard) that render task lists and
     * per-status counters — so the UI never stays stale after a mutation.
     */
    /**
     * Atomic patch or safe section append for tasks.description to avoid full-body
     * 409 rewrite loops when multiple workers update separate sections.
     */
    public function patchDescription(array $params): \Api\System\Library\Http\JsonResponse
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
        $publicId = (string)($params['public_id'] ?? '');

        /** @var TaskService $service */
        $service = $this->container->get('service.task');
        $existing = $service->get($publicId, $actor);
        if (!$existing) {
            return $this->error('TASK_NOT_FOUND', $this->t('task/messages.not_found', 'Task not found'), 404);
        }

        $input = $this->request()->allInput();
        $mode = trim((string)($input['mode'] ?? 'patch'));
        $current = (string)($existing['description'] ?? '');

        if ($mode === 'append_section') {
            $heading = trim((string)($input['heading'] ?? ''));
            $body = trim((string)($input['body'] ?? ''));
            if ($heading === '' || mb_strlen($heading, 'UTF-8') > 160 || $body === '') {
                return $this->error('VALIDATION_ERROR', 'heading (1..160 chars) and non-empty body are required', 422);
            }
            $section = '## ' . strip_tags($heading) . "\n" . $body;
            $nextDescription = trim($current) === '' ? $section : (rtrim($current) . "\n\n" . $section);
        } elseif ($mode === 'patch') {
            $patches = $input['patches'] ?? null;
            if (!is_array($patches) || !array_is_list($patches)) {
                return $this->error('VALIDATION_ERROR', 'patches must be a non-empty list of {search, replace} objects', 422);
            }
            $patchResult = (new \Api\System\Library\Service\DocumentPatchService())->applyPatches($current, $patches);
            if (empty($patchResult['ok'])) {
                return $this->error(
                    (string)($patchResult['error'] ?? 'PATCH_FAILED'),
                    'Description patch could not be applied',
                    422,
                    isset($patchResult['patch_index']) ? ['patch_index' => [(string)$patchResult['patch_index']]] : []
                );
            }
            $nextDescription = (string)($patchResult['content'] ?? $current);
        } else {
            return $this->error('VALIDATION_ERROR', 'mode must be patch or append_section', 422);
        }

        if (strlen($nextDescription) > 102400) {
            return $this->error('DESCRIPTION_TOO_LARGE', 'Description exceeds 100 KiB limit', 422);
        }

        $updatePayload = ['description' => $nextDescription];
        if (array_key_exists('row_version', $input)) {
            $updatePayload['row_version'] = (int)$input['row_version'];
        }
        $updated = $service->update($publicId, $updatePayload, (int)($actor['id'] ?? 0), $actor);
        if (!is_array($updated)) {
            return $this->error('TASK_UPDATE_FAILED', 'Unable to update task description', 422, ['reason' => [(string)$updated]]);
        }
        $this->invalidateTaskCaches();

        return $this->success('TASK_DESCRIPTION_PATCHED', 'Task description updated', [
            'public_id' => $publicId,
            'mode' => $mode,
            'description' => (string)($updated['description'] ?? $nextDescription),
            'row_version' => (int)($updated['row_version'] ?? 1),
        ]);
    }

    private function invalidateTaskCaches(): void
    {
        $this->invalidateCache('task');
        $this->invalidateCache('page');
    }

    private function attachCustomFields(array $task, array $actor): array
    {
        if ($this->container->has('service.custom_field')) {
            /** @var \Api\System\Library\Service\CustomFieldService $cfService */
            $cfService = $this->container->get('service.custom_field');
            $customFields = $cfService->valuesForEntity('task', (string)($task['public_id'] ?? ''), $actor);
            $task['custom_fields'] = is_array($customFields) ? $customFields : [];
        } else {
            $task['custom_fields'] = [];
        }

        return $task;
    }
}
