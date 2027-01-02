<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Global Idempotency-Key store for mutating MCP tool calls.
 * Protects against duplicate inserts caused by 502/504 timeouts on shared hosting.
 */
final class McpIdempotencyService
{
    public const DEFAULT_TTL_SECONDS = 86400; // 24 hours

    public function __construct(private readonly PDO $pdo) {}

    /**
     * Begin an idempotent execution. Returns:
     * - `['state' => 'proceed']` when claimed for execution
     * - `['state' => 'replay', 'response' => array]` when already completed with matching hash
     * - `['state' => 'conflict', 'error' => 'IDEMPOTENCY_KEY_REUSED'|'IDEMPOTENCY_IN_FLIGHT']`
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function begin(int $organizationId, int $actorUserId, string $key, string $toolName, array $arguments, int $ttlSeconds = self::DEFAULT_TTL_SECONDS): array
    {
        $key = trim($key);
        if ($organizationId < 1 || $actorUserId < 1 || !preg_match('/\A[A-Za-z0-9._:-]{1,96}\z/D', $key)) {
            return ['state' => 'conflict', 'error' => 'IDEMPOTENCY_INVALID_KEY'];
        }
        $requestHash = hash('sha256', $toolName . ':' . json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(60, min(604800, $ttlSeconds)));

        try {
            $ins = $this->pdo->prepare(
                "INSERT INTO mcp_idempotency_keys (organization_id, actor_user_id, idempotency_key, tool_name, request_hash, status, created_at, expires_at)
                 VALUES (:org, :uid, :ikey, :tool, :hash, 'in_progress', :created, :expires)"
            );
            $ins->execute([
                'org' => $organizationId,
                'uid' => $actorUserId,
                'ikey' => $key,
                'tool' => mb_substr($toolName, 0, 96),
                'hash' => $requestHash,
                'created' => $now,
                'expires' => $expiresAt,
            ]);
            return ['state' => 'proceed'];
        } catch (Throwable) {
            // Existing key — inspect state and request hash.
            $stmt = $this->pdo->prepare(
                'SELECT request_hash, status, response_json FROM mcp_idempotency_keys
                 WHERE organization_id = :org AND actor_user_id = :uid AND idempotency_key = :ikey
                 LIMIT 1'
            );
            $stmt->execute(['org' => $organizationId, 'uid' => $actorUserId, 'ikey' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['state' => 'conflict', 'error' => 'IDEMPOTENCY_STORAGE_UNAVAILABLE'];
            }
            if (!hash_equals((string)$row['request_hash'], $requestHash)) {
                return ['state' => 'conflict', 'error' => 'IDEMPOTENCY_KEY_REUSED'];
            }
            if ((string)$row['status'] === 'completed' && is_string($row['response_json'] ?? null)) {
                $decoded = json_decode($row['response_json'], true);
                if (is_array($decoded)) {
                    $decoded['replayed'] = true;
                    return ['state' => 'replay', 'response' => $decoded];
                }
            }
            return ['state' => 'conflict', 'error' => 'IDEMPOTENCY_IN_FLIGHT'];
        }
    }

    /** @param array<string,mixed> $response */
    public function complete(int $organizationId, int $actorUserId, string $key, array $response): void
    {
        try {
            $json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json) || strlen($json) > 1048576) {
                $json = json_encode(['ok' => true, 'truncated' => true]);
            }
            $this->pdo->prepare(
                "UPDATE mcp_idempotency_keys
                 SET status = 'completed', response_json = :resp
                 WHERE organization_id = :org AND actor_user_id = :uid AND idempotency_key = :ikey"
            )->execute([
                'resp' => $json,
                'org' => $organizationId,
                'uid' => $actorUserId,
                'ikey' => trim($key),
            ]);
        } catch (Throwable) {
        }
    }

    public function abort(int $organizationId, int $actorUserId, string $key): void
    {
        try {
            $this->pdo->prepare(
                "DELETE FROM mcp_idempotency_keys
                 WHERE organization_id = :org AND actor_user_id = :uid AND idempotency_key = :ikey AND status = 'in_progress'"
            )->execute(['org' => $organizationId, 'uid' => $actorUserId, 'ikey' => trim($key)]);
        } catch (Throwable) {
        }
    }

    public function pruneExpired(int $limit = 100): int
    {
        $limit = max(1, min(2000, $limit));
        $now = gmdate('Y-m-d H:i:s');
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('DELETE FROM mcp_idempotency_keys WHERE expires_at <= :now LIMIT ' . $limit);
                $stmt->execute(['now' => $now]);
                return $stmt->rowCount();
            }
            $stmt = $this->pdo->prepare('DELETE FROM mcp_idempotency_keys WHERE expires_at <= :now');
            $stmt->execute(['now' => $now]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }
}
