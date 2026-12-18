<?php
declare(strict_types=1);

// Public mutation-contract registry for MCP tools.
//
// Every tool whose name performs an in-place update (`crm_update_*`,
// `crm_move_*`, `crm_edit_*`) must either be guarded by strict optimistic
// concurrency in config/mcp_policy.php or be explicitly classified here as a
// non-versioned setting/dictionary/child-record/self-service mutation.
// upload/api/scripts/mcp_mutation_contract_check.php enforces this contract
// in CI, so a new update tool cannot be added without an explicit lock policy
// (row_version/expected_row_version) or an explicit documented exception.

return [
    'unversioned_update_tools' => [
        'crm_move_knowledge_page' => 'knowledge tree reorder; page content is versioned via crm_update_knowledge_page',
        'crm_update_admin_knowledge_settings' => 'global settings key/value row, not a versioned entity',
        'crm_update_admin_role_matrix' => 'role matrix configuration, not a versioned user record (users use crm_update_user)',
        'crm_update_ai_intent' => 'AI prompt configuration',
        'crm_update_ai_json_schema' => 'AI prompt configuration',
        'crm_update_ai_preferences' => 'per-user AI preferences',
        'crm_update_ai_prompt' => 'AI prompt configuration',
        'crm_update_ai_provider' => 'AI provider configuration',
        'crm_update_ai_retention_policy' => 'AI retention settings',
        'crm_update_ai_settings' => 'AI global settings',
        'crm_update_api_client' => 'OAuth/API client definition; credentials are rotated separately',
        'crm_update_business_calendar' => 'calendar configuration dictionary',
        'crm_update_chat_settings' => 'per-user chat preferences (mute/pin)',
        'crm_update_checklist' => 'nested task checklist item',
        'crm_update_checklist_item' => 'nested task checklist item',
        'crm_update_feature_flag' => 'feature flag configuration',
        'crm_update_holiday' => 'calendar holiday dictionary row',
        'crm_update_idea_task_draft' => 'nested idea workflow draft',
        'crm_update_module_config' => 'module configuration key/value',
        'crm_update_organization_member_role' => 'workspace membership role assignment',
        'crm_update_priority' => 'priority dictionary row',
        'crm_update_profile' => 'self-service user profile (UserService validates row_version when supplied)',
        'crm_update_profile_preferences' => 'self-service user preferences',
        'crm_update_project_module_link' => 'nested project-module link',
        'crm_update_rate_card' => 'rate card configuration',
        'crm_update_rate_card_line' => 'rate card line configuration',
        'crm_update_reminder' => 'personal reminder row',
        'crm_update_role' => 'role dictionary row',
        'crm_update_sla_policy' => 'SLA policy configuration',
        'crm_update_spec_task' => 'nested specification task linkage',
        'crm_update_status' => 'status dictionary row',
        'crm_update_sticky_note' => 'personal sticky note',
        'crm_update_subtask' => 'nested task row',
        'crm_update_tag' => 'tag dictionary row',
        'crm_update_template' => 'project template configuration',
        'crm_update_working_hours' => 'working-hours configuration row',
    ],
];
