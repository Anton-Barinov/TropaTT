<?php
declare(strict_types=1);

namespace Api\Controller\Integration;

use Api\Controller\Common\BaseController;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Service\GitWebhookService;

/**
 * Inbound Git/CI webhook endpoint: POST /api/v1/integrations/git/webhook/{provider}
 * Verifies provider HMAC-SHA256 / token signatures fail-closed before processing.
 */
final class GitWebhookController extends BaseController
{
    public function handle(array $params = []): JsonResponse
    {
        $provider = strtolower(trim((string)($params['provider'] ?? '')));
        if (!in_array($provider, ['github', 'gitlab', 'gitea'], true)) {
            return $this->error('INVALID_PROVIDER', $this->t('git_webhook/messages.invalid_provider'), 400);
        }
        $secret = trim((string)(getenv('CRM_GIT_WEBHOOK_SECRET') ?: ''));
        $orgId = (int)(getenv('CRM_GIT_WEBHOOK_ORG_ID') ?: 0);
        if ($secret === '' || $orgId < 1) {
            return $this->error('WEBHOOK_NOT_CONFIGURED', $this->t('git_webhook/messages.not_configured'), 503);
        }

        $rawBody = $this->request()->rawBody;
        if (strlen($rawBody) > 1048576) {
            return $this->error('PAYLOAD_TOO_LARGE', $this->t('git_webhook/messages.payload_too_large'), 413);
        }

        $headers = [
            'x-hub-signature-256' => (string)($this->request()->header('X-Hub-Signature-256') ?? ''),
            'x-gitlab-token' => (string)($this->request()->header('X-Gitlab-Token') ?? ''),
            'x-gitea-signature' => (string)($this->request()->header('X-Gitea-Signature') ?? ''),
        ];

        $service = new GitWebhookService($this->container->get('db.pdo'));
        if (!$service->verifySignature($provider, $rawBody, $secret, $headers)) {
            return $this->error('INVALID_SIGNATURE', $this->t('git_webhook/messages.invalid_signature'), 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return $this->error('INVALID_PAYLOAD', $this->t('git_webhook/messages.invalid_payload'), 400);
        }

        $result = $service->handleEvent($orgId, $provider, $payload);
        return $this->success('GIT_WEBHOOK_PROCESSED', $this->t('git_webhook/messages.processed'), $result);
    }
}
