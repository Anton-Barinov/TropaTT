<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;

/**
 * Agent-hardened configuration health check.
 *
 * Reports the safety posture of MCP/REST concurrency preconditions, human
 * approvals for destructive and outbound/export actions, root MCP policy and
 * active API-key scoping. Never exposes secrets, tokens or raw config values.
 */
final class AgentConfigHealthService
{
    /** @var array<string,mixed> */
    private array $policyConfig;
    /** @var array<string,mixed> */
    private array $contractConfig;

    /**
     * @param array<string,mixed>|null $policyConfig
     * @param array<string,mixed>|null $contractConfig
     */
    public function __construct(
        private readonly ?PDO $pdo = null,
        ?array $policyConfig = null,
        ?array $contractConfig = null
    ) {
        if ($policyConfig === null) {
            $path = dirname(__DIR__, 3) . '/config/mcp_policy.php';
            $loaded = is_file($path) ? require $path : [];
            $policyConfig = is_array($loaded) ? $loaded : [];
        }
        if ($contractConfig === null) {
            $path = dirname(__DIR__, 3) . '/config/mcp_mutation_contract.php';
            $loaded = is_file($path) ? require $path : [];
            $contractConfig = is_array($loaded) ? $loaded : [];
        }
        $this->policyConfig = $policyConfig;
        $this->contractConfig = $contractConfig;
    }

