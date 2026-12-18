<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Calendar\CalendarEventRepository;
use Api\Model\Common\UserRepository;
use Api\Model\Project\ProjectRepository;
use Api\Model\Reminder\ReminderRepository;
use Api\Model\Task\TaskRepository;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Support\Ulid;

final class CalendarService
{
    public function __construct(
        private readonly CalendarEventRepository $events,
        private readonly TaskRepository $tasks,
        private readonly ProjectRepository $projects,
        private readonly ReminderRepository $reminders,
        private readonly JsonLogger $logger,
        private readonly ?NotificationService $notifications = null,
        private readonly ?UserRepository $users = null,
        private readonly ?\Api\System\Library\Module\DomainEventPublisher $domainEvents = null,
        private readonly ?\PDO $pdo = null
    ) {
    }

    public static function normalizeToUtc(string $datetime, ?string $timezone = null): string
    {
        $raw = trim($datetime);
        if ($raw === '') {
            return $raw;
        }
        try {
            if (preg_match('/(?:Z|[+-]\d{2}(?::?\d{2})?)$/i', $raw)) {
                $dt = new \DateTimeImmutable($raw);
            } elseif (!empty($timezone) && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
                $dt = new \DateTimeImmutable($raw, new \DateTimeZone($timezone));
            } else {
                $dt = new \DateTimeImmutable($raw, new \DateTimeZone('UTC'));
            }
            return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $raw;
        }
    }

