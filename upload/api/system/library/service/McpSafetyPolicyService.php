<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * MCP safety policy: strict optimistic concurrency, control arguments and the
 * classification of destructive/admin actions that require a dry-run preview
 * and human approval.
 *
 * Pure policy logic (no database access) so it can be unit-tested and reused
 * by the controller, approval service and documentation checks.
 */
final class McpSafetyPolicyService
{
    public const CODE_ROW_VERSION_REQUIRED = 'ROW_VERSION_REQUIRED';
    public const CODE_INVALID_ROW_VERSION = 'INVALID_ROW_VERSION';
    public const CODE_ROW_VERSION_CONFLICT = 'ROW_VERSION_CONFLICT';

    /**
     * Mega-tool actions that mutate versioned entities carry the same strict
     * optimistic-concurrency contract as their fine-grained CRUD equivalents.
     * The default `core` profile exposes only mega-tools, so without this map
     * the concurrency guarantee would silently disappear for most clients.
     *
     * @var array<string, array<string, string>>
     */
    private const MEGA_CONCURRENCY_ACTIONS = [
        'crm_task' => [
            'update' => 'crm_update_task',
            'delete' => 'crm_delete_task',
            'move' => 'crm_move_task',
            'update_subtask' => 'crm_update_subtask',
            'delete_subtask' => 'crm_delete_subtask',
            'update_comment' => 'crm_update_comment',
            'update_recurring_rule' => 'crm_update_recurring_rule',
            'update_saved_view' => 'crm_update_saved_view',
        ],
        'crm_people' => [
            'update_user' => 'crm_update_user',
            'update_team' => 'crm_update_team',
            'update_department' => 'crm_update_department',
        ],
        'crm_project' => [
            'update' => 'crm_update_project',
            'delete' => 'crm_delete_project',
            'update_cycle' => 'crm_update_cycle',
            'update_module' => 'crm_update_project_module',
            'update_milestone' => 'crm_update_milestone',
        ],
        'crm_knowledge' => [
            'update_page' => 'crm_update_knowledge_page',
            'update_space' => 'crm_update_knowledge_space',
        ],
        'crm_admin' => [
            'update_custom_field' => 'crm_update_custom_field',
            'update_webhook' => 'crm_update_webhook',
        ],
        'crm_time' => [
            'update_rate_card' => 'crm_update_rate_card',
            'archive_rate_card' => 'crm_archive_rate_card',
            'update_rate_card_line' => 'crm_update_rate_card_line',
            'delete_rate_card_line' => 'crm_delete_rate_card_line',
            'update_calendar_event' => 'crm_update_calendar_event',
            'update_worklog' => 'crm_update_worklog',
        ],
        'crm_chat' => [
            'edit_message' => 'crm_edit_chat_message',
            'delete_message' => 'crm_delete_chat_message',
        ],
        'crm_crm' => [
            'update_client' => 'crm_update_client',
            'update_counterparty' => 'crm_update_counterparty',
            'update_company' => 'crm_update_company',
            'update_contact' => 'crm_update_contact',
            'update_organization' => 'crm_update_organization',
        ],
    ];

    /** @var array<string,mixed> */
    private array $config;

    /** @param array<string,mixed>|null $config */
    public function __construct(?array $config = null)
    {
        if ($config === null) {
            $path = dirname(__DIR__, 3) . '/config/mcp_policy.php';
            $loaded = is_file($path) ? require $path : [];
            $config = is_array($loaded) ? $loaded : [];
        }
        $this->config = $config;
    }

    /** @return array<string,mixed> */
    public function config(): array
    {
        return $this->config;
    }

    public function concurrencyEnabled(): bool
    {
        return (bool)($this->config['concurrency']['enabled'] ?? true);
    }

    public function approvalEnabled(): bool
    {
        return (bool)($this->config['approvals']['enabled'] ?? true);
    }

    public function approvalTtlSeconds(): int
    {
        $ttl = (int)($this->config['approvals']['ttl_seconds'] ?? 900);
        return max(60, min(86400, $ttl));
    }

    /** @return list<string> */
    public function controlArgumentNames(): array
    {
        $names = $this->config['approvals']['control_args'] ?? ['dry_run', 'approval_public_id'];
        return array_values(array_filter(array_map('strval', (array)$names), static fn(string $v): bool => $v !== ''));
    }

