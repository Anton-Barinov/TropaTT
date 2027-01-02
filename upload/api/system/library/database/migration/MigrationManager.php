<?php
declare(strict_types=1);

namespace Api\System\Library\Database\Migration;

use Api\System\Library\Support\AppLog;
use Api\System\Library\Database\SchemaManager;
use PDO;

final class MigrationManager
{
    /** @var array<int,MigrationInterface> */
    private array $migrations;

    public function __construct(SchemaManager $schema)
    {
        $this->migrations = [
            new InitialSchemaMigration($schema),
            new CommentDraftsMigration(),
            new OrganizationMembershipsMigration(),
            new CompanyClientContactOwnershipMigration(),
            new TemplateWorkflowOwnershipMigration(),
            new ListQueryIndexesMigration(),
            new IndexRepairMigration(),
            new SessionDeviceModelMigration(),
            new TeamMembersMigration(),
            new ProjectTeamsMigration(),
            new TeamCreatorsMigration(),
            new NotificationEventPayloadMigration(),
            new TaskSubtaskRelationsMigration(),
            new ClientProfileExpansionMigration(),
            new CalendarEventDescriptionMigration(),
            new CalendarEventSourcePrivacyMigration(),
            new AiFoundationMigration(),
            new AiChatRunsMigration(),
            new AiChatBudgetMigration(),
            new AiChatRunRetentionIndexMigration(),
            new AiJobsRuntimeCompatibilityMigration(),
            new AiIndexCoverageMigration(),
            new AiAuthorTimestampCoverageMigration(),
            new AiSuggestionsInputHashMigration(),
            new AiSuggestionsCacheFreshnessMigration(),
            new AiSuggestionsOrganizationScopeMigration(),
            new ImportExportJobsQueueRuntimeMigration(),
            new NotificationPushQueueRuntimeMigration(),
            new WebhookDeliveriesQueueRuntimeMigration(),
            new WebhookSourceEventIdMigration(),
            new CrmEntityConsolidationMigration(),
            new OrganizationScopeMigration(),
            new OrganizationInvitationScopeMigration(),
            new OrganizationRecycleBinScopeMigration(),
            new OrganizationSecondaryScopeMigration(),
            new OrganizationRateCardsScopeMigration(),
            new OrganizationKnowledgeScopeMigration(),
            new OrganizationIdeasScopeMigration(),
            new CoreUpdateSystemMigration(),
            // SEC/fix (audit 2026-10, finding #12): KnowledgeSpacesHierarchy
            // ALTERs knowledge_spaces, which KnowledgeBaseMigration CREATEs.
            // The list is executed in registration order, so the hierarchy
            // migration used to run first and a fresh install died with
            // "table doesn't exist". Base schema always comes first.
            new KnowledgeBaseMigration(),
            new KnowledgeSpacesHierarchyMigration(),
            new RecurringProcessorMigration(),
            new RecurringRuleTitleMigration(),
            new CronLogDirectoriesMigration(),
            new TaskOwnOnlyPermissionMigration(),
            new ProjectOwnOnlyPermissionMigration(),
            new KnowledgeOwnOnlyPermissionMigration(),
            new SessionHygieneMigration(),
            new GanttPerformanceIndexesMigration(),
            new TaskStartAtRangeIndexMigration(),
            new KnowledgeEntityLinkUniquenessMigration(),
            new KnowledgeCommentsRepairMigration(),
            new IntakeItemsMigration(),
            new OrganizationCoverageMigration(),
            new TaskHumanReadableKeysMigration(),
            new TaskRelationsV2Migration(),
            new SavedViewsV2Migration(),
            new TaskActivityFeedMigration(),
            new WorkCyclesMigration(),
            new OrganizationCycleScopeMigration(),
            new ProjectModulesMigration(),
            new KnowledgePageVersionsMigration(),
            new StickyNotesMigration(),
            new TaskEstimatesMigration(),
            new KnowledgeSourceMetadataMigration(),
            new RateLimitsMigration(),
            new CounterpartyAddressActualMigration(),
            new TaskDirectClientMigration(),
            new TagDescriptionMigration(),
            new TaskChatSourceMigration(),
            new WorklogIntervalMigration(),
            new ExternalUsersMigration(),
            new ExternalInvitationLifecycleMigration(),
            new ExternalUserRolesMigration(),
            new ExternalPortalIntegrationMigration(),
            new ProjectsDeletedAtMigration(),
            new RateCardsMigration(),
            new WorklogRateColumnsMigration(),
            new WorklogRateIndexesMigration(),
            new FinancePermissionsMigration(),
            new ActivityCodeDictionaryMigration(),
            new FileVisibilityMigration(),
            new TwoFactorHardeningMigration(),
            new KnowledgeTemplateSpaceMigration(),
            new ApiKeysNameMigration(),
            new ApiKeyPreviewMigration(),
            new AgentMemoryMigration(),
            new AgentMemoryScopeMigration(),
            new AgentLeasesMigration(),
            new AgentJournalMigration(),
            new AgentSwarmCoordinationMigration(),
            new KnowledgeSpacesTrashMigration(),
            new TaskStatusClosureMigration(),
            new KnowledgePageVersionCounterBackfillMigration(),
            new ProjectTaskKeyPrefixBackfillMigration(),
            new OrganizationFunctionalScopeMigration(),
            new KnowledgeCommentSourcesMigration(),
            new OrganizationDashboardWidgetScopeMigration(),
            new CalendarEventAttendeesMigration(),
            new RecurringRuleGeneratedCountMigration(),
            new ApiClientOrganizationScopeMigration(),
            new FileOrganizationBackfillMigration(),
            new UserAvatarMigration(),
            new OrganizationScopeExtendedMigration(),
            new SubtaskOrganizationBackfillMigration(),
            new ModuleJobContextMigration(),
            new ConnectorPrimitivesMigration(),
            new AiAgentNameCleanupMigration(),
            new InstallGranularPermissionsMigration(),
            new IdempotencyClaimHardeningMigration(),
            new StatusProgressPercentMigration(),
            new CounterpartyRequisitesExpansionMigration(),
            new TaskDescriptionRepairMigration(),
            new ProjectStatusesMigration(),
            new NotificationOrganizationBackfillMigration(),
            new KnowledgeSpaceOrganizationBackfillMigration(),
            new ProjectPlannedDatesMigration(),
            new ModuleEventJournalMigration(),
            new ModuleRoleVersionsMigration(),
            new TaskAssignmentVersionsMigration(),
            new ModuleEventJournalMicrosecondsMigration(),
            new TaskEstimatesUpdatedAtIndexMigration(),
            new SpecificationsMigration(),
            new ReadViewPermissionsMigration(),
            new McpActionApprovalMigration(),
            new AgentMemoryTtlMigration(),
            new McpActionApprovalPreviewMigration(),
            new OAuthServerMigration(),
            new McpActionLedgerMigration(),
            new McpConcurrencyLeasesMigration(),
            new McpTasksMigration(),
            new OAuthCimdClientsMigration(),
            new McpTaskProgressMigration(),
            new McpTaskCredentialPolicyMigration(),
            new DefaultRolePermissionsMigration(),
            new AgentExperienceMigration(),
            new CoreEntityRowVersionMigration(),
            new AgentPlaybookMigration(),
            new TeamCommentRowVersionMigration(),
            new ProjectLessonMigration(),
            new RecurringOrganizationRowVersionMigration(),
            new UserRowVersionMigration(),
            new ProjectLessonSourceExperienceMigration(),
            new SavedViewRowVersionMigration(),
            new ExtendedEntityRowVersionMigration(),
            new KnowledgeLifecycleMigration(),
            new AgentRunsMigration(),
            new ApiKeyResourceBindingMigration(),
            new SnapshotDriftRepairMigration(),
            new McpConcurrencyScopesMigration(),
            new AgentSwarmEvolutionMigration(),
            new SwarmCoordinationP1Migration(),
            new SwarmFulltextSearchMigration(),
            new SwarmEnterpriseP3Migration(),
            new AgentErgonomicsMigration(),
            new AgentPlatformHardeningMigration(),
            new SwarmFinalPolishMigration(),
            new SwarmPerformanceIndexesMigration(),
            new AuthHotPathIndexesMigration(),
            new CoreHotPathIndexesMigration(),
            new SwarmBudgetLedgerMigration(),
        ];
    }

