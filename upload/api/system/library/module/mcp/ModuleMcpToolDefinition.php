<?php
declare(strict_types=1);

namespace Api\System\Library\Module\Mcp;

/**
 * Value object representing a validated module-owned MCP tool declaration.
 */
final class ModuleMcpToolDefinition
{
    /**
     * @param string $name Fully-qualified namespaced name (e.g. "crm_ecommerce_gateway.sync_orders" or "vendor.module.action")
     * @param string $moduleName Owning module name in module_registry (e.g. "crm.ecommerce-gateway")
     * @param string $description Concise, human-readable description for LLM discovery
     * @param array<string, mixed> $inputSchema JSON Schema with type=object and additionalProperties=false
     * @param array<int, string> $permissions List of required CRM permission codes
     * @param string $permissionMode 'all' | 'any' | 'none'
     * @param string $handler Class or Class::method allowlisted under module namespace
     * @param bool $workspaceRequired Whether tool execution requires an authoritative workspace
     * @param bool $readOnly Declared read-only behavior hint
     * @param bool $destructive Declared destructive behavior hint
     * @param bool $idempotent Declared idempotent behavior hint
     * @param bool $openWorld Declared open-world behavior hint
     * @param bool $requiresApproval Require human approval + dry-run before execution
     * @param array<string,mixed> $outputSchema JSON Schema for structuredContent
     */
    public function __construct(
        public readonly string $name,
        public readonly string $moduleName,
        public readonly string $description,
        public readonly array $inputSchema,
        public readonly array $permissions,
        public readonly string $permissionMode = 'all',
        public readonly string $handler = '',
        public readonly bool $workspaceRequired = true,
        public readonly bool $readOnly = false,
        public readonly bool $destructive = true,
        public readonly bool $idempotent = false,
        public readonly bool $openWorld = true,
        public readonly bool $requiresApproval = false,
        public readonly array $outputSchema = ['type' => 'object'],
    ) {
    }

    /**
     * Convert to standard MCP tool schema array for tools/list.
     *
     * @return array<string, mixed>
     */
    public function toMcpTool(): array
    {
        $schema = $this->inputSchema;
        if ($this->requiresApproval && is_array($schema['properties'] ?? null)) {
            if (!isset($schema['properties']['dry_run'])) {
                $schema['properties']['dry_run'] = [
                    'type' => 'boolean',
                    'description' => 'Preview a destructive module action without executing it. No changes are written.',
                ];
            }
            if (!isset($schema['properties']['approval_public_id'])) {
                $schema['properties']['approval_public_id'] = [
                    'type' => 'string',
                    'description' => 'Single-use approval request public id (apr_...) matching this module action and exact arguments.',
                ];
            }
        }
        return [
            'name' => $this->name,
            'description' => $this->description,
            'inputSchema' => $schema,
            'outputSchema' => $this->outputSchema,
            'module' => $this->moduleName,
            'annotations' => [
                'readOnlyHint' => $this->readOnly,
                'destructiveHint' => $this->destructive,
                'idempotentHint' => $this->idempotent,
                'openWorldHint' => $this->openWorld,
            ],
        ];
    }
}
