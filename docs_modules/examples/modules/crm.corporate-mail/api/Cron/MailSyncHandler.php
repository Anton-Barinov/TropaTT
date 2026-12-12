<?php
declare(strict_types=1);

namespace Module\Crm\CorporateMail\Cron;

use Api\System\Library\Container;
use Module\Crm\CorporateMail\Service\CorporateMailService;

/**
 * Cron fallback for mailbox auto-sync.
 *
 * The module exposes a manual "sync now" action, but shared-hosting installs
 * rely on the platform cron. Reads the active mailboxes directly so every
 * workspace is serviced, and lets CorporateMailService keep its own lease
 * (a concurrent request is skipped, not duplicated).
 */
final class MailSyncHandler
{
    public static function run(): string
    {
        global $container;
        if (!$container instanceof Container || !$container->has('db.pdo')) {
            return json_encode(['processed' => 0, 'synced' => 0, 'failed' => 0, 'skipped' => 0], JSON_UNESCAPED_UNICODE) ?: '{}';
        }

        /** @var \PDO $pdo */
        $pdo = $container->get('db.pdo');

        $intervalMinutes = 5;
        try {
            if ($container->has('module.config')) {
                $config = $container->get('module.config')->getAll('crm.corporate-mail');
                if (is_array($config) && isset($config['sync_interval_minutes'])) {
                    $intervalMinutes = max(1, min(1440, (int)$config['sync_interval_minutes']));
                }
            }
        } catch (\Throwable) {
            // Keep the documented default.
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - ($intervalMinutes * 60));

        try {
            $stmt = $pdo->query(
                "SELECT organization_id, public_id, last_synced_at, sync_status
                 FROM crm_mail_mailboxes
                 WHERE is_active = 1
                 ORDER BY id ASC
                 LIMIT 20"
            );
            $mailboxes = $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable) {
            return json_encode(['processed' => 0, 'synced' => 0, 'failed' => 0, 'skipped' => 0], JSON_UNESCAPED_UNICODE) ?: '{}';
        }

        $service = new CorporateMailService($pdo);
        $processed = 0;
        $synced = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($mailboxes as $mailbox) {
            $organizationId = (int)($mailbox['organization_id'] ?? 0);
            $publicId = trim((string)($mailbox['public_id'] ?? ''));
            if ($organizationId <= 0 || $publicId === '') {
                continue;
            }
            if ((string)($mailbox['sync_status'] ?? '') === 'syncing') {
                $skipped++;
                continue;
            }
            $lastSyncedAt = trim((string)($mailbox['last_synced_at'] ?? ''));
            if ($lastSyncedAt !== '' && $lastSyncedAt > $cutoff) {
                $skipped++;
                continue;
            }

            $processed++;
            try {
                $result = $service->syncMailbox($organizationId, $publicId);
                if (!empty($result['ok'])) {
                    $synced++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                error_log('[CorporateMail\\MailSyncHandler] sync failed for ' . $publicId . ': ' . $e->getMessage());
            }
        }

        return json_encode([
            'processed' => $processed,
            'synced' => $synced,
            'failed' => $failed,
            'skipped' => $skipped,
        ], JSON_UNESCAPED_UNICODE) ?: '{}';
    }
}
