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
 * A persistent layout (see PersistPages.phem): a visit between the pages that render it keeps
 * its state and its element (see phem_persist.js).
 */
final class PersistTest extends E2eTestCase
{
    public function testTheLayoutKeepsItsStateAndItsElementAcrossAVisit(): void
    {
        $page = $this->visit('/persist/one');
        $this->collapse($page);
        $this->mark($page);

        $page->locator('#to-two')->click();

        expect($page->locator('h1'))->toHaveExactText('Two');
        expect($page->locator('#section'))->toHaveExactText('Section two');
        expect($page->locator('#nav'))->toHaveAttribute('class', 'collapsed');
        self::assertTrue($this->isMarked($page), 'the same element');
    }

    public function testAJsOwnedElementAndAPermanentElementOfTheLayoutStay(): void
    {
        $page = $this->visit('/persist/one');
        expect($page->locator('#collapse'))->toBeVisible();
        $page->evaluate("() => { document.getElementById('widget').textContent = 'Owned by JS'; document.getElementById('player')._kept = true }");

        $page->locator('#to-two')->click();

        expect($page->locator('h1'))->toHaveExactText('Two');
        expect($page->locator('#widget'))->toHaveExactText('Owned by JS');
        expect($page->locator('#player'))->toHaveCount(1);
        self::assertTrue($page->evaluate("() => document.getElementById('player')._kept === true"), 'the same element');
    }

    public function testTheInnerScrollStaysAndTheWindowScrollsToTheTop(): void
    {
        $page = $this->visit('/persist/one');
        expect($page->locator('#collapse'))->toBeVisible();
        $page->evaluate("() => { document.getElementById('nav').scrollTop = 200; window.scrollTo(0, 500) }");
        $page->waitForFunction('() => window.scrollY === 500');

        // A click on a link would scroll the link into view first.
        $page->evaluate("() => window.Turbo.visit('/persist/two')");

        expect($page->locator('h1'))->toHaveExactText('Two');
        $page->waitForFunction('() => window.scrollY === 0');
        self::assertSame(200, $page->evaluate("() => document.getElementById('nav').scrollTop"));
    }

    public function testTheEventsOfThePageAndOfTheLayoutWorkAfterTheMorph(): void
    {
        $page = $this->visit('/persist/one');
        expect($page->locator('#collapse'))->toBeVisible();
        $page->locator('#to-two')->click();
        expect($page->locator('h1'))->toHaveExactText('Two');

        $page->locator('#increment')->click();
        expect($page->locator('#increment'))->toHaveExactText('Count 1');

        $this->collapse($page);
        $page->locator('#collapse')->click();
        expect($page->locator('#nav'))->toHaveAttribute('class', 'expanded');

        // The state of page two: the next event counts from 1.
        $page->locator('#increment')->click();
        expect($page->locator('#increment'))->toHaveExactText('Count 2');
        self::assertStringEndsWith('/persist/two', (string) $page->evaluate('() => location.pathname'));
    }

    public function testBackShowsTheOldPageWhenTheLayoutStateIsTheSame(): void
    {
        $page = $this->visit('/persist/one');
        expect($page->locator('#collapse'))->toBeVisible();
        $page->locator('#to-two')->click();
        expect($page->locator('h1'))->toHaveExactText('Two');
        $this->mark($page);

        $page->goBack();

        expect($page->locator('h1'))->toHaveExactText('One');
        expect($page->locator('#section'))->toHaveExactText('Section one');
        self::assertTrue($this->isMarked($page), 'the same element');

        $page->goForward();

        expect($page->locator('h1'))->toHaveExactText('Two');
    }

    public function testBackAndForwardKeepTheCurrentLayoutState(): void
    {
        $page = $this->visit('/persist/one');
        expect($page->locator('#collapse'))->toBeVisible();
        $page->locator('#to-two')->click();
        expect($page->locator('h1'))->toHaveExactText('Two');
        $this->collapse($page);
        $this->mark($page);

        $page->goBack();

        expect($page->locator('h1'))->toHaveExactText('One');
        expect($page->locator('#section'))->toHaveExactText('Section one');
        expect($page->locator('#nav'))->toHaveAttribute('class', 'collapsed');
        self::assertTrue($this->isMarked($page), 'the same element');

        $page->locator('#collapse')->click();
        expect($page->locator('#nav'))->toHaveAttribute('class', 'expanded');

        $page->goForward();

        expect($page->locator('h1'))->toHaveExactText('Two');
        expect($page->locator('#nav'))->toHaveAttribute('class', 'expanded');
        self::assertTrue($this->isMarked($page), 'the same element');

        // The root runs as page two.
        $page->locator('#increment')->click();
        expect($page->locator('#increment'))->toHaveExactText('Count 1');
    }

    public function testAVisitToAPageWithoutTheLayoutReplacesTheBody(): void
    {
        $page = $this->visit('/persist/one');
        $this->collapse($page);
        $this->mark($page);

        $page->locator('#to-plain')->click();

        expect($page->locator('h1'))->toHaveExactText('Plain');
        expect($page->locator('#nav'))->toHaveCount(0);

        $page->goBack();

        expect($page->locator('h1'))->toHaveExactText('One');
        expect($page->locator('#nav'))->toHaveAttribute('class', 'collapsed');
        self::assertFalse($this->isMarked($page), 'the element of the snapshot');

        // The layout still works.
        $page->locator('#collapse')->click();
        expect($page->locator('#nav'))->toHaveAttribute('class', 'expanded');
    }

    private function collapse(PageInterface $page): void
    {
        $page->locator('#collapse')->click();
        expect($page->locator('#nav'))->toHaveAttribute('class', 'collapsed');
    }

    private function mark(PageInterface $page): void
    {
        $page->evaluate("() => { document.getElementById('nav')._kept = true }");
    }

    private function isMarked(PageInterface $page): bool
    {
        return true === $page->evaluate("() => document.getElementById('nav')._kept === true");
    }
}
