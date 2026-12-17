<?php
declare(strict_types=1);

return [
    'updated_at' => '2026-12-18',
    'items' => [
        [
            'id' => 'entity-resources-and-retry-safety',
            'since' => '2026-12-18',
            'title' => 'Entity resource templates, mega-action optimistic locking and safe retries',
            'summary' => 'resources/templates/list exposes task, project, client and knowledge-page URI templates readable via resources/read with RBAC, workspace scope and untrusted provenance. Mega-tool and related updates (crm_task update/move, crm_project update/update_cycle/update_module, crm_knowledge update_page/update_space, cycle/module/estimate-set/option updates) enforce strict row_version/expected_row_version or If-Match. Retrying an approved destructive call with the same Idempotency-Key replays the stored result instead of failing with APPROVAL_ALREADY_USED. Non-tool MCP methods share API-key/workspace quotas plus a per-credential quota. tools/list supports standard cursor pagination; traceparent is a fallback for request/correlation ids.',
            'for_agents' => 'Attach entity resources via resources/templates/list and resources/read when a record is needed as context. Pass row_version or expected_row_version to update/update_cycle/update_module/update_page/update_space actions; reuse the same Idempotency-Key when retrying an approved destructive call; follow nextCursor when listing large toolsets; budget non-tool requests (tools/list, resources/read, tasks/*) under the shared MCP quotas and propagate traceparent when available.',
            'resource' => 'tropatt://server/about',
            'tools' => [
                'crm_task',
                'crm_project',
                'crm_knowledge',
                'crm_action_approval',
            ],
        ],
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
            'code' => 'idempotent_retry',
            'statement' => 'Retry a mutating MCP call with the same Idempotency-Key and arguments; for approved destructive actions this replays the original result without reusing the approval. Do not retry a destructive call without its idempotency key after approval consumption.',
            'required_permission' => '',
            'resource' => 'tropatt://server/about',
        ],
        [
            'code' => 'spec_change_workflow',
            'statement' => 'Product behaviour, requirement or design changes must be recorded as a change proposal through the spec workflow before implementation, with ADDED/MODIFIED/REMOVED deltas and implementation tasks. Archive applies deltas atomically after verification; open tasks need explicit force and conflicts must be rebased.',
            'required_permission' => 'spec.manage',
            'resource' => 'tropatt://server/spec-workflow',
        ],
    ],
];
