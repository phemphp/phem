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

namespace Phem;

/**
 * How an `<Image>` changes its size with the screen. It gives the widths of its `srcset` and
 * its `sizes` (see Phem\Image\Srcset).
 */
enum ImageLayout: string
{
    /**
     * The `width` at most, and smaller on a smaller screen.
     */
    case Constrained = 'constrained';

    /**
     * Always the `width`.
     */
    case Fixed = 'fixed';

    /**
     * The full width of the screen.
     */
    case FullWidth = 'full-width';
}
