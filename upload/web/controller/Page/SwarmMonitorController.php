<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Library\Controller;

final class SwarmMonitorController extends Controller
{
    public function index(): void
    {
        $this->render('page/swarm_monitor', [
            'title' => 'Swarm Monitor',
            'route' => 'swarm-monitor',
            'pageScript' => 'page-swarm-monitor.js',
        ]);
    }
}
