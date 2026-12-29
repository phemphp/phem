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
 * it has the tree of each round after the first one.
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
     * @param list<Tree>       $rounds     the trees of the rounds of listeners, in their order
     * @param list<ThenCall>   $calls      the methods that run after the event (see Phem\Reply::then())
     * @param bool             $async      whether an #[Async] handler ran: the page did not render again
     * @param bool             $dropped    whether the page does not have the component of a call, or the boundary of a load, any more
     * @param list<HeardEvent> $heard      the events that the handlers and the listeners dispatched
     */
    private function __construct(
        public readonly bool $reload = false,
        public readonly ?RedirectResponse $redirect = null,
        public readonly array $warnings = [],
        public readonly bool $clearFiles = false,
        public readonly ?string $html = null,
        public readonly ?StaleState $stale = null,
        public readonly array $rounds = [],
        public readonly array $calls = [],
        public readonly bool $async = false,
        public readonly bool $dropped = false,
        public readonly array $heard = [],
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
    public static function rendered(bool $clearFiles = false, ?string $html = null, array $calls = []): self
    {
        return new self(clearFiles: $clearFiles, html: $html, calls: $calls);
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
     * event, a render adds the tree of the round.
     */
    public function then(Tree $tree, self $next): self
    {
        if ($next->reload || null !== $next->redirect) {
            return $next;
        }

        return new self(clearFiles: $this->clearFiles || $next->clearFiles, html: $next->html ?? $this->html, rounds: [...$this->rounds, $tree], calls: [...$this->calls, ...$next->calls]);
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

        return new self($this->reload, $this->redirect, $this->warnings, $this->clearFiles, $this->html, $this->stale, $this->rounds, $this->calls, $this->async, $this->dropped, $heard);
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

        return new self($this->reload, $this->redirect, $warnings, $this->clearFiles, $this->html, $this->stale, $this->rounds, $this->calls, $this->async, $this->dropped, $this->heard);
    }

    /**
     * The tree of the event and the trees of its rounds of listeners: each one has the morphs of
     * its round (see Tree::changedFibers()).
     *
     * @return non-empty-list<Tree>
     */
    public function trees(Tree $first): array
    {
        return [$first, ...$this->rounds];
    }

    /**
     * The tree of the page at the end of the event: its state goes to the browser.
     */
    public function last(Tree $first): Tree
    {
        return $this->rounds[\count($this->rounds) - 1] ?? $first;
    }
}
