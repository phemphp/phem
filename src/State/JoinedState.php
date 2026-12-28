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

namespace Phem\State;

use Phem\SuspenseStatus;

/**
 * The state of a page after a load event that ran beside the other events: the browser sends the
 * state of now and the state of the load. The `<Suspense>` boundaries of the load, with all the
 * components in them, come from the load. The rest is the state of now.
 */
final class JoinedState
{
    /**
     * @param list<string> $boundaries the fiber ids of the boundaries that come from the load
     * @param PageState    $state      the state of now, with these boundaries
     */
    private function __construct(
        public readonly array $boundaries,
        public readonly PageState $state,
        public readonly PageState $load,
    ) {
    }

    /**
     * Joins the boundaries of the load. A boundary stays as it is now when it does not show its
     * fallback any more, or when the page does not have it. And also when a component in it listens
     * to an event of now: it did not hear it, so the content must load again. Null when no boundary
     * comes from the load.
     *
     * @param PageState    $now   the state that the events after the start of the load left
     * @param PageState    $load  the state of the page after the load
     * @param list<string> $ids   the fiber ids of the boundaries of the load
     * @param list<string> $heard the fingerprints of the events that a handler dispatched during the load (see Phem\Listener\HeardEvent)
     */
    public static function of(PageState $now, PageState $load, array $ids, array $heard = []): ?self
    {
        $boundaries = [];
        $loaded = [];
        foreach (array_unique($ids) as $id) {
            if (SuspenseStatus::Pending !== self::status($now, $id) || \in_array(self::status($load, $id), [null, SuspenseStatus::Pending], true)) {
                continue;
            }

            $subtree = $load->shape->subtree($id);
            if ($load->listeners->hears($subtree, $heard)) {
                continue;
            }

            $boundaries[] = $id;
            $loaded += array_fill_keys($subtree, true);
        }

        if ([] === $boundaries) {
            return null;
        }

        $fibers = array_intersect_key($load->fibers, $loaded) + array_diff_key($now->fibers, $loaded);
        $shape = $now->shape->withSubtrees($load->shape, $boundaries);
        $listeners = $now->listeners->withFibers($load->listeners, $loaded);

        return new self($boundaries, new PageState($fibers, $now->values, $shape, $now->subscribed, $listeners), $load);
    }

    /**
     * Whether a boundary of the page still shows its fallback: an event can load it.
     */
    public static function isPending(PageState $state): bool
    {
        return array_any($state->shape->fibers, static fn (array $entry, string $id): bool => SuspenseStatus::Pending === self::status($state, $id));
    }

    /**
     * What the events during the load changed in the state of a fiber: property => value.
     *
     * @return array<string, mixed>
     */
    public function changesOf(string $id): array
    {
        $before = $this->load->fibers[$id] ?? [];

        return array_filter($this->state->fibers[$id] ?? [], static fn (mixed $value, string $property): bool => !\array_key_exists($property, $before) || $before[$property] !== $value, \ARRAY_FILTER_USE_BOTH);
    }

    private static function status(PageState $state, string $id): ?SuspenseStatus
    {
        $status = $state->shape->has($id) ? $state->fibers[$id]['status'] ?? null : null;

        return \is_string($status) ? SuspenseStatus::tryFrom($status) : null;
    }
}
