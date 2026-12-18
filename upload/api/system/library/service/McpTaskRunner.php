<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Controller\Mcp\McpController;
use Api\System\Library\Container;
use Api\System\Library\Http\Request;
use Throwable;

/**
 * Cron worker for durable MCP Tasks. Reconstructs the submitting actor from
 * the database (re-checking active status and current role permissions),
 * executes the task-augmented tool in-process and stores the encrypted result.
 */
final class McpTaskRunner
{
    public function __construct(
        private readonly McpTaskService $tasks
    ) {
    }

    /**
     * @return array{processed:int,completed:int,failed:int,cancelled:int,pruned:int}
     */
    public function runBatch(Container $container, int $limit = 2, float $maxSeconds = 12.0): array
    {
        $summary = ['processed' => 0, 'completed' => 0, 'failed' => 0, 'cancelled' => 0, 'pruned' => 0];
        if (!$this->tasks->available()) {
            return $summary;
        }
        $summary['pruned'] = $this->tasks->pruneExpired();
        $limit = max(1, min(20, $limit));
        $startedAt = microtime(true);

        for ($i = 0; $i < $limit; $i++) {
            if ((microtime(true) - $startedAt) >= $maxSeconds) {
                break;
            }
            $row = $this->tasks->claimNextTask();
            if ($row === null) {
                break;
            }
            $summary['processed']++;
            $taskId = (string)($row['task_id'] ?? '');
            $id = (int)($row['id'] ?? 0);
            $claimToken = (string)($row['claim_token'] ?? '');
            $tool = (string)($row['tool'] ?? '');
            $actorPublicId = (string)($row['actor_public_id'] ?? '');

            if (!empty($row['cancel_requested'])) {
                if ($this->tasks->markCancelled($id, $claimToken)) {
                    $summary['cancelled']++;
                    $this->audit($container, $taskId, $tool, $actorPublicId, 'cancelled');
                }
                continue;
            }

            try {
                $arguments = $this->tasks->decodeArguments($row);
                if ($arguments === null) {
                    if ($this->tasks->failTask($id, $claimToken, ['code' => -32603, 'message' => 'Task arguments could not be decoded.'])) {
                        $summary['failed']++;
                        $this->audit($container, $taskId, $tool, $actorPublicId, 'failed');
                    }
                    continue;
                }

                $actor = $this->resolveActor($container, $row, $taskId);
                if ($actor === null) {
                    if ($this->tasks->failTask($id, $claimToken, ['code' => -32000, 'message' => 'Task actor or workspace is no longer active.'])) {
                        $summary['failed']++;
                        $this->audit($container, $taskId, $tool, $actorPublicId, 'failed');
                    }
                    continue;
                }

                $total = $this->estimatedProgressTotal($tool, $arguments);
                $this->tasks->updateProgress($id, $claimToken, $total !== null ? 0 : null, $total, 'Running ' . $tool . '...');
                $result = $this->executeAsActor($container, $row, $actor, $arguments);
                if (isset($result['jsonrpc_error'])) {
                    $error = [
                        'code' => (int)($result['code'] ?? -32603),
                        'message' => (string)($result['message'] ?? 'Tool execution failed.'),
                    ];
                    if ($this->tasks->failTask($id, $claimToken, $error)) {
                        $summary['failed']++;
                        $this->audit($container, $taskId, $tool, $actorPublicId, 'failed');
                    }
                    continue;
                }
                if ($this->tasks->completeTask($id, $claimToken, $result)) {
                    $summary['completed']++;
                    $this->audit($container, $taskId, $tool, $actorPublicId, 'completed');
                } else {
                    $summary['failed']++;
                }
            } catch (Throwable $e) {
                if ($this->tasks->failTask($id, $claimToken, ['code' => -32603, 'message' => 'Internal error'])) {
                    $summary['failed']++;
                    $this->audit($container, $taskId, $tool, $actorPublicId, 'failed');
                }
                $this->logError($container, 'mcp_task_execution_failed', [
                    'task_id' => $taskId,
                    'tool' => $tool,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        return $summary;
    }

    /**
     * Reconstruct the submitting actor with fresh account/role data while
     * preserving the original credential's restrictions and checking that the
     * credential, account and workspace membership are still valid.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>|null
     */
    public function resolveActor(Container $container, array $row, string $taskId = ''): ?array
    {
        $userId = (int)($row['actor_user_id'] ?? 0);
        if ($userId <= 0 || !$container->has('repository.user')) {
            return null;
        }
        $user = $container->get('repository.user')->findById($userId);
        if (!is_array($user)
            || (int)($user['is_active'] ?? 0) !== 1
            || (int)($user['is_external'] ?? 0) === 1
            || !empty($user['deleted_at'])
            || (string)($user['public_id'] ?? '') !== (string)($row['actor_public_id'] ?? '')
        ) {
            return null;
        }
        unset(
            $user['password_hash'],
            $user['auth_token_hash'],
            $user['external_invitation_expires_at'],
            $user['cost_rate'],
            $user['bill_rate'],
            $user['payout_rate'],
            $user['deleted_at']
        );
        $user['is_active'] = true;
        $user['external_role'] = 'member';
        $user['scope_restricted'] = false;
        unset($user['permission_codes']);

        $policyResult = $this->tasks->credentialPolicyForRow($row);
        if (!($policyResult['ok'] ?? false)) {
            $this->logError($container, 'mcp_task_credential_policy_invalid', ['task_id' => $taskId]);
            return null;
        }
        $policy = is_array($policyResult['policy'] ?? null) ? $policyResult['policy'] : null;
        if ($policy !== null) {
            if (!empty($policy['scope_restricted'])) {
                $codes = is_array($policy['permission_codes'] ?? null) ? array_values(array_map('strval', $policy['permission_codes'])) : [];
                if (empty($user['is_root'])) {
                    if (!$container->has('repository.auth')) {
                        return null;
                    }
                    $allowed = $container->get('repository.auth')->permissionCodesByUserId($userId);
                    $codes = array_values(array_intersect($codes, $allowed));
                    if (!$codes) {
                        return null;
                    }
                }
                $user['is_root'] = false;
                $user['scope_restricted'] = true;
                $user['permission_codes'] = $codes;
            }
            $credentialPublicId = trim((string)($policy['credential_public_id'] ?? ''));
            if ($credentialPublicId !== '' && !$this->credentialStillActive($credentialPublicId, $userId, $user)) {
                $this->logError($container, 'mcp_task_credential_revoked', ['task_id' => $taskId]);
                return null;
            }
        }

        $organizationId = (int)($row['organization_id'] ?? 0);
        $organizationPublicId = trim((string)($row['organization_public_id'] ?? ''));
        if ($organizationId > 0 && empty($user['is_root'])) {
            if ($organizationPublicId === '' || !$container->has('repository.organization')) {
                return null;
            }
            try {
                $organizationRepo = $container->get('repository.organization');
                if (!is_object($organizationRepo) || !method_exists($organizationRepo, 'isMember')
                    || !$organizationRepo->isMember($organizationPublicId, $userId)) {
                    $this->logError($container, 'mcp_task_workspace_membership_revoked', ['task_id' => $taskId]);
                    return null;
                }
            } catch (Throwable) {
                return null;
            }
        }
        $user['organization_id'] = $organizationId > 0 ? $organizationId : null;
        $user['organization_public_id'] = $organizationPublicId;
        return $user;
    }

    private function credentialStillActive(string $credentialPublicId, int $userId, array &$user): bool
    {
        try {
            if (str_starts_with($credentialPublicId, 'apk_')) {
                $stmt = $this->tasks->pdo()->prepare(
                    'SELECT k.scopes, c.scopes AS client_scopes FROM api_keys k
                     JOIN api_clients c ON c.id = k.client_id AND c.is_active = 1
                     WHERE k.public_id = :public_id AND k.user_id = :user_id AND k.revoked_at IS NULL
                       AND (k.expires_at IS NULL OR k.expires_at > :now) LIMIT 1'
                );
                $stmt->execute([':public_id' => $credentialPublicId, ':user_id' => $userId, ':now' => gmdate('Y-m-d H:i:s')]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!$row) {
                    return false;
                }
                foreach ($row as $json) {
                    $scope = json_decode((string)($json ?? '[]'), true);
                    if (!is_array($scope)) {
                        return false;
                    }
                    if ($scope === [] || $scope === ['*']) {
                        continue;
                    }
                    $user['permission_codes'] = array_values(array_intersect($user['permission_codes'] ?? [], $scope));
                    if (!$user['permission_codes']) {
                        return false;
                    }
                }
                return !AgentProfile::hardened() || !empty($user['scope_restricted']);
            }
            if (str_starts_with($credentialPublicId, 'oauth:')) {
                $tokenPublicId = substr($credentialPublicId, 6);
                $stmt = $this->tasks->pdo()->prepare(
                    'SELECT 1 FROM oauth_tokens t
                     INNER JOIN oauth_clients c ON c.client_id = t.client_id AND c.is_active = 1
                     WHERE t.public_id = :public_id AND t.user_id = :user_id AND t.revoked_at IS NULL AND t.access_expires_at > :now LIMIT 1'
                );
                $stmt->execute([':public_id' => $tokenPublicId, ':user_id' => $userId, ':now' => gmdate('Y-m-d H:i:s')]);
                return $stmt->fetchColumn() !== false;
            }
        } catch (Throwable) {
            return false;
        }
        // Unknown credential prefixes are fail-closed only when the credential
        // identity was explicitly present in the task policy.
        return false;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function executeAsActor(Container $container, array $row, array $actor, array $arguments): array
    {
        $taskId = (string)($row['task_id'] ?? '');
        $hadRequest = $container->has('request');
        $previousRequest = $hadRequest ? $container->get('request') : null;
        $hadAuth = $container->has('auth_user');
        $previousAuth = $hadAuth ? $container->get('auth_user') : null;
        $headers = ['Host' => 'localhost'];
        $organizationPublicId = (string)($row['organization_public_id'] ?? '');
        if ($organizationPublicId !== '') {
            $headers['X-Organization-Public-Id'] = $organizationPublicId;
        }
        $request = new Request(
            method: 'POST',
            uri: '/api/index.php',
            path: '/api/index.php',
            query: ['route' => 'api/v1/mcp'],
            post: [],
            cookies: [],
            files: [],
            server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'],
            headers: $headers,
            rawBody: '{}',
            requestId: 'mcp_task_' . $taskId,
            correlationId: 'mcp_task_' . $taskId,
            locale: (string)($actor['locale'] ?? 'en-gb') ?: 'en-gb',
        );
        if (is_file(dirname(__DIR__) . '/ai_diag.php')) {
            require_once dirname(__DIR__) . '/ai_diag.php';
        }
        $container->set('request', $request);
        $container->set('auth_user', ['session_public_id' => null, 'user' => $actor]);
        try {
            $controller = new McpController($container);
            $result = $controller->executeToolInProcess((string)($row['tool'] ?? ''), $arguments);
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
        return $result;
    }

    /** @param array<string,mixed> $arguments */
    private function estimatedProgressTotal(string $tool, array $arguments): ?int
    {
        if ($tool === 'crm_bulk_update_tasks' && is_array($arguments['task_public_ids'] ?? null)) {
            return max(0, count($arguments['task_public_ids']));
        }
        if ($tool === 'crm_import_knowledge_pages') {
            $data = $arguments['data'] ?? null;
            if (is_array($data) && is_array($data['pages'] ?? null)) {
                return max(0, count($data['pages']));
            }
            return 1;
        }
        if (in_array($tool, ['crm_create_import_job', 'crm_create_export_job', 'crm_import_spec'], true)) {
            return 1;
        }
        return null;
    }

    private function audit(Container $container, string $taskId, string $tool, string $actorPublicId, string $status): void
    {
        if (!$container->has('logger')) {
            return;
        }
        try {
            $container->get('logger')->audit([
                'action' => 'mcp_task_' . $status,
                'task_id' => $taskId,
                'tool' => $tool,
                'actor_public_id' => $actorPublicId,
                'status' => $status,
            ]);
        } catch (Throwable) {
        }
    }

    /** @param array<string,mixed> $context */
    private function logError(Container $container, string $event, array $context): void
    {
        if (!$container->has('logger')) {
            return;
        }
        try {
            $container->get('logger')->error($event, $context);
        } catch (Throwable) {
        }
    }
}
