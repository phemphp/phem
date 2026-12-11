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

use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The prefetch of the links (see PrefetchPages.phem): `phem:prefetch="mount"` loads the page when
 * the link shows, `phem:prefetch={{ false }}` turns the hover prefetch off, and an event that
 * changes data drops the prefetched pages.
 */
final class PrefetchTest extends E2eTestCase
{
    public function testAMountLinkLoadsItsPageWhenItShows(): void
    {
        $page = $this->visit('/prefetch');
        self::assertResponseIsSuccessful();

        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/cart'));
        self::assertSame(1, $this->requests($page, '/prefetch/cart'));

        $page->locator('#cart-link')->click();

        expect($page->locator('h1'))->toHaveExactText('Cart');
        expect($page->locator('#items'))->toContainText('items');
    }

    public function testAnEventDropsThePrefetchedPagesAndTheLinksLoadThemAgain(): void
    {
        $page = $this->visit('/prefetch');
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/cart'));
        $items = (int) $page->locator('#count')->textContent();

        $page->evaluate("() => { window.done = 0; document.addEventListener('phem:done', () => window.done++) }");
        $page->locator('#add')->click();
        $page->waitForFunction('() => window.done === 1');

        self::assertFalse($page->evaluate('() => '.self::hasSnapshot('/prefetch/cart')), 'the snapshot with the old data is dropped');

        // After the events stop, the link loads its page again.
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/cart'));
        self::assertSame(2, $this->requests($page, '/prefetch/cart'));

        $page->locator('#cart-link')->click();

        expect($page->locator('#items'))->toHaveExactText(($items + 1).' items');
    }

    public function testAMountLinkThatAMorphAddsLoadsItsPage(): void
    {
        $page = $this->visit('/prefetch');
        // The client runs.
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/cart'));

        $page->locator('#more')->click();

        expect($page->locator('#orders-link'))->toBeVisible();
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/orders'));
        self::assertSame(1, $this->requests($page, '/prefetch/orders'));
    }

    public function testAPreloadGivesNoNewSessionSoTheEventsOfThePageWork(): void
    {
        $page = $this->visitInNewBrowser('/prefetch');
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/login'));
        self::assertSame(1, $this->requests($page, '/prefetch/login'));

        $page->locator('#more')->click();

        // With the session cookie of the preload, the state of the page would not be valid: the
        // event would load the page again.
        expect($page->locator('#orders-link'))->toBeVisible();
    }

    public function testTheBackButtonGetsAPageThatOnlyAPreloadCached(): void
    {
        $page = $this->visit('/prefetch/cart');
        $page->evaluate("() => window.Turbo.visit('/prefetch')");
        expect($page->locator('#count'))->toBeVisible();

        // Only a preload caches the page of the history entry.
        $page->evaluate('() => window.Turbo.session.view.snapshotCache.evict(new URL("/prefetch/cart", location.href).href)');
        $requests = $this->requests($page, '/prefetch/cart');
        $page->locator('#add')->click();
        $page->waitForFunction(\sprintf('() => %s === %d', self::requestsExpression('/prefetch/cart'), $requests + 1));
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/cart'));

        $page->goBack();

        // Turbo restores the preload, and the client gets the page.
        expect($page->locator('h1'))->toHaveExactText('Cart');
        $page->waitForFunction(\sprintf('() => %s === %d', self::requestsExpression('/prefetch/cart'), $requests + 2));
        self::assertSame($requests + 2, $this->requests($page, '/prefetch/cart'));
    }

    public function testAPageWithTheMorphRefreshWorksAfterTheBackButtonGetsIt(): void
    {
        $page = $this->visit('/prefetch/basket');
        $page->evaluate("() => window.Turbo.visit('/prefetch')");
        expect($page->locator('#count'))->toBeVisible();

        // Only a preload caches the page of the history entry.
        $page->evaluate('() => window.Turbo.session.view.snapshotCache.evict(new URL("/prefetch/basket", location.href).href)');
        $requests = $this->requests($page, '/prefetch/basket');
        $page->locator('#add')->click();
        $page->waitForFunction(\sprintf('() => %s === %d', self::requestsExpression('/prefetch/basket'), $requests + 1));
        $page->waitForFunction('() => '.self::hasSnapshot('/prefetch/basket'));

        $page->goBack();
        $page->waitForFunction(\sprintf('() => %s === %d', self::requestsExpression('/prefetch/basket'), $requests + 2));
        $page->waitForFunction('() => !document.body.hasAttribute("data-phem-preloaded")');

        // The morph keeps the root element: its events work.
        $page->locator('#bump')->click();

        expect($page->locator('#bumps'))->toHaveExactText('1');
        self::assertSame('/prefetch/basket', parse_url($page->url(), \PHP_URL_PATH));
    }

    public function testAPageWithTheMorphRefreshSendsEventsAfterItLoadsAgain(): void
    {
        $page = $this->visit('/prefetch/basket');
        $page->locator('#bump')->click();
        expect($page->locator('#bumps'))->toHaveExactText('1');

        // A state that the server refuses (a deploy changed the secret): the server answers 409,
        // and the page loads again with a morph refresh of Turbo, which keeps the root element.
        $page->evaluate(<<<'JS'
            () => {
                const root = document.getElementById('phem-root')
                root.marked = true
                window.Stimulus.getControllerForElementAndIdentifier(root, 'phem').signature = 'refused'
                window.loaded = false
                document.addEventListener('turbo:load', () => (window.loaded = true), { once: true })
            }
            JS);
        $page->locator('#bump')->click();
        $page->waitForFunction('() => window.loaded');
        expect($page->locator('#bumps'))->toHaveExactText('0');
        self::assertTrue($page->evaluate("() => document.getElementById('phem-root').marked === true"), 'the morph keeps the root');

        // The page did not leave: its events go again.
        $page->locator('#bump')->click();

        expect($page->locator('#bumps'))->toHaveExactText('1');
    }

    public function testALinkPrefetchesOnHoverUnlessItTurnsThePrefetchOff(): void
    {
        $page = $this->visit('/prefetch');
        // Turbo sends turbo:before-prefetch when the pointer enters a link that it prefetches.
        $page->evaluate("() => { window.prefetched = []; document.addEventListener('turbo:before-prefetch', (e) => window.prefetched.push(new URL(e.target.href).pathname)) }");

        // The events come in order: the one of the help link comes after the one of the logout
        // link, if there is one.
        $page->locator('#logout-link')->hover();
        $page->locator('#help-link')->hover();
        $page->waitForFunction('() => window.prefetched.includes("/prefetch/help")');
        $page->waitForFunction('() => performance.getEntriesByType("resource").some((e) => new URL(e.name).pathname === "/prefetch/help")');

        self::assertSame(['/prefetch/help'], $page->evaluate('() => window.prefetched'));
        self::assertSame(0, $this->requests($page, '/prefetch/logout'));
    }

    // A JS expression: Turbo has a snapshot of the page of the path.
    private static function hasSnapshot(string $path): string
    {
        return \sprintf('window.Turbo.session.view.snapshotCache.has(new URL(%s, location.href))', json_encode($path));
    }

    // The requests of the browser to the path.
    private function requests(PageInterface $page, string $path): int
    {
        return $page->evaluate('() => '.self::requestsExpression($path));
    }

    // A JS expression: the number of the requests of the browser to the path.
    private static function requestsExpression(string $path): string
    {
        return \sprintf('performance.getEntriesByType("resource").filter((e) => new URL(e.name).pathname === %s).length', json_encode($path));
    }
}
