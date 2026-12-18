<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Agent\AgentExperienceRepository;
use Api\Model\Agent\ProjectLessonRepository;
use Api\System\Library\Logger\JsonLogger;
use InvalidArgumentException;

/**
 * Team project lessons with explicit approval moderation.
 *
 * A lesson belongs to one project and workspace. Project members propose
 * lessons in `pending` state; only a project moderator (project creator,
 * manager, team manager or a workspace-wide project manager) can approve or
 * reject them. Approved lessons are visible to everyone who can read the
 * project. Pending and rejected proposals are visible only to their author and
 * moderators, which prevents unvetted content from poisoning team knowledge.
 */
final class ProjectLessonService
{
    private const STATUSES = ['pending', 'approved', 'rejected'];
    private const MAX_TITLE = 200;
    private const MAX_SITUATION = 4000;
    private const MAX_LESSON = 4000;
    private const MAX_TAGS = 20;
    private const MAX_TAG_LENGTH = 48;
    private const MAX_TRANSFER_KEY = 160;
    private const MAX_QUERY = 500;
    private const MAX_NOTE = 1000;

    public function __construct(
        private readonly ProjectLessonRepository $repo,
        private readonly ProjectService $projects,
        private readonly JsonLogger $logger,
        private readonly string $requestId,
        private readonly ?AgentExperienceRepository $experience = null,
    ) {
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(
        int $organizationId,
        array $actor,
        string $projectPublicId,
        array $filters = [],
        int $limit = 20,
        int $offset = 0
    ): array {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        $project = $this->resolveProject($organizationId, $actor, $projectPublicId);
        if (isset($project['error'])) {
            return $project;
        }
        $isModerator = (bool)($project['is_moderator'] ?? false);

        try {
            $normalized = $this->normalizeFilters($filters);
            $limit = max(1, min(100, $limit));
            $offset = max(0, min(100000, $offset));
            $result = $this->repo->listByProject(
                $organizationId,
                $projectPublicId,
                $normalized,
                $actorId,
                $isModerator,
                $limit,
                $offset
            );
            return [
                'items' => array_map(
                    fn(array $row): array => $this->formatLesson($row, $actorId, $isModerator),
                    $result['items']
                ),
                'total' => (int)$result['total'],
                'limit' => $limit,
                'offset' => $offset,
                'project_public_id' => $projectPublicId,
                'can_moderate' => $isModerator,
            ];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function get(int $organizationId, array $actor, string $publicId): array
    {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        $resolved = $this->resolveLesson($organizationId, $actor, $actorId, $publicId);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        return [
            'lesson' => $this->formatLesson($resolved['row'], $actorId, (bool)$resolved['is_moderator']),
        ];
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function propose(int $organizationId, array $actor, string $projectPublicId, array $input): array
    {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        $project = $this->resolveProject($organizationId, $actor, $projectPublicId);
        if (isset($project['error'])) {
            return $project;
        }
        $isModerator = (bool)($project['is_moderator'] ?? false);

        try {
            $fields = $this->normalizeCreateFields($input);
            $sourceExperienceId = $this->normalizeSourceExperienceId($input['source_experience_public_id'] ?? null);
            if ($sourceExperienceId !== null) {
                $this->assertSourceExperienceOwned($sourceExperienceId, $organizationId, $actorId);
            }
            $now = gmdate('Y-m-d H:i:s');
            $publicId = 'pls_' . bin2hex(random_bytes(8));
            $this->repo->insert([
                'public_id' => $publicId,
                'organization_id' => $organizationId,
                'project_public_id' => $projectPublicId,
                'title' => $fields['title'],
                'situation' => $fields['situation'],
                'lesson' => $fields['lesson'],
                'tags_json' => $fields['tags_json'],
                'transfer_key' => $fields['transfer_key'],
                'source_experience_public_id' => $sourceExperienceId,
                'status' => 'pending',
                'proposed_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->logger->info('project_lesson_proposed', [
                'organization_id' => $organizationId,
                'project_public_id' => $projectPublicId,
                'public_id' => $publicId,
                'actor_user_id' => $actorId,
                'request_id' => $this->requestId,
            ]);
            $row = $this->repo->findByPublicId($organizationId, $publicId);
            return ['lesson' => $this->formatLesson($row ?? [], $actorId, $isModerator)];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function update(
        int $organizationId,
        array $actor,
        string $publicId,
        int $expectedRowVersion,
        array $input
    ): array {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_LESSON_ROW_VERSION'];
        }
        $resolved = $this->resolveLesson($organizationId, $actor, $actorId, $publicId);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $row = $resolved['row'];
        $isModerator = (bool)$resolved['is_moderator'];
        $isAuthor = (int)($row['proposed_by_user_id'] ?? 0) === $actorId;
        $status = (string)($row['status'] ?? 'pending');

        if (!$isModerator) {
            if (!$isAuthor || $status === 'approved') {
                return ['error' => 'LESSON_FORBIDDEN'];
            }
        }

        try {
            $fields = $this->normalizeUpdateFields($input);
            if (array_key_exists('source_experience_public_id', $fields)) {
                $existingSource = ($row['source_experience_public_id'] ?? null) !== null && $row['source_experience_public_id'] !== ''
                    ? (string)$row['source_experience_public_id']
                    : null;
                $newSource = $fields['source_experience_public_id'];
                if (!$isAuthor) {
                    if ($newSource !== $existingSource) {
                        return ['error' => 'LESSON_SOURCE_FORBIDDEN'];
                    }
                    unset($fields['source_experience_public_id']);
                } elseif ($newSource === $existingSource) {
                    unset($fields['source_experience_public_id']);
                } elseif ($newSource !== null) {
                    $this->assertSourceExperienceOwned($newSource, $organizationId, $actorId);
                }
            }
            if ($fields === []) {
                return ['error' => 'INVALID_LESSON_UPDATE'];
            }
            if (!$isModerator && $status === 'rejected') {
                $fields['status'] = 'pending';
                $fields['reviewed_by_user_id'] = null;
                $fields['reviewed_at'] = null;
                $fields['review_note'] = null;
            }
            $result = $this->repo->updateByPublicId(
                $organizationId,
                $publicId,
                $expectedRowVersion,
                $fields,
                gmdate('Y-m-d H:i:s')
            );
            if ($result['status'] === 'not_found') {
                return ['error' => 'LESSON_NOT_FOUND'];
            }
            if ($result['status'] === 'conflict') {
                return [
                    'error' => 'LESSON_VERSION_CONFLICT',
                    'current_row_version' => $result['current_row_version'],
                ];
            }
            $this->logger->info('project_lesson_updated', [
                'organization_id' => $organizationId,
                'project_public_id' => $row['project_public_id'] ?? '',
                'public_id' => $publicId,
                'actor_user_id' => $actorId,
                'fields' => array_keys($fields),
                'resubmitted' => !$isModerator && $status === 'rejected',
                'request_id' => $this->requestId,
            ]);
            return ['lesson' => $this->formatLesson($result['row'] ?? [], $actorId, $isModerator)];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function approve(
        int $organizationId,
        array $actor,
        string $publicId,
        int $expectedRowVersion,
        ?string $note = null
    ): array {
        return $this->review($organizationId, $actor, $publicId, $expectedRowVersion, 'approved', $note);
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function reject(
        int $organizationId,
        array $actor,
        string $publicId,
        int $expectedRowVersion,
        ?string $note = null
    ): array {
        return $this->review($organizationId, $actor, $publicId, $expectedRowVersion, 'rejected', $note);
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    public function delete(int $organizationId, array $actor, string $publicId): array
    {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_LESSON_ID'];
        }
        $resolved = $this->resolveLesson($organizationId, $actor, $actorId, $publicId);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $row = $resolved['row'];
        $isModerator = (bool)$resolved['is_moderator'];
        $isAuthor = (int)($row['proposed_by_user_id'] ?? 0) === $actorId;
        $status = (string)($row['status'] ?? 'pending');
        if (!$isModerator) {
            if (!$isAuthor || $status === 'approved') {
                return ['error' => 'LESSON_FORBIDDEN'];
            }
        }
        $deleted = $this->repo->softDeleteByPublicId($organizationId, $publicId, gmdate('Y-m-d H:i:s'));
        if (!$deleted) {
            return ['error' => 'LESSON_NOT_FOUND'];
        }
        $this->logger->info('project_lesson_deleted', [
            'organization_id' => $organizationId,
            'project_public_id' => $row['project_public_id'] ?? '',
            'public_id' => $publicId,
            'actor_user_id' => $actorId,
            'request_id' => $this->requestId,
        ]);
        return ['deleted' => true];
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    private function review(
        int $organizationId,
        array $actor,
        string $publicId,
        int $expectedRowVersion,
        string $targetStatus,
        ?string $note
    ): array {
        $context = $this->actorContext($organizationId, $actor);
        if ($context === null) {
            return ['error' => 'LESSON_ACCESS_DENIED'];
        }
        [$actor, $actorId] = $context;
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_LESSON_ROW_VERSION'];
        }
        $resolved = $this->resolveLesson($organizationId, $actor, $actorId, $publicId);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $row = $resolved['row'];
        if (!$resolved['is_moderator']) {
            return ['error' => 'LESSON_MODERATOR_REQUIRED'];
        }
        $currentVersion = (int)($row['row_version'] ?? 1);
        if ($currentVersion !== $expectedRowVersion) {
            return ['error' => 'LESSON_VERSION_CONFLICT', 'current_row_version' => $currentVersion];
        }
        $status = (string)($row['status'] ?? 'pending');
        if ($status !== 'pending') {
            return ['error' => 'LESSON_INVALID_STATE', 'current_status' => $status];
        }
        try {
            $cleanNote = $this->normalizeNote($note, $targetStatus === 'rejected');
            $now = gmdate('Y-m-d H:i:s');
            $result = $this->repo->updateByPublicId(
                $organizationId,
                $publicId,
                $expectedRowVersion,
                [
                    'status' => $targetStatus,
                    'reviewed_by_user_id' => $actorId,
                    'reviewed_at' => $now,
                    'review_note' => $cleanNote,
                ],
                $now
            );
            if ($result['status'] === 'not_found') {
                return ['error' => 'LESSON_NOT_FOUND'];
            }
            if ($result['status'] === 'conflict') {
                return [
                    'error' => 'LESSON_VERSION_CONFLICT',
                    'current_row_version' => $result['current_row_version'],
                ];
            }
            $this->logger->info($targetStatus === 'approved' ? 'project_lesson_approved' : 'project_lesson_rejected', [
                'organization_id' => $organizationId,
                'project_public_id' => $row['project_public_id'] ?? '',
                'public_id' => $publicId,
                'actor_user_id' => $actorId,
                'request_id' => $this->requestId,
            ]);
            return ['lesson' => $this->formatLesson($result['row'] ?? [], $actorId, true)];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{0:array<string,mixed>,1:int}|null
     */
    private function actorContext(int $organizationId, array $actor): ?array
    {
        $actorId = (int)($actor['id'] ?? 0);
        if ($organizationId <= 0 || $actorId <= 0 || !empty($actor['is_external'])) {
            return null;
        }
        $actor['organization_id'] = $organizationId;
        return [$actor, $actorId];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    private function resolveProject(int $organizationId, array $actor, string $projectPublicId): array
    {
        if (preg_match('/\Aprj_[A-Za-z0-9]{1,60}\z/', $projectPublicId) !== 1) {
            return ['error' => 'LESSON_PROJECT_NOT_FOUND'];
        }
        try {
            $project = $this->projects->get($projectPublicId, $actor);
        } catch (\Throwable) {
            $project = null;
        }
        if (!is_array($project) || $project === []) {
            return ['error' => 'LESSON_PROJECT_NOT_FOUND'];
        }
        return [
            'project' => $project,
            'is_moderator' => $this->projects->canManage($project, $actor),
        ];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    private function resolveLesson(int $organizationId, array $actor, int $actorId, string $publicId): array
    {
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_LESSON_ID'];
        }
        $row = $this->repo->findByPublicId($organizationId, $publicId);
        if ($row === null) {
            return ['error' => 'LESSON_NOT_FOUND'];
        }
        $project = $this->resolveProject($organizationId, $actor, (string)($row['project_public_id'] ?? ''));
        if (isset($project['error'])) {
            return ['error' => 'LESSON_NOT_FOUND'];
        }
        $isModerator = (bool)($project['is_moderator'] ?? false);
        $status = (string)($row['status'] ?? 'pending');
        $isAuthor = (int)($row['proposed_by_user_id'] ?? 0) === $actorId;
        if ($status !== 'approved' && !$isModerator && !$isAuthor) {
            return ['error' => 'LESSON_NOT_FOUND'];
        }
        return [
            'row' => $row,
            'is_moderator' => $isModerator,
            'project' => $project['project'] ?? [],
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string|null>
     */
    private function normalizeCreateFields(array $input): array
    {
        return [
            'title' => $this->normalizeTitle($input['title'] ?? null),
            'situation' => $this->normalizeSituation($input['situation'] ?? null),
            'lesson' => $this->normalizeLessonText($input['lesson'] ?? null),
            'tags_json' => $this->encodeTags($this->normalizeTags($input['tags'] ?? [])),
            'transfer_key' => $this->normalizeTransferKey($input['transfer_key'] ?? null),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string|null>
     */
    private function normalizeUpdateFields(array $input): array
    {
        $fields = [];
        if (array_key_exists('title', $input)) {
            $fields['title'] = $this->normalizeTitle($input['title']);
        }
        if (array_key_exists('situation', $input)) {
            $fields['situation'] = $this->normalizeSituation($input['situation']);
        }
        if (array_key_exists('lesson', $input)) {
            $fields['lesson'] = $this->normalizeLessonText($input['lesson']);
        }
        if (array_key_exists('tags', $input)) {
            $fields['tags_json'] = $this->encodeTags($this->normalizeTags($input['tags']));
        }
        if (array_key_exists('transfer_key', $input)) {
            $fields['transfer_key'] = $this->normalizeTransferKey($input['transfer_key']);
        }
        if (array_key_exists('source_experience_public_id', $input)) {
            $fields['source_experience_public_id'] = $this->normalizeSourceExperienceId($input['source_experience_public_id']);
        }
        return $fields;
    }

    /** @param array<string,mixed> $filters @return array<string,string> */
    private function normalizeFilters(array $filters): array
    {
        $normalized = [];
        $status = $filters['status'] ?? 'approved';
        if ($status === null || (is_string($status) && trim($status) === '')) {
            $status = 'approved';
        }
        if (!is_string($status)) {
            throw new InvalidArgumentException('INVALID_LESSON_STATUS');
        }
        $status = strtolower(trim($status));
        if (!in_array($status, array_merge(self::STATUSES, ['all']), true)) {
            throw new InvalidArgumentException('INVALID_LESSON_STATUS');
        }
        $normalized['status'] = $status;

        $query = $filters['query'] ?? null;
        if (is_string($query) && trim($query) !== '') {
            $query = trim($query);
            if (!$this->validUtf8($query) || str_contains($query, "\0") || mb_strlen($query, 'UTF-8') > self::MAX_QUERY) {
                throw new InvalidArgumentException('INVALID_LESSON_QUERY');
            }
            $normalized['query'] = $query;
        }
        $tag = $filters['tag'] ?? null;
        if (is_string($tag) && trim($tag) !== '') {
            $tags = $this->normalizeTags([$tag]);
            $normalized['tag'] = $tags[0] ?? '';
        }
        $transfer = $filters['transfer_key'] ?? null;
        if (is_string($transfer) && trim($transfer) !== '') {
            $normalized['transfer_key'] = $this->normalizeTransferKey($transfer);
        }
        return $normalized;
    }

    private function normalizeTitle(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_LESSON_TITLE');
        }
        $value = trim($value);
        if ($value === '' || !$this->validUtf8($value) || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > self::MAX_TITLE) {
            throw new InvalidArgumentException('INVALID_LESSON_TITLE');
        }
        return $value;
    }

    private function normalizeSituation(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_LESSON_SITUATION');
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!$this->validUtf8($value) || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > self::MAX_SITUATION) {
            throw new InvalidArgumentException('INVALID_LESSON_SITUATION');
        }
        return $value;
    }

    private function normalizeLessonText(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_LESSON_TEXT');
        }
        $value = trim($value);
        if ($value === '' || !$this->validUtf8($value) || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > self::MAX_LESSON) {
            throw new InvalidArgumentException('INVALID_LESSON_TEXT');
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
            throw new InvalidArgumentException('INVALID_LESSON_TAGS');
        }
        $tags = [];
        foreach ($value as $raw) {
            if (!is_string($raw)) {
                throw new InvalidArgumentException('INVALID_LESSON_TAGS');
            }
            $tag = mb_strtolower(trim($raw), 'UTF-8');
            if ($tag === '') {
                continue;
            }
            if (!$this->validUtf8($tag) || mb_strlen($tag, 'UTF-8') > self::MAX_TAG_LENGTH
                || preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}._:-]*\z/u', $tag) !== 1) {
                throw new InvalidArgumentException('INVALID_LESSON_TAGS');
            }
            if (!in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }
        if (count($tags) > self::MAX_TAGS) {
            throw new InvalidArgumentException('INVALID_LESSON_TAGS');
        }
        return array_values($tags);
    }

    /** @param list<string> $tags */
    private function encodeTags(array $tags): string
    {
        return (string)json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function normalizeTransferKey(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_LESSON_TRANSFER_KEY');
        }
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!$this->validUtf8($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException('INVALID_LESSON_TRANSFER_KEY');
        }
        $value = mb_strtolower((string)preg_replace('/\s+/u', ' ', $value), 'UTF-8');
        if (mb_strlen($value, 'UTF-8') > self::MAX_TRANSFER_KEY || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException('INVALID_LESSON_TRANSFER_KEY');
        }
        return $value;
    }

    private function normalizeNote(?string $note, bool $required): ?string
    {
        if ($note === null) {
            if ($required) {
                throw new InvalidArgumentException('INVALID_LESSON_NOTE');
            }
            return null;
        }
        $note = trim($note);
        if ($note === '') {
            if ($required) {
                throw new InvalidArgumentException('INVALID_LESSON_NOTE');
            }
            return null;
        }
        if (!$this->validUtf8($note) || str_contains($note, "\0") || mb_strlen($note, 'UTF-8') > self::MAX_NOTE) {
            throw new InvalidArgumentException('INVALID_LESSON_NOTE');
        }
        return $note;
    }

    private function normalizeSourceExperienceId(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_LESSON_SOURCE_EXPERIENCE');
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/\Aexp_[A-Za-z0-9]{1,60}\z/', $value) !== 1) {
            throw new InvalidArgumentException('INVALID_LESSON_SOURCE_EXPERIENCE');
        }
        return $value;
    }

    private function assertSourceExperienceOwned(string $sourceId, int $organizationId, int $actorId): void
    {
        if ($this->experience === null
            || $this->experience->findByPublicId($organizationId, $actorId, $sourceId) === null) {
            throw new InvalidArgumentException('LESSON_SOURCE_EXPERIENCE_NOT_FOUND');
        }
    }

    private function validPublicId(string $publicId): bool
    {
        return preg_match('/\Apls_[A-Za-z0-9]{1,60}\z/', $publicId) === 1;
    }

    private function validUtf8(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8');
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function formatLesson(array $row, int $actorId, bool $isModerator): array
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
        $status = (string)($row['status'] ?? 'pending');
        $isAuthor = (int)($row['proposed_by_user_id'] ?? 0) === $actorId;
        $canEdit = $isModerator || ($isAuthor && in_array($status, ['pending', 'rejected'], true));
        $canDelete = $isModerator || ($isAuthor && in_array($status, ['pending', 'rejected'], true));
        $includeReview = $isModerator || $isAuthor;
        $transferKey = (string)($row['transfer_key'] ?? '');
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'project_public_id' => (string)($row['project_public_id'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'situation' => ($row['situation'] ?? null) !== null ? (string)$row['situation'] : null,
            'lesson' => (string)($row['lesson'] ?? ''),
            'tags' => $tags,
            'transfer_key' => $transferKey !== '' ? $transferKey : null,
            'source_experience_public_id' => ($row['source_experience_public_id'] ?? null) !== null && $row['source_experience_public_id'] !== ''
                ? (string)$row['source_experience_public_id']
                : null,
            'status' => $status,
            'proposed_by_user_public_id' => (string)($row['proposed_by_user_public_id'] ?? ''),
            'proposed_by_name' => (string)($row['proposed_by_name'] ?? ''),
            'reviewed_by_user_public_id' => ($row['reviewed_by_user_public_id'] ?? null) !== null ? (string)$row['reviewed_by_user_public_id'] : null,
            'reviewed_by_name' => ($row['reviewed_by_name'] ?? null) !== null ? (string)$row['reviewed_by_name'] : null,
            'reviewed_at' => ($row['reviewed_at'] ?? null) !== null ? (string)$row['reviewed_at'] : null,
            'review_note' => $includeReview && ($row['review_note'] ?? null) !== null ? (string)$row['review_note'] : null,
            'row_version' => (int)($row['row_version'] ?? 1),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
            'permissions' => [
                'can_edit' => $canEdit,
                'can_delete' => $canDelete,
                'can_moderate' => $isModerator,
                'can_review' => $isModerator && $status === 'pending',
            ],
        ];
    }
}
