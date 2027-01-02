<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Single-call session passport for AI agents (`crm_agent_whoami`).
 * Replaces 4-5 startup calls with one compact (<400 token) summary.
 */
final class AgentWhoamiService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    public function build(array $actor, array $extra = []): array
    {
        $userId = (int)($actor['id'] ?? 0);
        $orgId = (int)($actor['organization_id'] ?? 0);
        $activeLeases = 0;
        $openDecisions = 0;
        $triageBlocked = 0;

        if ($orgId > 0) {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $nowExpr = $driver === 'sqlite' ? "CAST(strftime('%s','now') AS INTEGER)" : 'UNIX_TIMESTAMP()';
            try {
                $stmt = $this->pdo->prepare(
                    "SELECT
                        (SELECT COUNT(*) FROM agent_leases WHERE organization_id = :org1 AND owner_user_id = :uid AND expires_at > {$nowExpr}) AS active_leases,
                        (SELECT COUNT(*) FROM swarm_decisions WHERE organization_id = :org2 AND status = 'open') AS open_decisions,
                        (SELECT COUNT(*) FROM tasks WHERE organization_id = :org3 AND needs_human_triage = 1 AND deleted_at IS NULL) AS triage_blocked"
                );
                $stmt->execute(['org1' => $orgId, 'uid' => $userId, 'org2' => $orgId, 'org3' => $orgId]);
                $counts = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($counts)) {
                    $activeLeases = (int)($counts['active_leases'] ?? 0);
                    $openDecisions = (int)($counts['open_decisions'] ?? 0);
                    $triageBlocked = (int)($counts['triage_blocked'] ?? 0);
                }
            } catch (Throwable) {
                // Legacy schema fallback when one of the optional tables is absent.
                try {
                    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM agent_leases WHERE organization_id = :org AND owner_user_id = :uid AND expires_at > {$nowExpr}");
                    $stmt->execute(['org' => $orgId, 'uid' => $userId]);
                    $activeLeases = (int)$stmt->fetchColumn();
                } catch (Throwable) {
                }
                try {
                    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM swarm_decisions WHERE organization_id = :org AND status = 'open'");
                    $stmt->execute(['org' => $orgId]);
                    $openDecisions = (int)$stmt->fetchColumn();
                } catch (Throwable) {
                }
                try {
                    $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM tasks WHERE organization_id = :org AND needs_human_triage = 1 AND deleted_at IS NULL');
                    $stmt->execute(['org' => $orgId]);
                    $triageBlocked = (int)$stmt->fetchColumn();
                } catch (Throwable) {
                }
            }
        }

        $capService = new AgentPipelineCapabilityService();
        $coreVersion = $capService->resolveCoreVersion();
        $swarmEnabled = $capService->isSwarmEnabledViaRuntime($this->pdo, $coreVersion);
        $toolsetActive = isset($extra['toolset']) ? (string)$extra['toolset'] : 'core';
        $permsFile = dirname(__DIR__, 3) . '/config/mcp_permissions.php';
        $permsMtime = is_file($permsFile) ? (int)@filemtime($permsFile) : 0;
        $capabilitiesHash = substr(hash('sha256', json_encode([$coreVersion, $swarmEnabled, $toolsetActive, $permsMtime], JSON_UNESCAPED_SLASHES) ?: ''), 0, 16);
        $concurrency = new McpConcurrencyService($this->pdo);
        $migrationHead = null;
        try {
            $mStmt = $this->pdo->query('SELECT migration_key FROM migrations ORDER BY id DESC LIMIT 1');
            $rawHead = $mStmt ? $mStmt->fetchColumn() : false;
            if (is_string($rawHead) && $rawHead !== '') {
                $migrationHead = $rawHead;
            }
        } catch (Throwable) {
        }

        return [
            'user' => [
                'public_id' => (string)($actor['public_id'] ?? ''),
                'full_name' => (string)($actor['full_name'] ?? ''),
                'is_external' => !empty($actor['is_external']),
                'is_root' => !empty($actor['is_root']),
            ],
            'organization' => [
                'public_id' => (string)($actor['organization_public_id'] ?? ''),
                'id_scoped' => $orgId > 0,
            ],
            'credential' => [
                'api_key_public_id' => (string)($actor['api_key_public_id'] ?? ''),
                'default_agent_id' => isset($actor['default_agent_id']) ? (string)$actor['default_agent_id'] : null,
                'default_role' => isset($actor['default_role']) ? (string)$actor['default_role'] : null,
                'proposal_only' => !empty($actor['proposal_only']),
                'bound_resource_type' => isset($actor['bound_resource_type']) ? (string)$actor['bound_resource_type'] : null,
                'bound_resource_public_id' => isset($actor['bound_resource_public_id']) ? (string)$actor['bound_resource_public_id'] : null,
            ],
            'limits' => [
                'workspace_concurrency_max' => $concurrency->workspaceLimit(),
                'credential_concurrency_max' => $concurrency->credentialLimit(),
                'read_workspace_concurrency_max' => $concurrency->readWorkspaceLimit(),
                'read_credential_concurrency_max' => $concurrency->readCredentialLimit(),
                'batch_max_calls' => 10,
                'batch_max_bytes' => max(65536, min(4194304, (int)(getenv('CRM_MCP_BATCH_MAX_BYTES') ?: 2097152))),
                'jsonrpc_batch_max' => 20,
                'tasks_by_ids_max' => 25,
                'retry_backoff_base_ms' => 500,
                'retry_backoff_max_ms' => 15000,
            ],
            'capabilities' => [
                'core_version' => $coreVersion,
                'capabilities_hash' => $capabilitiesHash,
                'migration_head' => $migrationHead,
                'swarm_enabled' => $swarmEnabled,
                'toolset_active' => $toolsetActive,
            ],
            'active_work' => [
                'active_leases_count' => $activeLeases,
                'open_decisions_count' => $openDecisions,
                'triage_blocked_count' => $triageBlocked,
            ],
            'status_semantics' => $this->loadStatusSemantics($orgId),
            'server_now' => gmdate('c'),
        ];
    }

    /** @return list<array{code:string,is_closed:bool}> */
    private function loadStatusSemantics(int $orgId): array
    {
        if ($orgId < 1) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT code, is_closed FROM statuses
                 WHERE organization_id = :org OR organization_id IS NULL
                 ORDER BY sort_order ASC, id ASC
                 LIMIT 30'
            );
            $stmt->execute(['org' => $orgId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return array_map(static fn(array $r): array => [
                'code' => (string)($r['code'] ?? ''),
                'is_closed' => !empty($r['is_closed']),
            ], $rows);
        } catch (Throwable) {
            return [];
        }
    }
}
