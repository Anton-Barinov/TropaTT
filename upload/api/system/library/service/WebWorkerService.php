<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Controller\Idea\IdeaController;
use Api\Model\Ai\AiProviderRepository;
use Api\Model\Common\UserRepository;
use Api\System\Library\Container;
use Api\System\Library\Http\Request;
use Api\System\Library\Support\AppLog;
use Throwable;

/**
 * Opt-in HTTP cron triggers for workers that historically required CLI access
 * on shared hosting. Both jobs are disabled by default and run bounded work:
 *   - CRM_WEB_CRON_IDEA_WORKER=1: one idea analysis pipeline step per tick
 *     (CRM_WEB_CRON_IDEA_STEPS, 1..5);
 *   - CRM_WEB_CRON_AI_HEALTH=1: AI provider health sweep (cheap probe).
 */
final class WebWorkerService
{
    public function __construct(
        private readonly \PDO $pdo
    ) {
    }

    public function enabled(string $envName): bool
    {
        $raw = getenv($envName);
        if ($raw === false || trim((string)$raw) === '') {
            return false;
        }
        return !in_array(strtolower(trim((string)$raw)), ['0', 'false', 'off', 'no'], true);
    }

    /** @return array<string,mixed> */
    public function runConfigured(Container $container): array
    {
        $result = ['ideas' => null, 'ai_health' => null];
        if ($this->enabled('CRM_WEB_CRON_IDEA_WORKER')) {
            $steps = max(1, min(5, (int)(getenv('CRM_WEB_CRON_IDEA_STEPS') ?: 1)));
            $result['ideas'] = $this->runIdeaSteps($container, $steps);
        }
        if ($this->enabled('CRM_WEB_CRON_AI_HEALTH')) {
            $result['ai_health'] = $this->runAiHealthCheck($container);
        }
        return $result;
    }

    /** @return array<string,mixed> */
    public function runIdeaSteps(Container $container, int $maxSteps = 1): array
    {
        $summary = ['enabled' => true, 'requested' => max(1, min(5, $maxSteps)), 'executed' => 0, 'codes' => [], 'skipped' => null];
        if (!$container->has('repository.user') || !$container->has('db.pdo') || !$container->has('service.idea')) {
            $summary['skipped'] = 'services_unavailable';
            return $summary;
        }
        try {
            $admins = $container->get('repository.user')->findAdmins();
            if (!is_array($admins) || $admins === []) {
                $summary['skipped'] = 'no_admin_actor';
                return $summary;
            }
            $admin = null;
            foreach ($admins as $candidate) {
                if (!empty($candidate['is_root'])) {
                    $admin = $candidate;
                    break;
                }
            }
            if (!is_array($admin)) {
                $admin = $admins[0];
            }
            $userId = (int)($admin['id'] ?? 0);
            if ($userId <= 0) {
                $summary['skipped'] = 'no_admin_actor';
                return $summary;
            }
            $user = $container->get('repository.user')->findById($userId);
            if (!is_array($user) || (int)($user['is_active'] ?? 0) !== 1 || !empty($user['deleted_at']) || (int)($user['is_external'] ?? 0) === 1) {
                $summary['skipped'] = 'admin_inactive';
                return $summary;
            }
            unset($user['password_hash'], $user['auth_token_hash'], $user['external_invitation_expires_at'], $user['cost_rate'], $user['bill_rate'], $user['payout_rate'], $user['deleted_at']);
            $user['is_active'] = true;
            $user['external_role'] = 'member';
            $orgId = (int)($container->get('repository.user')->findOrganizationIdForUser($userId) ?? 0);
            $orgPublicId = '';
            if ($orgId > 0) {
                try {
                    $stmt = $this->pdo->prepare('SELECT public_id FROM organizations WHERE id = :id LIMIT 1');
                    $stmt->execute([':id' => $orgId]);
                    $orgPublicId = (string)($stmt->fetchColumn() ?: '');
                } catch (Throwable) {
                }
            }
            $user['organization_id'] = $orgId > 0 ? $orgId : null;
            $user['organization_public_id'] = $orgPublicId;

            $headers = ['Host' => 'localhost'];
            if ($orgPublicId !== '') {
                $headers['X-Organization-Public-Id'] = $orgPublicId;
            }
            $request = new Request(
                method: 'POST',
                uri: '/api/index.php',
                path: '/api/index.php',
                query: ['route' => 'api/v1/ideas/queue/run-worker'],
                post: [],
                cookies: [],
                files: [],
                server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'],
                headers: $headers,
                rawBody: '{}',
                requestId: 'web_cron_idea_' . bin2hex(random_bytes(4)),
                correlationId: 'web_cron_idea',
                locale: (string)($user['locale'] ?? 'en-gb') ?: 'en-gb',
            );
            if (is_file(dirname(__DIR__) . '/ai_diag.php')) {
                require_once dirname(__DIR__) . '/ai_diag.php';
            }
            $hadRequest = $container->has('request');
            $previousRequest = $hadRequest ? $container->get('request') : null;
            $hadAuth = $container->has('auth_user');
            $previousAuth = $hadAuth ? $container->get('auth_user') : null;
            $container->set('request', $request);
            $container->set('auth_user', ['session_public_id' => null, 'user' => $user]);
            $startedAt = microtime(true);
            try {
                $controller = new IdeaController($container);
                for ($i = 0; $i < max(1, min(5, $maxSteps)); $i++) {
                    if ((microtime(true) - $startedAt) >= 8.0) {
                        break;
                    }
                    $response = $controller->runWorkerStepQueue(['limit' => 1]);
                    $payload = $response->payload();
                    $code = (string)($payload['code'] ?? '');
                    $summary['codes'][] = $code;
                    if ($response->status() >= 400 || $code !== 'STEP_COMPLETED') {
                        break;
                    }
                    $summary['executed']++;
                }
            } finally {
                if ($hadRequest) {
                    $container->set('request', $previousRequest);
                } else {
                    $container->forget('request');
                }
                if ($hadAuth) {
                    $container->set('auth_user', $previousAuth);
                } else {
                    $container->forget('auth_user');
                }
            }
        } catch (Throwable $e) {
            $summary['skipped'] = 'error';
            AppLog::error('[WebWorkerService::runIdeaSteps] ' . $e->getMessage());
        }
        return $summary;
    }

