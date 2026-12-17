<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Common\IdempotencyRepository;
use Api\System\Library\Http\Request;
use Api\System\Library\Logger\JsonLogger;
use JsonException;

/**
 * Durable idempotency for MCP tool calls.
 *
 * Clients may supply a key via the HTTP `Idempotency-Key` /
 * `X-Idempotency-Key` header or `params._meta["io.tropatt/idempotencyKey"]`.
 * A key is bound to the authenticated actor, workspace, tool and canonical
 * arguments. A completed call is replayed for the same key+arguments; reusing
 * the key with different arguments is rejected.
 */
final class McpIdempotencyService
{
    private const STALE_CLAIM_SECONDS = 120;
    private const RECORD_TTL_SECONDS = 604800;
    private const PURGE_PROBABILITY = 64;
    private const PURGE_BATCH = 100;
    private const MAX_KEY_LENGTH = 255;

    public function __construct(
        private readonly IdempotencyRepository $repository,
        private readonly JsonLogger $logger
    ) {
    }

    /**
     * @param array<string,mixed> $params
     * @param array<string,mixed> $arguments
     * @param array<string,mixed> $actor
     * @return array{status:string,claim?:array<string,string>,result?:array<string,mixed>,code?:string,message?:string}
     */
    public function begin(string $toolName, array $params, array $arguments, Request $request, array $actor): array
    {
        $key = $this->extractKey($params, $request);
        if ($key === null) {
            return ['status' => 'no_key'];
        }
        if (strlen($key) > self::MAX_KEY_LENGTH) {
            return [
                'status' => 'conflict',
                'code' => 'INVALID_IDEMPOTENCY_KEY',
                'message' => 'Idempotency key exceeds ' . self::MAX_KEY_LENGTH . ' characters.',
            ];
        }

        $actorPublicId = (string)($actor['public_id'] ?? '');
        $organizationPublicId = (string)($actor['organization_public_id'] ?? '');
        $route = 'MCP ' . $toolName;
        $keyHash = hash('sha256', $actorPublicId . '|' . $organizationPublicId . '|' . $route . '|' . $key);
        $requestHash = hash('sha256', $this->canonicalJson(['tool' => $toolName, 'arguments' => $arguments]));
        $now = gmdate('Y-m-d H:i:s');

        $claimed = $this->repository->tryClaim(
            $keyHash,
            $route,
            $actorPublicId !== '' ? $actorPublicId : null,
            $organizationPublicId !== '' ? $organizationPublicId : null,
            $requestHash,
            $now
        );
        if ($claimed !== null) {
            return [
                'status' => 'claimed',
                'claim' => [
                    'public_id' => (string)$claimed['public_id'],
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'route' => $route,
                ],
            ];
        }

        $row = $this->repository->findByKeyHash($keyHash);
        if ($row === null) {
            return [
                'status' => 'conflict',
                'code' => 'IDEMPOTENCY_IN_PROGRESS',
                'message' => 'The same idempotency key is being processed; retry shortly.',
            ];
        }

        if ((string)($row['status'] ?? '') !== 'completed') {
            $staleBefore = gmdate('Y-m-d H:i:s', time() - self::STALE_CLAIM_SECONDS);
            if ((string)($row['created_at'] ?? '') < $staleBefore) {
                $tookOver = $this->repository->takeOverStaleClaim(
                    $keyHash,
                    $actorPublicId !== '' ? $actorPublicId : null,
                    $organizationPublicId !== '' ? $organizationPublicId : null,
                    $requestHash,
                    $staleBefore,
                    $now
                );
                if ($tookOver) {
                    return [
                        'status' => 'claimed',
                        'claim' => [
                            'public_id' => (string)($row['public_id'] ?? ''),
                            'key_hash' => $keyHash,
                            'request_hash' => $requestHash,
                            'route' => $route,
                        ],
                    ];
                }
            }
            return [
                'status' => 'conflict',
                'code' => 'IDEMPOTENCY_IN_PROGRESS',
                'message' => 'The same idempotency key is being processed; retry shortly.',
            ];
        }

        if (!hash_equals((string)($row['request_hash'] ?? ''), $requestHash)) {
            return [
                'status' => 'conflict',
                'code' => 'IDEMPOTENCY_PAYLOAD_MISMATCH',
                'message' => 'The idempotency key was already used with different arguments.',
            ];
        }

        $decoded = json_decode((string)($row['response_payload'] ?? ''), true);
        if (!is_array($decoded) || !array_key_exists('content', $decoded)) {
            return [
                'status' => 'conflict',
                'code' => 'IDEMPOTENCY_REPLAY_UNAVAILABLE',
                'message' => 'The stored idempotent response is unavailable; use a new idempotency key.',
            ];
        }

        return ['status' => 'replay', 'result' => $decoded];
    }

    /**
     * Release a claim that was never executed (policy/approval refusal) so the
     * same idempotency key is not stuck in_flight for the stale timeout.
     *
     * @param array<string,mixed> $claim
     */
    public function abort(array $claim): void
    {
        $publicId = (string)($claim['public_id'] ?? '');
        if ($publicId === '') {
            return;
        }
        try {
            $this->repository->releaseClaim($publicId);
        } catch (\Throwable) {
            // Non-fatal: an abandoned in_flight claim is taken over once stale.
        }
    }

    /**
     * Persist a completed tool result for replay.
     *
     * @param array<string,mixed> $claim
     * @param array<string,mixed> $result
     */
    public function complete(array $claim, array $result): void
    {
        $publicId = (string)($claim['public_id'] ?? '');
        if ($publicId === '') {
            return;
        }
        try {
            $encoded = $this->canonicalJson($result);
        } catch (JsonException) {
            return;
        }

        $completed = $this->repository->completeClaim($publicId, $encoded, gmdate('Y-m-d H:i:s'));
        if ($completed) {
            $this->logger->info('mcp_idempotency_completed', [
                'claim_public_id' => $publicId,
                'route' => (string)($claim['route'] ?? ''),
                'request_hash' => (string)($claim['request_hash'] ?? ''),
            ]);
            $this->maybePurge();
        }
    }

    /** @param array<string,mixed> $params */
    private function extractKey(array $params, Request $request): ?string
    {
        $meta = $params['_meta'] ?? null;
        if (is_array($meta)) {
            foreach (['io.tropatt/idempotencyKey', 'idempotency_key', 'idempotencyKey'] as $metaKey) {
                if (isset($meta[$metaKey]) && is_string($meta[$metaKey]) && trim($meta[$metaKey]) !== '') {
                    return trim($meta[$metaKey]);
                }
            }
        }

        foreach (['Idempotency-Key', 'X-Idempotency-Key'] as $header) {
            $value = $request->header($header);
            if ($value !== null && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function maybePurge(): void
    {
        if (random_int(1, self::PURGE_PROBABILITY) !== 1) {
            return;
        }
        $this->repository->purgeExpired(
            gmdate('Y-m-d H:i:s', time() - self::RECORD_TTL_SECONDS),
            gmdate('Y-m-d H:i:s', time() - self::STALE_CLAIM_SECONDS * 5),
            self::PURGE_BATCH
        );
    }

    /** @param mixed $value */
    private function canonicalJson(mixed $value): string
    {
        return json_encode(
            $this->canonicalize($value),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /** @param mixed $value @return mixed */
    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }
        return $value;
    }
}
