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
 * The weeks that a Calendar shows for a month: each week is a list of 7 days, from the first day
 * of the week. The first and the last weeks are full, so they can have days of the months before
 * and after.
 *
 *     MonthGrid::of('2026-12')[0] // ['2026-11-29', '2026-11-30', '2026-12-01', … '2026-12-05']
 */
final class MonthGrid
{
    /**
     * @param string $month        the month, as `2026-12`
     * @param int    $weekStartsOn the first day of the week: 0 is Sunday, 1 is Monday
     * @param bool   $fixedWeeks   always 6 weeks, so the grid keeps its height
     *
     * @return list<list<string>>
     */
    public static function of(string $month, int $weekStartsOn = 0, bool $fixedWeeks = false): array
    {
        $first = $month.'-01';
        $start = IsoDate::addDays($first, -self::offset($first, $weekStartsOn));
        $count = $fixedWeeks ? 6 : (int) ceil((self::offset($first, $weekStartsOn) + IsoDate::daysIn($month)) / 7);

        $weeks = [];
        for ($week = 0; $week < $count; ++$week) {
            $days = [];
            for ($day = 0; $day < 7; ++$day) {
                $days[] = IsoDate::addDays($start, $week * 7 + $day);
            }

            $weeks[] = $days;
        }

        return $weeks;
    }

    /**
     * The number of the week of a day. Week 1 is the week of January 1, so a week with days of
     * two years has the number of the new year.
     */
    public static function weekNumber(string $day, int $weekStartsOn = 0): int
    {
        $start = IsoDate::addDays($day, -self::offset($day, $weekStartsOn));
        $newYear = substr(IsoDate::addDays($start, 6), 0, 4).'-01-01';
        $firstWeek = IsoDate::addDays($newYear, -self::offset($newYear, $weekStartsOn));

        return (int) (IsoDate::at($firstWeek)->diff(IsoDate::at($start))->days / 7) + 1;
    }

    /** The days between the first day of the week and a day. */
    private static function offset(string $day, int $weekStartsOn): int
    {
        return (IsoDate::weekday($day) - $weekStartsOn % 7 + 7) % 7;
    }
}
