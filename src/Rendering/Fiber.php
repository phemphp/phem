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

use Phem\Stream\BroadcastKeys;
use Twig\Markup;
use Twig\Template;

/**
 * One component instance in the render tree. The id comes from the position in the tree, so it
 * is the same in each request.
 *
 * @internal
 */
final class Fiber
{
    /**
     * The format of the placeholder of a fiber that the browser keeps: the phem controller keeps
     * the element of the browser for it. A `<template>` is valid in each parent, also in a
     * `<table>` and a `<select>`.
     */
    public const KEPT = '<template data-phem-keep="%s"></template>';

    public private(set) ?Fiber $parent = null;
    /**
     * The fiber whose render() gave the props and the slots: the parent, or for a fiber in a
     * slot, the owner of the fiber of the slot. Null for a fiber in the template of the page.
     */
    public private(set) ?Fiber $owner = null;
    /**
     * The depth of the `<Head>` tags of its markup (see Renderer::head()).
     */
    public private(set) int $depth = 0;

    /**
     * @var array<string, mixed>
     */
    public private(set) array $props = [];
    public private(set) ?Template $slots = null;
    /**
     * @var array<string, mixed>
     */
    public private(set) array $caller = [];

    /**
     * The component object of a class component. It lives for the whole request.
     */
    public private(set) ?object $instance = null;

    /**
     * @var list<Fiber>
     */
    public private(set) array $children = [];
    /**
     * @var array<string, int>
     */
    private array $childIndexes = [];

    public private(set) int $pass = 0;
    /**
     * The fiber did not render in this pass (see RenderScope): the browser keeps its HTML.
     */
    public private(set) bool $kept = false;
    /**
     * The fiber renders the `<Root>` of the page in this pass: it has no fiber id and the events
     * do not update it.
     */
    public private(set) bool $holdsRoot = false;
    /**
     * The fiber or an ancestor is stale (see Tree::markStale()): it renders in this pass.
     */
    public private(set) bool $refreshed = false;
    /**
     * The contexts that the fiber read in this pass: type => the id of the provider fiber.
     *
     * @var array<class-string, string>
     */
    public private(set) array $contexts = [];
    /**
     * The contexts that the fiber provided in the pass `$providedPass`: type => value.
     *
     * @var array<class-string, mixed>
     */
    public private(set) array $provided = [];
    private int $providedPass = 0;
    /**
     * The fiber provides a context that changed in this pass: its consumers render.
     */
    public private(set) bool $changesContext = false;
    /**
     * The fiber rendered in the second pass of an event only because a context above it changed.
     */
    public private(set) bool $propagated = false;
    /**
     * The keys of a component with #[Broadcast] (see Phem\Stream\BroadcastKeys).
     *
     * @var list<string>
     */
    public private(set) array $broadcast = [];
    /**
     * The HTML of the last render.
     */
    public private(set) string $html = '';
    /**
     * The end of the attributes of the root element of `$html`, or null when the HTML is not one
     * element (see RootTag).
     */
    public private(set) ?int $rootTag = null;
    /**
     * The HTML without the child fibers' content, by pass.
     *
     * @var array<int, string>
     */
    public private(set) array $ownHtml = [];
    /**
     * The feed elements of the last render, by id (see Phem\Feed and FeedContent).
     *
     * @var array<string, FeedContent>
     */
    public private(set) array $feeds = [];
    /**
     * The items of a feed that the browser sent for this fiber (see FeedBinder).
     *
     * @var list<FeedItem>
     */
    public private(set) array $feedItems = [];
    /**
     * The scope of these items (see Tree::feedScope()).
     */
    public private(set) string $feedScope = '';
    /**
     * The attributes of a persistent fiber on its element: its identity and its signed state
     * (see PersistentLayout).
     */
    public private(set) string $persist = '';

