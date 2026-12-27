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
 * The places of the values of a bar, line or area Chart. A place is a percent of the plot, from the
 * start of its axis, so the browser gives the sizes: the server does not know them.
 */
final readonly class ChartPlot implements ChartShape
{
    public ChartScale $scale;

    /** Whether each category has a band (bars). Else the first and the last category are at the ends. */
    public bool $band;

    public bool $horizontal;

    /** @var list<list<array{float, float}|null>> The start and the end of each value on the axis, by series. */
    private array $spans;

    /** @param list<ChartSeries> $series */
    public function __construct(
        public array $series,
        public ChartRows $rows,
        ChartStack $stack = ChartStack::None,
        Orientation $orientation = Orientation::Vertical,
        ?float $min = null,
        ?float $max = null,
    ) {
        $this->horizontal = Orientation::Horizontal === $orientation;
        $this->band = $this->horizontal || array_any($series, static fn (ChartSeries $one): bool => ChartType::Bar === $one->type);

        if ($this->horizontal && array_any($series, static fn (ChartSeries $one): bool => ChartType::Bar !== $one->type)) {
            throw new \LogicException('A horizontal Chart has only bars.');
        }

        $percent = ChartStack::Percent === $stack;

        if ($percent && array_any($series, static fn (ChartSeries $one): bool => null === $one->stack)) {
            throw new \LogicException('In a Chart with the "percent" stack, each series must be in a stack.');
        }

        $this->spans = $this->spans($percent);
        $ends = array_merge([0.0], ...array_map(static fn (array $spans): array => array_merge(...array_values(array_filter($spans))), $this->spans));
        $integers = !array_any(array_merge(...$rows->values), static fn (?float $value): bool => null !== $value && floor($value) !== $value);

        // The sum of the percents can be a little more than 100.
        [$low, $high] = $percent ? [min($ends) < -1e-6 ? -100.0 : 0.0, max($ends) > 1e-6 || min($ends) >= -1e-6 ? 100.0 : 0.0] : [min($ends), max($ends)];

        $this->scale = ChartScale::of($low, $high, min: $min, max: $max, integers: $integers && !$percent);
    }

    public function axis(): string
    {
        return $this->horizontal ? 'y' : 'x';
    }

    /** The end of the longest bar, or the highest point. */
    public function anchor(int $row): array
    {
        return $this->horizontal ? [$this->top($row), $this->place($row)] : [$this->place($row), 100 - $this->top($row)];
    }

    /** The end of a value. A horizontal bar has no point. */
    public function point(int $series, int $row): ?array
    {
        $end = $this->end($series, $row);

        return null === $end || $this->horizontal ? null : [$this->place($row), 100 - $end];
    }

    /** The place of a category, in percent. */
    public function place(int $row): float
    {
        $count = \count($this->rows->categories);

        return match (true) {
            $this->band => ($row + 0.5) / $count * 100,
            1 === $count => 50.0,
            default => $row / ($count - 1) * 100,
        };
    }

    /** The place of the end of a value from the start of the axis, or null when the axis does not show it. */
    public function end(int $series, int $row): ?float
    {
        $span = $this->spans[$series][$row];

        return null !== $span && $this->scale->contains($span[1]) ? $this->scale->position($span[1]) : null;
    }

    /**
     * The end of the bars or of the points of a category, for its tooltip: the highest one.
     */
    public function top(int $row): float
    {
        $ends = [];

        foreach ($this->spans as $spans) {
            if (null !== $spans[$row]) {
                $ends[] = $this->scale->clamped($spans[$row][1]);
            }
        }

        return [] === $ends ? 0.0 : max($ends);
    }

    /**
     * The bars of a category: a list for each stack, side by side.
     *
     * @return list<list<array{series: int, start: float, size: float, negative: bool, last: bool, total: float}>>
     */
    public function bars(int $row): array
    {
        $stacks = $ends = $totals = [];

        foreach ($this->series as $index => $one) {
            if (ChartType::Bar !== $one->type) {
                continue;
            }

            // A series with no value keeps its place.
            $name = null === $one->stack ? 'series '.$index : 'stack '.$one->stack;
            $stacks[$name] ??= [];

            if (null === $span = $this->spans[$index][$row]) {
                continue;
            }

            [$from, $to] = [$this->scale->clamped($span[0]), $this->scale->clamped($span[1])];

            if ($from === $to) {
                continue;
            }

            // The end of a stack is its last bar, on each side of zero: it has the total of the side.
            $side = $name.($to < $from ? ' -' : ' +');
            $ends[$side] = $index;
            $totals[$side] = ($totals[$side] ?? 0.0) + ($this->rows->values[$index][$row] ?? 0.0);
            $stacks[$name][] = ['series' => $index, 'start' => min($from, $to), 'size' => abs($to - $from), 'negative' => $to < $from, 'side' => $side, 'total' => $totals[$side]];
        }

        return array_values(array_map(static fn (array $bars): array => array_map(static fn (array $bar): array => [
            'series' => $bar['series'],
            'start' => $bar['start'],
            'size' => $bar['size'],
            'negative' => $bar['negative'],
            'last' => $ends[$bar['side']] === $bar['series'],
            'total' => $bar['total'],
        ], $bars), $stacks));
    }

    /**
     * The line of a series and the area below it, as the data of an SVG path in a box of 100 by 100.
     * An empty value cuts the line.
     *
     * @return array{line: string, area: string}
     */
    public function paths(int $series, ChartCurve $curve): array
    {
        $line = $area = '';

        foreach ($this->runs($series) as $run) {
            $rows = array_keys($run);
            $ends = array_map(fn (int $row, array $span): array => [$this->place($row), 100 - $this->scale->position($span[1])], $rows, $run);
            // The start of an area is zero, or the end of the area below it. It stays on the axis.
            $starts = array_reverse(array_map(fn (int $row, array $span): array => [$this->place($row), 100 - $this->scale->clamped($span[0])], $rows, $run));

            $top = ChartCurve::command('M', ...$ends[0]).$curve->path($ends);
            $line .= $top;
            $area .= $top.ChartCurve::command('L', ...$starts[0]).$curve->path($starts).'Z';
        }

        return ['line' => $line, 'area' => $area];
    }

    /**
     * The points of a series with no neighbor: they have no line.
     *
     * @return list<int>
     */
    public function lonePoints(int $series): array
    {
        return array_merge(...array_map(array_keys(...), array_filter($this->runs($series), static fn (array $run): bool => 1 === \count($run))));
    }

    /**
     * The start and the end of the values of a series, by row, cut at each empty value.
     *
     * @return list<non-empty-array<int, array{float, float}>>
     */
    private function runs(int $series): array
    {
        $runs = [];
        $run = [];

        foreach ($this->spans[$series] as $row => $span) {
            if (null !== $span) {
                $run[$row] = $span;

                continue;
            }

            if ([] !== $run) {
                $runs[] = $run;
            }

            $run = [];
        }

        if ([] !== $run) {
            $runs[] = $run;
        }

        return $runs;
    }

    /** @return list<list<array{float, float}|null>> */
    private function spans(bool $percent): array
    {
        $spans = array_fill(0, \count($this->series), []);

        foreach (array_keys($this->rows->categories) as $row) {
            $ends = [];
            $totals = $percent ? $this->totals($row) : [];

            foreach ($this->series as $index => $one) {
                $value = $this->rows->values[$index][$row];

                if (null === $value || null === $one->stack) {
                    $spans[$index][] = null === $value ? null : [0.0, $value];

                    continue;
                }

                if ($percent) {
                    $value = 0.0 === $totals[$one->stack] ? 0.0 : $value / $totals[$one->stack] * 100;
                }

                // The negative values stack below zero.
                $side = $one->stack.($value < 0 ? ' -' : ' +');
                $start = $ends[$side] ?? 0.0;
                $spans[$index][] = [$start, $ends[$side] = $start + $value];
            }
        }

        return $spans;
    }

    /** @return array<string, float> The size of each stack of a row. */
    private function totals(int $row): array
    {
        $totals = [];

        foreach ($this->series as $index => $one) {
            $totals[$one->stack ?? ''] = ($totals[$one->stack ?? ''] ?? 0.0) + abs($this->rows->values[$index][$row] ?? 0.0);
        }

        return $totals;
    }
}
