<?php
declare(strict_types=1);

namespace Api\Controller\Common;

use Api\System\Library\Support\AppLog;
use Api\System\Library\Cache\ApiFileCache;
use Api\System\Library\Container;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Http\Request;
use Api\System\Library\Language\LanguageManager;

abstract class BaseController
{
    public function __construct(protected readonly Container $container)
    {
    }

    /**
     * Log an application error through the configured logger.
     *
     * AppLog::error() output is discarded by stock PHP-FPM setups (no error_log in
     * php.ini, catch_workers_output off), so failures logged that way were
     * invisible. The application logger writes to storage_api/logs and is the
     * only channel an operator can actually read.
     *
     * @param array<string,mixed> $context
     */
    protected function logError(string $message, array $context = []): void
    {
        try {
            $logger = $this->container->get('logger');
            if ($logger !== null && method_exists($logger, 'error')) {
                $logger->error($message, $context);
                return;
            }
        } catch (\Throwable $ignored) {
        }

        AppLog::error($message . ($context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE)));
    }

    protected function request(): Request
    {
        return $this->container->get('request');
    }

    protected function user(): ?array
    {
        if (!$this->container->has('auth_user')) {
            return null;
        }

        $auth = $this->container->get('auth_user');
        if (!is_array($auth) || !isset($auth['user']) || !is_array($auth['user'])) {
            return $auth;
        }

        // Every controller receives the active workspace on its actor. This
        // closes the easy-to-miss gap where a dashboard widget (or another
        // secondary endpoint) passes the raw auth envelope to a service and
        // silently falls back to data from the default workspace.
        if ($this->container->has('service.organization_context')) {
            $auth['user'] = $this->organizationScopedActor($auth['user']);
        }

        return $auth;
    }

    protected function lang(): LanguageManager
    {
        return $this->container->get('lang');
    }

    protected function t(string $key, string $default = ''): string
    {
        return $this->lang()->get($key, $default !== '' ? $default : $key);
    }

    /**
     * Dispatch a module lifecycle event to subscribed module hooks.
     * Errors in third-party handlers are swallowed by the dispatcher.
     *
     * @param array<string, mixed> $payload
     */
    protected function dispatchModuleHook(string $event, array $payload): void
    {
        // Webhook fan-out is tenant-scoped. The container's auth_user is the raw
        // login record and usually has no organization_id, so pass the resolved
        // workspace explicitly; otherwise org-scoped subscriptions never match
        // and real events stay undelivered.
        $organizationId = null;
        try {
            $auth = $this->user();
            if (is_array($auth) && isset($auth['user']) && is_array($auth['user'])) {
                $actor = $this->organizationScopedActor($auth['user']);
                $id = (int)($actor['organization_id'] ?? 0);
                $organizationId = $id > 0 ? $id : null;
            }
        } catch (\Throwable) {
            $organizationId = null;
        }

        \Api\System\Library\Module\ModuleHookDispatcher::dispatch($this->container, $event, $payload, $organizationId);
    }

    protected function success(string $code, string $message, array $data = [], int $status = 200, array $meta = []): JsonResponse
    {
        $request = $this->request();
        $sanitizedData = $this->sanitizePublicContract($data);

        return JsonResponse::success(
            code: $code,
            message: $message,
            data: $sanitizedData,
            status: $status,
            requestId: $request->requestId,
            correlationId: $request->correlationId,
            meta: $meta
        );
    }

    protected function error(string $code, string $message, int $status = 400, array $errors = [], array $meta = []): JsonResponse
    {
        $request = $this->request();

        return JsonResponse::error(
            code: $code,
            message: $message,
            status: $status,
            errors: $errors,
            requestId: $request->requestId,
            correlationId: $request->correlationId,
            meta: $meta
        );
    }

    /**
     * REST optimistic-concurrency precondition shared by critical mutation
     * routes. Accepts row_version / expected_row_version in the body or an
     * If-Match header (integer or quoted ETag version). API-key callers must
     * supply a precondition by default (disable with
     * CRM_REST_REQUIRE_ROW_VERSION=0); cookie-authenticated web UI requests
     * keep the existing optional behavior for backward compatibility.
     *
     * @param array<string,mixed> $input
     * @param array<string,mixed> $actor
     */
    protected function enforceRowVersionPrecondition(array &$input, array $actor, string $entity = 'record'): ?JsonResponse
    {
        $provided = null;
        foreach (['row_version', 'expected_row_version'] as $key) {
            if (!array_key_exists($key, $input) || $input[$key] === null || $input[$key] === '') {
                continue;
            }
            $raw = $input[$key];
            if (!is_int($raw) && !(is_string($raw) && ctype_digit(trim($raw)))) {
                return $this->invalidRowVersionResponse('row_version must be a positive integer row version.');
            }
            $value = (int)$raw;
            if ($value < 1) {
                return $this->invalidRowVersionResponse('row_version must be a positive integer row version.');
            }
            if ($provided !== null && $provided !== $value) {
                return $this->invalidRowVersionResponse('row_version and expected_row_version must match.');
            }
            $provided = $value;
        }

        $header = $this->request()->header('If-Match', null);
        $headerVersion = null;
        if (is_string($header) && trim($header) !== '') {
            $rawHeader = trim($header);
            if (strcasecmp($rawHeader, '*') !== 0) {
                $value = preg_replace('/^W\//i', '', $rawHeader) ?? $rawHeader;
                $value = trim($value, "\" \t\n\r\0\x0B");
                if ($value === '' || !ctype_digit($value) || (int)$value < 1) {
                    return $this->invalidRowVersionResponse('If-Match must contain a positive integer row version.');
                }
                $headerVersion = (int)$value;
            }
        }
        if ($headerVersion !== null && $provided !== null && $headerVersion !== $provided) {
            return $this->invalidRowVersionResponse('If-Match does not match row_version.');
        }
        $resolved = $provided ?? $headerVersion;
        if ($resolved !== null) {
            $input['row_version'] = $resolved;
        }

        $apiKeyAuth = trim((string)($actor['api_key_public_id'] ?? '')) !== '';
        if ($apiKeyAuth && $resolved === null && $this->restRequiresRowVersion()) {
            return $this->error(
                'ROW_VERSION_REQUIRED',
                'Optimistic concurrency is required: pass row_version, expected_row_version or the If-Match HTTP header.',
                428,
                ['row_version' => ['A positive row version precondition is required for API-key mutations.']],
                ['entity' => $entity, 'required' => ['row_version', 'expected_row_version', 'If-Match']]
            );
        }

        return null;
    }

    private function invalidRowVersionResponse(string $message): JsonResponse
    {
        return $this->error('INVALID_ROW_VERSION', $message, 400, [
            'row_version' => [$message],
        ]);
    }

    private function restRequiresRowVersion(): bool
    {
        $raw = getenv('CRM_REST_REQUIRE_ROW_VERSION');
        if ($raw === false || trim((string)$raw) === '') {
            return true;
        }
        return !in_array(strtolower(trim((string)$raw)), ['0', 'false', 'off', 'no'], true);
    }

    /** @param array<string,mixed>|null $current */
    protected function rowVersionConflict(string $message, ?array $current = null): JsonResponse
    {
        $meta = [];
        if (is_array($current) && isset($current['row_version'])) {
            $meta['current_row_version'] = (int)$current['row_version'];
        }
        return $this->error('ROW_VERSION_CONFLICT', $message, 409, [], $meta);
    }

    /**
     * @param callable():JsonResponse $producer
     */
    protected function withIdempotency(callable $producer): JsonResponse
    {
        if (!$this->container->has('service.idempotency')) {
            return $producer();
        }

        /** @var \Api\System\Library\Service\IdempotencyService $service */
        $service = $this->container->get('service.idempotency');
        $request = $this->request();
        $actor = $this->user()['user'] ?? null;

        $shortCircuit = $service->begin($request, is_array($actor) ? $actor : null);
        if ($shortCircuit instanceof JsonResponse) {
            return $shortCircuit;
        }

        $response = $producer();
        $service->complete($response);

        return $response;
    }

    protected function cacheApi(): ?ApiFileCache
    {
        if (!$this->container->has('cache.api')) {
            return null;
        }
        $cache = $this->container->get('cache.api');
        if (!($cache instanceof ApiFileCache)) {
            return null;
        }

        $enabled = $cache->isEnabled();
        $ttl = $cache->getDefaultTtl();

        if ($this->container->has('service.setting')) {
            try {
                $settingSvc = $this->container->get('service.setting');

                $enabledSetting = $settingSvc->get('system', 'api_file_cache_enabled');
                if ($enabledSetting !== null) {
                    $enabled = (bool)($enabledSetting['value'] ?? true);
                }

                $ttlSetting = $settingSvc->get('system', 'api_file_cache_ttl');
                if ($ttlSetting !== null) {
                    $val = $ttlSetting['value'] ?? null;
                    if ($val !== null && $val !== '') {
                        $ttl = max(1, (int)$val);
                    }
                }
            } catch (\Throwable $e) {
                AppLog::error('[BaseController::cacheApi] ' . $e->getMessage());
                // Settings service unavailable — proceed with bootstrap config
            }
        }

        $cache->setEnabled($enabled);
        $cache->setDefaultTtl($ttl);

        return $enabled ? $cache : null;
    }

    protected function invalidateCache(string $namespace): void
    {
        $cache = $this->cacheApi();
        if ($cache !== null) {
            $cache->invalidateNamespace($namespace);
        }
    }

    protected function cacheUserId(): string
    {
        $auth = $this->user();
        // Prefer public_id (always present) over id (may be missing from auth user object)
        return (string)($auth['user']['public_id'] ?? $auth['user']['id'] ?? '0');
    }

    /**
     * Validate an explicitly supplied organization context without changing
     * legacy requests that do not send one. The data tables are migrated to
     * organization scope in a later step, so this guard deliberately rejects
     * only a foreign/unknown context and keeps the existing no-context
     * behaviour during the rollout.
     */
    protected function rejectInvalidOrganizationContext(): ?JsonResponse
    {
        $auth = $this->user();
        if (!$auth || !$this->container->has('service.organization_context')) {
            return null;
        }

        /** @var \Api\System\Library\Service\OrganizationContextService $context */
        $context = $this->container->get('service.organization_context');
        $resolved = $context->resolve($this->request(), (array)($auth['user'] ?? []));
        if (($resolved['status'] ?? '') !== 'forbidden') {
            return null;
        }

        // Do not disclose whether a submitted public id exists in another
        // workspace. Keep the response indistinguishable from a missing one.
        return $this->error(
            'ORGANIZATION_CONTEXT_NOT_FOUND',
            $this->t('organization/messages.context_not_found'),
            404,
            ['organization' => [$this->t('organization/messages.context_not_found')]]
        );
    }

    /**
     * Context-aware cache suffix. Including it now prevents a cache collision
     * when organization_id becomes part of repository queries in the next
     * migration step; legacy requests retain a stable suffix.
     */
    protected function organizationContextCacheKey(): string
    {
        $auth = $this->user();
        if (!$auth || !$this->container->has('service.organization_context')) {
            return 'legacy';
        }

        /** @var \Api\System\Library\Service\OrganizationContextService $context */
        $resolved = $this->container->get('service.organization_context')->resolve(
            $this->request(),
            (array)($auth['user'] ?? [])
        );
        $publicId = (string)($resolved['organization_public_id'] ?? '');
        if ($publicId !== '') {
            return hash('sha256', $publicId);
        }

        return (string)($resolved['status'] ?? 'legacy_unscoped');
    }

    /**
     * Attach the resolved workspace id to the actor envelope consumed by
     * domain services. Legacy requests without an active context keep the
     * original actor unchanged, so rollout remains backward compatible.
     *
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    protected function organizationScopedActor(array $actor): array
    {
        if (!$this->container->has('service.organization_context')) {
            return $actor;
        }
        $resolved = $this->container->get('service.organization_context')->resolve(
            $this->request(),
            $actor
        );
        $organization = $resolved['organization'] ?? null;
        if (($resolved['status'] ?? '') === 'active' && is_array($organization) && isset($organization['id'])) {
            $actor['organization_id'] = (int)$organization['id'];
            $actor['organization_public_id'] = (string)($organization['public_id'] ?? '');
        }
        return $actor;
    }

    /**
     * Return only the allowed input keys from the request body.
     * Prevents mass assignment by discarding unexpected fields.
     *
     * @param array<int,string> $allowedKeys List of allowed parameter names
     * @return array<string,mixed>
     */
    protected function validatedInput(array $allowedKeys): array
    {
        $input = $this->request()->allInput();
        return array_intersect_key($input, array_flip($allowedKeys));
    }

    /**
     * File-based IP rate limit check-and-increment.
     * Delegates to the shared RateLimitService for consistency.
     *
     * @param string $prefix Unique prefix for the rate limit bucket (e.g. 'inv_accept', 'pw_reset_confirm')
     * @param int $maxAttempts Max attempts within the window
     * @param int $windowSeconds Window duration in seconds
     * @param int $lockSeconds Lock duration after hitting the limit
     */
    protected function checkIpRateLimit(string $prefix, int $maxAttempts = 20, int $windowSeconds = 60, int $lockSeconds = 300): array
    {
        if (!$this->container->has('service.rate_limiter')) {
            return ['blocked' => false, 'retry_after' => 0];
        }
        /** @var \Api\System\Library\Service\RateLimitService $rateLimiter */
        $rateLimiter = $this->container->get('service.rate_limiter');
        return $rateLimiter->check($prefix, $this->request()->ip(), $maxAttempts, $windowSeconds, $lockSeconds, true);
    }

    /** @param array<string,mixed>|array<int,mixed> $payload */
    private function sanitizePublicContract(array $payload): array
    {
        if (array_is_list($payload)) {
            $result = [];
            foreach ($payload as $item) {
                $result[] = is_array($item) ? $this->sanitizePublicContract($item) : $item;
            }

            return $result;
        }

        $result = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && ($this->isInternalIdentifierKey($key) || $this->isSensitiveKey($key))) {
                continue;
            }

            $result[$key] = is_array($value) ? $this->sanitizePublicContract($value) : $value;
        }

        return $result;
    }

    private function isInternalIdentifierKey(string $key): bool
    {
        if ($key === 'id') {
            return true;
        }

        // Allow author_user_id, assigned_user_id etc for frontend display
        if (in_array($key, ['author_user_id', 'assigned_user_id', 'created_by_user_id', 'updated_by_user_id', 'current_user_id'], true)) {
            return false;
        }

        if (in_array($key, ['request_id', 'correlation_id', 'job_id', 'backup_id', 'profile_id', 'binding_id', 'line_id', 'bot_author_id', 'connect_user_id', 'test_id', 'channel_id'], true)) {
            return false;
        }

        if (str_ends_with($key, 'public_id')) {
            return false;
        }

        return str_ends_with($key, '_id');
    }

    private function isSensitiveKey(string $key): bool
    {
        static $exact = [
            'password',
            'password_hash',
            'token',
            'token_hash',
            'auth_token_hash',
            'key_hash',
            'secret',
            'secret_hash',
            'backup_codes',
        ];

        $normalized = strtolower($key);
        if (in_array($normalized, $exact, true)) {
            return true;
        }

        return str_contains($normalized, 'password') || str_contains($normalized, 'secret');
    }
}
