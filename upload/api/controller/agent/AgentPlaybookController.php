<?php
declare(strict_types=1);

namespace Api\Controller\Agent;

use Api\Controller\Common\BaseController;
use Api\Model\Agent\AgentPlaybookRepository;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\AgentPlaybookAdminService;

/**
 * Admin CRUD for workspace-scoped custom MCP playbooks (settings.manage).
 */
final class AgentPlaybookController extends BaseController
{
    private const FIELDS = ['name', 'title', 'description', 'body_markdown', 'is_enabled'];

    public function list(): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->list((int)$actor['organization_id']);
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'PLAYBOOK_LIST',
            $this->t('agent_playbook/messages.list', 'Custom MCP playbooks loaded'),
            ['items' => $result['items'] ?? []]
        );
    }

    public function get(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $playbook = $this->service()->get((int)$actor['organization_id'], (string)($params['public_id'] ?? ''));
        if ($playbook === null) {
            return $this->serviceError(['error' => 'PLAYBOOK_NOT_FOUND']);
        }
        return $this->success(
            'PLAYBOOK_DETAIL',
            $this->t('agent_playbook/messages.detail', 'Custom MCP playbook loaded'),
            ['playbook' => $playbook],
            200,
            ['row_version' => (int)($playbook['row_version'] ?? 1)]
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
            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            if (array_key_exists('change_note', $input)) {
                $data['change_note'] = $input['change_note'];
            }
            $result = $this->service()->create((int)$actor['organization_id'], (int)$actor['id'], $data);
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $playbook = $result['playbook'] ?? null;
            return $this->success(
                'PLAYBOOK_CREATED',
                $this->t('agent_playbook/messages.created', 'Custom MCP playbook created'),
                ['playbook' => $playbook],
                201,
                ['row_version' => (int)($playbook['row_version'] ?? 1)]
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
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'playbook');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent_playbook/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $data = [];
            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $data[$field] = $input[$field];
                }
            }
            if (array_key_exists('change_note', $input)) {
                $data['change_note'] = $input['change_note'];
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
            $playbook = $result['playbook'] ?? null;
            return $this->success(
                'PLAYBOOK_UPDATED',
                $this->t('agent_playbook/messages.updated', 'Custom MCP playbook updated'),
                ['playbook' => $playbook],
                200,
                ['row_version' => (int)($playbook['row_version'] ?? 1)]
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
                return $this->serviceError(['error' => 'PLAYBOOK_NOT_FOUND']);
            }
            return $this->success(
                'PLAYBOOK_DELETED',
                $this->t('agent_playbook/messages.deleted', 'Custom MCP playbook deleted'),
                ['deleted' => true]
            );
        });
    }

    public function versions(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->versions((int)$actor['organization_id'], (string)($params['public_id'] ?? ''));
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'PLAYBOOK_VERSION_LIST',
            $this->t('agent_playbook/messages.versions', 'Custom MCP playbook versions loaded'),
            $result
        );
    }

    public function version(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $result = $this->service()->version(
            (int)$actor['organization_id'],
            (string)($params['public_id'] ?? ''),
            (int)($params['version'] ?? 0)
        );
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'PLAYBOOK_VERSION_DETAIL',
            $this->t('agent_playbook/messages.version_detail', 'Custom MCP playbook version loaded'),
            $result
        );
    }

    public function diff(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        $input = $this->request()->allInput();
        $from = array_key_exists('from', $input) && $input['from'] !== '' ? (int)$input['from'] : null;
        $to = array_key_exists('to', $input) && $input['to'] !== '' ? (int)$input['to'] : null;
        $result = $this->service()->diff(
            (int)$actor['organization_id'],
            (string)($params['public_id'] ?? ''),
            $from,
            $to
        );
        if (isset($result['error'])) {
            return $this->serviceError($result);
        }
        return $this->success(
            'PLAYBOOK_VERSION_DIFF',
            $this->t('agent_playbook/messages.diff', 'Custom MCP playbook version diff loaded'),
            $result
        );
    }

    public function restore(array $params): JsonResponse
    {
        $actor = $this->authenticatedActor();
        if ($actor instanceof JsonResponse) {
            return $actor;
        }
        return $this->withIdempotency(function () use ($params, $actor): JsonResponse {
            $input = $this->request()->allInput();
            $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'playbook');
            if ($precondition !== null) {
                return $precondition;
            }
            $rowVersion = (int)($input['row_version'] ?? 0);
            if ($rowVersion < 1) {
                $message = $this->t('agent_playbook/messages.version_required', 'row_version is required.');
                return $this->error('ROW_VERSION_REQUIRED', $message, 428, ['row_version' => [$message]]);
            }
            $restoreInput = [];
            if (array_key_exists('change_note', $input)) {
                $restoreInput['change_note'] = $input['change_note'];
            }
            $result = $this->service()->restore(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                (string)($params['public_id'] ?? ''),
                $rowVersion,
                (int)($input['version'] ?? 0),
                $restoreInput
            );
            if (isset($result['error'])) {
                return $this->serviceError($result);
            }
            $playbook = $result['playbook'] ?? null;
            return $this->success(
                'PLAYBOOK_RESTORED',
                $this->t('agent_playbook/messages.restored', 'Custom MCP playbook restored'),
                ['playbook' => $playbook],
                200,
                ['row_version' => (int)($playbook['row_version'] ?? 1)]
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
            return $this->error('FORBIDDEN', $this->t('agent_playbook/messages.access_denied', 'Access denied.'), 403, [
                'access' => [$this->t('agent_playbook/messages.access_denied', 'Access denied.')],
            ]);
        }
        if ((int)($actor['id'] ?? 0) < 1 || (int)($actor['organization_id'] ?? 0) < 1) {
            return $this->error('PLAYBOOK_ACCESS_DENIED', $this->t('agent_playbook/messages.access_denied', 'Access denied.'), 403, [
                'workspace' => [$this->t('agent_playbook/messages.access_denied', 'Access denied.')],
            ]);
        }
        return $actor;
    }

    private function service(): AgentPlaybookAdminService
    {
        if ($this->container->has('service.agent_playbook_admin')) {
            $service = $this->container->get('service.agent_playbook_admin');
            if ($service instanceof AgentPlaybookAdminService) {
                return $service;
            }
        }
        return new AgentPlaybookAdminService(
            new AgentPlaybookRepository($this->container->get('db.pdo')),
            $this->container->get('logger') instanceof JsonLogger ? $this->container->get('logger') : new JsonLogger([]),
            $this->request()->requestId
        );
    }

    /** @param array<string,mixed> $result */
    private function serviceError(array $result): JsonResponse
    {
        $code = (string)($result['error'] ?? 'PLAYBOOK_FAILED');
        $message = match ($code) {
            'INVALID_PLAYBOOK_SECRET' => $this->t('agent_playbook/messages.secret'),
            'INVALID_PLAYBOOK_SELF_APPROVAL' => $this->t('agent_playbook/messages.review'),
            'PLAYBOOK_NOT_FOUND' => $this->t('agent_playbook/messages.not_found', 'Custom MCP playbook not found.'),
            'PLAYBOOK_VERSION_NOT_FOUND' => $this->t('agent_playbook/messages.version_not_found', 'Custom MCP playbook version not found.'),
            'PLAYBOOK_ACCESS_DENIED' => $this->t('agent_playbook/messages.access_denied', 'Access denied.'),
            'PLAYBOOK_VERSION_CONFLICT' => $this->t('agent_playbook/messages.version_conflict', 'The playbook was changed by another request. Reload and try again.'),
            'PLAYBOOK_NAME_TAKEN' => $this->t('agent_playbook/messages.name_taken', 'A playbook with this name already exists.'),
            'PLAYBOOK_NAME_RESERVED' => $this->t('agent_playbook/messages.name_reserved', 'This name is reserved for a built-in playbook.'),
            default => str_starts_with($code, 'INVALID_PLAYBOOK_') || $code === 'PLAYBOOK_NAME_RESERVED'
                ? $this->t('agent_playbook/messages.validation_error', 'Validation error.')
                : $this->t('agent_playbook/messages.operation_failed', 'Playbook operation failed.'),
        };
        $status = match (true) {
            $code === 'PLAYBOOK_NOT_FOUND', $code === 'PLAYBOOK_VERSION_NOT_FOUND' => 404,
            $code === 'PLAYBOOK_ACCESS_DENIED' => 403,
            $code === 'PLAYBOOK_VERSION_CONFLICT', $code === 'PLAYBOOK_NAME_TAKEN' => 409,
            $code === 'PLAYBOOK_NAME_RESERVED', $code === 'INVALID_PLAYBOOK_VERSION', str_starts_with($code, 'INVALID_PLAYBOOK_') => 422,
            default => 400,
        };
        $meta = [];
        if ($code === 'PLAYBOOK_VERSION_CONFLICT' && isset($result['current_row_version'])) {
            $meta['current_row_version'] = (int)$result['current_row_version'];
        }
        $errors = $status === 422 ? ['playbook' => [$message]] : [];
        return $this->error($code, $message, $status, $errors, $meta);
    }
}
