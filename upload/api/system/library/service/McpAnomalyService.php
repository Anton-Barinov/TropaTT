<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Threshold-based anomaly detection over the MCP action ledger. Evaluated from
 * the periodic cron tick: high error rate or bursts of rate/concurrency
 * denials open an incident notification for administrators, repeat alerts are
 * suppressed for a cooldown window, and recovery is reported once.
 */
final class McpAnomalyService
{
    public const STATE_SCOPE = 'system';
    public const STATE_NAME = 'mcp.anomaly_state';

    public function __construct(
        private readonly McpLedgerService $ledger,
        private readonly PDO $pdo
    ) {
    }

    /** @return array{enabled:bool,window_minutes:int,min_calls:int,error_rate:float,rate_limited:int,concurrency_limited:int,cooldown_minutes:int} */
    public function thresholds(): array
    {
        return [
            'enabled' => $this->envFlag('CRM_MCP_ALERTS_ENABLED', true),
            'window_minutes' => max(1, min(60, $this->envInt('CRM_MCP_ALERT_WINDOW_MINUTES', 5))),
            'min_calls' => max(1, min(100000, $this->envInt('CRM_MCP_ALERT_MIN_CALLS', 20))),
            'error_rate' => max(0.0, min(1.0, $this->envFloat('CRM_MCP_ALERT_ERROR_RATE', 0.25))),
            'rate_limited' => max(1, min(100000, $this->envInt('CRM_MCP_ALERT_RATE_LIMITED', 20))),
            'concurrency_limited' => max(1, min(100000, $this->envInt('CRM_MCP_ALERT_CONCURRENCY_LIMITED', 10))),
            'cooldown_minutes' => max(1, min(1440, $this->envInt('CRM_MCP_ALERT_COOLDOWN_MINUTES', 30))),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function evaluate(?int $nowTs = null): array
    {
        $nowTs = $nowTs ?? time();
        $thresholds = $this->thresholds();
        $state = $this->loadState();
        if (!$thresholds['enabled']) {
            return [
                'evaluated' => false,
                'kind' => 'disabled',
                'should_notify' => false,
                'reasons' => [],
                'metrics' => [],
                'thresholds' => $thresholds,
                'notification' => null,
                'state' => $state,
            ];
        }

        $metrics = $this->ledger->metricsWindow($thresholds['window_minutes'] * 60);
        if (!($metrics['table_exists'] ?? false)) {
            return [
                'evaluated' => false,
                'kind' => 'unavailable',
                'should_notify' => false,
                'reasons' => [],
                'metrics' => $metrics,
                'thresholds' => $thresholds,
                'notification' => null,
                'state' => $state,
            ];
        }

        $calls = (int)($metrics['calls'] ?? 0);
        $errors = (int)($metrics['errors'] ?? 0);
        $errorRate = (float)($metrics['error_rate'] ?? 0.0);
        $rateLimited = (int)($metrics['rate_limited'] ?? 0);
        $concurrencyLimited = (int)($metrics['concurrency_limited'] ?? 0);

        $reasons = [];
        if ($calls >= $thresholds['min_calls'] && $errorRate >= $thresholds['error_rate'] && $errorRate > 0.0) {
            $reasons[] = 'high_error_rate';
        }
        if ($rateLimited >= $thresholds['rate_limited']) {
            $reasons[] = 'rate_limited_burst';
        }
        if ($concurrencyLimited >= $thresholds['concurrency_limited']) {
            $reasons[] = 'concurrency_limited_burst';
        }

        $wasActive = !empty($state['active']);
        if ($reasons === []) {
            if ($wasActive) {
                $previousReasons = is_array($state['reasons'] ?? null) ? array_values($state['reasons']) : [];
                $state['active'] = false;
                $state['last_recovery_at'] = $nowTs;
                $state['reasons'] = [];
                $this->saveState($state, $nowTs);
                $notification = $this->buildNotification('recovered', $reasons, $metrics, $thresholds, $previousReasons);
                return [
                    'evaluated' => true,
                    'kind' => 'recovered',
                    'should_notify' => true,
                    'reasons' => [],
                    'metrics' => $metrics,
                    'thresholds' => $thresholds,
                    'notification' => $notification,
                    'state' => $state,
                ];
            }
            return [
                'evaluated' => true,
                'kind' => 'ok',
                'should_notify' => false,
                'reasons' => [],
                'metrics' => $metrics,
                'thresholds' => $thresholds,
                'notification' => null,
                'state' => $state,
            ];
        }

        $cooldownSeconds = $thresholds['cooldown_minutes'] * 60;
        $lastAlertAt = (int)($state['last_alert_at'] ?? 0);
        if ($wasActive && ($nowTs - $lastAlertAt) < $cooldownSeconds) {
            return [
                'evaluated' => true,
                'kind' => 'suppressed',
                'should_notify' => false,
                'reasons' => $reasons,
                'metrics' => $metrics,
                'thresholds' => $thresholds,
                'notification' => null,
                'state' => $state,
            ];
        }

        $state['active'] = true;
        $state['last_alert_at'] = $nowTs;
        $state['reasons'] = $reasons;
        $this->saveState($state, $nowTs);
        $notification = $this->buildNotification('incident', $reasons, $metrics, $thresholds, []);
        return [
            'evaluated' => true,
            'kind' => 'incident',
            'should_notify' => true,
            'reasons' => $reasons,
            'metrics' => $metrics,
            'thresholds' => $thresholds,
            'notification' => $notification,
            'state' => $state,
        ];
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        return [
            'thresholds' => $this->thresholds(),
            'state' => $this->loadState(),
        ];
    }

    /**
     * @param list<string> $reasons
     * @param array<string,mixed> $metrics
     * @param array<string,mixed> $thresholds
     * @param list<string> $previousReasons
     * @return array<string,mixed>
     */
    private function buildNotification(string $kind, array $reasons, array $metrics, array $thresholds, array $previousReasons): array
    {
        $summary = sprintf(
            'window=%d min, calls=%d, errors=%d (%.1f%%), rate_limited=%d, concurrency_limited=%d',
            $thresholds['window_minutes'],
            (int)($metrics['calls'] ?? 0),
            (int)($metrics['errors'] ?? 0),
            ((float)($metrics['error_rate'] ?? 0.0)) * 100,
            (int)($metrics['rate_limited'] ?? 0),
            (int)($metrics['concurrency_limited'] ?? 0)
        );
        $stats = [
            'window_minutes' => $thresholds['window_minutes'],
            'calls' => (int)($metrics['calls'] ?? 0),
            'errors' => (int)($metrics['errors'] ?? 0),
            'error_rate' => (float)($metrics['error_rate'] ?? 0.0),
            'rate_limited' => (int)($metrics['rate_limited'] ?? 0),
            'concurrency_limited' => (int)($metrics['concurrency_limited'] ?? 0),
            'thresholds' => $thresholds,
            'generated_at' => gmdate('c'),
        ];
        if ($kind === 'recovered') {
            return [
                'category' => 'system',
                'title' => 'MCP activity recovered',
                'body' => 'MCP anomaly cleared (' . $summary . '). Previous reasons: '
                    . (implode(', ', $previousReasons) !== '' ? implode(', ', $previousReasons) : 'none') . '.',
                'entity_type' => 'mcp_anomaly',
                'entity_public_id' => 'mcp',
                'action_code' => 'mcp_anomaly_recovered',
                'payload' => $stats + ['previous_reasons' => $previousReasons],
            ];
        }
        return [
            'category' => 'system',
            'title' => 'MCP activity anomaly detected',
            'body' => 'MCP anomaly detected (' . $summary . '). Reasons: ' . implode(', ', $reasons) . '.',
            'entity_type' => 'mcp_anomaly',
            'entity_public_id' => 'mcp',
            'action_code' => 'mcp_anomaly_incident',
            'payload' => $stats + ['reasons' => $reasons],
        ];
    }

    /** @return array<string,mixed> */
    private function loadState(): array
    {
        $default = ['active' => false, 'last_alert_at' => 0, 'last_recovery_at' => 0, 'reasons' => []];
        try {
            $stmt = $this->pdo->prepare('SELECT value FROM settings WHERE scope = :scope AND name = :name LIMIT 1');
            $stmt->execute([':scope' => self::STATE_SCOPE, ':name' => self::STATE_NAME]);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return [
                        'active' => !empty($decoded['active']),
                        'last_alert_at' => (int)($decoded['last_alert_at'] ?? 0),
                        'last_recovery_at' => (int)($decoded['last_recovery_at'] ?? 0),
                        'reasons' => is_array($decoded['reasons'] ?? null) ? array_values(array_map('strval', $decoded['reasons'])) : [],
                    ];
                }
            }
        } catch (Throwable) {
        }
        return $default;
    }

