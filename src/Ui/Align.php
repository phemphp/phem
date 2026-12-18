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
 * The alignment of a popup on the other axis of its side, and the place where a slide of a
 * carousel stops in its viewport.
 */
enum Align: string
{
    case Start = 'start';
    case Center = 'center';
    case End = 'end';
}
