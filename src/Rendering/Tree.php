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

use Phem\Listener\ListenerIndex;
use Phem\State\TreeShape;

/**
 * The fibers of one page for one request. A Tree starts from the state of all fibers and the
 * shape of the last render, which the browser keeps.
 */
final class Tree
{
    public int $pass = 0;
    /**
     * The fiber of the `<Root>` of the last pass (see Phem\Root).
     */
    public ?Fiber $rootFiber = null;
    /**
     * The tags of the `<Head>` tags of the tree (see Phem\Head).
     */
    public readonly HeadTags $head;

    /**
     * @var array<string, Fiber>
     */
    private array $fibers = [];
    private int $rootIndex = 0;
    /**
     * @var list<Fiber>
     */
    private array $stack = [];
    /**
     * The handlers and the bound properties of the pass are in a list for each fiber, so forget()
     * does not read the ones of the other fibers.
     *
     * @var array<string, array<string, \Closure>> fiber id => handler id => the handler
     */
    private array $handlers = [];
    /**
     * @var array<string, array<string, int>> fiber id => handler id => the number of handlers with this id
     */
    private array $handlerCounts = [];
    /**
     * @var array<string, array<string, string>> fiber id => handler id => the id of the fiber whose markup has the handler
     */
    private array $handlerOwners = [];
    /**
     * @var array<string, array<string, true>> fiber id => the ids of the handlers that no event can call
     */
    private array $offHandlers = [];
    /**
     * @var array<string, array<string, array{string, string, list<int|string>}>> fiber id => key => [fiber id, property, path]
     */
    private array $binds = [];
    private ?string $rootToken = null;
    /**
     * @var array<string, true> the stale fibers (see markStale())
     */
    private array $stale = [];
    /**
     * @var list<Fiber> the `<Suspense>` boundaries that wait for the stream of the page (see defer())
     */
    private array $deferred = [];
    /**
     * @var array<string, true> the ids of all the boundaries that defer() got
     */
    private array $deferredIds = [];
    /**
     * The tree rendered a persistent component (see PersistentLayout).
     */
    public bool $persistent = false;

    /**
     * @param string                              $page      the page component, or '' for a tree without a page
     * @param array<string, array<string, mixed>> $state     fiber id => state that the browser sent back
     * @param array<string, mixed>                $props     the props of the page: its #[Path] route values (an entity for an entity prop)
     * @param array<string, mixed>                $values    the route values of the #[Path] props, as the route gives them
     * @param array<array-key, mixed>             $query     the query string of the page request, for the #[Url] properties
     * @param TreeShape                           $shape     the shape of the last render, in the browser
     * @param bool                                $detached  a tree outside a page, for the markup of a push (see Renderer::detached())
     * @param SuspenseLoad                        $suspense  how the `<Suspense>` boundaries that show their fallback load
     * @param list<FeedItem>                      $feedItems the items of the feeds that the browser sent (see FeedBinder)
     * @param string                              $idScope   what makes the stable ids of a tree outside a page unique in the document (see StableIds)
     * @param array<string, array<string, mixed>> $persisted identity => the state of a persistent component that the browser sent with a visit (see Phem\State\PersistedState)
     * @param string|null                         $streams   the id of the component whose handler streams the markup of a detached tree: its `phem:stream` elements belong to it
     * @param ListenerIndex                       $listeners the components with #[On] of the last render, in the browser
     */
    public function __construct(
        public readonly string $page = '',
        private array $state = [],
        public readonly array $props = [],
        public readonly array $values = [],
        public readonly array $query = [],
        public readonly TreeShape $shape = new TreeShape(),
        public readonly bool $detached = false,
        public readonly SuspenseLoad $suspense = SuspenseLoad::Event,
        private readonly array $feedItems = [],
        public readonly string $idScope = '',
        private array $persisted = [],
        public readonly ListenerIndex $listeners = new ListenerIndex(),
        public readonly ?string $streams = null,
    ) {
        $this->head = new HeadTags();
    }

    /**
     * Breaks the links between the fibers. A fiber and its parent point to each other, so with no
     * break only the cycle collector of PHP frees the fibers of a request.
     */
    public function __destruct()
    {
        foreach ($this->fibers as $fiber) {
            $fiber->parent = null;
            $fiber->children = [];
        }
    }