    /** @return list<string> Registered migration keys in execution order. */
    public function keys(): array
    {
        return array_map(static fn(MigrationInterface $m): string => $m->key(), $this->migrations);
    }

    /** @return array{applied:array<int,string>,pending:array<int,string>,all:array<int,string>} */
    public function status(PDO $pdo, string $driver): array
    {
        $this->ensureTable($pdo, $driver);
        $this->backfillLegacyState($pdo, $driver);
        $applied = $this->appliedKeys($pdo);
        $all = array_map(static fn(MigrationInterface $m): string => $m->key(), $this->migrations);
        $pending = array_values(array_diff($all, $applied));

        return [
            'applied' => $applied,
            'pending' => $pending,
            'all' => $all,
        ];
    }

    /** Read migration state without creating/backfilling the migrations table. */
    public function readStatus(PDO $pdo, string $driver): array
    {
        $all = array_map(static fn(MigrationInterface $migration): string => $migration->key(), $this->migrations);
        if (!$this->migrationTableExistsReadOnly($pdo, $driver)) {
            return ['table_exists' => false, 'applied' => [], 'pending' => $all, 'all' => $all];
        }
        $applied = $this->appliedKeys($pdo);
        return ['table_exists' => true, 'applied' => $applied,
            'pending' => array_values(array_diff($all, $applied)), 'all' => $all];
    }

