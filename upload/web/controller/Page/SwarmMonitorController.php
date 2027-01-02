<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class SwarmMonitorController extends Controller
{
    public function index(): void
    {
        $this->render('page/swarm_monitor', [
            'title' => 'TropaTT — Swarm Monitor',
            'route' => 'swarm-monitor',
        ]);
    }
}
