<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Bounded in-flight MCP execution leases per workspace and per credential.
 * Complements request-rate quotas for multi-agent swarms on shared hosting:
 * expired leases are reclaimed automatically, so a crashed PHP worker cannot
 * hold a slot forever.
 */
final class McpConcurrencyService
{
    public const DEFAULT_WORKSPACE_LIMIT = 8;
    public const DEFAULT_CREDENTIAL_LIMIT = 4;
    public const DEFAULT_TTL_SECONDS = 120;
    public const MIN_TTL_SECONDS = 30;
    public const MAX_TTL_SECONDS = 600;

    private readonly int $workspaceLimit;
    private readonly int $credentialLimit;
    private readonly int $ttlSeconds;
    private readonly bool $enabled;

    public function __construct(
        private readonly PDO $pdo,
        ?int $workspaceLimit = null,
        ?int $credentialLimit = null,
        ?int $ttlSeconds = null,
        ?bool $enabled = null
    ) {
        $this->workspaceLimit = max(1, min(64, $workspaceLimit ?? $this->envInt('CRM_MCP_WORKSPACE_CONCURRENCY_MAX', self::DEFAULT_WORKSPACE_LIMIT)));
        $this->credentialLimit = max(1, min(32, $credentialLimit ?? $this->envInt('CRM_MCP_CREDENTIAL_CONCURRENCY_MAX', self::DEFAULT_CREDENTIAL_LIMIT)));
        $this->ttlSeconds = max(
            self::MIN_TTL_SECONDS,
            min(self::MAX_TTL_SECONDS, $ttlSeconds ?? $this->envInt('CRM_MCP_CONCURRENCY_TTL', self::DEFAULT_TTL_SECONDS))
        );
        $this->enabled = $enabled ?? $this->envFlag('CRM_MCP_CONCURRENCY_ENABLED', true);
    }

    private function envInt(string $name, int $default): int
    {
        $raw = getenv($name);
        if ($raw === false || trim((string)$raw) === '' || !is_numeric(trim((string)$raw))) {
            return $default;
        }
        return (int)$raw;
    }

