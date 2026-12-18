<?php
declare(strict_types=1);

namespace Api\Controller\Custom_field;

use Api\Controller\Common\BaseController;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\CustomFieldService;
use Api\System\Library\Validation\Validator;

final class CustomFieldController extends BaseController
{
    private const SCOPES = ['task', 'project', 'client', 'company', 'contact', 'user'];
    private const TYPES = ['text', 'textarea', 'number', 'boolean', 'date', 'datetime', 'select', 'multiselect', 'url', 'email', 'phone'];

    public function list(): \Api\System\Library\Http\JsonResponse
    {
        if (!$this->user()) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $cache = $this->cacheApi();
        if ($cache !== null) {
            ksort($input);
            $cachePayload = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $cacheKey = 'list:' . $this->organizationContextCacheKey() . ':' . hash('sha256', $cachePayload !== false ? $cachePayload : serialize($input));
            $result = $cache->remember('custom_field', $cacheKey, 60, function () use ($input) {
                /** @var CustomFieldService $service */
                $service = $this->container->get('service.custom_field');
                return $service->list($input);
            });
        } else {
            /** @var CustomFieldService $service */
            $service = $this->container->get('service.custom_field');
            $result = $service->list($input);
        }

        return $this->success('CUSTOM_FIELD_LIST', $this->t('custom_field/messages.list'), [
            'items' => $result['items'],
        ], meta: $result['meta']);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'scope', $this->t('common/messages.field_required'))
            ->require($input, 'code', $this->t('common/messages.field_required'))
            ->require($input, 'title', $this->t('common/messages.field_required'))
            ->require($input, 'type', $this->t('common/messages.field_required'))
            ->enum($input, 'scope', self::SCOPES, $this->t('custom_field/messages.invalid_scope'))
            ->enum($input, 'type', self::TYPES, $this->t('custom_field/messages.invalid_type'))
            ->maxLen($input, 'code', 64, $this->t('custom_field/messages.max_64'))
            ->maxLen($input, 'title', 255, $this->t('custom_field/messages.max_255'));

