<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Agent\AgentExperienceRepository;
use Api\System\Library\Logger\JsonLogger;
use InvalidArgumentException;
use JsonException;

/**
 * Structured episodic experience for AI agents.
 *
 * Unlike generic key-value agent memory, an episode stores a reusable lesson
 * with its context, attempted action, expected and actual result, outcome,
 * transfer key and applicability feedback. Every read and write remains
 * isolated to the authenticated workspace and owner, while search deliberately
 * spans the owner's tasks and projects to allow experience transfer.
 */
final class AgentExperienceService
{
    private const OUTCOMES = ['success', 'failure', 'partial', 'reverted'];
    private const MAX_CONTEXT_TYPE = 64;
    private const MAX_TRANSFER_KEY = 160;
    private const MAX_SITUATION = 4000;
    private const MAX_ACTION = 4000;
    private const MAX_RESULT = 2000;
    private const MAX_LESSON = 4000;
    private const MAX_TAGS = 20;
    private const MAX_TAG_LENGTH = 48;
    private const MAX_QUERY = 500;
    private const MAX_NOTE = 500;
    private const MAX_METADATA_BYTES = 16384;

    public function __construct(
        private readonly AgentExperienceRepository $repo,
        private readonly JsonLogger $logger,
        private readonly string $requestId,
    ) {
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function record(int $organizationId, int $ownerUserId, array $input): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        try {
            $now = gmdate('Y-m-d H:i:s');
            $data = [
                'public_id' => 'exp_' . bin2hex(random_bytes(8)),
                'organization_id' => $organizationId,
                'owner_user_id' => $ownerUserId,
                'context_type' => $this->normalizeContextType($input['context_type'] ?? 'general', 'general'),
                'transfer_key' => $this->normalizeTransferKey($input['transfer_key'] ?? null),
                'outcome' => $this->normalizeOutcome($input['outcome'] ?? null, true),
                'confidence' => $this->normalizeConfidence($input['confidence'] ?? 3),
                'situation' => $this->normalizeText($input['situation'] ?? null, self::MAX_SITUATION, true, 'situation'),
                'action_taken' => $this->normalizeText($input['action_taken'] ?? null, self::MAX_ACTION, true, 'action_taken'),
                'expected_result' => $this->normalizeText($input['expected_result'] ?? null, self::MAX_RESULT, false, 'expected_result'),
                'actual_result' => $this->normalizeText($input['actual_result'] ?? null, self::MAX_RESULT, false, 'actual_result'),
                'lesson' => $this->normalizeText($input['lesson'] ?? null, self::MAX_LESSON, true, 'lesson'),
                'tags_json' => $this->encodeTags($this->normalizeTags($input['tags'] ?? [])),
                'project_public_id' => $this->normalizeEntityId($input['project_public_id'] ?? null, 'prj', 'project_public_id'),
                'task_public_id' => $this->normalizeEntityId($input['task_public_id'] ?? null, 'tsk', 'task_public_id'),
                'metadata_json' => $this->encodeMetadata($input['metadata'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $this->repo->insert($data);
            $this->logger->info('agent_experience_recorded', [
                'organization_id' => $organizationId,
                'actor_user_id' => $ownerUserId,
                'public_id' => $data['public_id'],
                'context_type' => $data['context_type'],
                'outcome' => $data['outcome'],
                'request_id' => $this->requestId,
            ]);
            $row = $this->repo->findByPublicId($organizationId, $ownerUserId, $data['public_id']);
            return ['episode' => $this->formatEpisode($row ?? [])];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @return array<string,mixed>|null */
    public function get(int $organizationId, int $ownerUserId, string $publicId): ?array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0 || !$this->validPublicId($publicId)) {
            return null;
        }
        $row = $this->repo->findByPublicId($organizationId, $ownerUserId, $publicId);
        return $row !== null ? $this->formatEpisode($row) : null;
    }

    /** @return array<string,mixed> */
    public function overview(int $organizationId, int $ownerUserId): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        $stats = $this->repo->overviewStats($organizationId, $ownerUserId);
        $byOutcome = ['success' => 0, 'failure' => 0, 'partial' => 0, 'reverted' => 0];
        foreach ($stats['outcomes'] as $outcome => $count) {
            if (array_key_exists($outcome, $byOutcome)) {
                $byOutcome[$outcome] = $count;
            }
        }
        $appliedSuccess = $stats['applied_success'];
        $appliedFailure = $stats['applied_failure'];
        $appliedTotal = $appliedSuccess + $appliedFailure;
        return [
            'total' => $stats['total'],
            'by_outcome' => $byOutcome,
            'applications' => [
                'success' => $appliedSuccess,
                'failure' => $appliedFailure,
                'total' => $appliedTotal,
                'success_rate' => $appliedTotal > 0 ? round($appliedSuccess / $appliedTotal, 2) : null,
            ],
            'contexts' => $stats['contexts'],
        ];
    }

    /** @return array<string,mixed> */
    public function list(int $organizationId, int $ownerUserId, int $limit = 20, int $offset = 0): array
    {
        return $this->search($organizationId, $ownerUserId, [], $limit, $offset);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function search(int $organizationId, int $ownerUserId, array $filters, int $limit = 20, int $offset = 0): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        try {
            $normalized = [];
            $context = $filters['context_type'] ?? null;
            if (is_string($context) && trim($context) !== '') {
                $normalized['context_type'] = $this->normalizeContextType($context, 'general');
            }
            $transfer = $filters['transfer_key'] ?? null;
            if (is_string($transfer) && trim($transfer) !== '') {
                $normalized['transfer_key'] = $this->normalizeTransferKey($transfer);
            }
            $outcome = $filters['outcome'] ?? null;
            if (is_string($outcome) && trim($outcome) !== '') {
                $normalized['outcome'] = $this->normalizeOutcome($outcome, false);
            }
            $tag = $filters['tag'] ?? null;
            if (is_string($tag) && trim($tag) !== '') {
                $tags = $this->normalizeTags([$tag]);
                $normalized['tag'] = $tags[0] ?? '';
            }
            $query = $filters['query'] ?? null;
            if (is_string($query) && trim($query) !== '') {
                $query = trim($query);
                if (!$this->validUtf8($query) || str_contains($query, "\0") || mb_strlen($query, 'UTF-8') > self::MAX_QUERY) {
                    throw new InvalidArgumentException('INVALID_EXPERIENCE_QUERY');
                }
                $normalized['query'] = $query;
            }
            $projectId = $filters['project_public_id'] ?? null;
            if (is_string($projectId) && trim($projectId) !== '') {
                $normalized['project_public_id'] = $this->normalizeEntityId($projectId, 'prj', 'project_public_id');
            }
            $taskId = $filters['task_public_id'] ?? null;
            if (is_string($taskId) && trim($taskId) !== '') {
                $normalized['task_public_id'] = $this->normalizeEntityId($taskId, 'tsk', 'task_public_id');
            }
            $limit = max(1, min(100, $limit));
            $offset = max(0, min(100000, $offset));
            $result = $this->repo->search($organizationId, $ownerUserId, $normalized, $limit, $offset);
            return [
                'items' => array_map(fn(array $row): array => $this->formatEpisode($row), $result['items']),
                'total' => $result['total'],
                'limit' => $limit,
                'offset' => $offset,
            ];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function update(
        int $organizationId,
        int $ownerUserId,
        string $publicId,
        int $expectedRowVersion,
        array $input
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_EXPERIENCE_ID'];
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_EXPERIENCE_ROW_VERSION'];
        }
        try {
            $fields = [];
            if (array_key_exists('context_type', $input)) {
                $fields['context_type'] = $this->normalizeContextType($input['context_type'], 'general');
            }
            if (array_key_exists('transfer_key', $input)) {
                $fields['transfer_key'] = $this->normalizeTransferKey($input['transfer_key']);
            }
            if (array_key_exists('outcome', $input)) {
                $fields['outcome'] = $this->normalizeOutcome($input['outcome'], false);
            }
            if (array_key_exists('confidence', $input)) {
                $fields['confidence'] = $this->normalizeConfidence($input['confidence']);
            }
            foreach (['situation' => self::MAX_SITUATION, 'action_taken' => self::MAX_ACTION, 'lesson' => self::MAX_LESSON] as $key => $max) {
                if (array_key_exists($key, $input)) {
                    $fields[$key] = $this->normalizeText($input[$key], $max, true, $key);
                }
            }
            foreach (['expected_result' => self::MAX_RESULT, 'actual_result' => self::MAX_RESULT] as $key => $max) {
                if (array_key_exists($key, $input)) {
                    $fields[$key] = $this->normalizeText($input[$key], $max, false, $key);
                }
            }
            if (array_key_exists('tags', $input)) {
                $fields['tags_json'] = $this->encodeTags($this->normalizeTags($input['tags']));
            }
            if (array_key_exists('project_public_id', $input)) {
                $fields['project_public_id'] = $this->normalizeEntityId($input['project_public_id'], 'prj', 'project_public_id');
            }
            if (array_key_exists('task_public_id', $input)) {
                $fields['task_public_id'] = $this->normalizeEntityId($input['task_public_id'], 'tsk', 'task_public_id');
            }
            if (array_key_exists('metadata', $input)) {
                $fields['metadata_json'] = $this->encodeMetadata($input['metadata']);
            }
            if ($fields === []) {
                return ['error' => 'INVALID_EXPERIENCE_UPDATE'];
            }
            $result = $this->repo->updateByPublicId(
                $organizationId,
                $ownerUserId,
                $publicId,
                $expectedRowVersion,
                $fields,
                gmdate('Y-m-d H:i:s')
            );
            if ($result['status'] === 'not_found') {
                return ['error' => 'EXPERIENCE_NOT_FOUND'];
            }
            if ($result['status'] === 'conflict') {
                return [
                    'error' => 'EXPERIENCE_VERSION_CONFLICT',
                    'current_row_version' => $result['current_row_version'],
                ];
            }
            $this->logger->info('agent_experience_updated', [
                'organization_id' => $organizationId,
                'actor_user_id' => $ownerUserId,
                'public_id' => $publicId,
                'fields' => array_keys($fields),
                'request_id' => $this->requestId,
            ]);
            return ['episode' => $this->formatEpisode($result['row'] ?? [])];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @return array<string,mixed> */
    public function feedback(
        int $organizationId,
        int $ownerUserId,
        string $publicId,
        int $expectedRowVersion,
        bool $applied,
        ?string $note = null
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_EXPERIENCE_ID'];
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_EXPERIENCE_ROW_VERSION'];
        }
        if ($note !== null) {
            $note = trim($note);
            if ($note === '') {
                $note = null;
            } elseif (!$this->validUtf8($note) || str_contains($note, "\0") || mb_strlen($note, 'UTF-8') > self::MAX_NOTE) {
                return ['error' => 'INVALID_EXPERIENCE_NOTE'];
            }
        }
        $now = gmdate('Y-m-d H:i:s');
        $result = $this->repo->feedbackByPublicId(
            $organizationId,
            $ownerUserId,
            $publicId,
            $expectedRowVersion,
            $applied,
            $note,
            $now
        );
        if ($result['status'] === 'not_found') {
            return ['error' => 'EXPERIENCE_NOT_FOUND'];
        }
        if ($result['status'] === 'conflict') {
            return [
                'error' => 'EXPERIENCE_VERSION_CONFLICT',
                'current_row_version' => $result['current_row_version'],
            ];
        }
        $this->logger->info('agent_experience_feedback', [
            'organization_id' => $organizationId,
            'actor_user_id' => $ownerUserId,
            'public_id' => $publicId,
            'applied' => $applied,
            'request_id' => $this->requestId,
        ]);
        return ['episode' => $this->formatEpisode($result['row'] ?? [])];
    }

    public function delete(int $organizationId, int $ownerUserId, string $publicId): bool
    {
        if ($organizationId <= 0 || $ownerUserId <= 0 || !$this->validPublicId($publicId)) {
            return false;
        }
        $deleted = $this->repo->deleteByPublicId($organizationId, $ownerUserId, $publicId);
        if ($deleted) {
            $this->logger->info('agent_experience_deleted', [
                'organization_id' => $organizationId,
                'actor_user_id' => $ownerUserId,
                'public_id' => $publicId,
                'request_id' => $this->requestId,
            ]);
        }
        return $deleted;
    }

    private function normalizeContextType(mixed $value, string $default): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $default;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_CONTEXT_TYPE');
        }
        $value = mb_strtolower(trim($value), 'UTF-8');
        if (strlen($value) > self::MAX_CONTEXT_TYPE || preg_match('/\A[a-z0-9][a-z0-9._-]*\z/', $value) !== 1) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_CONTEXT_TYPE');
        }
        return $value;
    }

    private function normalizeTransferKey(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_TRANSFER_KEY');
        }
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!$this->validUtf8($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_TRANSFER_KEY');
        }
        $value = mb_strtolower((string)preg_replace('/\s+/u', ' ', $value), 'UTF-8');
        if (mb_strlen($value, 'UTF-8') > self::MAX_TRANSFER_KEY || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_TRANSFER_KEY');
        }
        return $value;
    }

