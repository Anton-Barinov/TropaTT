<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class IdeaDetailController extends Controller
{
    public function index(): void
    {
        $this->render('page/ideas', [
            'title' => 'Идея',
            'route' => 'idea-detail',
        ]);
    }
}
