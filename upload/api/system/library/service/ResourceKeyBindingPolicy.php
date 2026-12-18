<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Enforces resource-level API key binding across REST, MCP, and deferred runs.
 * A bound key is restricted to a single immutable (type, public_id) target and
 * fails closed if the binding metadata is partial or malformed.
 */
final class ResourceKeyBindingPolicy
{
    /** @var string[] */
    public const ALLOWED_TYPES = ['project', 'task'];

    /** @var array<string,string[]> */
    private const REST_ALLOWLIST = [
        'project' => [
            'GET /api/v1/projects/{public_id}',
            'PATCH /api/v1/projects/{public_id}',
            'PUT /api/v1/projects/{public_id}',
            'GET /api/v1/projects/{public_id}/activity',
            'GET /api/v1/projects/{public_id}/members',
        ],
        'task' => [
            'GET /api/v1/tasks/{public_id}',
            'PATCH /api/v1/tasks/{public_id}',
            'PUT /api/v1/tasks/{public_id}',
            'DELETE /api/v1/tasks/{public_id}',
            'POST /api/v1/tasks/{public_id}/move',
            'GET /api/v1/tasks/{public_id}/activity',
            'GET /api/v1/tasks/{public_id}/comments',
            'POST /api/v1/tasks/{public_id}/comments',
        ],
    ];

    /** @var array<string,string[]> */
    private const MCP_DIRECT_ALLOWLIST = [
        'project' => ['crm_get_project', 'crm_update_project'],
        'task' => ['crm_get_task', 'crm_update_task', 'crm_move_task', 'crm_add_task_comment'],
    ];

    /** @var array<string,array{tool:string,actions:string[]}> */
    private const MCP_MEGA_ALLOWLIST = [
        'project' => ['tool' => 'crm_project', 'actions' => ['get', 'update']],
        'task' => ['tool' => 'crm_task', 'actions' => ['get', 'update', 'move', 'add_comment']],
    ];

    /**
     * @return array{ok:bool,code?:string,type:?string,public_id:?string}
     */
    public static function validateBinding(mixed $rawType, mixed $rawPublicId): array
    {
        $type = is_string($rawType) ? strtolower(trim($rawType)) : '';
        $publicId = is_string($rawPublicId) ? trim($rawPublicId) : '';

        if ($type === '' && $publicId === '') {
            if (($rawType !== null && $rawType !== '') || ($rawPublicId !== null && $rawPublicId !== '')) {
                return ['ok' => false, 'code' => 'INVALID_RESOURCE_BINDING', 'type' => null, 'public_id' => null];
            }
            return ['ok' => true, 'type' => null, 'public_id' => null];
        }

        if ($type === '' || $publicId === '') {
            return ['ok' => false, 'code' => 'INVALID_RESOURCE_BINDING', 'type' => null, 'public_id' => null];
        }

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            return ['ok' => false, 'code' => 'INVALID_RESOURCE_BINDING', 'type' => null, 'public_id' => null];
        }

        if (preg_match('/\A[a-z][a-z0-9_]{1,63}\z/i', $publicId) !== 1) {
            return ['ok' => false, 'code' => 'INVALID_RESOURCE_BINDING', 'type' => null, 'public_id' => null];
        }

