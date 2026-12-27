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
 * The points and the paths of a circle, in a box of 100 by 100. A turn goes from 0 to 1, clockwise from
 * the top.
 */
final class ChartCircle
{
    public const float RADIUS = 50.0;

    /** @return array{float, float} */
    public static function point(float $turn, float $radius = self::RADIUS): array
    {
        return [round(50 + $radius * sin($turn * 2 * \M_PI), 3), round(50 - $radius * cos($turn * 2 * \M_PI), 3)];
    }

    /** The radius of the hole in the middle, for the `innerRadius` of a Chart. */
    public static function hole(float $percent): float
    {
        if ($percent < 0 || $percent >= 100) {
            throw new \InvalidArgumentException(\sprintf('The "innerRadius" of a Chart must be from 0 to 99, %s given.', $percent));
        }

        return self::RADIUS * $percent / 100;
    }

    /** The data of the SVG path of a part of a ring, or of a slice when `$inner` is zero. */
    public static function ring(float $from, float $to, float $outer = self::RADIUS, float $inner = 0): string
    {
        if ($to <= $from) {
            return '';
        }

        // An arc cannot make a full turn: two arcs do.
        $half = ($from + $to) / 2;
        $path = self::move($from, $outer).self::arc($half, $outer).self::arc($to, $outer);
        $isFull = $to - $from > 1 - 1e-9;

        if ($inner > 0) {
            $path .= self::move($to, $inner, $isFull ? 'M' : 'L').self::arc($half, $inner, false).self::arc($from, $inner, false);
        } elseif (!$isFull) {
            $path .= ChartCurve::command('L', self::RADIUS, self::RADIUS);
        }

        return $path.'Z';
    }

    /** A line from the center, or from a hole, to the edge. */
    public static function spoke(float $turn, float $inner = 0): string
    {
        return self::move($turn, $inner).self::move($turn, self::RADIUS, 'L');
    }

    /** The command that goes to a point. */
    public static function move(float $turn, float $radius, string $command = 'M'): string
    {
        return ChartCurve::command($command, ...self::point($turn, $radius));
    }

    /** An arc of a half of a ring: it is never more than a half turn. */
    private static function arc(float $to, float $radius, bool $clockwise = true): string
    {
        return ChartCurve::command('A', $radius, $radius, 0, 0, $clockwise ? 1 : 0, ...self::point($to, $radius));
    }
}
