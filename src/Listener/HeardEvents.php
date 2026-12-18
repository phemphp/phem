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

use Symfony\Contracts\Service\ResetInterface;

/**
 * The events that the handlers of an event request dispatch, for the #[On] of the components of
 * the page (see ListenerRounds). It hears only while a handler or a listener runs (see
 * HeardEventsMiddleware): an event of a render, of mount(), of a command or of a worker is not
 * for a page. The same object counts once, also when it comes from the EventDispatcher and from
 * a Messenger bus.
 */
final class HeardEvents implements ResetInterface
{
    private int $armed = 0;
    /**
     * @var array<int, HeardEvent> object id => the event, in their order
     */
    private array $heard = [];

    /**
     * A handler starts: the events that it dispatches count, up to disarm().
     */
    public function arm(): void
    {
        ++$this->armed;
    }

    public function disarm(): void
    {
        $this->armed = max(0, $this->armed - 1);
    }

    /**
     * An event of the EventDispatcher, with its name, or a message of a Messenger bus, with none.
     */
    public function hear(object $event, ?string $name = null): void
    {
        if (0 === $this->armed) {
            return;
        }

        // The list keeps the object, so its id stays its own.
        $id = spl_object_id($event);
        if (isset($this->heard[$id])) {
            if (null !== $name) {
                $this->heard[$id]->addName($name);
            }

            return;
        }

        $this->heard[$id] = new HeardEvent($event, null !== $name ? [$name] : []);
    }

    /**
     * The place in the list now: rollback() drops the events after it.
     */
    public function mark(): int
    {
        return \count($this->heard);
    }

    /**
     * Drops the events of a handler that threw: the change that they tell did not commit.
     */
    public function rollback(int $mark): void
    {
        $this->heard = \array_slice($this->heard, 0, $mark, true);
    }

    /**
     * Takes the events heard since the last take(), in their order.
     *
     * @return list<HeardEvent>
     */
    public function take(): array
    {
        $heard = array_values($this->heard);
        $this->heard = [];

        return $heard;
    }

    public function reset(): void
    {
        $this->armed = 0;
        $this->heard = [];
    }
}
