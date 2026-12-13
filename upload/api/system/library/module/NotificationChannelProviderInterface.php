<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

use PDO;

/**
 * A registered module may contribute one column to the personal notification
 * matrix. The provider owns the module's storage; the core only validates the
 * envelope, keeps categories closed and runs every save in one transaction.
 */
interface NotificationChannelProviderInterface
{
    public function id(): string;

    public function labelKey(): string;

    /**
     * @return array<int,array{category:string,enabled:bool,available:bool,reason:?string}>
     */
    public function rows(int $organizationId, int $userId): array;

    public function revision(int $organizationId, int $userId): int;

    /**
     * Persist a partial row set. Missing rows keep their stored value.
     *
     * @param array<int,array{category:string,enabled:bool}> $rows
     * @return int|string New revision, or a closed error code.
     */
    public function save(int $organizationId, int $userId, array $rows, int $revision, PDO $pdo): int|string;
}
