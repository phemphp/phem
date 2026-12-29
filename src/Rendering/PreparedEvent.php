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

use Phem\Attribute\Async;
use Phem\BrowserEventDispatcher;
use Phem\Event;
use Symfony\Component\HttpFoundation\Request;

/**
 * An event after its first pass, before its handlers (see EventRenderer::prepare()): the
 * controller knows now whether a handler streams its output.
 *
 * @internal
 */
final class PreparedEvent
{
    /**
     * @param array<string, \Closure>              $closures handler id => handler
     * @param list<string>                         $streamed the ids of the handlers with #[Streamed]
     * @param array<string, array<string, mixed>>  $before   the state of each fiber before the handlers
     * @param array<string, array<string, object>> $objects  the objects of the state, to see a change in place (see StateCopies)
     * @param array<string, true>                  $touched  the ids of the fibers with a bound value
     * @param bool                                 $scoped   false when the first pass rendered the full page
     * @param \Closure(): Event                    $event    makes the event that the handlers get
     * @param bool                                 $full     render the full page after the handlers (a hot refresh)
     * @param int                                  $keep     the browser events of the rounds before, which stay (see Phem\Listener\ListenerRounds)
     * @param array<string, Request>               $requests handler id => its own request (the event of a listener)
     * @param bool                                 $headers  whether the response sent its headers before the handlers of an earlier round
     * @param Async|null                           $async    the #[Async] of the handler of the event
     * @param bool                                 $late     whether the first pass ran after a handler changed the data (a round of listeners)
     */
    public function __construct(
        public readonly Tree $tree,
        public readonly array $closures,
        public readonly array $streamed,
        public readonly array $before,
        public readonly array $objects,
        public readonly array $touched,
        public readonly bool $scoped,
        public readonly BrowserEventDispatcher $dispatcher,
        public readonly \Closure $event,
        public readonly ?Request $request,
        public readonly bool $full = false,
        public readonly int $keep = 0,
        public readonly array $requests = [],
        public readonly bool $headers = false,
        public readonly ?Async $async = null,
        public readonly bool $late = false,
    ) {
    }

    /**
     * Whether a handler of the event streams its output: the response sends its headers before
     * the handlers run (see Phem\Http\EventStream).
     */
    public function streams(): bool
    {
        return [] !== $this->streamed;
    }

    /**
     * Whether the response sent its headers before the handlers: a #[Streamed] handler in this
     * round or in the first round.
     */
    public function headersSent(): bool
    {
        return $this->headers || $this->streams();
    }
}
