<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

/** Process-local registry of module-provided personal notification channels. */
final class ModuleNotificationChannelRegistry
{
    /** @var array<string,NotificationChannelProviderInterface> */
    private array $providers = [];

    public function register(NotificationChannelProviderInterface $provider): void
    {
        $id = strtolower(trim($provider->id()));
        if (preg_match('/^[a-z][a-z0-9_]{1,40}$/', $id) !== 1) {
            throw new \InvalidArgumentException('Invalid notification channel id');
        }
        $this->providers[$id] = $provider;
    }

    /** @return array<string,NotificationChannelProviderInterface> */
    public function all(): array
    {
        return $this->providers;
    }

    public function get(string $id): ?NotificationChannelProviderInterface
    {
        return $this->providers[strtolower(trim($id))] ?? null;
    }

    public function reset(): void
    {
        $this->providers = [];
    }
}
