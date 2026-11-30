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

namespace Phem\Rendering;

/**
 * How a render loads the `<Suspense>` boundaries that show their fallback (see Phem\Suspense).
 *
 * @internal
 */
enum SuspenseLoad
{
    /**
     * The browser loads them with a load event.
     */
    case Event;
    /**
     * The response of the page streams them after the page (see SuspenseStream).
     */
    case Stream;
    /**
     * The children render in the page, with no fallback.
     */
    case Inline;

    /**
     * Whether a boundary that shows its fallback loads in this render.
     */
    public function loadsNow(): bool
    {
        return self::Inline === $this;
    }

    /**
     * Whether the render puts a boundary that shows its fallback in the queue of the stream.
     */
    public function defers(): bool
    {
        return self::Stream === $this;
    }

    /**
     * Whether an exception of the children goes on when the boundary has no error slot.
     */
    public function throws(): bool
    {
        return self::Event === $this;
    }
}
