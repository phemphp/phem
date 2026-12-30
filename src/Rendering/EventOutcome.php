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

use Phem\Async\ThenCall;
use Phem\Listener\HeardEvent;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The end of an event (see EventRenderer): the page must load again, the handler redirects,
 * or the tree rendered again. After the rounds of listeners (see Phem\Listener\ListenerRounds),
 * it has the tree of each round too.
 *
 * @internal
 */
final class EventOutcome
{
    /**
     * @param list<string>     $warnings   the warnings of the dev-mode checks (see SkippedRenderCheck and Phem\Async\SlowHandlerCheck)
     * @param bool             $clearFiles whether a handler took the files of the form
     * @param string|null      $html       the HTML of the page, after a render of the full page
     * @param StaleState|null  $stale      the state that does not fit its class, for a reload
     * @param list<Tree>       $trees      the tree of the event, then the trees of its rounds of listeners. None when the page did not render
     * @param list<ThenCall>   $calls      the methods that run after the event (see Phem\Reply::then())
     * @param bool             $async      whether an #[Async] handler ran: the page did not render again
     * @param bool             $dropped    whether the page does not have the component of a call, or the boundary of a load, any more
     * @param list<HeardEvent> $heard      the events that the handlers and the listeners dispatched
     */
    private function __construct(
        public private(set) bool $reload = false,
        public private(set) ?RedirectResponse $redirect = null,
        public private(set) array $warnings = [],
        public private(set) bool $clearFiles = false,
        public private(set) ?string $html = null,
        public private(set) ?StaleState $stale = null,
        private array $trees = [],
        public private(set) array $calls = [],
        public private(set) bool $async = false,
        public private(set) bool $dropped = false,
        public private(set) array $heard = [],
    ) {
    }

    /**
     * The handler is not in the page any more (for example after a deploy).
     */
    public static function reload(?StaleState $stale = null): self
    {
        return new self(reload: true, stale: $stale);
    }

    /**
     * The handler returned a RedirectResponse: the page does not render again.
     */
    public static function redirect(RedirectResponse $response): self
    {
        return new self(redirect: $response);
    }

    /**
     * @param string|null    $html  the HTML of the page, after a render of the full page
     * @param list<ThenCall> $calls
     */
    public static function rendered(Tree $tree, bool $clearFiles = false, ?string $html = null, array $calls = []): self
    {
        return new self(clearFiles: $clearFiles, html: $html, trees: [$tree], calls: $calls);
    }

    /**
     * An #[Async] handler ran (see AsyncRunner).
     *
     * @param list<ThenCall> $calls
     */
    public static function async(array $calls): self
    {
        return new self(calls: $calls, async: true);
    }

    /**
     * The component of a call of Phem\Reply::then() is not in the page any more: the method does
     * not run.
     */
    public static function dropped(): self
    {
        return new self(dropped: true);
    }

    /**
     * The outcome after one more round of listeners: a reload or a redirect of the round ends the
     * event, a render adds its tree.
     */
    public function then(self $next): self
    {
        if ($next->reload || null !== $next->redirect) {
            return $next;
        }

        $outcome = clone $this;
        $outcome->clearFiles = $this->clearFiles || $next->clearFiles;
        $outcome->html = $next->html ?? $this->html;
        $outcome->trees = [...$this->trees, ...$next->trees];
        $outcome->calls = [...$this->calls, ...$next->calls];

        return $outcome;
    }

    /**
     * The outcome with the events that the handlers and the listeners dispatched.
     *
     * @param list<HeardEvent> $heard
     */
    public function withHeard(array $heard): self
    {
        if ([] === $heard) {
            return $this;
        }

        $outcome = clone $this;
        $outcome->heard = $heard;

        return $outcome;
    }

    /**
     * The outcome with the warnings of the dev-mode checks, which end last (see SkippedRenderCheck).
     *
     * @param list<string> $warnings
     */
    public function withWarnings(array $warnings): self
    {
        if ([] === $warnings) {
            return $this;
        }

        $outcome = clone $this;
        $outcome->warnings = $warnings;

        return $outcome;
    }

    /**
     * The tree of the event and the trees of its rounds of listeners: each one has the morphs of
     * its round (see Tree::changedFibers()).
     *
     * @return non-empty-list<Tree>
     *
     * @throws \LogicException when the page did not render
     */
    public function trees(): array
    {
        return [] !== $this->trees ? $this->trees : throw new \LogicException('An event that did not render the page has no tree.');
    }

    /**
     * The tree of the event, before its rounds of listeners.
     */
    public function first(): Tree
    {
        return $this->trees()[0];
    }

    /**
     * The tree of the page at the end of the event: its state goes to the browser.
     */
    public function last(): Tree
    {
        $trees = $this->trees();

        return $trees[\count($trees) - 1];
    }
}