    private function normalizeOutcome(mixed $value, bool $required): string
    {
        if (!is_string($value) || trim($value) === '') {
            if ($required) {
                throw new InvalidArgumentException('INVALID_EXPERIENCE_OUTCOME');
            }
            throw new InvalidArgumentException('INVALID_EXPERIENCE_OUTCOME');
        }
        $value = strtolower(trim($value));
        if (!in_array($value, self::OUTCOMES, true)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_OUTCOME');
        }
        return $value;
    }

    private function normalizeConfidence(mixed $value): int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int)$value;
        }
        if (!is_int($value) || $value < 1 || $value > 5) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_CONFIDENCE');
        }
        return $value;
    }

    private function normalizeText(mixed $value, int $maxChars, bool $required, string $field): ?string
    {
        if ($value === null) {
            if ($required) {
                throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
            }
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
        }
        $value = trim($value);
        if ($value === '') {
            if ($required) {
                throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
            }
            return null;
        }
        if (!$this->validUtf8($value) || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > $maxChars) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
        }
        return $value;
    }

    /** @return list<string> */
    private function normalizeTags(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_TAGS');
        }
        $tags = [];
        foreach ($value as $raw) {
            if (!is_string($raw)) {
                throw new InvalidArgumentException('INVALID_EXPERIENCE_TAGS');
            }
            $tag = mb_strtolower(trim($raw), 'UTF-8');
            if ($tag === '') {
                continue;
            }
            if (!$this->validUtf8($tag) || mb_strlen($tag, 'UTF-8') > self::MAX_TAG_LENGTH
                || preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}._:-]*\z/u', $tag) !== 1) {
                throw new InvalidArgumentException('INVALID_EXPERIENCE_TAGS');
            }
            if (!in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }
        if (count($tags) > self::MAX_TAGS) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_TAGS');
        }
        return $tags;
    }

    /** @param list<string> $tags */
    private function encodeTags(array $tags): string
    {
        return (string)json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function normalizeEntityId(mixed $value, string $prefix, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/\A' . preg_quote($prefix, '/') . '_[A-Za-z0-9]{1,60}\z/', $value) !== 1) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_' . strtoupper($field));
        }
        return $value;
    }

    private function encodeMetadata(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_METADATA');
        }
        try {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_METADATA');
        }
        if (strlen($encoded) > self::MAX_METADATA_BYTES) {
            throw new InvalidArgumentException('INVALID_EXPERIENCE_METADATA');
        }
        return $encoded;
    }

    private function validPublicId(string $publicId): bool
    {
        return preg_match('/\Aexp_[A-Za-z0-9]{1,60}\z/', $publicId) === 1;
    }

    private function validUtf8(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8');
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function formatEpisode(array $row): array
    {
        $tags = [];
        if (!empty($row['tags_json'])) {
            $decoded = json_decode((string)$row['tags_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $tag) {
                    if (is_string($tag) && $tag !== '') {
                        $tags[] = $tag;
                    }
                }
            }
        }
        $metadata = null;
        if (!empty($row['metadata_json'])) {
            $decoded = json_decode((string)$row['metadata_json'], true);
            if (is_array($decoded)) {
                $metadata = $decoded;
            }
        }
        $success = (int)($row['applications_success'] ?? 0);
        $failure = (int)($row['applications_failure'] ?? 0);
        $total = $success + $failure;
        $transferKey = (string)($row['transfer_key'] ?? '');
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'context_type' => (string)($row['context_type'] ?? 'general'),
            'transfer_key' => $transferKey !== '' ? $transferKey : null,
            'outcome' => (string)($row['outcome'] ?? 'success'),
            'confidence' => (int)($row['confidence'] ?? 3),
            'situation' => (string)($row['situation'] ?? ''),
            'action_taken' => (string)($row['action_taken'] ?? ''),
            'expected_result' => ($row['expected_result'] ?? null) !== null ? (string)$row['expected_result'] : null,
            'actual_result' => ($row['actual_result'] ?? null) !== null ? (string)$row['actual_result'] : null,
            'lesson' => (string)($row['lesson'] ?? ''),
            'tags' => $tags,
            'project_public_id' => ($row['project_public_id'] ?? null) !== null ? (string)$row['project_public_id'] : null,
            'task_public_id' => ($row['task_public_id'] ?? null) !== null ? (string)$row['task_public_id'] : null,
            'metadata' => $metadata,
            'applicability' => [
                'success' => $success,
                'failure' => $failure,
                'total' => $total,
                'success_rate' => $total > 0 ? round($success / $total, 2) : null,
                'last_feedback_at' => $row['last_feedback_at'] ?? null,
                'last_feedback_note' => $row['last_feedback_note'] ?? null,
            ],
            'row_version' => (int)($row['row_version'] ?? 1),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }
}
