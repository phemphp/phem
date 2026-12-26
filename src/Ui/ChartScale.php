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

/** The values of an axis of a Chart: it starts and ends at a round number. */
final readonly class ChartScale
{
    private function __construct(
        public float $min,
        public float $max,
        /** The distance between two ticks. */
        public float $step,
    ) {
    }

    /**
     * A scale for the values from `$low` to `$high`, with about `$ticks` spaces between its ticks.
     * `$min` and `$max` are the ends that the app wants.
     */
    public static function of(float $low, float $high, int $ticks = 4, ?float $min = null, ?float $max = null, bool $integers = false): self
    {
        if (null !== $min && null !== $max && $min >= $max) {
            throw new \InvalidArgumentException(\sprintf('The "min" of a Chart (%s) must be lower than its "max" (%s).', $min, $max));
        }

        // The values can all be on one side of an end that the app wants.
        $low = $min ?? (null !== $max && $low >= $max ? $max - max(1, abs($max)) : $low);
        $high = $max ?? ($high > $low ? $high : $low + (0.0 === $low ? 1 : abs($low)));
        $step = self::step(($high - $low) / max(1, $ticks), $integers);

        return new self($min ?? floor(round($low / $step, 9)) * $step, $max ?? ceil(round($high / $step, 9)) * $step, $step);
    }

    /** The place of a value on the axis, in percent from its start. It can be out of the axis. */
    public function position(float $value): float
    {
        return ($value - $this->min) / ($this->max - $this->min) * 100;
    }

    /** The place of a value, or of the end of the axis when the value is out of it. */
    public function clamped(float $value): float
    {
        return max(0.0, min(100.0, $this->position($value)));
    }

    public function contains(float $value): bool
    {
        // A sum of percents can be a little more than 100.
        $margin = ($this->max - $this->min) * 1e-9;

        return $value >= $this->min - $margin && $value <= $this->max + $margin;
    }

    /** @return list<float> */
    public function ticks(): array
    {
        $ticks = [];

        for ($i = (int) ceil(round($this->min / $this->step, 9)), $last = (int) floor(round($this->max / $this->step, 9)); $i <= $last; ++$i) {
            $ticks[] = round($i * $this->step, 12) + 0.0;
        }

        return $ticks;
    }

    /** The number of decimals that the ticks need. */
    public function decimals(): int
    {
        for ($decimals = 0; $decimals < 12; ++$decimals) {
            if (abs(round($this->step, $decimals) - $this->step) < $this->step * 1e-6) {
                break;
            }
        }

        return $decimals;
    }

    /** The round number nearest to `$step`, not lower: 1, 2, 2.5, 5 or 10, and their powers of ten. */
    private static function step(float $step, bool $integers): float
    {
        $power = 10 ** floor(log10($step));

        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            $round = $factor * $power;

            if ($round >= $step * (1 - 1e-9) && !($integers && floor($round) !== $round)) {
                return $round;
            }
        }

        // Integers, with a step lower than 1.
        return 1.0;
    }
}
