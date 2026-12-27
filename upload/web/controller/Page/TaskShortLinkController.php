<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;
use Web\System\Core\TaskLinkResolver;
use Web\System\I18n\I18n;

final class TaskShortLinkController extends Controller
{
    public function index(): void
    {
        $taskParam = $_GET['task'] ?? null;
        $lookup = is_string($taskParam) ? trim($taskParam) : '';
        $publicId = null;

        if ($lookup !== '' && function_exists('crmWebApiDbConnect')) {
            try {
                $pdo = crmWebApiDbConnect($this->baseDir);
                if ($pdo !== null) {
                    $publicId = TaskLinkResolver::resolvePublicId($pdo, $this->sessionToken(), $lookup);
                }
            } catch (\Throwable) {
                $publicId = null;
            }
        }

        if ($publicId === null || $publicId === '') {
            $i18n = I18n::fromRequest($this->baseDir);
            $this->render('page/task_link_not_found', [
                'title' => $i18n->t('task_link_not_found.title', 'Задача не найдена — TropaTT'),
                'route' => 'task',
                'task_lookup' => $lookup,
            ], 404);
            return;
        }

        $entry = str_replace('\\', '/', trim((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if ($entry === '') {
            $entry = './index.php';
        } elseif (str_starts_with($entry, '//')) {
            $entry = '/' . ltrim($entry, '/');
        }
        header('Location: ' . $entry . '?route=task-detail&task_public_id=' . rawurlencode($publicId), true, 302);
        exit;
    }

    private function sessionToken(): string
    {
        $cookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
        $token = trim((string)($_COOKIE[$cookieName] ?? ''));

        return strlen($token) > 4096 ? '' : $token;
    }
}
