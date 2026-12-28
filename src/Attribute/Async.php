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

namespace Phem\Attribute;

/**
 * Runs a slow event handler with no wait in the page: the other events of the page go to the
 * server and answer while it runs. The handler works on the state that the page had at the event,
 * and it cannot change it: another event can change the state before the handler ends. It gives
 * its result to a method of a component with `$reply->then($this->show(...), $result)`, which
 * runs after it as a normal handler, on the state that the page has then (see Phem\Reply::then()).
 * With #[Streamed], its output shows while it runs.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class Async
{
    /**
     * @param int $timeout the seconds that the handler can run, or that a #[Streamed] handler can run with
     *                     no output, 0 for no limit: the browser stops the request after it, and PHP stops
     *                     the script when `max_execution_time` is lower
     */
    public function __construct(
        public readonly int $timeout = 120,
    ) {
        if ($timeout < 0) {
            throw new \InvalidArgumentException(\sprintf('The timeout of #[Async] is a number of seconds, or 0 for no limit: %d given.', $timeout));
        }
    }
}
