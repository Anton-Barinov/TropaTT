<?php
declare(strict_types=1);
namespace Api\System\Library\Service;
use PDO;
use Api\System\Library\Support\Ulid;

/** Reserves spend before I/O. No provider call runs inside a database transaction. */
final class AiChatBudgetService
{
    public function __construct(private readonly PDO $pdo, private readonly SettingService $settings) {}

    /** Budgets follow the human user across chats and workspaces, including root. */
    public function acquire(array $actor, string $runId, int $maxOutputTokens, int $inputTokens = 0): array
    {
        $userId = (int)($actor['id'] ?? 0);
        if ($userId < 1 || $runId === '' || strlen($runId) > 64 || $maxOutputTokens < 1 || $maxOutputTokens > 16384 || $inputTokens < 0 || $inputTokens > 131072) {
            return ['ok' => false, 'code' => 'AI_BUDGET_INVALID_REQUEST'];
        }
        // Do not take ownership of an enclosing transaction or silently bypass missing schema.
        if ($this->pdo->inTransaction()) return ['ok' => false, 'code' => 'AI_BUDGET_UNAVAILABLE', 'retry_after' => 5];
        try {
            $minuteLimit = $this->integer('max_requests_per_minute', 60, 1, 120);
            $dayLimit = $this->integer('max_requests_per_day', 2000, 1, 10000);
            $concurrency = $this->integer('max_concurrent_interactive_requests', 2, 1, 4);
            // A million tokens is a low operational ceiling for current low-cost
            // providers. Keep both controls configurable, with a large token ceiling
            // and a conservative output-token cost estimate as the spend guard.
            $tokenLimit = $this->integer('max_tokens_per_day', 100000000, 100, 1000000000);
            $usdLimit = $this->number('max_cost_per_day_usd', 100.0, 0.01, 100000.0);
            $price = $this->number('cost_per_1k_tokens_usd', 0.0012, 0.0001, 1000.0);
            $tokenLimit = min($tokenLimit, (int)floor($usdLimit * 1000 / $price));
            $tokens = $inputTokens + $maxOutputTokens;
            $now = gmdate('Y-m-d H:i:s');
            $this->pdo->beginTransaction();
            $mysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            // Global row serializes reservation creation; actor row also serializes reconciliation.
            foreach ([0, $userId] as $lockId) {
                $insert = $this->pdo->prepare(($mysql ? 'INSERT IGNORE' : 'INSERT OR IGNORE') . ' INTO ai_chat_budget_locks (user_id) VALUES (:uid)');
                $insert->execute(['uid' => $lockId]);
                $lock = $this->pdo->prepare('SELECT user_id FROM ai_chat_budget_locks WHERE user_id = :uid' . ($mysql ? ' FOR UPDATE' : ''));
                $lock->execute(['uid' => $lockId]);
            }
            $query = $this->pdo->prepare("SELECT COUNT(*) AS requests, COALESCE(SUM(charged_tokens),0) AS tokens,
                COALESCE(SUM(CASE WHEN created_at >= :minute THEN 1 ELSE 0 END),0) AS minute_requests,
                COALESCE(SUM(CASE WHEN status = 'active' AND expires_at > :now THEN 1 ELSE 0 END),0) AS active
                FROM ai_chat_budget_reservations WHERE user_id = :uid AND created_at >= :day");
            $minuteStart = gmdate('Y-m-d H:i:s', time()-60);
            $dayStart = gmdate('Y-m-d H:i:s', time()-86400);
            $query->execute(['minute' => $minuteStart, 'now' => $now, 'uid' => $userId, 'day' => $dayStart]);
            $usage = $query->fetch(PDO::FETCH_ASSOC);
            $code = null; $retry = 60;
            $minuteLimited = (int)$usage['minute_requests'] >= $minuteLimit;
            $dayLimited = (int)$usage['requests'] >= $dayLimit;
            if ($minuteLimited || $dayLimited) {
                $code = 'AI_RATE_LIMITED';
                $retry = 1;
                if ($minuteLimited) $retry = max($retry, $this->requestRetry($userId, 60, (int)$usage['minute_requests'], $minuteLimit));
                if ($dayLimited) $retry = max($retry, $this->requestRetry($userId, 86400, (int)$usage['requests'], $dayLimit));
            }
            elseif ((int)$usage['tokens'] + $tokens > $tokenLimit) {
                $code = 'AI_COST_LIMIT_EXCEEDED';
                $retry = $this->tokenBudgetRetry($userId, $tokens, $tokenLimit, (int)$usage['tokens']);
            }
            elseif ((int)$usage['active'] >= $concurrency) {
                $code = 'AI_BUSY';
                $retry = $this->nextActiveExpiry($userId, $now);
            }
            $site = $this->pdo->prepare("SELECT COUNT(*) FROM ai_chat_budget_reservations WHERE status = 'active' AND expires_at > :now");
            $site->execute(['now' => $now]);
            if ($code === null && (int)$site->fetchColumn() >= 16) { $code = 'AI_BUSY'; $retry = $this->nextActiveExpiry(null, $now); }
            if ($code !== null) { $this->pdo->rollBack(); return ['ok' => false, 'code' => $code, 'retry_after' => $retry]; }
            $publicId = Ulid::generate('aibr');
            $insert = $this->pdo->prepare("INSERT INTO ai_chat_budget_reservations (public_id,user_id,run_public_id,reserved_tokens,charged_tokens,status,created_at,expires_at) VALUES (:pid,:uid,:run,:reserved,:charged,'active',:now,:expires)");
            $insert->execute(['pid'=>$publicId,'uid'=>$userId,'run'=>$runId,'reserved'=>$tokens,'charged'=>$tokens,'now'=>$now,'expires'=>gmdate('Y-m-d H:i:s',time()+900)]);
            $this->pdo->commit();
            return ['ok' => true, 'reservation_id' => $publicId];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            return ['ok' => false, 'code' => 'AI_BUDGET_UNAVAILABLE', 'retry_after' => 5];
        }
    }

    /** Each attempt reconciles once. Unknown/error usage never refunds the reservation. */
    public function finish(string $reservationId, ?array $completion = null): void
    {
        $tokens = max(0, (int)($completion['total_tokens'] ?? 0), (int)($completion['request_tokens'] ?? 0) + (int)($completion['response_tokens'] ?? 0));
        $known = !empty($completion['ok']) && array_key_exists('request_tokens', $completion ?? [])
            && array_key_exists('response_tokens', $completion ?? []) && (int)$completion['request_tokens'] > 0
            && (int)$completion['response_tokens'] >= 0;
        // One atomic UPDATE reconciles the active attempt. Later calls may increase,
        // but never lower, a finalized charge; simultaneous acquire sees either value.
        $stmt = $this->pdo->prepare("UPDATE ai_chat_budget_reservations SET charged_tokens = CASE
            WHEN status = 'active' AND :known = 'yes' THEN :actual
            WHEN charged_tokens > :t1 THEN charged_tokens ELSE :t2 END,
            status = 'finished', finished_at = :now WHERE public_id = :pid");
        $stmt->execute(['known'=>$known ? 'yes' : 'no','actual'=>$tokens,'t1'=>$tokens,'t2'=>$tokens,'now'=>gmdate('Y-m-d H:i:s'),'pid'=>$reservationId]);
    }

    /** Standard cron can invoke this; expiration also stops stale concurrency immediately. */
    public function cleanupStale(int $limit = 100): int
    {
        $limit = max(1,min(500,$limit));
        $stmt = $this->pdo->prepare("SELECT public_id FROM ai_chat_budget_reservations WHERE status = 'active' AND expires_at <= :now ORDER BY expires_at LIMIT {$limit}");
        $stmt->execute(['now'=>gmdate('Y-m-d H:i:s')]);
        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) { $this->finish((string)$id); ++$count; }
        // Keep enough history for rolling 24-hour budgets; delete only a bounded old batch.
        $old = $this->pdo->prepare("SELECT public_id FROM ai_chat_budget_reservations WHERE status = 'finished' AND created_at < :before ORDER BY created_at LIMIT {$limit}");
        $old->execute(['before'=>gmdate('Y-m-d H:i:s',time()-172800)]);
        $delete = $this->pdo->prepare('DELETE FROM ai_chat_budget_reservations WHERE public_id = :pid');
        foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $id) $delete->execute(['pid'=>$id]);
        return $count;
    }
    private function integer(string $name,int $default,int $min,int $max): int { return (int)$this->number($name,$default,$min,$max); }
    private function number(string $name,float $default,float $min,float $max): float
    {
        $value = $this->settings->get('ai_limits',$name)['value'] ?? $default;
        return max($min,min($max,is_numeric($value) && is_finite((float)$value) ? (float)$value : $default));
    }

