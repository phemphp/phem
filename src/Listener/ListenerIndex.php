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

use Phem\Rendering\Fiber;
use Phem\Rendering\Tree;

/**
 * The components of a page with #[On]: for each event, the ids of the fibers that listen to it,
 * in the order of the page. The browser keeps it in the signed state (`_on`), so an event finds
 * the listeners that did not render in its first pass. Only the fibers with #[On] are in it.
 */
final class ListenerIndex
{
    /**
     * @param array<string, list<string>> $events event => fiber ids
     */
    public function __construct(public readonly array $events = [])
    {
    }

    /**
     * The index of the page after the last pass of a tree: a fiber that rendered gives the events
     * of its component, a kept fiber keeps the events that the browser sent.
     */
    public static function of(Tree $tree, ListenerMetadata $metadata): self
    {
        return self::ofPage($tree, $tree->page(), $metadata);
    }

    /**
     * The index of the page of a tree (see Tree::page()).
     *
     * @param array<string, array{0: string|null, 1: Fiber|null}> $page
     */
    public static function ofPage(Tree $tree, array $page, ListenerMetadata $metadata): self
    {
        $events = [];
        foreach ($page as $id => [, $fiber]) {
            foreach (null !== $fiber ? $metadata->events($fiber->fqcn) : $tree->listeners->eventsOf($id) as $event) {
                $events[$event][] = $id;
            }
        }

        return new self($events);
    }

    /**
     * The index in the state. A value with another form gives an empty index: then no component
     * of the page hears the events of this request.
     *
     * @param mixed $data the value of the `_on` key
     */
    public static function decode(mixed $data): self
    {
        if (!\is_array($data)) {
            return new self();
        }

        $events = [];
        foreach ($data as $event => $ids) {
            if (!\is_string($event) || '' === $event || !\is_array($ids) || !array_is_list($ids)) {
                return new self();
            }

            foreach ($ids as $id) {
                if (!\is_string($id)) {
                    return new self();
                }
            }

            $events[$event] = $ids;
        }

        return new self($events);
    }

    /**
     * The index with the entries of some fibers from another index of the page (see
     * Phem\State\JoinedState).
     *
     * @param array<string, true> $ids
     */
    public function withFibers(self $other, array $ids): self
    {
        $events = array_map(static fn (array $fibers): array => array_values(array_filter($fibers, static fn (string $id): bool => !isset($ids[$id]))), $this->events);
        foreach ($other->events as $event => $fibers) {
            $events[$event] = [...$events[$event] ?? [], ...array_values(array_filter($fibers, static fn (string $id): bool => isset($ids[$id])))];
        }

        return new self(array_filter($events));
    }

    /**
     * Whether one of some fibers listens to an event of the fingerprints (see
     * HeardEvent::fingerprint()).
     *
     * @param list<string> $ids
     * @param list<string> $fingerprints
     */
    public function hears(array $ids, array $fingerprints): bool
    {
        foreach ([] !== $fingerprints ? $this->events : [] as $event => $fibers) {
            if ([] !== array_intersect($fibers, $ids) && \in_array(HeardEvent::fingerprint($event), $fingerprints, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The events that a fiber listens to.
     *
     * @return list<string>
     */
    public function eventsOf(string $id): array
    {
        $events = [];
        foreach ($this->events as $event => $ids) {
            if (\in_array($id, $ids, true)) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * The fibers that listen to a heard event, once each.
     *
     * @return list<string>
     */
    public function fibersFor(HeardEvent $heard): array
    {
        $fibers = [];
        foreach ($this->events as $event => $ids) {
            if ($heard->matches($event)) {
                $fibers += array_fill_keys($ids, true);
            }
        }

        return array_keys($fibers);
    }
}