    private function envFlag(string $name, bool $default): bool
    {
        $raw = getenv($name);
        if ($raw === false || trim((string)$raw) === '') {
            return $default;
        }
        return !in_array(strtolower(trim((string)$raw)), ['0', 'false', 'off', 'no'], true);
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function workspaceLimit(): int
    {
        return $this->workspaceLimit;
    }

    public function credentialLimit(): int
    {
        return $this->credentialLimit;
    }

    public function ttlSeconds(): int
    {
        return $this->ttlSeconds;
    }

    /**
     * Try to acquire one workspace slot and one credential slot. Either both
     * are acquired or none are. Denied attempts leave no lease behind.
     *
     * @param array<string,mixed> $actor
     * @return array{ok:bool,leases?:list<string>,error?:array<string,mixed>}
     */
    public function acquire(array $actor, string $toolName = ''): array
    {
        if (!$this->enabled) {
            return ['ok' => true, 'leases' => []];
        }
        $nowTs = time();
        $now = gmdate('Y-m-d H:i:s', $nowTs);
        $expiresAt = gmdate('Y-m-d H:i:s', $nowTs + $this->ttlSeconds);
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        $organizationPublicId = trim((string)($actor['organization_public_id'] ?? ''));
        $credentialId = trim((string)($actor['api_key_public_id'] ?? ''));
        if ($credentialId === '') {
            $credentialId = 'user:' . ($actorPublicId !== '' ? $actorPublicId : 'anonymous');
        }
        $scopes = [];
        if ($organizationPublicId !== '') {
            $scopes[] = ['type' => 'workspace', 'key' => 'workspace:' . $organizationPublicId, 'limit' => $this->workspaceLimit];
        }
        $scopes[] = ['type' => 'credential', 'key' => 'credential:' . $credentialId, 'limit' => $this->credentialLimit];
        $tool = $toolName !== '' ? mb_substr($toolName, 0, 128) : null;

        try {
            $ownTransaction = !$this->pdo->inTransaction();
            if ($ownTransaction) {
                $this->pdo->beginTransaction();
            }
            $this->pdo->prepare('DELETE FROM mcp_concurrency_leases WHERE expires_at <= :now')->execute([':now' => $now]);
            foreach ($scopes as $scope) {
                $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM mcp_concurrency_leases WHERE scope_key = :scope_key AND expires_at > :now');
                $countStmt->execute([':scope_key' => $scope['key'], ':now' => $now]);
                $inFlight = (int)$countStmt->fetchColumn();
                if ($inFlight >= $scope['limit']) {
                    $retryStmt = $this->pdo->prepare('SELECT MIN(expires_at) FROM mcp_concurrency_leases WHERE scope_key = :scope_key AND expires_at > :now');
                    $retryStmt->execute([':scope_key' => $scope['key'], ':now' => $now]);
                    $minExpires = $retryStmt->fetchColumn();
                    $retryAfter = 1;
                    if (is_string($minExpires) && $minExpires !== '') {
                        $minTs = strtotime($minExpires . ' UTC');
                        if ($minTs !== false) {
                            $retryAfter = max(1, min(30, $minTs - $nowTs));
                        }
                    }
                    if ($ownTransaction && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return [
                        'ok' => false,
                        'error' => [
                            'error' => 'CONCURRENCY_LIMITED',
                            'message' => 'Too many concurrent MCP calls for this ' . $scope['type'] . '; retry shortly.',
                            'code' => 'CONCURRENCY_LIMITED',
                            'scope' => $scope['type'],
                            'limit' => $scope['limit'],
                            'in_flight' => $inFlight,
                            'retry_after' => $retryAfter,
                            'tool' => $toolName !== '' ? $toolName : null,
                        ],
                    ];
                }
            }
            $insert = $this->pdo->prepare(
                'INSERT INTO mcp_concurrency_leases (public_id, scope_key, actor_public_id, tool, expires_at, created_at)
                 VALUES (:public_id, :scope_key, :actor_public_id, :tool, :expires_at, :created_at)'
            );
            $leases = [];
            foreach ($scopes as $scope) {
                $leaseId = 'mcl_' . bin2hex(random_bytes(10));
                $insert->execute([
                    ':public_id' => $leaseId,
                    ':scope_key' => $scope['key'],
                    ':actor_public_id' => $actorPublicId !== '' ? mb_substr($actorPublicId, 0, 64) : null,
                    ':tool' => $tool,
                    ':expires_at' => $expiresAt,
                    ':created_at' => $now,
                ]);
                $leases[] = $leaseId;
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
            return ['ok' => true, 'leases' => $leases];
        } catch (Throwable $e) {
            try {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return [
                'ok' => false,
                'error' => [
                    'error' => 'CONCURRENCY_UNAVAILABLE',
                    'message' => 'Concurrency quota storage is unavailable; retry shortly.',
                    'code' => 'CONCURRENCY_UNAVAILABLE',
                    'scope' => 'concurrency_budget',
                    'retry_after' => 5,
                    'tool' => $toolName !== '' ? $toolName : null,
                ],
            ];
        }
    }

    /** @param list<string> $leases */
    public function release(array $leases): void
    {
        if ($leases === [] || !$this->enabled) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare('DELETE FROM mcp_concurrency_leases WHERE public_id = :public_id');
            foreach ($leases as $leaseId) {
                if (!is_string($leaseId) || $leaseId === '') {
                    continue;
                }
                $stmt->execute([':public_id' => $leaseId]);
            }
        } catch (Throwable) {
            // Expiry reclaims leaked leases if cleanup fails.
        }
    }

    public function pruneExpired(): int
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM mcp_concurrency_leases WHERE expires_at <= :now');
            $stmt->execute([':now' => gmdate('Y-m-d H:i:s')]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }
}
