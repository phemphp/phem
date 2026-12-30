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

use Phem\BrowserEventDispatcher;
use Phem\Event;
use Symfony\Component\HttpFoundation\Request;

/**
 * What an event gives to the EventRenderer: the tree of the page, and what the browser sent.
 *
 * @internal
 */
final class EventInput
{
    /**
     * @param BrowserEventDispatcher  $dispatcher it gets only the browser events of the handlers
     * @param \Closure(): Event       $event      makes the event that the handlers get
     * @param list<string>            $handlers   the handler ids: none for an event with only bound values or a refresh
     * @param array<array-key, mixed> $bound      the bound values: "<fiber>.<property>" => value
     * @param list<string>            $stale      the ids of the stale fibers (see Tree::markStale())
     * @param Request|null            $request    the request that the handlers get
     * @param bool                    $full       render the full page after the handlers, also the document around the root element (a hot refresh, see Phem\HotReload\HotRefresh)
     */
    public function __construct(
        public readonly Tree $tree,
        public readonly BrowserEventDispatcher $dispatcher,
        public readonly \Closure $event,
        public readonly array $handlers = [],
        public readonly array $bound = [],
        public readonly array $stale = [],
        public readonly ?Request $request = null,
        public readonly bool $full = false,
    ) {
    }

    /**
     * The input of a round of listeners (see Phem\Listener\ListenerRounds): the event on the tree
     * of the round. The browser sent nothing for it.
     */
    public function onTree(Tree $tree): self
    {
        return new self($tree, $this->dispatcher, $this->event, request: $this->request);
    }
}
