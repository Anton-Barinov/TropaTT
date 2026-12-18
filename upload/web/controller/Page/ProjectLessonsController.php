<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class ProjectLessonsController extends Controller
{
    public function index(): void
    {
        $this->render('page/project_lessons', [
            'title' => 'Уроки проектов',
            'route' => 'project-lessons',
        ]);
    }
}
