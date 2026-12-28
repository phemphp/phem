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
use Phem\State\StateAccessor;

/**
 * The listeners of an event request, in rounds after the handlers (see
 * Phem\Rendering\EventRenderer): round 2 runs the listeners of the events of the handlers, round 3
 * the listeners of the events of round 2, and so on. Each round runs on the page after the round
 * before, as the next event of the browser would, so the same answer morphs all the rounds.
 *
 * In a round, the events go in their order, and for each event the listening components in the
 * order of the page, with their #[On] in their order. Only the components on the page hear: the
 * browser never names a listener, Phem finds them in the signed state (see ListenerIndex).
 */
final class ListenerRounds
{
    /**
     * The most rounds of one event: more is a loop of events.
     */
    public const MAX = 10;

    /**
     * @var list<HeardEvent> the events that the rounds took
     */
    private array $taken = [];

    public function __construct(
        private readonly HeardEvents $heard,
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly ListenerMetadata $metadata = new ListenerMetadata(),
    ) {
    }

    /**
     * The event ends: its events that no round took do not go to a later event. Returns all the
     * events that its handlers and its listeners dispatched.
     *
     * @return list<HeardEvent>
     */
    public function end(): array
    {
        $heard = [...$this->taken, ...$this->heard->take()];
        $this->taken = [];

        return $heard;
    }

    /**
     * The next round after a tree, or null when the round before dispatched no event that a
     * component of the page listens to.
     *
     * @param int $round the number of the next round: 2 for the listeners of the handlers
     *
     * @throws \LogicException after MAX rounds: the listeners dispatch events in a loop
     */
    public function next(Tree $tree, int $round): ?ListenerRound
    {
        $heard = $this->heard->take();
        if ([] === $heard) {
            return null;
        }

        $this->taken = [...$this->taken, ...$heard];

        // The index first: the snapshot of the state is for a round that runs.
        $index = ListenerIndex::of($tree, $this->metadata);

        $fibers = [];
        foreach ($heard as $event) {
            $fibers += array_fill_keys($index->fibersFor($event), true);
        }

        if ([] === $fibers) {
            return null;
        }

        if ($round > self::MAX) {
            throw new \LogicException(\sprintf('The listeners of the components dispatched events in more than %d rounds: a listener dispatches an event that it hears, directly or through other listeners. The events of the last round: %s.', self::MAX, implode(', ', array_map(static fn (HeardEvent $e): string => $e->describe(), $heard))));
        }

        $state = $this->state->snapshot($tree);

        // In the order of the page.
        $order = array_flip(array_keys($state->shape->fibers));
        $fibers = array_keys($fibers);
        usort($fibers, static fn (string $a, string $b): int => ($order[$a] ?? \PHP_INT_MAX) <=> ($order[$b] ?? \PHP_INT_MAX));

        $next = new Tree($tree->page, $state->fibers, $tree->props, $tree->values, $tree->query, $state->shape->withMissing($tree->missing()), listeners: $state->listeners);

        return new ListenerRound($next, $fibers, $heard);
    }

    /**
     * The calls of a round, after its first pass rendered the paths to the listening fibers. A
     * fiber that the pass did not render (its parent does not render it any more) hears nothing.
     *
     * @return array{0: array<string, \Closure>, 1: array<string, HeardEvent>} call id => listener, and call id => its event
     */
    public function calls(ListenerRound $round): array
    {
        $tree = $round->tree;

        $closures = [];
        $events = [];
        foreach ($round->heard as $n => $heard) {
            foreach ($round->fibers as $id) {
                $fiber = $tree->fiberById($id);
                if (null === $fiber || $fiber->pass !== $tree->pass || $fiber->kept) {
                    continue;
                }

                foreach ($this->metadata->of($fiber->fqcn) as $i => $listener) {
                    if (!$listener->hears($heard)) {
                        continue;
                    }

                    // The fiber id first: the call belongs to the fiber (see PathScope::fiberOf()).
                    $key = \sprintf('%s.on~%d~%d', $id, $n, $i);
                    $closures[$key] = self::closure($fiber, $listener);
                    $events[$key] = $heard;
                }
            }
        }

        return [$closures, $events];
    }

    /**
     * The method of the component, or nothing for an #[On] on the component: the fiber of the
     * call renders again.
     */
    private static function closure(Fiber $fiber, Listener $listener): \Closure
    {
        if (null === $listener->method || null === $fiber->instance) {
            return static function (): void {
            };
        }

        return $fiber->instance->{$listener->method}(...);
    }
}
