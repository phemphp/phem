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

/** The slices of a pie Chart, in a box of 100 by 100. */
final readonly class ChartPie implements ChartShape
{
    /** @var list<float> The share of each row, from 0 to 1. */
    public array $shares;

    /** The radius of the hole in the middle. */
    private float $hole;

    /**
     * @param list<float|null> $values
     * @param float            $hole   the size of the hole in the middle, in percent of the pie
     */
    public function __construct(array $values, float $hole = 0)
    {
        $this->hole = ChartCircle::hole($hole);

        if (array_any($values, static fn (?float $value): bool => null !== $value && $value < 0)) {
            throw new \InvalidArgumentException('A pie has no negative value: use bars.');
        }

        $total = array_sum($values);
        $this->shares = array_map(static fn (?float $value): float => $total > 0 ? ($value ?? 0) / $total : 0.0, $values);
    }

    public function axis(): string
    {
        return 'none';
    }

    /** The middle of a slice. */
    public function anchor(int $row): array
    {
        [$from, $to] = $this->turn($row);

        // In a pie with no hole, a slice is larger near its edge.
        return ChartCircle::point(($from + $to) / 2, 0 < $this->hole ? (ChartCircle::RADIUS + $this->hole) / 2 : ChartCircle::RADIUS * 0.65);
    }

    public function point(int $series, int $row): ?array
    {
        return null;
    }

    /** The data of the SVG path of a slice. A row with no value has none. */
    public function path(int $row): string
    {
        return ChartCircle::ring(...[...$this->turn($row), ChartCircle::RADIUS, $this->hole]);
    }

    /** @return array{float, float} The start and the end of a slice, from 0 to 1, clockwise from the top. */
    private function turn(int $row): array
    {
        $from = array_sum(\array_slice($this->shares, 0, $row));

        return [$from, $from + $this->shares[$row]];
    }
}
