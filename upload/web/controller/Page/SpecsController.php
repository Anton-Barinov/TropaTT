<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class SpecsController extends Controller
{
    public function index(): void
    {
        $this->render('page/specs', [
            'title' => 'Спецификации',
            'route' => 'specs',
        ]);
    }
}
