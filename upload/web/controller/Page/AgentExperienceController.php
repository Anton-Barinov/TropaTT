<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class AgentExperienceController extends Controller
{
    public function index(): void
    {
        $this->render('page/agent_experience', [
            'title' => 'Опыт агентов',
            'route' => 'agent-experience',
        ]);
    }
}
