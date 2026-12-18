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
 * The range of a Calendar with `mode="range"`: its first and its last days. Keep it in the state
 * as a list of two days, and parse the list where you read it:
 *
 *     #[State] public array $stay = ['2026-01-12', '2026-01-15'];
 *
 *     $range = DateRange::of($this->stay); // null for an empty or an invalid list
 *     $nights = $range?->days() - 1;
 */
final readonly class DateRange
{
    public string $from;
    public string $to;

    /** The days can be in any order: the range starts at the first one. */
    public function __construct(string $from, string $to)
    {
        $this->from = min($from, $to);
        $this->to = max($from, $to);
    }

    /**
     * The range of a list of two days (`[from, to]`), or null when the value is not one. A list
     * of one day is a range of one day.
     */
    public static function of(mixed $value): ?self
    {
        if (!\is_array($value) || !array_is_list($value) || [] === $value || \count($value) > 2) {
            return null;
        }

        $from = IsoDate::day($value[0]);
        $to = IsoDate::day($value[1] ?? $value[0]);

        return null === $from || null === $to ? null : new self($from, $to);
    }

    /**
     * The range after a click on a day, with the rules of React DayPicker: a day before the range
     * moves its start, a day after its start moves its end, and a click on an end keeps only this
     * day. A click on the day of a range of one day gives no range (null).
     */
    public function with(string $day): ?self
    {
        if ($day === $this->from && $day === $this->to) {
            return null;
        }

        if ($day === $this->from || $day === $this->to) {
            return new self($day, $day);
        }

        return $day < $this->from ? new self($day, $this->to) : new self($this->from, $day);
    }

    public function contains(string $day): bool
    {
        return $day >= $this->from && $day <= $this->to;
    }

    /** The number of days: 1 for a range of one day. */
    public function days(): int
    {
        return (int) IsoDate::at($this->from)->diff(IsoDate::at($this->to))->days + 1;
    }

    /**
     * @return array{string, string} the value for the state: `[from, to]`
     */
    public function toArray(): array
    {
        return [$this->from, $this->to];
    }
}
