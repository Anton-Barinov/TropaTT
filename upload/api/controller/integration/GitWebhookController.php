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

        $pdo = $this->container->get('db.pdo');
        $orgPublicId = trim((string)($params['org_public_id'] ?? ''));
        $secret = '';
        $orgId = 0;
        if ($orgPublicId !== '') {
            $orgStmt = $pdo->prepare('SELECT id FROM organizations WHERE public_id = :pid LIMIT 1');
            $orgStmt->execute(['pid' => $orgPublicId]);
            $orgRow = $orgStmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($orgRow)) {
                $orgId = (int)$orgRow['id'];
                $secStmt = $pdo->prepare("SELECT value FROM settings WHERE scope = 'organization' AND name = :name LIMIT 1");
                $secStmt->execute(['name' => 'git_webhook.' . $orgId . '.' . $provider . '.secret']);
                $rawSec = $secStmt->fetchColumn();
                if (is_string($rawSec) && trim($rawSec) !== '') {
                    $secret = trim($rawSec);
                }
            }
        }
        if ($secret === '' && $orgPublicId === '') {
            $secret = trim((string)(getenv('CRM_GIT_WEBHOOK_SECRET') ?: ''));
            $orgId = (int)(getenv('CRM_GIT_WEBHOOK_ORG_ID') ?: 0);
        }
        if ($secret === '' || $orgId < 1) {
            return $this->error('WEBHOOK_NOT_CONFIGURED', $this->t('git_webhook/messages.not_configured'), 503);
        }

        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 1048576) {
            return $this->error('PAYLOAD_TOO_LARGE', $this->t('git_webhook/messages.payload_too_large'), 413);
        }

        $rawBody = $this->request()->rawBody;
        if (strlen($rawBody) > 1048576) {
            return $this->error('PAYLOAD_TOO_LARGE', $this->t('git_webhook/messages.payload_too_large'), 413);
        }

        $headers = [
            'x-hub-signature-256' => (string)($this->request()->header('X-Hub-Signature-256') ?? ''),
            'x-gitlab-token' => (string)($this->request()->header('X-Gitlab-Token') ?? ''),
            'x-gitea-signature' => (string)($this->request()->header('X-Gitea-Signature') ?? ''),
            'x-github-delivery' => (string)($this->request()->header('X-GitHub-Delivery') ?? ''),
            'x-gitea-delivery' => (string)($this->request()->header('X-Gitea-Delivery') ?? ''),
            'x-gitlab-event-uuid' => (string)($this->request()->header('X-Gitlab-Event-UUID') ?? ''),
        ];

        $service = new GitWebhookService($pdo);
        if (!$service->verifySignature($provider, $rawBody, $secret, $headers)) {
            return $this->error('INVALID_SIGNATURE', $this->t('git_webhook/messages.invalid_signature'), 401);
        }

        $deliveryKey = $service->resolveDeliveryKey($provider, $rawBody, $headers);
        if (!$service->claimDelivery($orgId, $provider, $deliveryKey)) {
            return $this->success('GIT_WEBHOOK_DUPLICATE', $this->t('git_webhook/messages.processed'), [
                'ok' => true,
                'duplicate' => true,
            ]);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return $this->error('INVALID_PAYLOAD', $this->t('git_webhook/messages.invalid_payload'), 400);
        }

        $result = $service->handleEvent($orgId, $provider, $payload);
        return $this->success('GIT_WEBHOOK_PROCESSED', $this->t('git_webhook/messages.processed'), $result);
    }
}
