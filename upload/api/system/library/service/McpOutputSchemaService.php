<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Validation\McpArgumentValidator;

/**
 * Curated JSON schemas for MCP tool outputSchema declarations plus runtime
 * validation of structuredContent against the schema for each invocation.
 * Tools without a specific schema fall back to a permissive object schema.
 */
final class McpOutputSchemaService
{
    /** @var array<string,array<string,mixed>> */
    private const TOOL_SCHEMAS = [
        'crm_get_health_status' => [
            'type' => 'object',
            'required' => ['status', 'version'],
            'properties' => [
                'status' => ['type' => 'string'],
                'version' => ['type' => 'string'],
            ],
            'additionalProperties' => true,
        ],
        'crm_get_current_user' => [
            'type' => 'object',
            'required' => ['user', 'spec_workflow'],
            'properties' => [
                'user' => ['type' => 'object'],
                'spec_workflow' => ['type' => 'object'],
            ],
            'additionalProperties' => true,
        ],
        'crm_run_ops_jobs' => [
            'type' => 'object',
            'required' => ['import', 'export', 'push', 'webhook', 'limit', 'generated_at'],
            'properties' => [
                'import' => ['type' => ['object', 'array']],
                'export' => ['type' => ['object', 'array']],
                'push' => ['type' => ['object', 'array']],
                'webhook' => ['type' => ['object', 'array']],
                'limit' => ['type' => 'integer'],
                'generated_at' => ['type' => 'string'],
            ],
            'additionalProperties' => true,
        ],
        'crm_get_ops_system' => [
            'type' => 'object',
            'required' => ['system', 'webhooks', 'generated_at'],
            'properties' => [
                'system' => ['type' => ['object', 'array']],
                'webhooks' => ['type' => ['object', 'array']],
                'generated_at' => ['type' => 'string'],
            ],
            'additionalProperties' => true,
        ],
        'crm_get_ops_metrics' => [
            'type' => 'object',
            'required' => ['metrics', 'webhooks', 'generated_at'],
            'properties' => [
                'metrics' => ['type' => ['object', 'array']],
                'webhooks' => ['type' => ['object', 'array']],
                'generated_at' => ['type' => 'string'],
            ],
            'additionalProperties' => true,
        ],
    ];

    /** @var array<string,array<string,mixed>> action-specific schemas for mega-tools */
    private const ACTION_SCHEMAS = [
        'crm_admin:get_ops_metrics' => self::TOOL_SCHEMAS['crm_get_ops_metrics'],
        'crm_admin:get_ops_system' => self::TOOL_SCHEMAS['crm_get_ops_system'],
    ];

    private const GENERIC_SCHEMA = ['type' => 'object'];

    /** @return array<string,mixed> */
    public static function schemaForTool(string $toolName): array
    {
        return self::TOOL_SCHEMAS[$toolName] ?? self::GENERIC_SCHEMA;
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public static function schemaForInvocation(string $toolName, array $arguments): array
    {
        $action = is_string($arguments['action'] ?? null) ? trim($arguments['action']) : '';
        if ($action !== '') {
            $key = $toolName . ':' . $action;
            if (isset(self::ACTION_SCHEMAS[$key])) {
                return self::ACTION_SCHEMAS[$key];
            }
        }
        return self::schemaForTool($toolName);
    }

    /** @param array<string,mixed> $arguments */
    public static function validateInvocation(string $toolName, array $arguments, mixed $structuredContent): ?string
    {
        return self::validateAgainstSchema($structuredContent, self::schemaForInvocation($toolName, $arguments));
    }

    /** @param array<string,mixed> $schema */
    public static function validateAgainstSchema(mixed $value, array $schema): ?string
    {
        // Validate the JSON wire representation (objects become stdClass, lists
        // stay arrays), matching what MCP clients actually receive.
        try {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $wire = json_decode($encoded, false, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return 'value cannot be represented as JSON.';
        }
        $validator = new McpArgumentValidator();
        return $validator->validate($wire, $schema, false);
    }
}
