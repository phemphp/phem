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

use Phem\Event;
use Phem\Handler\HandlerMiddleware;
use Phem\Reply;

/**
 * Hears the events that a handler or a listener dispatches (see HeardEvents), and drops them when
 * it throws. It runs outside the transaction, so a commit that fails drops them too: a component
 * never hears of a change that did not commit.
 */
final class HeardEventsMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly HeardEvents $heard,
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        $mark = $this->heard->mark();
        $this->heard->arm();

        try {
            return $next();
        } catch (\Throwable $e) {
            $this->heard->rollback($mark);

            throw $e;
        } finally {
            $this->heard->disarm();
        }
    }
}
