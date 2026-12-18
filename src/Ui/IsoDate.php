<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Ui;

/**
 * The dates of a Calendar, as strings: a day is `2026-12-18`, and a month is `2026-12`. A string
 * goes into the state and into the URL as it is, and two days compare as two strings.
 *
 *     IsoDate::day('2026-02-30')        // null: not a day
 *     IsoDate::month('2026-12-18')      // '2026-12'
 *     IsoDate::addMonths('2026-12', 1)  // '2027-01'
 *     IsoDate::addDays('2026-12-31', 1) // '2027-01-01'
 */
final class IsoDate
{
    /** The day of a string, or null when the string is not a day of the calendar. */
    public static function day(mixed $value): ?string
    {
        if (!\is_string($value) || 1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /** The month of a month string or of a day string, or null when the string is not one. */
    public static function month(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        if (1 === preg_match('/^\d{4}-(\d{2})$/', $value, $parts)) {
            return (int) $parts[1] >= 1 && (int) $parts[1] <= 12 ? $value : null;
        }

        $day = self::day($value);

        return null === $day ? null : substr($day, 0, 7);
    }

    /** The month that is `$months` after a month (before it, with a negative number). */
    public static function addMonths(string $month, int $months): string
    {
        $index = (int) substr($month, 0, 4) * 12 + (int) substr($month, 5, 2) - 1 + $months;

        return \sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    /** The day that is `$days` after a day (before it, with a negative number). */
    public static function addDays(string $day, int $days): string
    {
        return self::at($day)->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** The day of the week of a day: 0 is Sunday, and 6 is Saturday. */
    public static function weekday(string $day): int
    {
        return (int) self::at($day)->format('w');
    }

    /** The number of days of a month. */
    public static function daysIn(string $month): int
    {
        return (int) self::at($month.'-01')->format('t');
    }

    /** A day at noon UTC: an offset or a change of the clock never moves it to another day. */
    public static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 12:00:00', new \DateTimeZone('UTC'));
    }
}
