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
 * The texts of a Calendar: the names of the months and of the days of the week, the name of a day
 * for a screen reader, and the selected days of a CalendarValue.
 *
 * With no locale, the texts are in English, and the intl extension of PHP is not necessary. With
 * a locale (`fr`, `ar-SA`), the texts and the first day of the week come from the intl extension.
 * The numbers of the days and of the years always have the digits 0 to 9.
 */
final class CalendarFormat
{
    /** @var array<string, \IntlDateFormatter> the formatter of each pattern */
    private array $formatters = [];

    public function __construct(
        public readonly ?string $locale = null,
    ) {
        if (null !== $locale && !class_exists(\IntlDateFormatter::class)) {
            throw new \LogicException('The "locale" prop of a Calendar needs the intl extension of PHP.');
        }
    }

    /** The first day of the week of the locale: 0 is Sunday, 1 is Monday. */
    public function weekStartsOn(): int
    {
        if (null === $this->locale) {
            return 0;
        }

        return \IntlCalendar::createInstance('UTC', $this->locale)->getFirstDayOfWeek() - 1;
    }

    /** The title of a month: `December 2026`. */
    public function monthYear(string $month): string
    {
        return $this->format($month.'-01', 'LLLL y', 'F Y');
    }

    /** The name of a month, from 1 to 12: `Dec`, or `December` with `$long`. */
    public function month(int $month, bool $long = false): string
    {
        $day = \sprintf('2001-%02d-01', $month);

        return $long ? $this->format($day, 'LLLL', 'F') : $this->format($day, 'LLL', 'M');
    }

    /** The name of a day of the week, from 0 (Sunday) to 6: `Su`, or `Sunday` with `$long`. */
    public function weekday(int $weekday, bool $long = false): string
    {
        // 2001-01-07 is a Sunday.
        $day = IsoDate::addDays('2001-01-07', $weekday);

        if ($long) {
            return $this->format($day, 'cccc', 'l');
        }

        return null === $this->locale ? substr(IsoDate::at($day)->format('l'), 0, 2) : $this->format($day, 'cccccc', 'l');
    }

    /** The name of a day for a screen reader: `Friday, December 18, 2026`. */
    public function day(string $day): string
    {
        return $this->format($day, 'EEEE, MMMM d, y', 'l, F j, Y', skeleton: 'yMMMMEEEEd');
    }

    /** A day as a text: `December 18, 2026`. */
    public function date(string $day, DateStyle $style = DateStyle::Long): string
    {
        return $this->format($day, $style->skeleton(), $style->english(), skeleton: $style->skeleton());
    }

    /**
     * The days of a selection as a text: `Dec 8, 2026 - Dec 18, 2026`, or the text of its day for a
     * range of one day.
     *
     * @param list<string> $days
     */
    public function selection(array $days, DateStyle $style = DateStyle::Long): string
    {
        return implode(' - ', array_map(fn (string $day): string => $this->date($day, $style), array_values(array_unique($days))));
    }

    /** The number of a day in its month: `18`. */
    public function dayNumber(string $day): string
    {
        return (string) (int) substr($day, 8, 2);
    }

    /**
     * @param string      $pattern  the ICU pattern, for a locale
     * @param string      $english  the format of `date()`, for no locale
     * @param string|null $skeleton the ICU skeleton: the locale gives the order of the parts
     */
    private function format(string $day, string $pattern, string $english, ?string $skeleton = null): string
    {
        $date = IsoDate::at($day);

        if (null === $this->locale) {
            return $date->format($english);
        }

        $formatter = $this->formatters[$pattern] ??= $this->formatter($pattern, $skeleton);

        return (string) $formatter->format($date);
    }

    private function formatter(string $pattern, ?string $skeleton): \IntlDateFormatter
    {
        // The digits 0 to 9 in each locale, as React DayPicker.
        $locale = $this->locale.(str_contains((string) $this->locale, '@') ? ';' : '@').'numbers=latn';

        if (null !== $skeleton) {
            $pattern = new \IntlDatePatternGenerator($locale)->getBestPattern($skeleton) ?: $pattern;
        }

        return new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, $pattern);
    }
}
