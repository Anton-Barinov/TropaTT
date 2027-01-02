<?php
declare(strict_types=1);

namespace Api\Controller\ApiClient;

use Api\Controller\Common\BaseController;
use Api\System\Library\Service\ApiClientService;
use Api\System\Library\Validation\Validator;

final class ApiClientController extends BaseController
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        // TROPATTCRM-606: the actor's organization scopes the listing.
        $result = $service->listClients($this->request()->allInput(), $auth['user']);

        return $this->success('API_CLIENT_LIST', $this->t('api_client/messages.list'), ['items' => $result['items']], meta: $result['meta']);
    }

    /**
     * Page options for the API-clients admin screen: the permission catalog an
     * actor may grant (title per code) and the actor's own permission codes.
     * The UI renders checkboxes defaulting to the actor's codes; the service
     * enforces server-side that a stored scope set can never exceed the actor.
     */
    public function options(): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->pageOptions($auth['user']);

        return $this->success('API_CLIENT_OPTIONS', $this->t('api_client/messages.list'), [
            'catalog' => $result['catalog'],
            'grantable_codes' => $result['grantable_codes'],
            'presets' => $result['presets'] ?? [],
            'default_preset' => $result['default_preset'] ?? 'read_only',
        ]);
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
        $v->require($input, 'title', $this->t('common/messages.field_required'))
            ->maxLen($input, 'title', 255, $this->t('api_client/messages.max_255'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        return $this->withIdempotency(function () use ($input, $auth): \Api\System\Library\Http\JsonResponse {
            /** @var ApiClientService $service */
            $service = $this->container->get('service.api_client');
            $result = $service->createClient($input, $auth['user']);
            if (!$result['ok']) {
                return $this->error((string)$result['code'], $this->t('api_client/messages.create_failed'), 403, [
                    'api_client' => [(string)$result['code']],
                ]);
            }

            return $this->success('API_CLIENT_CREATED', $this->t('api_client/messages.created'), ['api_client' => $result['client'], 'api_key' => $result['key'], 'plain_key' => $result['plain_key']], 201);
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $client = $service->getClient((string)$params['public_id'], $auth['user']);
        if (!$client) {
            return $this->error('API_CLIENT_NOT_FOUND', $this->t('api_client/messages.not_found'), 404, [
                'api_client' => [$this->t('api_client/messages.not_found')],
            ]);
        }

        return $this->success('API_CLIENT_GET', $this->t('api_client/messages.detail'), ['api_client' => $client]);
    }

    /**
     * Read-only effective-access preview for an API client ("what can this key see/do?").
     * Strictly scoped to the actor's organization and never exposes secrets or key hashes.
     */
    public function effectiveAccess(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $client = $service->getClient((string)$params['public_id'], $auth['user']);
        if (!$client) {
            return $this->error('API_CLIENT_NOT_FOUND', $this->t('api_client/messages.not_found'), 404, [
                'api_client' => [$this->t('api_client/messages.not_found')],
            ]);
        }

        $rawScopes = $client['scopes'] ?? [];
        if (is_string($rawScopes)) {
            $decoded = json_decode($rawScopes, true);
            $rawScopes = is_array($decoded) ? $decoded : [];
        }
        $scopes = array_values(array_unique(array_filter(array_map(
            static fn($s): string => is_string($s) ? trim($s) : '',
            is_array($rawScopes) ? $rawScopes : []
        ), static fn(string $s): bool => $s !== '')));
        sort($scopes);
        $scopeSet = array_fill_keys($scopes, true);

        $inheritsUser = $scopes === [];
        $hasWildcard = $inheritsUser || isset($scopeSet['*']);
        $hasScope = static fn(string $perm): bool => $hasWildcard || isset($scopeSet[$perm]);

        $canDelete = $hasWildcard;
        $canManageRoles = $hasScope('role.manage') || $hasScope('user.manage');
        $canReadFinance = $hasWildcard;
        $isWriteScope = $hasWildcard;
        foreach ($scopes as $sc) {
            if ($sc === '*' || str_ends_with($sc, '.delete')) {
                $canDelete = true;
            }
            if ($sc === '*' || str_starts_with($sc, 'finance.') || str_contains($sc, 'cost_rate') || str_contains($sc, 'bill_rate')) {
                $canReadFinance = true;
            }
            if ($sc === '*' || preg_match('/\.(create|update|delete|manage|write|coordinate)$/', $sc) === 1) {
                $isWriteScope = true;
            }
        }

        $apiConfigDir = dirname(__DIR__, 2) . '/config';
        $mcpPerms = is_file($apiConfigDir . '/mcp_permissions.php') ? require $apiConfigDir . '/mcp_permissions.php' : [];
        $mcpToolsets = is_file($apiConfigDir . '/mcp_toolsets.php') ? require $apiConfigDir . '/mcp_toolsets.php' : [];
        $toolsetSummary = [];
        if (is_array($mcpPerms) && is_array($mcpToolsets)) {
            foreach ($mcpToolsets as $profile => $meta) {
                $tools = is_array($meta['tools'] ?? null) ? $meta['tools'] : [];
                $allowed = 0;
                foreach ($tools as $toolName) {
                    if (!is_string($toolName) || !isset($mcpPerms[$toolName])) {
                        continue;
                    }
                    $entry = $mcpPerms[$toolName];
                    if (!empty($entry['root_only'])) {
                        continue;
                    }
                    $reqPerms = is_array($entry['permissions'] ?? null) ? $entry['permissions'] : [];
                    if ($reqPerms === []) {
                        continue;
                    }
                    $mode = (string)($entry['mode'] ?? 'all');
                    if ($mode === 'any') {
                        foreach ($reqPerms as $rp) {
                            if ($hasScope((string)$rp)) {
                                $allowed++;
                                break;
                            }
                        }
                    } else {
                        $allOk = true;
                        foreach ($reqPerms as $rp) {
                            if (!$hasScope((string)$rp)) {
                                $allOk = false;
                                break;
                            }
                        }
                        if ($allOk) {
                            $allowed++;
                        }
                    }
                }
                $toolsetSummary[(string)$profile] = [
                    'available_tools' => $allowed,
                    'total_tools' => count($tools),
                ];
            }
        }

        return $this->success('API_CLIENT_EFFECTIVE_ACCESS', $this->t('api_client/messages.detail'), [
            'api_client' => [
                'public_id' => (string)($client['public_id'] ?? ''),
                'title' => (string)($client['title'] ?? ''),
                'is_active' => (int)($client['is_active'] ?? 0) === 1,
                'inherits_user_permissions' => $inheritsUser,
                'proposal_only' => !empty($client['proposal_only']),
                'bound_resource_type' => $client['bound_resource_type'] ?? null,
                'bound_resource_id' => $client['bound_resource_id'] ?? null,
            ],
            'scopes' => $scopes,
            'capabilities' => [
                'can_delete' => $canDelete,
                'can_manage_roles' => $canManageRoles,
                'can_read_finance' => $canReadFinance,
                'can_coordinate_swarm' => $hasScope('swarm.coordinate'),
                'is_read_only' => !$isWriteScope,
            ],
            'toolsets' => $toolsetSummary,
        ]);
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->updateClient((string)$params['public_id'], $this->request()->allInput(), $auth['user']);
        if (!$result['ok']) {
            $status = (string)$result['code'] === 'API_CLIENT_NOT_FOUND' ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('api_client/messages.update_failed'), $status, [
                'api_client' => [(string)$result['code']],
            ]);
        }

        return $this->success('API_CLIENT_UPDATED', $this->t('api_client/messages.updated'), ['api_client' => $result['client']]);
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->deleteClient((string)$params['public_id'], $auth['user'], $this->request()->allInput());
        if (!$result['ok']) {
            $status = match ((string)$result['code']) {
                'API_CLIENT_NOT_FOUND' => 404,
                'API_CLIENT_HAS_ACTIVE_KEYS' => 409,
                default => 403,
            };
            return $this->error((string)$result['code'], $this->t('api_client/messages.delete_failed'), $status, [
                'api_client' => [(string)$result['code']],
            ]);
        }

        return $this->success('API_CLIENT_DELETED', $this->t('api_client/messages.deleted'));
    }

    public function listKeys(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->listKeys((string)$params['public_id'], $auth['user']);
        if (!$result['ok']) {
            return $this->error((string)$result['code'], $this->t('api_client/messages.not_found'), 404, [
                'api_client' => [$this->t('api_client/messages.not_found')],
            ]);
        }

        return $this->success('API_KEY_LIST', $this->t('api_client/messages.key_list'), [
            'api_client' => $result['client'],
            'items' => $result['items'],
        ]);
    }

    public function issueKey(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->issueKey((string)$params['public_id'], $this->request()->allInput(), $auth['user']);
        if (!$result['ok']) {
            $status = match ((string)$result['code']) {
                'INVALID_RESOURCE_BINDING' => 400,
                'API_CLIENT_NOT_FOUND', 'BOUND_RESOURCE_NOT_FOUND' => 404,
                'API_CLIENT_INACTIVE' => 409,
                default => 403,
            };
            return $this->error((string)$result['code'], $this->t('api_client/messages.key_issue_failed'), $status, [
                'api_key' => [(string)$result['code']],
            ]);
        }

        return $this->success('API_KEY_ISSUED', $this->t('api_client/messages.key_issued'), [
            'api_key' => $result['key'],
            'plain_key' => (string)$result['plain_key'],
        ], 201);
    }

    public function rotateKey(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->rotateKey((string)$params['public_id'], $this->request()->allInput(), $auth['user']);
        if (!$result['ok']) {
            $status = match ((string)$result['code']) {
                'INVALID_RESOURCE_BINDING' => 400,
                'API_KEY_NOT_FOUND' => 404,
                'FORBIDDEN' => 403,
                default => 409,
            };

            return $this->error((string)$result['code'], $this->t('api_client/messages.key_rotate_failed'), $status, [
                'api_key' => [(string)$result['code']],
            ]);
        }

        return $this->success('API_KEY_ROTATED', $this->t('api_client/messages.key_rotated'), [
            'api_key' => $result['key'],
            'plain_key' => (string)$result['plain_key'],
        ]);
    }

    public function revokeKey(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $result = $service->revokeKey((string)$params['public_id'], $auth['user']);
        if (!$result['ok']) {
            $status = match ((string)$result['code']) {
                'INVALID_RESOURCE_BINDING' => 400,
                'API_KEY_NOT_FOUND' => 404,
                'FORBIDDEN' => 403,
                default => 409,
            };

            return $this->error((string)$result['code'], $this->t('api_client/messages.key_revoke_failed'), $status, [
                'api_key' => [(string)$result['code']],
            ]);
        }

        return $this->success('API_KEY_REVOKED', $this->t('api_client/messages.key_revoked'), ['api_key' => $result['key']]);
    }

    public function keyUsage(array $params): \Api\System\Library\Http\JsonResponse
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

        /** @var ApiClientService $service */
        $service = $this->container->get('service.api_client');
        $limit = max(1, min(200, (int)$this->request()->input('limit', 50)));
        $result = $service->usage((string)$params['public_id'], $limit, $auth['user']);
        if (!$result['ok']) {
            return $this->error((string)$result['code'], $this->t('api_client/messages.key_not_found'), 404, [
                'api_key' => [$this->t('api_client/messages.key_not_found')],
            ]);
        }

        return $this->success('API_KEY_USAGE', $this->t('api_client/messages.key_usage'), [
            'api_key' => $result['key'],
            'logs' => $result['logs'],
        ]);
    }
}