    /**
     * Properties injected into tools/list schemas for destructive tools and
     * mega-tools so dry-run and approval retries pass schema validation.
     *
     * @return array<string,array<string,mixed>>
     */
    public function controlArgumentSchema(): array
    {
        return [
            'dry_run' => [
                'type' => 'boolean',
                'description' => 'Preview a destructive action without executing it. No changes are written.',
            ],
            'approval_public_id' => [
                'type' => 'string',
                'description' => 'Single-use approval request public id (apr_...) from crm_action_approval that matches this tool and exact arguments.',
            ],
        ];
    }

    public function needsControlArgs(string $toolName): bool
    {
        if ($this->isMegaTool($toolName) || isset($this->config['approvals']['approval_actions'][$toolName])) {
            return true;
        }
        if ($this->isExemptTool($toolName)) {
            return false;
        }
        return $this->isDestructiveToolName($toolName) || $this->isOutboundToolName($toolName);
    }

    public function isMegaTool(string $toolName): bool
    {
        $mega = array_map('strval', (array)($this->config['approvals']['mega_tools'] ?? []));
        return in_array($toolName, $mega, true);
    }

    private function isExemptTool(string $toolName): bool
    {
        $exempt = array_map('strval', (array)($this->config['approvals']['exempt_tools'] ?? []));
        return in_array($toolName, $exempt, true);
    }

