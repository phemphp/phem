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
 * The client and the server together, in a real browser: the events, the morph and the pushes
 * of the Mercure hub.
 */
final class SmokeTest extends E2eTestCase
{
    public function testClickUpdatesTheCountWithNoReload(): void
    {
        $page = $this->visit('/counter');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.loaded = true }');

        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('1');

        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('2');

        // The page did not load again: the window keeps its variable, and the last request of
        // the browser is the event, not a Turbo visit of the page.
        self::assertTrue($page->evaluate('() => window.loaded === true'));
        self::assertSame('POST', $this->getLastRequest()?->getMethod());
        self::assertSame('1', $this->getLastRequest()->headers->get('X-Phem-Event'));
    }

    public function testAPageLoadsOnlyTheFilesOfTheClientThatItNeeds(): void
    {
        $files = "() => [...new Set(performance.getEntriesByType('resource').map(({ name }) => /phem_(controller|shared|modal_route|upload|stream_targets|offline_queue)(?=[-.])/.exec(name)?.[1]).filter(Boolean))].sort().join(' ')";

        $page = $this->visit('/counter');
        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('1');
        self::assertSame('controller shared', $page->evaluate($files));

        // The markup of the page has a `phem:modal` link: no click is necessary.
        $page = $this->visit('/modal-list');
        $page->waitForFunction("() => performance.getEntriesByType('resource').some(({ name }) => name.includes('phem_modal_route'))");
        self::assertSame('controller modal_route shared', $page->evaluate($files));
    }

    public function testTheSignedStateStaysInMemoryAndTheBackButtonRestoresIt(): void
    {
        $page = $this->visit('/counter');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.loaded = true }');

        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('1');
        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('2');
        self::assertFalse($page->evaluate("() => document.getElementById('phem-root').hasAttribute('data-phem-state-value')"), 'the state is not in the DOM');
        self::assertFalse($page->evaluate("() => document.getElementById('phem-root').hasAttribute('data-phem-signature-value')"), 'the signature is not in the DOM');

        // A Turbo visit caches the page with its state, and the Back button restores the snapshot.
        $page->evaluate("() => window.Turbo.visit('/scroll/keep/room-'+Math.random().toString(16).slice(2))");
        // Turbo caches the page when the new page renders: the URL changes before.
        expect($page->locator('#thread'))->toBeVisible();
        $page->goBack();
        $page->waitForURL('**/counter');
        expect($page->locator('#count'))->toHaveExactText('2');

        // The restored page sends the state of its snapshot: the server counts from 2.
        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('3');
        self::assertTrue($page->evaluate('() => window.loaded === true'));
    }

    public function testSignInOneBrowserShowsUpInTheOther(): void
    {
        $room = 'room-'.bin2hex(random_bytes(4));
        $alice = $this->visit('/guestbook/'.$room);
        self::assertResponseIsSuccessful();
        $bob = $this->visitInNewBrowser('/guestbook/'.$room);

        // Bob gets the pushes only when his EventSource is open.
        $this->waitForStream($bob);

        $alice->getByLabel('Message')->fill('Hello from Alice');
        $alice->locator('#sign')->click();
        expect($alice->locator('#entries li'))->toHaveExactText('Hello from Alice');

        expect($bob->locator('#entries li'))->toHaveExactText('Hello from Alice');
    }

    public function testALinkToTheHashOfThePageStartsNoVisit(): void
    {
        $page = $this->visit('/counter');
        self::assertResponseIsSuccessful();

        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveText('1');

        $page->evaluate("() => { window.visits = 0; document.addEventListener('turbo:visit', () => window.visits++) }");
        $page->locator('#top')->click();
        $page->evaluate('() => new Promise((resolve) => setTimeout(resolve, 300))');

        // The browser does its native jump. With no guard, Turbo 8 would load the page again.
        self::assertSame(0, $page->evaluate('window.visits'));
        expect($page->locator('#count'))->toHaveText('1');
        expect($page->locator('#top'))->toBeFocused();
    }

    public function testMorphKeepsTheNodesOutsideTheChangedComponent(): void
    {
        $page = $this->visit('/counter');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { document.getElementById("count").marked = true; document.getElementById("increment").marked = true }');

        // The event of <Tally> renders only <Tally>: the count of the page is the same node.
        $page->locator('#hit')->click();
        expect($page->locator('#hits'))->toHaveExactText('1');
        self::assertTrue($page->evaluate('() => document.getElementById("count").marked === true'));

        // The event of the page morphs the page: the button is the same node, with the new count.
        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveExactText('1');
        self::assertTrue($page->evaluate('() => document.getElementById("increment").marked === true'));
        expect($page->locator('#hits'))->toHaveExactText('1');
    }
}
