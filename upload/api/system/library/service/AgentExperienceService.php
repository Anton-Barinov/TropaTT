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
            $possibleDuplicates = $this->duplicateCandidates($organizationId, $ownerUserId, $data, 0.65);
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
            return [
                'episode' => $this->formatEpisode($row ?? []),
                'possible_duplicates' => $possibleDuplicates,
            ];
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
        $lifecycleRows = $this->repo->listForLifecycle($organizationId, $ownerUserId, false);
        $scores = [];
        $stale = 0;
        $withFeedback = 0;
        foreach ($lifecycleRows as $row) {
            $lifecycle = $this->episodeLifecycle($row);
            $scores[] = $lifecycle['quality_score'];
            if ($lifecycle['stale']) {
                $stale++;
            }
            if (((int)($row['applications_success'] ?? 0) + (int)($row['applications_failure'] ?? 0)) > 0) {
                $withFeedback++;
            }
        }
        $active = count($lifecycleRows);
        $duplicates = $this->duplicates($organizationId, $ownerUserId, 0.65);
        $quality = [
            'active' => $active,
            'superseded' => max(0, (int)$stats['total'] - $active),
            'stale' => $stale,
            'high_quality' => count(array_filter($scores, static fn(float $score): bool => $score >= 3.5)),
            'average_quality_score' => $scores !== [] ? round(array_sum($scores) / count($scores), 3) : null,
            'feedback_coverage_rate' => $active > 0 ? round($withFeedback / $active, 2) : null,
            'duplicate_candidate_pairs' => (int)($duplicates['total'] ?? 0),
        ];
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
            'quality' => $quality,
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
            $normalized['include_superseded'] = $this->truthy($filters['include_superseded'] ?? false);
            $limit = max(1, min(100, $limit));
            $offset = max(0, min(100000, $offset));
            $useSemantic = $this->truthy($filters['semantic'] ?? false)
                || (is_string($filters['search_mode'] ?? null) && strtolower(trim((string)$filters['search_mode'])) === 'semantic');

            if ($useSemantic && isset($normalized['query']) && $normalized['query'] !== '') {
                $maxPool = 500;
                $candidates = $this->repo->searchCandidates($organizationId, $ownerUserId, $normalized, $maxPool);
                $ranked = $this->rankSemanticCandidates($candidates, $normalized['query']);
                $total = count($ranked);
                $slice = array_slice($ranked, $offset, $limit);
                $items = array_map(function (array $entry): array {
                    $formatted = $this->formatEpisode($entry['row']);
                    $formatted['search_signals'] = $entry['signals'];
                    return $formatted;
                }, $slice);

                return [
                    'items' => $items,
                    'total' => $total,
                    'limit' => $limit,
                    'offset' => $offset,
                    'search_mode' => 'semantic',
                    'candidate_count' => count($candidates),
                    'candidates_truncated' => count($candidates) >= $maxPool,
                ];
            }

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

    /** @return array<string,mixed> */
    public function duplicates(int $organizationId, int $ownerUserId, float $threshold = 0.65): array
    {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        $threshold = max(0.1, min(0.99, $threshold));
        $rows = $this->repo->listForLifecycle($organizationId, $ownerUserId, false);
        $tokens = [];
        foreach ($rows as $index => $row) {
            $tokens[$index] = KnowledgeTextDiffService::tokenSet(
                (string)($row['situation'] ?? '') . "\n" . (string)($row['lesson'] ?? '')
            );
        }
        $pairs = [];
        $count = count($rows);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $match = $this->matchEpisodes($rows[$i], $rows[$j], $threshold, $tokens[$i], $tokens[$j]);
                if ($match === null) {
                    continue;
                }
                $pairs[] = $match;
            }
        }
        usort($pairs, static fn(array $a, array $b): int => $b['similarity'] <=> $a['similarity']);
        $pairs = array_slice($pairs, 0, 100);
        return ['items' => $pairs, 'total' => count($pairs), 'threshold' => $threshold];
    }

    /** @return array<string,mixed> */
    public function merge(
        int $organizationId,
        int $ownerUserId,
        string $canonicalPublicId,
        string $duplicatePublicId,
        int $expectedRowVersion,
        ?string $note = null
    ): array {
        if ($organizationId <= 0 || $ownerUserId <= 0) {
            return ['error' => 'EXPERIENCE_ACCESS_DENIED'];
        }
        if (!$this->validPublicId($canonicalPublicId) || !$this->validPublicId($duplicatePublicId)) {
            return ['error' => 'INVALID_EXPERIENCE_ID'];
        }
        if ($canonicalPublicId === $duplicatePublicId) {
            return ['error' => 'INVALID_EXPERIENCE_MERGE'];
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_EXPERIENCE_ROW_VERSION'];
        }
        if ($note !== null) {
            $note = trim($note);
            if ($note === '') {
                $note = null;
            } elseif (!mb_check_encoding($note, 'UTF-8') || str_contains($note, "\0") || mb_strlen($note, 'UTF-8') > self::MAX_NOTE) {
                return ['error' => 'INVALID_EXPERIENCE_NOTE'];
            }
        }
        $canonical = $this->repo->findByPublicId($organizationId, $ownerUserId, $canonicalPublicId);
        if ($canonical === null) {
            return ['error' => 'EXPERIENCE_NOT_FOUND'];
        }
        if (($canonical['superseded_by_public_id'] ?? null) !== null) {
            return ['error' => 'EXPERIENCE_SUPERSEDED_TARGET'];
        }
        $duplicate = $this->repo->findByPublicId($organizationId, $ownerUserId, $duplicatePublicId);
        if ($duplicate === null) {
            return ['error' => 'EXPERIENCE_NOT_FOUND'];
        }
        if ((int)($duplicate['row_version'] ?? 1) !== $expectedRowVersion) {
            return ['error' => 'EXPERIENCE_VERSION_CONFLICT', 'current_row_version' => (int)($duplicate['row_version'] ?? 1)];
        }
        if (($duplicate['superseded_by_public_id'] ?? null) !== null) {
            return ['error' => 'EXPERIENCE_ALREADY_SUPERSEDED', 'current_row_version' => (int)($duplicate['row_version'] ?? 1)];
        }
        $result = $this->repo->mergeInto(
            $organizationId,
            $ownerUserId,
            $canonicalPublicId,
            $duplicatePublicId,
            $expectedRowVersion,
            gmdate('Y-m-d H:i:s')
        );
        if ($result['status'] === 'not_found') {
            return ['error' => 'EXPERIENCE_NOT_FOUND'];
        }
        if ($result['status'] === 'already_superseded') {
            return ['error' => 'EXPERIENCE_ALREADY_SUPERSEDED', 'current_row_version' => $result['current_row_version']];
        }
        if ($result['status'] === 'conflict') {
            return ['error' => 'EXPERIENCE_VERSION_CONFLICT', 'current_row_version' => $result['current_row_version']];
        }
        $this->logger->info('agent_experience_merged', [
            'organization_id' => $organizationId,
            'actor_user_id' => $ownerUserId,
            'canonical_public_id' => $canonicalPublicId,
            'duplicate_public_id' => $duplicatePublicId,
            'note' => $note,
            'request_id' => $this->requestId,
        ]);
        return [
            'canonical' => $this->formatEpisode($canonical),
            'superseded' => $this->formatEpisode($result['row'] ?? []),
        ];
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

    /** @param array<string,mixed> $input @return list<array<string,mixed>> */
    private function duplicateCandidates(int $organizationId, int $ownerUserId, array $input, float $threshold): array
    {
        $rows = $this->repo->listForLifecycle($organizationId, $ownerUserId, false);
        $inputTokens = KnowledgeTextDiffService::tokenSet(
            (string)($input['situation'] ?? '') . "\n" . (string)($input['lesson'] ?? '')
        );
        $candidates = [];
        foreach ($rows as $row) {
            $match = $this->matchEpisodeInput($input, $row, $threshold, $inputTokens);
            if ($match !== null) {
                $candidates[] = $match;
            }
        }
        usort($candidates, static fn(array $a, array $b): int => $b['similarity'] <=> $a['similarity']);
        return array_slice($candidates, 0, 5);
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $row @return array<string,mixed>|null */
    private function matchEpisodeInput(array $input, array $row, float $threshold, array $inputTokens): ?array
    {
        $rowText = (string)($row['situation'] ?? '') . "\n" . (string)($row['lesson'] ?? '');
        $similarity = KnowledgeTextDiffService::similarityFromSets(
            $inputTokens,
            KnowledgeTextDiffService::tokenSet($rowText)
        );
        $reason = 'similar_text';
        $transferA = (string)($input['transfer_key'] ?? '');
        $transferB = (string)($row['transfer_key'] ?? '');
        if ($transferA !== '' && $transferA === $transferB) {
            $similarity = max($similarity, 0.75);
            $reason = 'same_transfer_key';
        }
        if ($similarity < $threshold) {
            return null;
        }
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'similarity' => round($similarity, 3),
            'reason' => $reason,
            'transfer_key' => $transferB !== '' ? $transferB : null,
            'outcome' => (string)($row['outcome'] ?? 'success'),
            'lesson_excerpt' => mb_substr((string)($row['lesson'] ?? ''), 0, 300, 'UTF-8'),
        ];
    }

    /** @param array<string,mixed> $left @param array<string,mixed> $right @return array<string,mixed>|null */
    private function matchEpisodes(array $left, array $right, float $threshold, array $leftTokens, array $rightTokens): ?array
    {
        $similarity = KnowledgeTextDiffService::similarityFromSets($leftTokens, $rightTokens);
        $reason = 'similar_text';
        $transferA = (string)($left['transfer_key'] ?? '');
        $transferB = (string)($right['transfer_key'] ?? '');
        if ($transferA !== '' && $transferA === $transferB) {
            $similarity = max($similarity, 0.75);
            $reason = 'same_transfer_key';
        }
        if ($similarity < $threshold) {
            return null;
        }
        return [
            'canonical_public_id' => (string)($left['public_id'] ?? ''),
            'duplicate_public_id' => (string)($right['public_id'] ?? ''),
            'similarity' => round($similarity, 3),
            'reason' => $reason,
            'transfer_key' => $transferA !== '' ? $transferA : ($transferB !== '' ? $transferB : null),
            'canonical_row_version' => (int)($left['row_version'] ?? 1),
            'duplicate_row_version' => (int)($right['row_version'] ?? 1),
        ];
    }

    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }

    /** @param array<string,mixed> $row @return array{age_days:int,decay_factor:float,quality_score:float,stale:bool} */
    private function episodeLifecycle(array $row): array
    {
        $reference = (string)($row['last_feedback_at'] ?? '');
        if ($reference === '') {
            $reference = (string)($row['updated_at'] ?? ($row['created_at'] ?? ''));
        }
        $timestamp = $reference !== '' ? strtotime($reference . ' UTC') : false;
        $ageDays = $timestamp !== false ? max(0, (int)floor((time() - $timestamp) / 86400)) : 0;
        $decay = max(0.2, exp(-$ageDays / 180.0));
        $success = (int)($row['applications_success'] ?? 0);
        $failure = (int)($row['applications_failure'] ?? 0);
        $feedbackRate = ($success + 1.0) / ($success + $failure + 2.0);
        $outcomeFactor = match ((string)($row['outcome'] ?? 'success')) {
            'failure' => 0.65,
            'partial' => 0.85,
            'reverted' => 0.55,
            default => 1.0,
        };
        $confidence = max(1, min(5, (int)($row['confidence'] ?? 3)));
        $score = round($confidence * $outcomeFactor * (0.5 + 0.5 * $feedbackRate) * $decay, 3);
        $stale = $ageDays > 90 && (($success + $failure) === 0 || $score < 1.5);
        return [
            'age_days' => $ageDays,
            'decay_factor' => round($decay, 3),
            'quality_score' => $score,
            'stale' => $stale,
        ];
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
            'superseded_by_public_id' => ($row['superseded_by_public_id'] ?? null) !== null && $row['superseded_by_public_id'] !== ''
                ? (string)$row['superseded_by_public_id']
                : null,
            'superseded_at' => ($row['superseded_at'] ?? null) !== null ? (string)$row['superseded_at'] : null,
            'lifecycle' => $this->episodeLifecycle($row),
            'row_version' => (int)($row['row_version'] ?? 1),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    /**
     * Local memory-bounded semantic ranker combining IDF-weighted RU/EN token
     * matching, expanded bilingual term mapping, character 3-gram cosine
     * similarity, quality, recency, and supersession penalty.
     *
     * @param list<array<string,mixed>> $candidates
     * @return list<array{row:array<string,mixed>,signals:array<string,float>}>
     */
    private function rankSemanticCandidates(array $candidates, string $query): array
    {
        $queryLower = mb_strtolower(trim($query), 'UTF-8');
        $queryTokens = $this->expandBilingualTokens($this->semanticTokens($queryLower));
        $queryTrigramVec = $this->charTrigramVector($queryLower);
        $queryTrigramNorm = $this->vectorNorm($queryTrigramVec);
        $now = time();

        // Pre-pass: build document token sets, trigram vectors, and IDF weights.
        $prepared = [];
        $docFreq = [];
        $docCount = max(1, count($candidates));
        foreach ($candidates as $row) {
            $tags = json_decode((string)($row['tags_json'] ?? '[]'), true);
            $tagText = is_array($tags) ? implode(' ', array_map('strval', $tags)) : '';
            $haystack = mb_strtolower(implode(' ', [
                (string)($row['situation'] ?? ''),
                (string)($row['action_taken'] ?? ''),
                (string)($row['lesson'] ?? ''),
                (string)($row['expected_result'] ?? ''),
                (string)($row['actual_result'] ?? ''),
                (string)($row['transfer_key'] ?? ''),
                (string)($row['context_type'] ?? ''),
                $tagText,
            ]), 'UTF-8');
            $docTokens = $this->expandBilingualTokens($this->semanticTokens($haystack));
            foreach ($docTokens as $dt) {
                $docFreq[$dt] = ($docFreq[$dt] ?? 0) + 1;
            }
            $prepared[] = [
                'row' => $row,
                'haystack' => $haystack,
                'tokens' => $docTokens,
                'token_set' => array_flip($docTokens),
                'tri_vec' => $this->charTrigramVector($haystack),
            ];
        }

        $queryIdfSum = 0.0;
        $queryIdfMap = [];
        foreach ($queryTokens as $qt) {
            $df = $docFreq[$qt] ?? 0;
            $idf = log(1.0 + (($docCount - $df + 0.5) / ($df + 0.5)));
            $queryIdfMap[$qt] = max(0.25, $idf);
            $queryIdfSum += $queryIdfMap[$qt];
        }

        $scored = [];
        foreach ($prepared as $doc) {
            $row = $doc['row'];
            $haystack = $doc['haystack'];
            $docTokens = $doc['tokens'];
            $docSet = $doc['token_set'];

            $tokenScore = 0.0;
            if ($queryTokens !== [] && $docTokens !== [] && $queryIdfSum > 0.0) {
                $weightedHits = 0.0;
                foreach ($queryTokens as $qt) {
                    $w = $queryIdfMap[$qt];
                    if (isset($docSet[$qt])) {
                        $weightedHits += $w;
                        continue;
                    }
                    $qLen = mb_strlen($qt, 'UTF-8');
                    if ($qLen >= 4) {
                        $prefix = mb_substr($qt, 0, max(4, $qLen - 2), 'UTF-8');
                        foreach ($docTokens as $dt) {
                            if (str_starts_with($dt, $prefix)) {
                                $weightedHits += $w * 0.72;
                                break;
                            }
                        }
                    }
                }
                $tokenScore = min(1.0, $weightedHits / $queryIdfSum);
            }

            $cosineScore = 0.0;
            if ($queryTrigramNorm > 0.0 && $doc['tri_vec'] !== []) {
                $dot = 0.0;
                foreach ($queryTrigramVec as $tri => $qv) {
                    if (isset($doc['tri_vec'][$tri])) {
                        $dot += $qv * $doc['tri_vec'][$tri];
                    }
                }
                $docNorm = $this->vectorNorm($doc['tri_vec']);
                if ($docNorm > 0.0) {
                    $cosineScore = min(1.0, $dot / ($queryTrigramNorm * $docNorm));
                }
            }

            $exactBonus = ($queryLower !== '' && str_contains($haystack, $queryLower)) ? 0.25 : 0.0;
            $match = min(1.0, 0.58 * $tokenScore + 0.42 * $cosineScore + $exactBonus);
            if ($match < 0.08) {
                continue;
            }

            $success = max(0, (int)($row['applications_success'] ?? 0));
            $failure = max(0, (int)($row['applications_failure'] ?? 0));
            $applicability = ($success + 1.0) / ($success + $failure + 2.0);
            $confidence = max(1, min(5, (int)($row['confidence'] ?? 3))) / 5.0;
            $quality = 0.7 * $applicability + 0.3 * $confidence;

            $updatedTs = strtotime((string)($row['updated_at'] ?? '') . ' UTC');
            $ageDays = $updatedTs !== false ? max(0.0, ($now - $updatedTs) / 86400.0) : 365.0;
            $freshness = 1.0 / (1.0 + ($ageDays / 60.0));

            $isSuperseded = trim((string)($row['superseded_by_public_id'] ?? '')) !== '';
            $supersededPenalty = $isSuperseded ? -0.45 : 0.0;

            $score = round(0.65 * $match + 0.20 * $quality + 0.15 * $freshness + $supersededPenalty, 6);
            $scored[] = [
                'row' => $row,
                'signals' => [
                    'match' => round($match, 4),
                    'idf_token' => round($tokenScore, 4),
                    'cosine_trigram' => round($cosineScore, 4),
                    'quality' => round($quality, 4),
                    'freshness' => round($freshness, 4),
                    'superseded_penalty' => $supersededPenalty,
                    'score' => $score,
                ],
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            $cmp = $b['signals']['score'] <=> $a['signals']['score'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpTime = strcmp((string)($b['row']['updated_at'] ?? ''), (string)($a['row']['updated_at'] ?? ''));
            if ($cmpTime !== 0) {
                return $cmpTime;
            }
            return ((int)($b['row']['id'] ?? 0)) <=> ((int)($a['row']['id'] ?? 0));
        });

        return $scored;
    }

    /** @return list<string> */
    private function semanticTokens(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}_-]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return [];
        }
        $out = [];
        foreach ($parts as $p) {
            if (mb_strlen($p, 'UTF-8') >= 2) {
                $out[] = $p;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * @param list<string> $tokens
     * @return list<string>
     */
    private function expandBilingualTokens(array $tokens): array
    {
        static $map = [
            'вебхук' => 'webhook', 'webhook' => 'вебхук',
            'подпись' => 'signature', 'signature' => 'подпись',
            'конфликт' => 'conflict', 'conflict' => 'конфликт',
            'задача' => 'task', 'task' => 'задача',
            'проект' => 'project', 'project' => 'проект',
            'ошибка' => 'error', 'error' => 'ошибка',
            'таймаут' => 'timeout', 'timeout' => 'таймаут',
            'повтор' => 'retry', 'retry' => 'повтор',
            'согласование' => 'approval', 'approval' => 'согласование',
            'токен' => 'token', 'token' => 'токен',
            'ключ' => 'key', 'key' => 'ключ',
            'версия' => 'version', 'version' => 'версия',
            'аренда' => 'lease', 'lease' => 'аренда',
            'блокировка' => 'lock', 'lock' => 'блокировка',
            'миграция' => 'migration', 'migration' => 'миграция',
            'очередь' => 'queue', 'queue' => 'очередь',
            'инъекция' => 'injection', 'injection' => 'инъекция',
            'экспорт' => 'export', 'export' => 'экспорт',
            'импорт' => 'import', 'import' => 'импорт',
            'клиент' => 'client', 'client' => 'клиент',
            'контрагент' => 'counterparty', 'counterparty' => 'контрагент',
            'пользователь' => 'user', 'user' => 'пользователь',
            'роль' => 'role', 'role' => 'роль',
            'права' => 'permission', 'permission' => 'права',
            'доступ' => 'access', 'access' => 'доступ',
        ];
        $expanded = $tokens;
        foreach ($tokens as $token) {
            foreach ($map as $src => $dst) {
                if ($token === $src || (mb_strlen($src, 'UTF-8') >= 4 && str_starts_with($token, mb_substr($src, 0, 4, 'UTF-8')))) {
                    $expanded[] = $dst;
                }
            }
        }
        return array_values(array_unique($expanded));
    }

    /** @return array<string,float> */
    private function charTrigramVector(string $text): array
    {
        $clean = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        $len = mb_strlen($clean, 'UTF-8');
        if ($len < 3) {
            return $clean !== '' ? [$clean => 1.0] : [];
        }
        $limit = min($len, 600);
        $vec = [];
        for ($i = 0; $i <= $limit - 3; $i++) {
            $tri = mb_substr($clean, $i, 3, 'UTF-8');
            $vec[$tri] = ($vec[$tri] ?? 0.0) + 1.0;
        }
        foreach ($vec as $k => $count) {
            $vec[$k] = 1.0 + log($count);
        }
        return $vec;
    }

    /** @param array<string,float> $vec */
    private function vectorNorm(array $vec): float
    {
        $sum = 0.0;
        foreach ($vec as $v) {
            $sum += $v * $v;
        }
        return sqrt($sum);
    }
}
