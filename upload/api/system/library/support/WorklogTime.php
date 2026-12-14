<?php
declare(strict_types=1);

namespace Api\System\Library\Support;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Timezone rules for worklog "logged_at" values.
 *
 * `work_logs.logged_at` keeps the wall-clock time of the configured app
 * timezone (APP_TIMEZONE, default Europe/Moscow), matching how the UI's
 * datetime-local field and the day grouping/limits work. Client input may be
 * naive (`Y-m-d H:i:s`, assumed app timezone) or ISO 8601 with a zone/offset
 * (converted to the app timezone). All "is this in the future?" checks must
 * compare dates in the app timezone: comparing a Europe/Moscow date with
 * gmdate() rejected every entry made between 00:00 and 02:59 Moscow time.
 */
final class WorklogTime
{
    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }

    public static function now(): string
    {
        return (new DateTimeImmutable('now', self::timezone()))->format('Y-m-d H:i:s');
    }

    public static function today(): string
    {
        return (new DateTimeImmutable('now', self::timezone()))->format('Y-m-d');
    }

    /**
     * Normalize a client value to the app-timezone wall clock in
     * `Y-m-d H:i:s`. Date-only values stay date-only so the caller can keep
     * the existing storage behaviour for those.
     */
    public static function normalize(mixed $value): string
    {
        $raw = trim((string)$value);
        if ($raw === '') {
            return self::now();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }

        $hasZone = preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw) === 1;
        try {
            $tz = self::timezone();
            $dt = $hasZone
                ? new DateTimeImmutable($raw)
                : new DateTimeImmutable($raw, $tz);
            return $dt->setTimezone($tz)->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return self::now();
        }
    }

    /** App-timezone calendar date of a logged_at value. */
    public static function dateOf(mixed $value): string
    {
        return substr(self::normalize($value), 0, 10);
    }

    /**
     * ISO 8601 representation of an app-timezone wall clock value. The UI
     * parses this to render the entry in the viewer's own timezone, while the
     * stored value stays the company's wall clock used for day reports.
     */
    public static function toAppIso(mixed $value): ?string
    {
        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }
        $tz = self::timezone();
        try {
            $hasZone = preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw) === 1;
            $dt = $hasZone
                ? new DateTimeImmutable($raw)
                : new DateTimeImmutable(preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? $raw . ' 00:00:00' : $raw, $tz);
            return $dt->setTimezone($tz)->format('c');
        } catch (Throwable) {
            return null;
        }
    }

    /** ISO 8601 representation of a stored UTC interval value. */
    public static function toUtcIso(mixed $value): ?string
    {
        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }
        try {
            $hasZone = preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw) === 1;
            $dt = $hasZone
                ? new DateTimeImmutable($raw)
                : new DateTimeImmutable($raw, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone('UTC'))->format('c');
        } catch (Throwable) {
            return null;
        }
    }
}
