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
}
