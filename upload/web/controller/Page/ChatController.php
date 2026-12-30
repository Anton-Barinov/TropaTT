<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;

final class ChatController extends Controller
{
    public function index(): void
    {
        $this->render('page/chat', [
            'title' => 'Чаты',
            'route' => 'chat',
        ]);
    }
}
