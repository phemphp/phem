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

namespace Phem\Listener;

use Phem\Rendering\Tree;

/**
 * A round of listeners (see ListenerRounds): the page after the round before, the fibers that
 * listen to its events in the order of the page, and the events in their order.
 *
 * @internal
 */
final class ListenerRound
{
    /**
     * @param list<string>     $fibers
     * @param list<HeardEvent> $heard
     */
    public function __construct(
        public readonly Tree $tree,
        public readonly array $fibers,
        public readonly array $heard,
    ) {
    }
}
