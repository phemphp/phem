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

use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The Back button after a logout (see HistoryPages.phem). The browser must not show the private
 * page again: not from the snapshots of the Turbo cache (Phem\BrowserHistory clears it in all
 * the tabs), and not from the HTTP cache of the browser (`no-store`, see
 * PrivatePageCacheListener).
 */
final class HistoryTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): the HTTP cache of the browser, and a
     * second tab (the kernel client routes the requests of its own page only).
     */
    private const URL = 'http://localhost:8001';

    public function testBackAfterALogoutHandlerDoesNotShowThePrivatePage(): void
    {
        $page = $this->logIn($this->visit('/history/login'));
        $page->evaluate("() => { window.cleared = 0; document.addEventListener('phem:history-cleared', () => window.cleared++) }");

        $page->locator('#log-out')->click();
        expect($page->locator('h1'))->toHaveExactText('Log in');
        // On turbo:load, after the render.
        $page->waitForFunction('() => window.cleared > 0');
        self::assertSame(1, $page->evaluate('window.cleared'));

        $this->assertBackShowsNoPrivatePage($page);
    }

    public function testBackAfterALogoutLinkDoesNotShowThePrivatePage(): void
    {
        $page = $this->logIn($this->visit('/history/login'));
        $page->evaluate('() => { window.before = true }');

        $page->locator('#log-out-link')->click();
        expect($page->locator('h1'))->toHaveExactText('Log in');
        self::assertTrue($page->evaluate('window.before ?? null'), 'a Turbo visit');

        $this->assertBackShowsNoPrivatePage($page);
    }

    /**
     * A full page load on the real server: Chromium keeps no response of a Playwright route in its
     * HTTP cache, so the kernel client cannot show this case.
     */
    public function testBackAfterAFullPageLogoutDoesNotShowThePrivatePage(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/history/login');
        $this->logIn($page);

        $page->locator('#log-out-reload')->click();
        expect($page->locator('h1'))->toHaveExactText('Log in');

        $this->assertBackShowsNoPrivatePage($page);
    }

    /**
     * The browser drops the cookie of BrowserHistory with the other cookies: the token comes in
     * the URL of the redirect, or in the header of the event answer.
     */
    #[DataProvider('clearSiteDataLogouts')]
    public function testALogoutWithClearSiteDataCookiesClearsTheHistory(string $logout): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/history/login');
        $this->logIn($page);
        $page->evaluate("() => { window.cleared = 0; document.addEventListener('phem:history-cleared', () => window.cleared++) }");

        $page->locator($logout)->click();
        expect($page->locator('h1'))->toHaveExactText('Log in');
        $page->waitForFunction('() => window.cleared > 0');

        self::assertSame(1, $page->evaluate('window.cleared'));
        self::assertSame('', parse_url($page->url(), \PHP_URL_QUERY) ?? '', 'the token is not in the address bar');
        $this->assertBackShowsNoPrivatePage($page);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function clearSiteDataLogouts(): iterable
    {
        yield 'a logout URL' => ['#log-out-clear-site-data'];
        yield 'an event' => ['#log-out-handler-clear-site-data'];
    }

    public function testALogoutInATabClearsTheTurboCacheOfTheOtherTabs(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        // The second tab leaves the private page: Turbo keeps a copy of it.
        $second = $this->track($context->newPage());
        $second->goto(self::URL.'/history/login');
        $this->logIn($second);
        $second->locator('#other-link')->click();
        expect($second->locator('h1'))->toHaveExactText('Other');
        $second->evaluate("() => { window.cleared = 0; document.addEventListener('phem:history-cleared', () => window.cleared++) }");

        // The first tab logs out, with the same cookies.
        $first = $this->track($context->newPage());
        $first->goto(self::URL.'/history/account');
        expect($first->locator('h1'))->toHaveExactText('Account');
        $first->locator('#log-out-link')->click();
        expect($first->locator('h1'))->toHaveExactText('Log in');

        $second->waitForFunction('() => window.cleared === 1');

        $second->goBack();

        expect($second->locator('h1'))->toHaveExactText('Log in');
        expect($second->locator('#secret'))->toHaveCount(0);
    }

    private function logIn(PageInterface $page): PageInterface
    {
        expect($page->locator('h1'))->toHaveExactText('Log in');

        $page->locator('#log-in')->click();

        expect($page->locator('h1'))->toHaveExactText('Account');
        expect($page->locator('#secret'))->toContainText('your balance is 1,234 EUR');

        return $page;
    }

    private function assertBackShowsNoPrivatePage(PageInterface $page): void
    {
        // Marks the heading of the login page: after Back, the page must show another heading.
        $page->evaluate('() => { document.querySelector("h1").dataset.beforeBack = "" }');

        $page->goBack();

        $heading = $page->locator('h1:not([data-before-back])');
        expect($heading)->toHaveCount(1);
        expect($heading)->toHaveExactText('Log in');
        expect($page->locator('#secret'))->toHaveCount(0);
    }
}
