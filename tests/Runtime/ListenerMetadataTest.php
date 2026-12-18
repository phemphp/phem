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

use Phem\Listener\Listener;
use Phem\Listener\ListenerMetadata;
use Phem\Tests\Fixtures\Listen\CartChanged;
use Phem\Tests\Fixtures\Listen\CartRelayed;
use Phem\Tests\Fixtures\Listen\EmptyListener;
use Phem\Tests\Fixtures\Listen\MountedClassListener;
use Phem\Tests\Fixtures\Listen\PrivateListener;
use Phem\Tests\Fixtures\Listen\StatefulClassListener;
use Phem\Tests\Fixtures\Listen\StaticListener;
use Phem\Tests\Fixtures\Listen\StreamedListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/Listen/InvalidListeners.php';

final class ListenerMetadataTest extends TestCase
{
    public function testTheListenersOfTheClassThenOfTheMethods(): void
    {
        $listeners = new ListenerMetadata()->of(MountedClassListener::class);

        self::assertSame([
            [CartChanged::class, null],
            [CartRelayed::class, 'relayed'],
            ['cart.cleared', 'relayed'],
            [CartChanged::class, 'changed'],
        ], array_map(static fn (Listener $l): array => [$l->event, $l->method], $listeners));
        self::assertSame([CartChanged::class, CartRelayed::class, 'cart.cleared'], new ListenerMetadata()->events(MountedClassListener::class));
    }

    public function testAComponentWithNoListener(): void
    {
        self::assertSame([], new ListenerMetadata()->of(CartChanged::class));
        self::assertSame([], new ListenerMetadata()->of('App\Missing'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'private' => [PrivateListener::class, 'The method "Phem\Tests\Fixtures\Listen\PrivateListener::reload()" has #[On], so Phem calls it on the component: make it public and not static.'];
        yield 'static' => [StaticListener::class, 'The method "Phem\Tests\Fixtures\Listen\StaticListener::reload()" has #[On], so Phem calls it on the component: make it public and not static.'];
        yield 'streamed' => [StreamedListener::class, 'The method "Phem\Tests\Fixtures\Listen\StreamedListener::reload()" has #[On] and #[Streamed]: a listener runs after the handlers, when the answer does not stream. Remove #[Streamed].'];
        yield 'empty' => [EmptyListener::class, 'The method "Phem\Tests\Fixtures\Listen\EmptyListener::reload()" has an #[On] with no event: give the class of the event, as #[On(CartChanged::class)].'];
        yield 'state' => [StatefulClassListener::class, 'The component "Phem\Tests\Fixtures\Listen\StatefulClassListener" has #[On], so it renders again on the event, but its mount() does not run again: it has #[State], a feed, or no mount(). Put #[On] on a method that changes the state instead.'];
        yield 'function' => ['Phem\Tests\Fixtures\Listen\FunctionListener', 'The component "Phem\Tests\Fixtures\Listen\FunctionListener()" has #[On], but a function component renders the same HTML with the same props.'];
    }

    #[DataProvider('invalid')]
    public function testRefusesAWrongListener(string $component, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        new ListenerMetadata()->of($component);
    }
}
