<?php
declare(strict_types=1);

namespace Module\Crm\CorporateMail;

use Api\System\Library\Container;

use Api\System\Library\Module\AbstractModuleServiceProvider;
use Api\System\Library\Module\ScheduledTask;
use Module\Crm\CorporateMail\Cron\MailSyncHandler;

final class CorporateMailServiceProvider extends AbstractModuleServiceProvider
{
    public function register(Container $container): void
    {
    }

    public function boot(Container $container): void
    {
    }

    /**
     * @return array<int, ScheduledTask>
     */
    public function getScheduledTasks(): array
    {
        return [
            new ScheduledTask(
                name: 'mailboxes.sync',
                description: 'Poll active corporate mailboxes and import new messages/intake items',
                schedule: '* * * * *',
                handler: [MailSyncHandler::class, 'run'],
                enabled: true,
                timeout: 300,
                overlapAllowed: false,
                notifyOnError: true,
            ),
        ];
    }
}