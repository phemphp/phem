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

namespace Phem\Tests\Test;

use Phem\Test\ComponentTester;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\Listen\Cart;
use Phem\Tests\Fixtures\Listen\CartChanged;
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The #[On] listeners of tests/Fixtures/app/src/Ui/Listen, with mount() and visit().
 */
final class ComponentEventsTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see them).
    private const PAGE = 'App\Ui\Listen\ListenPage';
    private const COUNTER = 'App\Ui\Listen\CartCounter';
    private const ROWS = 'App\Ui\Listen\RowsPage';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAHandlerUpdatesTheListenersOfThePage(): void
    {
        foreach ($this->testers() as $tester) {
            $tester->assertSelectorTextContains('#counter', 'Cart (0) heard []')
                ->click('#add')
                // A listener method, in the header: not on the path of the handler.
                ->assertSelectorTextContains('#counter', 'Cart (1) heard [tea]')
                // An #[On] on the class: mount() reads the cart again.
                ->assertSelectorTextContains('#total', 'Total 10')
                // An #[On] of an interface.
                ->assertSelectorTextContains('#log', 'Log [CartChanged]')
                // A listener that dispatches: its listener runs in the next round.
                ->assertSelectorTextContains('#relayed', 'Relayed 1')
                // The toasts of the handler and of the listener.
                ->assertToast('Added')
                ->assertToast('1 items in your cart');

            // The state of the listeners goes to the browser: the next event starts from it.
            $tester->click('#add')
                ->assertSelectorTextContains('#counter', 'Cart (2) heard [tea,tea]')
                ->assertSelectorTextContains('#total', 'Total 20')
                ->assertSelectorTextContains('#relayed', 'Relayed 2');

            self::ensureKernelShutdown();
        }
    }

    public function testTheMessageOfABusAfterItsCommand(): void
    {
        foreach ($this->testers() as $tester) {
            // AddToCartHandler changes the cart, then publishes CartChanged on the event bus.
            $tester->click('#order')
                ->assertSelectorTextContains('#counter', 'Cart (1) heard [tea]')
                ->assertSelectorTextContains('#log', 'Log [CartChanged]')
                ->assertSelectorTextContains('#total', 'Total 10');

            self::ensureKernelShutdown();
        }
    }

    public function testAMessageOfAnAsyncTransportIsNotHeard(): void
    {
        foreach ($this->testers() as $tester) {
            $tester->click('#note')->assertSelectorTextContains('#log', 'Log []');

            self::ensureKernelShutdown();
        }
    }

    public function testAnEventWithAName(): void
    {
        foreach ($this->testers() as $tester) {
            $tester->click('#clear')
                ->assertSelectorTextContains('#counter', 'heard [cleared]')
                ->assertSelectorTextContains('#log', 'Log []');

            self::ensureKernelShutdown();
        }
    }

    public function testAnInterfaceHearsAnEventWithAnotherName(): void
    {
        foreach ($this->testers() as $tester) {
            // Only CartLog listens to CartEvent, and the dispatch names the event "cart.opened".
            $tester->click('#open')
                ->assertSelectorTextContains('#log', 'Log [CartOpened]')
                ->assertSelectorTextContains('#counter', 'Cart (0) heard []');

            self::ensureKernelShutdown();
        }
    }

    public function testTheQueryOfTheHandlerStaysAfterTheListeners(): void
    {
        foreach ($this->testers() as $tester) {
            // CartSearch renders in the round of its handler only, CartLog in the next round.
            $tester->click('#search')
                ->assertSelectorTextContains('#log', 'Log [CartOpened]')
                ->assertQuery('q', 'tea');

            self::ensureKernelShutdown();
        }
    }

    public function testARowThatTheHandlerAddedStaysAfterTheListenerOfThePage(): void
    {
        foreach ([$this->mount(self::ROWS), $this->visit('/listen/rows')] as $tester) {
            // The page renders after the handler, and again after its listener: the second answer
            // keeps the four rows, and the state before the event has only three.
            $tester->click('#insert')
                ->assertSelectorTextContains('#insert', 'Heard 1')
                ->assertSelectorTextContains('#rows', 'Row 1Row 2Row 3Row 4');
        }
    }

    public function testAComponentThatTheHandlerRemovedDoesNotHear(): void
    {
        foreach ($this->testers() as $tester) {
            $tester->click('#hide')
                ->assertSelectorNotExists('#counter')
                // A kept child of the page gets its new props.
                ->assertSelectorTextContains('#badge', 'Round 1')
                ->assertSelectorTextContains('#log', 'Log [CartChanged]');

            self::ensureKernelShutdown();
        }
    }

    public function testAListenerRedirects(): void
    {
        foreach ($this->testers() as $tester) {
            $tester->click('#leave')->assertRedirect('/about');

            self::ensureKernelShutdown();
        }
    }

    public function testALoopOfEventsThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The listeners of the components dispatched events in more than 10 rounds: a listener dispatches an event that it hears, directly or through other listeners. The events of the last round: Phem\Tests\Fixtures\Listen\Ping.');

        $this->mount(self::PAGE)->click('#ping');
    }

    public function testHearGivesAnEventToTheListeners(): void
    {
        $cart = static::getContainer()->get(Cart::class);
        \assert($cart instanceof Cart);
        $cart->add('tea');

        $this->mount(self::COUNTER)
            ->assertSee('Cart (1) heard []')
            ->hear(new CartChanged('tea'))
            ->assertSee('Cart (1) heard [tea]')
            ->assertToast('1 items in your cart');
    }

    public function testHearNeedsAMountTest(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('hear() gives an event to the components of a mount() test.');

        $this->visit('/listen')->hear(new CartChanged('tea'));
    }

    /**
     * The page with mount() and with visit(), each one with a new kernel: a new cart.
     *
     * @return iterable<ComponentTester>
     */
    private function testers(): iterable
    {
        yield $this->mount(self::PAGE);
        yield $this->visit('/listen');
    }
}