    /**
     * @param array<string, mixed>|null $restored  the state that the browser sent back, or null for a new fiber
     * @param array<array-key, mixed>   $query     the query string of the page request, for the #[Url] properties
     * @param string                    $idScope   the id scope of its tree (see Tree and StableIds)
     * @param string|null               $key       the key that the parent gave the fiber, or null
     * @param bool                      $persisted the restored state is the state of a persistent component that the browser sent with a visit (see PersistentLayout)
     */
    public function __construct(
        public readonly string $id,
        public readonly string $path,
        public readonly string $fqcn,
        public private(set) ?array $restored = null,
        public readonly array $query = [],
        public readonly string $idScope = '',
        public readonly ?string $key = null,
        public readonly bool $persisted = false,
    ) {
    }

    /**
     * The fibers of a list with no other fiber of the list above them: each one renders with its
     * subtree.
     *
     * @param array<string, self> $fibers fiber id => fiber
     *
     * @return list<self>
     */
    public static function outermost(array $fibers): array
    {
        $out = [];
        foreach ($fibers as $fiber) {
            if (!$fiber->hasAncestor(static fn (self $ancestor): bool => isset($fibers[$ancestor->id]))) {
                $out[] = $fiber;
            }
        }

        return $out;
    }

    /**
     * Gives a fiber with no component instance yet another state to start from.
     *
     * @param array<string, mixed>|null $state
     */
    public function restoreFrom(?array $state): void
    {
        if (null !== $this->instance) {
            throw new \LogicException(\sprintf('The fiber "%s" has its component already.', $this->id));
        }

        $this->restored = $state;
    }

    /**
     * Gives the fiber its component object, and returns the object.
     *
     * @template T of object
     *
     * @param T $component
     *
     * @return T
     */
    public function instantiate(object $component): object
    {
        return $this->instance = $component;
    }

    /**
     * Puts the fiber at its place in this pass: the last child of its parent.
     */
    public function attachTo(?self $parent, ?self $owner = null, int $depth = 0): void
    {
        $this->parent = $parent;
        $this->owner = $owner;
        $this->depth = $depth;

        if (null !== $parent) {
            $parent->children[] = $this;
        }
    }

    /**
     * Breaks the links with the other fibers: a fiber and its parent point to each other, so with
     * no break only the cycle collector of PHP frees them.
     */
    public function detach(): void
    {
        $this->parent = null;
        $this->children = [];
    }

    /**
     * Removes the children after the first ones.
     *
     * @return list<self> the removed children
     */
    public function removeChildrenAfter(int $count): array
    {
        return array_splice($this->children, $count);
    }

    /**
     * What the caller gives the fiber for its render.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $caller the Twig context of the caller, for the slots
     */
    public function receive(array $props, ?Template $slots = null, array $caller = []): void
    {
        $this->props = $props;
        $this->slots = $slots;
        $this->caller = $caller;
    }

    /**
     * Gives the fiber another Twig context of the caller, and returns the one of before.
     *
     * @param array<string, mixed> $caller
     *
     * @return array<string, mixed>
     */
    public function swapCaller(array $caller): array
    {
        [$before, $this->caller] = [$this->caller, $caller];

        return $before;
    }

    /**
     * Whether the fiber rendered in a pass: a kept fiber did not.
     */
    public function renderedIn(int $pass): bool
    {
        return $this->pass === $pass && !$this->kept;
    }

