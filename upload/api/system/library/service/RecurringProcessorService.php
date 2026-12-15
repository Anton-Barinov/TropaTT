<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use Api\Model\Recurring\RecurringRepository;
use Api\Model\Task\TaskRepository;
use Api\Model\Project\ProjectRepository;
use Api\Model\Reminder\ReminderRepository;
use Api\Model\Calendar\CalendarEventRepository;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Support\Ulid;
use PDO;

final class RecurringProcessorService
{
    // Typed class constants require PHP 8.3; CRM supports PHP 8.1+ on shared hosting.
    private const DEFAULT_LIMIT = 50;
    /** @var list<array{event:array<string,mixed>,actor:array<string,mixed>}> */
    private array $pendingCalendarDispatches = [];

    public function __construct(
        private readonly RecurringRepository $recurring,
        private readonly TaskRepository $tasks,
        private readonly ProjectRepository $projects,
        private readonly ReminderRepository $reminders,
        private readonly CalendarEventRepository $events,
        private readonly ?PDO $pdo = null,
        private readonly ?CalendarService $calendarService = null,
        private readonly ?TaskService $taskService = null,
        private readonly ?\Api\System\Library\Module\DomainEventPublisher $eventPublisher = null,
    ) {
    }

    public function process(int $limit = self::DEFAULT_LIMIT): array
    {
        // Both the CLI scheduler and the web-cron endpoint may run on the same
        // host. A non-blocking lock keeps two passes from creating the same
        // occurrence twice when their schedules overlap.
        $lockPath = rtrim(sys_get_temp_dir(), '/\\') . '/crm_recurring_processor_' . substr(hash('sha256', __DIR__), 0, 12) . '.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            return [
                'total' => 0,
                'created' => 0,
                'skipped' => 0,
                'errors' => 0,
                'results' => [],
                'locked' => true,
            ];
        }

        try {
            return $this->processRules($limit);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function processRules(int $limit): array
    {
        $now = new \DateTimeImmutable('now');
        $rules = $this->recurring->list([
            'is_active' => 1,
            'limit' => $limit,
        ]);

        $items = $rules[0] ?? [];
        $results = [];
        $created = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($items as $rule) {
            $inTx = false;
            $this->pendingCalendarDispatches = [];
            try {
                // TaskService owns its transaction (task row, relations, key
                // counter). Opening an outer transaction here made it fail with
                // "There is already an active transaction" before any hook ran.
                $taskRule = (string)($rule['entity_type'] ?? '') === 'task' && $this->taskService !== null;
                if (!$taskRule && $this->pdo !== null && !$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $inTx = true;
                }
                $result = $this->processRule($rule, $now);
                if ($result['status'] === 'error') {
                    if ($inTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                } else {
                    if ($inTx && $this->pdo->inTransaction()) {
                        $this->pdo->commit();
                    }
                    foreach ($this->pendingCalendarDispatches as $pending) {
                        try {
                            $this->calendarService?->dispatchCreatedAfterCommit($pending['event'], $pending['actor']);
                        } catch (\Throwable $dispatchError) {
                            // The recurring record and calendar event are already committed.
                            // A post-commit delivery error must not report a false rollback.
                            AppLog::error('[RecurringProcessorService::dispatchAfterCommit] ' . $dispatchError->getMessage());
                        }
                    }
                }
                $results[] = [
                    'rule_id' => $rule['public_id'] ?? '',
                    'entity_type' => $rule['entity_type'] ?? '',
                    'status' => $result['status'],
                    'entity_public_id' => $result['entity_public_id'] ?? null,
                    'error' => $result['error'] ?? null,
                ];
                if ($result['status'] === 'created') {
                    $created++;
                } elseif ($result['status'] === 'skipped') {
                    $skipped++;
                } else {
                    $errors++;
                }
            } catch (\Throwable $e) {
                if ($inTx && $this->pdo !== null && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->pendingCalendarDispatches = [];
                AppLog::error('[RecurringProcessorService::process] ' . $e->getMessage());
                $results[] = [
                    'rule_id' => $rule['public_id'] ?? '',
                    'entity_type' => $rule['entity_type'] ?? '',
                    'status' => 'error',
                    'entity_public_id' => null,
                    'error' => 'Recurring rule processing failed: ' . $e->getMessage(),
                ];
                $errors++;
            }
        }

        return [
            'total' => count($items),
            'created' => $created,
            'skipped' => $skipped,
            'errors' => $errors,
            'results' => $results,
        ];
    }

    private function processRule(array $rule, \DateTimeImmutable $now): array
    {
        $rulePublicId = (string)($rule['public_id'] ?? '');
        $entityType = (string)($rule['entity_type'] ?? '');
        $entityPublicId = (string)($rule['entity_public_id'] ?? '');
        $rruleStr = (string)($rule['rrule'] ?? '');
        $lastProcessedAt = $this->parseDateTime($rule['last_processed_at'] ?? null);

        if ($rruleStr === '' || $entityPublicId === '') {
            return ['status' => 'error', 'error' => 'Invalid rule: missing rrule or entity_public_id'];
        }

        $parser = new RruleParser($rruleStr);

        $count = $parser->getCount();
        $generatedCount = (int)($rule['generated_count'] ?? 0);
        if ($count !== null && $generatedCount >= $count) {
            $this->recurring->updateByPublicId($rulePublicId, ['is_active' => 0]);
            return ['status' => 'skipped', 'error' => null];
        }

        // If a rule has never been processed, start from its creation date.
        // Falling back to now-1day silently skipped a monthly/weekly occurrence
        // missed while cron was down or the rule was paused, leaving
        // next_run_at in the past forever.
        $createdAt = $this->parseUtcDateTime($rule['created_at'] ?? null)
            ?->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $lastCheck = $lastProcessedAt ?? $createdAt ?? $now->sub(new \DateInterval('P1D'));

        if (!$parser->isDue($lastCheck, $now)) {
            return ['status' => 'skipped', 'error' => null];
        }

        $nextOccurrence = $parser->getNextDueDate($lastCheck);
        if ($nextOccurrence === null || $nextOccurrence > $now) {
            return ['status' => 'skipped', 'error' => null];
        }

        $newPublicId = match ($entityType) {
            'task' => $this->cloneTask($entityPublicId),
            'project' => $this->cloneProject($entityPublicId),
            'reminder' => $this->cloneReminder($entityPublicId, $nextOccurrence),
            'calendar_event' => $this->cloneCalendarEvent($entityPublicId, $nextOccurrence),
            default => null,
        };

        if ($newPublicId === null) {
            return ['status' => 'error', 'error' => "Template {$entityType} not found: {$entityPublicId}"];
        }

        $generatedCount++;
        $nowStr = $now->format('Y-m-d H:i:s');
        $updatePayload = [
            'last_processed_at' => $nowStr,
            'generated_count' => $generatedCount,
        ];
        if ($count !== null && $generatedCount >= $count) {
            $updatePayload['is_active'] = 0;
        }
        $this->recurring->updateByPublicId($rulePublicId, $updatePayload);

        return [
            'status' => 'created',
            'entity_public_id' => $newPublicId,
            'error' => null,
        ];
    }

    private function cloneTask(string $publicId): ?string
    {
        $template = $this->tasks->findByPublicId($publicId);
        if (!$template) {
            return null;
        }

        $now = gmdate('Y-m-d H:i:s');
        $organizationId = (int)($template['organization_id'] ?? 0);
        $actor = [
            'id' => (int)($template['creator_user_id'] ?? 0),
            'is_root' => true,
            'organization_id' => $organizationId > 0 ? $organizationId : null,
        ];

        if ($this->taskService !== null) {
            $projectPublicId = '';
            $projectId = (int)($template['project_id'] ?? 0);
            if ($projectId > 0) {
                $project = $this->projects->findById($projectId, $organizationId > 0 ? $organizationId : null);
                $projectPublicId = (string)($project['public_id'] ?? '');
            }
            $created = $this->taskService->create([
                'title' => (string)($template['title'] ?? ''),
                'description' => (string)($template['description'] ?? ''),
                'status' => 'new',
                'priority' => (string)($template['priority_code'] ?? 'normal'),
                'project_public_id' => $projectPublicId !== '' ? $projectPublicId : null,
                'assignee_user_id' => (int)($template['assignee_user_id'] ?? 0) ?: null,
                'source_type' => 'recurring',
                'created_at' => $now,
            ], $actor);
            if (!is_array($created) || empty($created['public_id'])) {
                return null;
            }
            $newPublicId = (string)$created['public_id'];
            if ($this->eventPublisher !== null) {
                try {
                    $this->eventPublisher->publish(ModuleEvents::TASK_CREATED, [
                        'task_id' => (int)($created['id'] ?? 0),
                        'task_public_id' => $newPublicId,
                        'status_code' => (string)($created['status_code'] ?? 'new'),
                        'assignee_id' => (int)($template['assignee_user_id'] ?? 0),
                        'actor_id' => (int)($template['creator_user_id'] ?? 0),
                        'source' => 'cron',
                    ], $actor, $organizationId > 0 ? $organizationId : null);
                } catch (\Throwable $e) {
                    AppLog::error('[RecurringProcessorService] TASK_CREATED dispatch failed: ' . $e->getMessage());
                }
            }
            return $newPublicId;
        }

        $newPublicId = Ulid::generate('tsk');

        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->tasks->create([
                'public_id' => $newPublicId,
                'project_id' => (int)($template['project_id'] ?? 0) ?: null,
                'parent_task_public_id' => null,
                'title' => (string)($template['title'] ?? ''),
                'description' => (string)($template['description'] ?? ''),
                'status_code' => 'new',
                'priority_code' => (string)($template['priority_code'] ?? 'normal'),
                'due_at' => null,
                'start_at' => null,
                'end_at' => null,
                'assignee_user_id' => (int)($template['assignee_user_id'] ?? 0) ?: null,
                'creator_user_id' => 0,
                'created_at' => $now,
                'updated_at' => $now,
                'row_version' => 1,
            ]);

            if ($this->pdo !== null && $organizationId > 0 && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                $taskAssignmentVersion = 1;
                if (class_exists(\Api\System\Library\Module\TaskAssignmentVersions::class)) {
                    $taskAssignmentVersion = \Api\System\Library\Module\TaskAssignmentVersions::initialize(
                        $this->pdo,
                        $organizationId,
                        $newPublicId,
                        1
                    );
                }
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    'task',
                    $newPublicId,
                    $organizationId,
                    'create',
                    'create:' . $newPublicId,
                    [
                        'new_assignee_id' => (int)($template['assignee_user_id'] ?? 0),
                        'assignment_version' => $taskAssignmentVersion,
                        'actor_id' => (int)($template['creator_user_id'] ?? 0),
                        'author_id' => (int)($template['creator_user_id'] ?? 0),
                        'changed_fields' => [],
                        'origin' => 'recurring',
                    ]
                );
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($ownTransaction && $this->pdo !== null && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }

        return $newPublicId;
    }

    private function cloneProject(string $publicId): ?string
    {
        $template = $this->projects->findByPublicId($publicId);
        if (!$template) {
            return null;
        }

        $newPublicId = Ulid::generate('prj');
        $now = gmdate('Y-m-d H:i:s');

        $projectOrganizationId = (int)($template['organization_id'] ?? 0);
        $ownTransaction = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->projects->create([
                'public_id' => $newPublicId,
                'title' => (string)($template['title'] ?? ''),
                'description' => (string)($template['description'] ?? ''),
                'status_code' => 'active',
                'priority_code' => (string)($template['priority_code'] ?? 'normal'),
                'client_public_id' => (string)($template['client_public_id'] ?? ''),
                'manager_user_id' => (int)($template['manager_user_id'] ?? 0) ?: null,
                'team_public_id' => (string)($template['team_public_id'] ?? ''),
                'created_by_user_id' => 0,
                'created_at' => $now,
                'updated_at' => $now,
                'row_version' => 1,
            ]);

            if ($this->pdo !== null && $projectOrganizationId > 0 && class_exists(\Api\System\Library\Module\ModuleEventJournal::class)) {
                $roleSnapshot = [];
                if (class_exists(\Api\System\Library\Module\ModuleRoleVersions::class)) {
                    \Api\System\Library\Module\ModuleRoleVersions::bumpProjectCreate($this->pdo, $projectOrganizationId, $newPublicId);
                    $roleSnapshot = \Api\System\Library\Module\ModuleRoleVersions::snapshotProject($this->pdo, $projectOrganizationId, $newPublicId);
                }
                \Api\System\Library\Module\ModuleEventJournal::record(
                    $this->pdo,
                    'project',
                    $newPublicId,
                    $projectOrganizationId,
                    'create',
                    'create:' . $newPublicId,
                    [
                        'actor_id' => (int)($template['created_by_user_id'] ?? 0),
                        'changed_fields' => [],
                        'role_snapshot' => $roleSnapshot,
                        'origin' => 'recurring',
                    ]
                );
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($ownTransaction && $this->pdo !== null && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }

        return $newPublicId;
    }

    private function cloneReminder(string $publicId, \DateTimeImmutable $occurrence): ?string
    {
        $template = $this->reminders->findByPublicId($publicId);
        if (!$template) {
            return null;
        }

        $newPublicId = Ulid::generate('rmn');
        $now = gmdate('Y-m-d H:i:s');

        $this->reminders->create([
            'public_id' => $newPublicId,
            'user_id' => (int)($template['user_id'] ?? 0),
            'task_id' => (int)($template['task_id'] ?? 0) ?: null,
            'remind_at' => $occurrence->format('Y-m-d H:i:s'),
            'status' => 'new',
            'created_at' => $now,
        ]);

        return $newPublicId;
    }

    private function cloneCalendarEvent(string $publicId, \DateTimeImmutable $occurrence): ?string
    {
        $template = $this->events->findByPublicId($publicId, 0, true);
        if (!$template) {
            return null;
        }

        $newPublicId = Ulid::generate('evt');
        $startsAt = $occurrence->format('Y-m-d H:i:s');
        $endsAt = $occurrence->add(new \DateInterval('PT1H'))->format('Y-m-d H:i:s');
        $now = gmdate('Y-m-d H:i:s');

        $ownerUserId = (int)($template['owner_user_id'] ?? 0);
        $organizationId = (int)($template['organization_id'] ?? 0);
        $eventInput = [
            'title' => (string)($template['title'] ?? ''),
            'description' => (string)($template['description'] ?? ''),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'owner_user_id' => $ownerUserId,
            'project_public_id' => $template['project_public_id'] ?? null,
            'task_public_id' => $template['task_public_id'] ?? null,
        ];
        if ($this->calendarService !== null && $organizationId > 0 && $ownerUserId > 0) {
            $actor = ['id' => $ownerUserId, 'organization_id' => $organizationId, 'is_root' => true];
            $createdEvent = $this->calendarService->createEvent($eventInput, $actor);
            if (!is_array($createdEvent)) return null;
            $this->pendingCalendarDispatches[] = ['event' => $createdEvent, 'actor' => $actor];
            return (string)$createdEvent['public_id'];
        }

        $createdId = $this->events->create([
            'public_id' => $newPublicId,
            'title' => (string)($template['title'] ?? ''),
            'description' => (string)($template['description'] ?? ''),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'owner_user_id' => $ownerUserId ?: 0,
            'project_id' => (int)($template['project_id'] ?? 0) ?: null,
            'task_id' => (int)($template['task_id'] ?? 0) ?: null,
            'organization_id' => $organizationId ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $createdId > 0 ? $newPublicId : null;
    }

    private function parseUtcDateTime(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable(trim($value), new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDateTime(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        // last_processed_at is stored as company-local wall clock, so it must
        // stay in the application timezone. Converting it to a UTC instant and
        // letting RruleParser rebuild the date in the default timezone shifted
        // monthly occurrences by the UTC offset on every run.
        try {
            return new \DateTimeImmutable(trim($value), new \DateTimeZone(date_default_timezone_get()));
        } catch (\Throwable) {
            return null;
        }
    }
}
