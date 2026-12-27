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
 * The rings of a radial Chart, in a box of 100 by 100. The first category is the outer ring. The axis of
 * the numbers goes from the start angle to the end angle, clockwise.
 */
final readonly class ChartRadial implements ChartShape
{
    /** The space between two rings, and between two bars of a ring, for a size of 1. */
    private const float RING_GAP = 0.25;
    private const float BAR_GAP = 0.1;

    /** The space between two bars of a stack: 2 px in a chart of 200 px. */
    private const float STACK_GAP = 1.0;

    /** The radius of the hole in the middle. */
    private float $hole;

    /** The size of a ring. */
    private float $size;

    /**
     * @param float $start the angle of the start of the axis, in degrees, clockwise from the top
     * @param float $end   the angle of its end
     * @param float $hole  the size of the hole in the middle, in percent
     */
    public function __construct(public ChartPlot $plot, private float $start = 0, private float $end = 360, float $hole = 30)
    {
        if ($end <= $start || $end - $start > 360) {
            throw new \InvalidArgumentException(\sprintf('The "endAngle" of a Chart (%s) must be higher than its "startAngle" (%s), by 360 at most.', $end, $start));
        }

        if (array_any($plot->rows->values, static fn (array $values): bool => array_any($values, static fn (?float $value): bool => null !== $value && $value < 0))) {
            throw new \InvalidArgumentException('A radial Chart has no negative value: use bars.');
        }

        $this->hole = ChartCircle::hole($hole);
        $this->size = self::share(ChartCircle::RADIUS - $this->hole, max(1, \count($plot->rows->categories)), self::RING_GAP);
    }

    public function axis(): string
    {
        return 'none';
    }

    /** The middle of the longest bar of a ring. */
    public function anchor(int $row): array
    {
        return ChartCircle::point($this->turn($this->plot->top($row) / 2), $this->middle($row));
    }

    public function point(int $series, int $row): ?array
    {
        return null;
    }

    /** Whether the axis has empty space before its start, for the names of the rings. */
    public function isOpen(): bool
    {
        return $this->end - $this->start <= 270;
    }

    public function startsAtTop(): bool
    {
        return 0.0 === fmod($this->start, 360);
    }

    /** The direction of a place on the axis, in percent, from 0 to 1. */
    public function turn(float $place): float
    {
        return ($this->start + ($this->end - $this->start) * $place / 100) / 360;
    }

    /** The radius of the middle of a ring. */
    public function middle(int $row): float
    {
        return $this->outer($row) - $this->size / 2;
    }

    /** The background of a ring. */
    public function track(int $row): string
    {
        return $this->ring(0, 100, $this->outer($row), $this->size);
    }

    /** A ring with the space around it, so that the pointer is always on a ring. */
    public function band(int $row): string
    {
        $gap = $this->size * self::RING_GAP;

        return $this->ring(0, 100, $this->outer($row) + $gap / 2, $this->size + $gap);
    }

    /**
     * The bars of a ring. The first series, or the first stack, is the outer one.
     *
     * @return list<array{series: int, path: string}>
     */
    public function bars(int $row): array
    {
        $bars = [];

        foreach ($this->places($row) as [$bar, $outer, $size]) {
            $end = $bar['start'] + $bar['size'];

            // A stack has a space between its bars, but a small bar still shows.
            if (!$bar['last']) {
                $gap = self::STACK_GAP / (2 * \M_PI * ($outer - $size / 2)) / ($this->turn(100) - $this->turn(0)) * 100;
                $end = max($end - $gap, $bar['start'] + $bar['size'] * 0.3);
            }

            $bars[] = ['series' => $bar['series'], 'path' => $this->ring($bar['start'], $end, $outer, $size)];
        }

        return $bars;
    }

    /**
     * The end of each bar, or of each stack with its total.
     *
     * @return list<array{total: float, point: array{float, float}}>
     */
    public function ends(int $row): array
    {
        $ends = [];

        foreach ($this->places($row) as [$bar, $outer, $size]) {
            if ($bar['last']) {
                $ends[] = ['total' => $bar['total'], 'point' => ChartCircle::point($this->turn($bar['start'] + $bar['size']), $outer - $size / 2)];
            }
        }

        return $ends;
    }

    /**
     * A line across the rings for each number of the axis.
     *
     * @return list<array{path: string, isZero: bool}>
     */
    public function grid(): array
    {
        return array_map(fn (array $tick): array => ['path' => ChartCircle::spoke($tick['turn'], $this->hole), 'isZero' => 0.0 === $tick['value']], $this->ticks());
    }

    /**
     * The numbers of the axis with their direction. In a full turn, the end is at the place of the start:
     * it does not show.
     *
     * @return list<array{value: float, turn: float}>
     */
    public function ticks(): array
    {
        $ticks = [];

        foreach ($this->plot->scale->ticks() as $value) {
            $place = $this->plot->scale->position($value);

            if ($place > 100 - 1e-6 && $this->end - $this->start > 360 - 1e-6) {
                continue;
            }

            $ticks[] = ['value' => $value, 'turn' => $this->turn($place)];
        }

        return $ticks;
    }

    private function outer(int $row): float
    {
        return ChartCircle::RADIUS - $row * $this->size * (1 + self::RING_GAP);
    }

    /**
     * The bars of a ring, each with its outer radius and its size.
     *
     * @return list<array{array{series: int, start: float, size: float, negative: bool, last: bool, total: float}, float, float}>
     */
    private function places(int $row): array
    {
        $stacks = $this->plot->bars($row);
        $size = self::share($this->size, max(1, \count($stacks)), self::BAR_GAP);
        $places = [];

        foreach ($stacks as $index => $bars) {
            foreach ($bars as $bar) {
                $places[] = [$bar, $this->outer($row) - $index * $size * (1 + self::BAR_GAP), $size];
            }
        }

        return $places;
    }

    private function ring(float $from, float $to, float $outer, float $size): string
    {
        return ChartCircle::ring($this->turn($from), $this->turn($to), $outer, max(0.0, $outer - $size));
    }

    /** The size of each of `$count` parts of a space, with a gap between them. */
    private static function share(float $space, int $count, float $gap): float
    {
        return $space / ($count + $gap * ($count - 1));
    }
}
