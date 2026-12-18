<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class AdminAgentObservabilityController extends Controller
{
    public function index(): void
    {
        $this->render('page/admin_agent_observability', [
            'title' => 'Админ: наблюдаемость MCP',
            'route' => 'admin-agent-observability',
        ]);
    }
}
