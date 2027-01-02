<?php
declare(strict_types=1);

namespace Api\System\Library\Security;

use PDO;
use Api\System\Library\Database\IndexHelper;
use Api\System\Library\Support\AppLog;

final class DatabaseRateLimiter implements RateLimiterInterface
{
    private readonly string $driver;
    private bool $schemaReady = false;
    private ?bool $hasLegacyAttemptsColumn = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly int $windowSeconds,
        private readonly int $maxAttempts,
        private readonly int $lockSeconds
    ) {
        $this->driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /**
     * The storage table uses VARCHAR(64). Hash longer caller keys so a long
     * identifier (tool name, workspace hash, login/IPv6) cannot overflow the
     * column and silently disable counting.
     */
    private function storageKey(string $key): string
    {
        return strlen($key) <= 64 ? $key : hash('sha256', $key);
    }

    public function check(string $key): array
    {
        if (!$this->ensureSchema()) {
            return ['blocked' => true, 'retry_after' => 5];
        }
        $key = $this->storageKey($key);

        try {
            $row = $this->fetch($key);
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::check] ' . $e->getMessage());
            return ['blocked' => true, 'retry_after' => 5];
        }
        $now = time();

        if ($row === null) {
            return ['blocked' => false, 'retry_after' => 0];
        }

        $blockedUntil = (int)$row['blocked_until'];
        if ($blockedUntil > $now) {
            return ['blocked' => true, 'retry_after' => max(1, $blockedUntil - $now)];
        }

        $attemptsCount = $this->getAttemptsCount($row, $now);
        if ($attemptsCount >= $this->maxAttempts) {
            return ['blocked' => true, 'retry_after' => max(1, ($now + $this->lockSeconds) - $now)];
        }

        return ['blocked' => false, 'retry_after' => 0];
    }

    public function hit(string $key): array
    {
        if (!$this->ensureSchema()) {
            // Fail-closed: if schema is not ready, block with minimal retry
            return ['blocked' => true, 'retry_after' => 5];
        }
        $key = $this->storageKey($key);

        // Lazy garbage collection: on ~1% of writes, delete rows that haven't
        // been updated in over an hour (safely beyond any lock period).
        if (random_int(1, 100) === 1) {
            $this->collectGarbage();
        }

        $now = time();
        $windowStart = $now - ($now % $this->windowSeconds);

        try {
            if ($this->driver === 'mysql') {
                return $this->hitMysql($key, $now, $windowStart);
            }

            return $this->hitGeneric($key, $now, $windowStart);
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::hit] ' . $e->getMessage());
            // A storage failure must never disable brute-force protection.
            // This limiter guards authentication and other sensitive routes;
            // fail closed with a short retry so shared-hosted installations do
            // not need an external cache/limiter service.
            return ['blocked' => true, 'retry_after' => 5];
        }
    }

    private function hitMysql(string $key, int $now, int $windowStart): array
    {
        // Fast path: a brand-new key. The INSERT runs in autocommit, OUTSIDE
        // any transaction. This is what avoids the classic lock-upgrade
        // deadlock: previously tryInsert() ran INSIDE the transaction, so a
        // duplicate-key failure held a shared lock on the existing row and the
        // following SELECT ... FOR UPDATE tried to upgrade it to exclusive —
        // two parallel requests then deadlocked (MySQL 1213), which is exactly
        // the parallel-AJAX burst the limiter guards. In autocommit the
        // statement releases its locks immediately whether it succeeds or
        // hits the duplicate.
        if ($this->tryInsert($key, $windowStart)) {
            return ['blocked' => false, 'retry_after' => 0];
        }

        // Existing row: take the row lock and update within a transaction.
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }

        try {
            $row = $this->fetchForUpdate($key);
            if ($row === null) {
                $this->pdo->commit();
                return ['blocked' => false, 'retry_after' => 0];
            }

            $blockedUntil = (int)$row['blocked_until'];
            if ($blockedUntil > $now) {
                $this->pdo->commit();
                return ['blocked' => true, 'retry_after' => max(1, $blockedUntil - $now)];
            }

            $rowWindowStart = (int)$row['window_start'];
            if ($rowWindowStart < $windowStart) {
                $newBlocked = 0;
                $stmt = $this->pdo->prepare(
                    'UPDATE rate_limits SET attempts_count = 1, window_start = :ws, blocked_until = :bu, updated_at = NOW() WHERE `key` = :k'
                );
                $stmt->execute([':ws' => $windowStart, ':bu' => $newBlocked, ':k' => $key]);
                $this->pdo->commit();
                return ['blocked' => false, 'retry_after' => 0];
            }

            $newCount = (int)$row['attempts_count'] + 1;
            $newBlocked = 0;
            if ($newCount >= $this->maxAttempts) {
                $newBlocked = $now + $this->lockSeconds;
            }

            $stmt = $this->pdo->prepare(
                'UPDATE rate_limits SET attempts_count = :cnt, blocked_until = :bu, updated_at = NOW() WHERE `key` = :k'
            );
            $stmt->execute([':cnt' => $newCount, ':bu' => $newBlocked, ':k' => $key]);
            $this->pdo->commit();

            if ($newBlocked > $now) {
                return ['blocked' => true, 'retry_after' => max(1, $newBlocked - $now)];
            }

            return ['blocked' => false, 'retry_after' => 0];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function hitGeneric(string $key, int $now, int $windowStart): array
    {
        $this->pdo->beginTransaction();
        try {
            $row = $this->fetchForUpdate($key);

            if ($row === null) {
                $this->insertFirstAttempt($key, $windowStart, "datetime('now')");
                $this->pdo->commit();
                return ['blocked' => false, 'retry_after' => 0];
            }

            $blockedUntil = (int)$row['blocked_until'];
            if ($blockedUntil > $now) {
                $this->pdo->commit();
                return ['blocked' => true, 'retry_after' => max(1, $blockedUntil - $now)];
            }

            $rowWindowStart = (int)$row['window_start'];
            if ($rowWindowStart < $windowStart) {
                $stmt = $this->pdo->prepare(
                    'UPDATE rate_limits SET attempts_count = 1, window_start = ?, blocked_until = 0, updated_at = datetime(\'now\') WHERE `key` = ?'
                );
                $stmt->execute([$windowStart, $key]);
                $this->pdo->commit();
                return ['blocked' => false, 'retry_after' => 0];
            }

            $newCount = (int)$row['attempts_count'] + 1;
            $newBlocked = 0;
            if ($newCount >= $this->maxAttempts) {
                $newBlocked = $now + $this->lockSeconds;
            }

            $stmt = $this->pdo->prepare(
                'UPDATE rate_limits SET attempts_count = ?, blocked_until = ?, updated_at = datetime(\'now\') WHERE `key` = ?'
            );
            $stmt->execute([$newCount, $newBlocked, $key]);
            $this->pdo->commit();

            if ($newBlocked > $now) {
                return ['blocked' => true, 'retry_after' => max(1, $newBlocked - $now)];
            }

            return ['blocked' => false, 'retry_after' => 0];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function clear(string $key): void
    {
        if (!$this->ensureSchema()) {
            return;
        }

        $stmt = $this->pdo->prepare('DELETE FROM rate_limits WHERE `key` = ?');
        $stmt->execute([$this->storageKey($key)]);
    }

    private function tryInsert(string $key, int $windowStart): bool
    {
        try {
            $this->insertFirstAttempt($key, $windowStart, 'NOW()');
            return true;
        } catch (\PDOException $e) {
            // A duplicate-key violation (SQLSTATE 23000, MySQL error 1062) is the
            // EXPECTED outcome when two concurrent requests race to insert the
            // same key: the loser proceeds to the SELECT ... FOR UPDATE path to
            // update the row the winner inserted. This is not an error and must
            // not be logged - the dashboard and other pages fire parallel AJAX
            // requests that share the same IP-based key.
            if ((string)$e->getCode() === '23000' && (int)($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }
            // Real storage errors must fail closed (hit() catches and blocks),
            // not look like "row missing" and turn the limiter into allow-all.
            AppLog::error('[DatabaseRateLimiter::tryInsert] ' . $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::tryInsert] ' . $e->getMessage());
            throw $e;
        }
    }

    private function insertFirstAttempt(string $key, int $windowStart, string $currentTimeSql): void
    {
        if ($this->hasLegacyAttemptsColumn()) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO rate_limits (`key`, attempts, attempts_count, window_start, blocked_until, updated_at)'
                . ' VALUES (?, ?, 1, ?, 0, ' . $currentTimeSql . ')'
            );
            $stmt->execute([$key, '[]', $windowStart]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO rate_limits (`key`, attempts_count, window_start, blocked_until, updated_at)'
            . ' VALUES (?, 1, ?, 0, ' . $currentTimeSql . ')'
        );
        $stmt->execute([$key, $windowStart]);
    }

    private function fetch(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT `key`, attempts_count, window_start, blocked_until FROM rate_limits WHERE `key` = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    private function fetchForUpdate(string $key): ?array
    {
        $attempt = 0;
        while (true) {
            try {
                if ($this->driver === 'mysql') {
                    $stmt = $this->pdo->prepare('SELECT `key`, attempts_count, window_start, blocked_until FROM rate_limits WHERE `key` = ? FOR UPDATE');
                } else {
                    $stmt = $this->pdo->prepare('SELECT `key`, attempts_count, window_start, blocked_until FROM rate_limits WHERE `key` = ?');
                }
                $stmt->execute([$key]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row !== false ? $row : null;
            } catch (\Throwable $e) {
                // A deadlock (or lock-wait timeout) is a transient concurrency
                // condition under parallel AJAX/MCP bursts: InnoDB has already
                // rolled the whole transaction back. Retrying the statement once
                // in a *new* transaction keeps the caller's commit() valid;
                // returning null here instead made hit() believe the row was
                // missing and skip the counter update (the limiter silently
                // stopped counting exactly when the load was highest).
                if ($attempt === 0 && $this->isRetryableLockError($e)) {
                    $attempt++;
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    $this->pdo->beginTransaction();
                    AppLog::warning('[DatabaseRateLimiter::fetchForUpdate] retrying after lock error', [
                        'error' => $e->getMessage(),
                    ]);
                    usleep(20000);
                    continue;
                }

                AppLog::error('[DatabaseRateLimiter::fetchForUpdate] SELECT failed: ' . $e->getMessage());
                throw $e;
            }
        }
    }

    /** MySQL deadlock (1213/40001) and lock-wait timeout (1205/41000) are retryable. */
    private function isRetryableLockError(\Throwable $e): bool
    {
        if ($this->driver !== 'mysql' || !$e instanceof \PDOException) {
            return false;
        }
        $driverCode = (int)($e->errorInfo[1] ?? 0);
        $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
        return in_array($driverCode, [1213, 1205], true) || in_array($sqlState, ['40001', '41000'], true);
    }

    private function getAttemptsCount(array $row, int $now): int
    {
        $rowWindowStart = (int)($row['window_start'] ?? 0);
        if ($rowWindowStart === 0 || ($now - $rowWindowStart) > $this->windowSeconds) {
            return 0;
        }
        return (int)($row['attempts_count'] ?? 0);
    }

    private static bool $mysqlSchemaVerified = false;

    private function ensureSchema(): bool
    {
        if ($this->schemaReady || ($this->driver === 'mysql' && self::$mysqlSchemaVerified)) {
            $this->schemaReady = true;
            return true;
        }

        try {
            // This limiter is instantiated for every rate-limited request.
            // `CREATE TABLE IF NOT EXISTS` takes metadata locks in MySQL even
            // when the table already exists, which serialises otherwise
            // independent requests during concurrent logins and page loads.
            // Probe the lightweight schema first; run DDL only for a new or
            // legacy installation that genuinely needs an upgrade.
            if ($this->hasExpectedColumns()) {
                $this->schemaReady = true;
                if ($this->driver === 'mysql') {
                    self::$mysqlSchemaVerified = true;
                }
                return true;
            }

            $this->migrateSchema();
            $this->schemaReady = true;
            if ($this->driver === 'mysql') {
                self::$mysqlSchemaVerified = true;
            }
            return true;
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::ensureSchema] ' . $e->getMessage());
            return false;
        }
    }

    private function migrateSchema(): void
    {
        if ($this->driver === 'mysql') {
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
                `key` VARCHAR(64) NOT NULL,
                attempts_count INT NOT NULL DEFAULT 0,
                window_start INT NOT NULL DEFAULT 0,
                blocked_until INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`key`),
                INDEX idx_updated_at (updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } else {
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
                `key` VARCHAR(64) NOT NULL,
                attempts_count INTEGER NOT NULL DEFAULT 0,
                window_start INTEGER NOT NULL DEFAULT 0,
                blocked_until INTEGER NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`key`)
            )');
            IndexHelper::createIndexIfNotExists($this->pdo, 'rate_limits', 'idx_updated_at', 'updated_at');
        }

        $this->ensureNewColumns();
    }

    private function ensureNewColumns(): void
    {
        if ($this->hasExpectedColumns()) {
            return;
        }

        try {
            if ($this->driver === 'mysql') {
                $this->pdo->exec('ALTER TABLE rate_limits ADD COLUMN attempts_count INT NOT NULL DEFAULT 0');
            } else {
                $this->pdo->exec('ALTER TABLE rate_limits ADD COLUMN attempts_count INTEGER NOT NULL DEFAULT 0');
            }
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::ensureNewColumns] schema check failed: ' . $e->getMessage());
            // The column may already have been added by a concurrent request.
        }

        try {
            if ($this->driver === 'mysql') {
                $this->pdo->exec('ALTER TABLE rate_limits ADD COLUMN window_start INT NOT NULL DEFAULT 0');
            } else {
                $this->pdo->exec('ALTER TABLE rate_limits ADD COLUMN window_start INTEGER NOT NULL DEFAULT 0');
            }
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::ensureNewColumns] schema check failed: ' . $e->getMessage());
            // The column may already have been added by a concurrent request.
        }

        if (!$this->hasExpectedColumns()) {
            throw new \RuntimeException('Rate limiter schema is incompatible');
        }
    }

    private function hasExpectedColumns(): bool
    {
        try {
            $this->pdo->query('SELECT `key`, attempts_count, window_start, blocked_until FROM rate_limits LIMIT 0');
            return true;
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::hasExpectedColumns] schema check failed: ' . $e->getMessage());
            return false;
        }
    }

    private function hasLegacyAttemptsColumn(): bool
    {
        if ($this->hasLegacyAttemptsColumn !== null) {
            return $this->hasLegacyAttemptsColumn;
        }

        try {
            $this->pdo->query('SELECT attempts FROM rate_limits LIMIT 0');
            $this->hasLegacyAttemptsColumn = true;
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::hasLegacyAttemptsColumn] legacy column check failed: ' . $e->getMessage());
            $this->hasLegacyAttemptsColumn = false;
        }

        return $this->hasLegacyAttemptsColumn;
    }

    private function collectGarbage(): void
    {
        try {
            if ($this->driver === 'mysql') {
                // Delete rows not updated in over 1 hour (safely beyond any lock window)
                $this->pdo->exec("DELETE FROM rate_limits WHERE updated_at < DATE_SUB(NOW(), INTERVAL 3600 SECOND) LIMIT 1000");
            } else {
                $this->pdo->exec("DELETE FROM rate_limits WHERE updated_at < datetime('now', '-3600 seconds')");
            }
        } catch (\Throwable $e) {
            AppLog::error('[DatabaseRateLimiter::collectGarbage] cleanup failed: ' . $e->getMessage());
            // Best-effort cleanup
        }
    }
}
