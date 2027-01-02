<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Bounded in-flight MCP execution leases per workspace and per credential.
 * Serializes checks through sorted parent lock rows (mcp_concurrency_scopes)
 * to eliminate TOCTOU races and hot-path range-DELETE gap locks on InnoDB.
 */
final class McpConcurrencyService
{
    public const DEFAULT_WORKSPACE_LIMIT = 8;
    public const DEFAULT_CREDENTIAL_LIMIT = 4;
    public const DEFAULT_READ_WORKSPACE_LIMIT = 24;
    public const DEFAULT_READ_CREDENTIAL_LIMIT = 12;
    public const DEFAULT_TTL_SECONDS = 120;
    public const MIN_TTL_SECONDS = 30;
    public const MAX_TTL_SECONDS = 600;
    public const PRUNE_CHANCE_DENOMINATOR = 64;
    public const PRUNE_BATCH_LIMIT = 50;

    private readonly int $workspaceLimit;
    private readonly int $credentialLimit;
    private readonly int $readWorkspaceLimit;
    private readonly int $readCredentialLimit;
    private readonly int $ttlSeconds;
    private readonly bool $enabled;

    public function __construct(
        private readonly PDO $pdo,
        ?int $workspaceLimit = null,
        ?int $credentialLimit = null,
        ?int $ttlSeconds = null,
        ?bool $enabled = null,
        ?int $readWorkspaceLimit = null,
        ?int $readCredentialLimit = null
    ) {
        $this->workspaceLimit = max(1, min(64, $workspaceLimit ?? $this->envInt('CRM_MCP_WORKSPACE_CONCURRENCY_MAX', self::DEFAULT_WORKSPACE_LIMIT)));
        $this->credentialLimit = max(1, min(32, $credentialLimit ?? $this->envInt('CRM_MCP_CREDENTIAL_CONCURRENCY_MAX', self::DEFAULT_CREDENTIAL_LIMIT)));
        // When explicit write limits are passed without explicit read limits, keep read limits
        // aligned with the caller-provided bounds so strict tests and overrides remain exact.
        $defaultReadWs = $workspaceLimit !== null ? $this->workspaceLimit : $this->envInt('CRM_MCP_READ_WORKSPACE_CONCURRENCY_MAX', max($this->workspaceLimit, self::DEFAULT_READ_WORKSPACE_LIMIT));
        $defaultReadCred = $credentialLimit !== null ? $this->credentialLimit : $this->envInt('CRM_MCP_READ_CREDENTIAL_CONCURRENCY_MAX', max($this->credentialLimit, self::DEFAULT_READ_CREDENTIAL_LIMIT));
        $this->readWorkspaceLimit = max(1, min(128, $readWorkspaceLimit ?? $defaultReadWs));
        $this->readCredentialLimit = max(1, min(64, $readCredentialLimit ?? $defaultReadCred));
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

    public function readWorkspaceLimit(): int
    {
        return $this->readWorkspaceLimit;
    }

    public function readCredentialLimit(): int
    {
        return $this->readCredentialLimit;
    }

    public function ttlSeconds(): int
    {
        return $this->ttlSeconds;
    }

    /**
     * Single source of truth for read-only tool classification (used by
     * concurrency pools, crm_batch, and MCP tool annotations).
     *
     * @param array<string,mixed> $arguments
     */
    public function isReadOnlyTool(string $toolName, array $arguments = []): bool
    {
        $name = strtolower(trim($toolName));
        if ($name === '') {
            return false;
        }
        if ($name === 'crm_get_core_update_session') {
            return false;
        }
        if (in_array($name, ['crm_task', 'crm_project', 'crm_people', 'crm_crm', 'crm_time', 'crm_knowledge', 'crm_admin', 'crm_ai'], true)) {
            $action = strtolower(trim((string)($arguments['action'] ?? '')));
            if ($action === '') {
                return false;
            }
            return in_array($action, [
                'get', 'list', 'get_by_key', 'get_by_ids', 'summary', 'board', 'activity',
                'risks', 'timeline', 'workload', 'estimate_summary', 'milestones_summary',
                'get_cycle_summary', 'list_cycle_tasks', 'search', 'overview', 'status',
            ], true) || str_starts_with($action, 'get_') || str_starts_with($action, 'list_');
        }
        foreach (['crm_get_', 'crm_list_', 'crm_search', 'crm_find_', 'crm_overview', 'crm_status', 'crm_export_', 'crm_preview_', 'crm_download_', 'crm_check_', 'crm_verify_', 'crm_validate_'] as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }
        return in_array($name, [
            'crm_agent_capabilities',
            'crm_agent_observability',
            'crm_agent_whats_new',
            'crm_agent_whoami',
            'crm_agent_plan',
            'crm_batch',
            'crm_context_pack',
            'crm_discover_tools',
            'crm_whats_changed',
            'crm_my_day',
            'crm_notifications',
            'crm_dashboard',
        ], true);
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
        $isRead = $this->isReadOnlyTool($toolName);
        $poolSuffix = $isRead && ($this->readWorkspaceLimit !== $this->workspaceLimit || $this->readCredentialLimit !== $this->credentialLimit)
            ? ':read'
            : '';
        $wsLimit = $isRead ? $this->readWorkspaceLimit : $this->workspaceLimit;
        $credLimit = $isRead ? $this->readCredentialLimit : $this->credentialLimit;

        $scopes = [];
        if ($organizationPublicId !== '') {
            $scopes[] = ['type' => 'workspace', 'key' => 'workspace:' . $organizationPublicId . $poolSuffix, 'limit' => $wsLimit];
        }
        $scopes[] = ['type' => 'credential', 'key' => 'credential:' . $credentialId . $poolSuffix, 'limit' => $credLimit];

        // Deterministic ascending lock order prevents AB-BA deadlocks across concurrent requests.
        usort($scopes, static fn(array $a, array $b): int => strcmp($a['key'], $b['key']));

        $tool = $toolName !== '' ? mb_substr($toolName, 0, 128) : null;
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        $maxAttempts = 3;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $ownTransaction = !$this->pdo->inTransaction();
            try {
                if ($ownTransaction) {
                    $this->pdo->beginTransaction();
                }

            $upsertScopeSql = $driver === 'sqlite'
                ? 'INSERT OR IGNORE INTO mcp_concurrency_scopes (scope_key, updated_at) VALUES (:scope_key, :updated_at)'
                : 'INSERT IGNORE INTO mcp_concurrency_scopes (scope_key, updated_at) VALUES (:scope_key, :updated_at)';
            $lockScopeSql = $driver === 'sqlite'
                ? 'SELECT scope_key FROM mcp_concurrency_scopes WHERE scope_key = :scope_key'
                : 'SELECT scope_key FROM mcp_concurrency_scopes WHERE scope_key = :scope_key FOR UPDATE';

            $upsertScopeStmt = $this->pdo->prepare($upsertScopeSql);
            $lockScopeStmt = $this->pdo->prepare($lockScopeSql);
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM mcp_concurrency_leases WHERE scope_key = :scope_key AND expires_at > :now');
            $retryStmt = $this->pdo->prepare('SELECT MIN(expires_at) FROM mcp_concurrency_leases WHERE scope_key = :scope_key AND expires_at > :now');

            foreach ($scopes as $scope) {
                $upsertScopeStmt->execute([':scope_key' => $scope['key'], ':updated_at' => $now]);
                $lockScopeStmt->execute([':scope_key' => $scope['key']]);
                if ($lockScopeStmt->fetchColumn() === false) {
                    throw new \RuntimeException('CONCURRENCY_SCOPE_LOCK_FAILED');
                }
            }

            foreach ($scopes as $scope) {
                $countStmt->execute([':scope_key' => $scope['key'], ':now' => $now]);
                $inFlight = (int)$countStmt->fetchColumn();
                if ($inFlight >= $scope['limit']) {
                    $retryStmt->execute([':scope_key' => $scope['key'], ':now' => $now]);
                    $minExpires = $retryStmt->fetchColumn();
                    $retryAfter = 1;
                    if (is_string($minExpires) && $minExpires !== '') {
                        $minTs = strtotime($minExpires . ' UTC');
                        if ($minTs !== false) {
                            $retryAfter = max(1, min(30, $minTs - $nowTs));
                        }
                    }
                    // Add 10%-35% randomized jitter to prevent thundering-herd wakeups.
                    $jitterMs = random_int(100, 350);
                    $retryAfterMs = ($retryAfter * 1000) + (int)round($retryAfter * $jitterMs);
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
                            'retry_after_ms' => $retryAfterMs,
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

            // Probabilistic bounded cleanup keeps expired rows small without hot-path gap locks.
            if (random_int(1, self::PRUNE_CHANCE_DENOMINATOR) === 1) {
                $this->pruneExpired(self::PRUNE_BATCH_LIMIT);
            }

                return ['ok' => true, 'leases' => $leases];
            } catch (Throwable $e) {
                try {
                    if ($ownTransaction && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                } catch (Throwable) {
                }
                $msg = $e->getMessage();
                $code = (string)$e->getCode();
                $isTransientDeadlock = $ownTransaction && $attempt < $maxAttempts && (
                    $code === '40001'
                    || str_contains($msg, '1213')
                    || str_contains($msg, '1205')
                    || stripos($msg, 'Deadlock found') !== false
                    || stripos($msg, 'Lock wait timeout') !== false
                );
                if ($isTransientDeadlock) {
                    usleep(random_int(5000, 15000) * $attempt);
                    continue;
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

    public function pruneExpired(int $limit = 500): int
    {
        $limit = max(1, min(5000, $limit));
        $now = gmdate('Y-m-d H:i:s');
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('DELETE FROM mcp_concurrency_leases WHERE expires_at <= :now LIMIT ' . $limit);
                $stmt->execute([':now' => $now]);
                return $stmt->rowCount();
            }
            $stmt = $this->pdo->prepare(
                'DELETE FROM mcp_concurrency_leases WHERE id IN (
                    SELECT id FROM mcp_concurrency_leases WHERE expires_at <= :now LIMIT ' . $limit . '
                )'
            );
            $stmt->execute([':now' => $now]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }
}
