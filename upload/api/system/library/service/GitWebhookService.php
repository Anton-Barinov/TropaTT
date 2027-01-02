<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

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
        $repo = trim((string)($payload['repository']['full_name'] ?? $payload['project']['path_with_namespace'] ?? ''));
        $branch = trim((string)($payload['pull_request']['head']['ref'] ?? $payload['object_attributes']['source_branch'] ?? $payload['ref'] ?? ''));
        $branch = (string)preg_replace('#^refs/heads/#', '', $branch);
        $title = trim((string)($payload['pull_request']['title'] ?? $payload['object_attributes']['title'] ?? ''));
        $prNumber = isset($payload['pull_request']['number']) ? (int)$payload['pull_request']['number'] : (isset($payload['object_attributes']['iid']) ? (int)$payload['object_attributes']['iid'] : 0);
        $prUrl = trim((string)($payload['pull_request']['html_url'] ?? $payload['object_attributes']['url'] ?? ''));
        $headSha = trim((string)($payload['pull_request']['head']['sha'] ?? $payload['after'] ?? $payload['commit']['id'] ?? ''));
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
                     head_sha = excluded.head_sha,
                     ci_status = excluded.ci_status,
                     ci_summary = excluded.ci_summary,
                     updated_at = excluded.updated_at'
            )->execute([
                'org' => $organizationId, 'tid' => (int)$task['id'], 'repo' => $repo,
                'branch' => $branch, 'pr' => $prNumber, 'url' => $prUrl,
                'sha' => $headSha, 'status' => $ciStatus, 'summary' => $ciSummary, 'now' => $now,
            ]);
        }

        return ['ok' => true, 'matched' => true, 'task_key' => $taskKey, 'ci_status' => $ciStatus, 'provider' => $provider];
    }
}
