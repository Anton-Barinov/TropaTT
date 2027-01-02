<?php
declare(strict_types=1);

namespace Api\System\Library;

use Api\System\Library\Support\AppLog;
use Api\System\Library\Database\ConnectionManager;
use Api\System\Library\Database\Migration\MigrationManager;
use Api\System\Library\Database\SchemaManager;
use Api\System\Library\Hook\HookManager;
use Api\System\Library\Module\ModuleAutoloader;
use Api\System\Library\Module\ModuleCache;
use Api\System\Library\Module\ModuleConfig;
use Api\System\Library\Module\ModuleErrorHandler;
use Api\System\Library\Module\ModuleMigrationRunner;
use Api\System\Library\Module\PluginManager;
use Api\System\Library\Module\ServiceProviderRegistry;
use Api\System\Library\Module\EventDispatcher;
use Api\System\Library\Module\ModuleAuditLogger;
use Api\System\Library\Module\ModuleDeprecation;
use Api\System\Library\Module\ModuleCodeValidator;
use Api\System\Library\Module\ModuleCronScheduler;
use Api\System\Library\Module\DomainEventPublisher;
use Api\System\Library\Module\ModuleJobDispatcher;
use Api\System\Library\Module\ModuleWebhookDispatcher;
use Api\System\Library\Module\ModuleNotificationDispatcher;
use Api\System\Library\Module\ModuleFeatureFlags;

use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Http\RawDownloadResponse;
use Api\System\Library\Http\RawJsonResponse;
use Api\System\Library\Http\RawTextResponse;
use Api\System\Library\Http\Request;
use Api\System\Library\Language\LanguageManager;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Router\Router;
use Api\System\Library\Security\PasswordHasher;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Security\DatabaseRateLimiter;
use Api\System\Library\Security\RateLimiterInterface;
use Api\System\Library\Security\TokenManager;
use Api\System\Library\Service\AuthService;
use Api\System\Library\Service\CommentService;
use Api\System\Library\Service\CommentDraftService;
use Api\System\Library\Service\ChecklistService;
use Api\System\Library\Service\ChatService;
use Api\System\Library\Service\CustomHttpProviderClient;
use Api\System\Library\Service\BusinessCalendarService;
use Api\System\Library\Service\CalendarService;
use Api\System\Library\Service\CalendarAiContextBuilder;
use Api\System\Library\Service\ClientCabinetService;
use Api\System\Library\Service\ClientAiContextBuilder;
use Api\System\Library\Service\ActivityService;
use Api\System\Library\Service\AiActionService;
use Api\System\Library\Service\AiActionTypeService;
use Api\System\Library\Service\AiAvailabilityService;
use Api\System\Library\Service\AiContextBuilder;
use Api\System\Library\Service\AiCronSchedulerService;
use Api\System\Library\Service\AiJsonSchemaService;
use Api\System\Library\Service\AiMaskingService;
use Api\System\Library\Service\AiPreferenceService;
use Api\System\Library\Service\AiProviderClientFactory;
use Api\System\Library\Service\AiPromptTemplateService;
use Api\System\Library\Service\AiPromptBuilderService;
use Api\System\Library\Service\AiProviderService;
use Api\System\Library\Service\AiRateLimitService;
use Api\System\Library\Service\AiRetentionPolicyService;
use Api\System\Library\Service\AiSemanticIndexService;
use Api\System\Library\Service\AiSettingsService;
use Api\System\Library\Service\AiIntentSettingService;
use Api\System\Library\Service\AiPromptSchemaService;
use Api\System\Library\Service\AiSuggestionService;
use Api\System\Library\Service\AiTokenBudgetService;
use Api\System\Library\Service\AiUserPreferenceService;
use Api\System\Library\Service\AiUsageService;
use Api\System\Library\Service\AiJobService;
use Api\System\Library\Service\AiCostLimitService;
use Api\System\Library\Service\ApiClientService;
use Api\System\Library\Service\AdminWidgetService;
use Api\System\Library\Service\AdminRoleMatrixService;
use Api\System\Library\Service\AdminAiContextBuilder;
use Api\System\Library\Service\AnalyticsService;
use Api\System\Library\Service\ApprovalService;
use Api\System\Library\Service\DashboardService;
use Api\System\Library\Service\ExportService;
use Api\System\Library\Service\FeatureFlagService;
use Api\System\Library\Service\FavoriteService;
use Api\System\Library\Service\FileService;
use Api\System\Library\Service\GanttService;
use Api\System\Library\Service\ImportService;
use Api\System\Library\Service\ImportAiContextBuilder;
use Api\System\Library\Service\ImpersonationService;
use Api\System\Library\Service\InvitationService;
use Api\System\Library\Service\InstallService;
use Api\System\Library\Service\IntakeItemService;
use Api\System\Library\Service\LogsService;
use Api\System\Library\Service\MigrationService;
use Api\System\Library\Service\MilestoneService;
use Api\System\Library\Service\MockAiProviderClient;
use Api\System\Library\Service\NotificationService;
use Api\System\Library\Service\OrganizationService;
use Api\System\Library\Service\OpenAiCompatibleProviderClient;
use Api\System\Library\Service\PasswordResetService;
use Api\System\Library\Service\EmailDeliveryService;
use Api\System\Library\Service\PermissionService;
use Api\System\Library\Service\PriorityService;
use Api\System\Library\Service\ProjectAiContextBuilder;
use Api\System\Library\Service\ProjectService;
use Api\System\Library\Service\PurgeService;
use Api\System\Library\Service\ProjectSummaryService;
use Api\System\Library\Service\RecycleBinService;
use Api\System\Library\Service\DependencyService;
use Api\System\Library\Service\ReminderService;
use Api\System\Library\Service\WebhookService;
use Api\System\Library\Service\EntityAccessService;
use Api\System\Library\Service\MentionService;
use Api\System\Library\Service\OpsService;
use Api\System\Library\Service\ReactionService;
use Api\System\Library\Service\RetentionService;
use Api\System\Library\Service\RateLimitService;
use Api\System\Library\Service\SearchService;
use Api\System\Library\Service\SecurityAiContextBuilder;
use Api\System\Library\Service\RoleService;
use Api\System\Library\Service\SlaService;
use Api\System\Library\Service\SettingService;
use Api\System\Library\Service\SavedViewService;
use Api\System\Library\Service\SubscriptionService;
use Api\System\Library\Service\StatusService;
use Api\System\Library\Service\SubtaskService;
use Api\System\Library\Service\TagService;
use Api\System\Library\Service\TaskBulkService;
use Api\System\Library\Service\TaskBoardService;
use Api\System\Library\Service\TaskAiContextBuilder;
use Api\System\Library\Service\TaskActivityService;
use Api\System\Library\Service\WorkCycleService;
use Api\System\Library\Service\ProjectModuleService;
use Api\System\Library\Service\KnowledgePageVersionService;
use Api\System\Library\Service\StickyNoteService;
use Api\System\Library\Service\TaskEstimateService;
use Api\System\Library\Service\KnowledgePageService;
use Api\System\Library\Service\TaskService;
use Api\System\Library\Service\TaskKeyService;
use Api\System\Library\Service\TwoFactorService;
use Api\System\Library\Service\UserProfileService;
use Api\System\Library\Service\AuthzService;
use Api\System\Library\Service\UserService;
use Api\System\Library\Service\WorklogService;
use Api\System\Library\Service\WorkflowService;
use Api\System\Library\Service\DashboardAiContextBuilder;
use Api\System\Library\Cache\ApiFileCache;
use RuntimeException;
use Throwable;

final class App
{
    private Config $config;
    private Container $container;

    public function __construct(private readonly string $basePath)
    {
        $this->config = new Config();
        $this->container = new Container();
    }

    /**
     * Initialise configuration, security keys and the service container without
     * routing an HTTP request.
     *
     * Cron entry points use this so module scheduled-task handlers receive the
     * same `$container` they expect from web requests. Previously the CLI/HTTP
     * cron scripts built only a PDO, so every module handler that reads the
     * global container silently did nothing (mail sync, integration pollers).
     */
    public function boot(): Container
    {
        $this->bootstrapConfig();
        $this->guardKeys();
        $this->bootstrapRuntime();

        return $this->container;
    }

