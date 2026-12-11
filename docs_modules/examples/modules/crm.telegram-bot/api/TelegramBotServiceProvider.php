<?php
declare(strict_types=1);

namespace Module\Crm\TelegramBot;

use Api\System\Library\Container;
use Api\System\Library\Hook\HookManager;
use Api\System\Library\Module\AbstractModuleServiceProvider;
use Api\System\Library\Module\ModuleEvents;
use Module\Crm\TelegramBot\Service\TelegramBotService;

final class TelegramBotServiceProvider extends AbstractModuleServiceProvider
{
    public function register(Container $container): void
    {
    }

    public function boot(Container $container): void
    {
        try {
            /** @var HookManager $hooks */
            $hooks = $container->get('hook.manager');
        } catch (\Throwable) {
            return;
        }

        foreach ([
            ModuleEvents::TASK_CREATED,
            ModuleEvents::TASK_ASSIGNEE_CHANGED,
            ModuleEvents::TASK_STATUS_CHANGED,
            ModuleEvents::COMMENT_ADDED,
        ] as $event) {
            $hooks->register($event, function (array &$context) use ($container, $event): void {
                try {
                    /** @var \PDO $pdo */
                    $pdo = $container->get('db.pdo');
                    $service = new TelegramBotService($pdo);
                    $service->handleModuleEvent($event, $context);
                } catch (\Throwable $e) {
                    error_log('[TelegramBotServiceProvider] hook ' . $event . ' failed: ' . $e->getMessage());
                }
            }, 100);
        }
    }

    /**
     * @return array<int, array{route: string, label: string, icon: string, permission: string|null, parent: string|null}>
     */
    public function getMenuItems(): array
    {
        return [
            [
                'route' => 'module-telegram-bot',
                'label' => 'Telegram Бот',
                'icon' => '<i class="fa-brands fa-telegram"></i>',
                'permission' => 'settings.edit',
                'parent' => null,
            ],
        ];
    }
}
