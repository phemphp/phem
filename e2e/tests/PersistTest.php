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

use App\Database;
use App\Guestbook;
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

    /**
     * The load and the click of the first page still run when the user visits the second one.
     */
    public function testTheLayoutDoesNotStayBusyAfterAVisit(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $room = 'slow-'.bin2hex(random_bytes(4));
        $page = $this->track($context->newPage());
        // The real server: the kernel client takes one request at a time.
        $page->goto('http://localhost:8001/persist/slow/one/'.$room);
        $this->mark($page, '.layout');
        expect($page->locator('phem-suspense[aria-busy]'))->toHaveCount(2);
        $page->locator('#sync')->click();
        expect($page->locator('#syncing'))->toBeVisible();

        $page->locator('#to-two')->click();
        expect($page->locator('h1'))->toHaveExactText('Two');
        self::assertTrue($this->isMarked($page, '.layout'), 'the same element');

        // The button works again, and the boundaries load for the second page.
        expect($page->locator('#syncing'))->toBeHidden();
        expect($page->locator('#sync'))->not()->toHaveAttribute('aria-disabled', 'true');
        expect($page->locator('phem-suspense[aria-busy]'))->toHaveCount(2);

        $guestbook = new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'));
        $guestbook->add($room.'-sales', 'fail');
        $guestbook->add($room.'-orders', 'fail');
        $guestbook->add($room.'-sync', 'Done');

        // The loads failed: the fallbacks stay, and nothing loads any more.
        expect($page->locator('.phem-error'))->toBeVisible();
        expect($page->locator('[aria-busy]'))->toHaveCount(0);
        expect($page->locator('#orders-wait'))->toBeVisible();
        $page->locator('#sync')->click();
        expect($page->locator('#sync'))->toHaveExactText('1 synced');
    }

    private function collapse(PageInterface $page): void
    {
        $page->locator('#collapse')->click();
        expect($page->locator('#nav'))->toHaveAttribute('class', 'collapsed');
    }

    private function mark(PageInterface $page, string $selector = '#nav'): void
    {
        $page->evaluate('(selector) => { document.querySelector(selector)._kept = true }', $selector);
    }

    private function isMarked(PageInterface $page, string $selector = '#nav'): bool
    {
        return true === $page->evaluate('(selector) => document.querySelector(selector)._kept === true', $selector);
    }
}
