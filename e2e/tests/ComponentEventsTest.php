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

namespace App\Tests;

use function Playwright\Testing\expect;

/**
 * #[On]: a handler of a product card dispatches an event, and the cart counter of the header
 * hears it. One request morphs both components, and the focus stays on the button.
 */
final class ComponentEventsTest extends E2eTestCase
{
    public function testTheCounterOfTheHeaderHearsTheEventOfACard(): void
    {
        $page = $this->visit('/component-events');
        self::assertResponseIsSuccessful();
        expect($page->locator('#cart-count'))->toHaveText('0');
        $page->evaluate('() => { window.requests = 0; window.done = 0; addEventListener("phem:done", () => window.done++) }');
        $page->evaluate('() => { const fetch = window.fetch; window.fetch = (...args) => { window.requests++; return fetch(...args) } }');

        $page->locator('#add-apple')->click();
        $page->waitForFunction('() => window.done === 1');

        expect($page->locator('#added-apple'))->toHaveText('1');
        expect($page->locator('#cart-count'))->toHaveText('1');
        expect($page->locator('#cart-last'))->toHaveText('Apple');
        expect($page->locator('#add-apple'))->toBeFocused();
        self::assertSame(1, $page->evaluate('() => window.requests'));

        $page->locator('#add-cherry')->click();
        $page->waitForFunction('() => window.done === 2');

        expect($page->locator('#cart-count'))->toHaveText('2');
        expect($page->locator('#cart-last'))->toHaveText('Cherry');
        expect($page->locator('#added-cherry'))->toHaveText('1');
        expect($page->locator('#added-apple'))->toHaveText('1');
        // After the answer of the second click: the first click sent no other request later.
        self::assertSame(2, $page->evaluate('() => window.requests'));
    }
}
