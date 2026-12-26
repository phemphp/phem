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
final readonly class ChartPie
{
    private const float RADIUS = 50.0;

    /** @var list<float> The share of each row, from 0 to 1. */
    public array $shares;

    /**
     * @param list<float|null> $values
     * @param float            $hole   the size of the hole in the middle, in percent of the pie
     */
    public function __construct(array $values, private float $hole = 0)
    {
        if ($hole < 0 || $hole >= 100) {
            throw new \InvalidArgumentException(\sprintf('The "innerRadius" of a Chart must be from 0 to 99, %s given.', $hole));
        }

        if (array_any($values, static fn (?float $value): bool => null !== $value && $value < 0)) {
            throw new \InvalidArgumentException('A pie has no negative value: use bars.');
        }

        $total = array_sum($values);
        $this->shares = array_map(static fn (?float $value): float => $total > 0 ? ($value ?? 0) / $total : 0.0, $values);
    }

    /** The data of the SVG path of a slice. A row with no value has none. */
    public function path(int $row): string
    {
        [$from, $to] = $this->turn($row);

        if ($to <= $from) {
            return '';
        }

        // An arc cannot make a full turn: two arcs do.
        $half = ($from + $to) / 2;
        $path = $this->move($from, self::RADIUS).$this->arc($half, self::RADIUS).$this->arc($to, self::RADIUS);
        $inner = self::RADIUS * $this->hole / 100;
        $isFull = $this->shares[$row] > 1 - 1e-9;

        if ($inner > 0) {
            $path .= $this->move($to, $inner, $isFull ? 'M' : 'L').$this->arc($half, $inner, false).$this->arc($from, $inner, false);
        } elseif (!$isFull) {
            $path .= ChartCurve::command('L', self::RADIUS, self::RADIUS);
        }

        return $path.'Z';
    }

    /**
     * The middle of a slice.
     *
     * @return array{float, float}
     */
    public function center(int $row): array
    {
        [$from, $to] = $this->turn($row);

        // In a pie with no hole, a slice is larger near its edge.
        return $this->point(($from + $to) / 2, self::RADIUS * (0 < $this->hole ? (100 + $this->hole) / 200 : 0.65));
    }

    /** @return array{float, float} The start and the end of a slice, from 0 to 1, clockwise from the top. */
    private function turn(int $row): array
    {
        $from = array_sum(\array_slice($this->shares, 0, $row));

        return [$from, $from + $this->shares[$row]];
    }

    private function move(float $turn, float $radius, string $command = 'M'): string
    {
        return ChartCurve::command($command, ...$this->point($turn, $radius));
    }

    /** An arc of a half of the slice: it is never more than a half turn. */
    private function arc(float $to, float $radius, bool $clockwise = true): string
    {
        return ChartCurve::command('A', $radius, $radius, 0, 0, $clockwise ? 1 : 0, ...$this->point($to, $radius));
    }

    /** @return array{float, float} */
    private function point(float $turn, float $radius): array
    {
        return [round(50 + $radius * sin($turn * 2 * \M_PI), 3), round(50 - $radius * cos($turn * 2 * \M_PI), 3)];
    }
}
