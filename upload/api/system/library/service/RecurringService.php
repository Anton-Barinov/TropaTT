<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use Api\Model\Recurring\RecurringRepository;
use Api\System\Library\Language\LanguageManager;
use Api\System\Library\Language\TranslatableTrait;
use Api\System\Library\Support\Ulid;

final class RecurringService
{
    use TranslatableTrait;

    public function __construct(private readonly RecurringRepository $recurring, LanguageManager $lang)
    {
        $this->lang = $lang;
    }

    public function list(array $filters, int $actorId = 0, ?int $organizationId = null): array
    {
        [$items, $total, $page, $limit] = $this->recurring->list($filters, $actorId, $organizationId);
        $items = array_map(fn(array $item): array => $this->normalizeRule($item, $actorId), $items);

        return [
            'items' => $items,
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int)ceil($total / max(1, $limit)),
                ],
            ],
        ];
    }

    public function create(array $input, int $actorId = 0, ?int $organizationId = null): array
    {
        if (!$this->canUseEntity((string)($input['entity_type'] ?? ''), (string)($input['entity_public_id'] ?? ''), $actorId, $organizationId)) {
            throw new \RuntimeException('RECURRING_ENTITY_FORBIDDEN');
        }
        $publicId = Ulid::generate('rrl');
        $now = gmdate('Y-m-d H:i:s');
        $this->recurring->create([
            'public_id' => $publicId,
            'title' => $this->normalizeTitle($input),
            'entity_type' => (string)$input['entity_type'],
            'entity_public_id' => trim((string)$input['entity_public_id']),
            'rrule' => trim((string)$input['rrule']),
            'is_active' => isset($input['is_active']) && (int)$input['is_active'] === 0 ? 0 : 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $organizationId);

        return $this->get($publicId, $actorId, $organizationId) ?? ['public_id' => $publicId];
    }

    public function get(string $publicId, int $actorId = 0, ?int $organizationId = null): ?array
    {
        $item = $this->recurring->findByPublicId($publicId, $actorId, $organizationId);
        if (!$item) {
            return null;
        }

        return $this->normalizeRule($item, $actorId);
    }

    /** @return array<string,mixed>|string|null */
    public function update(string $publicId, array $input, int $actorId = 0, ?int $organizationId = null): array|string|null
    {
        $existing = $this->recurring->findByPublicId($publicId, $actorId, $organizationId);
        if (!$existing) {
            return null;
        }

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input) && (int)$input['row_version'] > 0) {
            $expectedRowVersion = (int)$input['row_version'];
            if ($expectedRowVersion !== (int)($existing['row_version'] ?? 0)) {
                return 'ROW_VERSION_CONFLICT';
            }
        }

        $set = ['updated_at' => gmdate('Y-m-d H:i:s')];
        if (array_key_exists('entity_type', $input)) {
            $set['entity_type'] = (string)$input['entity_type'];
        }
        if (array_key_exists('title', $input)) {
            $set['title'] = $this->normalizeTitle($input);
        }
        if (array_key_exists('entity_public_id', $input)) {
            $entityType = (string)($input['entity_type'] ?? $existing['entity_type'] ?? '');
            $entityId = trim((string)$input['entity_public_id']);
            if (!$this->canUseEntity($entityType, $entityId, $actorId, $organizationId)) {
                throw new \RuntimeException('RECURRING_ENTITY_FORBIDDEN');
            }
            $set['entity_public_id'] = $entityId;
        }
        if (array_key_exists('entity_type', $input) && !array_key_exists('entity_public_id', $input)) {
            if (!$this->canUseEntity((string)$input['entity_type'], (string)($existing['entity_public_id'] ?? ''), $actorId, $organizationId)) {
                throw new \RuntimeException('RECURRING_ENTITY_FORBIDDEN');
            }
        }
        if (array_key_exists('rrule', $input)) {
            $set['rrule'] = trim((string)$input['rrule']);
        }
        if (array_key_exists('is_active', $input)) {
            $set['is_active'] = ((int)$input['is_active'] === 0) ? 0 : 1;
        }

        $updated = $this->recurring->updateByPublicId($publicId, $set, $actorId, $organizationId, $expectedRowVersion);
        if (!$updated && $expectedRowVersion !== null) {
            return 'ROW_VERSION_CONFLICT';
        }
        return $this->get($publicId, $actorId, $organizationId);
    }

    /** @return array<string,mixed>|string|null */
    public function pause(string $publicId, int $actorId = 0, ?int $organizationId = null, ?int $expectedRowVersion = null): array|string|null
    {
        return $this->setActive($publicId, false, $actorId, $organizationId, $expectedRowVersion);
    }

    /** @return array<string,mixed>|string|null */
    public function resume(string $publicId, int $actorId = 0, ?int $organizationId = null, ?int $expectedRowVersion = null): array|string|null
    {
        return $this->setActive($publicId, true, $actorId, $organizationId, $expectedRowVersion);
    }

    /** @return array<string,mixed>|string|null */
    private function setActive(string $publicId, bool $active, int $actorId, ?int $organizationId, ?int $expectedRowVersion): array|string|null
    {
        $existing = $this->recurring->findByPublicId($publicId, $actorId, $organizationId);
        if (!$existing) {
            return null;
        }
        if ($expectedRowVersion !== null && $expectedRowVersion !== (int)($existing['row_version'] ?? 0)) {
            return 'ROW_VERSION_CONFLICT';
        }
        $ok = $this->recurring->updateByPublicId($publicId, [
            'is_active' => $active ? 1 : 0,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], $actorId, $organizationId, $expectedRowVersion);
        if (!$ok) {
            return $expectedRowVersion !== null ? 'ROW_VERSION_CONFLICT' : null;
        }

        return $this->get($publicId, $actorId, $organizationId);
    }

    public function delete(string $publicId, int $actorId = 0, ?int $organizationId = null): bool
    {
        if ($this->get($publicId, $actorId, $organizationId) === null) return false;
        return $this->recurring->deleteByPublicId($publicId, $actorId, $organizationId);
    }

    public function isValidRrule(string $rrule): bool
    {
        $rrule = trim($rrule);
        if (!preg_match('/(^|;)FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)(;|$)/i', $rrule)) {
            return false;
        }

        try {
            $parser = new RruleParser($rrule);
            return in_array($parser->getFrequency(), ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true);
        } catch (\Throwable $e) {
            AppLog::error('[RecurringService::isValidRrule] ' . $e->getMessage());
            return false;
        }
    }

    public function canUseEntity(string $entityType, string $entityPublicId, int $actorId = 0, ?int $organizationId = null): bool
    {
        return $this->recurring->canUseEntity($entityType, $entityPublicId, $actorId, $organizationId);
    }

    private function normalizeRule(array $item, int $actorId = 0): array
    {
        $item['is_active'] = (int)($item['is_active'] ?? 1) === 1;
        $item['entity_title'] = $this->recurring->resolveEntityTitle(
            (string)($item['entity_type'] ?? ''),
            (string)($item['entity_public_id'] ?? '')
        );
        $item['title'] = trim((string)($item['title'] ?? ''));
        if ($item['title'] === '' || preg_match('/^' . preg_quote($this->t('recurring/messages.title_prefix'), '/') . ':\s*(task|project|reminder|calendar_event)\s+/i', $item['title'])) {
            $item['title'] = $this->normalizeTitle($item);
        }
        $item['next_run_at'] = $this->nextRunAt($item);

        return $item;
    }

    private function normalizeTitle(array $input): string
    {
        $title = trim((string)($input['title'] ?? ''));
        if ($title !== '') {
            return mb_substr($title, 0, 255);
        }

        $entityType = trim((string)($input['entity_type'] ?? $this->t('recurring/messages.entity_fallback')));
        $entityPublicId = trim((string)($input['entity_public_id'] ?? ''));
        $entityTitle = trim((string)($input['entity_title'] ?? ''));
        if ($entityTitle === '' && $entityPublicId !== '') {
            $entityTitle = (string)($this->recurring->resolveEntityTitle($entityType, $entityPublicId) ?? '');
        }
        if ($entityTitle !== '') {
            $entityLabel = $this->entityTypeLabel($entityType);
            if (mb_stripos($entityTitle, $entityLabel) === 0) {
                return mb_substr($entityTitle, 0, 255);
            }
            return mb_substr($entityLabel . ': ' . $entityTitle, 0, 255);
        }

        return mb_substr($this->t('recurring/messages.default_title'), 0, 255);
    }

    private function entityTypeLabel(string $entityType): string
    {
        return match (trim($entityType)) {
            'task' => $this->t('recurring/messages.entity_task'),
            'project' => $this->t('recurring/messages.entity_project'),
            'reminder' => $this->t('recurring/messages.entity_reminder'),
            'calendar_event' => $this->t('recurring/messages.entity_calendar_event'),
            default => $this->t('recurring/messages.entity_template'),
        };
    }

    private function nextRunAt(array $item): ?string
    {
        $rrule = trim((string)($item['rrule'] ?? ''));
        if ($rrule === '') {
            return null;
        }

        try {
            $appTimezone = new \DateTimeZone(date_default_timezone_get());
            // last_processed_at is written by the processor as company-local
            // wall clock; created_at is a UTC database timestamp. Normalize
            // both to the application timezone before computing the next
            // occurrence. Parsing the local value as UTC and rebuilding it in
            // the default zone shifted monthly rules by the UTC offset.
            $from = $this->parseLocalDate((string)($item['last_processed_at'] ?? ''), $appTimezone)
                ?? $this->parseUtcDate((string)($item['created_at'] ?? ''))?->setTimezone($appTimezone)
                ?? new \DateTimeImmutable('now', $appTimezone);
            $next = (new RruleParser($rrule))->getNextDueDate($from);
            if ($next === null) {
                return null;
            }
            return $next->setTimezone($appTimezone)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            AppLog::error('[RecurringService::nextRunAt] ' . $e->getMessage());
            return null;
        }
    }

    private function parseLocalDate(string $value, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, $timezone);
        } catch (\Throwable $e) {
            AppLog::error('[RecurringService::parseLocalDate] ' . $e->getMessage());
            return null;
        }
    }

    private function parseUtcDate(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            AppLog::error('[RecurringService::parseUtcDate] ' . $e->getMessage());
            return null;
        }
    }
}