    private function resolveAttendeeUserIds(array $input, array $actor): array
    {
        $raw = $input['attendees'] ?? $input['attendee_user_ids'] ?? $input['attendee_public_ids'] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $id = (int)$item;
                if ($id > 0) {
                    $ids[] = $id;
                }
            } elseif (is_string($item) && str_starts_with($item, 'usr_')) {
                if ($this->users !== null) {
                    $u = $this->users->findByPublicIdInOrganization($item, $this->organizationId($actor));
                    if (!$u) {
                        $u = $this->users->findByPublicId($item);
                    }
                    if ($u && !empty($u['id'])) {
                        $ids[] = (int)$u['id'];
                    }
                }
            } elseif (is_array($item)) {
                if (!empty($item['id'])) {
                    $ids[] = (int)$item['id'];
                } elseif (!empty($item['user_id'])) {
                    $ids[] = (int)$item['user_id'];
                } elseif (!empty($item['public_id']) && is_string($item['public_id']) && $this->users !== null) {
                    $u = $this->users->findByPublicIdInOrganization($item['public_id'], $this->organizationId($actor));
                    if (!$u) {
                        $u = $this->users->findByPublicId($item['public_id']);
                    }
                    if ($u && !empty($u['id'])) {
                        $ids[] = (int)$u['id'];
                    }
                }
            }
        }
        return array_values(array_unique($ids));
    }

    public function listEvents(array $filters, array $actor): array
    {
        [$items, $total, $page, $limit] = $this->events->listByUser(
            (int)$actor['id'],
            (bool)($actor['is_root'] ?? false),
            $filters,
            isset($actor['organization_id']) ? (int)$actor['organization_id'] : null
        );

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

    public function createEvent(array $input, array $actor, ?array $trustedSource = null)
    {
        $projectId = null;
        if (!empty($input['project_public_id'])) {
            $project = $this->projects->findByPublicId((string)$input['project_public_id']);
            if (!$project || !$this->canAccessProject($project, $actor)) {
                return 'PROJECT_NOT_FOUND';
            }
            $projectId = (int)$project['id'];
        }

        $taskId = null;
        if (!empty($input['task_public_id'])) {
            $task = $this->tasks->findByPublicId((string)$input['task_public_id']);
            if (!$task || !$this->canAccessTask($task, $actor)) {
                return 'TASK_NOT_FOUND';
            }
            $taskId = (int)$task['id'];
        }

        $publicId = Ulid::generate('evt');
        $sourceType = null;
        $sourceOwnerUserId = null;
        $sourceExternalId = null;
        if ($trustedSource !== null) {
            $sourceType = trim((string)($trustedSource['source_type'] ?? ''));
            $sourceOwnerUserId = (int)($trustedSource['source_owner_user_id'] ?? 0);
            $sourceExternalId = trim((string)($trustedSource['source_external_id'] ?? ''));
            $allowedTrustedSources = ['public_form_booking', 'zoom', 'outlook_calendar'];
            if (!in_array($sourceType, $allowedTrustedSources, true) || $sourceOwnerUserId < 1 || $sourceExternalId === '' || strlen($sourceExternalId) > 255 || preg_match('/[\\x00-\\x1F\\x7F]/', $sourceExternalId) === 1
                || (in_array($sourceType, ['zoom', 'outlook_calendar'], true) && $sourceOwnerUserId !== (int)($actor['id'] ?? 0))) {
                throw new \InvalidArgumentException('Trusted calendar source metadata is invalid.');
            }
        }
        $timezone = isset($input['timezone']) && is_string($input['timezone']) ? trim($input['timezone']) : null;
        $startsAt = self::normalizeToUtc((string)$input['starts_at'], $timezone);
        $endsAt = self::normalizeToUtc((string)($input['ends_at'] ?? $input['starts_at']), $timezone);
        $now = gmdate('Y-m-d H:i:s');
        // Trusted migration adapters may preserve a mapped owner, but only a
        // root actor may assign an event to another CRM user. Public callers
        // continue to get the historical behavior: actor owns the event.
        $ownerUserId = (int)($actor['id'] ?? 0);
        if ((bool)($actor['is_root'] ?? false) && (int)($input['owner_user_id'] ?? 0) > 0) {
            $ownerUserId = (int)$input['owner_user_id'];
        }

        if (!$this->pdo instanceof \PDO) {
            throw new \RuntimeException('Calendar event creation requires an available transaction boundary.');
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        $sourceEventId = $publicId;
        $organizationId = $this->organizationId($actor);
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }
        $useStrictOutbox = $organizationId !== null && $organizationId > 0 && $this->domainEvents !== null;
        try {
            $attendeeUserIds = $this->resolveAttendeeUserIds($input, $actor);
            $conflictUserIds = array_values(array_unique(array_filter(array_merge(
                [$ownerUserId],
                $attendeeUserIds,
                $sourceOwnerUserId !== null ? [$sourceOwnerUserId] : []
            ), static fn(int $id): bool => $id > 0)));
            $eventId = $this->events->create([
                'public_id' => $publicId,
                'title' => trim((string)$input['title']),
                'description' => trim((string)($input['description'] ?? '')),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'owner_user_id' => $ownerUserId,
                'project_id' => $projectId,
                'task_id' => $taskId,
                'organization_id' => $organizationId,
                'source_type' => $sourceType,
                'source_owner_user_id' => $sourceOwnerUserId,
                'source_external_id' => $sourceExternalId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $conflictUserIds);
            if ((int)$eventId < 1) {
                if ($ownsTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return 'BOOKING_CONFLICT';
            }

            if ($attendeeUserIds !== []) {
                $this->events->syncAttendees($eventId, $attendeeUserIds);
            }

            $createdEvent = $this->events->findByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $organizationId);
            if (!is_array($createdEvent)) {
                throw new \RuntimeException('Calendar event could not be read back within its transaction.');
            }
            if ($useStrictOutbox) {
                $hookPayload = $this->domainEvents->enqueueTransactional(
                    ModuleEvents::CALENDAR_EVENT_CREATED,
                    $this->calendarEventPayload($createdEvent, $publicId),
                    $actor,
                    $organizationId,
                    $sourceEventId
                );
            }
            if ($ownsTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($ownsTransaction) {
            $this->dispatchCreatedAfterCommit($createdEvent, $actor);
        }

        return $createdEvent;
    }

    /** Dispatch effects deferred by a caller-owned calendar transaction. */
    public function dispatchCreatedAfterCommit(array $createdEvent, array $actor): void
    {
        if ($this->pdo instanceof \PDO && $this->pdo->inTransaction()) {
            throw new \RuntimeException('Calendar post-commit effects cannot run before the outer transaction commits.');
        }
        $publicId = trim((string)($createdEvent['public_id'] ?? ''));
        if ($publicId === '') {
            throw new \InvalidArgumentException('Created calendar event is missing its public ID.');
        }
        $organizationId = $this->organizationId($actor);
        $payload = $this->calendarEventPayload($createdEvent, $publicId);
        if ($organizationId !== null && $organizationId > 0 && $this->domainEvents !== null) {
            $eventPayload = $this->domainEvents->transactionalPayload($payload, $actor, $organizationId, $publicId);
            $this->domainEvents->dispatchHooksAfterCommit(ModuleEvents::CALENDAR_EVENT_CREATED, $eventPayload);
        } else {
            $this->publishEvent(ModuleEvents::CALENDAR_EVENT_CREATED, $payload, $actor);
        }
        $targetUserIds = $this->calendarEventStakeholderIds($createdEvent, (int)($actor['id'] ?? 0));
        if ($targetUserIds !== []) {
            $this->notifications?->notifyCalendarEventAssigned($createdEvent, $targetUserIds, $actor);
        }
    }

    public function getEvent(string $publicId, array $actor): ?array
    {
        return $this->events->findByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $this->organizationId($actor));
    }

    public function updateEvent(string $publicId, array $input, array $actor)
    {
        $existing = $this->events->findByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $this->organizationId($actor));
        if (!$existing) {
            return null;
        }

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input) && $input['row_version'] !== null && $input['row_version'] !== '') {
            $rawVersion = $input['row_version'];
            if (is_int($rawVersion) || (is_string($rawVersion) && ctype_digit(trim($rawVersion)))) {
                $expectedRowVersion = (int)$rawVersion;
            }
            if ($expectedRowVersion === null || $expectedRowVersion < 1) {
                return 'INVALID_ROW_VERSION';
            }
            if ($expectedRowVersion !== (int)($existing['row_version'] ?? 1)) {
                return 'ROW_VERSION_CONFLICT';
            }
        }

        $set = [];
        if (array_key_exists('title', $input)) {
            $set['title'] = trim((string)$input['title']);
        }
        if (array_key_exists('description', $input)) {
            $set['description'] = trim((string)$input['description']);
        }
        $timezone = isset($input['timezone']) && is_string($input['timezone']) ? trim($input['timezone']) : null;
        if (array_key_exists('starts_at', $input)) {
            $set['starts_at'] = self::normalizeToUtc((string)$input['starts_at'], $timezone);
        }
        if (array_key_exists('ends_at', $input)) {
            $set['ends_at'] = self::normalizeToUtc((string)$input['ends_at'], $timezone);
        }
        if (array_key_exists('project_public_id', $input)) {
            if ($input['project_public_id'] === null || $input['project_public_id'] === '') {
                $set['project_id'] = null;
            } else {
                $project = $this->projects->findByPublicId((string)$input['project_public_id']);
                if (!$project || !$this->canAccessProject($project, $actor)) {
                    return 'PROJECT_NOT_FOUND';
                }
                $set['project_id'] = (int)$project['id'];
            }
        }
        if (array_key_exists('task_public_id', $input)) {
            if ($input['task_public_id'] === null || $input['task_public_id'] === '') {
                $set['task_id'] = null;
            } else {
                $task = $this->tasks->findByPublicId((string)$input['task_public_id']);
                if (!$task || !$this->canAccessTask($task, $actor)) {
                    return 'TASK_NOT_FOUND';
                }
                $set['task_id'] = (int)$task['id'];
            }
        }

        $attendeesTouched = array_key_exists('attendees', $input)
            || array_key_exists('attendee_user_ids', $input)
            || array_key_exists('attendee_public_ids', $input);
        $attendeeUserIds = $attendeesTouched ? $this->resolveAttendeeUserIds($input, $actor) : null;
        if ($set !== [] || $attendeesTouched) {
            $set['updated_at'] = gmdate('Y-m-d H:i:s');
            $updateResult = $this->events->updateWithBookingGuard($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $set, $this->organizationId($actor), $attendeeUserIds, $expectedRowVersion);
            if ($updateResult === 'booking_conflict') return 'BOOKING_CONFLICT';
            if ($updateResult === 'version_conflict') return 'ROW_VERSION_CONFLICT';
        }
        if ($attendeesTouched) {
            // Attendee synchronization is performed inside the same locked writer transaction.
        }

        $this->logger->audit([
            'action' => 'calendar_event_updated',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'calendar_event',
            'entity_public_id' => $publicId,
            'changes' => $set,
        ]);

        $updatedEvent = $this->events->findByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $this->organizationId($actor));
        if (is_array($updatedEvent) && ($set !== [] || $attendeesTouched)) {
            $this->publishEvent(
                ModuleEvents::CALENDAR_EVENT_UPDATED,
                $this->calendarEventPayload($updatedEvent, $publicId, ['changed_fields' => array_keys($set)]),
                $actor
            );
            $targetUserIds = $this->calendarEventStakeholderIds($updatedEvent, (int)($actor['id'] ?? 0));
            if ($targetUserIds !== []) {
                $this->notifications?->notifyCalendarEventUpdated($updatedEvent, $targetUserIds, $actor);
            }
        }

        return $updatedEvent;
    }

    public function deleteEvent(string $publicId, array $actor): bool
    {
        $existing = $this->events->findByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $this->organizationId($actor));
        $ok = $this->events->deleteByPublicId($publicId, (int)$actor['id'], (bool)($actor['is_root'] ?? false), $this->organizationId($actor));
        if ($ok) {
            $this->logger->audit([
                'action' => 'calendar_event_deleted',
                'actor_public_id' => $actor['public_id'] ?? null,
                'entity_type' => 'calendar_event',
                'entity_public_id' => $publicId,
            ]);

            $this->publishEvent(ModuleEvents::CALENDAR_EVENT_DELETED, $this->calendarEventPayload($existing, $publicId), $actor);

            if (is_array($existing)) {
                $targetUserIds = $this->calendarEventStakeholderIds($existing, (int)($actor['id'] ?? 0));
                if ($targetUserIds !== []) {
                    $this->notifications?->notifyCalendarEventCancelled($existing, $targetUserIds, $actor);
                }
            }
        }

        return $ok;
    }

    public function myDay(array $actor, ?string $date = null): array
    {
        $dt = $this->normalizeDate($date);
        $start = $dt . ' 00:00:00';
        $end = $dt . ' 23:59:59';

        return $this->buildAgenda($actor, $start, $end, 'day');
    }

    public function myWeek(array $actor, ?string $date = null): array
    {
        $base = new \DateTimeImmutable($this->normalizeDate($date) . ' 00:00:00');
        $weekStart = $base->modify('monday this week');
        $weekEnd = $weekStart->modify('+6 day')->setTime(23, 59, 59);

        return $this->buildAgenda(
            $actor,
            $weekStart->format('Y-m-d H:i:s'),
            $weekEnd->format('Y-m-d H:i:s'),
            'week'
        );
    }

    public function myMonth(array $actor, ?string $date = null): array
    {
        $base = new \DateTimeImmutable($this->normalizeDate($date) . ' 00:00:00');
        $monthStart = $base->modify('first day of this month')->setTime(0, 0, 0);
        $monthEnd = $base->modify('last day of this month')->setTime(23, 59, 59);

        return $this->buildAgenda(
            $actor,
            $monthStart->format('Y-m-d H:i:s'),
            $monthEnd->format('Y-m-d H:i:s'),
            'month'
        );
    }

    private function buildAgenda(array $actor, string $startAt, string $endAt, string $period): array
    {
        $userId = (int)$actor['id'];
        $isRoot = (bool)($actor['is_root'] ?? false);

        $events = $this->events->listInRange($userId, $isRoot, $startAt, $endAt, $this->organizationId($actor));
        $organizationId = $this->organizationId($actor);
        $tasks = $this->events->listTasksDueInRange($userId, $isRoot, $startAt, $endAt, $organizationId);
        $reminders = $this->reminders->listInRange($userId, $startAt, $endAt, $organizationId);

        return [
            'period' => $period,
            'range' => [
                'from' => $startAt,
                'to' => $endAt,
            ],
            'events' => $events,
            'tasks_due' => $tasks,
            'reminders' => $reminders,
            'summary' => [
                'events_count' => count($events),
                'tasks_due_count' => count($tasks),
                'reminders_count' => count($reminders),
            ],
        ];
    }

    /**
     * Emit a canonical domain event for a mutation that has already committed.
     *
     * Publishing lives in the service layer so the web UI, REST and MCP entry
     * points all produce exactly one event per successful mutation. Delivery
     * failures are swallowed: a broken subscriber must not fail the request.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     */
    private function publishEvent(string $event, array $payload, array $actor): void
    {
        if ($this->domainEvents === null) {
            return;
        }
        try {
            $this->domainEvents->publish($event, $payload, $actor, $this->organizationId($actor));
        } catch (\Throwable) {
            // Observability only — never break the mutation that just landed.
        }
    }

    /**
     * Subscriber-safe projection of a calendar row: public ids and schedule
     * only. Free-text description and attendee lists stay in the CRM, and the
     * event's public id is the stable identity a recurring series relies on.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function calendarEventPayload(?array $event, string $publicId, array $extra = []): array
    {
        $event = is_array($event) ? $event : [];

        return [
            'calendar_event_public_id' => (string)($event['public_id'] ?? $publicId),
            'title' => (string)($event['title'] ?? ''),
            'starts_at' => (string)($event['starts_at'] ?? ''),
            'ends_at' => (string)($event['ends_at'] ?? ''),
            'project_public_id' => $event['project_public_id'] ?? null,
            'task_public_id' => $event['task_public_id'] ?? null,
            'owner_user_id' => isset($event['owner_user_id']) ? (int)$event['owner_user_id'] : null,
            'created_at' => $event['created_at'] ?? null,
            'updated_at' => $event['updated_at'] ?? null,
        ] + $extra;
    }

    private function organizationId(array $actor): ?int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function normalizeDate(?string $date): string
    {
        $raw = trim((string)$date);
        if ($raw === '') {
            return date('Y-m-d');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }

        $ts = strtotime($raw);
        if ($ts === false) {
            return date('Y-m-d');
        }

        return date('Y-m-d', $ts);
    }

    private function canAccessProject(array $project, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        return (int)($project['created_by_user_id'] ?? 0) === $actorId
            || (int)($project['manager_user_id'] ?? 0) === $actorId
            || (int)($project['team_manager_user_id'] ?? 0) === $actorId
            || in_array($actorId, $this->decodeTeamMemberIds($project['team_member_user_ids'] ?? null), true);
    }

    private function canAccessTask(array $task, array $actor): bool
    {
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }

        // Permission = capability: task.manage may attach events to any task of
        // their workspace (calendar routes are gated by task.manage).
        if (!ActorPermission::sameOrganization($actor, $task)) {
            return false;
        }

        if (ActorPermission::canManageTasks($actor)) {
            return true;
        }

        return (int)($task['creator_user_id'] ?? 0) === $actorId
            || (int)($task['assignee_user_id'] ?? 0) === $actorId
            || (int)($task['project_creator_user_id'] ?? 0) === $actorId
            || (int)($task['project_manager_user_id'] ?? 0) === $actorId
            || (int)($task['project_team_manager_user_id'] ?? 0) === $actorId
            || in_array($actorId, $this->decodeTeamMemberIds($task['project_team_member_user_ids'] ?? null), true);
    }

    /** @return int[] */
    private function decodeTeamMemberIds(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn(int $value): bool => $value > 0)));
    }

    /** @param array<string,mixed> $event */
    /** @return int[] */
    private function calendarEventStakeholderIds(array $event, int $actorUserId): array
    {
        $userIds = [];
        $ownerUserId = (int)($event['owner_user_id'] ?? 0);
        if ($ownerUserId > 0) {
            $userIds[] = $ownerUserId;
        }

        $taskPublicId = trim((string)($event['task_public_id'] ?? ''));
        if ($taskPublicId !== '') {
            $task = $this->tasks->findByPublicId($taskPublicId);
            if ($task) {
                $userIds[] = (int)($task['creator_user_id'] ?? 0);
                $userIds[] = (int)($task['assignee_user_id'] ?? 0);
                $userIds[] = (int)($task['project_creator_user_id'] ?? 0);
                $userIds[] = (int)($task['project_manager_user_id'] ?? 0);
                $userIds[] = (int)($task['project_team_manager_user_id'] ?? 0);
                $userIds = array_merge($userIds, $this->decodeTeamMemberIds($task['project_team_member_user_ids'] ?? null));
            }
        }

        $projectPublicId = trim((string)($event['project_public_id'] ?? ''));
        if ($projectPublicId !== '') {
            $project = $this->projects->findByPublicId($projectPublicId);
            if ($project) {
                $userIds[] = (int)($project['created_by_user_id'] ?? 0);
                $userIds[] = (int)($project['manager_user_id'] ?? 0);
                $userIds[] = (int)($project['team_manager_user_id'] ?? 0);
                $userIds = array_merge($userIds, $this->decodeTeamMemberIds($project['team_member_user_ids'] ?? null));
            }
        }

        if (!empty($event['attendees']) && is_array($event['attendees'])) {
            foreach ($event['attendees'] as $att) {
                if (is_array($att) && !empty($att['id'])) {
                    $userIds[] = (int)$att['id'];
                }
            }
        }

        $normalized = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $userId): bool => $userId > 0)));
        if ($actorUserId > 0) {
            $normalized = array_values(array_filter($normalized, static fn(int $userId): bool => $userId !== $actorUserId));
        }

        return $normalized;
    }
}
