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

/** How a Chart draws its values. */
enum ChartType: string
{
    case Bar = 'bar';
    case Line = 'line';
    case Area = 'area';
    case Pie = 'pie';
    /** A web: a corner for each category, and a shape for each series. */
    case Radar = 'radar';
    /** A ring for each category: bars that turn around a center. */
    case Radial = 'radial';

    /** Whether the chart is a circle. A circle has the same direction in each language. */
    public function isRound(): bool
    {
        return \in_array($this, [self::Pie, self::Radar, self::Radial], true);
    }

    /** The type of the series of the chart: a radar has areas, and a radial chart has bars. */
    public function ofSeries(): self
    {
        return match ($this) {
            self::Radar => self::Area,
            self::Radial => self::Bar,
            default => $this,
        };
    }
}