    private function migrationTableExistsReadOnly(PDO $pdo, string $driver): bool
    {
        $sql = match ($driver) {
            'mysql' => "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'migrations' LIMIT 1",
            'pgsql' => "SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'migrations' LIMIT 1",
            'sqlsrv' => "SELECT TOP 1 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'migrations'",
            default => "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'migrations' LIMIT 1",
        };
        try {
            return $pdo->query($sql)->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<int,string> */
    public function migrateUp(PDO $pdo, string $driver): array
    {
        return $this->migrateUpLimit($pdo, $driver, PHP_INT_MAX);
    }

    /**
     * Apply at most $limit pending migrations (in order), so long-running
     * update jobs can run one or a few migrations per HTTP request instead of
     * risking a shared-hosting timeout on the full backlog.
     *
     * @return array<int,string> migration keys executed in this call
     */
    /**
     * @return array<int,string> migration keys executed successfully
     */
    public function migrateUpLimit(PDO $pdo, string $driver, int $limit): array
    {
        $this->ensureTable($pdo, $driver);
        $this->backfillLegacyState($pdo, $driver);
        $applied = $this->appliedKeys($pdo);
        $executed = [];
        $limit = max(1, $limit);

        foreach ($this->migrations as $migration) {
            if (count($executed) >= $limit) {
                break;
            }
            if (in_array($migration->key(), $applied, true)) {
                continue;
            }

            $startedTransaction = false;
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                    $startedTransaction = true;
                }
                $migration->up($pdo, $driver);
                $this->markApplied($pdo, $migration);
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                $executed[] = $migration->key();
            } catch (\Throwable $e) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // Log and rethrow: a failed migration must fail the update
                // loudly so the updater never finalizes over a partially
                // migrated database, and never silently retries the same
                // failing migration in a loop. Callers that want best-effort
                // behaviour (installer, CLI script) wrap the call themselves.
                AppLog::error('[MigrationManager] Failed: ' . $migration->key() . ' - ' . $e->getMessage());
                throw new \RuntimeException(
                    'Migration ' . $migration->key() . ' failed: ' . $e->getMessage(),
                    0,
                    $e
                );
            }
        }

