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

/** What a click on a day of a Calendar selects. */
enum SelectionMode: string
{
    /** One day: a click on the selected day clears it. */
    case Single = 'single';

    /** A range of days (see DateRange). */
    case Range = 'range';
}
