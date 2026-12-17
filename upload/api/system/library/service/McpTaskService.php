<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Durable storage/state machine for the MCP Tasks extension
 * (io.modelcontextprotocol/tasks, protocol 2026-07-28).
 *
 * Tool arguments and results are encrypted at rest with APP_KEY (AES-256-GCM).
 * Tasks are bound to the submitting actor and workspace; task IDs are random
 * and unguessable; results are delivered only to the same actor.
 */
final class McpTaskService
{
    public const SUPPORTED_TOOLS = [
        'crm_run_ops_jobs',
        'crm_run_due_cron',
        'crm_execute_ai_action',
        'crm_run_once_ai_job',
        'crm_bulk_update_tasks',
        'crm_import_knowledge_pages',
        'crm_import_spec',
        'crm_create_import_job',
        'crm_create_export_job',
    ];
    public const TASK_ID_PREFIX = 'tsk_';
    public const DEFAULT_TTL_SECONDS = 3600;
    public const DEFAULT_POLL_INTERVAL_MS = 2000;
    private const STALE_WORKER_SECONDS = 120;

    private readonly ?string $encryptionKey;
    private readonly int $ttlSeconds;
    private readonly int $pollIntervalMs;

    public function __construct(
        private readonly PDO $pdo,
        ?string $appKey = null,
        ?int $ttlSeconds = null,
        ?int $pollIntervalMs = null
    ) {
        if ($appKey === null) {
            $envKey = getenv('APP_KEY');
            $appKey = is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
        } elseif (trim($appKey) === '') {
            $appKey = null;
        }
        $this->encryptionKey = $appKey !== null ? hash('sha256', $appKey, true) : null;
        $rawTtl = $ttlSeconds ?? (int)(getenv('CRM_MCP_TASK_TTL') ?: self::DEFAULT_TTL_SECONDS);
        $this->ttlSeconds = max(300, min(86400, $rawTtl));
        $rawPoll = $pollIntervalMs ?? (int)(getenv('CRM_MCP_TASK_POLL_INTERVAL_MS') ?: self::DEFAULT_POLL_INTERVAL_MS);
        $this->pollIntervalMs = max(500, min(10000, $rawPoll));
    }

