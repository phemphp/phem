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
 * The texts of an axis of a Chart. The server does not know the size of the chart, so the CSS hides the
 * texts that do not fit: first each second one, then three of four, and so on. The first one stays.
 */
final class ChartAxis
{
    /**
     * The texts of the axis of a side: `Horizontal` for the axis below the plot.
     *
     * @param ?list<array<string, mixed>|object> $data the rows, when `$field` has the names
     *
     * @return list<array{text: string, style: string, isNumber: bool}>
     */
    public static function of(ChartPlot $plot, ChartFormat $format, Orientation $side, bool $percent = false, ?array $data = null, ?string $field = null): array
    {
        $isBelow = Orientation::Horizontal === $side;

        $isNumber = $isBelow === $plot->horizontal;

        if ($isNumber) {
            $texts = $format->ticks($plot->scale, $percent);
            $places = array_map($plot->scale->position(...), $plot->scale->ticks());
        } else {
            $names = $plot->rows->categories;
            $texts = null === $field ? $names : array_map(static fn (int $row): string => ChartRows::text(ChartRows::field($data[$row] ?? [], $field)), array_keys($names));
            $places = array_map($plot->place(...), array_keys($names));
        }

        // The numbers of the axis at the start go up, and the names of horizontal bars go down.
        $fromBottom = !$isBelow && !$plot->horizontal;
        $space = \count($places) > 1 ? $places[1] - $places[0] : 100.0;
        $longest = max([0, ...array_map(mb_strwidth(...), $texts)]);
        $atEnds = $isBelow && !($plot->band && !$plot->horizontal);
        $labels = [];

        foreach ($texts as $index => $text) {
            $place = round($fromBottom ? 100 - $places[$index] : $places[$index], 3);

            $labels[] = ['text' => $text, 'isNumber' => $isNumber, 'style' => $isBelow
                ? self::below($place, mb_strwidth($text), $atEnds).self::limit('width', $index, $space, ($longest * ($atEnds ? 1.5 : 1) + 1).'ch')
                : 'top: '.$place.'%'.self::limit('height', $index, $space, '1lh')];
        }

        return $labels;
    }

    /** The place of a text below the plot. A text at an end of the axis stays in the chart. */
    private static function below(float $place, int $width, bool $atEnds): string
    {
        return 'inset-inline-start: '.($atEnds ? \sprintf('clamp(%1$sch, %2$s%%, 100%% - %1$sch)', $width / 2, $place) : $place.'%');
    }

    /**
     * Shows a text only when the text before it, at the same step, leaves enough space. The step of a
     * text is the highest power of two that divides its index: the texts of a step hide together.
     */
    private static function limit(string $side, int $index, float $space, string $needed): string
    {
        return 0 === $index ? '' : \sprintf('; max-%s: calc((%s%% - %s) * 9999)', $side, round(($index & -$index) * $space, 3), $needed);
    }
}
