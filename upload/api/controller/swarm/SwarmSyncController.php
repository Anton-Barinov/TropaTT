<?php
declare(strict_types=1);

namespace Api\Controller\Swarm;

use Api\Controller\Common\BaseController;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Service\AgentPipelineCapabilityService;
use Api\System\Library\Service\SwarmSyncService;
use RuntimeException;
use Throwable;

/**
 * Lightweight swarm synchronization endpoint (`GET /api/v1/swarm/{run_id}/sync`).
 * Uses `swarm_watermarks` + ETag / `If-None-Match` to return 304 Not Modified immediately
 * when state has not changed, protecting shared-hosting PHP-FPM pools.
 */
final class SwarmSyncController extends BaseController
{
    public function sync(array $params = []): JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor(is_array($auth['user'] ?? null) ? $auth['user'] : []);
        $actorId = (int)($actor['id'] ?? 0);
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if (!empty($actor['is_external']) || $actorId < 1 || $organizationId < 1) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }

        $pdo = $this->container->get('db.pdo');
        $capService = new AgentPipelineCapabilityService();
        if (!$capService->isSwarmEnabledViaRuntime($pdo, $capService->resolveCoreVersion())) {
            return $this->error('SWARM_CAPABILITY_NOT_ACCEPTED', $this->t('swarm/messages.capability_not_accepted'), 403);
        }

        $runId = trim((string)($params['run_id'] ?? ''));
        $input = $this->request()->allInput();
        $afterEventId = max(0, (int)($input['after_event_id'] ?? 0));
        $limit = max(1, min(100, (int)($input['limit'] ?? 50)));
        $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
        if (!is_string($ifNoneMatch)) {
            $ifNoneMatch = null;
        }

        try {
            $service = new SwarmSyncService($pdo);
            $result = $service->sync($organizationId, $actorId, $runId, $afterEventId, $ifNoneMatch, $limit);
            if (!empty($result['not_modified'])) {
                $headers = [
                    'ETag' => (string)$result['etag'],
                    'Cache-Control' => 'no-cache, must-revalidate',
                ];
                if (isset($result['poll_after_ms']) && is_int($result['poll_after_ms'])) {
                    $headers['X-Poll-After-Ms'] = (string)$result['poll_after_ms'];
                }
                return JsonResponse::notModified($headers);
            }
            $resp = $this->success('SWARM_SYNC', $this->t('swarm/messages.sync_ok'), $result['payload'] ?? [])
                ->withHeader('ETag', (string)$result['etag'])
                ->withHeader('Cache-Control', 'no-cache, must-revalidate');
            if (isset($result['payload']['poll_after_ms']) && is_int($result['payload']['poll_after_ms'])) {
                $resp = $resp->withHeader('X-Poll-After-Ms', (string)$result['payload']['poll_after_ms']);
            }
            return $resp;
        } catch (RuntimeException $e) {
            $code = $e->getMessage();
            if ($code === 'SWARM_RUN_NOT_FOUND') {
                return $this->error('SWARM_RUN_NOT_FOUND', $this->t('swarm/messages.run_not_found'), 404);
            }
            if ($code === 'SWARM_INVALID_ARGUMENT') {
                return $this->error('SWARM_INVALID_ARGUMENT', $this->t('swarm/messages.invalid_argument'), 400);
            }
            return $this->error('SWARM_STORAGE_UNAVAILABLE', $this->t('swarm/messages.storage_unavailable'), 503);
        } catch (Throwable) {
            return $this->error('SWARM_STORAGE_UNAVAILABLE', $this->t('swarm/messages.storage_unavailable'), 503);
        }
    }
}