        return ['ok' => true, 'type' => $type, 'public_id' => $publicId];
    }

    /** @param array<string,mixed> $user */
    public static function isBoundActor(array $user): bool
    {
        return !empty($user['bound_resource_corrupted'])
            || trim((string)($user['bound_resource_type'] ?? '')) !== ''
            || trim((string)($user['bound_resource_public_id'] ?? '')) !== '';
    }

    /**
     * @param array<string,mixed> $user
     * @return array{bound:bool,valid:bool,type:?string,public_id:?string}
     */
    public static function resolveActorBinding(array $user): array
    {
        if (!empty($user['bound_resource_corrupted'])) {
            return ['bound' => true, 'valid' => false, 'type' => null, 'public_id' => null];
        }
        $rawType = $user['bound_resource_type'] ?? null;
        $rawPublicId = $user['bound_resource_public_id'] ?? null;
        if (($rawType === null || $rawType === '') && ($rawPublicId === null || $rawPublicId === '')) {
            return ['bound' => false, 'valid' => true, 'type' => null, 'public_id' => null];
        }
        $check = self::validateBinding($rawType, $rawPublicId);
        if (!$check['ok'] || $check['type'] === null || $check['public_id'] === null) {
            return ['bound' => true, 'valid' => false, 'type' => null, 'public_id' => null];
        }
        return ['bound' => true, 'valid' => true, 'type' => $check['type'], 'public_id' => $check['public_id']];
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed> $routeParams
     * @param array<string,mixed> $input
     */
    public static function allowsRestRoute(
        array $user,
        string $method,
        string $pattern,
        array $routeParams = [],
        array $input = []
    ): bool {
        $binding = self::resolveActorBinding($user);
        if (!$binding['bound']) {
            return true;
        }
        if (!$binding['valid']) {
            return false;
        }

        $type = (string)$binding['type'];
        $boundId = (string)$binding['public_id'];

        $signature = strtoupper(trim($method)) . ' ' . $pattern;
        if (!in_array($signature, self::REST_ALLOWLIST[$type] ?? [], true)) {
            return false;
        }

        $routeId = trim((string)($routeParams['public_id'] ?? ''));
        if ($routeId === '' || $routeId !== $boundId) {
            return false;
        }

        if (self::hasTamperedTargeting($type, $boundId, $input)) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed> $arguments
     */
    public static function allowsMcpTool(array $user, string $toolName, array $arguments = []): bool
    {
        $binding = self::resolveActorBinding($user);
        if (!$binding['bound']) {
            return true;
        }
        if (!$binding['valid']) {
            return false;
        }

        $type = (string)$binding['type'];
        $boundId = (string)$binding['public_id'];

        if (self::hasTamperedTargeting($type, $boundId, $arguments)) {
            return false;
        }

        $isDirect = in_array($toolName, self::MCP_DIRECT_ALLOWLIST[$type] ?? [], true);
        $mega = self::MCP_MEGA_ALLOWLIST[$type] ?? null;
        $isMega = $mega !== null
            && $toolName === $mega['tool']
            && in_array(trim((string)($arguments['action'] ?? '')), $mega['actions'], true);

        if (!$isDirect && !$isMega) {
            return false;
        }

        $targetKeys = $type === 'project'
            ? ['project_public_id', 'public_id']
            : ['task_public_id', 'public_id'];

        $matchedTarget = false;
        foreach ($targetKeys as $key) {
            if (!array_key_exists($key, $arguments) || $arguments[$key] === null || $arguments[$key] === '') {
                continue;
            }
            if (!is_string($arguments[$key]) || trim($arguments[$key]) !== $boundId) {
                return false;
            }
            $matchedTarget = true;
        }

        return $matchedTarget;
    }

    /** @param array<string,mixed> $payload */
    private static function hasTamperedTargeting(string $type, string $boundId, array $payload): bool
    {
        $forbiddenKeys = ['organization_id', 'organization_public_id', 'workspace_id', 'task_public_ids', 'project_public_ids', 'project_id', 'task_id'];
        if ($type === 'task') {
            $forbiddenKeys[] = 'project_public_id';
        }
        foreach ($forbiddenKeys as $forbidden) {
            if (!array_key_exists($forbidden, $payload)) {
                continue;
            }
            $value = $payload[$forbidden];
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (is_string($value) && trim($value) === '') {
                continue;
            }
            return true;
        }
        $checkKeys = $type === 'project'
            ? ['project_public_id', 'public_id', 'id']
            : ['task_public_id', 'public_id', 'id'];
        foreach ($checkKeys as $key) {
            if (!array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
                continue;
            }
            if (!is_string($payload[$key]) || trim($payload[$key]) !== $boundId) {
                return true;
            }
        }
        return false;
    }
}
