<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class AdminAgentPlaybooksController extends Controller
{
    public function index(): void
    {
        $this->render('page/admin_agent_playbooks', [
            'title' => 'Админ: MCP-плейбуки',
            'route' => 'admin-agent-playbooks',
        ]);
    }
}
