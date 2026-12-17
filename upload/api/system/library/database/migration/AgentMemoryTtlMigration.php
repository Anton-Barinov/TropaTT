<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Database\IndexHelper;
use PDO;

/**
 * Add optional TTL (expires_at) to agent_memory so stale agent notes can be
 * hidden immediately and purged later without cross-workspace leakage.
 */
final class AgentMemoryTtlMigration implements MigrationInterface
{
    public function key(): string
    {
        return '20261217_000005_agent_memory_ttl';
    }

    public function description(): string
    {
        return 'Add expires_at TTL column and index to agent_memory';
    }

    public function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            IndexHelper::addColumnIfNotExists($pdo, 'agent_memory', 'expires_at', 'DATETIME NULL DEFAULT NULL', 'mysql');
            if (!IndexHelper::columnExists($pdo, 'mysql', 'agent_memory', 'expires_at')) {
                throw new \RuntimeException('Unable to add agent_memory.expires_at');
            }
            IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_expires', 'expires_at', false, 'mysql');
            return;
        }
        if ($driver === 'sqlite') {
            IndexHelper::addColumnIfNotExists($pdo, 'agent_memory', 'expires_at', 'TEXT NULL', 'sqlite');
            if (!IndexHelper::columnExists($pdo, 'sqlite', 'agent_memory', 'expires_at')) {
                throw new \RuntimeException('Unable to add agent_memory.expires_at');
            }
            IndexHelper::createIndexIfNotExists($pdo, 'agent_memory', 'idx_agent_memory_expires', 'expires_at', false, 'sqlite');
            return;
        }

        throw new \RuntimeException('Agent memory TTL migration supports MySQL and SQLite');
    }
}
