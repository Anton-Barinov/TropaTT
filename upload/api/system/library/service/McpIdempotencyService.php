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
    private const MIN_RECORD_TTL_SECONDS = 60;
    private const MAX_RECORD_TTL_SECONDS = 604800;
    private const DEFAULT_RECORD_TTL_SECONDS = 3600;
    private const MAX_STORED_RESPONSE_BYTES = 2097152;
    private const PURGE_PROBABILITY = 64;
    private const PURGE_BATCH = 100;
    private const MAX_KEY_LENGTH = 255;

    private readonly int $recordTtlSeconds;
    private readonly ?string $encryptionKey;

    public function __construct(
        private readonly IdempotencyRepository $repository,
        private readonly JsonLogger $logger,
        ?string $encryptionKey = null,
        ?int $recordTtlSeconds = null
    ) {
        if ($encryptionKey === null) {
            $envKey = getenv('APP_KEY');
            $encryptionKey = is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
        }
        $this->encryptionKey = $encryptionKey !== null && $encryptionKey !== ''
            ? hash('sha256', $encryptionKey, true)
            : null;

        if ($recordTtlSeconds === null) {
            $rawTtl = getenv('CRM_MCP_IDEMPOTENCY_TTL');
            $recordTtlSeconds = is_string($rawTtl) && trim($rawTtl) !== ''
                ? (int)trim($rawTtl)
                : self::DEFAULT_RECORD_TTL_SECONDS;
        }
        $this->recordTtlSeconds = max(
            self::MIN_RECORD_TTL_SECONDS,
            min(self::MAX_RECORD_TTL_SECONDS, $recordTtlSeconds)
        );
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

        $decoded = $this->decodePayload((string)($row['response_payload'] ?? ''));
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
            $json = $this->canonicalJson($result);
        } catch (JsonException) {
            return;
        }
        if (strlen($json) > self::MAX_STORED_RESPONSE_BYTES) {
            $this->logger->warning('mcp_idempotency_payload_too_large', [
                'claim_public_id' => $publicId,
                'route' => (string)($claim['route'] ?? ''),
                'bytes' => strlen($json),
            ]);
            return;
        }
        $encoded = $this->encodePayload($json);
        if ($encoded === null) {
            $this->logger->warning('mcp_idempotency_payload_unavailable', [
                'claim_public_id' => $publicId,
                'route' => (string)($claim['route'] ?? ''),
            ]);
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
            gmdate('Y-m-d H:i:s', time() - $this->recordTtlSeconds),
            gmdate('Y-m-d H:i:s', time() - self::STALE_CLAIM_SECONDS * 5),
            self::PURGE_BATCH
        );
    }

    /**
     * Stored replays may contain sensitive CRM data. Encrypt them with
     * AES-256-GCM derived from APP_KEY when available; unencrypted JSON is
     * still accepted for legacy rows and local installations without APP_KEY.
     */
    private function encodePayload(string $json): ?string
    {
        if ($this->encryptionKey === null) {
            return $json;
        }
        if (!function_exists('openssl_encrypt')) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $json,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            return null;
        }
        return 'enc:v1:' . base64_encode($iv . $tag . $ciphertext);
    }

    /** @return array<string,mixed>|null */
    private function decodePayload(string $stored): ?array
    {
        if ($stored === '') {
            return null;
        }
        if (str_starts_with($stored, 'enc:v1:')) {
            if ($this->encryptionKey === null || !function_exists('openssl_decrypt')) {
                return null;
            }
            $raw = base64_decode(substr($stored, 7), true);
            if (!is_string($raw) || strlen($raw) < 29) {
                return null;
            }
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ciphertext = substr($raw, 28);
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag);
            if (!is_string($plain)) {
                return null;
            }
            $decoded = json_decode($plain, true);
            return is_array($decoded) ? $decoded : null;
        }
        $decoded = json_decode($stored, true);
        return is_array($decoded) ? $decoded : null;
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
