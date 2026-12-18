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

/** The title of a month of a Calendar. */
enum CaptionLayout: string
{
    /** The name of the month and the year, as text. */
    case Label = 'label';

    /** A select for the month and a select for the year. */
    case Dropdown = 'dropdown';
}
