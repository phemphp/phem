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

use Phem\Attribute\Prop;

/**
 * The `<ErrorBoundary>` tag: when the render of the children throws, the fallback
 * (`<ErrorBoundary.fallback>`) shows in place of the children, and only for this boundary. The
 * boundary catches the exceptions of the render only: an exception in an event handler fails
 * the event.
 */
final class ErrorBoundary
{
    #[Prop]
    public ?Html $children = null;
    /**
     * What shows when the render of the children throws.
     */
    #[Prop]
    public ?Html $fallback = null;
}
