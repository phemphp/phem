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

/** The line between two points of a Chart. */
enum ChartCurve: string
{
    case Linear = 'linear';
    /** A smooth line that never goes higher or lower than its points. */
    case Smooth = 'smooth';
    case Step = 'step';

    /**
     * The commands of an SVG path from the first point to the last one, with no command for the first
     * point.
     *
     * @param non-empty-list<array{float, float}> $points
     */
    public function path(array $points): string
    {
        $slopes = self::Smooth === $this ? self::slopes($points) : [];
        $path = '';

        for ($i = 1, $count = \count($points); $i < $count; ++$i) {
            [$x0, $y0] = $points[$i - 1];
            [$x1, $y1] = $points[$i];
            $third = ($x1 - $x0) / 3;

            $path .= match ($this) {
                self::Linear => self::command('L', $x1, $y1),
                self::Smooth => self::command('C', $x0 + $third, $y0 + $third * $slopes[$i - 1], $x1 - $third, $y1 - $third * $slopes[$i], $x1, $y1),
                self::Step => self::command('H', ($x0 + $x1) / 2).self::command('V', $y1).self::command('H', $x1),
            };
        }

        return $path;
    }

    /** A command of an SVG path. The coordinates are percents: 3 decimals are less than a pixel. */
    public static function command(string $name, float ...$numbers): string
    {
        return $name.implode(' ', array_map(static fn (float $number): string => (string) (round($number, 3) + 0.0), $numbers));
    }

    /**
     * The slope of the curve at each point (Fritsch and Carlson, as `curveMonotoneX` of d3). It is
     * zero at a highest and at a lowest point, so the curve does not show a value that is not there.
     *
     * @param non-empty-list<array{float, float}> $points
     *
     * @return non-empty-list<float>
     */
    private static function slopes(array $points): array
    {
        $count = \count($points);

        if ($count < 2) {
            return [0.0];
        }

        $widths = $secants = [];
        for ($i = 1; $i < $count; ++$i) {
            $widths[] = $points[$i][0] - $points[$i - 1][0];
            $secants[] = ($points[$i][1] - $points[$i - 1][1]) / $widths[$i - 1];
        }

        if (2 === $count) {
            return [$secants[0], $secants[0]];
        }

        $slopes = [];
        for ($i = 1; $i < $count - 1; ++$i) {
            [$before, $after] = [$secants[$i - 1], $secants[$i]];

            if ($before * $after <= 0) {
                $slopes[$i] = 0.0;

                continue;
            }

            $mean = ($before * $widths[$i] + $after * $widths[$i - 1]) / ($widths[$i - 1] + $widths[$i]);
            $slopes[$i] = ($before <=> 0) * min(abs($before), abs($after), abs($mean) / 2) * 2;
        }

        $slopes[0] = (3 * $secants[0] - $slopes[1]) / 2;
        $slopes[$count - 1] = (3 * $secants[$count - 2] - $slopes[$count - 2]) / 2;

        // An end keeps the direction of its first line.
        foreach ([0 => 0, $count - 1 => $count - 2] as $end => $line) {
            if ($slopes[$end] * $secants[$line] <= 0) {
                $slopes[$end] = 0.0;
            }
        }

        ksort($slopes);

        return array_values($slopes);
    }
}
