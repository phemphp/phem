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

/** How the series of a Chart stack. */
enum ChartStack: string
{
    /** Each series starts at zero. */
    case None = 'none';
    /** Each series starts at the end of the series before it. */
    case Normal = 'normal';
    /** As `normal`, and each stack fills the chart: the axis shows percents. */
    case Percent = 'percent';
}