    private function isDestructiveToolName(string $toolName): bool
    {
        foreach ((array)($this->config['approvals']['destructive_tools'] ?? []) as $name) {
            if ($toolName === (string)$name) {
                return true;
            }
        }
        foreach ((array)($this->config['approvals']['destructive_prefixes'] ?? []) as $prefix) {
            $prefix = (string)$prefix;
            if ($prefix !== '' && str_starts_with($toolName, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,mixed> $arguments */
    public function requiresApproval(string $toolName, array $arguments): bool
    {
        if (!$this->approvalEnabled() || $this->isExemptTool($toolName)) {
            return false;
        }
        $actions = $this->config['approvals']['approval_actions'][$toolName] ?? [];
        if (is_string($arguments['action'] ?? null) && in_array(trim($arguments['action']), $actions, true)) {
            return true;
        }
        if ($this->isDestructiveToolName($toolName) || $this->isOutboundToolName($toolName)) {
            return true;
        }
        if ($this->isMegaTool($toolName)) {
            $action = is_string($arguments['action'] ?? null) ? trim($arguments['action']) : '';
            if ($action === '') {
                return false;
            }
            $explicit = array_map('strval', (array)($this->config['approvals']['destructive_mega_actions'] ?? []));
            if (in_array($action, $explicit, true)) {
                return true;
            }
            $outbound = array_map('strval', (array)($this->config['approvals']['outbound_mega_actions'] ?? []));
            if (in_array($action, $outbound, true)) {
                return true;
            }
            foreach ((array)($this->config['approvals']['destructive_mega_action_prefixes'] ?? []) as $prefix) {
                $prefix = (string)$prefix;
                if ($prefix !== '' && str_starts_with($action, $prefix)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function isOutboundToolName(string $toolName): bool
    {
        foreach ((array)($this->config['approvals']['outbound_tools'] ?? []) as $name) {
            if ($toolName === (string)$name) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove dry_run / approval_public_id before hashing, dispatch and audit.
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function stripControlArgs(array $arguments): array
    {
        foreach ($this->controlArgumentNames() as $name) {
            unset($arguments[$name]);
        }
        return $arguments;
    }

    /**
     * crm_action_approval itself owns the approval_public_id argument (used by
     * action=get), so its own payload must reach the handler intact.
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function stripControlArgsForDispatch(string $toolName, array $arguments): array
    {
        if ($toolName === 'crm_action_approval') {
            return $arguments;
        }
        return $this->stripControlArgs($arguments);
    }

    /**
     * Parse a strong or weak HTTP If-Match version precondition.
     *
     * @return array{present:bool,valid:bool,value:?int}
     */
    public function parseIfMatch(?string $header): array
    {
        if ($header === null) {
            return ['present' => false, 'valid' => false, 'value' => null];
        }
        $raw = trim($header);
        if ($raw === '') {
            return ['present' => false, 'valid' => false, 'value' => null];
        }
        if (strcasecmp($raw, '*') === 0) {
            return ['present' => true, 'valid' => false, 'value' => null];
        }
        $value = preg_replace('/^W\//i', '', $raw) ?? $raw;
        $value = trim($value, "\" \t\n\r\0\x0B");
        if ($value === '' || !ctype_digit($value)) {
            return ['present' => true, 'valid' => false, 'value' => null];
        }
        $int = (int)$value;
        if ($int < 1) {
            return ['present' => true, 'valid' => false, 'value' => null];
        }
        return ['present' => true, 'valid' => true, 'value' => $int];
    }

    /** @return array<string,mixed>|null */
    public function concurrencyPolicy(string $toolName, array $arguments = []): ?array
    {
        if (!$this->concurrencyEnabled()) {
            return null;
        }
        $tools = (array)($this->config['concurrency']['tools'] ?? []);
        $policy = $tools[$this->concurrencyPolicyName($toolName, $arguments)] ?? null;
        return is_array($policy) ? $policy : null;
    }

    /** @param array<string,mixed> $arguments */
    private function concurrencyPolicyName(string $toolName, array $arguments): string
    {
        $map = self::MEGA_CONCURRENCY_ACTIONS[$toolName] ?? null;
        if (!is_array($map)) {
            return $toolName;
        }
        $action = is_string($arguments['action'] ?? null) ? trim($arguments['action']) : '';
        return $action !== '' && isset($map[$action]) ? $map[$action] : $toolName;
    }

    /**
     * Enforce optimistic concurrency for a tool and normalize the arguments.
     *
     * @param array<string,mixed> $arguments
     * @return array{ok:bool,arguments?:array<string,mixed>,error?:string,code?:string,status?:int,tool?:string,entity?:string,required?:list<string>,current_row_version?:int|null}
     */
    public function prepareConcurrency(string $toolName, array $arguments, ?string $ifMatchHeader = null): array
    {
        if (!$this->concurrencyEnabled()) {
            return ['ok' => true, 'arguments' => $arguments];
        }
        $tools = (array)($this->config['concurrency']['tools'] ?? []);
        $policy = $tools[$this->concurrencyPolicyName($toolName, $arguments)] ?? null;
        if (!is_array($policy)) {
            return ['ok' => true, 'arguments' => $arguments];
        }
        $entity = (string)($policy['entity'] ?? 'record');

        $rawRow = $arguments['row_version'] ?? null;
        $rawExpected = $arguments['expected_row_version'] ?? null;
        $rowNull = $rawRow === null || $rawRow === '';
        $expectedNull = $rawExpected === null || $rawExpected === '';
        $ifMatch = $this->parseIfMatch($ifMatchHeader);

        if ($rowNull && $expectedNull) {
            if ($ifMatch['present']) {
                if (!$ifMatch['valid'] || $ifMatch['value'] === null) {
                    return [
                        'ok' => false,
                        'code' => self::CODE_INVALID_ROW_VERSION,
                        'status' => 400,
                        'tool' => $toolName,
                        'entity' => $entity,
                        'error' => 'If-Match must contain a positive integer row version (for example: "3" or W/"3").',
                    ];
                }
                $arguments['row_version'] = $ifMatch['value'];
                return ['ok' => true, 'arguments' => $arguments];
            }
            return [
                'ok' => false,
                'code' => self::CODE_ROW_VERSION_REQUIRED,
                'status' => 428,
                'tool' => $toolName,
                'entity' => $entity,
                'required' => ['row_version', 'expected_row_version', 'If-Match'],
                'error' => 'Optimistic concurrency is required: pass expected_row_version (or row_version, or an If-Match HTTP header) for this ' . $entity . ' update.',
            ];
        }

        $rowInt = null;
        if (!$rowNull) {
            if (!is_int($rawRow) && !(is_string($rawRow) && ctype_digit(trim($rawRow)))) {
                return $this->invalidVersion($toolName, $entity, 'row_version');
            }
            $rowInt = (int)$rawRow;
            if ($rowInt < 1) {
                return $this->invalidVersion($toolName, $entity, 'row_version');
            }
        }
        $expectedInt = null;
        if (!$expectedNull) {
            if (!is_int($rawExpected) && !(is_string($rawExpected) && ctype_digit(trim($rawExpected)))) {
                return $this->invalidVersion($toolName, $entity, 'expected_row_version');
            }
            $expectedInt = (int)$rawExpected;
            if ($expectedInt < 1) {
                return $this->invalidVersion($toolName, $entity, 'expected_row_version');
            }
        }
        if ($rowInt !== null && $expectedInt !== null && $rowInt !== $expectedInt) {
            return $this->invalidVersion($toolName, $entity, 'row_version');
        }
        if ($ifMatch['present']) {
            if (!$ifMatch['valid'] || $ifMatch['value'] === null) {
                return $this->invalidVersion($toolName, $entity, 'If-Match');
            }
            $argumentVersion = $rowInt ?? $expectedInt;
            if ($argumentVersion !== null && $argumentVersion !== $ifMatch['value']) {
                return $this->invalidVersion($toolName, $entity, 'If-Match');
            }
            if ($argumentVersion === null) {
                $arguments['row_version'] = $ifMatch['value'];
            }
        }
        $resolved = $rowInt ?? $expectedInt ?? $ifMatch['value'];
        if ($resolved !== null) {
            $arguments['row_version'] = $resolved;
        }

        return ['ok' => true, 'arguments' => $arguments];
    }

    /** @return array{ok:bool,code:string,status:int,tool:string,entity:string,error:string} */
    private function invalidVersion(string $toolName, string $entity, string $field): array
    {
        return [
            'ok' => false,
            'code' => self::CODE_INVALID_ROW_VERSION,
            'status' => 400,
            'tool' => $toolName,
            'entity' => $entity,
            'error' => $field . ' must be a positive integer row version.',
        ];
    }

    /** @param array<string,mixed> $arguments */
    public function actionArgumentsHash(string $toolName, array $arguments): string
    {
        $clean = $this->stripControlArgs($arguments);
        if ($this->concurrencyPolicy($toolName, $clean) !== null) {
            $prepared = $this->prepareConcurrency($toolName, $clean);
            if (!empty($prepared['ok'])) {
                $clean = $prepared['arguments'];
                unset($clean['expected_row_version']);
            }
        }
        return hash('sha256', $this->canonicalJson(['tool' => $toolName, 'arguments' => $clean]));
    }

    /**
     * Safe, reviewer-visible summary of a destructive action: tool, mega
     * action, target ids, argument names and canonical hash. Never includes
     * arbitrary argument values, so secrets and free-form text stay out of
     * approval records.
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function approvalPreview(string $toolName, array $arguments): array
    {
        $clean = $this->stripControlArgs($arguments);
        $action = is_string($clean['action'] ?? null) ? trim((string)$clean['action']) : null;
        $target = [];
        foreach ([
            'public_id', 'task_public_id', 'project_public_id', 'client_public_id',
            'spec_public_id', 'spec_change_public_id', 'change_public_id',
            'user_public_id', 'role_public_id', 'webhook_public_id', 'key_public_id',
            'client_id', 'module', 'module_name', 'code', 'slug',
        ] as $key) {
            if (isset($clean[$key]) && is_scalar($clean[$key]) && !is_bool($clean[$key])) {
                $target[$key] = mb_substr((string)$clean[$key], 0, 120);
            }
        }
        foreach (['public_ids', 'task_public_ids', 'entity_public_ids'] as $listKey) {
            if (isset($clean[$listKey]) && is_array($clean[$listKey])) {
                $items = [];
                foreach (array_slice($clean[$listKey], 0, 20) as $value) {
                    if (is_scalar($value) && !is_bool($value)) {
                        $items[] = mb_substr((string)$value, 0, 64);
                    }
                }
                $target[$listKey] = $items;
                $target[$listKey . '_count'] = count($clean[$listKey]);
            }
        }
        $keys = array_map('strval', array_keys($clean));
        sort($keys);
        return [
            'tool' => $toolName,
            'action' => $action,
            'target' => $target === [] ? null : $target,
            'argument_keys' => $keys,
            'arguments_sha256' => $this->actionArgumentsHash($toolName, $clean),
        ];
    }

    /** @param array<string,mixed> $arguments */
    public function dryRunPreview(string $toolName, array $arguments): array
    {
        $clean = $this->stripControlArgs($arguments);
        $preview = $this->approvalPreview($toolName, $clean);
        return array_merge($preview, [
            'dry_run' => true,
            'executed' => false,
            'would_execute' => true,
            'requires_approval' => $this->approvalEnabled() && $this->requiresApproval($toolName, $clean),
            'approval_ttl_seconds' => $this->approvalTtlSeconds(),
            'message' => 'Dry run only: no changes were made. Request human approval with crm_action_approval (action=request) using the same tool and arguments, then retry with approval_public_id.',
        ]);
    }

    public function isConflictCode(string $code): bool
    {
        $normalized = strtoupper(trim($code));
        return $normalized === self::CODE_ROW_VERSION_CONFLICT
            || $normalized === 'SPEC_VERSION_CONFLICT'
            || str_contains($normalized, 'VERSION_CONFLICT');
    }

    /** @param mixed $value */
    public function canonicalJson(mixed $value): string
    {
        return json_encode(
            $this->canonicalize($value),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /** @param mixed $value @return mixed */
    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }
        return $value;
    }
}
