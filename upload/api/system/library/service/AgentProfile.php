<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

final class AgentProfile
{
    public static function hardened(): bool
    {
        return strtolower(trim((string)getenv('CRM_AGENT_PROFILE'))) === 'agent-hardened';
    }
}
