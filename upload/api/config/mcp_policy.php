<?php
declare(strict_types=1);

// Block direct web access — this file is only meant to be require'd
if (PHP_SAPI !== 'cli' && ($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

$approvalTtl = (int)(getenv('CRM_MCP_APPROVAL_TTL') ?: 900);
$approvalTtl = max(60, min(86400, $approvalTtl));

return [
    // Strict optimistic concurrency for mutating MCP tools that operate on
    // versioned entities. A caller must supply row_version/expected_row_version
    // (or the If-Match HTTP header) so lost updates fail with a structured
    // conflict instead of silently overwriting a newer record.
    'concurrency' => [
        // Mandatory: strict optimistic concurrency cannot be disabled by an
        // environment variable. A legacy opt-out would silently allow lost
        // updates for agent-driven writes.
        'enabled' => true,
        'tools' => [
            'crm_update_task' => ['entity' => 'task', 'id_keys' => ['public_id', 'task_public_id']],
            'crm_move_task' => ['entity' => 'task', 'id_keys' => ['public_id', 'task_public_id']],
            'crm_update_project' => ['entity' => 'project', 'id_keys' => ['public_id']],
            'crm_update_intake_item' => ['entity' => 'intake_item', 'id_keys' => ['public_id']],
            'crm_accept_intake_item' => ['entity' => 'intake_item', 'id_keys' => ['public_id']],
            'crm_reject_intake_item' => ['entity' => 'intake_item', 'id_keys' => ['public_id']],
            'crm_snooze_intake_item' => ['entity' => 'intake_item', 'id_keys' => ['public_id']],
            'crm_reopen_intake_item' => ['entity' => 'intake_item', 'id_keys' => ['public_id']],
            'crm_update_knowledge_page' => ['entity' => 'knowledge_page', 'id_keys' => ['public_id', 'page_public_id']],
            'crm_update_knowledge_space' => ['entity' => 'knowledge_space', 'id_keys' => ['public_id', 'space_public_id']],
            'crm_update_spec' => ['entity' => 'spec', 'id_keys' => ['public_id', 'spec_public_id']],
            'crm_update_spec_change' => ['entity' => 'spec_change', 'id_keys' => ['public_id', 'spec_change_public_id', 'change_public_id']],
            'crm_update_cycle' => ['entity' => 'cycle', 'id_keys' => ['public_id']],
            'crm_update_project_module' => ['entity' => 'project_module', 'id_keys' => ['public_id']],
            'crm_update_estimate_set' => ['entity' => 'estimate_set', 'id_keys' => ['public_id']],
            'crm_update_estimate_option' => ['entity' => 'estimate_option', 'id_keys' => ['public_id']],
            'crm_update_client' => ['entity' => 'client', 'id_keys' => ['public_id', 'client_public_id']],
            'crm_update_counterparty' => ['entity' => 'counterparty', 'id_keys' => ['public_id', 'counterparty_public_id']],
            'crm_update_company' => ['entity' => 'company', 'id_keys' => ['public_id', 'company_public_id']],
            'crm_update_contact' => ['entity' => 'contact', 'id_keys' => ['public_id', 'contact_public_id']],
            'crm_update_comment' => ['entity' => 'comment', 'id_keys' => ['public_id']],
            'crm_update_team' => ['entity' => 'team', 'id_keys' => ['public_id', 'team_public_id']],
            'crm_update_department' => ['entity' => 'department', 'id_keys' => ['public_id', 'department_public_id']],
            'crm_update_organization' => ['entity' => 'organization', 'id_keys' => ['public_id', 'organization_public_id']],
            'crm_update_recurring_rule' => ['entity' => 'recurring_rule', 'id_keys' => ['public_id']],
            'crm_pause_recurring_rule' => ['entity' => 'recurring_rule', 'id_keys' => ['public_id']],
            'crm_resume_recurring_rule' => ['entity' => 'recurring_rule', 'id_keys' => ['public_id']],
            'crm_update_user' => ['entity' => 'user', 'id_keys' => ['public_id', 'user_public_id']],
            'crm_update_saved_view' => ['entity' => 'saved_view', 'id_keys' => ['public_id']],
            'crm_update_milestone' => ['entity' => 'milestone', 'id_keys' => ['public_id']],
            'crm_update_custom_field' => ['entity' => 'custom_field', 'id_keys' => ['public_id']],
            'crm_update_webhook' => ['entity' => 'webhook', 'id_keys' => ['public_id']],
            'crm_update_workflow_rule' => ['entity' => 'workflow_rule', 'id_keys' => ['public_id']],
            'crm_update_calendar_event' => ['entity' => 'calendar_event', 'id_keys' => ['public_id']],
            'crm_update_worklog' => ['entity' => 'worklog', 'id_keys' => ['public_id']],
            'crm_update_idea' => ['entity' => 'idea', 'id_keys' => ['public_id']],
            'crm_update_idea_status' => ['entity' => 'idea', 'id_keys' => ['public_id']],
            'crm_edit_chat_message' => ['entity' => 'chat_message', 'id_keys' => ['message_public_id', 'public_id']],
            'crm_delete_chat_message' => ['entity' => 'chat_message', 'id_keys' => ['message_public_id', 'public_id']],
        ],
    ],

    // Human-in-the-loop policy for destructive and high-impact admin MCP
    // actions. Destructive calls support dry_run=true preview and require a
    // single-use approval record created through Approvals (crm_action_approval)
    // bound to actor + workspace + tool + canonical arguments hash + TTL.
    'approvals' => [
        // Mandatory: destructive and outbound/export actions always go through
        // the human approval workflow.
        'enabled' => true,
        'ttl_seconds' => $approvalTtl,
        'control_args' => ['dry_run', 'approval_public_id'],
        'mega_tools' => ['crm_task', 'crm_project', 'crm_people', 'crm_crm', 'crm_time', 'crm_knowledge', 'crm_ai', 'crm_admin', 'crm_chat'],
        'destructive_prefixes' => ['crm_delete_', 'crm_purge_', 'crm_remove_'],
        'destructive_tools' => [
            'crm_install_module',
            'crm_uninstall_module',
            'crm_update_module',
            'crm_update_module_config',
            'crm_activate_module',
            'crm_deactivate_module',
            'crm_install_marketplace_module',
            'crm_revoke_api_key',
            'crm_rotate_api_key',
            'crm_revoke_user_token',
            'crm_rotate_user_token',
            'crm_run_core_update',
            'crm_apply_core_update',
            'crm_rollback_core_update',
            'crm_purge_module',
        ],
        // Personal housekeeping deletes that do not destroy shared/workspace
        // records and therefore do not need human approval.
        'exempt_tools' => [
            'crm_delete_profile_avatar',
            'crm_delete_favorite',
            'crm_delete_push_subscription',
            'crm_delete_subscription',
            'crm_delete_comment_draft',
            'crm_delete_mention',
        ],
        // Data leaving the installation (webhooks, exports, invitations and
        // push tests) also requires a human approval. `dry_run` previews work
        // the same way as for destructive actions.
        'outbound_tools' => [
            'crm_create_webhook',
            'crm_update_webhook',
            'crm_test_webhook',
            'crm_create_export_job',
            'crm_download_export_job',
            'crm_retry_export_job',
            'crm_export_knowledge_all',
            'crm_export_knowledge_page',
            'crm_export_knowledge_space',
            'crm_export_spec',
            'crm_export_spec_change',
            'crm_create_invitation',
            'crm_resend_organization_invitation',
            'crm_invite_external_user',
            'crm_send_push_test',
        ],
        'outbound_mega_actions' => [
            'create_webhook',
            'update_webhook',
            'test_webhook',
            'create_export_job',
            'download_export_job',
            'retry_export_job',
            'export_all',
            'export_page',
            'export_space',
            'create_invitation',
            'resend_organization_invitation',
            'invite_external_user',
        ],
        'destructive_mega_actions' => [
            'delete',
            'delete_task',
            'delete_project',
            'delete_client',
            'delete_user',
            'install_module',
            'uninstall_module',
            'update_module',
            'update_module_config',
            'activate_module',
            'deactivate_module',
            'install_marketplace_module',
            'run_core_update',
            'apply_core_update',
            'rollback_core_update',
            'revoke_api_key',
            'rotate_api_key',
            'revoke_oauth_client',
            'revoke_user_token',
            'rotate_user_token',
        ],
        'destructive_mega_action_prefixes' => ['delete_', 'remove_', 'purge_'],
    ],
];
