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
 * The `<Head>` tags of a page: the title and the meta tags in the browser.
 */
final class HeadTest extends E2eTestCase
{
    public function testTheTitleOfThePageReplacesTheTitleOfTheDocument(): void
    {
        $page = $this->visit('/head');
        self::assertResponseIsSuccessful();

        expect($page)->toHaveTitle('(3) Inbox');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }

    public function testAnEventUpdatesTheTitleAndTheMetaTags(): void
    {
        $page = $this->visit('/head');
        $page->evaluate('() => { window.loaded = true }');

        $page->locator('#read')->click();
        expect($page->locator('#unread'))->toHaveExactText('2');

        expect($page)->toHaveTitle('(2) Inbox');
        self::assertSame('2 unread messages', $page->evaluate('() => document.querySelector("meta[name=description]").content'));
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("meta[name=description]").length'));
        self::assertTrue($page->evaluate('() => window.loaded === true'), 'no reload');
    }

    public function testTheTitleOfThePageComesBackWhenADeeperComponentGoesAway(): void
    {
        $page = $this->visit('/head/reader');
        expect($page)->toHaveTitle('Hello');

        $page->locator('#close')->click();
        expect($page->locator('#reader'))->toHaveCount(0);

        expect($page)->toHaveTitle('Inbox');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }

    public function testABoundaryThatLoadsUpdatesTheTitle(): void
    {
        $page = $this->visit('/head/lazy');
        self::assertResponseIsSuccessful();

        expect($page->locator('#report'))->toBeVisible();
        expect($page)->toHaveTitle('Report ready');
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll("title").length'));
    }
}
