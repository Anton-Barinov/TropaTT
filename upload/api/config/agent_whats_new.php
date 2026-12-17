<?php
declare(strict_types=1);

return [
    'updated_at' => '2026-12-17',
    'items' => [
        [
            'id' => 'spec-driven-development',
            'since' => '2026-12-17',
            'title' => 'Native spec-driven development workspace',
            'summary' => 'Living specifications with requirements and Given/When/Then scenarios, change proposals with ADDED/MODIFIED/REMOVED requirement deltas, conflict-safe atomic archive, implementation task checklists, web UI, REST API, MCP tools and portable Markdown import/export.',
            'for_agents' => 'Before changing product behaviour, requirements or design, read the living specification and active change proposals, then record the work as a change proposal with requirement deltas and implementation tasks. Archive only after verification. Conflicts block archive until the delta is rebased.',
            'permission' => 'spec.view',
            'write_permission' => 'spec.manage',
            'resource' => 'tropatt://server/spec-workflow',
            'tools' => [
                'crm_get_spec_overview',
                'crm_list_specs',
                'crm_get_spec',
                'crm_list_spec_changes',
                'crm_get_spec_change',
                'crm_create_spec_change',
                'crm_update_spec_change',
                'crm_save_spec_target',
                'crm_save_spec_delta',
                'crm_add_spec_task',
                'crm_update_spec_task',
                'crm_archive_spec_change',
                'crm_export_spec',
                'crm_export_spec_change',
                'crm_import_spec',
            ],
        ],
    ],
    'policies' => [
        [
            'code' => 'spec_change_workflow',
            'statement' => 'Product behaviour, requirement or design changes must be recorded as a change proposal through the spec workflow before implementation, with ADDED/MODIFIED/REMOVED deltas and implementation tasks. Archive applies deltas atomically after verification; open tasks need explicit force and conflicts must be rebased.',
            'required_permission' => 'spec.manage',
            'resource' => 'tropatt://server/spec-workflow',
        ],
    ],
];