    /** @return array<string,mixed> */
    public function report(): array
    {
        $warnings = [];
        $policy = new McpSafetyPolicyService($this->policyConfig);
        $concurrency = (array)($this->policyConfig['concurrency'] ?? []);
        $approvals = (array)($this->policyConfig['approvals'] ?? []);
        $guardedTools = (array)($concurrency['tools'] ?? []);
        $outboundTools = array_values(array_map('strval', (array)($approvals['outbound_tools'] ?? [])));
        $outboundMega = array_values(array_map('strval', (array)($approvals['outbound_mega_actions'] ?? [])));

        // 1. Root MCP deny default.
        $rootRaw = getenv('CRM_MCP_DENY_ROOT');
        $rootExplicitOff = $rootRaw !== false && trim((string)$rootRaw) !== ''
            && in_array(strtolower(trim((string)$rootRaw)), ['0', 'false', 'off', 'no'], true);
        $rootDeniedDefault = AgentProfile::hardened() || !$rootExplicitOff;
        if (!$rootDeniedDefault) {
            $warnings[] = [
                'code' => 'ROOT_MCP_ALLOWED_BY_ENV',
                'severity' => 'warning',
                'message' => 'CRM_MCP_DENY_ROOT is explicitly disabled; root/platform credentials may call MCP tools. Use a scoped API key or OAuth token and remove the override.',
            ];
        }

        // 2. Strict preconditions (mandatory; legacy env switches are ignored).
        $mcpPreconditionsOk = $policy->concurrencyEnabled() && $guardedTools !== [];
        if (!$mcpPreconditionsOk) {
            $warnings[] = [
                'code' => 'MCP_CONCURRENCY_DISABLED',
                'severity' => 'critical',
                'message' => 'Strict MCP optimistic concurrency is disabled in config/mcp_policy.php.',
            ];
        }
        $ignoredSwitches = $rootExplicitOff && AgentProfile::hardened() ? ['CRM_MCP_DENY_ROOT'] : [];
        foreach (['CRM_MCP_REQUIRE_ROW_VERSION', 'CRM_REST_REQUIRE_ROW_VERSION', 'CRM_MCP_APPROVAL_REQUIRED'] as $env) {
            $raw = getenv($env);
            if ($raw !== false && trim((string)$raw) !== ''
                && in_array(strtolower(trim((string)$raw)), ['0', 'false', 'off', 'no'], true)) {
                $ignoredSwitches[] = $env;
            }
        }

        // 3. Outbound/export approval coverage.
        $sampleOutbound = [
            ['crm_execute_ai_action', []],
            ['crm_ai', ['action' => 'execute_action']],
            ['crm_admin', ['action' => 'export_agent_telemetry']],
            ['crm_create_webhook', []],
            ['crm_update_webhook', []],
            ['crm_test_webhook', []],
            ['crm_create_export_job', []],
            ['crm_download_export_job', []],
            ['crm_export_knowledge_all', []],
            ['crm_export_spec', []],
            ['crm_invite_external_user', []],
            ['crm_admin', ['action' => 'create_webhook']],
            ['crm_admin', ['action' => 'create_export_job']],
            ['crm_knowledge', ['action' => 'export_all']],
            ['crm_crm', ['action' => 'invite_external_user']],
        ];
        $approvalMissing = [];
        foreach ($sampleOutbound as [$tool, $args]) {
            if (!$policy->requiresApproval($tool, $args)) {
                $approvalMissing[] = $tool . (($args['action'] ?? '') !== '' ? '/' . $args['action'] : '');
            }
        }
        $approvalsOk = $policy->approvalEnabled() && array_intersect(['crm_create_webhook', 'crm_create_export_job'], $outboundTools) === ['crm_create_webhook', 'crm_create_export_job'] && $approvalMissing === [];
        if (!$approvalsOk) {
            $warnings[] = [
                'code' => 'OUTBOUND_APPROVALS_INCOMPLETE',
                'severity' => 'critical',
                'message' => 'Human approval is not enforced for all outbound/export tools: ' . implode(', ', $approvalMissing ?: ['policy configuration']),
            ];
        }

        // 4. Public mutation contract present.
        $contractTools = array_keys((array)($this->contractConfig['unversioned_update_tools'] ?? []));
        $contractScript = dirname(__DIR__, 3) . '/scripts/mcp_mutation_contract_check.php';
        $contractOk = $contractTools !== [] && is_file($contractScript);
        if (!$contractOk) {
            $warnings[] = [
                'code' => 'MUTATION_CONTRACT_MISSING',
                'severity' => 'warning',
                'message' => 'Public MCP mutation contract registry/check script is missing.',
            ];
        }

        // 5. Active API key scoping.
        $keyStats = [
            'available' => false,
            'active_keys' => 0,
            'scoped_keys' => 0,
            'unscoped_keys' => 0,
            'root_bound_unscoped_keys' => 0,
            'keys_without_expiry' => 0,
            'keys_without_resource_binding' => 0,
            'expired_keys' => 0,
        ];
        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->query(
                    'SELECT k.scopes AS key_scopes, c.scopes AS client_scopes, k.expires_at, k.bound_resource_public_id, u.is_root AS user_is_root
                     FROM api_keys k
                     JOIN api_clients c ON c.id = k.client_id
                     LEFT JOIN users u ON u.id = k.user_id
                     WHERE k.revoked_at IS NULL AND (c.is_active IS NULL OR c.is_active = 1)'
                );
                $hasBindingCol = true;
            } catch (\Throwable) {
                $hasBindingCol = false;
                try {
                    $stmt = $this->pdo->query(
                        'SELECT k.scopes AS key_scopes, c.scopes AS client_scopes, k.expires_at, u.is_root AS user_is_root
                         FROM api_keys k
                         JOIN api_clients c ON c.id = k.client_id
                         LEFT JOIN users u ON u.id = k.user_id
                         WHERE k.revoked_at IS NULL AND (c.is_active IS NULL OR c.is_active = 1)'
                    );
                } catch (\Throwable) {
                    $stmt = false;
                }
            }
            if ($stmt !== false) {
                $keyStats['available'] = true;
                $nowTs = time();
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $keyStats['active_keys']++;
                    $keyScopes = $this->decodeScopes($row['key_scopes'] ?? null);
                    $clientScopes = $this->decodeScopes($row['client_scopes'] ?? null);
                    $unrestricted = $this->isUnrestricted($keyScopes) && $this->isUnrestricted($clientScopes);
                    if ($unrestricted) {
                        $keyStats['unscoped_keys']++;
                        if ((int)($row['user_is_root'] ?? 0) === 1) {
                            $keyStats['root_bound_unscoped_keys']++;
                        }
                    } else {
                        $keyStats['scoped_keys']++;
                    }
                    $expRaw = trim((string)($row['expires_at'] ?? ''));
                    if ($expRaw === '') {
                        $keyStats['keys_without_expiry']++;
                    } else {
                        $expTs = strtotime($expRaw . ' UTC');
                        if ($expTs !== false && $expTs <= $nowTs) {
                            $keyStats['expired_keys']++;
                        }
                    }
                    if (!$hasBindingCol || trim((string)($row['bound_resource_public_id'] ?? '')) === '') {
                        $keyStats['keys_without_resource_binding']++;
                    }
                }
            }
        }
        if ($keyStats['available'] && $keyStats['unscoped_keys'] > 0) {
            $warnings[] = [
                'code' => 'UNSCOPED_ACTIVE_API_KEYS',
                'severity' => $keyStats['root_bound_unscoped_keys'] > 0 ? 'critical' : 'warning',
                'message' => sprintf(
                    '%d active API key(s) are unrestricted; %d are bound to root users. Rotate them with explicit scopes (default new keys use the read-only preset).',
                    $keyStats['unscoped_keys'],
                    $keyStats['root_bound_unscoped_keys']
                ),
            ];
        }
        if ($keyStats['available'] && $keyStats['active_keys'] > 0 && $keyStats['keys_without_expiry'] === $keyStats['active_keys']) {
            $warnings[] = [
                'code' => 'API_KEYS_WITHOUT_EXPIRY',
                'severity' => 'warning',
                'message' => 'All active API keys have no expiry date; prefer bounded key lifetimes and rotate regularly.',
            ];
        }

        $hasCritical = false;
        foreach ($warnings as $warning) {
            if (($warning['severity'] ?? '') === 'critical') {
                $hasCritical = true;
                break;
            }
        }
        $status = $warnings === [] ? 'healthy' : ($hasCritical ? 'critical' : 'needs_attention');

        return [
            'profile' => AgentProfile::hardened() ? 'agent-hardened' : 'standard',
            'status' => $status,
            'ok' => $warnings === [],
            'generated_at' => gmdate('c'),
            'checks' => [
                'root_mcp_denied_by_default' => [
                    'ok' => $rootDeniedDefault,
                    'explicit_override' => $rootExplicitOff,
                ],
                'strict_mcp_preconditions' => [
                    'ok' => $mcpPreconditionsOk,
                    'enabled' => $policy->concurrencyEnabled(),
                    'guarded_tools' => count($guardedTools),
                ],
                'strict_rest_preconditions' => [
                    'ok' => true,
                    'enabled' => true,
                ],
                'strict_approvals' => [
                    'ok' => $policy->approvalEnabled(),
                    'enabled' => $policy->approvalEnabled(),
                    'outbound_tools' => count($outboundTools),
                    'outbound_mega_actions' => count($outboundMega),
                ],
                'outbound_export_approvals' => [
                    'ok' => $approvalsOk,
                    'missing' => $approvalMissing,
                ],
                'mutation_contract' => [
                    'ok' => $contractOk,
                    'unversioned_update_tools' => count($contractTools),
                    'check_script_present' => is_file($contractScript),
                ],
                'scoped_api_keys' => array_merge(['ok' => !$keyStats['available'] || $keyStats['unscoped_keys'] === 0], $keyStats),
                'ignored_legacy_switches' => $ignoredSwitches,
            ],
            'warnings' => $warnings,
        ];
    }

    /** @return list<string> */
    private function decodeScopes(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_map('strval', $raw));
        }
        $text = trim((string)$raw);
        if ($text === '') {
            return [];
        }
        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $decoded), static fn(string $v): bool => $v !== ''));
    }

    /** @param list<string> $scopes */
    private function isUnrestricted(array $scopes): bool
    {
        return $scopes === [] || $scopes === ['*'] || in_array('*', $scopes, true);
    }
}