    /** @param array<string,mixed> $state */
    private function saveState(array $state, int $nowTs): void
    {
        $payload = [
            'active' => !empty($state['active']),
            'last_alert_at' => (int)($state['last_alert_at'] ?? 0),
            'last_recovery_at' => (int)($state['last_recovery_at'] ?? 0),
            'reasons' => is_array($state['reasons'] ?? null) ? array_values(array_map('strval', $state['reasons'])) : [],
            'updated_at' => $nowTs,
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s', $nowTs);
        try {
            $select = $this->pdo->prepare('SELECT id FROM settings WHERE scope = :scope AND name = :name LIMIT 1');
            $select->execute([':scope' => self::STATE_SCOPE, ':name' => self::STATE_NAME]);
            $id = $select->fetchColumn();
            if ($id !== false && $id !== null) {
                $update = $this->pdo->prepare('UPDATE settings SET value = :value, updated_at = :updated_at WHERE id = :id');
                $update->execute([':value' => $json, ':updated_at' => $now, ':id' => (int)$id]);
                return;
            }
            $insert = $this->pdo->prepare(
                'INSERT INTO settings (public_id, scope, name, value, created_at, updated_at)
                 VALUES (:public_id, :scope, :name, :value, :created_at, :updated_at)'
            );
            $insert->execute([
                ':public_id' => 'set_' . bin2hex(random_bytes(12)),
                ':scope' => self::STATE_SCOPE,
                ':name' => self::STATE_NAME,
                ':value' => $json,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        } catch (Throwable) {
            // Alert state persistence is best-effort; evaluation still returns a decision.
        }
    }

    private function envInt(string $name, int $default): int
    {
        $raw = getenv($name);
        if ($raw === false || trim((string)$raw) === '' || !is_numeric(trim((string)$raw))) {
            return $default;
        }
        return (int)$raw;
    }

    private function envFloat(string $name, float $default): float
    {
        $raw = getenv($name);
        if ($raw === false || trim((string)$raw) === '' || !is_numeric(trim((string)$raw))) {
            return $default;
        }
        return (float)$raw;
    }

    private function envFlag(string $name, bool $default): bool
    {
        $raw = getenv($name);
        if ($raw === false || trim((string)$raw) === '') {
            return $default;
        }
        return !in_array(strtolower(trim((string)$raw)), ['0', 'false', 'off', 'no'], true);
    }
}
