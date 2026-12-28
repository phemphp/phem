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

use Phem\Listener\HeardEvent;
use Phem\Listener\ListenerIndex;
use Phem\State\PageState;
use Phem\Tests\Fixtures\Listen\CartChanged;
use Phem\Tests\Fixtures\Listen\CartEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListenerIndexTest extends TestCase
{
    public function testFindsTheFibersOfAnEvent(): void
    {
        $index = new ListenerIndex([
            CartChanged::class => ['phem0001', 'phem0002'],
            CartEvent::class => ['phem0002', 'phem0003'],
            'cart.cleared' => ['phem0004'],
        ]);

        self::assertSame(['phem0001', 'phem0002', 'phem0003'], $index->fibersFor(new HeardEvent(new CartChanged('tea'))));
        self::assertSame(['phem0004'], $index->fibersFor(new HeardEvent(new \stdClass(), ['cart.cleared'])));
        self::assertSame([], $index->fibersFor(new HeardEvent(new \stdClass())));
        self::assertSame([CartChanged::class, CartEvent::class], $index->eventsOf('phem0002'));
    }

    public function testTakesTheEntriesOfSomeFibersFromAnotherIndex(): void
    {
        $now = new ListenerIndex([CartChanged::class => ['phem0001', 'phem0002'], 'cart.cleared' => ['phem0002']]);
        $load = new ListenerIndex([CartChanged::class => ['phem0001', 'phem0003'], CartEvent::class => ['phem0002']]);

        $joined = $now->withFibers($load, ['phem0002' => true, 'phem0003' => true]);

        self::assertSame([CartChanged::class => ['phem0001', 'phem0003'], CartEvent::class => ['phem0002']], $joined->events);
    }

    public function testTellsWhetherAFiberHearsAnEventByItsFingerprint(): void
    {
        $index = new ListenerIndex([CartEvent::class => ['phem0001'], 'cart.cleared' => ['phem0002']]);
        $changed = new HeardEvent(new CartChanged('tea'))->fingerprints();
        $cleared = new HeardEvent(new \stdClass(), ['cart.cleared'])->fingerprints();

        self::assertTrue($index->hears(['phem0001'], $changed), 'an interface of the event');
        self::assertFalse($index->hears(['phem0002', 'phem0003'], $changed));
        self::assertTrue($index->hears(['phem0002'], $cleared), 'a name of the event');
        self::assertFalse($index->hears(['phem0001', 'phem0002'], []));
    }

    public function testGoesInTheStateOfThePage(): void
    {
        $state = new PageState(['phem0001' => ['count' => 1]], listeners: new ListenerIndex([CartChanged::class => ['phem0001']]));

        self::assertSame(['_on' => [CartChanged::class => ['phem0001']], 'phem0001' => ['count' => 1]], $state->toArray());
        self::assertSame([CartChanged::class => ['phem0001']], PageState::fromArray($state->toArray())->listeners->events);
        self::assertSame(['phem0001' => ['count' => 1]], PageState::fromArray($state->toArray())->fibers);
        self::assertSame(['phem0001' => ['count' => 1]], new PageState(['phem0001' => ['count' => 1]])->toArray());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalid(): iterable
    {
        yield 'a string' => ['phem0001'];
        yield 'an empty event' => [['' => ['phem0001']]];
        yield 'a list of events' => [[['phem0001']]];
        yield 'fibers that are not a list' => [[CartChanged::class => ['a' => 'phem0001']]];
        yield 'a fiber that is not a string' => [[CartChanged::class => [1]]];
    }

    #[DataProvider('invalid')]
    public function testAValueWithAnotherFormGivesAnEmptyIndex(mixed $data): void
    {
        self::assertSame([], ListenerIndex::decode($data)->events);
    }
}