    /**
     * Puts a `<Suspense>` boundary in the queue of the stream of the page (see SuspenseStream). A
     * boundary goes in the queue one time only.
     */
    public function defer(Fiber $fiber): void
    {
        if (isset($this->deferredIds[$fiber->id])) {
            return;
        }

        $this->deferredIds[$fiber->id] = true;
        $this->deferred[] = $fiber;
    }

    /**
     * The next boundary in the queue of the stream that is still in the page, or null.
     */
    public function nextDeferred(): ?Fiber
    {
        while (null !== $fiber = array_shift($this->deferred)) {
            if ($this->inPage($fiber)) {
                return $fiber;
            }
        }

        return null;
    }

    /**
     * Whether boundaries wait for the stream of the page.
     */
    public function hasDeferred(): bool
    {
        return [] !== $this->deferred;
    }

    /**
     * Marks fibers as stale: a push changed their element in the browser (see
     * Phem\Stream\Streams). A stale fiber renders with its full subtree, and its HTML goes to the
     * browser also when its hash did not change.
     */
    public function markStale(string ...$ids): void
    {
        $this->stale += array_fill_keys($ids, true);
    }

    public function isStale(string $id): bool
    {
        return isset($this->stale[$id]);
    }

    /**
     * Whether a fiber or one of its ancestors is stale (see markStale()).
     */
    public function refreshes(Fiber $fiber): bool
    {
        if ([] === $this->stale) {
            return false;
        }

        for ($f = $fiber; null !== $f; $f = $f->parent) {
            if (isset($this->stale[$f->id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Starts a render pass.
     */
    public function begin(): void
    {
        ++$this->pass;
        $this->rootIndex = 0;
        $this->rootFiber = null;
        $this->handlers = [];
        $this->handlerCounts = [];
        $this->handlerOwners = [];
        $this->offHandlers = [];
        $this->binds = [];
    }

    /**
     * The fiber with this id. A new fiber starts from the state and the feed items that the browser
     * sent back.
     *
     * @param \Closure(?array<string, mixed>): Fiber $create makes the fiber from its restored state
     */
    public function fiber(string $id, \Closure $create): Fiber
    {
        if (isset($this->fibers[$id])) {
            return $this->fibers[$id];
        }

        $fiber = $create($this->state[$id] ?? null);
        if ([] !== $this->feedItems) {
            $fiber->feedScope = $this->feedScope($fiber);
            $fiber->feedItems = array_values(array_filter($this->feedItems, static fn (FeedItem $item): bool => $item->fiber === $id));
        }

        return $this->fibers[$id] = $fiber;
    }

    /**
     * The scope of the items of the feed elements of a fiber (see FeedItemToken).
     */
    public function feedScope(Fiber $fiber): string
    {
        return FeedItemToken::eventScope($this->page, $this->values, $fiber->id);
    }

    /**
     * The index of the next component at the root of the tree.
     */
    public function nextRootIndex(): int
    {
        return $this->rootIndex++;
    }

    public function top(): ?Fiber
    {
        return $this->stack[\count($this->stack) - 1] ?? null;
    }

    public function push(Fiber $fiber): void
    {
        $this->stack[] = $fiber;
    }

    public function pop(): void
    {
        array_pop($this->stack);
    }

    /**
     * Registers an event handler of the current fiber. Its id is stable between requests: the
     * fiber and the fingerprint of the handler (see HandlerFingerprint), not its position. With
     * `$callable` false, the handler gets its id but no event can call it (see isOff()). The owner
     * is the fiber of the markup, when it is not the current one (see Fiber::$owner).
     */
    public function addHandler(\Closure $handler, string $fingerprint, bool $callable = true, ?Fiber $owner = null): string
    {
        $fiber = $this->top()->id ?? 'x';
        $base = $fiber.'.'.$fingerprint;
        $n = $this->handlerCounts[$fiber][$base] = ($this->handlerCounts[$fiber][$base] ?? 0) + 1;
        $id = 1 === $n ? $base : $base.'~'.$n;

        if ($callable) {
            $this->handlers[$fiber][$id] = $handler;
        } else {
            $this->offHandlers[$fiber][$id] = true;
        }

        if (null !== $owner) {
            $this->handlerOwners[$fiber][$id] = $owner->id;
        }

        return $id;
    }

    /**
     * The id of the fiber whose markup has a handler of the last pass: for a handler in the
     * children of a component, the fiber that wrote them.
     */
    public function handlerOwner(string $id): string
    {
        $fiber = PathScope::fiberOf($id);

        return $this->handlerOwners[$fiber][$id] ?? $fiber;
    }

    /**
     * The scope of a handler for `phem:loading`: the current fiber and the fingerprint of the
     * handler, with no number. It does not register the handler.
     */
    public function handlerScope(string $fingerprint): string
    {
        return ($this->top()->id ?? 'x').'.'.$fingerprint;
    }

    public function handler(string $id): ?\Closure
    {
        return $this->handlers[PathScope::fiberOf($id)][$id] ?? null;
    }

    /**
     * Whether the last pass gave this handler id to a disabled or inert element.
     */
    public function isOff(string $id): bool
    {
        return isset($this->offHandlers[PathScope::fiberOf($id)][$id]);
    }

    /**
     * Registers a bound #[State] property of a fiber (`phem:bind={{ query }}`), the current fiber
     * by default, or a path in it. Its key is "<fiber>.<property>", with a JSON key in brackets
     * for each segment of the path (`<fiber>.rows[3]["name"]`).
     *
     * @param list<int|string> $path
     */
    public function addBind(string $property, ?Fiber $owner = null, array $path = []): string
    {
        $id = ($owner ?? $this->top())->id ?? 'x';
        $key = $id.'.'.$property;

        foreach ($path as $segment) {
            $key .= '['.json_encode($segment, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR).']';
        }

        $this->binds[$id][$key] = [$id, $property, $path];

        return $key;
    }

    /**
     * The fiber id, the property and the path of a key that the last pass binds, or null.
     *
     * @return array{string, string, list<int|string>}|null
     */
    public function bound(string $key): ?array
    {
        return $this->binds[PathScope::fiberOf($key)][$key] ?? null;
    }

    /**
     * The fiber of a component instance. It can be a fiber of an earlier pass.
     */
    public function fiberOf(object $instance): ?Fiber
    {
        // Most often the current fiber, or a fiber above it for markup in a slot. Each fiber has
        // its own instance, so the first match is the fiber.
        for ($i = \count($this->stack) - 1; $i >= 0; --$i) {
            if ($this->stack[$i]->instance === $instance) {
                return $this->stack[$i];
            }
        }

        foreach ($this->fibers as $fiber) {
            if ($fiber->instance === $instance) {
                return $fiber;
            }
        }

        return null;
    }

    /**
     * Removes a fiber and its subtree from the tree, with the handlers and the bound properties
     * of this pass (see Renderer::catching()).
     */
    public function drop(Fiber $fiber): void
    {
        foreach ($fiber->children as $child) {
            $this->drop($child);
        }

        unset($this->fibers[$fiber->id]);
        $this->forget($fiber);

        // As in __destruct(): the tree does not have the fiber any more.
        $fiber->parent = null;
        $fiber->children = [];
    }

    /**
     * Removes the handlers and the bound properties that a fiber registered in this pass, with
     * the ones of its subtree (see Renderer::resume()).
     */
    public function forget(Fiber $fiber): void
    {
        foreach ($fiber->children as $child) {
            $this->forget($child);
        }

        unset(
            $this->handlers[$fiber->id],
            $this->handlerCounts[$fiber->id],
            $this->handlerOwners[$fiber->id],
            $this->offHandlers[$fiber->id],
            $this->binds[$fiber->id],
        );
    }

    public function fiberById(string $id): ?Fiber
    {
        return $this->fibers[$id] ?? null;
    }

    /**
     * The place of the state attributes in the root element: PageRenderer replaces it after the
     * render, when the state is known. It is random, so the data of a page cannot contain it.
     */
    public function rootToken(): string
    {
        return $this->rootToken ??= 'phem-root-'.bin2hex(random_bytes(16));
    }

    /**
     * The state that the browser sent for a fiber.
     *
     * @return array<string, mixed>|null
     */
    public function restored(string $id): ?array
    {
        return $this->state[$id] ?? null;
    }

    /**
     * The next pass goes on with another state of the page (see LoadJoiner). The fibers with a
     * component instance keep it: the caller changes its state.
     *
     * @param array<string, array<string, mixed>> $state fiber id => state
     */
    public function moveTo(array $state): void
    {
        $this->state = $state;

        foreach ($this->fibers as $id => $fiber) {
            if (null === $fiber->instance) {
                $fiber->restoreFrom($state[$id] ?? null);
            }
        }
    }

    /**
     * The state that the browser sent for a persistent component, one time only: only the first
     * fiber of the identity gets it.
     *
     * @return array<string, mixed>|null
     */
    public function takePersisted(string $identity): ?array
    {
        $state = $this->persisted[$identity] ?? null;
        unset($this->persisted[$identity]);

        return $state;
    }

    /**
     * @return list<Fiber> the fibers that rendered in the last pass (not the kept ones)
     */
    public function rendered(): array
    {
        return array_values(array_filter($this->fibers, fn (Fiber $f): bool => $f->pass === $this->pass && !$f->kept));
    }

    /**
     * The fibers of the page after the last pass, from the page down, in their order: fiber id =>
     * [the parent id, the fiber when it rendered in the last pass].
     *
     * @return array<string, array{0: string|null, 1: Fiber|null}>
     */
    public function page(): array
    {
        $out = [];
        $roots = array_filter($this->rendered(), static fn (Fiber $f): bool => null === $f->parent);

        if ([] === $roots && null !== $root = $this->shape->root()) {
            $this->collect($root, null, $out);
        }

        foreach ($roots as $fiber) {
            $this->collect($fiber->id, null, $out);
        }

        return $out;
    }

    /**
     * The fibers to update after an event: the fibers that rendered in the last pass and whose own
     * HTML is not the HTML of the last render (see TreeShape), and the stale fibers, with no such
     * ancestor.
     *
     * @return list<Fiber>
     */
    public function changedFibers(): array
    {
        $changed = [];
        foreach ($this->rendered() as $f) {
            // A fiber that the shape does not know compares with the pass before.
            $before = $this->shape->hashOf($f->id) ?? (isset($f->ownHtml[$this->pass - 1]) ? TreeShape::hash($f->ownHtml[$this->pass - 1]) : null);
            if (!$f->holdsRoot && ($this->sendsStale($f) || TreeShape::hash($f->ownHtml[$this->pass] ?? '') !== $before)) {
                $changed[$f->id] = $f;
            }
        }

        return Fiber::outermost($changed);
    }

    /**
     * The missing fibers (see TreeShape::withMissing()) after the browser gets the HTML of this tree,
     * for the next round of the event (see Phem\Listener\ListenerRounds). A child that its parent
     * does not print is in the list, also when another component prints it: that depends on HTML
     * that only the browser has.
     *
     * @return list<string> fiber ids
     */
    public function missing(): array
    {
        $missing = $this->shape->missing;
        foreach ($this->fibers as $fiber) {
            // The last HTML of the fiber in this round. Its children are the ones of that render.
            if (false === $own = end($fiber->ownHtml)) {
                continue;
            }

            $printed = OwnHtml::ids($own);
            foreach ($fiber->children as $child) {
                if (isset($printed[$child->id])) {
                    unset($missing[$child->id]);
                } else {
                    $missing[$child->id] = true;
                }
            }
        }

        return array_keys($missing);
    }

    /**
     * Whether the HTML of a fiber goes to the browser because it is stale. A stale component around
     * the root element (the page) has no element of its own in the browser: its content is in the
     * fiber of the root.
     */
    private function sendsStale(Fiber $fiber): bool
    {
        return isset($this->stale[$fiber->id]) || ($fiber === $this->rootFiber && $this->refreshes($fiber));
    }

    /**
     * Whether a fiber rendered in this pass, under the fibers of this pass up to the page.
     */
    private function inPage(Fiber $fiber): bool
    {
        for ($f = $fiber; null !== $f->parent; $f = $f->parent) {
            if ($f->pass !== $this->pass || !\in_array($f, $f->parent->children, true)) {
                return false;
            }
        }

        return $f->pass === $this->pass;
    }

    /**
     * @param array<string, array{0: string|null, 1: Fiber|null}> $out
     */
    private function collect(string $id, ?string $parent, array &$out): void
    {
        $fiber = $this->fibers[$id] ?? null;
        if (null !== $fiber && $fiber->pass === $this->pass && !$fiber->kept) {
            $out[$id] = [$parent, $fiber];
            foreach ($fiber->children as $child) {
                $this->collect($child->id, $id, $out);
            }

            return;
        }

        $out[$id] = [$parent, null];
        foreach ($this->shape->childrenOf($id) as $child) {
            $this->collect($child, $id, $out);
        }
    }
}
