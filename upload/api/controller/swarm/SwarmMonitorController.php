<?php
declare(strict_types=1);

namespace Api\Controller\Swarm;

use Api\Controller\Common\BaseController;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Service\AgentAntiLoopService;
use Api\System\Library\Service\AgentRosterService;
use Api\System\Library\Service\AgentSwarmCoordinationService;
use Api\System\Library\Service\LegacyUnscopedDataAuditService;
use Api\System\Library\Service\SecretOutputRedactor;
use Api\System\Library\Service\SwarmDecisionService;
use Api\System\Library\Support\AppLog;
use PDO;
use Throwable;

/**
 * REST API backing the Web UI Swarm Monitor (`route=swarm-monitor`).
 */
final class SwarmMonitorController extends BaseController
{
    public function overview(): JsonResponse
    {
        $actor = $this->resolveInternalActor();
        if ($actor === null) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $orgId = (int)$actor['organization_id'];
        $pdo = $this->container->get('db.pdo');

        $runs = [];
        try {
            $stmt = $pdo->prepare(
                'SELECT swarm_run_id, repo_scope, status, cost_usd, budget_limit_usd, created_at, finished_at
                 FROM agent_swarm_runs
                 WHERE organization_id = :org
                 ORDER BY id DESC
                 LIMIT 50'
            );
            $stmt->execute(['org' => $orgId]);
            $runs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            AppLog::error('[SwarmMonitor] Failed to load runs: ' . $e->getMessage());
        }

        $roster = (new AgentRosterService($pdo))->list($orgId, 50);
        $decisions = (new SwarmDecisionService($pdo))->list($orgId, null, 'open', 50);
        $counts = [
            'runs_total' => count($runs),
            'active_runs_total' => count(array_filter($runs, static fn(array $r): bool => in_array((string)($r['status'] ?? ''), ['active', 'paused'], true))),
            'roster_total' => count($roster),
            'decisions_open_total' => count($decisions),
            'triage_blocked_count' => 0,
        ];
        try {
            $cStmt = $pdo->prepare(
                "SELECT
                    (SELECT COUNT(*) FROM agent_swarm_runs WHERE organization_id = :org1) AS runs_total,
                    (SELECT COUNT(*) FROM agent_swarm_runs WHERE organization_id = :org2 AND status IN ('active', 'paused')) AS active_runs_total,
                    (SELECT COUNT(*) FROM agent_roster WHERE organization_id = :org3) AS roster_total,
                    (SELECT COUNT(*) FROM swarm_decisions WHERE organization_id = :org4 AND status = 'open') AS decisions_open_total,
                    (SELECT COUNT(*) FROM tasks WHERE organization_id = :org5 AND needs_human_triage = 1 AND deleted_at IS NULL) AS triage_blocked_count"
            );
            $cStmt->execute(['org1' => $orgId, 'org2' => $orgId, 'org3' => $orgId, 'org4' => $orgId, 'org5' => $orgId]);
            $row = $cStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $counts = [
                    'runs_total' => (int)($row['runs_total'] ?? 0),
                    'active_runs_total' => (int)($row['active_runs_total'] ?? 0),
                    'roster_total' => (int)($row['roster_total'] ?? 0),
                    'decisions_open_total' => (int)($row['decisions_open_total'] ?? 0),
                    'triage_blocked_count' => (int)($row['triage_blocked_count'] ?? 0),
                ];
            }
        } catch (Throwable $e) {
            AppLog::error('[SwarmMonitor] Failed to load counts: ' . $e->getMessage());
            try {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE organization_id = :org AND needs_human_triage = 1 AND deleted_at IS NULL');
                $stmt->execute(['org' => $orgId]);
                $counts['triage_blocked_count'] = (int)$stmt->fetchColumn();
            } catch (Throwable) {
            }
        }
        $triageCount = $counts['triage_blocked_count'];
        $legacyAudit = $this->isRoot()
            ? (new LegacyUnscopedDataAuditService($pdo))->countUnscoped()
            : null;
        $lastCronDispatch = null;
        try {
            $crStmt = $pdo->query("SELECT value FROM settings WHERE scope = 'system' AND name = 'cron.last_dispatch_summary' LIMIT 1");
            $rawCron = $crStmt ? $crStmt->fetchColumn() : false;
            if (is_string($rawCron) && $rawCron !== '') {
                $decodedCron = json_decode($rawCron, true);
                if (is_array($decodedCron)) {
                    $lastCronDispatch = $decodedCron;
                }
            }
        } catch (Throwable) {
        }

