<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Container;
use Api\System\Library\Support\AppLog;

/**
 * Weekly email digest for users who enabled "Еженедельный отчет".
 *
 * The preference existed in the profile UI but had no producer. This handler
 * builds a small factual summary (completed/active/overdue tasks and tracked
 * time for the last seven days) and sends it through the configured SMTP
 * transport. Without email configuration it is a no-op.
 */
final class WeeklyReportCronHandler
{
    public function run(): array
    {
        global $container;
        if (!$container instanceof Container || !$container->has('db.pdo')) {
            return ['sent' => 0, 'skipped' => 0, 'errors' => 0, 'reason' => 'no_container'];
        }

        /** @var \PDO $pdo */
        $pdo = $container->get('db.pdo');
        $email = $container->has('service.email_delivery') ? $container->get('service.email_delivery') : null;
        if (!$email instanceof EmailDeliveryService || !$email->isEnabled()) {
            return ['sent' => 0, 'skipped' => 0, 'errors' => 0, 'reason' => 'email_disabled'];
        }

        try {
            $stmt = $pdo->query("SELECT scope, value FROM settings WHERE name = 'notify_weekly_report'");
            $settings = $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable $e) {
            AppLog::error('[WeeklyReportCronHandler] settings query failed: ' . $e->getMessage());
            return ['sent' => 0, 'skipped' => 0, 'errors' => 1, 'reason' => 'settings_query_failed'];
        }

        $sent = 0;
        $skipped = 0;
        $errors = 0;
        $since = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $now = gmdate('Y-m-d H:i:s');

        foreach ($settings as $setting) {
            $scope = (string)($setting['scope'] ?? '');
            if (!str_starts_with($scope, 'user:')) {
                continue;
            }
            if (!$this->isEnabledValue($setting['value'] ?? null)) {
                $skipped++;
                continue;
            }

            $publicId = substr($scope, 5);
            $userStmt = $pdo->prepare('SELECT id, public_id, login, full_name, email FROM users WHERE public_id = :public_id AND deleted_at IS NULL LIMIT 1');
            $userStmt->execute(['public_id' => $publicId]);
            $user = $userStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($user) || trim((string)($user['email'] ?? '')) === '') {
                $skipped++;
                continue;
            }

            $userId = (int)$user['id'];
            try {
                $stats = $this->statsForUser($pdo, $userId, $since, $now);
                $name = trim((string)($user['full_name'] ?? '')) ?: (string)($user['login'] ?? '');
                $subject = '[TropaTT] Еженедельная сводка';
                $body = 'Здравствуйте, ' . ($name !== '' ? $name : 'коллега') . "!\n\n"
                    . "Итоги за последние 7 дней:\n"
                    . '• Выполнено задач: ' . $stats['completed'] . "\n"
                    . '• Активных задач: ' . $stats['active'] . "\n"
                    . '• Просроченных задач: ' . $stats['overdue'] . "\n"
                    . '• Учтено времени: ' . $this->formatMinutes($stats['minutes']) . "\n\n"
                    . "Откройте CRM, чтобы посмотреть подробности.";
                if ($email->send((string)$user['email'], $subject, $body)) {
                    $sent++;
                } else {
                    $errors++;
                }
            } catch (\Throwable $e) {
                $errors++;
                AppLog::error('[WeeklyReportCronHandler] user ' . $userId . ' failed: ' . $e->getMessage());
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'errors' => $errors, 'since' => $since];
    }

    /** @return array{completed:int,active:int,overdue:int,minutes:int} */
    private function statsForUser(\PDO $pdo, int $userId, string $since, string $now): array
    {
        $completed = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assignee_user_id = :uid AND deleted_at IS NULL AND status_code IN ('done','completed') AND updated_at >= :since");
        $completed->execute(['uid' => $userId, 'since' => $since]);

        $active = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assignee_user_id = :uid AND deleted_at IS NULL AND status_code NOT IN ('done','completed','archived')");
        $active->execute(['uid' => $userId]);

        $overdue = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assignee_user_id = :uid AND deleted_at IS NULL AND due_at IS NOT NULL AND due_at < :now AND status_code NOT IN ('done','completed','archived')");
        $overdue->execute(['uid' => $userId, 'now' => $now]);

        $minutes = $pdo->prepare('SELECT COALESCE(SUM(minutes_spent), 0) FROM work_logs WHERE user_id = :uid AND COALESCE(started_at, logged_at, created_at) >= :since');
        $minutes->execute(['uid' => $userId, 'since' => $since]);

        return [
            'completed' => (int)$completed->fetchColumn(),
            'active' => (int)$active->fetchColumn(),
            'overdue' => (int)$overdue->fetchColumn(),
            'minutes' => (int)$minutes->fetchColumn(),
        ];
    }

    private function isEnabledValue(mixed $value): bool
    {
        if ($value === false) {
            return false;
        }
        if ($value === true) {
            return true;
        }
        $decoded = json_decode((string)$value, true);
        if (is_bool($decoded)) {
            return $decoded;
        }
        $normalized = strtolower(trim((string)($decoded ?? $value)));
        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }

    private function formatMinutes(int $minutes): string
    {
        $minutes = max(0, $minutes);
        return intdiv($minutes, 60) . ' ч ' . ($minutes % 60) . ' мин';
    }
}
