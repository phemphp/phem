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

    public ?Fiber $parent = null;
    /**
     * The fiber whose render() gave the props and the slots: the parent, or for a fiber in a
     * slot, the owner of the fiber of the slot. Null for a fiber in the template of the page.
     */
    public ?Fiber $owner = null;
    /**
     * The depth of the `<Head>` tags of its markup (see Renderer::head()).
     */
    public int $depth = 0;

    /**
     * @var array<string, mixed>
     */
    public array $props = [];
    public ?Template $slots = null;
    /**
     * @var array<string, mixed>
     */
    public array $caller = [];

    /**
     * The component object of a class component. It lives for the whole request.
     */
    public ?object $instance = null;

    /**
     * @var list<Fiber>
     */
    public array $children = [];
    /**
     * @var array<string, int>
     */
    private array $childIndexes = [];

    public int $pass = 0;
    /**
     * The fiber did not render in this pass (see RenderScope): the browser keeps its HTML.
     */
    public bool $kept = false;
    /**
     * The fiber renders the `<Root>` of the page in this pass: it has no fiber id and the events
     * do not update it.
     */
    public bool $holdsRoot = false;
    /**
     * The fiber or an ancestor is stale (see Tree::markStale()): it renders in this pass.
     */
    public bool $refreshed = false;
    /**
     * The contexts that the fiber read in this pass: type => the id of the provider fiber.
     *
     * @var array<class-string, string>
     */
    public array $contexts = [];
    /**
     * The contexts that the fiber provided in the pass `$providedPass`: type => value.
     *
     * @var array<class-string, mixed>
     */
    public array $provided = [];
    public int $providedPass = 0;
    /**
     * The fiber provides a context that changed in this pass: its consumers render.
     */
    public bool $changesContext = false;
    /**
     * The fiber rendered in the second pass of an event only because a context above it changed.
     */
    public bool $propagated = false;
    /**
     * The keys of a component with #[Broadcast] (see Phem\Stream\BroadcastKeys).
     *
     * @var list<string>
     */
    public array $broadcast = [];
    /**
     * The HTML of the last render.
     */
    public string $html = '';
    /**
     * The end of the attributes of the root element of `$html`, or null when the HTML is not one
     * element (see RootTag).
     */
    public ?int $rootTag = null;
    /**
     * The HTML without the child fibers' content, by pass.
     *
     * @var array<int, string>
     */
    public array $ownHtml = [];
    /**
     * The feed elements of the last render, by id (see Phem\Feed and FeedContent).
     *
     * @var array<string, FeedContent>
     */
    public array $feeds = [];
    /**
     * The items of a feed that the browser sent for this fiber (see FeedBinder).
     *
     * @var list<FeedItem>
     */
    public array $feedItems = [];
    /**
     * The scope of these items (see Tree::feedScope()).
     */
    public string $feedScope = '';
    /**
     * The attributes of a persistent fiber on its element: its identity and its signed state
     * (see PersistentLayout).
     */
    public string $persist = '';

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
            for ($p = $fiber->parent; null !== $p; $p = $p->parent) {
                if (isset($fibers[$p->id])) {
                    continue 2;
                }
            }

            $out[] = $fiber;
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