    public function available(): bool
    {
        return $this->encryptionKey !== null;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Durably create a pending task and return the CreateTaskResult payload.
     *
     * @param array<string,mixed> $arguments
     * @param array<string,mixed> $actor
     * @return array<string,mixed>|null null when storage is unavailable (caller falls back to synchronous execution)
     */
    public function create(string $tool, array $arguments, array $actor): ?array
    {
        if (!$this->available() || !in_array($tool, self::SUPPORTED_TOOLS, true)) {
            return null;
        }
        $encryptedArguments = $this->encrypt($arguments);
        if ($encryptedArguments === null) {
            return null;
        }
        $nowTs = time();
        $now = gmdate('Y-m-d H:i:s', $nowTs);
        $expiresAt = gmdate('Y-m-d H:i:s', $nowTs + $this->ttlSeconds);
        $taskId = self::TASK_ID_PREFIX . bin2hex(random_bytes(24));
        $actorUserId = (int)($actor['id'] ?? 0);
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $organizationPublicId = trim((string)($actor['organization_public_id'] ?? ''));
        $credentialPolicy = [];
        $scopeRestricted = (bool)($actor['scope_restricted'] ?? false);
        $credentialPolicy['scope_restricted'] = $scopeRestricted;
        if ($scopeRestricted && is_array($actor['permission_codes'] ?? null)) {
            $credentialPolicy['permission_codes'] = array_values(array_map('strval', $actor['permission_codes']));
        }
        $credentialPublicId = trim((string)($actor['api_key_public_id'] ?? ''));
        if ($credentialPublicId !== '') {
            $credentialPolicy['credential_public_id'] = $credentialPublicId;
        }
        $encryptedCredential = $credentialPolicy !== ['scope_restricted' => false]
            ? $this->encrypt($credentialPolicy)
            : null;
        if ($credentialPolicy !== ['scope_restricted' => false] && $encryptedCredential === null) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO mcp_tasks
                 (task_id, tool, arguments_payload, credential_payload, status, actor_user_id, actor_public_id, organization_id, organization_public_id,
                  cancel_requested, attempts, created_at, updated_at, expires_at)
                 VALUES (:task_id, :tool, :arguments_payload, :credential_payload, :status, :actor_user_id, :actor_public_id, :organization_id, :organization_public_id,
                  0, 0, :created_at, :updated_at, :expires_at)'
            );
            $stmt->execute([
                ':task_id' => $taskId,
                ':tool' => mb_substr($tool, 0, 128),
                ':arguments_payload' => $encryptedArguments,
                ':credential_payload' => $encryptedCredential,
                ':status' => 'pending',
                ':actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':actor_public_id' => $actorPublicId !== '' ? mb_substr($actorPublicId, 0, 64) : null,
                ':organization_id' => $organizationId > 0 ? $organizationId : null,
                ':organization_public_id' => $organizationPublicId !== '' ? mb_substr($organizationPublicId, 0, 64) : null,
                ':created_at' => $now,
                ':updated_at' => $now,
                ':expires_at' => $expiresAt,
            ]);
        } catch (Throwable) {
            return null;
        }
        return [
            'resultType' => 'task',
            'taskId' => $taskId,
            'status' => 'working',
            'statusMessage' => 'Queued for background execution.',
            'createdAt' => $this->iso($now),
            'lastUpdatedAt' => $this->iso($now),
            'ttlMs' => $this->ttlSeconds * 1000,
            'pollIntervalMs' => $this->pollIntervalMs,
        ];
    }

    /** @return array{ok:bool,result?:array<string,mixed>,error?:array{code:int,message:string}} */
    public function getTask(string $taskId, array $actor): array
    {
        $row = $this->findOwnedTask($taskId, $actor);
        if (isset($row['error'])) {
            return ['ok' => false, 'error' => $row['error']];
        }
        return ['ok' => true, 'result' => $this->buildTaskResponse($row['row'], false)];
    }

    /** @return array{ok:bool,error?:array{code:int,message:string}} */
    public function updateTask(string $taskId, mixed $inputResponses, array $actor): array
    {
        $row = $this->findOwnedTask($taskId, $actor);
        if (isset($row['error'])) {
            return ['ok' => false, 'error' => $row['error']];
        }
        // Supported tasks never enter input_required; unknown/already-satisfied
        // keys are ignored per the Tasks extension specification.
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:array{code:int,message:string}} */
    public function cancelTask(string $taskId, array $actor): array
    {
        $row = $this->findOwnedTask($taskId, $actor);
        if (isset($row['error'])) {
            return ['ok' => false, 'error' => $row['error']];
        }
        $task = $row['row'];
        $status = (string)($task['status'] ?? 'pending');
        $now = gmdate('Y-m-d H:i:s');
        try {
            if ($status === 'pending') {
                $stmt = $this->pdo->prepare(
                    'UPDATE mcp_tasks SET status = :status, cancel_requested = 1, finished_at = :finished_at, updated_at = :updated_at
                     WHERE id = :id AND status = :expected_status'
                );
                $stmt->execute([
                    ':status' => 'cancelled',
                    ':finished_at' => $now,
                    ':updated_at' => $now,
                    ':id' => (int)$task['id'],
                    ':expected_status' => 'pending',
                ]);
            } elseif ($status === 'working') {
                $stmt = $this->pdo->prepare(
                    'UPDATE mcp_tasks SET cancel_requested = 1, updated_at = :updated_at WHERE id = :id AND status = :expected_status'
                );
                $stmt->execute([
                    ':updated_at' => $now,
                    ':id' => (int)$task['id'],
                    ':expected_status' => 'working',
                ]);
            }
        } catch (Throwable) {
            return ['ok' => false, 'error' => ['code' => -32603, 'message' => 'Internal error']];
        }
        return ['ok' => true];
    }

    /** @return array<string,mixed>|null */
    public function claimNextTask(): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        $stale = gmdate('Y-m-d H:i:s', time() - self::STALE_WORKER_SECONDS);
        try {
            $select = $this->pdo->prepare(
                "SELECT id FROM mcp_tasks
                 WHERE expires_at > :now_select
                   AND (status = 'pending' OR (status = 'working' AND (started_at IS NULL OR started_at < :stale)))
                 ORDER BY id ASC LIMIT 5"
            );
            $select->execute([':now_select' => $now, ':stale' => $stale]);
            $ids = $select->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($ids as $id) {
                $claimToken = bin2hex(random_bytes(16));
                $update = $this->pdo->prepare(
                    "UPDATE mcp_tasks
                     SET status = 'working', claim_token = :claim_token, started_at = :started_at, updated_at = :updated_at, attempts = attempts + 1
                     WHERE id = :id
                       AND expires_at > :now_update
                       AND (status = 'pending' OR (status = 'working' AND (started_at IS NULL OR started_at < :stale)))"
                );
                $update->execute([
                    ':claim_token' => $claimToken,
                    ':started_at' => $now,
                    ':updated_at' => $now,
                    ':id' => (int)$id,
                    ':now_update' => $now,
                    ':stale' => $stale,
                ]);
                if ($update->rowCount() !== 1) {
                    continue;
                }
                $fetch = $this->pdo->prepare('SELECT * FROM mcp_tasks WHERE id = :id LIMIT 1');
                $fetch->execute([':id' => (int)$id]);
                $row = $fetch->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    return $row;
                }
            }
        } catch (Throwable) {
            return null;
        }
        return null;
    }

    /** @param array<string,mixed> $row @return array<string,mixed>|null */
    public function decodeArguments(array $row): ?array
    {
        $decoded = $this->decrypt((string)($row['arguments_payload'] ?? ''));
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{ok:bool,policy:?array<string,mixed>}
     */
    public function credentialPolicyForRow(array $row): array
    {
        $payload = (string)($row['credential_payload'] ?? '');
        if ($payload === '') {
            return ['ok' => true, 'policy' => null];
        }
        $decoded = $this->decrypt($payload);
        if (!is_array($decoded)) {
            return ['ok' => false, 'policy' => null];
        }
        return ['ok' => true, 'policy' => $decoded];
    }

    /** @param array<string,mixed> $result */
    public function completeTask(int $id, string $claimToken, array $result): bool
    {
        try {
            $fetch = $this->pdo->prepare("SELECT cancel_requested FROM mcp_tasks WHERE id = :id AND claim_token = :claim_token AND status = 'working' LIMIT 1");
            $fetch->execute([':id' => $id, ':claim_token' => $claimToken]);
            $row = $fetch->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return false;
            }
            $now = gmdate('Y-m-d H:i:s');
            if (!empty($row['cancel_requested'])) {
                $update = $this->pdo->prepare(
                    "UPDATE mcp_tasks SET status = 'cancelled', result_payload = NULL, status_message = :status_message, finished_at = :finished_at, updated_at = :updated_at, claim_token = NULL
                     WHERE id = :id AND claim_token = :claim_token AND status = 'working'"
                );
                $update->execute([
                    ':status_message' => 'Cancelled before completion.',
                    ':finished_at' => $now,
                    ':updated_at' => $now,
                    ':id' => $id,
                    ':claim_token' => $claimToken,
                ]);
                return true;
            }
            $encrypted = $this->encrypt($result);
            if ($encrypted === null) {
                return $this->failTask($id, $claimToken, ['code' => -32603, 'message' => 'Task result could not be stored.']);
            }
            $update = $this->pdo->prepare(
                "UPDATE mcp_tasks SET status = 'completed', result_payload = :result_payload, status_message = :status_message,
                        progress_current = progress_total, finished_at = :finished_at, updated_at = :updated_at, claim_token = NULL
                 WHERE id = :id AND claim_token = :claim_token AND status = 'working'"
            );
            $update->execute([
                ':result_payload' => $encrypted,
                ':status_message' => 'Completed.',
                ':finished_at' => $now,
                ':updated_at' => $now,
                ':id' => $id,
                ':claim_token' => $claimToken,
            ]);
            return $update->rowCount() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string,mixed> $error */
    public function failTask(int $id, string $claimToken, array $error): bool
    {
        try {
            $encrypted = $this->encrypt($error);
            $now = gmdate('Y-m-d H:i:s');
            $message = is_string($error['message'] ?? null) ? mb_substr($error['message'], 0, 240) : 'Task failed.';
            $update = $this->pdo->prepare(
                "UPDATE mcp_tasks SET status = 'failed', error_payload = :error_payload, status_message = :status_message, finished_at = :finished_at, updated_at = :updated_at, claim_token = NULL
                 WHERE id = :id AND claim_token = :claim_token AND status = 'working'"
            );
            $update->execute([
                ':error_payload' => $encrypted,
                ':status_message' => $message,
                ':finished_at' => $now,
                ':updated_at' => $now,
                ':id' => $id,
                ':claim_token' => $claimToken,
            ]);
            return $update->rowCount() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function markCancelled(int $id, string $claimToken): bool
    {
        try {
            $now = gmdate('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare(
                "UPDATE mcp_tasks SET status = 'cancelled', status_message = :status_message, finished_at = :finished_at, updated_at = :updated_at, claim_token = NULL
                 WHERE id = :id AND claim_token = :claim_token AND status = 'working'"
            );
            $stmt->execute([
                ':status_message' => 'Cancelled before execution.',
                ':finished_at' => $now,
                ':updated_at' => $now,
                ':id' => $id,
                ':claim_token' => $claimToken,
            ]);
            return $stmt->rowCount() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function updateProgress(int $id, string $claimToken, ?int $current, ?int $total, ?string $message = null): bool
    {
        try {
            $now = gmdate('Y-m-d H:i:s');
            $messageValue = $message !== null && trim($message) !== '' ? mb_substr(trim($message), 0, 240) : null;
            $stmt = $this->pdo->prepare(
                "UPDATE mcp_tasks
                 SET progress_current = :progress_current, progress_total = :progress_total,
                     status_message = COALESCE(:status_message, status_message), updated_at = :updated_at
                 WHERE id = :id AND claim_token = :claim_token AND status = 'working'"
            );
            $stmt->execute([
                ':progress_current' => $current !== null ? max(0, $current) : null,
                ':progress_total' => $total !== null ? max(0, $total) : null,
                ':status_message' => $messageValue,
                ':updated_at' => $now,
                ':id' => $id,
                ':claim_token' => $claimToken,
            ]);
            return $stmt->rowCount() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function pruneExpired(): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - 3600);
        try {
            $stmt = $this->pdo->prepare('DELETE FROM mcp_tasks WHERE expires_at < :cutoff');
            $stmt->execute([':cutoff' => $cutoff]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param string $taskId
     * @param array<string,mixed> $actor
     * @return array{row?:array<string,mixed>,error?:array{code:int,message:string}}
     */
    private function findOwnedTask(string $taskId, array $actor): array
    {
        if ($taskId === '' || strlen($taskId) > 80) {
            return ['error' => ['code' => -32602, 'message' => 'Failed to retrieve task: Task not found']];
        }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM mcp_tasks WHERE task_id = :task_id LIMIT 1');
            $stmt->execute([':task_id' => $taskId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return ['error' => ['code' => -32603, 'message' => 'Task storage is unavailable.']];
        }
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        if (!is_array($row) || $actorPublicId === '' || !hash_equals((string)($row['actor_public_id'] ?? ''), $actorPublicId)) {
            return ['error' => ['code' => -32602, 'message' => 'Failed to retrieve task: Task not found']];
        }
        if ((string)($row['expires_at'] ?? '') <= gmdate('Y-m-d H:i:s')) {
            return ['error' => ['code' => -32602, 'message' => 'Failed to retrieve task: Task has expired']];
        }
        return ['row' => $row];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function buildTaskResponse(array $row, bool $creation): array
    {
        $dbStatus = (string)($row['status'] ?? 'pending');
        $status = $dbStatus === 'pending' ? 'working' : $dbStatus;
        $createdAt = $this->iso((string)($row['created_at'] ?? ''));
        $updatedAt = $this->iso((string)($row['updated_at'] ?? ($row['created_at'] ?? '')));
        $ttlMs = $this->ttlSeconds * 1000;
        if (!empty($row['created_at']) && !empty($row['expires_at'])) {
            $createdTs = strtotime((string)$row['created_at'] . ' UTC');
            $expiresTs = strtotime((string)$row['expires_at'] . ' UTC');
            if ($createdTs !== false && $expiresTs !== false && $expiresTs > $createdTs) {
                $ttlMs = ($expiresTs - $createdTs) * 1000;
            }
        }
        $response = [
            'resultType' => $creation ? 'task' : 'complete',
            'taskId' => (string)$row['task_id'],
            'status' => $status,
            'createdAt' => $createdAt,
            'lastUpdatedAt' => $updatedAt,
            'ttlMs' => $ttlMs,
            'pollIntervalMs' => $this->pollIntervalMs,
        ];
        $message = trim((string)($row['status_message'] ?? ''));
        if ($message !== '') {
            $response['statusMessage'] = $message;
        }
        if (array_key_exists('progress_total', $row) || array_key_exists('progress_current', $row)) {
            $totalRaw = $row['progress_total'] ?? null;
            $currentRaw = $row['progress_current'] ?? null;
            if ($totalRaw !== null || $currentRaw !== null) {
                $current = max(0, (int)($currentRaw ?? 0));
                $total = $totalRaw !== null ? max(0, (int)$totalRaw) : null;
                $response['progress'] = [
                    'current' => $current,
                    'total' => $total,
                    'percent' => ($total !== null && $total > 0) ? min(100, (int)round(($current / $total) * 100)) : null,
                ];
            }
        }
        if ($status === 'completed') {
            $result = $this->decrypt((string)($row['result_payload'] ?? ''));
            $response['result'] = is_array($result) ? $result : [];
        } elseif ($status === 'failed') {
            $error = $this->decrypt((string)($row['error_payload'] ?? ''));
            if (!is_array($error) || !isset($error['code'], $error['message'])) {
                $error = ['code' => -32603, 'message' => 'Internal error'];
            }
            $response['error'] = $error;
        }
        return $response;
    }

    private function iso(string $datetime): string
    {
        $ts = $datetime !== '' ? strtotime($datetime . ' UTC') : false;
        return gmdate('Y-m-d\TH:i:s\Z', $ts !== false ? $ts : time());
    }

    private function encrypt(mixed $value): ?string
    {
        if ($this->encryptionKey === null) {
            return null;
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return null;
        }
        try {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($json, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if (!is_string($cipher)) {
                return null;
            }
            return (string)json_encode([
                'v' => 1,
                'iv' => base64_encode($iv),
                'tag' => base64_encode($tag),
                'data' => base64_encode($cipher),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function decrypt(string $payload): mixed
    {
        if ($payload === '' || $this->encryptionKey === null) {
            return null;
        }
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || ($decoded['v'] ?? 0) !== 1) {
            return null;
        }
        try {
            $iv = base64_decode((string)($decoded['iv'] ?? ''), true);
            $tag = base64_decode((string)($decoded['tag'] ?? ''), true);
            $data = base64_decode((string)($decoded['data'] ?? ''), true);
            if ($iv === false || $tag === false || $data === false) {
                return null;
            }
            $plain = openssl_decrypt($data, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag);
            if (!is_string($plain)) {
                return null;
            }
            return json_decode($plain, true);
        } catch (Throwable) {
            return null;
        }
    }
}