    public function run(): JsonResponse|RawJsonResponse|RawTextResponse|RawDownloadResponse
    {
        $this->boot();

        /** @var Request $request */
        $request = $this->container->get('request');
        /** @var JsonLogger $logger */
        $logger = $this->container->get('logger');

        $start = microtime(true);
        $routePath = $request->path;
        $statusCode = 200;
        $resultCode = 'OK';
        $mcpResponsePayload = null;

        try {
            if ($request->method === 'OPTIONS') {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                return JsonResponse::success('CORS_PREFLIGHT', $lang->get('common/messages.ok', 'OK'), requestId: $request->requestId, correlationId: $request->correlationId);
            }

            /** @var Router $router */
            $router = $this->container->get('router');
            $matched = $router->match($request);

            if (!$matched) {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $response = JsonResponse::error(
                    code: 'ROUTE_NOT_FOUND',
                    message: $lang->get('common/messages.route_not_found', 'Route not found'),
                    status: 404,
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
                $statusCode = 404;
                $resultCode = 'ROUTE_NOT_FOUND';
                return $response;
            }

            $routePath = (string)$matched['route_path'];

            /** @var InstallService $install */
            $install = $this->container->get('service.install');
            $installRoute = str_starts_with($routePath, '/install/');
            if ($installRoute && $install->isInstalled()) {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $response = JsonResponse::error(
                    code: 'INSTALL_DISABLED',
                    message: $lang->get('install/messages.already_installed', 'Install endpoints are disabled after setup'),
                    status: 404,
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
                $statusCode = 404;
                $resultCode = 'INSTALL_DISABLED';
                return $response;
            }
            if (!$installRoute && !$install->isInstalled()) {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $response = JsonResponse::error(
                    code: 'INSTALL_REQUIRED',
                    message: $lang->get('install/messages.install_required_setup_hint', 'System is not installed. Run /install/setup'),
                    status: 423,
                    errors: ['install' => [$lang->get('install/messages.install_required', 'System is not installed')]],
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
                $statusCode = 423;
                $resultCode = 'INSTALL_REQUIRED';
                return $response;
            }

            if ($this->isAiRoute($routePath) && $this->aiRequestPayloadTooLarge($request)) {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $response = JsonResponse::error(
                    code: 'AI_REQUEST_PAYLOAD_TOO_LARGE',
                    message: $lang->get('common/messages.validation_error', 'Validation error'),
                    status: 413,
                    errors: ['payload' => ['AI request payload exceeds configured max_input_chars']],
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
                $statusCode = 413;
                $resultCode = 'AI_REQUEST_PAYLOAD_TOO_LARGE';
                return $response;
            }

            // Module route verification
            $moduleName = $matched['module_name'] ?? null;
            if ($moduleName !== null && $moduleName !== '') {
                /** @var ModuleConfig|null $mc */
                $mc = $this->container->has('module.config') ? $this->container->get('module.config') : null;
                if ($mc !== null) {
                    $reg = $mc->getRegistry($moduleName);
                    if (!$reg || empty($reg['is_active'])) {
                        /** @var LanguageManager $lang */
                        $lang = $this->container->get('lang');
                        $response = JsonResponse::error(
                            code: 'MODULE_DISABLED',
                            message: 'Module is inactive or disabled',
                            status: 404,
                            requestId: $request->requestId,
                            correlationId: $request->correlationId
                        );
                        $statusCode = 404;
                        $resultCode = 'MODULE_DISABLED';
                        return $response;
                    }
                }
            }

            if ($routePath === '/api/v1/mcp' && !$request->mcpOriginIsAllowed()) {
                $protocolHeader = trim((string)$request->header('MCP-Protocol-Version', ''));
                $mcpResponseVersion = in_array($protocolHeader, [
                    Request::MCP_MODERN_PROTOCOL_VERSION,
                    '2025-11-25',
                    Request::MCP_PROTOCOL_VERSION,
                ], true) ? $protocolHeader : Request::MCP_PROTOCOL_VERSION;
                $response = new RawJsonResponse([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => [
                        'code' => -32003,
                        'message' => 'Cross-origin MCP requests are not allowed for this installation.',
                    ],
                ], 403, ['MCP-Protocol-Version' => $mcpResponseVersion]);
                $statusCode = 403;
                $resultCode = 'MCP_ORIGIN_REJECTED';
                return $response;
            }

            if (($matched['auth'] ?? true) === true) {
                $auth = $this->authenticate($routePath);
                if (!$auth) {
                    /** @var LanguageManager $lang */
                    $lang = $this->container->get('lang');
                    if ($routePath === '/api/v1/mcp') {
                        // Distinguish "no credentials provided" from "credentials
                        // provided but not accepted" so MCP clients can tell a
                        // missing Authorization header from a bad key.
                        $authIssue = $this->mcpAuthIssue();
                        $response = new RawJsonResponse([
                            'jsonrpc' => '2.0',
                            'id' => null,
                            'error' => [
                                'code' => -32001,
                                'message' => $lang->get('common/messages.unauthorized', 'Unauthorized'),
                                'data' => [
                                    'auth' => $authIssue === 'missing'
                                        ? $lang->get('auth/messages.bearer_required', 'Provide Bearer token')
                                        : $lang->get('auth/messages.bearer_invalid', 'Invalid bearer token or API key'),
                                    'auth_status' => $authIssue,
                                ],
                            ],
                        ], 401, [
                            'MCP-Protocol-Version' => in_array(trim((string)$request->header('MCP-Protocol-Version', '')), ['2026-07-28', '2025-11-25'], true)
                                ? trim((string)$request->header('MCP-Protocol-Version'))
                                : '2025-06-18',
                            'WWW-Authenticate' => 'Bearer resource_metadata="' . \Api\System\Library\Service\OAuthService::baseUrl($request->server, $request->headers) . '/.well-known/oauth-protected-resource"',
                        ]);
                        $statusCode = 401;
                        $resultCode = 'MCP_UNAUTHORIZED';
                        return $response;
                    }
                    $response = JsonResponse::error(
                        code: 'UNAUTHORIZED',
                        message: $lang->get('common/messages.unauthorized', 'Unauthorized'),
                        status: 401,
                        errors: ['auth' => [$lang->get('auth/messages.bearer_required', 'Provide Bearer token')]],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 401;
                    $resultCode = 'UNAUTHORIZED';
                    return $response;
                }

                $this->container->set('auth_user', $auth);
                if (!$this->passesCookieCsrfPolicy($request, $auth)) {
                    /** @var LanguageManager $lang */
                    $lang = $this->container->get('lang');
                    $response = JsonResponse::error(
                        code: 'CSRF_TOKEN_INVALID',
                        message: $lang->get('common/messages.forbidden', 'Forbidden'),
                        status: 403,
                        errors: ['csrf' => [$lang->get('common/messages.permission_denied_action', 'Invalid CSRF token')]],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 403;
                    $resultCode = 'CSRF_TOKEN_INVALID';
                    return $response;
                }

                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $authLocale = (string)($auth['user']['locale'] ?? '');
                $requestLocale = (string)($request->headers['X-Locale'] ?? $request->headers['x-locale'] ?? '');
                // The profile language is a default. An explicit client language must
                // win so API errors match the language selected in the web UI.
                if ($requestLocale !== '' || $authLocale !== '') {
                    $lang->setLocale($requestLocale !== '' ? $requestLocale : $authLocale);
                    header('X-Response-Locale: ' . $lang->locale());
                }
            }

            $authForResourceGate = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
            if (is_array($authForResourceGate)
                && is_array($authForResourceGate['user'] ?? null)
                && \Api\System\Library\Service\ResourceKeyBindingPolicy::isBoundActor($authForResourceGate['user'])
                && $routePath !== '/api/v1/mcp') {
                $routePattern = (string)($matched['route_name'] ?? $routePath);
                $routeParams = is_array($matched['params'] ?? null) ? $matched['params'] : [];
                if (!\Api\System\Library\Service\ResourceKeyBindingPolicy::allowsRestRoute(
                    $authForResourceGate['user'],
                    $request->method,
                    $routePattern,
                    $routeParams,
                    $request->allInput()
                )) {
                    $response = JsonResponse::error(
                        code: 'RESOURCE_KEY_SCOPE_DENIED',
                        message: 'API key is bound to a specific resource and cannot access this endpoint or target.',
                        status: 403,
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 403;
                    $resultCode = 'RESOURCE_KEY_SCOPE_DENIED';
                    return $response;
                }
            }

            if ($moduleName !== null && $moduleName !== '') {
                if (!empty($matched['workspace_required']) && ($matched['auth'] ?? true)) {
                    $authForModule = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
                    if (is_array($authForModule) && isset($authForModule['user']) && is_array($authForModule['user'])) {
                        if ($this->container->has('service.organization_context')) {
                            /** @var \Api\System\Library\Service\OrganizationContextService $orgCtxSvc */
                            $orgCtxSvc = $this->container->get('service.organization_context');
                            $resolvedOrg = $orgCtxSvc->resolve($request, $authForModule['user']);
                            if (($resolvedOrg['status'] ?? '') === 'active' && is_array($resolvedOrg['organization'] ?? null)) {
                                $authForModule['user']['organization_id'] = (int)$resolvedOrg['organization']['id'];
                                $authForModule['user']['organization_public_id'] = (string)($resolvedOrg['organization']['public_id'] ?? '');
                                $this->container->set('auth_user', $authForModule);
                            }
                        }
                    }

                    $orgId = (int)($authForModule['user']['organization_id'] ?? 0);
                    $isRoot = !empty($authForModule['user']['is_root']);
                    if ($orgId <= 0 && !$isRoot) {
                        /** @var LanguageManager $lang */
                        $lang = $this->container->get('lang');
                        $response = JsonResponse::error(
                            code: 'ORGANIZATION_REQUIRED',
                            message: $lang->get('common/messages.forbidden', 'Forbidden') . ': Active organization context required',
                            status: 403,
                            errors: ['organization' => ['Active workspace required for module endpoint']],
                            requestId: $request->requestId,
                            correlationId: $request->correlationId
                        );
                        $statusCode = 403;
                        $resultCode = 'ORGANIZATION_REQUIRED';
                        return $response;
                    }

                    // Set ModuleExecutionContext on container if workspace is active
                    $orgPublicId = (string)($authForModule['user']['organization_public_id'] ?? ($orgId > 0 ? 'org_' . $orgId : ''));
                    $actorPublicId = (string)($authForModule['user']['public_id'] ?? 'usr_system');
                    if ($orgId > 0) {
                        $execContext = \Api\System\Library\Module\ModuleExecutionContext::forWorkspace(
                            $moduleName,
                            $orgId,
                            $orgPublicId,
                            $actorPublicId,
                            'api',
                            $request->correlationId
                        );
                        $this->container->set('module.execution_context', $execContext);
                    }
                }

                // Idempotency check for mutating module requests
                $idempotencyRequired = ($matched['idempotency'] ?? false) === 'required';
                $idempotencySupported = !empty($matched['idempotency']);
                $isMutatingMethod = in_array($request->method, ['POST', 'PUT', 'PATCH'], true);
                $idempotencyKey = (string)($request->headers['Idempotency-Key'] ?? $request->headers['idempotency-key'] ?? $request->headers['X-Idempotency-Key'] ?? $request->headers['x-idempotency-key'] ?? '');

                if ($isMutatingMethod) {
                    if ($idempotencyRequired && $idempotencyKey === '') {
                        $response = JsonResponse::error(
                            code: 'IDEMPOTENCY_KEY_REQUIRED',
                            message: 'Idempotency-Key header is required for this endpoint',
                            status: 400,
                            requestId: $request->requestId,
                            correlationId: $request->correlationId
                        );
                        $statusCode = 400;
                        $resultCode = 'IDEMPOTENCY_KEY_REQUIRED';
                        return $response;
                    }

                    if ($idempotencySupported && $idempotencyKey !== '' && $this->container->has('db.pdo')) {
                        $pdo = $this->container->get('db.pdo');
                        $idemStore = new \Api\System\Library\Connector\ConnectorIdempotencyStore($pdo);
                        $authForIdem = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
                        $idemOrgId = (int)($authForIdem['user']['organization_id'] ?? 0);
                        $claimed = $idemStore->claim($moduleName, $idemOrgId, $routePath, $idempotencyKey);
                        if (!$claimed) {
                            $existing = $idemStore->get($moduleName, $idemOrgId, $routePath, $idempotencyKey);
                            if ($existing && $existing['status'] === 'completed' && is_array($existing['response_payload'])) {
                                $replayPayload = $existing['response_payload'];
                                $replayCode = (int)($existing['response_code'] ?: 200);
                                header('X-Idempotent-Replay: true');
                                $response = new JsonResponse(
                                    status: $replayCode,
                                    success: (bool)($replayPayload['success'] ?? ($replayCode < 400)),
                                    code: (string)($replayPayload['code'] ?? 'IDEMPOTENT_REPLAY'),
                                    message: (string)($replayPayload['message'] ?? ''),
                                    data: is_array($replayPayload['data'] ?? null) ? $replayPayload['data'] : null,
                                    errors: is_array($replayPayload['errors'] ?? null) ? $replayPayload['errors'] : [],
                                    meta: is_array($replayPayload['meta'] ?? null) ? $replayPayload['meta'] : []
                                );
                                $statusCode = $replayCode;
                                $resultCode = (string)($replayPayload['code'] ?? 'IDEMPOTENT_REPLAY');
                                return $response;
                            }
                            $response = JsonResponse::error(
                                code: 'IDEMPOTENCY_CONFLICT',
                                message: 'Concurrent or duplicate request with identical Idempotency-Key in flight',
                                status: 409,
                                requestId: $request->requestId,
                                correlationId: $request->correlationId
                            );
                            $statusCode = 409;
                            $resultCode = 'IDEMPOTENCY_CONFLICT';
                            return $response;
                        }

                        $claimedIdempotency = [
                            'store' => $idemStore,
                            'module' => $moduleName,
                            'org_id' => $idemOrgId,
                            'path' => $routePath,
                            'key' => $idempotencyKey,
                        ];
                    }
                }
            }

            // External guest users (client portal) get a hard route allowlist,
            // enforced centrally regardless of required_permissions. This is
            // deliberate defense in depth: the external_guest role is granted
            // coarse permissions (task.manage/project.manage — this codebase has
            // no separate "view" permission codes) so its RLS-scoped list()/get()
            // calls work, but that alone would also unlock every other route
            // gated by the same permission (admin-estimates, cycles, analytics,
            // bulk operations, …). Only routes explicitly marked
            // 'external_ok' => true in routes.php are reachable by an
            // is_external actor; everything else is 403 even if the actor's
            // role technically satisfies required_permissions.
            $authForExternalGate = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
            if (is_array($authForExternalGate) && !empty((int)($authForExternalGate['user']['is_external'] ?? 0))) {
                $externalGateAllowed = ($matched['external_ok'] ?? false) === true;
                // A second, narrower allowlist: 'external_executor_ok' routes
                // (worklog logging — starting/stopping a timer) are reachable
                // only by the 'executor' guest role, never by the default
                // 'observer' (client) role, even though both share is_external=1.
                if (!$externalGateAllowed
                    && ($matched['external_executor_ok'] ?? false) === true
                    && (($authForExternalGate['user']['external_role'] ?? 'observer') === 'executor')
                ) {
                    $externalGateAllowed = true;
                }
                if (!$externalGateAllowed) {
                    /** @var LanguageManager $lang */
                    $lang = $this->container->get('lang');
                    $response = JsonResponse::error(
                        code: 'EXTERNAL_ACCESS_DENIED',
                        message: $lang->get('common/messages.forbidden', 'Forbidden'),
                        status: 403,
                        errors: ['permission' => [$lang->get('common/messages.permission_denied_action', 'Insufficient permissions for this action')]],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 403;
                    $resultCode = 'EXTERNAL_ACCESS_DENIED';
                    return $response;
                }

                // Observer (client) role is read-only by default: block
                // state-changing methods (POST/PATCH/PUT/DELETE) on external_ok
                // routes unless the route is also marked 'external_write_ok'.
                // Only executors (freelancers) may create or modify data.
                $externalRole = strtolower((string)($authForExternalGate['user']['external_role'] ?? 'observer'));
                $isWriteMethod = in_array($request->method, ['POST', 'PATCH', 'PUT', 'DELETE'], true);
                $routeWriteAllowed = ($matched['external_write_ok'] ?? false) === true;
                // Fail-closed (L-6): any external role that is not 'executor'
                // is denied writes. Currently only two roles exist, but if a
                // third were ever introduced without updating this gate, a
                // positive match (=== 'observer') would allow writes through.
                if ($externalRole !== 'executor' && $isWriteMethod && !$routeWriteAllowed) {
                    $lang = $this->container->get('lang');
                    $response = JsonResponse::error(
                        code: 'EXTERNAL_ACCESS_DENIED',
                        message: $lang->get('common/messages.forbidden', 'Forbidden'),
                        status: 403,
                        errors: ['permission' => [$lang->get('common/messages.permission_denied_action', 'Insufficient permissions for this action')]],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 403;
                    $resultCode = 'EXTERNAL_ACCESS_DENIED';
                    return $response;
                }
            }

            if ($this->shouldApplyGlobalRouteRateLimit($request, $routePath)) {
                    /** @var RateLimiterInterface $routeRateLimiter */
                $routeRateLimiter = $this->container->get('security.route_rate_limiter');
                $auth = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
                $rateKey = $this->globalRouteRateLimitKey($request, $routePath, is_array($auth) ? $auth : null);
                $rateState = $routeRateLimiter->check($rateKey);
                if (($rateState['blocked'] ?? false) === true) {
                    $retryAfter = max(1, (int)($rateState['retry_after'] ?? 1));
                    header('Retry-After: ' . (string)$retryAfter);
                    $response = JsonResponse::error(
                        code: 'RATE_LIMITED',
                        message: 'Too many requests',
                        status: 429,
                        errors: ['rate_limit' => ['Too many requests']],
                        meta: ['retry_after' => $retryAfter],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 429;
                    $resultCode = 'RATE_LIMITED';
                    return $response;
                }
                $routeRateLimiter->hit($rateKey);
            }

            $requiredPermissions = $matched['required_permissions'] ?? [];
            if (is_string($requiredPermissions) && $requiredPermissions !== '') {
                $requiredPermissions = [$requiredPermissions];
            }
            if (!is_array($requiredPermissions)) {
                $requiredPermissions = [];
            }

            if ($requiredPermissions !== []) {
                $auth = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
                if (!$auth) {
                    /** @var LanguageManager $lang */
                    $lang = $this->container->get('lang');
                    $response = JsonResponse::error(
                        code: 'UNAUTHORIZED',
                        message: $lang->get('common/messages.unauthorized', 'Unauthorized'),
                        status: 401,
                        errors: ['auth' => [$lang->get('auth/messages.bearer_required', 'Provide Bearer token')],
                        ],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 401;
                    $resultCode = 'UNAUTHORIZED';
                    return $response;
                }

                /** @var AuthzService $authz */
                $authz = $this->container->get('service.authz');
                if (!$authz->hasAnyPermissions($auth['user'], $requiredPermissions)) {
                    /** @var LanguageManager $lang */
                    $lang = $this->container->get('lang');
                    $response = JsonResponse::error(
                        code: 'FORBIDDEN',
                        message: $lang->get('common/messages.forbidden', 'Forbidden'),
                        status: 403,
                        errors: ['permission' => [$lang->get('common/messages.permission_denied_action', 'Insufficient permissions for this action')],
                        ],
                        requestId: $request->requestId,
                        correlationId: $request->correlationId
                    );
                    $statusCode = 403;
                    $resultCode = 'FORBIDDEN';
                    return $response;
                }
            }

            $controllerClass = (string)$matched['controller'];
            $action = (string)$matched['action'];
            $params = (array)($matched['params'] ?? []);

            try {
                $refClass = new \ReflectionClass($controllerClass);
                $constructor = $refClass->getConstructor();
                if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
                    $controller = new $controllerClass();
                } else {
                    $firstParam = $constructor->getParameters()[0] ?? null;
                    $firstType = $firstParam?->getType();
                    $typeName = $firstType instanceof \ReflectionNamedType ? $firstType->getName() : '';
                    if ($typeName === 'PDO' || $typeName === '\PDO') {
                        $pdo = $this->container->has('db.pdo') ? $this->container->get('db.pdo') : null;
                        $controller = new $controllerClass($pdo);
                    } else {
                        $controller = new $controllerClass($this->container);
                    }
                }
            } catch (\ArgumentCountError|\TypeError $e) {
                // Fallback attempt with PDO if Container was rejected
                $pdo = $this->container->has('db.pdo') ? $this->container->get('db.pdo') : null;
                $controller = new $controllerClass($pdo);
            }

            if (!method_exists($controller, $action)) {
                /** @var LanguageManager $lang */
                $lang = $this->container->get('lang');
                $response = JsonResponse::error(
                    code: 'ACTION_NOT_FOUND',
                    message: $lang->get('common/messages.action_not_found', 'Controller action not found'),
                    status: 500,
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
                $statusCode = 500;
                $resultCode = 'ACTION_NOT_FOUND';
                return $response;
            }

            $result = $params !== [] ? $controller->{$action}($params) : $controller->{$action}();
            $authForCookieRenewal = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;

            if (($matched['binary'] ?? false) === true) {
                if (is_array($result) && !isset($result['error'])) {
                    \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                        $this->config,
                        $request,
                        is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                        $routePath
                    );
                }
                $this->emitBinary($result, $request);
                exit;
            }

            if (($matched['sse'] ?? false) === true) {
                \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                    $this->config,
                    $request,
                    is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                    $routePath
                );
                $this->emitSse($result, $request);
                exit;
            }

            if ($result instanceof RawJsonResponse) {
                $statusCode = $result->status();
                if ($statusCode < 400) {
                    \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                        $this->config,
                        $request,
                        is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                        $routePath
                    );
                }
                $rawPayload = $result->payload();
                if ($routePath === '/api/v1/mcp') {
                    $mcpResponsePayload = $rawPayload;
                }
                $resultCode = 'MCP_JSON_RPC';
                if (is_array($rawPayload)) {
                    $resultCode = (string)($rawPayload['error']['code']
                        ?? (is_array($rawPayload['result'] ?? null) ? ($rawPayload['result']['code'] ?? 'MCP_JSON_RPC') : null)
                        ?? 'MCP_JSON_RPC');
                }

                return $result;
            }

            if ($result instanceof RawTextResponse) {
                $statusCode = $result->status();
                if ($statusCode < 400) {
                    \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                        $this->config,
                        $request,
                        is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                        $routePath
                    );
                }
                $resultCode = 'RAW_TEXT_RESPONSE';
                return $result;
            }

            if ($result instanceof RawDownloadResponse) {
                $statusCode = $result->status();
                if ($statusCode < 400) {
                    \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                        $this->config,
                        $request,
                        is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                        $routePath
                    );
                }
                $resultCode = 'RAW_DOWNLOAD_RESPONSE';
                return $result;
            }

            if (!$result instanceof JsonResponse) {
                $result = JsonResponse::success(
                    code: 'OK',
                    message: $this->container->get('lang')->get('common/messages.ok', 'OK'),
                    data: is_array($result) ? $result : ['result' => $result],
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
            }

            if ($result->status() < 400) {
                \Api\System\Library\Security\SessionCookieHelper::renewRequestCookiesIfEligible(
                    $this->config,
                    $request,
                    is_array($authForCookieRenewal) ? $authForCookieRenewal : null,
                    $routePath
                );
            }

            if (isset($claimedIdempotency) && is_array($claimedIdempotency) && $result instanceof JsonResponse) {
                try {
                    $claimedIdempotency['store']->complete(
                        $claimedIdempotency['module'],
                        $claimedIdempotency['org_id'],
                        $claimedIdempotency['path'],
                        $claimedIdempotency['key'],
                        $result->status(),
                        $result->payload()
                    );
                } catch (\Throwable $e) {
                    AppLog::warning('[App::idempotency] complete failed: ' . $e->getMessage());
                }
            }

            $statusCode = $result->status();
            $payload = $result->payload();
            $resultCode = (string)($payload['code'] ?? 'OK');

            return $result;
        } catch (Throwable $e) {
            $logger->error([
                'request_id' => $request->requestId,
                'route' => $routePath,
                'method' => $request->method,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Log to server_errors table for admin visibility
            try {
                \Api\System\Library\Service\ServerErrorService::getInstance(
                    $this->container->get('db.pdo')
                )->logError(
                    'exception',
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine(),
                    $e->getCode(),
                    $e->getTraceAsString()
                );
            } catch (Throwable $ignored) {}

            $statusCode = 500;
            $resultCode = 'INTERNAL_ERROR';

            // Schema drift detection: the most common cause of a hard 500 right
            // after a code upload is a database that was never migrated — the new
            // code selects a column the old schema does not have yet (e.g. the
            // login error "Unknown column 'is_external'"). Returning a fixed,
            // localized hint (no SQL text, no stack trace — the info-disclosure
            // property is preserved) lets the login page tell the admin exactly
            // what to do instead of a bare "Internal server error".
            $schemaOutdated = false;
            if ($e instanceof \PDOException) {
                $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
                // 42S22 = unknown column, 42S21 = duplicate column, 42S02 = base table or view not found
                $schemaOutdated = in_array($sqlState, ['42S22', '42S21', '42S02'], true);
            }
            if ($schemaOutdated) {
                $resultCode = 'DB_SCHEMA_OUTDATED';
                return JsonResponse::error(
                    code: 'DB_SCHEMA_OUTDATED',
                    message: $this->container->get('lang')->get('common/messages.db_schema_outdated', 'Database schema is outdated'),
                    status: 500,
                    errors: ['migration' => [$this->container->get('lang')->get('common/messages.db_schema_outdated_hint', 'Apply pending database migrations: Administration → System Updates, or run php api/scripts/run_migrations.php from the installation directory')]],
                    requestId: $request->requestId,
                    correlationId: $request->correlationId
                );
            }

            $exceptionDetail = $this->config->get('default.app.debug', false) ? $e->getMessage() : null;
            $errors = $exceptionDetail !== null ? ['exception' => [$exceptionDetail]] : [];
            return JsonResponse::error(
                code: 'INTERNAL_ERROR',
                message: $this->container->get('lang')->get('common/messages.internal_error', 'Internal server error'),
                status: 500,
                errors: $errors,
                requestId: $request->requestId,
                correlationId: $request->correlationId
            );
        } finally {
            $duration = (int)round((microtime(true) - $start) * 1000);
            $auth = $this->container->has('auth_user') ? $this->container->get('auth_user') : null;
            $safeRequestPayload = $this->buildSafeRequestPayload($request, $mcpResponsePayload);
            $skipHighFreqPollLog = $request->method === 'GET'
                && ($statusCode === 200 || $statusCode === 304)
                && ($routePath === '/api/v1/health' || preg_match('#\A/api/v1/swarm/[a-f0-9]{32}/sync\z#', $routePath) === 1);
            if (!$skipHighFreqPollLog) {
                $logger->request([
                    'request_id' => $request->requestId,
                    'correlation_id' => $request->correlationId,
                    'timestamp' => gmdate('c'),
                    'user_id' => $auth['user']['id'] ?? null,
                    'user_public_id' => $auth['user']['public_id'] ?? null,
                    'login' => $auth['user']['login'] ?? null,
                    'ip' => $this->maskIpForLog($request->ip(), $auth),
                    'user_agent' => $request->userAgent(),
                    'route' => $routePath,
                    'method' => $request->method,
                    'payload' => $safeRequestPayload,
                    'response_status' => $statusCode,
                    'result_code' => $resultCode,
                    'execution_time_ms' => $duration,
                    'success' => $statusCode < 400,
                ]);
            }
            $this->recordMcpLedger($safeRequestPayload, $request->requestId, $request->correlationId, $duration);

            // Opportunistic database log rotation for shared hosting (probabilistic, non-blocking)
            if ($this->container->has('db.pdo')) {
                try {
                    $pdo = $this->container->get('db.pdo');
                    \Api\System\Library\Service\LogRotationService::maybeOpportunisticPrune($pdo, $this->config);
                } catch (\Throwable) {
                    // Non-blocking
                }
            }
        }
    }

    private function bootstrapConfig(): void
    {
        $files = [
            'default',
            'database',
            'notifications',
            'security',
            'install',
            'api',
            'ai',
            'integrations',
            'feature_flags',
            'logging',
            'update',
        ];

        foreach ($files as $name) {
            $this->config->load($this->basePath . '/config/' . $name . '.php', $name);
        }

        date_default_timezone_set((string)$this->config->get('default.app.timezone', 'UTC'));
        if (!defined('APP_ENV')) {
            define('APP_ENV', (string)$this->config->get('default.app.env', 'prod'));
        }

        $this->loadLocalConfig($this->basePath . '/config/database.local.php', 'database');
        $this->loadLocalConfig($this->basePath . '/config/logging.local.php', 'logging');

        $this->validateSecurityConfig();
        $this->validateProductionRuntimeConfig();
    }

    private function guardKeys(): void
    {
        try {
            $guard = new \Api\System\Library\Service\KeyGuard();
            $allPresent = $guard->ensureKeys();

            if ($guard->hasMissing() && !$allPresent) {
                $failed = $guard->getFailed();
                $generated = $guard->getGenerated();

                AppLog::error(sprintf(
                    'KeyGuard: %d keys missing, %d auto-generated, %d failed: %s',
                    count($generated) + count($failed),
                    count($generated),
                    count($failed),
                    implode(', ', $failed)
                ));

                if ($failed !== []) {
                    $this->notifyAdminsOfMissingKeys($failed);
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('KeyGuard error: ' . $e->getMessage());
        }
    }

    private function notifyAdminsOfMissingKeys(array $failedKeys): void
    {
        try {
            $db = (new \Api\System\Library\Database\ConnectionManager($this->config))->connect();
            $userRepo = new \Api\Model\Common\UserRepository($db);
            $adminUsers = $userRepo->findAdmins();

            if (empty($adminUsers)) {
                return;
            }

            $notificationService = $this->container->get('service.notification');
            $keyList = implode("\n• ", $failedKeys);

            foreach ($adminUsers as $admin) {
                $adminId = (int)($admin['id'] ?? 0);
                if ($adminId <= 0) {
                    continue;
                }

                try {
                    $notificationService->notifyUsers([$adminId], (array)$admin, [
                        'title' => 'Не сгенерированы ключи безопасности',
                        'body' => "Следующие ключи не удалось сгенерировать автоматически:\n• {$keyList}\n\nНекоторые функции CRM могут работать некорректно. Перегенерируйте ключи вручную.",
                        'category' => 'system',
                        'action_code' => 'security_key_generation_failed',
                        'entity_type' => 'system',
                        'link' => 'index.php?route=admin-settings',
                    ]);
                } catch (\Throwable $e) {
                    AppLog::error('[app::notifyAdminsOfMissingKeys] ' . $e->getMessage());
                    // Notification itself failed — log but don't crash
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[app::notifyAdminsOfMissingKeys] ' . $e->getMessage());
            // DB not available yet — just log
            AppLog::error('KeyGuard: could not notify admins about missing keys');
        }
    }

    private function loadLocalConfig(string $file, string $namespace): void
    {
        if (!is_file($file)) {
            return;
        }

        $config = require $file;
        if (!is_array($config)) {
            return;
        }

        if ($this->isProductionEnvironment() && ($this->configContainsTestRuntimePath($config) || $this->configContainsDeveloperPath($config))) {
            return;
        }

        $this->config->merge($namespace, $config);
    }

    private function validateSecurityConfig(): void
    {
        if (!$this->isProductionEnvironment()) {
            return;
        }

        $corsOrigin = trim((string)$this->config->get('security.cors.allow_origin', ''));
        if ($corsOrigin === '*') {
            throw new RuntimeException('CONFIG_SECURITY_CORS_WILDCARD_PRODUCTION');
        }
        if ($corsOrigin === '') {
            // Loud-but-non-fatal: an unset CORS_ALLOW_ORIGIN in production
            // means all cross-origin browser requests will be rejected. This
            // alert helps operators notice the misconfiguration in logs
            // rather than from end-user complaints.
            AppLog::error('SECURITY WARNING: CORS_ALLOW_ORIGIN is empty in production; cross-origin browser requests will be rejected. Set CORS_ALLOW_ORIGIN=.env to your site URL (e.g. https://crm.example.com).');
        }

        $csrfSecret = trim((string)$this->config->get('security.auth.csrf.secret_key', ''));
        if ($csrfSecret === '') {
            throw new RuntimeException('CONFIG_SECURITY_CSRF_SECRET_REQUIRED');
        }

        $webhookSecret = trim((string)$this->config->get('security.webhook.secret_key', ''));
        if ($webhookSecret === '') {
            throw new RuntimeException('CONFIG_SECURITY_WEBHOOK_SECRET_REQUIRED_PRODUCTION');
        }

        $appKeyPresent = (bool)$this->config->get('security.bootstrap.required_env.app_key_present', true);
        if (!$appKeyPresent) {
            throw new RuntimeException('CONFIG_SECURITY_APP_KEY_REQUIRED');
        }

        $csrfEnvPresent = (bool)$this->config->get('security.bootstrap.required_env.csrf_secret_present', true);
        if (!$csrfEnvPresent) {
            throw new RuntimeException('CONFIG_SECURITY_CSRF_SECRET_ENV_REQUIRED');
        }

        $webhookEnvPresent = (bool)$this->config->get('security.bootstrap.required_env.webhook_secret_present', true);
        if (!$webhookEnvPresent) {
            throw new RuntimeException('CONFIG_SECURITY_WEBHOOK_SECRET_ENV_REQUIRED');
        }

        $aiEnvPresent = (bool)$this->config->get('security.bootstrap.required_env.ai_encryption_key_present', true);
        if (!$aiEnvPresent) {
            throw new RuntimeException('CONFIG_SECURITY_AI_ENCRYPTION_KEY_REQUIRED');
        }
    }

    private function isProductionEnvironment(): bool
    {
        $env = strtolower(trim((string)$this->config->get('default.app.env', 'prod')));
        return in_array($env, ['prod', 'production'], true);
    }

    private function validateProductionRuntimeConfig(): void
    {
        if (!$this->isProductionEnvironment()) {
            return;
        }

        $runtimeConfig = [
            'database' => $this->config->get('database', []),
            'logging' => $this->config->get('logging', []),
        ];

        if ($this->configContainsTestRuntimePath($runtimeConfig)) {
            throw new RuntimeException('CONFIG_LOCAL_TEST_RUNTIME_PRODUCTION');
        }
    }

    private function configContainsDeveloperPath(mixed $value): bool
    {
        foreach ($this->flattenConfigValues($value) as $item) {
            $normalized = str_replace('\\', '/', (string)$item);
            if (str_starts_with($normalized, '/Users/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param mixed $value
     */
    private function configContainsTestRuntimePath(mixed $value): bool
    {
        foreach ($this->flattenConfigValues($value) as $item) {
            $normalized = str_replace('\\', '/', (string)$item);
            if (str_contains($normalized, '/storage_test_runtime/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $value
     * @return array<int,scalar>
     */
    private function flattenConfigValues(mixed $value): array
    {
        if (!is_array($value)) {
            return is_scalar($value) ? [$value] : [];
        }

        $result = [];
        foreach ($value as $item) {
            foreach ($this->flattenConfigValues($item) as $flattened) {
                $result[] = $flattened;
            }
        }

        return $result;
    }

    private function bootstrapRuntime(): void
    {
        $request = Request::capture((string)$this->config->get('default.locale.default', 'en-gb'));

        // SEC-019: Explicit session cookie flags for shared hosting
        // (php.ini may not be configurable on shared hosting)
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.use_strict_mode', 1);
        ini_set('session.use_only_cookies', 1);
        $https = strtolower((string)($request->server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            ini_set('session.cookie_secure', 1);
        }
        $forwardedProto = strtolower((string)$request->header('X-Forwarded-Proto', ''));
        if ($forwardedProto === 'https') {
            ini_set('session.cookie_secure', 1);
        }

        $db = new ConnectionManager($this->config);
        $schema = new SchemaManager();
        $migrations = new MigrationManager($schema);

        $logChannels = (array)$this->config->get('logging.channels', []);
        $maskKeys = (array)$this->config->get('logging.mask_keys', []);
        $logWriter = function (string $channel, array $context) use ($db): void {
            if ($channel === 'audit' && $this->container->has('auth_user')) {
                $authUser = $this->container->get('auth_user');
                $actor = is_array($authUser) && isset($authUser['user']) && is_array($authUser['user']) ? $authUser['user'] : [];
                if (!empty($actor['impersonated_by_user_id']) && empty($context['impersonated_by_user_id'])) {
                    $context['impersonated_by_user_id'] = (int)$actor['impersonated_by_user_id'];
                }
                if (!empty($actor['impersonated_by_user_public_id']) && empty($context['impersonated_by_user_public_id'])) {
                    $context['impersonated_by_user_public_id'] = (string)$actor['impersonated_by_user_public_id'];
                }
            }
            $pdo = $db->connect();
            $repo = new \Api\Model\Logs\LogsRepository($pdo);

            if ($channel === 'request') {
                $route = trim((string)($context['route'] ?? ''), '/');
                $statusCode = (int)($context['response_status'] ?? 0);
                $skipRoutes = (array)$this->config->get('logging.db_skip_routes_on_success', [
                    'api/v1/notifications/counters',
                    'api/v1/chats/unread-count',
                    'api/v1/notifications',
                    'api/v1/telemetry/heartbeat',
                    'api/v1/health',
                ]);
                // Routine 200 OK polling requests are omitted from the database to prevent gigabytes of table bloat
                if ($statusCode < 400 && in_array($route, $skipRoutes, true)) {
                    return;
                }
                $repo->insertRequest($context);
                return;
            }

            if ($channel === 'audit') {
                $repo->insertAudit($context);
                return;
            }

            if ($channel === 'security') {
                $repo->insertSecurity($context);
            }
        };
        $logger = new JsonLogger($logChannels, $maskKeys, $logWriter);
        // Publish the logger for container-less code (modules, cron, cache, bootstrap).
        \Api\System\Library\Support\AppLog::setLogger($logger);

        $corsMethods = (string)$this->config->get('security.cors.allow_methods', 'GET, POST, PATCH, PUT, DELETE, OPTIONS');
        $corsHeaders = (string)$this->config->get('security.cors.allow_headers', 'Content-Type, Authorization');
        $resolvedCorsOrigin = $this->resolveCorsOrigin($request->header('Origin'));
        if ($resolvedCorsOrigin !== '') {
            header('Access-Control-Allow-Origin: ' . $resolvedCorsOrigin);
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Methods: ' . $corsMethods);
        header('Access-Control-Allow-Headers: ' . $corsHeaders);
        header('X-Request-Id: ' . $request->requestId);
        header('X-Correlation-Id: ' . $request->correlationId);
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        // SEC-006: Conditional HSTS — only on HTTPS, configurable via .env
        $hstsEnabled = (bool)$this->config->get('security.hsts.enabled', true);
        if ($hstsEnabled) {
            $capabilities = new \Api\System\Library\Security\EnvironmentCapabilities();
            if ($capabilities->isHttps()) {
                $hstsMaxAge = max(0, (int)$this->config->get('security.hsts.max_age', 31536000));
                $hstsValue = 'max-age=' . $hstsMaxAge;
                if ((bool)$this->config->get('security.hsts.include_subdomains', false)) {
                    $hstsValue .= '; includeSubDomains';
                }
                header('Strict-Transport-Security: ' . $hstsValue);
            }
        }
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=(), midi=(), sync-xhr=(), accelerometer=(), gyroscope=(), magnetometer=()");
        // SEC-006: Use relative URI for CSP report-uri to avoid host-dependency
        header('Content-Security-Policy: default-src \'self\'; script-src \'self\'; style-src \'self\'; img-src \'self\' data:; connect-src \'self\'; frame-ancestors \'none\'; form-action \'self\'; report-uri /api/index.php?route=api/v1/telemetry/csp-report');
        // SEC-006: Neutral X-Powered-By to reduce information disclosure
        header('X-Powered-By: CRM');

        $lang = new LanguageManager($this->basePath . '/language', (string)$this->config->get('default.locale.fallback', 'en-gb'));
        $lang->setLocale($request->locale);

        // SEC-005: Configure trusted proxies for client IP resolution
        $request->setTrustedProxies(
            (array)$this->config->get('security.trusted_proxies', []),
            (string)$this->config->get('security.trusted_proxy_header', 'X-Forwarded-For')
        );

        $this->container->set('config', $this->config);
        $this->container->set('request', $request);
        $this->container->set('logger', $logger);
        $this->container->set('lang', $lang);
        $this->container->set('db.connection_manager', $db);
        $this->container->set('db.schema', $schema);
        $this->container->set('db.migrations', $migrations);
        $this->container->set('hook.manager', new HookManager());
        $this->container->set('module.notification_channels', new \Api\System\Library\Module\ModuleNotificationChannelRegistry());
        // Domain-event publisher is resolved lazily; it may run before
        // initModuleSystem (e.g. repository.knowledge), so register it early.
        $this->container->factory('module.domain_event', fn(Container $c) => new DomainEventPublisher($c));

        $pluginManager = new PluginManager(dirname($this->basePath));
        $moduleAutoloader = new ModuleAutoloader(dirname($this->basePath));
        $this->container->set('plugin.manager', $pluginManager);
        $this->container->set('module.autoloader', $moduleAutoloader);
        $moduleAutoloader->register();

        $this->container->factory('db.pdo', fn() => $db->connect());
        // `db.pdo` hands back the cached handle; after a long request the MySQL
        // server may have closed it, so callers need a way to get a fresh one.
        $this->container->factory('db.reconnect', function (Container $c) use ($db) {
            $fresh = $db->reconnect();
            // `db.pdo` was cached with the handle that just failed and would keep
            // handing it out for the rest of the request; rebind it so every
            // dependency resolved after recovery uses the live connection.
            $c->set('db.pdo', $fresh);

            return $fresh;
        });
        $this->container->factory('repository.user', fn(Container $c) => new \Api\Model\Common\UserRepository($c->get('db.pdo')));
        $this->container->factory('repository.idempotency', fn(Container $c) => new \Api\Model\Common\IdempotencyRepository($c->get('db.pdo')));
        $this->container->factory('repository.auth', fn(Container $c) => new \Api\Model\Auth\AuthRepository($c->get('db.pdo')));
        $this->container->factory('repository.project', fn(Container $c) => new \Api\Model\Project\ProjectRepository($c->get('db.pdo')));
        $this->container->factory('repository.task', fn(Container $c) => new \Api\Model\Task\TaskRepository($c->get('db.pdo')));
        $this->container->factory('repository.task_key_counter', fn(Container $c) => new \Api\Model\Task\TaskKeyCounterRepository($c->get('db.pdo')));
        $this->container->factory('repository.task_relation', fn(Container $c) => new \Api\Model\Task\TaskRelationRepository($c->get('db.pdo')));
        $this->container->factory('repository.comment', fn(Container $c) => new \Api\Model\Comment\CommentRepository($c->get('db.pdo')));
        $this->container->factory('repository.comment_draft', fn(Container $c) => new \Api\Model\Comment\CommentDraftRepository($c->get('db.pdo')));
        $this->container->factory('repository.mention', fn(Container $c) => new \Api\Model\Comment\MentionRepository($c->get('db.pdo')));
        $this->container->factory('repository.subtask', fn(Container $c) => new \Api\Model\Subtask\SubtaskRepository($c->get('db.pdo')));
        $this->container->factory('repository.checklist', fn(Container $c) => new \Api\Model\Checklist\ChecklistRepository($c->get('db.pdo')));
        $this->container->factory('repository.reaction', fn(Container $c) => new \Api\Model\Reaction\ReactionRepository($c->get('db.pdo')));
        $this->container->factory('repository.subscription', fn(Container $c) => new \Api\Model\Subscription\SubscriptionRepository($c->get('db.pdo')));
        $this->container->factory('repository.favorite', fn(Container $c) => new \Api\Model\Favorite\FavoriteRepository($c->get('db.pdo')));
        $this->container->factory('repository.saved_view', fn(Container $c) => new \Api\Model\View\SavedViewRepository($c->get('db.pdo')));
        $this->container->factory('repository.task_activity', fn(Container $c) => new \Api\Model\Task\TaskActivityRepository($c->get('db.pdo')));
        $this->container->factory('repository.work_cycle', fn(Container $c) => new \Api\Model\Cycle\WorkCycleRepository($c->get('db.pdo')));
        $this->container->factory('repository.cycle_task', fn(Container $c) => new \Api\Model\Cycle\CycleTaskRepository($c->get('db.pdo')));
        $this->container->factory('repository.cycle_snapshot', fn(Container $c) => new \Api\Model\Cycle\CycleSnapshotRepository($c->get('db.pdo')));
        $this->container->factory('repository.status', fn(Container $c) => new \Api\Model\Status\StatusRepository($c->get('db.pdo')));
        $this->container->factory('repository.priority', fn(Container $c) => new \Api\Model\Priority\PriorityRepository($c->get('db.pdo')));
        $this->container->factory('repository.tag', fn(Container $c) => new \Api\Model\Tag\TagRepository($c->get('db.pdo')));
        $this->container->factory('repository.file', fn(Container $c) => new \Api\Model\File\FileRepository($c->get('db.pdo')));
        $this->container->factory('repository.knowledge', fn(Container $c) => new \Api\Model\Knowledge\KnowledgeRepository($c->get('db.pdo'), $c->get('module.domain_event')));
        $this->container->factory('repository.user_management', fn(Container $c) => new \Api\Model\User\UserManagementRepository($c->get('db.pdo')));
        $this->container->factory('repository.role', fn(Container $c) => new \Api\Model\Role\RoleRepository($c->get('db.pdo')));
        $this->container->factory('repository.permission', fn(Container $c) => new \Api\Model\Permission\PermissionRepository($c->get('db.pdo')));
        $this->container->factory('repository.role_permission', fn(Container $c) => new \Api\Model\Permission\RolePermissionRepository($c->get('db.pdo')));
        $this->container->factory('repository.logs', fn(Container $c) => new \Api\Model\Logs\LogsRepository($c->get('db.pdo')));
        $this->container->factory('repository.team', fn(Container $c) => new \Api\Model\Team\TeamRepository($c->get('db.pdo')));
        $this->container->factory('repository.department', fn(Container $c) => new \Api\Model\Department\DepartmentRepository($c->get('db.pdo')));
        $this->container->factory('repository.company', fn(Container $c) => new \Api\Model\Company\CompanyRepository($c->get('db.pdo')));
        $this->container->factory('repository.client', fn(Container $c) => new \Api\Model\Client\ClientRepository($c->get('db.pdo')));
        $this->container->factory('repository.counterparty', fn(Container $c) => new \Api\Model\Counterparty\CounterpartyRepository($c->get('db.pdo')));
        $this->container->factory('repository.client_cabinet', fn(Container $c) => new \Api\Model\Client\ClientCabinetRepository($c->get('db.pdo')));
        $this->container->factory('repository.contact', fn(Container $c) => new \Api\Model\Contact\ContactRepository($c->get('db.pdo')));
        $this->container->factory('repository.setting', fn(Container $c) => new \Api\Model\Setting\SettingRepository($c->get('db.pdo')));
        $this->container->factory('repository.session', fn(Container $c) => new \Api\Model\Security\SessionRepository(
            $c->get('db.pdo'),
            (int)$this->config->get('security.auth.max_session_lifetime', 7776000)
        ));
        $this->container->factory('repository.notification', fn(Container $c) => new \Api\Model\Notification\NotificationRepository($c->get('db.pdo')));
        $this->container->factory('repository.notification_push_subscription', fn(Container $c) => new \Api\Model\Notification\PushSubscriptionRepository($c->get('db.pdo')));
        $this->container->factory('repository.notification_push_queue', fn(Container $c) => new \Api\Model\Notification\PushDispatchQueueRepository($c->get('db.pdo')));
        $this->container->factory('repository.reminder', fn(Container $c) => new \Api\Model\Reminder\ReminderRepository($c->get('db.pdo')));
        $this->container->factory('repository.calendar_event', fn(Container $c) => new \Api\Model\Calendar\CalendarEventRepository($c->get('db.pdo')));
        $this->container->factory('repository.business_calendar', fn(Container $c) => new \Api\Model\Calendar\BusinessCalendarRepository($c->get('db.pdo')));
        $this->container->factory('repository.analytics', fn(Container $c) => new \Api\Model\Analytics\AnalyticsRepository($c->get('db.pdo')));
        $this->container->factory('repository.analytics_insights', fn(Container $c) => new \Api\Model\Analytics\InsightsRepository($c->get('db.pdo')));
        $this->container->factory('repository.activity', fn(Container $c) => new \Api\Model\Activity\ActivityRepository($c->get('db.pdo')));
        $this->container->factory('repository.admin_widget', fn(Container $c) => new \Api\Model\Admin\OperationalWidgetRepository($c->get('db.pdo')));
        $this->container->factory('repository.api_client', fn(Container $c) => new \Api\Model\ApiClient\ApiClientRepository($c->get('db.pdo')));
        $this->container->factory('repository.webhook', fn(Container $c) => new \Api\Model\Webhook\WebhookRepository($c->get('db.pdo')));
        $this->container->factory('repository.invitation', fn(Container $c) => new \Api\Model\Security\InvitationRepository($c->get('db.pdo')));
        $this->container->factory('repository.password_reset', fn(Container $c) => new \Api\Model\Security\PasswordResetRepository($c->get('db.pdo')));
        $this->container->factory('repository.two_factor', fn(Container $c) => new \Api\Model\Security\TwoFactorRepository($c->get('db.pdo')));
        $this->container->factory('repository.impersonation', fn(Container $c) => new \Api\Model\Security\ImpersonationRepository($c->get('db.pdo')));
        $this->container->factory('repository.search', fn(Container $c) => new \Api\Model\Search\SearchRepository($c->get('db.pdo')));
        $this->container->factory('repository.worklog', fn(Container $c) => new \Api\Model\Worklog\WorklogRepository($c->get('db.pdo')));
        $this->container->factory('repository.rate_card', fn(Container $c) => new \Api\Model\Rate\RateCardRepository($c->get('db.pdo')));
        $this->container->factory('repository.dashboard', fn(Container $c) => new \Api\Model\Dashboard\DashboardRepository($c->get('db.pdo')));
        $this->container->factory('repository.project_summary', fn(Container $c) => new \Api\Model\Project\ProjectSummaryRepository($c->get('db.pdo')));
        $this->container->factory('repository.milestone', fn(Container $c) => new \Api\Model\Milestone\MilestoneRepository($c->get('db.pdo')));
        $this->container->factory('repository.dependency', fn(Container $c) => new \Api\Model\Dependency\DependencyRepository($c->get('db.pdo')));
        $this->container->factory('repository.template', fn(Container $c) => new \Api\Model\Template\TemplateRepository($c->get('db.pdo')));
        $this->container->factory('repository.recurring', fn(Container $c) => new \Api\Model\Recurring\RecurringRepository($c->get('db.pdo'), $c->get('lang'), $c->get('repository.task'), $c->get('repository.project')));
        $this->container->factory('repository.custom_field', fn(Container $c) => new \Api\Model\Custom_field\CustomFieldRepository($c->get('db.pdo')));
        $this->container->factory('repository.workflow', fn(Container $c) => new \Api\Model\Workflow\WorkflowRepository($c->get('db.pdo')));
        $this->container->factory('repository.intake_item', fn(Container $c) => new \Api\Model\Intake\IntakeItemRepository($c->get('db.pdo')));
        $this->container->factory('repository.intake_item_activity', fn(Container $c) => new \Api\Model\Intake\IntakeItemActivityRepository($c->get('db.pdo')));
        $this->container->factory('repository.sla', fn(Container $c) => new \Api\Model\Sla\SlaRepository($c->get('db.pdo')));
        $this->container->factory('repository.approval', fn(Container $c) => new \Api\Model\Approval\ApprovalRepository($c->get('db.pdo')));
        $this->container->factory('repository.recycle_bin', fn(Container $c) => new \Api\Model\Recycle_bin\RecycleBinRepository($c->get('db.pdo')));
        $this->container->factory('repository.import', fn(Container $c) => new \Api\Model\Import\ImportJobRepository($c->get('db.pdo')));
        $this->container->factory('repository.export', fn(Container $c) => new \Api\Model\Export\ExportJobRepository($c->get('db.pdo')));
        $this->container->factory('repository.feature_flag', fn(Container $c) => new \Api\Model\Feature_flag\FeatureFlagRepository($c->get('db.pdo')));
        $this->container->factory('repository.organization', fn(Container $c) => new \Api\Model\Organization\OrganizationRepository($c->get('db.pdo')));
        $this->container->factory('repository.ai_provider', fn(Container $c) => new \Api\Model\Ai\AiProviderRepository($c->get('db.pdo')));
        $this->container->factory('repository.ai_runtime', fn(Container $c) => new \Api\Model\Ai\AiRuntimeRepository($c->get('db.pdo')));
        $this->container->factory('repository.ai_intent_settings', fn(Container $c) => new \Api\Model\Ai\AiIntentSettingRepository($c->get('db.pdo')));
        $this->container->factory('repository.ai_prompt_templates', fn(Container $c) => new \Api\Model\Ai\AiPromptTemplateRepository($c->get('db.pdo')));
        $this->container->factory('repository.ai_json_schemas', fn(Container $c) => new \Api\Model\Ai\AiJsonSchemaRepository($c->get('db.pdo')));

        $defaultAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $this->container->factory('security.hasher', fn() => new PasswordHasher((string)$this->config->get('security.auth.password_algo', $defaultAlgo)));
        $this->container->factory('security.token', fn() => new TokenManager());
        $this->container->factory('security.login_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $rateLimitConfig = (array)$this->config->get('security.rate_limit.auth_login', []);
            $authConfig = (array)$this->config->get('security.auth', []);

            $configuredMax = (int)($rateLimitConfig['max'] ?? 15);
            $lockThreshold = (int)($authConfig['lock_threshold'] ?? 5);
            $maxAttempts = max(1, min($configuredMax > 0 ? $configuredMax : 15, $lockThreshold > 0 ? $lockThreshold : 5));

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($rateLimitConfig['window_sec'] ?? 60)),
                $maxAttempts,
                max(1, (int)($authConfig['lock_seconds'] ?? 300))
            );
        });
        $this->container->factory('security.login_ip_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $rateLimitConfig = (array)$this->config->get('security.rate_limit.auth_login_ip', []);
            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($rateLimitConfig['window_sec'] ?? 60)),
                max(1, (int)($rateLimitConfig['max'] ?? 30)),
                max(1, (int)($rateLimitConfig['lock_seconds'] ?? 300))
            );
        });
        $this->container->factory('security.password_reset_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $cfg = (array)$this->config->get('security.rate_limit.password_reset', []);

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($cfg['window_sec'] ?? 300)),
                max(1, (int)($cfg['max'] ?? 5)),
                max(1, (int)($cfg['lock_seconds'] ?? 900))
            );
        });
        $this->container->factory('security.route_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $cfg = (array)$this->config->get('security.rate_limit.route_global', []);

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($cfg['window_sec'] ?? 60)),
                max(1, (int)($cfg['max'] ?? 120)),
                max(1, (int)($cfg['lock_seconds'] ?? 60))
            );
        });
        $this->container->factory('security.mcp_tool_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $cfg = (array)$this->config->get('security.rate_limit.mcp_tool', []);

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($cfg['window_sec'] ?? 60)),
                max(1, (int)($cfg['max'] ?? 180)),
                max(1, (int)($cfg['lock_seconds'] ?? 60))
            );
        });
        $this->container->factory('security.mcp_api_key_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $cfg = (array)$this->config->get('security.rate_limit.mcp_api_key', []);

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($cfg['window_sec'] ?? 60)),
                max(1, (int)($cfg['max'] ?? 300)),
                max(1, (int)($cfg['lock_seconds'] ?? 60))
            );
        });
        $this->container->factory('security.mcp_workspace_rate_limiter', function (Container $c): DatabaseRateLimiter {
            $cfg = (array)$this->config->get('security.rate_limit.mcp_workspace', []);

            return new DatabaseRateLimiter(
                $c->get('db.pdo'),
                max(1, (int)($cfg['window_sec'] ?? 60)),
                max(1, (int)($cfg['max'] ?? 600)),
                max(1, (int)($cfg['lock_seconds'] ?? 60))
            );
        });
        $this->container->factory('policy.hierarchy', fn(Container $c) => new \Api\System\Library\Policy\HierarchyPolicy($c->get('repository.user_management')));

        $this->container->factory('service.install', fn(Container $c) => new InstallService(
            $this->config,
            $c->get('db.connection_manager'),
            $c->get('db.schema'),
            $c->get('db.migrations'),
            $c->get('security.hasher'),
            $c->get('logger')
        ));

        $this->container->factory('service.auth', fn(Container $c) => new AuthService(
            $c->get('repository.user'),
            $c->get('repository.auth'),
            $c->get('security.hasher'),
            $c->get('security.token'),
            $c->get('logger'),
            $c->get('service.rate_limiter'),
            (int)$this->config->get('security.auth.access_token_ttl', 2592000),
            (int)$this->config->get('security.auth.max_session_lifetime', 7776000),
            $c->get('service.two_factor')
        ));

        $this->container->factory('service.project', fn(Container $c) => new ProjectService(
            $c->get('repository.project'),
            $c->get('repository.user'),
            $c->get('repository.team'),
            $c->get('service.notification'),
            $c->get('service.ai_semantic_index'),
            $c->get('service.chat'),
            $c->get('service.task_key'),
            $c->get('repository.task_key_counter'),
            $c->get('service.external_user'),
            $c->get('db.pdo')
        ));
        // Physical removal of rows a DELETE only parks (archived project, deleted
        // task). Root-only and gated on the row already being in the reversible
        // state — see PurgeService (PRJ-436).
        $this->container->factory('service.purge', fn(Container $c) => new PurgeService(
            $c->get('db.pdo')
        ));
        $this->container->factory('service.project_summary', fn(Container $c) => new ProjectSummaryService(
            $c->get('repository.project_summary'),
            $c->get('service.project')
        ));
        $this->container->factory('service.gantt', fn(Container $c) => new GanttService(
            $c->get('service.project'),
            $c->get('repository.task'),
            $c->get('repository.milestone'),
            $c->get('repository.dependency')
        ));
        $this->container->factory('service.task_key', fn(Container $c) => new TaskKeyService(
            $c->get('repository.task_key_counter'),
            $c->get('repository.project')
        ));
        $this->container->factory('service.task', fn(Container $c) => new TaskService(
            $c->get('repository.task'),
            $c->get('service.project'),
            $c->get('repository.team'),
            $c->get('service.notification'),
            $c->get('service.ai_semantic_index'),
            $c->get('service.task_activity'),
            $c->get('service.task_key'),
            $c->get('repository.task_key_counter'),
            $c->get('repository.project'),
            new HtmlSanitizer(),
            $c->get('service.external_user'),
            $c->get('repository.subtask'),
            $c->has('service.setting') ? $c->get('service.setting') : null,
            $c->get('db.pdo'),
            new \Api\System\Library\Service\AgentLeaseService($c->get('db.pdo')),
            $c->get('repository.task_relation'),
            $c->get('repository.task_estimate')
        ));
        $this->container->factory('service.task_bulk', fn(Container $c) => new TaskBulkService(
            $c->get('service.task'),
            $c->get('repository.tag'),
            $c->get('repository.user')
        ));
        $this->container->factory('service.task_board', fn(Container $c) => new TaskBoardService(
            $c->get('repository.task'),
            $c->get('repository.status'),
            $c->get('service.task'),
            $c->get('lang'),
            new HtmlSanitizer()
        ));
        $this->container->factory('service.comment', fn(Container $c) => new CommentService(
            $c->get('repository.comment'),
            $c->get('repository.task'),
            $c->get('service.notification'),
            $c->get('service.ai_semantic_index'),
            $c->get('service.task_activity'),
            new HtmlSanitizer()
        ));
        $this->container->factory('service.comment_draft', fn(Container $c) => new CommentDraftService(
            $c->get('repository.comment_draft'),
            $c->get('service.task')
        ));
        $this->container->factory('service.entity_access', fn(Container $c) => new EntityAccessService(
            $c->get('service.task'),
            $c->get('service.project'),
            $c->get('repository.comment')
        ));
        $this->container->factory('service.mention', fn(Container $c) => new MentionService(
            $c->get('repository.mention'),
            $c->get('repository.user'),
            $c->get('service.entity_access'),
            $c->get('service.notification')
        ));
        $this->container->factory('service.reaction', fn(Container $c) => new ReactionService(
            $c->get('repository.reaction'),
            $c->get('service.entity_access')
        ));
        $this->container->factory('service.subscription', fn(Container $c) => new SubscriptionService(
            $c->get('repository.subscription'),
            $c->get('service.entity_access')
        ));
        $this->container->factory('service.favorite', fn(Container $c) => new FavoriteService(
            $c->get('repository.favorite'),
            $c->get('service.entity_access')
        ));
        $this->container->factory('service.saved_view', fn(Container $c) => new SavedViewService(
            $c->get('repository.saved_view')
        ));
        $this->container->factory('service.subtask', fn(Container $c) => new SubtaskService(
            $c->get('repository.subtask'),
            $c->get('service.task'),
            $c->get('service.task_key'),
            new HtmlSanitizer(),
            $c->get('service.project'),
            $c->get('service.setting')
        ));
        $this->container->factory('service.checklist', fn(Container $c) => new ChecklistService(
            $c->get('repository.checklist'),
            $c->get('service.task'),
            $c->get('service.task_activity')
        ));
        $this->container->factory('service.status', fn(Container $c) => new StatusService($c->get('repository.status')));
        $this->container->factory('service.activity_code', fn(Container $c) => new \Api\System\Library\Service\ActivityCodeService($c->get('repository.status')));
        $this->container->factory('service.priority', fn(Container $c) => new PriorityService($c->get('repository.priority')));
        $this->container->factory('service.milestone', fn(Container $c) => new MilestoneService(
            $c->get('repository.milestone'),
            $c->get('service.project')
        ));
        $this->container->factory('service.dependency', fn(Container $c) => new DependencyService(
            $c->get('repository.dependency'),
            $c->get('service.task'),
            $c->get('service.task_activity'),
            $c->get('service.workflow')
        ));
        $this->container->factory('service.task_relation', fn(Container $c) => new \Api\System\Library\Service\TaskRelationService(
            $c->get('repository.task_relation'),
            $c->get('service.task'),
            $c->get('service.task_activity')
        ));
        $this->container->factory('service.template', fn(Container $c) => new \Api\System\Library\Service\TemplateService(
            $c->get('repository.template'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.recurring', fn(Container $c) => new \Api\System\Library\Service\RecurringService(
            $c->get('repository.recurring'),
            $c->get('lang')
        ));
        $this->container->factory('service.custom_field', fn(Container $c) => new \Api\System\Library\Service\CustomFieldService(
            $c->get('repository.custom_field'),
            [
                // Ownership/access checks for custom field values: before a
                // value is read or written for a given entity_type +
                // entity_public_id, verify the actor's organization/access
                // actually includes that entity via the entity's own
                // service, exactly as its own controller would (TROPATTCRM-553).
                'task' => fn(string $publicId, array $actor) => $c->get('service.task')->get($publicId, $actor),
                'project' => fn(string $publicId, array $actor) => $c->get('service.project')->get($publicId, $actor),
                'client' => fn(string $publicId, array $actor) => $c->get('service.client')->get($publicId, $actor),
                'company' => fn(string $publicId, array $actor) => $c->get('service.company')->get($publicId, $actor),
                'contact' => fn(string $publicId, array $actor) => $c->get('service.contact')->get($publicId, $actor),
                'user' => fn(string $publicId, array $actor) => $c->get('service.user')->get($publicId, $actor),
            ]
        ));
        $this->container->factory('service.workflow', fn(Container $c) => new WorkflowService(
            $c->get('repository.workflow'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('lang'),
            $c->get('service.notification'),
            $c->get('repository.worklog'),
        ));
        $this->container->factory('service.sla', fn(Container $c) => new SlaService(
            $c->get('repository.sla'),
            $c->get('service.business_calendar')
        ));
        $this->container->factory('service.approval', fn(Container $c) => new ApprovalService(
            $c->get('repository.approval'),
            $c->get('repository.user'),
            $c->get('logger'),
            $c->get('service.notification'),
            [
                // Ownership/access checks for the entity an approval request
                // is raised about: before a request can be created, verify
                // the actor's organization/access actually includes that
                // entity via the entity's own service, exactly as its own
                // controller would (mirrors service.custom_field's
                // entityAccessors wiring above — TROPATTCRM-557).
                'task' => fn(string $publicId, array $actor) => $c->get('service.task')->get($publicId, $actor),
                'project' => fn(string $publicId, array $actor) => $c->get('service.project')->get($publicId, $actor),
                'comment' => function (string $publicId, array $actor) use ($c) {
                    $comment = $c->get('repository.comment')->findByPublicId($publicId);
                    if (!$comment || (string)($comment['deleted_at'] ?? '') !== '') {
                        return null;
                    }
                    $taskPublicId = (string)($comment['task_public_id'] ?? '');
                    if ($taskPublicId === '' || $c->get('service.task')->get($taskPublicId, $actor) === null) {
                        return null;
                    }
                    return $comment;
                },
            ]
        ));
        $this->container->factory('service.mcp_policy', fn() => new \Api\System\Library\Service\McpSafetyPolicyService());
        $this->container->factory('service.recycle_bin', fn(Container $c) => new RecycleBinService(
            $c->get('repository.recycle_bin'),
            $c->get('repository.file'),
            $c->get('logger')
        ));
        $this->container->factory('service.import', fn(Container $c) => new ImportService(
            $c->get('repository.import'),
            $c->get('service.project'),
            $c->get('service.task'),
            $c->get('logger'),
            $c->get('lang')
        ));
        $this->container->factory('service.export', fn(Container $c) => new ExportService(
            $c->get('repository.export'),
            $c->get('service.project'),
            $c->get('service.task'),
            $c->get('logger'),
            $this->basePath,
            (string)$c->get('config')->get('default.storage.base', dirname($this->basePath) . '/storage_api')
        ));
        $this->container->factory('service.feature_flag', fn(Container $c) => new FeatureFlagService(
            $c->get('repository.feature_flag'),
            $c->get('logger'),
            (array)$this->config->get('feature_flags.feature_flags', [])
        ));
        $this->container->factory('service.organization', fn(Container $c) => new OrganizationService(
            $c->get('repository.organization'),
            $c->get('repository.user'),
            $c->get('logger'),
            $c->get('lang')
        ));
        $this->container->factory('service.organization_context', fn(Container $c) => new \Api\System\Library\Service\OrganizationContextService(
            $c->get('repository.organization')
        ));
        $this->container->factory('service.tag', fn(Container $c) => new TagService(
            $c->get('repository.tag'),
            $c->get('service.task')
        ));
        $this->container->factory('service.file', fn(Container $c) => new FileService(
            $c->get('repository.file'),
            (string)$this->config->get('default.storage.uploads', dirname($this->basePath) . '/storage_api/uploads'),
            (string)$this->config->get('default.storage.quarantine', dirname($this->basePath) . '/storage_api/quarantine'),
            (int)$this->config->get('security.uploads.max_size_bytes', 104857600),
            (array)$this->config->get('security.uploads.forbidden_extensions', []),
            (array)$this->config->get('security.uploads.quarantine_extensions', []),
            (array)$this->config->get('security.uploads.quarantine_mime_prefixes', []),
            $c->get('repository.task'),
            $c->get('repository.project'),
            $c->get('repository.knowledge'),
            $c->get('repository.recycle_bin'),
            $c->get('logger'),
            $c->get('service.ai_semantic_index'),
            $c->get('service.task_activity'),
            $c->get('service.external_user'),
            $c->get('repository.comment'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.user', fn(Container $c) => new UserService(
            $c->get('repository.user_management'),
            $c->get('repository.role'),
            $c->get('security.hasher'),
            $c->get('policy.hierarchy'),
            $c->get('logger'),
            $c->get('service.logs'),
            $c->get('repository.session'),
            $c->get('repository.team')
        ));
        $this->container->factory('service.user_profile', fn(Container $c) => new UserProfileService(
            $c->get('repository.user_management'),
            $c->get('repository.session'),
            $c->get('service.setting'),
            $c->get('security.hasher'),
            $c->get('logger'),
            $c->get('repository.password_reset'),
            (string)$this->config->get('default.storage.avatars', dirname($this->basePath) . '/storage_api/avatars'),
            $c->get('service.notification'),
            $c->has('module.notification_channels') ? $c->get('module.notification_channels') : null,
            $c->has('db.pdo') ? $c->get('db.pdo') : null
        ));
        $this->container->factory('service.email_delivery', fn(Container $c) => new EmailDeliveryService(
            (array)$this->config->get('integrations.email', []),
            $c->get('logger')
        ));
        $this->container->factory('service.invitation', fn(Container $c) => new InvitationService(
            $c->get('repository.invitation'),
            $c->get('repository.user'),
            $c->get('repository.user_management'),
            $c->get('repository.role'),
            $c->get('security.hasher'),
            $c->get('security.token'),
            $c->get('logger'),
            $c->get('service.rate_limiter'),
            $c->get('repository.organization'),
            $c->get('service.email_delivery'),
            (string)$this->config->get('integrations.email.public_url', '')
        ));
        $this->container->factory('service.password_reset', fn(Container $c) => new PasswordResetService(
            $c->get('repository.password_reset'),
            $c->get('repository.user'),
            $c->get('repository.session'),
            $c->get('repository.user_management'),
            $c->get('security.hasher'),
            $c->get('security.token'),
            $c->get('logger'),
            $c->get('service.rate_limiter'),
            $c->get('service.email_delivery'),
            (string)$this->config->get('integrations.email.public_url', '')
        ));
        $this->container->factory('service.two_factor', fn(Container $c) => new TwoFactorService(
            $c->get('repository.two_factor'),
            $c->get('repository.user'),
            $c->get('security.hasher'),
            $c->get('security.token'),
            $c->get('logger'),
            trim((string)$this->config->get('security.ai.encryption_key', '')) ?: trim((string)($_SERVER['APP_KEY'] ?? $_ENV['APP_KEY'] ?? ''))
        ));
        $this->container->factory('service.impersonation', fn(Container $c) => new ImpersonationService(
            $c->get('repository.impersonation'),
            $c->get('repository.user_management'),
            $c->get('repository.session'),
            $c->get('repository.auth'),
            $c->get('policy.hierarchy'),
            $c->get('security.token'),
            $c->get('logger'),
            (int)$this->config->get('security.auth.access_token_ttl', 2592000)
        ));
        $this->container->factory('service.role', fn(Container $c) => new RoleService($c->get('repository.role'), $c->get('logger')));
        $this->container->factory('service.permission', fn(Container $c) => new PermissionService(
            $c->get('repository.permission'),
            $c->get('repository.role_permission'),
            $c->get('repository.role'),
            $c->get('logger'),
            $c->get('lang')
        ));
        $this->container->factory('service.admin_role_matrix', fn(Container $c) => new AdminRoleMatrixService(
            $c->get('service.permission')
        ));
        $this->container->factory('service.authz', fn(Container $c) => new AuthzService($c->get('repository.role_permission')));
        $this->container->factory('service.logs', fn(Container $c) => new LogsService($c->get('repository.logs')));
        $this->container->factory('service.migration', fn(Container $c) => new MigrationService(
            $c->get('db.connection_manager'),
            $c->get('db.migrations')
        ));
        $this->container->factory('service.team', fn(Container $c) => new \Api\System\Library\Service\TeamService(
            $c->get('repository.team'),
            $c->get('service.notification'),
            $c->get('service.chat')
        ));
        $this->container->factory('service.department', fn(Container $c) => new \Api\System\Library\Service\DepartmentService(
            $c->get('repository.team'),
            $c->get('service.notification')
        ));
        $this->container->factory('service.company', fn(Container $c) => new \Api\System\Library\Service\CompanyService(
            $c->get('repository.counterparty'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('service.ai_semantic_index')
        ));
        $this->container->factory('service.client', fn(Container $c) => new \Api\System\Library\Service\ClientService(
            $c->get('repository.counterparty'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('service.ai_semantic_index')
        ));
        $this->container->factory('service.counterparty', fn(Container $c) => new \Api\System\Library\Service\CounterpartyService(
            $c->get('repository.counterparty'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('service.ai_semantic_index'),
            $c->get('service.contact')
        ));
        $this->container->factory('service.client_cabinet', fn(Container $c) => new ClientCabinetService(
            $c->get('repository.client_cabinet')
        ));
        $this->container->factory('service.contact', fn(Container $c) => new \Api\System\Library\Service\ContactService(
            $c->get('repository.contact'),
            $c->get('repository.counterparty'),
            $c->get('repository.user_management'),
            $c->get('policy.hierarchy'),
            $c->get('repository.user'),
            $c->get('repository.auth'),
            $c->get('service.ai_semantic_index')
        ));
        $this->container->factory('service.session', fn(Container $c) => new \Api\System\Library\Service\SessionService(
            $c->get('repository.session'),
            $c->get('logger')
        ));
        $this->container->factory('service.notification', fn(Container $c) => new NotificationService(
            $c->get('repository.notification'),
            $c->get('repository.user'),
            $c->get('logger'),
            $c->get('repository.task'),
            $c->get('service.notification_push'),
            $c->get('lang'),
            $c->get('service.setting'),
            $c->get('repository.calendar_event'),
            $c->get('service.email_delivery'),
            (string)$this->config->get('integrations.email.public_url', '')
        ));
        $this->container->factory('service.chat', fn(Container $c) => new ChatService(
            $c->get('db.pdo'),
            $c->get('service.notification'),
            $c->get('lang')
        ));
        $this->container->factory('service.notification_push', fn(Container $c) => new \Api\System\Library\Service\NotificationPushService(
            $c->get('repository.notification_push_subscription'),
            $c->get('repository.notification_push_queue'),
            $c->get('logger'),
            $this->config,
            $c->get('lang')
        ));
        $this->container->factory('service.reminder', fn(Container $c) => new ReminderService(
            $c->get('repository.reminder'),
            $c->get('repository.task'),
            $c->get('logger'),
            $c->get('service.notification')
        ));
        $this->container->factory('service.calendar', fn(Container $c) => new CalendarService(
            $c->get('repository.calendar_event'),
            $c->get('repository.task'),
            $c->get('repository.project'),
            $c->get('repository.reminder'),
            $c->get('logger'),
            $c->get('service.notification'),
            $c->get('repository.user'),
            $c->get('module.domain_event'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.business_calendar', fn(Container $c) => new BusinessCalendarService(
            $c->get('repository.business_calendar'),
            $c->get('logger')
        ));
        $this->container->factory('service.recurring_processor', fn(Container $c) => new \Api\System\Library\Service\RecurringProcessorService(
            $c->get('repository.recurring'),
            $c->get('repository.task'),
            $c->get('repository.project'),
            $c->get('repository.reminder'),
            $c->get('repository.calendar_event'),
            $c->get('db.pdo'),
            $c->get('service.calendar'),
            $c->get('service.task'),
            $c->get('module.domain_event')
        ));
        $this->container->factory('service.worklog', fn(Container $c) => new WorklogService(
            $c->get('repository.worklog'),
            $c->get('repository.task'),
            $c->get('repository.user_management'),
            $c->get('repository.team'),
            $c->get('logger'),
            $c->has('service.external_user') ? $c->get('service.external_user') : null,
            null,
            null,
            $c->has('service.setting') ? $c->get('service.setting') : null,
            $c->get('module.domain_event')
        ));
        $this->container->factory('service.dashboard', fn(Container $c) => new DashboardService(
            $c->get('repository.dashboard'),
            $c->get('repository.team')
        ));
        $this->container->factory('service.analytics', fn(Container $c) => new AnalyticsService(
            $c->get('repository.analytics'),
            $c->get('repository.team'),
            $c->get('repository.user_management'),
            $c->get('repository.analytics_insights'),
            $c->get('repository.department'),
            $c->get('service.setting')
        ));
        $this->container->factory('service.task_activity', fn(Container $c) => new TaskActivityService(
            $c->get('repository.task_activity')
        ));
        $this->container->factory('service.work_cycle', fn(Container $c) => new WorkCycleService(
            $c->get('repository.work_cycle'),
            $c->get('repository.cycle_task'),
            $c->get('repository.cycle_snapshot'),
            $c->get('repository.task'),
            $c->get('service.task'),
            $c->get('service.project'),
            $c->get('service.task_activity'),
            $c->get('service.task_estimate')
        ));

        $this->container->factory('service.project_module', fn(Container $c) => new ProjectModuleService(
            new \Api\Model\Project\ProjectModuleRepository($c->get('db.pdo')),
            new \Api\Model\Project\ProjectModuleTaskRepository($c->get('db.pdo')),
            new \Api\Model\Project\ProjectModuleMemberRepository($c->get('db.pdo')),
            new \Api\Model\Project\ProjectModuleLinkRepository($c->get('db.pdo')),
            $c->get('service.project'),
            $c->get('repository.task'),
            $c->get('service.task')
        ));

        $this->container->factory('repository.estimate_set', fn(Container $c) => new \Api\Model\Estimate\EstimateSetRepository($c->get('db.pdo')));
        $this->container->factory('repository.estimate_option', fn(Container $c) => new \Api\Model\Estimate\EstimateOptionRepository($c->get('db.pdo')));
        $this->container->factory('repository.task_estimate', fn(Container $c) => new \Api\Model\Estimate\TaskEstimateRepository($c->get('db.pdo')));

        $this->container->factory('service.task_estimate', fn(Container $c) => new TaskEstimateService(
            $c->get('repository.estimate_set'),
            $c->get('repository.estimate_option'),
            $c->get('repository.task_estimate'),
            $c->get('service.task'),
            $c->get('db.pdo')
        ));

        $this->container->factory('repository.sticky_note', fn(Container $c) => new \Api\Model\Sticky\StickyNoteRepository($c->get('db.pdo')));

        $this->container->factory('service.sticky_note', fn(Container $c) => new StickyNoteService(
            $c->get('repository.sticky_note'),
            $c->get('repository.knowledge'),
            $c->get('repository.project'),
            $c->get('service.task'),
            $c->get('logger'),
            $c->get('request')->requestId,
            new HtmlSanitizer()
        ));

        $this->container->factory('repository.agent_memory', fn(Container $c) => new \Api\Model\Agent\AgentMemoryRepository($c->get('db.pdo')));

        $this->container->factory('service.agent_memory', fn(Container $c) => new \Api\System\Library\Service\AgentMemoryService(
            $c->get('repository.agent_memory'),
            $c->get('logger'),
            $c->get('request')->requestId
        ));

        $this->container->factory('repository.agent_experience', fn(Container $c) => new \Api\Model\Agent\AgentExperienceRepository($c->get('db.pdo')));

        $this->container->factory('service.agent_experience', fn(Container $c) => new \Api\System\Library\Service\AgentExperienceService(
            $c->get('repository.agent_experience'),
            $c->get('logger'),
            $c->get('request')->requestId
        ));

        $this->container->factory('repository.project_lesson', fn(Container $c) => new \Api\Model\Agent\ProjectLessonRepository($c->get('db.pdo')));

        $this->container->factory('service.project_lesson', fn(Container $c) => new \Api\System\Library\Service\ProjectLessonService(
            $c->get('repository.project_lesson'),
            $c->get('service.project'),
            $c->get('logger'),
            $c->get('request')->requestId,
            $c->get('repository.agent_experience'),
            $c->get('service.task')
        ));

        $this->container->factory('repository.agent_playbook', fn(Container $c) => new \Api\Model\Agent\AgentPlaybookRepository($c->get('db.pdo')));

        $this->container->factory('service.agent_playbook', fn(Container $c) => new \Api\System\Library\Service\AgentPlaybookService(
            $c->get('repository.agent_playbook')
        ));

        $this->container->factory('service.agent_playbook_admin', fn(Container $c) => new \Api\System\Library\Service\AgentPlaybookAdminService(
            $c->get('repository.agent_playbook'),
            $c->get('logger'),
            $c->get('request')->requestId
        ));

        $this->container->factory('service.spec', fn(Container $c) => new \Api\System\Library\Service\SpecService(
            $c->get('db.pdo')
        ));

        $this->container->factory('service.knowledge_page_version', fn(Container $c) => new KnowledgePageVersionService(
            new \Api\Model\Knowledge\KnowledgePageVersionRepository($c->get('db.pdo')),
            $c->get('service.project'),
            $c->get('logger'),
            $c->get('request')->requestId,
            $c->get('repository.knowledge')
        ));

        $this->container->factory('service.activity', fn(Container $c) => new ActivityService(
            $c->get('repository.activity')
        ));
        $this->container->factory('service.admin_widget', fn(Container $c) => new AdminWidgetService(
            $c->get('repository.admin_widget'),
            $c->get('config')
        ));
        $this->container->factory('service.api_client', fn(Container $c) => new ApiClientService(
            $c->get('repository.api_client'),
            $c->get('security.token'),
            $c->get('logger'),
            $c->get('repository.auth'),
            $c->get('repository.permission')
        ));
        $this->container->factory('service.oauth', fn(Container $c) => new \Api\System\Library\Service\OAuthService(
            $c->get('db.pdo'),
            $c->get('logger')
        ));
        $this->container->factory('service.mcp_ledger', fn(Container $c) => new \Api\System\Library\Service\McpLedgerService(
            $c->get('db.pdo')
        ));
        $this->container->factory('service.agent_observability', fn(Container $c) => new \Api\System\Library\Service\AgentObservabilityService(
            $c->get('db.pdo'),
            $c->get('service.mcp_ledger'),
            $c->has('service.setting') ? $c->get('service.setting') : null
        ));
        $this->container->factory('service.mcp_concurrency', fn(Container $c) => new \Api\System\Library\Service\McpConcurrencyService(
            $c->get('db.pdo')
        ));
        $this->container->factory('service.mcp_anomaly', fn(Container $c) => new \Api\System\Library\Service\McpAnomalyService(
            $c->get('service.mcp_ledger'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.mcp_tasks', fn(Container $c) => new \Api\System\Library\Service\McpTaskService(
            $c->get('db.pdo')
        ));
        $this->container->factory('service.mcp_task_runner', fn(Container $c) => new \Api\System\Library\Service\McpTaskRunner(
            $c->get('service.mcp_tasks')
        ));
        $this->container->factory('repository.agent_run', fn(Container $c) => new \Api\Model\Agent\AgentRunRepository($c->get('db.pdo')));
        $this->container->factory('service.agent_run', fn(Container $c) => new \Api\System\Library\Service\AgentRunService(
            $c->get('repository.agent_run'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.agent_run_runner', fn(Container $c) => new \Api\System\Library\Service\AgentRunRunner(
            $c->get('service.agent_run'),
            $c->get('service.mcp_task_runner')
        ));
        $this->container->factory('service.web_workers', fn(Container $c) => new \Api\System\Library\Service\WebWorkerService(
            $c->get('db.pdo')
        ));
        $this->container->factory('service.webhook', fn(Container $c) => new WebhookService(
            $c->get('repository.webhook'),
            $c->get('logger'),
            $c->get('config')
        ));
        $this->container->factory('service.ops', fn(Container $c) => new OpsService(
            $c->get('service.admin_widget'),
            $c->get('service.webhook'),
            $c->get('service.mcp_ledger')
        ));
        $this->container->factory('service.search', fn(Container $c) => new SearchService(
            $c->get('repository.search'),
            $c->get('repository.knowledge'),
            $c->get('repository.user_management')
        ));
        $this->container->factory('service.setting', fn(Container $c) => new SettingService(
            $c->get('repository.setting')
        ));
        $this->container->factory('service.language_registry', fn(Container $c) => new \Api\System\Library\Service\LanguageRegistryService(
            $c->get('service.setting'),
            $this->basePath
        ));
        $this->container->factory('service.language_pack_installer', fn(Container $c) => new \Api\System\Library\Service\LanguagePackInstaller(
            $c->get('service.language_registry'),
            new \Api\System\Library\Service\LanguageFileAstValidator(),
            $this->basePath,
            new \Api\System\Library\Security\UrlSafetyValidator()
        ));
        $this->container->factory('service.language_pack_updater', fn(Container $c) => new \Api\System\Library\Service\LanguagePackUpdater(
            $c->get('service.language_registry'),
            new \Api\System\Library\Service\LanguageFileAstValidator(),
            $c->get('module.config'),
            $this->basePath,
            new \Api\System\Library\Security\UrlSafetyValidator()
        ));
        $this->container->factory('service.earnings', fn(Container $c) => new \Api\System\Library\Service\EarningsService(
            $c->get('repository.worklog'),
            $c->get('db.pdo')
        ));
        $this->container->factory('service.retention', fn(Container $c) => new RetentionService(
            $c->get('service.setting')
        ));
        $this->container->factory('service.ai_provider', fn(Container $c) => new AiProviderService(
            $c->get('repository.ai_provider'),
            $c->get('service.setting'),
            $c->get('logger'),
            $c->get('config'),
            $c->get('service.ai_provider_client_factory'),
            $c->get('request'),
            $c->get('service.ai_chat_budget')
        ));
        $this->container->factory('service.ai_provider_client.openai_compatible', fn(Container $c) => new OpenAiCompatibleProviderClient());
        $this->container->factory('service.ai_provider_client.mock', fn(Container $c) => new MockAiProviderClient());
        $this->container->factory('service.ai_provider_client.custom_http', fn(Container $c) => new CustomHttpProviderClient());
        $this->container->factory('service.ai_provider_client_factory', fn(Container $c) => new AiProviderClientFactory(
            $c->get('service.ai_provider_client.openai_compatible'),
            $c->get('service.ai_provider_client.mock'),
            $c->get('service.ai_provider_client.custom_http')
        ));
        $this->container->factory('service.ai_action_type', fn(Container $c) => new AiActionTypeService(
            $c->get('service.setting'),
            $c->get('config'),
            $c->get('repository.ai_intent_settings')
        ));
        $this->container->factory('service.ai_availability', fn(Container $c) => new AiAvailabilityService(
            $c->get('service.ai_intent_settings'),
            $c->get('repository.ai_provider'),
            $c->get('service.feature_flag')
        ));
        $this->container->factory('service.ai_action', fn(Container $c) => new AiActionService(
            $c->get('repository.ai_provider'),
            $c->get('repository.ai_runtime'),
            $c->get('repository.ai_intent_settings'),
            $c->get('service.ai_action_type'),
            $c->get('service.ai_provider'),
            $c->get('service.feature_flag'),
            $c->get('service.ai_rate_limit'),
            $c->get('service.ai_cost_limit'),
            $c->get('logger'),
            $c->get('lang')
        ));
        $this->container->factory('service.ai_chat_run_cleanup', fn(Container $c) => new \Api\System\Library\Service\AiChatRunCleanupService($c->get('db.pdo'), $c->get('service.setting')));
        $this->container->factory('service.ai_chat_budget', fn(Container $c) => new \Api\System\Library\Service\AiChatBudgetService($c->get('db.pdo'), $c->get('service.setting')));
        $this->container->factory('service.ai_rate_limit', fn(Container $c) => new AiRateLimitService(
            $c->get('repository.ai_runtime'),
            $c->get('service.setting')
        ));
        $this->container->factory('service.ai_cost_limit', fn(Container $c) => new AiCostLimitService(
            $c->get('repository.ai_runtime'),
            $c->get('service.setting')
        ));
        $this->container->factory('service.ai_masking', fn(Container $c) => new AiMaskingService());
        $this->container->factory('service.ai_context_builder.task', fn(Container $c) => new TaskAiContextBuilder(
            $c->get('service.ai_masking'),
            $c->get('service.project'),
            $c->get('service.client'),
            $c->get('service.comment'),
            $c->get('service.subtask'),
            $c->get('service.checklist'),
            $c->get('service.task')
        ));
        $this->container->factory('service.ai_context_builder.project', fn(Container $c) => new ProjectAiContextBuilder(
            $c->get('service.project'),
            $c->get('service.project_summary'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.client', fn(Container $c) => new ClientAiContextBuilder(
            $c->get('service.client'),
            $c->get('service.project'),
            $c->get('service.task'),
            $c->get('service.calendar'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.calendar', fn(Container $c) => new CalendarAiContextBuilder(
            $c->get('service.calendar'),
            $c->get('service.task'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.dashboard', fn(Container $c) => new DashboardAiContextBuilder(
            $c->get('service.dashboard'),
            $c->get('service.analytics'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.admin', fn(Container $c) => new AdminAiContextBuilder(
            $c->get('service.admin_widget'),
            $c->get('service.logs'),
            $c->get('service.webhook'),
            $c->get('service.workflow'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.import', fn(Container $c) => new ImportAiContextBuilder(
            $c->get('service.import'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder.security', fn(Container $c) => new SecurityAiContextBuilder(
            $c->get('service.logs'),
            $c->get('service.ai_masking')
        ));
        $this->container->factory('service.ai_context_builder', fn(Container $c) => new AiContextBuilder(
            $c->get('service.ai_context_builder.task'),
            $c->get('service.ai_context_builder.project'),
            $c->get('service.ai_context_builder.client'),
            $c->get('service.ai_context_builder.calendar'),
            $c->get('service.ai_context_builder.dashboard'),
            $c->get('service.ai_context_builder.admin'),
            $c->get('service.ai_context_builder.import'),
            $c->get('service.ai_context_builder.security')
        ));
        $this->container->factory('service.ai_token_budget', fn(Container $c) => new AiTokenBudgetService());
        $this->container->factory('service.ai_prompt_builder', fn(Container $c) => new AiPromptBuilderService(
            $c->get('service.ai_token_budget')
        ));
        $this->container->factory('service.ai_suggestion', fn(Container $c) => new AiSuggestionService(
            $c->get('repository.ai_provider'),
            $c->get('repository.ai_runtime'),
            $c->get('repository.ai_intent_settings'),
            $c->get('service.ai_retention'),
            $c->get('service.ai_prompt_schema'),
            $c->get('service.ai_prompt_builder'),
            $c->get('service.ai_context_builder'),
            $c->get('service.ai_rate_limit'),
            $c->get('service.ai_cost_limit'),
            $c->get('service.task'),
            $c->get('service.project'),
            $c->get('service.client'),
            $c->get('service.calendar'),
            $c->get('service.setting'),
            $c->get('service.ai_provider'),
            $c->get('service.feature_flag'),
            $c->get('logger'),
            $c->get('config'),
            $c->get('lang')
        ));
        $this->container->factory('service.ai_usage', fn(Container $c) => new AiUsageService(
            $c->get('repository.ai_runtime'),
            $c->get('service.logs')
        ));
        $this->container->factory('service.ai_job', fn(Container $c) => new AiJobService(
            $c->get('repository.ai_runtime'),
            $c->get('repository.ai_provider'),
            $c->get('service.feature_flag'),
            $c->get('service.setting'),
            $c->get('logger'),
            $c->get('service.ai_retention')
        ));
        $this->container->factory('service.ai_settings', fn(Container $c) => new AiSettingsService(
            $c->get('service.setting'),
            $c->get('service.feature_flag'),
            $c->get('repository.ai_provider')
        ));
        $this->container->factory('service.ai_preference', fn(Container $c) => new AiPreferenceService(
            $c->get('service.setting'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_user_preference', fn(Container $c) => new AiUserPreferenceService(
            $c->get('service.setting'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_retention', fn(Container $c) => new AiRetentionPolicyService(
            $c->get('service.setting'),
            $c->get('config'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_intent_settings', fn(Container $c) => new AiIntentSettingService(
            $c->get('repository.ai_intent_settings'),
            $c->get('repository.ai_json_schemas'),
            $c->get('repository.ai_prompt_templates'),
            $c->get('repository.ai_provider'),
            $c->get('service.setting'),
            $c->get('logger'),
            $c->get('config'),
            $c->get('lang')
        ));
        $this->container->factory('service.ai_prompt_schema', fn(Container $c) => new AiPromptSchemaService(
            $c->get('service.ai_prompt_template'),
            $c->get('service.ai_json_schema')
        ));
        $this->container->factory('service.ai_prompt_template', fn(Container $c) => new AiPromptTemplateService(
            $c->get('repository.ai_prompt_templates'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_json_schema', fn(Container $c) => new AiJsonSchemaService(
            $c->get('repository.ai_json_schemas'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_cron_scheduler', fn(Container $c) => new AiCronSchedulerService(
            $c->get('service.ai_job'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_semantic_index', fn(Container $c) => new AiSemanticIndexService(
            $c->get('config'),
            $c->get('logger')
        ));
        $this->container->factory('service.ai_chat_agent', fn(Container $c) => new \Api\System\Library\Service\AiChatAgentService(
            $c,
            $c->get('db.pdo'),
            $c->get('service.ai_provider'),
            $c->get('service.ai_availability'),
            $c->get('service.ai_provider_client_factory'),
            $c->get('service.ai_token_budget'),
            $c->get('service.ai_usage'),
            $c->get('service.ai_cost_limit')
        ));
        $this->container->factory('service.rate_limiter', fn() => new RateLimitService());

        $this->container->factory('service.idempotency', fn(Container $c) => new \Api\System\Library\Service\IdempotencyService(
            $c->get('repository.idempotency')
        ));

        $this->container->factory('service.app_capabilities', fn() => new \Api\System\Library\Service\AppCapabilitiesService());

        $this->container->factory('cache.api', fn(Container $c) => new ApiFileCache(
            $this->config,
            $c->get('logger')
        ));

        $this->container->factory('controller.module', fn(Container $c) => new \Api\Controller\Module\ModuleController($c));
        $this->container->factory('service.idea', fn(Container $c) => new \Api\System\Library\Service\IdeaService(
            // Resolve per query instead of once: a long AI call can outlive the
            // handle captured when the service was built (see ConnectionManager).
            fn() => $c->get('db.pdo'),
            $c->get('lang')
        ));

        $this->container->factory('service.intake_item', fn(Container $c) => new IntakeItemService(
            $c->get('repository.intake_item'),
            $c->get('repository.intake_item_activity'),
            $c->get('service.task'),
            $c->get('service.project'),
            $c->get('service.notification'),
            $c->get('lang'),
            $c->get('module.domain_event')
        ));

        $this->container->factory('service.external_user', fn(Container $c) => new \Api\System\Library\Service\ExternalUserService(
            $c->get('repository.user'),
            $c->get('repository.role'),
            $c->get('repository.contact'),
            $c->get('service.contact'),
            $c->get('security.hasher'),
            $c->get('security.token'),
            $c->get('logger'),
            $c->get('config'),
            $c->get('repository.auth'),
            // ProjectRepository, not service.project: see the constructor
            // docblock in ExternalUserService for why (circular DI).
            $c->get('repository.project')
        ));

        $router = new Router();
        /** @var array<int,array<string,mixed>> $routes */
        $routes = require $this->basePath . '/config/routes.php';
        $router->addMany($routes);

        $this->initModuleSystem($router);

        $this->container->set('router', $router);
    }

    private function initModuleSystem(Router $router): void
    {
        try {
            $this->initModuleSystemInternal($router);
        } catch (\Throwable $e) {
            AppLog::error('[ModuleSystem] initModuleSystem failed: ' . $e->getMessage());
        }
    }

    private const MODULE_SCHEMA_CACHE_TTL_SECONDS = 3600;

    private function buildModuleSchemaCacheKey(string $driver, mixed $dbConfig, string $storageBase): ?string
    {
        if ($storageBase === '') {
            return null;
        }

        $cfg = is_array($dbConfig) ? $dbConfig : [];
        if ($driver === 'sqlite') {
            $database = (string)($cfg['database'] ?? ':memory:');
            if ($database === '' || $database === ':memory:' || str_starts_with($database, 'file::memory:')) {
                return null;
            }
            $realPath = realpath($database) ?: $database;
            $inode = is_file($realPath) ? (int)@fileinode($realPath) : 0;
            return 'sqlite|' . $realPath . '|' . $inode . '|' . $storageBase;
        }

        $host = (string)($cfg['host'] ?? '');
        $port = (string)($cfg['port'] ?? '');
        $database = (string)($cfg['database'] ?? '');
        return $driver . '|' . $host . '|' . $port . '|' . $database . '|' . $storageBase;
    }

    private function computeCoreModuleSchemaFingerprint(): string
    {
        $versionFile = dirname($this->basePath) . '/VERSION';
        $parts = [is_file($versionFile) ? trim((string)@file_get_contents($versionFile)) : ''];
        $watchedFiles = [
            $this->basePath . '/system/library/app.php',
            $this->basePath . '/system/library/module/ModuleConfig.php',
            $this->basePath . '/system/library/module/ModuleMigrationRunner.php',
            $this->basePath . '/system/library/module/ModuleErrorHandler.php',
            $this->basePath . '/system/library/module/ModuleAuditLogger.php',
            $this->basePath . '/system/library/module/ModuleDeprecation.php',
            $this->basePath . '/system/library/module/ModuleCronScheduler.php',
            $this->basePath . '/system/library/module/ModuleJobDispatcher.php',
            $this->basePath . '/system/library/module/ModuleWebhookDispatcher.php',
        ];
        foreach ($watchedFiles as $path) {
            $parts[] = (string)(int)@filemtime($path);
        }
        return sha1(implode('|', $parts));
    }

    /**
     * @param array<int, array<string, mixed>> $activeModules
     * @param array<string, array<int, \Api\System\Library\Module\ScheduledTask>> $scheduledTasksByModule
     * @param array<string, string> $modulePermissions
     */
    private function computeModuleSyncFingerprint(array $activeModules, array $scheduledTasksByModule, array $modulePermissions): string
    {
        $modulesSummary = [];
        foreach ($activeModules as $reg) {
            $modulesSummary[] = (string)($reg['module_name'] ?? '') . '@' . (string)($reg['version'] ?? '');
        }
        sort($modulesSummary);

        $tasksSummary = [];
        foreach ($scheduledTasksByModule as $modName => $tasks) {
            foreach ($tasks as $task) {
                $tasksSummary[] = implode('|', [
                    (string)$modName,
                    $task->name,
                    $task->description,
                    $task->schedule,
                    (string)($task->handler[0] ?? ''),
                    (string)($task->handler[1] ?? ''),
                    $task->enabled ? '1' : '0',
                    (string)$task->timeout,
                    $task->overlapAllowed ? '1' : '0',
                ]);
            }
        }
        sort($tasksSummary);

        $permCodes = array_keys($modulePermissions);
        sort($permCodes);

        return sha1(json_encode([$modulesSummary, $tasksSummary, $permCodes], JSON_UNESCAPED_UNICODE) ?: '');
    }

    private function initModuleSystemInternal(Router $router): void
    {
        /** @var PluginManager $pluginManager */
        $pluginManager = $this->container->get('plugin.manager');

        $pdo = $this->container->get('db.pdo');
        $dbConfig = $this->config->get('database.connections.' . ($this->config->get('database.default') ?: 'sqlite'));
        $driver = (string)($dbConfig['driver'] ?? 'sqlite');
        $storageBase = (string)($this->config->get('default.storage.base', dirname($this->basePath) . '/storage_api'));

        $moduleConfig = new ModuleConfig($pdo);
        $this->container->set('module.config', $moduleConfig);

        $moduleMigrations = new ModuleMigrationRunner($pdo);
        $this->container->set('module.migrations', $moduleMigrations);

        $moduleErrorHandler = new ModuleErrorHandler($pdo);
        $this->container->set('module.error_handler', $moduleErrorHandler);

        $moduleAuditLogger = new ModuleAuditLogger($pdo);
        $this->container->set('module.audit_logger', $moduleAuditLogger);

        $moduleDeprecation = new ModuleDeprecation($pdo);
        $this->container->set('module.deprecation', $moduleDeprecation);

        $moduleCache = new ModuleCache($storageBase);
        $this->container->set('module.cache', $moduleCache);

        $eventDispatcher = new EventDispatcher();
        $this->container->set('module.event_dispatcher', $eventDispatcher);

        // C-1 (accepted risk, 2026-08-25): module code runs in the same process
        // as core with the same privileges. There is no sandbox, no isolation.
        // The module installation gate (root-only, MODULE_SIGNING_KEY required,
        // fail-closed, .htaccess in modules/) is the sole barrier. See
        // SECURITY.md and MODULE_DEVELOPMENT.md for the trust model.
        $codeValidator = new ModuleCodeValidator();
        $this->container->set('module.code_validator', $codeValidator);

        $cronScheduler = new ModuleCronScheduler($pdo);
        $this->container->set('module.cron_scheduler', $cronScheduler);

        $jobDispatcher = new ModuleJobDispatcher($pdo);
        $this->container->set('module.job_dispatcher', $jobDispatcher);

        $webhookDispatcher = new ModuleWebhookDispatcher($pdo);
        $this->container->set('module.webhook_dispatcher', $webhookDispatcher);

        $notificationDispatcher = new ModuleNotificationDispatcher($pdo, fn() => $this->container->get('service.notification'));
        $this->container->set('module.notification_dispatcher', $notificationDispatcher);

        $featureFlags = new ModuleFeatureFlags($pdo);
        $this->container->set('module.feature_flags', $featureFlags);

        $ensureModuleTables = static function () use (
            $driver,
            $moduleConfig,
            $moduleMigrations,
            $moduleErrorHandler,
            $moduleAuditLogger,
            $moduleDeprecation,
            $cronScheduler,
            $jobDispatcher,
            $webhookDispatcher
        ): void {
            try { $moduleConfig->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.config: ' . $e->getMessage());
            }
            try { $moduleMigrations->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.migrations: ' . $e->getMessage());
            }
            try { $moduleErrorHandler->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.error_handler: ' . $e->getMessage());
            }
            try { $moduleAuditLogger->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.audit_logger: ' . $e->getMessage());
            }
            try { $moduleDeprecation->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.deprecation: ' . $e->getMessage());
            }
            try { $cronScheduler->ensureTables($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTables failed for module.cron_scheduler: ' . $e->getMessage());
            }
            try { $jobDispatcher->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.job_dispatcher: ' . $e->getMessage());
            }
            try { $webhookDispatcher->ensureTable($driver); } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] ensureTable failed for module.webhook_dispatcher: ' . $e->getMessage());
            }
        };

        $registerCoreTasks = static function () use ($cronScheduler): void {
            try {
                $cronScheduler->registerTask('knowledge', new \Api\System\Library\Module\ScheduledTask(
                    name: 'freshness.scan',
                    description: 'Scan published knowledge pages for freshness, mark overdue pages as needs_update',
                    schedule: '0 6 * * *',
                    handler: [\Api\System\Library\Service\KnowledgeCronTaskHandler::class, 'freshnessScan'],
                    timeout: 600,
                ));
                $cronScheduler->registerTask('knowledge', new \Api\System\Library\Module\ScheduledTask(
                    name: 'drafts.cleanup',
                    description: 'Clean up knowledge drafts older than 30 days',
                    schedule: '0 3 * * 0',
                    handler: [\Api\System\Library\Service\KnowledgeCronTaskHandler::class, 'draftsCleanup'],
                    timeout: 300,
                ));
                $cronScheduler->registerTask('knowledge', new \Api\System\Library\Module\ScheduledTask(
                    name: 'versions.cleanup',
                    description: 'Clean up old knowledge page versions beyond 50 per page',
                    schedule: '0 4 * * 0',
                    handler: [\Api\System\Library\Service\KnowledgeCronTaskHandler::class, 'versionsCleanup'],
                    timeout: 600,
                ));
                $cronScheduler->registerTask('knowledge', new \Api\System\Library\Module\ScheduledTask(
                    name: 'search.reindex',
                    description: 'Rebuild knowledge search index',
                    schedule: '0 5 * * *',
                    handler: [\Api\System\Library\Service\KnowledgeCronTaskHandler::class, 'reindexSearch'],
                    timeout: 600,
                ));
                $cronScheduler->registerTask('knowledge', new \Api\System\Library\Module\ScheduledTask(
                    name: 'trash.purge',
                    description: 'Permanently remove recycle-bin knowledge sections older than the configured retention window',
                    schedule: '30 3 * * *',
                    handler: [\Api\System\Library\Service\KnowledgeCronTaskHandler::class, 'purgeTrash'],
                    timeout: 600,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[KnowledgeCron] Task registration failed: ' . $e->getMessage());
            }

            try {
                $cronScheduler->registerTask('cycles', new \Api\System\Library\Module\ScheduledTask(
                    name: 'snapshots.capture_daily',
                    description: 'Capture daily burndown snapshots for all active cycles',
                    schedule: '30 0 * * *',
                    handler: [\Api\System\Library\Service\CycleSnapshotCronHandler::class, 'captureDaily'],
                    timeout: 300,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[CycleSnapshotCron] Task registration failed: ' . $e->getMessage());
            }

            try {
                $cronScheduler->registerTask('notifications', new \Api\System\Library\Module\ScheduledTask(
                    name: 'push.dispatch_queue',
                    description: 'Deliver queued web-push notifications (RFC 8291) to browser push services',
                    schedule: '* * * * *',
                    handler: [\Api\System\Library\Service\PushCronTaskHandler::class, 'dispatchQueue'],
                    timeout: 120,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[PushCron] Task registration failed: ' . $e->getMessage());
            }

            try {
                $cronScheduler->registerTask('finance', new \Api\System\Library\Module\ScheduledTask(
                    name: 'periods.auto_close',
                    description: 'Auto-close financial periods (weekly/monthly, with lag_days) by locking work_logs rate snapshots',
                    schedule: '0 2 * * *',
                    handler: [\Api\System\Library\Service\FinanceCronTaskHandler::class, 'autoClosePeriods'],
                    timeout: 600,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[FinanceCron] Task registration failed: ' . $e->getMessage());
            }

            try {
                $cronScheduler->registerTask('notifications', new \Api\System\Library\Module\ScheduledTask(
                    name: 'weekly_report.send',
                    description: 'Send the weekly task/time digest to users who enabled the profile preference',
                    schedule: '0 9 * * 1',
                    handler: [\Api\System\Library\Service\WeeklyReportCronHandler::class, 'run'],
                    timeout: 300,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[WeeklyReportCron] Task registration failed: ' . $e->getMessage());
            }

            try {
                $cronScheduler->registerTask('system', new \Api\System\Library\Module\ScheduledTask(
                    name: 'logs.rotate',
                    description: 'Rotate and compress application log files and prune expired database logs by retention policy',
                    schedule: '0 * * * *',
                    handler: [\Api\System\Library\Service\LogRotationCronTaskHandler::class, 'rotateLogs'],
                    timeout: 300,
                ));
            } catch (\Throwable $e) {
                AppLog::error('[LogRotationCron] Task registration failed: ' . $e->getMessage());
            }
        };

        $schemaCacheKey = $this->buildModuleSchemaCacheKey($driver, $dbConfig, $storageBase);
        $coreSchemaFingerprint = $schemaCacheKey !== null ? $this->computeCoreModuleSchemaFingerprint() : '';
        $cachedBootState = $schemaCacheKey !== null
            ? $moduleCache->getBootSchemaState($schemaCacheKey, self::MODULE_SCHEMA_CACHE_TTL_SECONDS)
            : null;
        $schemaAndCoreFresh = is_array($cachedBootState)
            && ($cachedBootState['schema_fingerprint'] ?? '') === $coreSchemaFingerprint
            && !empty($cachedBootState['core_tasks_registered']);
        $cacheDirty = false;

        if (!$schemaAndCoreFresh) {
            $ensureModuleTables();
            $registerCoreTasks();
            $cacheDirty = true;
        }

        $pluginManager->discover();

        $activeModules = [];
        $loadedModules = [];
        try {
            if ($schemaAndCoreFresh) {
                try {
                    $activeModules = $moduleConfig->getActiveModules(true);
                } catch (\Throwable $e) {
                    // Self-heal immediately if the database was reset while the cache file remained.
                    if ($schemaCacheKey !== null) {
                        $moduleCache->invalidateBootSchemaState($schemaCacheKey);
                    }
                    $schemaAndCoreFresh = false;
                    $ensureModuleTables();
                    $registerCoreTasks();
                    $cacheDirty = true;
                    $activeModules = $moduleConfig->getActiveModules();
                }
            } else {
                $activeModules = $moduleConfig->getActiveModules();
            }
            $loadedModuleNames = [];
            foreach ($activeModules as $reg) {
                $moduleName = (string)$reg['module_name'];
                try {
                    $pluginManager->load($moduleName);
                    if ($pluginManager->isLoaded($moduleName)) {
                        $loadedModuleNames[$moduleName] = true;
                    }

                    $autoloader = $this->container->get('module.autoloader');
                    $manifest = $pluginManager->getManifest($moduleName);
                    if ($manifest !== null) {
                        $autoloader->registerModule($manifest->name, $manifest->vendor);
                    }
                } catch (\Throwable $e) {
                    AppLog::error('[App::initModuleSystem] Module initialization/autoloader failed for "' . $moduleName . '": ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[App::initModuleSystem] Module loading query failed: ' . $e->getMessage());
        }

        try {
            $loadedModules = $pluginManager->getActive();
            foreach ($loadedModules as $name => $manifest) {
                if ($manifest->apiRoutes !== null) {
                    try {
                        $moduleDir = $pluginManager->getModulesDir() . '/' . $manifest->name;
                        $routeFile = $moduleDir . '/' . $manifest->apiRoutes;
                        $realModuleDir = realpath($moduleDir);
                        $realRouteFile = realpath($routeFile);
                        if ($realModuleDir !== false && $realRouteFile !== false
                            && str_starts_with($realRouteFile, $realModuleDir . DIRECTORY_SEPARATOR)
                            && is_file($realRouteFile)) {
                            $moduleRoutes = require $realRouteFile;
                            if (is_array($moduleRoutes) && $moduleRoutes !== []) {
                                $router->addManyFromModule($moduleRoutes, $name);
                            }
                        }
                    } catch (\Throwable $e) {
                        AppLog::error('[App::initModuleSystem] Route loading failed for module "' . $name . '": ' . $e->getMessage());
                    }
                }
            }
        } catch (\Throwable $e) {
            AppLog::error('[App::initModuleSystem] Active modules iteration failed: ' . $e->getMessage());
        }

        /** @var HookManager $hookManager */
        $hookManager = $this->container->get('hook.manager');

        $spRegistry = new ServiceProviderRegistry($this->container, $pluginManager, $hookManager);
        try { $spRegistry->registerAll(); } catch (\Throwable $e) {
            AppLog::error('[App::initModuleSystem] ServiceProvider registerAll failed: ' . $e->getMessage());
        }
        try { $spRegistry->bootAll(); } catch (\Throwable $e) {
            AppLog::error('[App::initModuleSystem] ServiceProvider bootAll failed (registerAll may also have failed): ' . $e->getMessage());
        }
        $this->container->set('module.service_provider_registry', $spRegistry);

        $scheduledTasksByModule = $spRegistry->getScheduledTasksByModule();
        $modulePermissions = [];
        foreach ($spRegistry->getProviders() as $provider) {
            foreach ($provider->getPermissions() as $permCode) {
                $code = (string)$permCode;
                if ($code !== '') {
                    $modulePermissions[$code] = str_replace('.', ' ', $code);
                }
            }
        }

        $moduleSyncFingerprint = $schemaCacheKey !== null
            ? $this->computeModuleSyncFingerprint($activeModules, $scheduledTasksByModule, $modulePermissions)
            : '';
        $moduleSyncFresh = $schemaAndCoreFresh
            && is_array($cachedBootState)
            && ($cachedBootState['module_sync_fingerprint'] ?? '') === $moduleSyncFingerprint;

        if (!$moduleSyncFresh) {
            // Modules declare cron work through ModuleServiceProviderInterface::getScheduledTasks().
            // Nothing consumed that declaration before, so the scheduler table stayed
            // empty and module cron tasks (for example the e-commerce-gateway outbox
            // delivery required by E-COM-04) never ran on any installation.
            try {
                if ($this->container->has('module.cron_scheduler')) {
                    $moduleCronScheduler = $this->container->get('module.cron_scheduler');
                    if ($moduleCronScheduler instanceof \Api\System\Library\Module\ModuleCronScheduler) {
                        foreach ($scheduledTasksByModule as $moduleName => $moduleTasks) {
                            foreach ($moduleTasks as $moduleTask) {
                                $moduleCronScheduler->registerTask((string)$moduleName, $moduleTask);
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                AppLog::error('[App::initModuleSystem] Module cron task registration failed: ' . $e->getMessage());
            }

            if ($modulePermissions !== []) {
                try {
                    $permissionService = $this->container->get('service.permission');
                    $ref = new \ReflectionClass($permissionService);
                    $permRepoProp = $ref->getProperty('permissions');
                    $permRepo = $permRepoProp->getValue($permissionService);
                    if ($permRepo instanceof \Api\Model\Permission\PermissionRepository) {
                        $permRepo->ensureRegistry($modulePermissions);
                    }
                } catch (\Throwable $e) {
                    AppLog::error('[ModuleSystem] Permission registration failed: ' . $e->getMessage());
                }
            }

            $cacheDirty = true;
        }

        if ($schemaCacheKey !== null && $cacheDirty) {
            $moduleCache->setBootSchemaState($schemaCacheKey, [
                'schema_fingerprint' => $coreSchemaFingerprint,
                'core_tasks_registered' => true,
                'module_sync_fingerprint' => $moduleSyncFingerprint,
                'cached_at' => time(),
            ]);
        }
    }

    private function shouldApplyGlobalRouteRateLimit(Request $request, string $routePath): bool
    {
        $method = strtoupper($request->method);
        if ($method === 'OPTIONS') {
            return false;
        }

        $path = strtolower(trim($routePath));
        if ($path === '') {
            return false;
        }

        // MCP has its own layered limiters (per-user/tool, per API key and per
        // workspace). Applying the generic per-user route window here as well
        // throttled multi-agent swarms at 120 calls/min across all MCP tools.
        if ($path === '/api/v1/mcp' || $path === 'api/v1/mcp') {
            return false;
        }

        if (
            $path === '/api/v1/security/password-reset'
            || $path === '/api/v1/security/password-reset/request'
            || $path === '/api/v1/security/password-reset/confirm'
            || $path === '/api/v1/security/invitations/accept'
        ) {
            // Dedicated rate limiters already exist for password-reset/invitation flows.
            // /api/v1/auth/login is intentionally NOT exempted — see Task 1.1 password spraying fix.
            return false;
        }

        if (
            str_starts_with($path, '/install/')
            || str_starts_with($path, '/internal/migration/')
            || str_starts_with($path, '/api/v1/health/')
        ) {
            return false;
        }

        if (in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
            return true;
        }

        if ($method === 'GET' && (str_contains($path, '/search') || str_contains($path, '/export'))) {
            return true;
        }

        return false;
    }

    /** @param array<string,mixed>|null $auth */
    private function globalRouteRateLimitKey(Request $request, string $routePath, ?array $auth): string
    {
        $actorPart = 'ip:' . trim($request->ip());
        if ($auth !== null) {
            $user = is_array($auth['user'] ?? null) ? $auth['user'] : [];
            $userPublicId = trim((string)($user['public_id'] ?? ''));
            $userId = (int)($user['id'] ?? 0);
            if ($userPublicId !== '') {
                $actorPart = 'usr:' . $userPublicId;
            } elseif ($userId > 0) {
                $actorPart = 'uid:' . (string)$userId;
            }
        }

        return hash('sha256', strtoupper($request->method) . '|' . strtolower(trim($routePath)) . '|' . $actorPart);
    }

    /**
     * For MCP 401 responses: distinguish "no credentials were provided at all"
     * ('missing') from "credentials were provided but not accepted" ('invalid'),
     * so a client can tell a missing Authorization header from a bad key.
     */
    private function mcpAuthIssue(): string
    {
        /** @var Request $request */
        $request = $this->container->get('request');
        if ($request->bearerToken() !== null && $request->bearerToken() !== '') {
            return 'invalid';
        }
        $cookieName = (string)$this->config->get('security.auth.cookie.name', 'crm_api_session');
        if (trim((string)$request->cookie($cookieName, '')) !== '') {
            return 'invalid';
        }
        return 'missing';
    }

    private function authenticate(?string $routePath = null): ?array
    {
        /** @var Request $request */
        $request = $this->container->get('request');
        $token = $request->bearerToken();
        $transport = 'bearer';
        if (!$token) {
            $cookieName = (string)$this->config->get('security.auth.cookie.name', 'crm_api_session');
            $token = trim((string)$request->cookie($cookieName, ''));
            $transport = 'cookie';
        }
        if (!$token && $request->method === 'GET' && !empty($request->query['token'])) {
            $token = trim((string)$request->query['token']);
            $transport = 'query';
        }
        if (!$token) {
            return null;
        }

        /** @var AuthService $auth */
        $auth = $this->container->get('service.auth');
        $userAgent = $request->userAgent();
        $me = $auth->me($token, $userAgent);

        if (!$me && str_starts_with($token, 'apk_')) {
            /** @var ApiClientService $apiClientService */
            $apiClientService = $this->container->get('service.api_client');
            $me = $apiClientService->authenticateByKey($token);
            if ($me !== null) {
                $transport = 'api_key';
            }
        }

        // OAuth access tokens are audience-bound to the MCP resource server.
        if (!$me && $routePath === '/api/v1/mcp' && str_starts_with($token, \Api\System\Library\Service\OAuthService::ACCESS_PREFIX)) {
            try {
                $oauthService = $this->container->has('service.oauth')
                    ? $this->container->get('service.oauth')
                    : new \Api\System\Library\Service\OAuthService($this->container->get('db.pdo'));
                if ($oauthService instanceof \Api\System\Library\Service\OAuthService) {
                    $me = $oauthService->authenticateAccessToken(
                        $token,
                        \Api\System\Library\Service\OAuthService::baseUrl($request->server, $request->headers)
                    );
                    if ($me !== null) {
                        $transport = 'oauth';
                    }
                }
            } catch (\Throwable) {
                $me = null;
            }
        }

        if (!$me) {
            return null;
        }

        // AuthService already reads the active user in the session lookup.
        // Reuse that ID instead of issuing a second users query for every
        // authenticated API request. Keep the fallback for legacy/custom
        // AuthService responses that do not provide it yet.
        $userId = (int)($me['user']['id'] ?? 0);
        if ($userId <= 0) {
            /** @var \Api\Model\Common\UserRepository $users */
            $users = $this->container->get('repository.user');
            $user = $users->findByPublicId((string)($me['user']['public_id'] ?? ''));
            if (!$user) {
                return null;
            }
            $userId = (int)$user['id'];
        }

        $me['user']['id'] = $userId;
        $me['auth_transport'] = $transport;
        $me['auth_token'] = $token;

        return $me;
    }

    /** @param array<string,mixed> $auth */
    private function passesCookieCsrfPolicy(Request $request, array $auth): bool
    {
        if (($auth['auth_transport'] ?? '') !== 'cookie') {
            return true;
        }

        if (!in_array($request->method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
            return true;
        }

        $route = trim($request->path, '/');
        // Logout no longer bypasses CSRF (Task 1.7):
        // cookie-authenticated logout requests must include a valid CSRF token.
        // The frontend must supply X-CSRF-Token header on logout.

        $token = (string)($auth['auth_token'] ?? '');
        if ($token === '') {
            return false;
        }

        $origin = trim((string)$request->header('Origin', ''));
        if ($origin !== '' && !$this->isAllowedCookieWriteOrigin($origin, $request)) {
            return false;
        }

        $headerName = (string)$this->config->get('security.auth.csrf.header', 'X-CSRF-Token');
        $provided = trim((string)$request->header($headerName, ''));
        if ($provided === '') {
            return false;
        }

        return hash_equals($this->csrfTokenForSession($token), $provided);
    }

    private function isAllowedCookieWriteOrigin(string $origin, Request $request): bool
    {
        $sameOrigin = $this->requestOrigin($request);
        if ($sameOrigin !== '' && strcasecmp($origin, $sameOrigin) === 0) {
            return true;
        }

        return $this->resolveCorsOrigin($origin) !== '';
    }

    private function requestOrigin(Request $request): string
    {
        $host = trim((string)($request->server['HTTP_HOST'] ?? $request->server['SERVER_NAME'] ?? ''));
        if ($host === '') {
            return '';
        }

        $https = strtolower((string)($request->server['HTTPS'] ?? ''));
        $proto = ($https !== '' && $https !== 'off' && $https !== '0') ? 'https' : 'http';
        $forwardedProto = strtolower((string)$request->header('X-Forwarded-Proto', ''));
        if (in_array($forwardedProto, ['http', 'https'], true)) {
            $proto = $forwardedProto;
        }

        return $proto . '://' . $host;
    }

    private function csrfTokenForSession(string $sessionToken): string
    {
        $secret = trim((string)$this->config->get('security.auth.csrf.secret_key', ''));
        if ($secret === '') {
            throw new RuntimeException('CONFIG_SECURITY_CSRF_SECRET_REQUIRED');
        }

        return hash_hmac('sha256', $sessionToken, $secret);
    }

    private function resolveCorsOrigin(?string $requestOrigin): string
    {
        $configured = trim((string)$this->config->get('security.cors.allow_origin', '*'));
        if ($configured === '*') {
            if ($this->isProductionEnvironment()) {
                return '';
            }

            return '*';
        }

        if ($requestOrigin === null || trim($requestOrigin) === '') {
            return '';
        }

        $origin = trim($requestOrigin);
        $allowed = array_values(array_filter(array_map(
            static fn(string $item): string => trim($item),
            explode(',', $configured)
        ), static fn(string $item): bool => $item !== ''));

        foreach ($allowed as $candidate) {
            $normalizedCandidate = $this->normalizeCorsOriginCandidate($candidate);
            if ($normalizedCandidate !== '' && strcasecmp($normalizedCandidate, $origin) === 0) {
                return $origin;
            }
        }

        return '';
    }

    private function normalizeCorsOriginCandidate(string $candidate): string
    {
        $candidate = trim($candidate);
        if ($candidate === '') {
            return '';
        }
        $parts = parse_url($candidate);
        if (is_array($parts) && !empty($parts['scheme']) && !empty($parts['host'])) {
            $normalized = strtolower((string)$parts['scheme']) . '://' . (string)$parts['host'];
            if (!empty($parts['port'])) {
                $normalized .= ':' . (int)$parts['port'];
            }
            return $normalized;
        }
        return rtrim($candidate, '/');
    }

    /** @return array<string,mixed> */
    /**
     * Mask IP address for non-root users to protect PII (SEC-013).
     */
    private function maskIpForLog(string $ip, ?array $auth): string
    {
        $isRoot = (bool)(($auth['user']['is_root'] ?? false));
        if ($isRoot) {
            return $ip;
        }
        $parts = explode('.', $ip);
        if (count($parts) === 4) {
            $parts[3] = 'xxx';
            return implode('.', $parts);
        }
        // IPv6 — mask via binary manipulation to handle :: compression correctly
        $binary = @inet_pton($ip);
        if ($binary !== false && strlen($binary) === 16) {
            // Zero out last 4 bytes (64 bits of the interface identifier)
            for ($i = 12; $i < 16; $i++) {
                $binary[$i] = "\x00";
            }
            $masked = inet_ntop($binary);
            if ($masked !== false) {
                return $masked;
            }
        }
        return $ip;
    }

    /** @param array<string,mixed>|null $mcpResponsePayload */
    private function buildSafeRequestPayload(Request $request, ?array $mcpResponsePayload = null): array
    {
        $input = $request->allInput();
        $safeKeys = [
            'route', 'page', 'limit', 'offset',
            'sort', 'order', 'search', 'query',
            'status', 'type', 'scope',
            'from', 'to', 'date_from', 'date_to',
            'locale', 'is_active',
        ];
        $safe = [];
        $omitted = 0;

        foreach ($safeKeys as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];
            if (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            } else {
                $safe[$key] = '[omitted_non_scalar]';
            }
        }

        foreach ($input as $key => $value) {
            if (in_array($key, $safeKeys, true)) {
                continue;
            }

            $normalized = strtolower((string)$key);
            if (
                str_contains($normalized, 'password')
                || str_contains($normalized, 'token')
                || str_contains($normalized, 'secret')
                || str_contains($normalized, 'content_base64')
                || $normalized === 'rows'
            ) {
                $omitted++;
                continue;
            }

            if (str_ends_with($normalized, '_public_id') && (is_scalar($value) || $value === null)) {
                $safe[$key] = $value;
                continue;
            }

            $omitted++;
        }

        // Mask sensitive data in query string (SEC-008)
        $queryString = (string)($request->server['QUERY_STRING'] ?? '');
        if ($queryString !== '') {
            $maskedQuery = [];
            parse_str($queryString, $queryParams);
            if (is_array($queryParams)) {
                foreach ($queryParams as $qKey => $qValue) {
                    $normalizedQ = strtolower((string)$qKey);
                    if (
                        str_contains($normalizedQ, 'token')
                        || str_contains($normalizedQ, 'key')
                        || str_contains($normalizedQ, 'secret')
                        || str_contains($normalizedQ, 'password')
                        || str_contains($normalizedQ, 'code')
                    ) {
                        $maskedQuery[$qKey] = '***';
                    } else {
                        $maskedQuery[$qKey] = $qValue;
                    }
                }
                $safe['_masked_query_string'] = http_build_query($maskedQuery);
            }
        }

        if ($omitted > 0) {
            $safe['_omitted_fields_count'] = $omitted;
        }

        $mcpAudit = $this->buildMcpRequestAudit($request, $mcpResponsePayload);
        if ($mcpAudit !== null) {
            $safe['mcp'] = $mcpAudit;
        }

        return $safe;
    }

    /**
     * Persist per-call MCP metadata into the indexed action ledger. Failures
     * are swallowed: observability must never break a completed request.
     *
     * @param array<string,mixed> $safePayload
     */
    private function recordMcpLedger(array $safePayload, string $requestId, string $correlationId, int $durationMs): void
    {
        $mcp = $safePayload['mcp'] ?? null;
        if (!is_array($mcp) || !is_array($mcp['calls'] ?? null) || $mcp['calls'] === []) {
            return;
        }
        try {
            if (!$this->container->has('service.mcp_ledger')) {
                return;
            }
            $ledger = $this->container->get('service.mcp_ledger');
            if (!$ledger instanceof \Api\System\Library\Service\McpLedgerService) {
                return;
            }
            $auth = is_array($mcp['auth'] ?? null) ? $mcp['auth'] : [];
            $ledger->recordRequest($mcp, [
                'request_id' => $requestId,
                'correlation_id' => $correlationId,
                'duration_ms' => $durationMs,
                'actor_public_id' => $auth['actor_public_id'] ?? null,
                'credential_public_id' => $auth['api_key_public_id'] ?? null,
                'organization_public_id' => $auth['organization_public_id'] ?? null,
                'oauth_client_id' => $auth['oauth_client_id'] ?? null,
                'transport' => $auth['transport'] ?? null,
            ]);
        } catch (Throwable) {
            // Ledger persistence is best-effort observability.
        }
    }

    /**
     * Safe, secret-free audit summary for MCP JSON-RPC calls stored in
     * request_logs: method, tool, mega-tool action, SHA-256 of canonical
     * arguments and the per-call outcome. Argument values are never logged.
     *
     * @param array<string,mixed>|null $responsePayload
     * @return array<string,mixed>|null
     */
    private function buildMcpRequestAudit(Request $request, ?array $responsePayload = null): ?array
    {
        $route = trim((string)($request->query['route'] ?? ''), '/');
        $isMcp = $request->path === '/api/v1/mcp' || $request->path === '/api/index.php?route=api/v1/mcp' || $route === 'api/v1/mcp';
        if (!$isMcp) {
            return null;
        }
        $decodedRequest = json_decode($request->rawBody, true);
        if (!is_array($decodedRequest)) {
            return null;
        }
        $messages = array_is_list($decodedRequest) ? $decodedRequest : [$decodedRequest];
        $messages = array_slice($messages, 0, 20);

        $responses = [];
        if ($responsePayload !== null) {
            if (isset($responsePayload['jsonrpc'])) {
                $responses = [$responsePayload];
            } elseif (array_is_list($responsePayload)) {
                $responses = array_slice($responsePayload, 0, 20);
            }
        }
        $responseById = [];
        foreach ($responses as $index => $response) {
            if (!is_array($response)) {
                continue;
            }
            $id = $response['id'] ?? null;
            if (is_string($id) || is_int($id)) {
                $responseById['id:' . (string)$id] = $response;
            }
            $responseById['idx:' . (string)$index] = $response;
        }

        $calls = [];
        foreach ($messages as $index => $message) {
            if (!is_array($message)) {
                continue;
            }
            $method = trim((string)($message['method'] ?? ''));
            $params = is_array($message['params'] ?? null) ? $message['params'] : [];
            $entry = ['method' => $method !== '' ? $method : 'unknown'];
            $tool = is_string($params['name'] ?? null) ? trim((string)$params['name']) : '';
            if ($tool !== '') {
                $entry['tool'] = $tool;
            }
            $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            $action = is_string($arguments['action'] ?? null) ? trim((string)$arguments['action']) : '';
            if ($action !== '') {
                $entry['action'] = substr($action, 0, 64);
            }
            if (($arguments['dry_run'] ?? false) === true) {
                $entry['dry_run'] = true;
            }
            $approvalPublicId = is_string($arguments['approval_public_id'] ?? null)
                ? trim((string)$arguments['approval_public_id'])
                : '';
            if ($approvalPublicId !== '') {
                $entry['approval_public_id'] = substr($approvalPublicId, 0, 64);
            }
            $entry['arguments_sha256'] = hash('sha256', $this->canonicalAuditJson(
                ['tool' => $tool, 'arguments' => $arguments]
            ));
            $resourceUri = is_string($params['uri'] ?? null) ? trim((string)$params['uri']) : '';
            if ($resourceUri !== '') {
                $entry['resource_uri'] = substr($resourceUri, 0, 512);
            }
            $taskId = is_string($params['taskId'] ?? null) ? trim((string)$params['taskId']) : '';
            if ($taskId !== '') {
                $entry['task_id'] = substr($taskId, 0, 64);
            }

            $response = null;
            $id = $message['id'] ?? null;
            if (is_string($id) || is_int($id)) {
                $response = $responseById['id:' . (string)$id] ?? null;
            }
            if ($response === null) {
                $response = $responseById['idx:' . (string)$index] ?? null;
            }
            if (is_array($response)) {
                if (isset($response['error']) && is_array($response['error'])) {
                    $entry['is_error'] = true;
                    $entry['error_code'] = $response['error']['code'] ?? null;
                } elseif (is_array($response['result'] ?? null)) {
                    $entry['is_error'] = (bool)($response['result']['isError'] ?? false);
                    $structured = $response['result']['structuredContent'] ?? null;
                    if (is_array($structured)) {
                        $resultCode = is_string($structured['code'] ?? null) ? trim($structured['code']) : '';
                        if ($resultCode === '' && is_string($structured['error'] ?? null) && preg_match('/\A[A-Z][A-Z0-9_]{2,63}\z/', $structured['error']) === 1) {
                            $resultCode = $structured['error'];
                        }
                        if ($resultCode !== '') {
                            $entry['result_code'] = substr($resultCode, 0, 64);
                        }
                    }
                }
            }
            $calls[] = $entry;
        }

        $summary = ['rpc_count' => count($calls), 'calls' => $calls];
        // Actor/credential/workspace identity for the central ledger. Values
        // come from the already-resolved auth envelope; secrets are never
        // stored (only public ids and the transport label).
        try {
            if ($this->container->has('auth_user')) {
                $auth = $this->container->get('auth_user');
                if (is_array($auth)) {
                    $authSummary = [];
                    $transport = trim((string)($auth['auth_transport'] ?? ''));
                    if ($transport !== '') {
                        $authSummary['transport'] = substr($transport, 0, 32);
                    }
                    $user = is_array($auth['user'] ?? null) ? $auth['user'] : [];
                    foreach ([
                        'public_id' => 'actor_public_id',
                        'api_key_public_id' => 'api_key_public_id',
                        'organization_public_id' => 'organization_public_id',
                        'oauth_client_id' => 'oauth_client_id',
                    ] as $sourceKey => $targetKey) {
                        $value = trim((string)($user[$sourceKey] ?? ''));
                        if ($value !== '') {
                            $authSummary[$targetKey] = substr($value, 0, 64);
                        }
                    }
                    if (isset($user['is_root'])) {
                        $authSummary['is_root'] = (bool)$user['is_root'];
                    }
                    if ($authSummary !== []) {
                        $summary['auth'] = $authSummary;
                    }
                }
            }
        } catch (\Throwable) {
            // Request logging must never fail because identity metadata is absent.
        }
        return $summary;
    }

    /** @param mixed $value */
    private function canonicalAuditJson(mixed $value): string
    {
        $canonicalize = static function (mixed $node) use (&$canonicalize): mixed {
            if (!is_array($node)) {
                return $node;
            }
            if (!array_is_list($node)) {
                ksort($node);
            }
            foreach ($node as $key => $item) {
                $node[$key] = $canonicalize($item);
            }
            return $node;
        };
        $encoded = json_encode($canonicalize($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '{}';
    }

    private function isAiRoute(string $routePath): bool
    {
        return str_starts_with(trim($routePath), '/api/v1/ai/');
    }

    private function aiRequestPayloadTooLarge(Request $request): bool
    {
        if (!in_array($request->method, ['POST', 'PATCH', 'PUT'], true)) {
            return false;
        }

        /** @var \Api\System\Library\Service\AiSettingsService $settings */
        $settings = $this->container->get('service.ai_settings');
        $maxBytes = max(100, min(200000, (int)($settings->getSettings()['max_input_chars'] ?? 4000)));

        $contentLength = (int)($request->server['CONTENT_LENGTH'] ?? $request->server['HTTP_CONTENT_LENGTH'] ?? 0);
        if ($contentLength > $maxBytes) {
            return true;
        }

        $encoded = json_encode($request->allInput(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return false;
        }

        return strlen($encoded) > $maxBytes;
    }

    /** @param array<string,mixed> $result */
    private function emitBinary(array $result, Request $request): void
    {
        if (isset($result['error'])) {
            $errorCode = (string)$result['error'];
            $status = match ($errorCode) {
                'UNAUTHORIZED' => 401,
                'FILE_QUARANTINED' => 423,
                default => 404,
            };
            $resp = JsonResponse::error(
                code: $errorCode,
                message: $this->container->get('lang')->get('file/messages.download_error', 'File download error'),
                status: $status,
                requestId: $request->requestId,
                correlationId: $request->correlationId
            );
            $resp->send();
            return;
        }

        $path = (string)$result['path'];
        if (!is_file($path) || !is_readable($path)) {
            $resp = JsonResponse::error(
                code: 'FILE_NOT_FOUND',
                message: $this->container->get('lang')->get('file/messages.not_found', 'File not found'),
                status: 404,
                requestId: $request->requestId,
                correlationId: $request->correlationId
            );
            $resp->send();
            return;
        }

        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            $resp = JsonResponse::error(
                code: 'FILE_NOT_FOUND',
                message: $this->container->get('lang')->get('file/messages.not_found', 'File not found'),
                status: 404,
                requestId: $request->requestId,
                correlationId: $request->correlationId
            );
            $resp->send();
            return;
        }

        $name = (string)($result['name'] ?? basename($path));
        $mime = (string)($result['mime'] ?? 'application/octet-stream');
        // The stored metadata can be stale (e.g. an image re-encoded after
        // upload); Content-Length must match the bytes on disk or clients
        // abort the response with a truncated body.
        $actualSize = @filesize($path);
        $size = $actualSize !== false ? (int)$actualSize : (int)($result['size'] ?? 0);

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        $disposition = !empty($result['inline'])
            ? $this->contentDispositionInline($name)
            : $this->contentDispositionAttachment($name);
        header('Content-Disposition: ' . $disposition);
        if (!empty($result['inline'])) {
            header('Cache-Control: private, max-age=86400');
        }

        while (!feof($fp)) {
            echo fread($fp, 8192);
        }
        fclose($fp);
    }

    private function contentDispositionInline(string $name): string
    {
        $clean = $this->sanitizeDownloadFilename($name);
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $clean) ?? 'file.bin';
        $ascii = preg_replace('/["\\\\]+/', '_', $ascii) ?? 'file.bin';
        $ascii = trim($ascii);
        if ($ascii === '') {
            $ascii = 'file.bin';
        }

        return 'inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($clean);
    }

    private function contentDispositionAttachment(string $name): string
    {
        $clean = $this->sanitizeDownloadFilename($name);
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $clean) ?? 'file.bin';
        $ascii = preg_replace('/["\\\\]+/', '_', $ascii) ?? 'file.bin';
        $ascii = trim($ascii);
        if ($ascii === '') {
            $ascii = 'file.bin';
        }

        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($clean);
    }

    private function sanitizeDownloadFilename(string $name): string
    {
        $normalized = str_replace('\\', '/', $name);
        $normalized = basename($normalized);
        $normalized = preg_replace('/[\x00-\x1F\x7F]+/', '', $normalized) ?? '';
        $normalized = trim($normalized);
        if ($normalized === '' || $normalized === '.' || $normalized === '..') {
            return 'file.bin';
        }

        if (function_exists('mb_substr')) {
            $normalized = mb_substr($normalized, 0, 180, 'UTF-8');
        } else {
            $normalized = substr($normalized, 0, 180);
        }

        return $normalized !== '' ? $normalized : 'file.bin';
    }

    /** @param array<string,mixed> $result */
    private function emitSse(array $result, Request $request): void
    {
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        if (isset($result['stream']) && is_callable($result['stream'])) {
            $streamHandler = $result['stream'];
            $streamHandler();
            return;
        }

        $event = (string)($result['event'] ?? 'message');
        $data = $result['data'] ?? [];

        echo 'id: ' . $request->requestId . "\n";
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        @ob_flush();
        @flush();
    }
}