    private function retryAt(string $createdAt, int $windowSeconds): int
    {
        $created = strtotime($createdAt . ' UTC');
        return $created === false ? $windowSeconds : max(1, $created + $windowSeconds - time());
    }

    private function requestRetry(int $userId, int $windowSeconds, int $requestCount, int $limit): int
    {
        $neededToExpire = max(1, $requestCount - $limit + 1);
        $stmt = $this->pdo->prepare('SELECT created_at FROM ai_chat_budget_reservations
            WHERE user_id = :uid AND created_at >= :window_start ORDER BY created_at ASC LIMIT :needed');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':window_start', gmdate('Y-m-d H:i:s', time()-$windowSeconds));
        $stmt->bindValue(':needed', $neededToExpire, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $createdAt = $rows === [] ? '' : (string)$rows[array_key_last($rows)];
        return $this->retryAt($createdAt, $windowSeconds);
    }

    private function tokenBudgetRetry(int $userId, int $requestTokens, int $tokenLimit, int $chargedTokens): int
    {
        $stmt = $this->pdo->prepare("SELECT created_at, charged_tokens FROM ai_chat_budget_reservations
            WHERE user_id = :uid AND created_at >= :day ORDER BY created_at ASC");
        $stmt->execute(['uid' => $userId, 'day' => gmdate('Y-m-d H:i:s', time()-86400)]);
        $needed = max(0, $chargedTokens + $requestTokens - $tokenLimit);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $released = 0;
        foreach ($rows as $row) {
            $released += max(0, (int)$row['charged_tokens']);
            if ($released >= $needed) return $this->retryAt((string)$row['created_at'], 86400);
        }
        return 86400;
    }

    private function nextActiveExpiry(?int $userId, string $now): int
    {
        $sql = "SELECT MIN(expires_at) FROM ai_chat_budget_reservations WHERE status = 'active' AND expires_at > :now";
        $params = ['now' => $now];
        if ($userId !== null) { $sql .= ' AND user_id = :uid'; $params['uid'] = $userId; }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $expires = strtotime((string)$stmt->fetchColumn() . ' UTC');
        return $expires === false ? 5 : max(1, $expires - time());
    }
}
