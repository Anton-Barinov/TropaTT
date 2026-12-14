<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Web\System\Core\Controller;
use Web\System\Core\TaskLinkResolver;

final class TaskDetailController extends Controller
{
    public function index(): void
    {
        $customTitle = null;
        $taskPublicIdParam = $_GET['task_public_id'] ?? $_GET['id'] ?? '';
        $taskPublicId = is_string($taskPublicIdParam) ? trim($taskPublicIdParam) : '';
        $taskKeyParamRaw = $_GET['task_key'] ?? $_GET['key'] ?? '';
        $taskKeyParam = is_string($taskKeyParamRaw) ? trim($taskKeyParamRaw) : '';
        $lookup = $taskPublicId !== '' ? $taskPublicId : $taskKeyParam;

        // Pre-render the document title for the authenticated actor only. The
        // resolver fails closed for tasks outside the actor's organizations
        // (and for external portal users), so the shell never leaks a title.
        if ($lookup !== '' && function_exists('crmWebApiDbConnect')) {
            try {
                $pdo = crmWebApiDbConnect($this->baseDir);
                if ($pdo !== null) {
                    $task = TaskLinkResolver::titlePreview($pdo, $this->sessionToken(), $lookup);
                    if ($task !== null) {
                        $key = trim((string)$task['task_key']);
                        if ($key === '' && $task['task_key_prefix'] !== '' && $task['task_sequence_number'] > 0) {
                            $key = $task['task_key_prefix'] . '-' . $task['task_sequence_number'];
                        }
                        $title = trim($task['title']);
                        if ($key !== '' && $title !== '') {
                            $customTitle = '[' . $key . '] ' . $title . ' — TropaTT';
                        } elseif ($title !== '') {
                            $customTitle = $title . ' — TropaTT';
                        } elseif ($key !== '') {
                            $customTitle = '[' . $key . '] — TropaTT';
                        }
                    }
                }
            } catch (\Throwable) {
                // Fallback to default title
            }
        }

        $params = [
            'title' => $customTitle ?? 'Карточка задачи',
            'route' => 'task-detail',
        ];
        if ($customTitle !== null) {
            $params['custom_title'] = $customTitle;
        }

        $this->render('page/task_detail', $params);
    }

    private function sessionToken(): string
    {
        $cookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
        $token = trim((string)($_COOKIE[$cookieName] ?? ''));

        return strlen($token) > 4096 ? '' : $token;
    }
}
