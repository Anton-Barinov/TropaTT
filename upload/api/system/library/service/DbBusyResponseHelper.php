<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Throwable;

/**
 * Detects shared-hosting MySQL connection exhaustion (`1203` / `1040`) and
 * returns a jittered Retry-After hint so swarms back off smoothly.
 */
final class DbBusyResponseHelper
{
    public static function isConnectionExhausted(Throwable $error): bool
    {
        $msg = $error->getMessage();
        return str_contains($msg, '[1203]')
            || str_contains($msg, '[1040]')
            || stripos($msg, 'max_user_connections') !== false
            || stripos($msg, 'Too many connections') !== false;
    }

    /** @return array{status:int,code:string,retry_after:int,backoff:string} */
    public static function responseMeta(): array
    {
        return [
            'status' => 503,
            'code' => 'DB_BUSY',
            'retry_after' => random_int(1, 3),
            'backoff' => 'exponential_jitter',
        ];
    }
}
