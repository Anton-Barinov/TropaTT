<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\AppLog;
use PDO;
use Throwable;

/**
 * Verifies inbound Git/CI webhook signatures (GitHub/Gitea HMAC-SHA256, GitLab token),
 * extracts task_key from branch/PR metadata, and updates `task_git_links`.
 */
final class GitWebhookService
{
    public function __construct(private readonly PDO $pdo) {}

    public function verifySignature(string $provider, string $rawBody, string $secret, array $headers): bool
    {
        $secret = trim($secret);
        if ($secret === '') {
            return false;
        }
        $provider = strtolower(trim($provider));
        if ($provider === 'github') {
            $sig = (string)($headers['x-hub-signature-256'] ?? '');
            $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
            return $sig !== '' && hash_equals($expected, $sig);
        }
        if ($provider === 'gitlab') {
            $token = (string)($headers['x-gitlab-token'] ?? '');
            return $token !== '' && hash_equals($secret, $token);
        }
        if ($provider === 'gitea') {
            $sig = (string)($headers['x-gitea-signature'] ?? '');
            $expected = hash_hmac('sha256', $rawBody, $secret);
            return $sig !== '' && hash_equals($expected, $sig);
        }
        return false;
    }

    /**
     * Builds a deterministic replay-protection key from provider delivery headers
     * or falls back to a SHA-256 hash of provider + raw payload body.
     *
     * @param array<string,string> $headers
     */
    public function resolveDeliveryKey(string $provider, string $rawBody, array $headers): string
    {
        $deliveryId = trim((string)(
            $headers['x-github-delivery']
            ?? $headers['x-gitea-delivery']
            ?? $headers['x-gitlab-event-uuid']
            ?? ''
        ));
        if ($deliveryId !== '') {
            return hash('sha256', strtolower(trim($provider)) . ':id:' . $deliveryId);
        }
        return hash('sha256', strtolower(trim($provider)) . ':body:' . $rawBody);
    }