    /** @return array<string,mixed> */
    public function runAiHealthCheck(Container $container): array
    {
        $summary = ['enabled' => true, 'probed' => 0, 'failed_probes' => 0, 'incidents' => 0, 'recoveries' => 0, 'notified' => 0, 'skipped' => null];
        if (!$container->has('service.ai_provider') || !$container->has('logger')) {
            $summary['skipped'] = 'services_unavailable';
            return $summary;
        }
        try {
            $monitor = new AiHealthMonitorService(
                new AiProviderRepository($this->pdo),
                new UserRepository($this->pdo),
                $container->has('service.notification') ? $container->get('service.notification') : null,
                $container->get('logger'),
                $this->pdo,
                $container->has('service.feature_flag') ? $container->get('service.feature_flag') : null
            );
            if (!$monitor->isEnabled()) {
                $summary['skipped'] = 'feature_disabled';
                return $summary;
            }
            $providerService = $container->get('service.ai_provider');
            $actor = ['id' => 0, 'public_id' => 'cron.ai_health', 'is_root' => false];
            $result = $monitor->runProviderChecks(
                static function (array $provider) use ($providerService, $actor): array {
                    $probe = $providerService->testConnection((string)($provider['public_id'] ?? ''), $actor);
                    return (bool)($probe['ok'] ?? false)
                        ? ['ok' => true, 'code' => '']
                        : ['ok' => false, 'code' => (string)($probe['code'] ?? 'AI_PROVIDER_PROBE_FAILED')];
                }
            );
            $summary['probed'] = (int)($result['probed'] ?? 0);
            $summary['failed_probes'] = (int)($result['failed_probes'] ?? 0);
            $summary['incidents'] = count((array)($result['incidents'] ?? []));
            $summary['recoveries'] = count((array)($result['recoveries'] ?? []));
            $summary['notified'] = (int)($result['notified'] ?? 0);
        } catch (Throwable $e) {
            $summary['skipped'] = 'error';
            AppLog::error('[WebWorkerService::runAiHealthCheck] ' . $e->getMessage());
        }
        return $summary;
    }
}
