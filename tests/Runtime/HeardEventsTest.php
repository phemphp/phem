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

namespace Phem\Tests\Runtime;

use Phem\BrowserEventDispatcher;
use Phem\Event;
use Phem\Listener\HeardEvent;
use Phem\Listener\HeardEvents;
use Phem\Listener\HeardEventsMiddleware;
use Phem\Listener\HeardMessagesMiddleware;
use Phem\Listener\HearingEventDispatcher;
use Phem\Reply;
use Phem\Tests\Fixtures\Listen\CartChanged;
use Phem\Tests\Fixtures\Listen\CartEvent;
use Phem\Tests\Fixtures\Listen\CartNote;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;

final class HeardEventsTest extends TestCase
{
    public function testHearsOnlyWhileAHandlerRuns(): void
    {
        $heard = new HeardEvents();
        $heard->hear(new CartChanged('tea'));

        $heard->arm();
        $heard->hear($changed = new CartChanged('tea'));
        $heard->disarm();
        $heard->hear(new CartChanged('cake'));

        self::assertSame([$changed], array_map(static fn (HeardEvent $e): object => $e->event, $heard->take()));
        self::assertSame([], $heard->take());
    }

    public function testTheSameObjectCountsOnceWithAllItsNames(): void
    {
        $heard = new HeardEvents();
        $heard->arm();
        $heard->hear($event = new \stdClass());
        $heard->hear($event, 'cart.cleared');

        $events = $heard->take();
        self::assertCount(1, $events);
        self::assertTrue($events[0]->matches('cart.cleared'));
        self::assertTrue($events[0]->matches(\stdClass::class));
        self::assertFalse($events[0]->matches('cart.changed'));
    }

    public function testAnEventMatchesItsClassesAndInterfaces(): void
    {
        $heard = new HeardEvent(new CartChanged('tea'));

        self::assertTrue($heard->matches(CartChanged::class));
        self::assertTrue($heard->matches(CartEvent::class));
        self::assertFalse($heard->matches(CartNote::class));
        self::assertSame(CartChanged::class, $heard->describe());
        self::assertSame('stdClass ("cart.cleared")', new HeardEvent(new \stdClass(), ['cart.cleared'])->describe());
    }

    public function testTheMiddlewareDropsTheEventsOfAHandlerThatThrows(): void
    {
        $heard = new HeardEvents();
        $middleware = new HeardEventsMiddleware($heard);
        $reply = new Reply(new BrowserEventDispatcher());
        $event = Event::fromArray([]);

        $middleware->handle(static fn () => null, $event, $reply, static fn () => $heard->hear(new CartChanged('tea')));

        try {
            $middleware->handle(static fn () => null, $event, $reply, static function () use ($heard): never {
                $heard->hear(new CartChanged('cake'));

                throw new \RuntimeException('The commit failed.');
            });
            self::fail('The handler throws.');
        } catch (\RuntimeException) {
        }

        // After the handler: an event of a render does not count.
        $heard->hear(new CartChanged('pie'));

        self::assertSame(['tea'], array_map(static fn (HeardEvent $e): string => $e->event instanceof CartChanged ? $e->event->sku : '', $heard->take()));
    }

    public function testTheEventDispatcherGivesTheName(): void
    {
        $heard = new HeardEvents();
        $heard->arm();
        new HearingEventDispatcher(new EventDispatcher(), $heard)->dispatch(new \stdClass(), 'cart.cleared');

        self::assertTrue($heard->take()[0]->matches('cart.cleared'));
    }

    public function testTheEventDispatcherHearsAnEventWithNoListenerOfItsName(): void
    {
        $heard = new HeardEvents();
        $heard->arm();
        // Dispatched with a name: an #[On] of its class or of its interface hears it.
        new HearingEventDispatcher(new EventDispatcher(), $heard)->dispatch(new CartChanged('tea'), 'cart.changed');

        $event = $heard->take()[0];
        self::assertTrue($event->matches(CartEvent::class));
        self::assertTrue($event->matches(CartChanged::class));
        self::assertTrue($event->matches('cart.changed'));
    }

    public function testTheEventDispatcherHearsAfterTheListeners(): void
    {
        $heard = new HeardEvents();
        $heard->arm();
        $inner = new EventDispatcher();
        $inner->addListener('cart.cleared', static function (\Symfony\Contracts\EventDispatcher\Event $event): void {
            $event->stopPropagation();
        });
        $dispatcher = new HearingEventDispatcher($inner, $heard);

        $dispatcher->dispatch(new \Symfony\Contracts\EventDispatcher\Event(), 'cart.cleared');
        self::assertSame([], $heard->take(), 'a listener stopped it');

        self::assertTrue($dispatcher->hasListeners('cart.cleared'));
    }

    public function testTheBusMiddlewareHearsAMessageThatRanNow(): void
    {
        $heard = new HeardEvents();
        $heard->arm();
        $middleware = new HeardMessagesMiddleware($heard);

        // No handler and no transport (an event bus that allows no handlers), handled, sent and
        // handled (the sync transport), and only sent (an async transport).
        $middleware->handle(new Envelope($none = new CartChanged('none')), self::stack());
        $middleware->handle(new Envelope($handled = new CartChanged('handled')), self::stack(new HandledStamp(null, 'handler')));
        $middleware->handle(new Envelope($sync = new CartChanged('sync')), self::stack(new SentStamp('sync'), new HandledStamp(null, 'handler')));
        $middleware->handle(new Envelope(new CartNote()), self::stack(new SentStamp('async')));

        self::assertSame([$none, $handled, $sync], array_map(static fn (HeardEvent $e): object => $e->event, $heard->take()));
    }

    public function testTheBusMiddlewareHearsNothingWhenTheBusThrows(): void
    {
        $heard = new HeardEvents();
        $heard->arm();

        try {
            new HeardMessagesMiddleware($heard)->handle(new Envelope(new CartChanged('tea')), new StackMiddleware(new class implements MiddlewareInterface {
                public function handle(Envelope $envelope, StackInterface $stack): Envelope
                {
                    throw new \RuntimeException('The handler failed.');
                }
            }));
            self::fail('The bus throws.');
        } catch (\RuntimeException) {
        }

        self::assertSame([], $heard->take());
    }

    /**
     * The rest of a bus that adds the stamps to the envelope.
     */
    private static function stack(\Symfony\Component\Messenger\Stamp\StampInterface ...$stamps): StackInterface
    {
        return new StackMiddleware(new class(array_values($stamps)) implements MiddlewareInterface {
            /**
             * @param list<\Symfony\Component\Messenger\Stamp\StampInterface> $stamps
             */
            public function __construct(private readonly array $stamps)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                return $envelope->with(...$this->stamps);
            }
        });
    }
}