        return $this->success('SWARM_OVERVIEW', $this->t('swarm/messages.sync_ok'), [
            'runs' => $runs,
            'roster' => $roster,
            'decisions' => $decisions,
            'counts' => $counts,
            'triage_blocked_count' => $triageCount,
            'legacy_unscoped_audit' => $legacyAudit,
            'last_cron_dispatch' => $lastCronDispatch,
        ]);
    }

    public function runDetail(array $params = []): JsonResponse
    {
        $actor = $this->resolveInternalActor();
        if ($actor === null) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $runId = trim((string)($params['run_id'] ?? ''));
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $runId)) {
            return $this->error('SWARM_INVALID_ARGUMENT', $this->t('swarm/messages.invalid_argument'), 400);
        }
        $orgId = (int)$actor['organization_id'];
        $pdo = $this->container->get('db.pdo');
        try {
            $runStmt = $pdo->prepare(
                'SELECT swarm_run_id, parent_task_public_id, project_public_id, repo_scope, status, base_sha,
                        cost_usd, budget_limit_usd, summary, created_at, finished_at
                 FROM agent_swarm_runs
                 WHERE organization_id = :org AND swarm_run_id = :run
                 LIMIT 1'
            );
            $runStmt->execute(['org' => $orgId, 'run' => $runId]);
            $run = $runStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($run)) {
                return $this->error('SWARM_RUN_NOT_FOUND', $this->t('swarm/messages.run_not_found'), 404);
            }

            $participantsStmt = $pdo->prepare(
                'SELECT task_public_id, agent_id, created_at
                 FROM agent_swarm_participants
                 WHERE organization_id = :org AND swarm_run_id = :run
                 ORDER BY task_public_id ASC
                 LIMIT 50'
            );
            $participantsStmt->execute(['org' => $orgId, 'run' => $runId]);
            $participants = $participantsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $claimsStmt = $pdo->prepare(
                'SELECT normalized_path, task_public_id, agent_id, lease_generation, created_at
                 FROM agent_source_path_claims
                 WHERE organization_id = :org AND swarm_run_id = :run
                 ORDER BY normalized_path ASC
                 LIMIT 50'
            );
            $claimsStmt->execute(['org' => $orgId, 'run' => $runId]);
            $claims = $claimsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $eventsStmt = $pdo->prepare(
                'SELECT id, event_id, event_kind, stage, agent_id, task_public_id, body, created_at
                 FROM agent_swarm_events
                 WHERE organization_id = :org AND swarm_run_id = :run
                 ORDER BY id DESC
                 LIMIT 20'
            );
            $eventsStmt->execute(['org' => $orgId, 'run' => $runId]);
            $events = array_map(static function (array $ev): array {
                $ev['body'] = SecretOutputRedactor::redactString(mb_substr((string)($ev['body'] ?? ''), 0, 500));
                return $ev;
            }, $eventsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

            return $this->success('SWARM_RUN_DETAIL', $this->t('swarm/messages.sync_ok'), [
                'run' => SecretOutputRedactor::redactValue($run),
                'participants' => $participants,
                'path_claims' => $claims,
                'recent_events' => $events,
            ]);
        } catch (Throwable $e) {
            AppLog::error('[SwarmMonitor] Failed to load run detail: ' . $e->getMessage());
            return $this->error('SWARM_STORAGE_UNAVAILABLE', $this->t('swarm/messages.storage_unavailable'), 503);
        }
    }

    public function cancelRun(array $params = []): JsonResponse
    {
        $actor = $this->resolveInternalActor();
        if ($actor === null) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $runId = trim((string)($params['run_id'] ?? ''));
        try {
            $res = (new AgentSwarmCoordinationService($this->container->get('db.pdo')))->cancelRun(
                (int)$actor['organization_id'],
                (int)$actor['id'],
                $runId,
                'Cancelled via Swarm Monitor Kill Switch.'
            );
            return $this->success('SWARM_RUN_CANCELLED', $this->t('swarm/messages.sync_ok'), $res);
        } catch (Throwable $e) {
            if ($e->getMessage() === 'SWARM_RUN_NOT_FOUND') {
                return $this->error('SWARM_RUN_NOT_FOUND', $this->t('swarm/messages.run_not_found'), 404);
            }
            AppLog::error('[SwarmMonitor] Failed to cancel run: ' . $e->getMessage());
            return $this->error('SWARM_STORAGE_UNAVAILABLE', $this->t('swarm/messages.storage_unavailable'), 503);
        }
    }

    public function resolveDecision(array $params = []): JsonResponse
    {
        $actor = $this->resolveInternalActor();
        if ($actor === null) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $publicId = trim((string)($params['public_id'] ?? ''));
        $input = $this->request()->allInput();
        $option = trim((string)($input['chosen_option_key'] ?? ''));
        $note = isset($input['resolution_note']) && is_string($input['resolution_note']) ? $input['resolution_note'] : null;

        $res = (new SwarmDecisionService($this->container->get('db.pdo')))->resolve(
            (int)$actor['organization_id'],
            (int)$actor['id'],
            $publicId,
            $option,
            $note
        );
        if (isset($res['error'])) {
            return $this->error((string)$res['error'], $this->t('swarm/messages.invalid_argument'), 422);
        }
        return $this->success('SWARM_DECISION_RESOLVED', $this->t('swarm/messages.sync_ok'), $res);
    }

    public function resetTriage(array $params = []): JsonResponse
    {
        $actor = $this->resolveInternalActor();
        if ($actor === null) {
            return $this->error('FORBIDDEN', $this->t('common/messages.forbidden'), 403);
        }
        $publicId = trim((string)($params['public_id'] ?? ''));
        $orgId = (int)$actor['organization_id'];
        $pdo = $this->container->get('db.pdo');
        $stmt = $pdo->prepare('SELECT id FROM tasks WHERE organization_id = :org AND public_id = :pid AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['org' => $orgId, 'pid' => $publicId]);
        $taskId = $stmt->fetchColumn();
        if ($taskId === false) {
            return $this->error('TASK_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }
        $ok = (new AgentAntiLoopService($pdo))->resetTriage($orgId, (int)$taskId);
        if (!$ok) {
            return $this->error('SWARM_TRIAGE_RESET_FAILED', $this->t('swarm/messages.invalid_argument'), 422);
        }
        return $this->success('SWARM_TRIAGE_RESET', $this->t('swarm/messages.sync_ok'), ['ok' => true, 'task_public_id' => $publicId]);
    }

    private function isRoot(): bool
    {
        $auth = $this->user();
        if (!$auth || !isset($auth['user']) || !is_array($auth['user'])) {
            return false;
        }
        $rawUser = $auth['user'];
        if (!empty($rawUser['scope_restricted'])) {
            return false;
        }
        if (!empty($rawUser['is_root'])) {
            return true;
        }
        $actor = $this->organizationScopedActor($rawUser);
        return !empty($actor['is_root']) && empty($actor['scope_restricted']);
    }

    /** @return array<string,mixed>|null */
    private function resolveInternalActor(): ?array
    {
        $auth = $this->user();
        if (!$auth) {
            return null;
        }
        if ($this->rejectInvalidOrganizationContext() !== null) {
            return null;
        }
        $actor = $this->organizationScopedActor(is_array($auth['user'] ?? null) ? $auth['user'] : []);
        if (!empty($actor['is_external']) || (int)($actor['id'] ?? 0) < 1 || (int)($actor['organization_id'] ?? 0) < 1) {
            return null;
        }
        return $actor;
    }
}