        return $executed;
    }

    /** @return array{applied:array<int,string>,pending:array<int,string>,would_execute:array<int,string>,count:int} */
    public function dryRun(PDO $pdo, string $driver): array
    {
        $status = $this->status($pdo, $driver);
        $wouldExecute = $status['pending'];

        return [
            'applied' => $status['applied'],
            'pending' => $status['pending'],
            'would_execute' => $wouldExecute,
            'count' => count($wouldExecute),
        ];
    }

    /**
     * @return array{
     *   rollback_possible:bool,
     *   safe_plan_available:bool,
     *   checks:array{unknown_applied:bool,all_applied_have_down:bool,reverse_order_safe:bool},
     *   applied:array<int,string>,
     *   unknown_applied:array<int,string>,
     *   reversible_applied:array<int,string>,
     *   non_reversible_applied:array<int,string>,
     *   rollback_plan:array<int,string>,
     *   safe_rollback_plan:array<int,string>
     * }
     */
    public function rollbackCheck(PDO $pdo, string $driver): array
    {
        $this->ensureTable($pdo, $driver);
        $this->backfillLegacyState($pdo, $driver);

        $applied = $this->appliedKeys($pdo);
        $knownMap = $this->migrationMap();

        $unknownApplied = array_values(array_filter(
            $applied,
            static fn(string $key): bool => !isset($knownMap[$key])
        ));

        $reversibleApplied = [];
        $nonReversibleApplied = [];

        foreach ($applied as $key) {
            $migration = $knownMap[$key] ?? null;
            if ($migration === null) {
                continue;
            }

            if (method_exists($migration, 'down')) {
                $reversibleApplied[] = $key;
                continue;
            }

            $nonReversibleApplied[] = $key;
        }

        $allAppliedHaveDown = $nonReversibleApplied === [];
        $reverseOrderSafe = $allAppliedHaveDown && $unknownApplied === [];
        $rollbackPossible = $reverseOrderSafe;
        $rollbackPlan = $rollbackPossible ? array_reverse($reversibleApplied) : [];
        $safeRollbackPlan = $this->buildSafeRollbackPlan($rollbackPossible, $unknownApplied, $nonReversibleApplied);

        return [
            'rollback_possible' => $rollbackPossible,
            'safe_plan_available' => $safeRollbackPlan !== [],
            'checks' => [
                'unknown_applied' => $unknownApplied === [],
                'all_applied_have_down' => $allAppliedHaveDown,
                'reverse_order_safe' => $reverseOrderSafe,
            ],
            'applied' => $applied,
            'unknown_applied' => $unknownApplied,
            'reversible_applied' => $reversibleApplied,
            'non_reversible_applied' => $nonReversibleApplied,
            'rollback_plan' => $rollbackPlan,
            'safe_rollback_plan' => $safeRollbackPlan,
        ];
    }

    private function ensureTable(PDO $pdo, string $driver): void
    {
        $sql = match ($driver) {
            'mysql' => 'CREATE TABLE IF NOT EXISTS migrations (id BIGINT AUTO_INCREMENT PRIMARY KEY, migration_key VARCHAR(191) UNIQUE, description VARCHAR(255), applied_at DATETIME)',
            'pgsql' => 'CREATE TABLE IF NOT EXISTS migrations (id BIGSERIAL PRIMARY KEY, migration_key VARCHAR(191) UNIQUE, description VARCHAR(255), applied_at TIMESTAMP)',
            'sqlsrv' => 'IF NOT EXISTS (SELECT * FROM sysobjects WHERE name=\'migrations\' AND xtype=\'U\') CREATE TABLE migrations (id INT IDENTITY(1,1) PRIMARY KEY, migration_key NVARCHAR(191) UNIQUE, description NVARCHAR(255), applied_at DATETIME2)',
            default => 'CREATE TABLE IF NOT EXISTS migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration_key VARCHAR(191) UNIQUE, description VARCHAR(255), applied_at DATETIME)',
        };

        $pdo->exec($sql);
        $this->purgeBogusInstallerMarks($pdo);
    }

    /**
     * Installs created with older installers imported the MySQL schema
     * snapshot and then marked EVERY known migration as applied with the
     * description "Applied by installer MySQL schema snapshot" — even though
     * only the snapshot's DDL had actually run. Those bogus rows made the
     * update center skip the real migrations, leaving the schema without
     * columns the current code queries (e.g. counterparties.address_actual,
     * users.is_external), which surfaced as SQL errors / "API returned
     * unexpected HTML response". All migrations are idempotent (CREATE TABLE
     * IF NOT EXISTS / guarded ADD COLUMN / guarded inserts), so the safe
     * repair is to drop the bogus rows and let the next migrate pass re-apply
     * them. The marker string is unique to the retired installer code path,
     * so legitimate migration rows are never touched.
     */
    private function purgeBogusInstallerMarks(PDO $pdo): void
    {
        try {
            $stmt = $pdo->prepare('DELETE FROM migrations WHERE description = :description');
            $stmt->execute(['description' => 'Applied by installer MySQL schema snapshot']);
        } catch (\Throwable $e) {
            AppLog::error('[MigrationManager::purgeBogusInstallerMarks] ' . $e->getMessage());
        }
    }

    /** @return array<int,string> */
    private function appliedKeys(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT migration_key FROM migrations ORDER BY id ASC')->fetchAll() ?: [];
        return array_map(static fn(array $row): string => (string)$row['migration_key'], $rows);
    }

    private function markApplied(PDO $pdo, MigrationInterface $migration): void
    {
        $stmt = $pdo->prepare('INSERT INTO migrations (migration_key, description, applied_at) VALUES (:migration_key, :description, :applied_at)');
        $stmt->execute([
            'migration_key' => $migration->key(),
            'description' => $migration->description(),
            'applied_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function backfillLegacyState(PDO $pdo, string $driver): void
    {
        $applied = $this->appliedKeys($pdo);
        if ($applied !== []) {
            return;
        }

        $initial = $this->migrations[0] ?? null;
        if (!$initial instanceof MigrationInterface || $initial->key() !== '20260417_000001_initial_schema') {
            return;
        }

        if (!$this->tableExists($pdo, 'users', $driver) || !$this->tableExists($pdo, 'projects', $driver) || !$this->tableExists($pdo, 'tasks', $driver)) {
            return;
        }

        $this->markApplied($pdo, $initial);
    }

    private function tableExists(PDO $pdo, string $table, string $driver): bool
    {
        $sql = $driver === 'sqlsrv'
            ? 'SELECT TOP 1 1 FROM ' . $table
            : 'SELECT 1 FROM ' . $table . ' LIMIT 1';

        try {
            $pdo->query($sql);
            return true;
        } catch (\Throwable $e) {
            AppLog::error('[MigrationManager::tableExists] DB query: ' . $e->getMessage());
            return false;
        }
    }

    /** @return array<string,MigrationInterface> */
    private function migrationMap(): array
    {
        $map = [];

        foreach ($this->migrations as $migration) {
            $map[$migration->key()] = $migration;
        }

        return $map;
    }

    /** @param array<int,string> $unknownApplied @param array<int,string> $nonReversibleApplied @return array<int,string> */
    private function buildSafeRollbackPlan(bool $rollbackPossible, array $unknownApplied, array $nonReversibleApplied): array
    {
        if ($rollbackPossible) {
            return [];
        }

        $plan = [
            '1) Freeze write traffic or switch application to maintenance mode.',
            '2) Create and verify a fresh backup before rollback actions.',
        ];

        if ($unknownApplied !== []) {
            $plan[] = '3) Unknown applied migrations detected; stop automated rollback and perform DBA review: ' . implode(', ', $unknownApplied) . '.';
            return $plan;
        }

        if ($nonReversibleApplied !== []) {
            $plan[] = '3) Non-reversible applied migrations: ' . implode(', ', $nonReversibleApplied) . '.';
            $plan[] = '4) Restore database from backup/snapshot taken before the first non-reversible migration.';
            $plan[] = '5) Re-run /internal/migration/up to reach known consistent schema state.';
            $plan[] = '6) Validate auth, CSRF, and smoke-test baseline before re-enabling write traffic.';
            return $plan;
        }

        $plan[] = '3) No non-reversible migrations detected, but rollback is not marked safe; perform manual DBA verification.';

        return $plan;
    }
}
