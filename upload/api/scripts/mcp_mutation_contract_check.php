<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Public MCP mutation/optimistic-locking contract.
 *
 * Fails CI when a mutating MCP tool is added without an explicit concurrency
 * policy (row_version/expected_row_version/If-Match), when a policy entry has
 * no matching schema fields, or when a mega-tool action bypasses the policy.
 */

use Api\Controller\Mcp\McpController;
use Api\System\Library\Container;
use Api\System\Library\Service\McpSafetyPolicyService;
use Api\System\Library\Support\Autoloader;

require_once __DIR__ . '/../system/library/support/Autoloader.php';

$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

try {
    $controller = new McpController(new Container());
    $definitions = (new ReflectionMethod($controller, 'toolDefinitions'))->invoke($controller);
    $schemas = [];
    foreach ($definitions as $definition) {
        $name = (string)($definition['name'] ?? '');
        if ($name !== '') {
            $schemas[$name] = (array)($definition['inputSchema'] ?? []);
        }
    }
    $check($schemas !== [], 'McpController::toolDefinitions() returned no tools');

    $policyConfig = require $apiRoot . '/config/mcp_policy.php';
    $policyTools = (array)($policyConfig['concurrency']['tools'] ?? []);
    $check($policyTools !== [], 'mcp_policy.php has no concurrency.tools');

    $permissions = require $apiRoot . '/config/mcp_permissions.php';
    $megaPermissions = require $apiRoot . '/config/mcp_mega_action_permissions.php';
    $contract = require $apiRoot . '/config/mcp_mutation_contract.php';
    $unversioned = (array)($contract['unversioned_update_tools'] ?? []);

    $safety = new McpSafetyPolicyService($policyConfig);

    // 0. Agent-hardened defaults: mandatory preconditions and approvals cannot
    //    be disabled via config/env, root MCP is denied by default, and
    //    outbound/export actions require human approval.
    $check(($policyConfig['concurrency']['enabled'] ?? false) === true, 'strict MCP concurrency must be enabled unconditionally');
    $check(($policyConfig['approvals']['enabled'] ?? false) === true, 'MCP approvals must be enabled unconditionally');
    $approvalsConfig = (array)($policyConfig['approvals'] ?? []);
    $outboundTools = array_values(array_map('strval', (array)($approvalsConfig['outbound_tools'] ?? [])));
    $outboundMega = array_values(array_map('strval', (array)($approvalsConfig['outbound_mega_actions'] ?? [])));
    $check($outboundTools !== [] && $outboundMega !== [], 'outbound/export approval lists must not be empty');
    foreach ([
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
    ] as [$tool, $args]) {
        $label = $tool . (($args['action'] ?? '') !== '' ? '/' . $args['action'] : '');
        $check($safety->requiresApproval($tool, $args) === true, 'outbound/export action must require approval: ' . $label);
        $properties = (array)($schemas[$tool]['properties'] ?? []);
        $check(isset($properties['dry_run'], $properties['approval_public_id']), 'outbound/export action schema must expose dry_run and approval_public_id: ' . $label);
    }
    $rootContainer = new Container();
    $rootContainer->set('auth_user', ['user' => ['id' => 1, 'public_id' => 'usr_contract_root', 'is_root' => true]]);
    $rootContainer->set('request', new \Api\System\Library\Http\Request('POST', '/api/index.php', '/api/index.php', ['route' => 'api/v1/mcp'], [], [], [], ['HTTP_HOST' => 'localhost'], [], '{}', 'contract-root', 'contract-root', 'en-gb'));
    putenv('CRM_MCP_DENY_ROOT');
    $rootController = new McpController($rootContainer);
    $rootDenied = (new ReflectionMethod($rootController, 'mcpRootAccessDenied'))->invoke($rootController);
    $check($rootDenied === true, 'root/platform credentials must be denied on MCP by default');
    $healthService = new \Api\System\Library\Service\AgentConfigHealthService(null, $policyConfig, $contract);
    $health = $healthService->report();
    $check(($health['checks']['root_mcp_denied_by_default']['ok'] ?? false) === true, 'config health must confirm root MCP deny default');
    $check(($health['checks']['strict_mcp_preconditions']['ok'] ?? false) === true, 'config health must confirm strict MCP preconditions');
    $check(($health['checks']['outbound_export_approvals']['ok'] ?? false) === true, 'config health must confirm outbound/export approvals');

    // 1. Every concurrency policy entry must be a real tool with both
    //    row_version schema fields and an active 428 precondition gate.
    foreach ($policyTools as $tool => $entry) {
        $check(isset($schemas[$tool]), "policy lists unknown tool: {$tool}");
        $properties = (array)($schemas[$tool]['properties'] ?? []);
        $check(isset($properties['row_version']), "{$tool} schema is missing row_version");
        $check(isset($properties['expected_row_version']), "{$tool} schema is missing expected_row_version");
        $check(trim((string)($entry['entity'] ?? '')) !== '', "{$tool} policy has no entity name");
        $self = $tool === 'crm_update_profile' && ($entry['target'] ?? '') === 'self';
        $check($self || ($entry['id_keys'] ?? []) !== [], "{$tool} policy has no id_keys");
        $check(isset($permissions[$tool]), "{$tool} is missing from config/mcp_permissions.php");

        $sampleArgs = [];
        foreach ((array)($entry['id_keys'] ?? ['public_id']) as $idKey) {
            $sampleArgs[(string)$idKey] = 'contract_id';
        }
        $missing = $safety->prepareConcurrency($tool, $sampleArgs, null);
        $check(
            ($missing['ok'] ?? true) === false
            && ($missing['code'] ?? '') === McpSafetyPolicyService::CODE_ROW_VERSION_REQUIRED
            && ($missing['status'] ?? 0) === 428,
            "{$tool} without row_version must return ROW_VERSION_REQUIRED (428)"
        );
        $accepted = $safety->prepareConcurrency($tool, $sampleArgs + ['row_version' => 2], null);
        $check(
            ($accepted['ok'] ?? false) === true
            && (int)($accepted['arguments']['row_version'] ?? 0) === 2,
            "{$tool} must accept row_version"
        );
    }

    // 2. Every direct update/move/edit tool must be locked or explicitly
    //    classified as a non-versioned mutation.
    foreach ($schemas as $name => $schema) {
        if (!preg_match('/^crm_(update|move|edit)_/', $name)) {
            continue;
        }
        $inPolicy = isset($policyTools[$name]);
        $isExempt = array_key_exists($name, $unversioned);
        if (!$inPolicy && !$isExempt) {
            $failures[] = "mutating tool {$name} has no concurrency policy; add row_version lock to config/mcp_policy.php or document the exception in config/mcp_mutation_contract.php";
        }
        if ($inPolicy && $isExempt) {
            $failures[] = "{$name} is both concurrency-policy guarded and exempted as unversioned";
        }
    }
    foreach ($unversioned as $tool => $reason) {
        $check(isset($schemas[$tool]), "mutation contract lists unknown tool: {$tool}");
        $check(!isset($policyTools[$tool]), "{$tool} is listed as unversioned but also has a concurrency policy");
        $check(trim((string)$reason) !== '', "{$tool} unversioned exception must document a reason");
    }

    // 3. Mega-tool actions in the concurrency map must target a real policy,
    //    a declared mega action permission and schema fields.
    $megaMap = (array)(new ReflectionClass(McpSafetyPolicyService::class))->getConstant('MEGA_CONCURRENCY_ACTIONS');
    $check($megaMap !== [], 'MEGA_CONCURRENCY_ACTIONS is missing');
    foreach ($megaMap as $megaTool => $actions) {
        $check(isset($schemas[$megaTool]), "mega concurrency map references unknown tool: {$megaTool}");
        $properties = (array)($schemas[$megaTool]['properties'] ?? []);
        $check(isset($properties['row_version']), "{$megaTool} schema is missing row_version");
        $check(isset($properties['expected_row_version']), "{$megaTool} schema is missing expected_row_version");
        foreach ((array)$actions as $action => $targetTool) {
            $check(isset($policyTools[$targetTool]), "{$megaTool}/{$action} targets unguarded tool {$targetTool}");
            $check(isset($megaPermissions[$megaTool][$action]), "{$megaTool}/{$action} is missing from mcp_mega_action_permissions.php");
            $sampleArgs = ['action' => $action];
            foreach ((array)($policyTools[$targetTool]['id_keys'] ?? ['public_id']) as $idKey) {
                $sampleArgs[(string)$idKey] = 'contract_id';
            }
            $missing = $safety->prepareConcurrency($megaTool, $sampleArgs, null);
            $check(
                ($missing['ok'] ?? true) === false
                && ($missing['code'] ?? '') === McpSafetyPolicyService::CODE_ROW_VERSION_REQUIRED,
                "{$megaTool}/{$action} without row_version must return ROW_VERSION_REQUIRED"
            );
        }
    }
} catch (Throwable $e) {
    $failures[] = 'contract check crashed: ' . $e->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "[FAIL] MCP mutation contract:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo "[OK] MCP mutation contract: " . count($policyTools) . " concurrency-guarded tools, " . count($unversioned) . " documented non-versioned updates.\n";
exit(0);