    /**
     * @param \Closure(self): bool $matches
     */
    public function hasAncestor(\Closure $matches): bool
    {
        for ($p = $this->parent; null !== $p; $p = $p->parent) {
            if ($matches($p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * As hasAncestor(), but only with the ancestors that render in the pass of the parent: the
     * search ends at the first one that does not.
     *
     * @param \Closure(self): bool $matches
     */
    public function hasRenderingAncestor(\Closure $matches): bool
    {
        $pass = $this->parent->pass ?? 0;
        for ($p = $this->parent; null !== $p && $p->renderedIn($pass); $p = $p->parent) {
            if ($matches($p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The fiber or one of its descendants renders the `<Root>` of the page: so do its ancestors.
     */
    public function holdRoot(): void
    {
        for ($f = $this; null !== $f; $f = $f->parent) {
            $f->holdsRoot = true;
        }
    }

    public function markRefreshed(bool $refreshed): void
    {
        $this->refreshed = $refreshed;
    }

    public function markPropagated(bool $propagated): void
    {
        $this->propagated = $propagated;
    }

    /**
     * Records a context that the fiber reads in this pass.
     *
     * @param class-string $type
     */
    public function readContext(string $type, self $provider): void
    {
        $this->contexts[$type] = $provider->id;
    }

    /**
     * Records the contexts that the fiber provides in this pass.
     *
     * @param array<class-string, mixed> $values
     * @param bool                       $changed whether they are not the values of the last time. They are also new
     *                                            when the fiber provided nothing in the pass before
     */
    public function provide(array $values, bool $changed): void
    {
        $this->changesContext = $changed || $this->providedPass !== $this->pass - 1;
        $this->provided = $values;
        $this->providedPass = $this->pass;
    }

    /**
     * @param list<string> $keys
     */
    public function broadcastOn(array $keys): void
    {
        $this->broadcast = $keys;
    }

    /**
     * Adds an attribute of a persistent fiber to its element, until the next pass.
     */
    public function addPersistAttribute(Markup $attribute): void
    {
        $this->persist .= ' '.$attribute;
    }

    public function addFeed(FeedContent $content): FeedContent
    {
        return $this->feeds[$content->id] = $content;
    }

    /**
     * @param list<FeedItem> $items
     */
    public function receiveFeedItems(array $items, string $scope): void
    {
        $this->feedItems = $items;
        $this->feedScope = $scope;
    }

    public static function idOf(string $path): string
    {
        return 'phem'.substr(hash('xxh128', $path), 0, 12);
    }

    public function begin(int $pass): void
    {
        $this->pass = $pass;
        $this->kept = false;
        $this->rootTag = null;
        $this->holdsRoot = false;
        $this->contexts = [];
        $this->changesContext = false;
        $this->children = [];
        $this->childIndexes = [];
        $this->feeds = [];
        $this->persist = '';
    }

    /**
     * The fiber does not render in this pass: the browser keeps its HTML.
     */
    public function keep(int $pass): void
    {
        $this->begin($pass);
        $this->kept = true;
        $this->html = '';
    }

    public function nextIndex(string $fqcn): int
    {
        $this->childIndexes[$fqcn] ??= 0;

        return $this->childIndexes[$fqcn]++;
    }

    /**
     * Sets the HTML of a render, and finds its root element (see RootTag::find()).
     */
    public function rendered(string $html, ?string $own = null): void
    {
        $root = RootTag::find($html, $own);
        [$this->html, $this->rootTag] = null !== $root ? $root : [$html, null];
    }

    /**
     * Sets the HTML of this pass without the content of the child fibers.
     */
    public function renderedOwn(string $own): void
    {
        $this->ownHtml[$this->pass] = $own;
    }

    /**
     * The HTML without the content of the child fibers, of the last pass that rendered the fiber.
     */
    public function lastOwnHtml(): ?string
    {
        return $this->ownHtml[array_key_last($this->ownHtml) ?? 0] ?? null;
    }

    /**
     * The HTML with the fiber id: `data-phem-c` on the root element, or a `<phem-c>` around the
     * HTML when it is a text, more than one element or another fiber.
     */
    public function wrapped(): string
    {
        if ($this->kept) {
            return \sprintf(self::KEPT, $this->id);
        }

        $attributes = ' data-phem-c="'.$this->id.'"'.$this->broadcastAttribute().$this->persist;

        if (null !== $this->rootTag) {
            return substr_replace($this->html, $attributes, $this->rootTag, 0);
        }

        return '<phem-c'.$attributes.'>'.$this->html.'</phem-c>';
    }

    /**
     * The attribute with the keys of a fiber with #[Broadcast], after a space, or an empty string.
     */
    public function broadcastAttribute(): string
    {
        return [] !== $this->broadcast ? ' '.BroadcastKeys::ATTRIBUTE.'="'.implode(' ', $this->broadcast).'"' : '';
    }

    /**
     * What the parent gave the fiber in its last pass: its props and its slots.
     */
    public function inputs(): FiberInputs
    {
        return new FiberInputs($this->props, $this->slots);
    }

    /**
     * The HTML in the parent: wrapped(), or the HTML alone around the root of the page.
     */
    public function output(): string
    {
        return $this->holdsRoot && !$this->kept ? $this->html : $this->wrapped();
    }
}
