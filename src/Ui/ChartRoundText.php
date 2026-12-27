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
 * The texts around a radar or a radial Chart, and on it. The server does not know the size of the chart:
 * it computes the size that a text needs, and the CSS hides the text in a smaller chart.
 *
 * The sizes are in `em`, for the text of the chart: a character has a width of about 0.6 em.
 */
final class ChartRoundText
{
    private const float CHARACTER = 0.6;
    private const float LINE = 1.34;

    /** The space between the circle and a text around it: 0.5rem. */
    private const float SPACE = 0.67;

    /** The height of a label on the chart, and its padding on the two sides. */
    private const float LABEL = 1.2;
    private const float PADDING = 0.67;

    /**
     * The texts around the circle. When they do not all fit, each second one hides, then three of four,
     * as on the axes of the other charts. A text that is too long for the side of the chart is cut.
     *
     * @param list<string> $texts
     * @param list<float>  $turns the direction of each text, from 0 to 1, clockwise from the top
     *
     * @return list<array{text: string, style: string}>
     */
    public static function around(array $texts, array $turns): array
    {
        $needed = self::steps($texts, $turns);
        $labels = [];

        foreach ($texts as $index => $text) {
            [$x, $y] = [round(sin($turns[$index] * 2 * \M_PI), 4) + 0.0, round(-cos($turns[$index] * 2 * \M_PI), 4) + 0.0];
            $isMiddle = abs($x) < 0.01;

            $style = \sprintf(
                'left: calc(50%% + (50%% + 0.5rem) * %s); top: calc(50%% + (50%% + 0.5rem) * %s); translate: %s %s%%; max-width: %s',
                $x,
                $y,
                match (true) {
                    $isMiddle => '-50%',
                    $x > 0 => '0%',
                    default => '-100%',
                },
                round(($y - 1) * 50, 2) + 0.0,
                // From the edge of the circle to the edge of the chart.
                $isMiddle ? '100cqw' : \sprintf('calc(50cqw - (var(--chart-size) / 2 + 0.5rem) * %s)', abs($x)),
            );

            $labels[] = ['text' => $text, 'style' => $style.(0 === $index ? '' : self::limit($needed[$index & -$index]))];
        }

        return $labels;
    }

    /**
     * The labels on the chart, each in the middle of its point. A label that touches one before it hides.
     *
     * @param list<array{string, array{float, float}}> $labels the texts, with their points in percent
     *
     * @return list<array{text: string, style: string}>
     */
    public static function at(array $labels): array
    {
        $all = [];

        foreach ($labels as $index => [$text, [$x, $y]]) {
            $needed = 0.0;

            for ($i = 0; $i < $index; ++$i) {
                [$other, [$left, $top]] = $labels[$i];
                $width = (mb_strwidth($text) + mb_strwidth($other)) / 2 * self::CHARACTER + self::PADDING;
                $needed = max($needed, min(self::space(self::LABEL, abs($y - $top) / 100), self::space($width, abs($x - $left) / 100)));
            }

            // Two labels at the same place never fit.
            if (is_finite($needed)) {
                $all[] = ['text' => $text, 'style' => \sprintf('left: %s%%; top: %s%%', $x, $y).($needed > 0 ? self::limit($needed) : '')];
            }
        }

        return $all;
    }

    /**
     * The size of the circle that the texts of each step need: all of them, each second one, and so on.
     *
     * @param list<string> $texts
     * @param list<float>  $turns
     *
     * @return array<int, float>
     */
    private static function steps(array $texts, array $turns): array
    {
        $count = \count($texts);
        $steps = [];

        for ($step = 1; $step < $count; $step *= 2) {
            $needed = 0.0;

            for ($index = 0; $index < $count; $index += $step) {
                $next = $index + $step < $count ? $index + $step : 0;
                $needed = max($needed, self::apart($texts[$index], $turns[$index], $texts[$next], $turns[$next]));
            }

            $steps[$step] = $needed;
        }

        // A text shows only when the texts of the larger steps show too.
        $needed = 0.0;

        foreach (array_reverse(array_keys($steps)) as $step) {
            $steps[$step] = $needed = max($needed, $steps[$step]);
        }

        return $steps;
    }

    /** The size of the circle that keeps two texts around it apart. */
    private static function apart(string $text, float $turn, string $other, float $next): float
    {
        [$x, $left] = [sin($turn * 2 * \M_PI), sin($next * 2 * \M_PI)];
        $isMiddle = abs($x) < 0.01 || abs($left) < 0.01;

        // Each text is on its side.
        if (!$isMiddle && $x * $left < 0) {
            return 0.0;
        }

        $width = max(mb_strwidth($text), mb_strwidth($other)) * self::CHARACTER / ($isMiddle ? 2 : 1);
        $rows = self::space(self::LINE, abs(cos($turn * 2 * \M_PI) - cos($next * 2 * \M_PI))) - self::LINE / 2;

        return max(0.0, 2 * (min($rows, self::space($width, abs($x - $left))) - self::SPACE));
    }

    /** The size where a distance, as a share of this size, is `$needed`. */
    private static function space(float $needed, float $share): float
    {
        return $share < 1e-6 ? \INF : $needed / $share;
    }

    private static function limit(float $needed): string
    {
        return \sprintf('; max-height: calc((var(--chart-size) - %sem) * 9999)', round(min($needed, 9999), 2));
    }
}
