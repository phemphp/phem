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
 * The shapes of a radar Chart, in a box of 100 by 100. Each category has a corner, clockwise from the
 * top, and the axis of the numbers goes from the center to the edge.
 */
final readonly class ChartRadar implements ChartShape
{
    private int $count;

    public function __construct(public ChartPlot $plot)
    {
        if (array_any($plot->series, static fn (ChartSeries $one): bool => null !== $one->stack)) {
            throw new \LogicException('A radar has no stack: each series starts at the center.');
        }

        $this->count = \count($plot->rows->categories);
    }

    public function axis(): string
    {
        return 'angle';
    }

    /** The highest point of a category. It is never at the center: the place gives the angle of the row. */
    public function anchor(int $row): array
    {
        return ChartCircle::point($this->turn($row), max(1.0, $this->plot->top($row) / 2));
    }

    public function point(int $series, int $row): ?array
    {
        $end = $this->plot->end($series, $row);

        return null === $end ? null : ChartCircle::point($this->turn($row), $end / 2);
    }

    /** The direction of a category, from 0 to 1. */
    public function turn(int $row): float
    {
        return $row / $this->count;
    }

    /**
     * The line of a series and its area, as the data of an SVG path. An empty value opens the shape: the
     * area then goes to the center.
     *
     * @return array{line: string, area: string}
     */
    public function paths(int $series): array
    {
        $line = $area = '';
        $isClosed = !\in_array(null, $this->plot->rows->values[$series], true);

        foreach ($this->runs($series) as $rows) {
            $path = '';

            foreach ($rows as $row) {
                $path .= ChartCircle::move($this->turn($row), $this->radius($series, $row), '' === $path ? 'M' : 'L');
            }

            $line .= $path.($isClosed ? 'Z' : '');
            $area .= $path.($isClosed ? '' : ChartCurve::command('L', ChartCircle::RADIUS, ChartCircle::RADIUS)).'Z';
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
        return array_merge(...array_filter($this->runs($series), static fn (array $run): bool => 1 === \count($run)));
    }

    /**
     * The lines of the axis of the numbers, around the center, and a line to each corner.
     *
     * @return list<array{path: string, isZero: bool}>
     */
    public function grid(ChartGridShape $shape): array
    {
        $scale = $this->plot->scale;
        $rows = array_keys($this->plot->rows->categories);
        $lines = [];

        foreach ($scale->ticks() as $tick) {
            $radius = $scale->position($tick) / 2;

            if ($radius < 1e-6) {
                continue;
            }

            // One or two corners make no polygon.
            $path = ChartGridShape::Circle === $shape || $this->count < 3
                ? ChartCircle::ring(0, 1, $radius)
                : implode('', array_map(fn (int $row): string => ChartCircle::move($this->turn($row), $radius, 0 === $row ? 'M' : 'L'), $rows)).'Z';

            $lines[] = ['path' => $path, 'isZero' => 0.0 === $tick];
        }

        foreach ($rows as $row) {
            $lines[] = ['path' => ChartCircle::spoke($this->turn($row)), 'isZero' => false];
        }

        return $lines;
    }

    /** A value out of the axis stays on its end: past the center, it would be on the other side. */
    private function radius(int $series, int $row): float
    {
        return $this->plot->scale->clamped($this->plot->rows->values[$series][$row] ?? 0.0) / 2;
    }

    /**
     * The rows with a value, cut at each empty value. The last row is a neighbor of the first one.
     *
     * @return list<non-empty-list<int>>
     */
    private function runs(int $series): array
    {
        $values = $this->plot->rows->values[$series];
        $first = array_search(null, $values, true);
        $runs = [];
        $run = [];

        // The first run starts after an empty value.
        for ($i = 0; $i < $this->count; ++$i) {
            $row = ($i + (int) $first) % $this->count;

            if (null !== $values[$row]) {
                $run[] = $row;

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
}
