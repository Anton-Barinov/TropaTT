<?php
declare(strict_types=1);

namespace Api\Controller\File;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\FileService;
use Throwable;

final class FileController extends BaseController
{
    public function listByTask(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $items = $service->listByEntity('task', (string)$params['public_id'], $authUser['user']);
        if ($items === null) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.task_not_found'), 404, [
                'task' => [$this->t('common/messages.task_not_found')],
            ]);
        }

        return $this->success('FILE_LIST', $this->t('file/messages.list'), [
            'items' => $items,
        ]);
    }

    public function listByClient(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $items = $service->listByEntity('counterparty', (string)($params['public_id'] ?? ''), $authUser['user']);
        if ($items === null) {
            return $this->error('CLIENT_NOT_FOUND', $this->t('client/messages.not_found', 'Клиент не найден'), 404, [
                'client' => [$this->t('client/messages.not_found', 'Клиент не найден')],
            ]);
        }

        return $this->success('FILE_LIST', $this->t('file/messages.list'), [
            'items' => $items,
        ]);
    }

    public function listByProject(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $items = $service->listByEntity('project', (string)($params['public_id'] ?? ''), $authUser['user']);
        if ($items === null) {
            return $this->error('PROJECT_NOT_FOUND', $this->t('common/messages.project_not_found'), 404, [
                'project' => [$this->t('common/messages.project_not_found')],
            ]);
        }

        return $this->success('FILE_LIST', $this->t('file/messages.list'), [
            'items' => $items,
        ]);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');

        try {
            $item = $service->create($this->request()->allInput(), $this->request()->files, (int)$authUser['user']['id'], $authUser['user']);

            $this->dispatchModuleHook(ModuleEvents::FILE_UPLOADED, [
                'file_public_id' => (string)($item['public_id'] ?? ''),
                'entity_type' => (string)($item['entity_type'] ?? ''),
                'entity_public_id' => (string)($item['entity_public_id'] ?? ''),
                'uploader_public_id' => (string)($item['uploader']['public_id'] ?? ''),
                'size_bytes' => (int)($item['size_bytes'] ?? 0),
                'actor_id' => (int)($authUser['user']['id'] ?? 0),
            ]);

            return $this->success('FILE_CREATED', $this->t('file/messages.created'), [
                'file' => $item,
            ], 201);
        } catch (Throwable $e) {
            if ($e->getMessage() === 'ENTITY_ACCESS_DENIED') {
                return $this->error('FORBIDDEN', $this->t('file/messages.linked_entity_forbidden'), 403, [
                    'file' => [$this->t('file/messages.linked_entity_forbidden')],
                ]);
            }

            // SEC-001: Forbidden file types rejected before disk write
            if ($e->getMessage() === 'FILE_TYPE_FORBIDDEN') {
                return $this->error('FILE_TYPE_FORBIDDEN', $this->t('file/messages.type_forbidden'), 422, [
                    'file' => [$this->t('file/messages.type_forbidden')],
                ]);
            }

            if ($e->getMessage() === 'FILE_TOO_LARGE') {
                $maxMb = (int)round($service->getMaxUploadSizeBytes() / (1024 * 1024));
                $msgTemplate = $this->t('file/messages.file_too_large', 'Файл слишком большой. Максимальный размер: :max МБ.');
                $msg = str_replace(':max', (string)$maxMb, $msgTemplate);
                return $this->error('FILE_TOO_LARGE', $msg, 422, [
                    'file' => [$msg],
                ]);
            }

            if ($e->getMessage() === 'FILE_REQUIRED') {
                return $this->error('FILE_REQUIRED', $this->t('file/messages.not_provided', 'Файл не передан'), 422, [
                    'file' => [$this->t('file/messages.not_provided', 'Файл не передан')],
                ]);
            }

            if ($e->getMessage() === 'FILE_PARTIAL_UPLOAD') {
                return $this->error('FILE_PARTIAL_UPLOAD', $this->t('file/messages.upload_error'), 422, [
                    'file' => ['File was only partially uploaded.'],
                ]);
            }

            AppLog::error('[FileController::create] ' . $e->getMessage());
            return $this->error('FILE_UPLOAD_ERROR', $this->t('file/messages.upload_error'), 422, [
                'file' => ['File upload failed. Check server logs for details.'],
            ]);
        }
    }

    public function get(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $file = $service->get((string)$params['public_id'], $authUser['user']);

        if (!$file || (int)($file['is_deleted'] ?? 0) === 1) {
            return $this->error('FILE_NOT_FOUND', $this->t('file/messages.not_found'), 404, [
                'file' => [$this->t('file/messages.not_found')],
            ]);
        }

        return $this->success('FILE_DETAIL', $this->t('file/messages.detail'), [
            'file' => $file,
        ]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $ok = $service->delete((string)$params['public_id'], $authUser['user']);

        if (!$ok) {
            return $this->error('FILE_NOT_FOUND', $this->t('file/messages.not_found'), 404, [
                'file' => [$this->t('file/messages.not_found')],
            ]);
        }

        return $this->success('FILE_DELETED', $this->t('file/messages.deleted'));
    }

    public function download(array $params): array
    {
        $authUser = $this->user();
        if (!$authUser) {
            return ['error' => 'UNAUTHORIZED'];
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return ['error' => 'ORGANIZATION_CONTEXT_NOT_FOUND'];
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var FileService $service */
        $service = $this->container->get('service.file');
        $result = $service->canDownloadInternal((string)$params['public_id'], $authUser['user']);
        if (!(bool)($result['ok'] ?? false)) {
            return ['error' => (string)($result['error'] ?? 'FILE_NOT_FOUND')];
        }

        return $result;
    }
}
