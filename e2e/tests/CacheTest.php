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
 * A page with #[Cache] and a `<Suspense>`: the response holds the shell of the page, and the
 * browser loads the data of the user after the page.
 */
final class CacheTest extends E2eTestCase
{
    public function testTheBrowserLoadsTheDataOfTheUserAfterTheCachedPage(): void
    {
        $page = $this->visit('/cache/login');
        $page->locator('#log-in')->click();

        expect($page->locator('#shop'))->toBeVisible();
        expect($page->locator('#cart'))->toHaveExactText('Cart of Ada');
        expect($page->locator('#cart-fallback'))->toHaveCount(0);
        self::assertSame(0, $page->evaluate('() => document.querySelectorAll("phem-suspense").length'));
    }

    public function testAFullLoadOfTheCachedPageLoadsTheDataOfTheUser(): void
    {
        $page = $this->visit('/cache/login');
        $page->locator('#log-in')->click();
        expect($page->locator('#cart'))->toHaveExactText('Cart of Ada');

        // A full load, not a Turbo visit: the client loads the boundary after the first page load.
        $page = $this->visit('/cache/shop');
        self::assertResponseIsSuccessful();

        expect($page->locator('#cart'))->toHaveExactText('Cart of Ada');
        self::assertSame(0, $page->evaluate('() => document.querySelectorAll("phem-suspense").length'));
    }

    public function testTheResponseOfTheCachedPageHasNoDataOfTheUser(): void
    {
        $page = $this->visit('/cache/login');
        $page->locator('#log-in')->click();
        expect($page->locator('#cart'))->toHaveExactText('Cart of Ada');

        /** @var array{cacheControl: string, html: string} $response */
        $response = $page->evaluate('async () => { const r = await fetch("/cache/shop"); return { cacheControl: r.headers.get("Cache-Control"), html: await r.text() }; }');

        self::assertSame('public, s-maxage=60', $response['cacheControl']);
        self::assertStringContainsString('cart-fallback', $response['html']);
        self::assertStringNotContainsString('Ada', $response['html']);
    }
}