        if (isset($input['options']) && !is_array($input['options'])) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'options' => [$this->t('custom_field/messages.options_array')],
            ]);
        }
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var CustomFieldService $service */
        $service = $this->container->get('service.custom_field');
        $item = $service->create($input);
        if ($item === 'FIELD_CODE_EXISTS') {
            return $this->error('CUSTOM_FIELD_CODE_EXISTS', $this->t('custom_field/messages.code_exists'), 409, [
                'code' => [$this->t('custom_field/messages.code_exists')],
            ]);
        }
        $this->invalidateCache('custom_field');


        $this->dispatchModuleHook(ModuleEvents::CUSTOM_FIELD_CREATED, [
            'field_public_id' => (string)($item['public_id'] ?? ''),
            'scope' => (string)($item['scope'] ?? ''),
            'code' => (string)($item['code'] ?? ''),
            'type' => (string)($item['field_type'] ?? $item['type'] ?? ''),
            'actor_id' => (int)($authUser['user']['id'] ?? 0),
        ]);
        return $this->success('CUSTOM_FIELD_CREATED', $this->t('custom_field/messages.created'), [
            'field' => $item,
        ], 201);
    }

    public function get(array $params): \Api\System\Library\Http\JsonResponse
    {
        if (!$this->user()) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $publicId = (string)$params['public_id'];
        $cache = $this->cacheApi();
        if ($cache !== null) {
            $item = $cache->remember('custom_field', 'get:' . $this->organizationContextCacheKey() . ':' . hash('sha256', $publicId), 60, function () use ($publicId) {
                /** @var CustomFieldService $service */
                $service = $this->container->get('service.custom_field');
                return $service->get($publicId);
            });
        } else {
            /** @var CustomFieldService $service */
            $service = $this->container->get('service.custom_field');
            $item = $service->get($publicId);
        }
        if (!$item) {
            return $this->error('CUSTOM_FIELD_NOT_FOUND', $this->t('custom_field/messages.not_found'), 404);
        }

        return $this->success('CUSTOM_FIELD_DETAIL', $this->t('custom_field/messages.detail'), [
            'field' => $item,
        ]);
    }

    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, (array)($auth['user'] ?? []), 'custom_field');
        if ($precondition !== null) {
            return $precondition;
        }
        $v = new Validator();
        $v->enum($input, 'scope', self::SCOPES, $this->t('custom_field/messages.invalid_scope'))
            ->enum($input, 'type', self::TYPES, $this->t('custom_field/messages.invalid_type'))
            ->maxLen($input, 'code', 64, $this->t('custom_field/messages.max_64'))
            ->maxLen($input, 'title', 255, $this->t('custom_field/messages.max_255'));
        if (isset($input['options']) && !is_array($input['options'])) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'options' => [$this->t('custom_field/messages.options_array')],
            ]);
        }
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var CustomFieldService $service */
        $service = $this->container->get('service.custom_field');
        $item = $service->update((string)$params['public_id'], $input);
        if ($item === 'ROW_VERSION_CONFLICT') {
            $current = $service->get((string)$params['public_id']);
            return $this->rowVersionConflict($this->t('common.messages.row_version_conflict'), is_array($current) ? $current : null);
        }
        if ($item === 'INVALID_ROW_VERSION') {
            return $this->error('INVALID_ROW_VERSION', $this->t('common.messages.invalid_row_version'), 400);
        }
        if ($item === 'FIELD_CODE_EXISTS') {
            return $this->error('CUSTOM_FIELD_CODE_EXISTS', $this->t('custom_field/messages.code_exists'), 409, [
                'code' => [$this->t('custom_field/messages.code_exists')],
            ]);
        }
        if (!$item) {
            return $this->error('CUSTOM_FIELD_NOT_FOUND', $this->t('custom_field/messages.not_found'), 404);
        }
        $this->dispatchModuleHook(ModuleEvents::CUSTOM_FIELD_UPDATED, [
            'field_public_id' => (string)($item['public_id'] ?? $params['public_id']),
            'scope' => (string)($item['scope'] ?? ''),
            'code' => (string)($item['code'] ?? ''),
            'type' => (string)($item['field_type'] ?? $item['type'] ?? ''),
            'actor_id' => (int)($this->user()['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('custom_field');

        return $this->success('CUSTOM_FIELD_UPDATED', $this->t('custom_field/messages.updated'), [
            'field' => $item,
        ]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        if (!$this->user()) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        /** @var CustomFieldService $service */
        $service = $this->container->get('service.custom_field');
        $ok = $service->delete((string)$params['public_id']);
        if (!$ok) {
            return $this->error('CUSTOM_FIELD_NOT_FOUND', $this->t('custom_field/messages.not_found'), 404);
        }

        $this->dispatchModuleHook(ModuleEvents::CUSTOM_FIELD_DELETED, [
            'field_public_id' => (string)$params['public_id'],
            'actor_id' => (int)($this->user()['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('custom_field');

        return $this->success('CUSTOM_FIELD_DELETED', $this->t('custom_field/messages.deleted'), []);
    }

    public function values(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'entity_type', $this->t('common/messages.field_required'))
            ->require($input, 'entity_public_id', $this->t('common/messages.field_required'))
            ->maxLen($input, 'entity_type', 64, $this->t('custom_field/messages.max_64'))
            ->maxLen($input, 'entity_public_id', 64, $this->t('custom_field/messages.max_64'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        $entityType = (string)$input['entity_type'];
        $actor = $this->organizationScopedActor((array)($authUser['user'] ?? []));

        if (!$this->checkEntityPermission($entityType, false, $actor)) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var CustomFieldService $service */
        $service = $this->container->get('service.custom_field');
        $withDefinitions = !empty($input['with_definitions']) || !empty($input['all']);
        if ($withDefinitions) {
            $items = $service->valuesForEntity($entityType, (string)$input['entity_public_id'], $actor);
        } else {
            $items = $service->values($entityType, (string)$input['entity_public_id'], $actor);
        }
        if ($items === 'ENTITY_NOT_FOUND') {
            return $this->error('CUSTOM_FIELD_ENTITY_NOT_FOUND', $this->t('custom_field/messages.entity_not_found'), 404);
        }

        return $this->success('CUSTOM_FIELD_VALUES', $this->t('custom_field/messages.values'), [
            'items' => is_array($items) ? $items : [],
        ]);
    }

    public function setValues(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }

        $input = $this->request()->allInput();
        if (isset($input['values']) && is_string($input['values']) && trim($input['values']) !== '') {
            $decodedValues = json_decode($input['values'], true);
            if (is_array($decodedValues)) {
                $input['values'] = $decodedValues;
            }
        }
        $v = new Validator();
        $v->require($input, 'entity_type', $this->t('common/messages.field_required'))
            ->require($input, 'entity_public_id', $this->t('common/messages.field_required'))
            ->maxLen($input, 'entity_type', 64, $this->t('custom_field/messages.max_64'))
            ->maxLen($input, 'entity_public_id', 64, $this->t('custom_field/messages.max_64'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }
        if (!isset($input['values']) || !is_array($input['values']) || $input['values'] === []) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'values' => [$this->t('custom_field/messages.values_required')],
            ]);
        }

        $entityType = (string)$input['entity_type'];
        $actor = $this->organizationScopedActor((array)($authUser['user'] ?? []));

        if (!$this->checkEntityPermission($entityType, true, $actor)) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        /** @var CustomFieldService $service */
        $service = $this->container->get('service.custom_field');
        $result = $service->setValues(
            $entityType,
            (string)$input['entity_public_id'],
            (array)$input['values'],
            $actor
        );
        if ($result === 'ENTITY_NOT_FOUND') {
            return $this->error('CUSTOM_FIELD_ENTITY_NOT_FOUND', $this->t('custom_field/messages.entity_not_found'), 404);
        }
        if ($result === 'FIELD_NOT_FOUND') {
            return $this->error('CUSTOM_FIELD_NOT_FOUND', $this->t('custom_field/messages.any_field_not_found'), 404);
        }
        if (is_string($result)) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'value' => [$result],
            ]);
        }

        return $this->success('CUSTOM_FIELD_VALUES_SAVED', $this->t('custom_field/messages.values_saved'), $result);
    }

    private function checkEntityPermission(string $entityType, bool $isWrite, array $user): bool
    {
        /** @var \Api\System\Library\Service\AuthzService $authz */
        $authz = $this->container->get('service.authz');
        if ($authz->hasPermissions($user, ['settings.manage'])) {
            return true;
        }

        $readPermissions = [
            'task' => ['task.manage', 'task.view'],
            'project' => ['project.manage', 'project.view'],
            'client' => ['client.manage'],
            'company' => ['company.manage'],
            'contact' => ['contact.manage'],
            'user' => ['user.view', 'user.manage'],
        ];

        $writePermissions = [
            'task' => ['task.manage'],
            'project' => ['project.manage'],
            'client' => ['client.manage'],
            'company' => ['company.manage'],
            'contact' => ['contact.manage'],
            'user' => ['user.manage'],
        ];

        $perms = $isWrite ? ($writePermissions[$entityType] ?? []) : ($readPermissions[$entityType] ?? []);
        if ($perms === []) {
            return false;
        }

        return $authz->hasAnyPermissions($user, $perms);
    }

    public function listAlias(): \Api\System\Library\Http\JsonResponse { return $this->list(); }
    public function createAlias(): \Api\System\Library\Http\JsonResponse { return $this->create(); }
}
