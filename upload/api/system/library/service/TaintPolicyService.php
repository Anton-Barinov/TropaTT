<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Prompt-injection Taint Policy: requires human approval when a sensitive
 * or outbound tool is executed in the context of an untrusted external task.
 */
final class TaintPolicyService
{
    private const SENSITIVE_TOOL_PREFIXES = [
        'crm_send_',
        'crm_create_webhook',
        'crm_update_webhook',
        'crm_delete_webhook',
        'crm_create_export_',
        'crm_set_role_',
        'crm_grant_',
        'crm_revoke_',
        'crm_update_user',
        'crm_delete_',
    ];

    public function requiresTaintApproval(string $toolName, string $originTrust, bool $hasApproval = false): bool
    {
        if (strtolower(trim($originTrust)) !== 'untrusted' || $hasApproval) {
            return false;
        }
        $name = strtolower(trim($toolName));
        foreach (self::SENSITIVE_TOOL_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string,mixed> */
    public function denialPayload(string $toolName, string $argumentsHash = ''): array
    {
        return McpErrorFormatter::format(
            'TAINT_APPROVAL_REQUIRED',
            'Tool ' . $toolName . ' requires human approval when acting on untrusted external content.',
            ['arguments_hash' => $argumentsHash]
        );
    }
}
