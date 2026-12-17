<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Agent\AgentMemoryRepository;
use Api\System\Library\Logger\JsonLogger;
use JsonException;

/**
 * Persistent agent memory, strictly isolated by workspace and owner.
 *
 * The table's unique identity is (organization_id, owner_user_id, scope,
 * key_name). Every read, search, overwrite and delete filters by the
 * authenticated actor's workspace and user id; possession of a scope/key is
 * never sufficient to access another principal's memory.
 */
final class AgentMemoryService
{
    private const MAX_SCOPE_LENGTH = 64;
    private const MAX_KEY_LENGTH = 190;
    private const MAX_VALUE_BYTES = 1048576;
    private const MAX_METADATA_BYTES = 65536;
    private const MAX_TTL_SECONDS = 2592000; // 30 days
    private const PURGE_PROBABILITY = 64;

    public function __construct(
        private readonly AgentMemoryRepository $repo,
        private readonly JsonLogger $logger,
        private readonly string $requestId,
    ) {
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get(int $organizationId, int $ownerUserId, string $scope, string $key): ?array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return null;
        }
        $normalizedScope = $this->normalizeScope($scope);
        $key = trim($key);
        if ($normalizedScope === null || !$this->isValidKey($key)) {
            return null;
        }

        $item = $this->repo->get($organizationId, $ownerUserId, $normalizedScope, $key);
        return $item !== null ? $this->formatMemory($item) : null;
    }

    /**
     * @param array<string,mixed>|null $metadata
     * @return array<string,mixed>
     */
    public function set(
        int $organizationId,
        int $ownerUserId,
        string $scope,
        string $key,
        mixed $value,
        ?array $metadata = null,
        ?string $entityType = null,
        ?string $entityPublicId = null,
        ?int $ttlSeconds = null
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'MEMORY_ACCESS_DENIED'];
        }
        $normalizedScope = $this->normalizeScope($scope);
        if ($normalizedScope === null) {
            return ['error' => 'INVALID_MEMORY_SCOPE'];
        }
        $key = trim($key);
        if (!$this->isValidKey($key)) {
            return ['error' => 'INVALID_MEMORY_KEY'];
        }

        if ($entityType !== null && trim($entityType) !== '') {
            $entityType = trim($entityType);
            if (strlen($entityType) > 64 || preg_match('/[\x00-\x1F\x7F]/', $entityType) === 1) {
                return ['error' => 'INVALID_MEMORY_ENTITY'];
            }
            $metadata ??= [];
            $metadata['entity_type'] = $entityType;
        }
        if ($entityPublicId !== null && trim($entityPublicId) !== '') {
            $entityPublicId = trim($entityPublicId);
            if (strlen($entityPublicId) > 64 || preg_match('/[\x00-\x1F\x7F]/', $entityPublicId) === 1) {
                return ['error' => 'INVALID_MEMORY_ENTITY'];
            }
            $metadata ??= [];
            $metadata['entity_public_id'] = $entityPublicId;
        }

        $valueType = 'string';
        $valueText = '';

        try {
            if (is_array($value) || is_object($value)) {
                $valueType = 'json';
                $valueText = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } elseif (is_bool($value)) {
                $valueType = 'bool';
                $valueText = $value ? '1' : '0';
            } elseif (is_int($value) || is_float($value)) {
                $valueType = 'number';
                $valueText = (string)$value;
            } else {
                $valueType = 'string';
                $valueText = (string)($value ?? '');
            }
        } catch (JsonException) {
            return ['error' => 'MEMORY_VALUE_NOT_ENCODABLE'];
        }

        if (strlen($valueText) > self::MAX_VALUE_BYTES) {
            return ['error' => 'MEMORY_VALUE_TOO_LARGE'];
        }
        if ($ttlSeconds !== null && ($ttlSeconds < 1 || $ttlSeconds > self::MAX_TTL_SECONDS)) {
            return ['error' => 'INVALID_MEMORY_TTL'];
        }
        $expiresAt = $ttlSeconds !== null ? gmdate('Y-m-d H:i:s', time() + $ttlSeconds) : null;
        if ($metadata !== null) {
            try {
                $metadataJsonProbe = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return ['error' => 'MEMORY_METADATA_NOT_ENCODABLE'];
            }
            if (strlen($metadataJsonProbe) > self::MAX_METADATA_BYTES) {
                return ['error' => 'MEMORY_METADATA_TOO_LARGE'];
            }
        }

        $item = $this->repo->set(
            $organizationId,
            $ownerUserId,
            $normalizedScope,
            $key,
            $valueText,
            $valueType,
            $metadata,
            $expiresAt
        );
        $this->logger->info('agent_memory_set', [
            'organization_id' => $organizationId,
            'scope' => $normalizedScope,
            'key' => $key,
            'actor_user_id' => $ownerUserId,
            'expires_at' => $expiresAt,
            'request_id' => $this->requestId,
        ]);
        if (random_int(1, self::PURGE_PROBABILITY) === 1) {
            try {
                $this->purgeExpired(100);
            } catch (\Throwable) {
                // Opportunistic cleanup must never fail a successful set.
            }
        }

        return ['memory' => $this->formatMemory($item)];
    }

    /**
     * @return array<string,mixed>
     */
    public function list(
        int $organizationId,
        int $ownerUserId,
        ?string $scope = null,
        ?string $prefix = null,
        int $limit = 50,
        int $offset = 0
    ): array {
        $normalizedScope = $scope !== null && trim($scope) !== '' ? $this->normalizeScope($scope) : null;
        if (($scope !== null && trim($scope) !== '' && $normalizedScope === null) || $organizationId <= 0 || $ownerUserId <= 0) {
            return ['items' => []];
        }
        if ($prefix !== null && strlen(trim($prefix)) > self::MAX_KEY_LENGTH) {
            return ['items' => []];
        }
        $items = $this->repo->list(
            $organizationId,
            $ownerUserId,
            $normalizedScope,
            $prefix !== null ? trim($prefix) : null,
            max(1, min(100, $limit)),
            max(0, $offset)
        );
        $formatted = array_map(function (array $item): array {
            $meta = !empty($item['metadata_json']) ? json_decode((string)$item['metadata_json'], true) : null;
            return [
                'public_id' => $item['public_id'],
                'scope' => $item['scope'],
                'key' => $item['key_name'],
                'value_type' => $item['value_type'],
                'metadata' => $meta,
                'expires_at' => $item['expires_at'] ?? null,
                'created_at' => $item['created_at'],
                'updated_at' => $item['updated_at'],
            ];
        }, $items);

        return ['items' => $formatted];
    }

    public function delete(int $organizationId, int $ownerUserId, string $scope, string $key): bool
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return false;
        }
        $normalizedScope = $this->normalizeScope($scope);
        $key = trim($key);
        if ($normalizedScope === null || !$this->isValidKey($key)) {
            return false;
        }

        $deleted = $this->repo->delete($organizationId, $ownerUserId, $normalizedScope, $key);
        if ($deleted) {
            $this->logger->info('agent_memory_deleted', [
                'organization_id' => $organizationId,
                'scope' => $normalizedScope,
                'key' => $key,
                'actor_user_id' => $ownerUserId,
                'request_id' => $this->requestId,
            ]);
        }

        return $deleted;
    }

    /**
     * Search within the caller's own memory only. `scope = all` fans out
     * across the caller's scopes, never across other users or workspaces.
     *
     * @return array<string,mixed>
     */
    public function search(
        int $organizationId,
        int $ownerUserId,
        ?string $query = null,
        ?string $scope = null,
        ?string $entityType = null,
        ?string $entityPublicId = null,
        int $limit = 50,
        int $offset = 0
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['items' => [], 'total' => 0];
        }
        $normalizedScope = null;
        if ($scope !== null && trim($scope) !== '' && strtolower(trim($scope)) !== 'all') {
            $normalizedScope = $this->normalizeScope($scope);
            if ($normalizedScope === null) {
                return ['items' => [], 'total' => 0];
            }
        }
        $items = $this->repo->search(
            $organizationId,
            $ownerUserId,
            $query !== null ? trim($query) : null,
            $normalizedScope ?? 'all',
            $entityType !== null ? trim($entityType) : null,
            $entityPublicId !== null ? trim($entityPublicId) : null,
            max(1, min(100, $limit)),
            max(0, $offset)
        );
        $formatted = array_map(fn(array $item): array => $this->formatMemory($item), $items);

        return ['items' => $formatted, 'total' => count($formatted)];
    }

    /**
     * Export only memory linked to the requested entity within the caller's
     * workspace and ownership boundary.
     *
     * @return array<string,mixed>
     */
    public function exportGraph(int $organizationId, int $ownerUserId, string $entityType, string $entityPublicId, int $limit = 100): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'MEMORY_ACCESS_DENIED'];
        }
        $entityType = trim($entityType);
        $entityPublicId = trim($entityPublicId);
        if ($entityType === '' || $entityPublicId === '') {
            return ['error' => 'entity_type and entity_public_id are required for export_graph.'];
        }
        $items = $this->repo->exportGraph($organizationId, $ownerUserId, $entityType, $entityPublicId, $limit);
        $nodes = [];
        $edges = [];

        foreach ($items as $item) {
            $formatted = $this->formatMemory($item);
            $nodes[] = [
                'id' => $formatted['public_id'],
                'label' => $formatted['key'],
                'type' => $formatted['value_type'],
                'scope' => $formatted['scope'],
                'value' => $formatted['value'],
                'expires_at' => $formatted['expires_at'],
            ];
            $edges[] = [
                'source' => $formatted['public_id'],
                'target' => $entityPublicId,
                'relation' => 'attached_to',
                'target_type' => $entityType,
            ];
        }

        return [
            'graph' => [
                'entity_type' => $entityType,
                'entity_public_id' => $entityPublicId,
                'nodes' => $nodes,
                'edges' => $edges,
                'count' => count($nodes),
            ],
        ];
    }

    /** Remove expired memory rows (bounded batch) across all owners. */
    public function purgeExpired(int $limit = 100): int
    {
        $deleted = $this->repo->deleteExpired(gmdate('Y-m-d H:i:s'), $limit);
        if ($deleted > 0) {
            $this->logger->info('agent_memory_expired_purged', [
                'deleted' => $deleted,
                'request_id' => $this->requestId,
            ]);
        }
        return $deleted;
    }

    private function normalizeScope(string $scope): ?string
    {
        $scope = trim($scope);
        if ($scope === '') {
            $scope = 'global';
        }
        if (strlen($scope) > self::MAX_SCOPE_LENGTH) {
            return null;
        }
        if (strtolower($scope) === 'all') {
            return null;
        }
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]*\z/', $scope) !== 1) {
            return null;
        }
        return $scope;
    }

    private function isValidKey(string $key): bool
    {
        return $key !== ''
            && strlen($key) <= self::MAX_KEY_LENGTH
            && preg_match('/[\x00-\x1F\x7F]/', $key) !== 1;
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private function formatMemory(array $item): array
    {
        $type = (string)($item['value_type'] ?? 'string');
        $raw = (string)($item['value_text'] ?? '');
        $val = match ($type) {
            'json' => json_decode($raw, true) ?? $raw,
            'bool' => $raw === '1' || $raw === 'true',
            'number' => is_numeric($raw) ? (str_contains($raw, '.') ? (float)$raw : (int)$raw) : $raw,
            default => $raw,
        };

        $meta = !empty($item['metadata_json']) ? json_decode((string)$item['metadata_json'], true) : null;

        return [
            'public_id' => $item['public_id'],
            'scope' => $item['scope'],
            'key' => $item['key_name'],
            'value' => $val,
            'value_type' => $type,
            'metadata' => $meta,
            'expires_at' => $item['expires_at'] ?? null,
            'created_at' => $item['created_at'],
            'updated_at' => $item['updated_at'],
        ];
    }
}
