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

use Psr\EventDispatcher\StoppableEventInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hears the events of the EventDispatcher for the #[On] of the components (see HeardEvents). It
 * decorates the `event_dispatcher` service, so it hears an event of any name: an #[On] of an
 * interface or of a parent class hears it too, and so does an #[On] of the class of an event
 * dispatched with another name.
 *
 * It hears the event after its listeners ran: an event that a listener stopped does not get to
 * the components.
 */
final class HearingEventDispatcher implements EventDispatcherInterface
{
    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly HeardEvents $heard,
    ) {
    }

    public function dispatch(object $event, ?string $eventName = null): object
    {
        $event = $this->dispatcher->dispatch($event, $eventName);
        if (!$event instanceof StoppableEventInterface || !$event->isPropagationStopped()) {
            $this->heard->hear($event, $eventName ?? $event::class);
        }

        return $event;
    }

    /**
     * @param callable|array{0: \Closure, 1?: string} $listener a callable, or the lazy listener of Symfony 7.4
     */
    public function addListener(string $eventName, callable|array $listener, int $priority = 0): void
    {
        $this->dispatcher->addListener($eventName, $listener, $priority); // @phpstan-ignore argument.type
    }

    public function addSubscriber(EventSubscriberInterface $subscriber): void
    {
        $this->dispatcher->addSubscriber($subscriber);
    }

    /**
     * @param callable|array{0: \Closure, 1?: string} $listener a callable, or the lazy listener of Symfony 7.4
     */
    public function removeListener(string $eventName, callable|array $listener): void
    {
        $this->dispatcher->removeListener($eventName, $listener); // @phpstan-ignore argument.type
    }

    public function removeSubscriber(EventSubscriberInterface $subscriber): void
    {
        $this->dispatcher->removeSubscriber($subscriber);
    }

    public function getListeners(?string $eventName = null): array
    {
        return $this->dispatcher->getListeners($eventName);
    }

    /**
     * @param callable|array{0: \Closure, 1?: string} $listener a callable, or the lazy listener of Symfony 7.4
     */
    public function getListenerPriority(string $eventName, callable|array $listener): ?int
    {
        return $this->dispatcher->getListenerPriority($eventName, $listener); // @phpstan-ignore argument.type
    }

    public function hasListeners(?string $eventName = null): bool
    {
        return $this->dispatcher->hasListeners($eventName);
    }

    /**
     * The other methods of the decorated dispatcher, such as the ones of the
     * TraceableEventDispatcher of the profiler.
     *
     * @param list<mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->dispatcher->{$method}(...$arguments);
    }
}
