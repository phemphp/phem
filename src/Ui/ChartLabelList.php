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

/** The numbers on the plot of a Chart. */
final class ChartLabelList
{
    /** The lowest share of a slice with a label: a smaller slice has no space for it. */
    private const float LOWEST_SHARE = 0.05;

    /** A label on a color has the background of the page: its text is readable on each color. */
    private const string PILL = '-translate-1/2 rounded-control bg-background px-1';

    /** @return list<array{text: string, style: string, className: string}> */
    public static function pie(ChartPie $pie): array
    {
        $labels = [];

        foreach ($pie->shares as $row => $share) {
            if ($share < self::LOWEST_SHARE) {
                continue;
            }

            [$x, $y] = $pie->anchor($row);

            $labels[] = ['text' => round($share * 100).'%', 'style' => \sprintf('left: %s%%; top: %s%%', round($x, 3), round($y, 3)), 'className' => self::PILL];
        }

        return $labels;
    }

    /** @return list<array{text: string, style: string, className: string}> */
    public static function radar(ChartRadar $radar, ChartFormat $format): array
    {
        $labels = [];

        foreach ($radar->plot->rows->values as $series => $values) {
            foreach ($values as $row => $value) {
                if (null !== $value && null !== $point = $radar->point($series, $row)) {
                    $labels[] = [$format->value($value), $point];
                }
            }
        }

        return self::round($labels);
    }

    /** @return list<array{text: string, style: string, className: string}> */
    public static function radial(ChartRadial $radial, ChartFormat $format): array
    {
        $labels = [];

        foreach (array_keys($radial->plot->rows->categories) as $row) {
            foreach ($radial->ends($row) as $end) {
                $labels[] = [$format->value($end['total']), $end['point']];
            }
        }

        return self::round($labels);
    }

    /** @return list<array{text: string, style: string, className: string}> */
    public static function plot(ChartPlot $plot, ChartFormat $format): array
    {
        $count = \count($plot->rows->categories);
        $labels = [];

        foreach (array_keys($plot->rows->categories) as $row) {
            $stacks = $plot->bars($row);

            foreach ($stacks as $index => $bars) {
                foreach ($bars as $bar) {
                    if ($bar['last']) {
                        $labels[] = [$format->value($bar['total']), $plot->place($row), $index - (\count($stacks) - 1) / 2, $bar['negative'] ? $bar['start'] : $bar['start'] + $bar['size'], $bar['negative'], \count($stacks)];
                    }
                }
            }

            foreach ($plot->series as $index => $one) {
                if (ChartType::Bar !== $one->type && null !== $end = $plot->end($index, $row)) {
                    $labels[] = [$format->value($plot->rows->values[$index][$row] ?? 0.0), $plot->place($row), 0, $end, false, 1];
                }
            }
        }

        $longest = max([0, ...array_map(static fn (array $label): int => mb_strwidth($label[0]), $labels)]);

        return array_map(static fn (array $label): array => self::label($plot->horizontal, $count, $longest, ...$label), $labels);
    }

    /**
     * @param list<array{string, array{float, float}}> $labels
     *
     * @return list<array{text: string, style: string, className: string}>
     */
    private static function round(array $labels): array
    {
        return array_map(static fn (array $label): array => $label + ['className' => self::PILL.' leading-[1.2]'], ChartRoundText::at($labels));
    }

    /**
     * A label at the end of a bar or of a point. `$offset` is the place of the bar in its band, from the
     * middle, in bars.
     *
     * @return array{text: string, style: string, className: string}
     */
    private static function label(bool $horizontal, int $count, int $longest, string $text, float $place, float $offset, float $end, bool $negative, int $bars): array
    {
        // The size of a bar with its space, as the flex layout of the bars gives it.
        $unit = $horizontal ? 'cqh' : 'cqw';
        $size = \sprintf('min(var(--chart-bar-size, 1.5rem) + 2px, (%s%s + 2px) / %d)', round(80 / $count, 3), $unit, $bars);
        $middle = 0.0 === $offset ? round($place, 3).'%' : \sprintf('calc(%s%% + %s * %s)', round($place, 3), $offset, $size);
        $limit = \sprintf('calc((%s%s - %s) * 9999)', round(100 / $count / $bars, 3), $unit, $horizontal ? '1lh' : ($longest + 0.5).'ch');
        $from = round($negative ? 100 - $end : $end, 3).'%';

        return ['text' => $text] + ($horizontal ? [
            'style' => \sprintf('top: %s; %s: %s; max-height: %s', $middle, $negative ? 'inset-inline-end' : 'inset-inline-start', $from, $limit),
            'className' => '-translate-y-1/2 px-1',
        ] : [
            'style' => \sprintf('inset-inline-start: %s; %s: %s; max-width: %s', $middle, $negative ? 'top' : 'bottom', $from, $limit),
            'className' => '-translate-x-1/2 py-1 [&:dir(rtl)]:translate-x-1/2',
        ]);
    }
}