    /**
     * Claims a webhook delivery key for replay protection (TTL 24h, bounded ring).
     * Returns false if this delivery was already processed.
     */
    public function claimDelivery(int $organizationId, string $provider, string $deliveryKey, int $ttlSeconds = 86400): bool
    {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{64}\z/D', $deliveryKey)) {
            return false;
        }
        $storageBase = rtrim((string)(getenv('CRM_STORAGE_BASE') ?: dirname(__DIR__, 4) . '/storage_api'), '/\\');
        $storageDir = $storageBase . '/webhook_dedup';
        if (!is_dir($storageDir) && !@mkdir($storageDir, 0770, true) && !is_dir($storageDir)) {
            AppLog::error('[GitWebhook] Replay dedup dir unavailable: ' . $storageDir);
            return false;
        }
        $safeProvider = preg_replace('/[^a-z0-9_-]/', '', strtolower($provider)) ?: 'git';
        $filePath = $storageDir . '/org_' . $organizationId . '_' . $safeProvider . '.json';
        $fp = @fopen($filePath, 'c+');
        if (!is_resource($fp)) {
            AppLog::error('[GitWebhook] Replay dedup file not writable: ' . $filePath);
            return false;
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                AppLog::error('[GitWebhook] Replay dedup lock failed: ' . $filePath);
                return false;
            }
            $raw = stream_get_contents($fp);
            $entries = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($entries)) {
                $entries = [];
            }
            $now = time();
            $pruned = [];
            foreach ($entries as $key => $expiresAt) {
                if (is_string($key) && is_int($expiresAt) && $expiresAt > $now) {
                    $pruned[$key] = $expiresAt;
                }
            }
            if (isset($pruned[$deliveryKey])) {
                return false;
            }
            $pruned[$deliveryKey] = $now + max(60, $ttlSeconds);
            if (count($pruned) > 1000) {
                asort($pruned);
                $pruned = array_slice($pruned, -1000, null, true);
            }
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, (string)json_encode($pruned, JSON_UNESCAPED_SLASHES));
            fflush($fp);
            return true;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function extractTaskKey(string ...$sources): ?string
    {
        foreach ($sources as $src) {
            if (preg_match('/\b([A-Z][A-Z0-9]{1,12}-\d{1,8})\b/', $src, $m) === 1) {
                return $m[1];
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function handleEvent(int $organizationId, string $provider, array $payload): array
    {
        $repo = mb_substr(trim((string)($payload['repository']['full_name'] ?? $payload['project']['path_with_namespace'] ?? '')), 0, 160);
        $branch = trim((string)($payload['pull_request']['head']['ref'] ?? $payload['object_attributes']['source_branch'] ?? $payload['ref'] ?? ''));
        $branch = mb_substr((string)preg_replace('#^refs/heads/#', '', $branch), 0, 160);
        $title = trim((string)($payload['pull_request']['title'] ?? $payload['object_attributes']['title'] ?? ''));
        $prNumber = isset($payload['pull_request']['number']) ? max(0, (int)$payload['pull_request']['number']) : (isset($payload['object_attributes']['iid']) ? max(0, (int)$payload['object_attributes']['iid']) : 0);
        $prUrl = trim((string)($payload['pull_request']['html_url'] ?? $payload['object_attributes']['url'] ?? ''));
        if ($prUrl !== '') {
            $scheme = strtolower((string)(parse_url($prUrl, PHP_URL_SCHEME) ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                $prUrl = '';
            } else {
                $prUrl = mb_substr($prUrl, 0, 512);
            }
        }
        $headSha = mb_substr(trim((string)($payload['pull_request']['head']['sha'] ?? $payload['after'] ?? $payload['commit']['id'] ?? '')), 0, 64);
        $ciStatus = strtolower(trim((string)($payload['check_run']['conclusion'] ?? $payload['state'] ?? $payload['object_attributes']['status'] ?? 'unknown')));
        if (!in_array($ciStatus, ['pending', 'success', 'failure', 'error', 'unknown'], true)) {
            $ciStatus = 'unknown';
        }
        $ciSummary = mb_substr(trim((string)($payload['check_run']['output']['summary'] ?? $payload['description'] ?? '')), 0, 2048);

        $taskKey = $this->extractTaskKey($branch, $title);
        if ($taskKey === null || $repo === '') {
            return ['ok' => true, 'matched' => false];
        }

        $stmt = $this->pdo->prepare('SELECT id, public_id FROM tasks WHERE organization_id = :org AND task_key = :key AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['org' => $organizationId, 'key' => $taskKey]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($task)) {
            return ['ok' => true, 'matched' => false, 'task_key' => $taskKey];
        }

        $now = gmdate('Y-m-d H:i:s');
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $this->pdo->prepare(
                'INSERT INTO task_git_links (organization_id, task_id, repo_full_name, branch_name, pr_number, pr_url, head_sha, ci_status, ci_summary, updated_at)
                 VALUES (:org, :tid, :repo, :branch, :pr, :url, :sha, :status, :summary, :now)
                 ON DUPLICATE KEY UPDATE
                     branch_name = VALUES(branch_name),
                     pr_url = COALESCE(NULLIF(VALUES(pr_url), \'\'), pr_url),
                     head_sha = COALESCE(NULLIF(VALUES(head_sha), \'\'), head_sha),
                     ci_status = VALUES(ci_status),
                     ci_summary = VALUES(ci_summary),
                     updated_at = VALUES(updated_at)'
            )->execute([
                'org' => $organizationId, 'tid' => (int)$task['id'], 'repo' => $repo,
                'branch' => $branch, 'pr' => $prNumber, 'url' => $prUrl,
                'sha' => $headSha, 'status' => $ciStatus, 'summary' => $ciSummary, 'now' => $now,
            ]);
        } else {
            $this->pdo->prepare(
                'INSERT INTO task_git_links (organization_id, task_id, repo_full_name, branch_name, pr_number, pr_url, head_sha, ci_status, ci_summary, updated_at)
                 VALUES (:org, :tid, :repo, :branch, :pr, :url, :sha, :status, :summary, :now)
                 ON CONFLICT(organization_id, task_id, repo_full_name, pr_number) DO UPDATE SET
                     branch_name = excluded.branch_name,
                     pr_url = COALESCE(NULLIF(excluded.pr_url, \'\'), pr_url),
                     head_sha = COALESCE(NULLIF(excluded.head_sha, \'\'), head_sha),
                     ci_status = excluded.ci_status,
                     ci_summary = excluded.ci_summary,
                     updated_at = excluded.updated_at'
            )->execute([
                'org' => $organizationId, 'tid' => (int)$task['id'], 'repo' => $repo,
                'branch' => $branch, 'pr' => $prNumber, 'url' => $prUrl,
                'sha' => $headSha, 'status' => $ciStatus, 'summary' => $ciSummary, 'now' => $now,
            ]);
        }

        $eventsEmitted = 0;
        if (in_array($ciStatus, ['failure', 'error'], true)) {
            $eventsEmitted = $this->emitSwarmCiBlocker(
                $organizationId,
                (string)$task['public_id'],
                $provider,
                $repo,
                $branch,
                $headSha,
                $ciStatus,
                $ciSummary
            );
        }

        return [
            'ok' => true,
            'matched' => true,
            'task_key' => $taskKey,
            'ci_status' => $ciStatus,
            'provider' => $provider,
            'swarm_events_emitted' => $eventsEmitted,
        ];
    }

    private function emitSwarmCiBlocker(
        int $orgId,
        string $taskPublicId,
        string $provider,
        string $repo,
        string $branch,
        string $headSha,
        string $ciStatus,
        string $ciSummary
    ): int {
        $emitted = 0;
        try {
            $stmt = $this->pdo->prepare(
                "SELECT p.swarm_run_id, r.created_by_user_id
                 FROM agent_swarm_participants p
                 JOIN agent_swarm_runs r ON r.organization_id = p.organization_id AND r.swarm_run_id = p.swarm_run_id
                 WHERE p.organization_id = :org AND p.task_public_id = :task AND r.status IN ('active', 'paused')"
            );
            $stmt->execute(['org' => $orgId, 'task' => $taskPublicId]);
            $runs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($runs === []) {
                return 0;
            }
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'UTC_TIMESTAMP()';
            $agentId = 'ci-' . (preg_replace('/[^a-z0-9_-]/', '', strtolower($provider)) ?: 'git');
            $body = 'CI ' . $ciStatus . ' on ' . $repo . ($branch !== '' ? ' (' . $branch . ')' : '')
                . ($headSha !== '' ? ' @ ' . substr($headSha, 0, 12) : '')
                . ($ciSummary !== '' ? ': ' . mb_substr($ciSummary, 0, 500) : '');
            foreach ($runs as $run) {
                $srun = (string)$run['swarm_run_id'];
                $eid = bin2hex(random_bytes(16));
                $hash = hash('sha256', $eid . $body);
                $this->pdo->prepare(
                    "INSERT INTO agent_swarm_events
                        (organization_id, swarm_run_id, event_id, operation_id, event_kind, stage, owner_user_id, agent_id, task_public_id, lease_run_id, lease_generation, body, payload_hash, created_at)
                     VALUES (:org, :srun, :eid, :op, 'blocker', 'ci', :owner, :agent, :task, :lrun, 1, :body, :hash, {$nowSql})"
                )->execute([
                    'org' => $orgId,
                    'srun' => $srun,
                    'eid' => $eid,
                    'op' => 'ci_' . substr(hash('sha256', $headSha . $ciStatus . $srun), 0, 16),
                    'owner' => (int)$run['created_by_user_id'],
                    'agent' => $agentId,
                    'task' => $taskPublicId,
                    'lrun' => $agentId,
                    'body' => $body,
                    'hash' => $hash,
                ]);
                if ($driver === 'sqlite') {
                    $this->pdo->prepare(
                        'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                         VALUES (:org, :run, 0, 1, CURRENT_TIMESTAMP)
                         ON CONFLICT(organization_id, swarm_run_id) DO UPDATE SET state_version = state_version + 1, updated_at = CURRENT_TIMESTAMP'
                    )->execute(['org' => $orgId, 'run' => $srun]);
                } else {
                    $this->pdo->prepare(
                        'INSERT INTO swarm_watermarks (organization_id, swarm_run_id, last_event_id, state_version, updated_at)
                         VALUES (:org, :run, 0, 1, UTC_TIMESTAMP())
                         ON DUPLICATE KEY UPDATE state_version = state_version + 1, updated_at = UTC_TIMESTAMP()'
                    )->execute(['org' => $orgId, 'run' => $srun]);
                }
                $emitted++;
            }
        } catch (Throwable) {
        }
        return $emitted;
    }
}
