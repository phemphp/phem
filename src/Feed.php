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

namespace Phem;

/**
 * A list whose items live in the browser only: a chat, a feed, a log or an infinite scroll. A
 * class component has a public `Feed` property with no attribute, and the markup shows it with
 * `phem:feed`. `mount()` adds the first items, and a handler adds, changes or removes items.
 */
final class Feed
{
    /**
     * @var list<array{0: 'append'|'prepend'|'update'|'delete'|'reset', 1: list<object>}> the changes of this request, in their order
     */
    private array $operations = [];

    /**
     * @var list<object> the items that the browser sent back with the event
     */
    private array $loaded = [];

    /**
     * @var array<int, array<string, int|float|string|bool>> the identifiers of the loaded and the deleted items, by object id
     */
    private array $identifiers = [];

    /**
     * @internal Phem makes the feed of a component (see Phem\Rendering\FeedBinder)
     *
     * @param string                                                        $name     the name of the property
     * @param (\Closure(object): array<string, int|float|string|bool>)|null $identify gives the identifier of an item
     */
    public function __construct(
        public readonly string $name,
        private readonly ?\Closure $identify = null,
    ) {
    }

    /**
     * Adds items at the end of the list, in their order. An item that is in the list already
     * moves to the end.
     */
    public function append(object ...$items): void
    {
        $this->add('append', $items);
    }

    /**
     * Adds items at the start of the list, in their order. An item that is in the list already
     * moves to the start.
     */
    public function prepend(object ...$items): void
    {
        $this->add('prepend', $items);
    }

    /**
     * Renders an item of the list again, in its place.
     */
    public function update(object $item): void
    {
        $this->add('update', [$item]);
    }

    /**
     * Removes an item from the list.
     */
    public function delete(object $item): void
    {
        $this->remember($item);
        $this->add('delete', [$item]);
    }

    /**
     * Replaces all the items of the list.
     */
    public function reset(object ...$items): void
    {
        $this->operations[] = ['reset', array_values($items)];
    }

    /**
     * @internal an item that the browser sent back with the event
     */
    public function load(object $item): void
    {
        $this->remember($item);
        $this->loaded[] = $item;
    }

    /**
     * @internal the identifier of a loaded or a deleted item, as it was when the item came in: the
     *           handler can remove the entity, and then the entity has no identifier
     *
     * @return array<string, int|float|string|bool>|null
     */
    public function identifierOf(object $item): ?array
    {
        return $this->identifiers[spl_object_id($item)] ?? null;
    }

    /**
     * @internal
     *
     * @return list<array{0: 'append'|'prepend'|'update'|'delete'|'reset', 1: list<object>}>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * @internal
     *
     * @return list<object>
     */
    public function loaded(): array
    {
        return $this->loaded;
    }

    /**
     * @internal the items that render in this request: each item one time, with no deleted item
     *
     * @return list<object>
     */
    public function items(): array
    {
        $items = [];
        foreach ($this->loaded as $item) {
            $items[spl_object_id($item)] = $item;
        }

        foreach ($this->operations as [$action, $list]) {
            if ('reset' === $action) {
                $items = [];
            }

            foreach ($list as $item) {
                if ('delete' === $action) {
                    unset($items[spl_object_id($item)]);
                } else {
                    $items[spl_object_id($item)] = $item;
                }
            }
        }

        return array_values($items);
    }

    /**
     * @internal the items of a new list in the browser, in their order
     *
     * @return list<object>
     */
    public function ordered(): array
    {
        $list = [];
        foreach ($this->operations as [$action, $items]) {
            $ids = array_map(spl_object_id(...), $items);
            $keyed = array_combine($ids, $items);

            $list = match ($action) {
                'append' => array_diff_key($list, $keyed) + $keyed,
                'prepend' => $keyed + array_diff_key($list, $keyed),
                'reset' => $keyed,
                'delete' => array_diff_key($list, $keyed),
                // The item stays in its place: the browser has no other place for it.
                'update' => $list,
            };
        }

        return array_values($list);
    }

    private function remember(object $item): void
    {
        if (null === $this->identify || isset($this->identifiers[spl_object_id($item)])) {
            return;
        }

        try {
            $this->identifiers[spl_object_id($item)] = ($this->identify)($item);
        } catch (\LogicException) {
            // The item has no identifier: its render says why.
        }
    }

    /**
     * @param 'append'|'prepend'|'update'|'delete' $action
     * @param array<object>                        $items
     */
    private function add(string $action, array $items): void
    {
        if ([] === $items) {
            return;
        }

        $this->operations[] = [$action, array_values($items)];
    }
}
