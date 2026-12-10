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
 * The browser events of a redirect (see FlashPages.phem): the next page shows them one time, for
 * a Turbo visit and for a full page load.
 */
final class FlashTest extends E2eTestCase
{
    private const TOASTS = '#toasts [data-phem-toast]';

    public function testAToastOfAHandlerShowsAfterTheRedirect(): void
    {
        $page = $this->visit('/flash/item');
        self::assertResponseIsSuccessful();

        $page->locator('#delete')->click();

        expect($page->locator('h1'))->toHaveExactText('Items');
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('The item is deleted.');
        expect($page->locator(self::TOASTS))->toHaveAttribute('data-type', 'success');
        self::assertSame('/flash', parse_url($page->url(), \PHP_URL_PATH));
    }

    public function testACustomEventSurvivesTheRedirect(): void
    {
        $page = $this->visit('/flash/item');
        // A Turbo visit keeps the window.
        $page->evaluate("() => { window.deleted = []; window.addEventListener('phem:item-deleted', (e) => window.deleted.push(e.detail)) }");

        $page->locator('#delete')->click();
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        $this->wait($page, 200);

        self::assertSame([['id' => 7]], $page->evaluate('window.deleted'));
    }

    public function testAToastShowsAfterARedirectToAFullPageLoad(): void
    {
        $page = $this->visit('/flash/item');
        $page->evaluate('() => { window.before = true }');

        $page->locator('#archive')->click();

        expect($page->locator('h1'))->toHaveExactText('Archive');
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('The item is archived.');
        self::assertNull($page->evaluate('window.before ?? null'), 'a full page load');
    }

    public function testAToastOfAMountRedirectShowsAfterAFullLoad(): void
    {
        $page = $this->visit('/flash/guard');

        expect($page->locator('h1'))->toHaveExactText('Items');
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('Your cart is empty.');
        self::assertFalse($page->evaluate('document.getElementById("phem-root").hasAttribute("data-phem-flash")'), 'the Turbo snapshot does not keep the attribute');
        self::assertSame('/flash', parse_url($page->url(), \PHP_URL_PATH));
    }

    public function testAToastOfAMountRedirectShowsAfterATurboVisit(): void
    {
        $page = $this->visit('/flash');
        expect($page->locator('h1'))->toHaveExactText('Items');
        $page->evaluate('() => { window.before = true }');

        $page->locator('#guard-link')->click();

        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('Your cart is empty.');
        self::assertTrue($page->evaluate('window.before ?? null'), 'a Turbo visit');
    }

    public function testTheToastDoesNotShowAgain(): void
    {
        $page = $this->visit('/flash/item');
        $page->locator('#delete')->click();
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        $page->evaluate("() => { window.shown = 0; window.addEventListener('phem:toast', () => window.shown++) }");

        // The snapshot of the Turbo cache, then a reload.
        $page->locator('#other-link')->click();
        expect($page->locator('h1'))->toHaveExactText('Other');
        $page->goBack();
        expect($page->locator('h1'))->toHaveExactText('Items');
        $this->wait($page, 300);

        self::assertSame(0, $page->evaluate('window.shown'));

        $page->reload();
        expect($page->locator('h1'))->toHaveExactText('Items');
        $this->wait($page, 300);

        expect($page->locator(self::TOASTS))->toHaveCount(0);
    }

    public function testAFlashOfASymfonyControllerShowsAsAToast(): void
    {
        $page = $this->visit('/flash/save');

        expect($page->locator('h1'))->toHaveExactText('Items');
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('Your profile is saved.');
        expect($page->locator(self::TOASTS))->toHaveAttribute('data-type', 'success');
        self::assertSame('/flash', parse_url($page->url(), \PHP_URL_PATH));
    }

    public function testAToastOfAMountThatRendersShowsOnThePage(): void
    {
        $page = $this->visit('/flash/welcome');

        expect($page->locator('h1'))->toHaveExactText('Welcome');
        expect($page->locator(self::TOASTS))->toHaveCount(1);
        expect($page->locator(self::TOASTS))->toContainText('Welcome back.');
        expect($page->locator(self::TOASTS))->toHaveAttribute('data-type', 'info');
        self::assertFalse($page->evaluate('document.getElementById("phem-root").hasAttribute("data-phem-flash")'), 'the Turbo snapshot does not keep the attribute');
    }

    private function wait(PageInterface $page, int $ms): void
    {
        $page->evaluate('(ms) => new Promise((resolve) => setTimeout(resolve, ms))', $ms);
    }
}
