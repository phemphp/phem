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
 * The `<Suspense>` boundaries that load with an event: the user can use the page while they load.
 */
final class LoadsTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): the kernel client takes one request
     * at a time.
     */
    private const URL = 'http://localhost:8001';

    private string $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->room = 'loads-'.bin2hex(random_bytes(4));
    }

    /**
     * Ends the loads that still run: each one takes a thread of the server.
     */
    protected function tearDown(): void
    {
        foreach (['sales', 'notes', 'cart', 'chart', '2026', '2027', '2028', 'other-sales', 'other-notes'] as $part) {
            $this->end($part);
        }

        parent::tearDown();
    }

    public function testThePageTakesTheEventsWhileABoundaryLoads(): void
    {
        $page = $this->openBoard();

        // The boundary still loads. Each click takes the lock of the session.
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('2 likes');
        $page->locator('#note')->fill('Call Ada');
        expect($page->locator('#report-wait'))->toBeVisible();

        $this->end('sales', 'Sales rose');

        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
        expect($page->locator('#like'))->toHaveText('2 likes');
        expect($page->locator('#note'))->toHaveValue('Call Ada');

        // The page has the state of both, and the session has the clicks.
        $page->locator('#star')->click();
        expect($page->locator('#star'))->toHaveText('1 stars');
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('3 likes');
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
    }

    public function testTheContentShowsWhatAClickChanged(): void
    {
        $page = $this->openBoard();

        $page->locator('#next')->click();
        expect($page->locator('#report-wait'))->toHaveText('Loading the report of 2027…');
        $this->end('sales', 'Sales rose');

        expect($page->locator('#sales'))->toHaveText('Sales rose in 2027');
        expect($page->locator('#title'))->toHaveText('Report of 2027, 0 pushes');
        $page->locator('#next')->click();
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2028');
    }

    public function testABoundaryCanLeaveThePageWhileItLoads(): void
    {
        $page = $this->openBoard();

        $page->locator('#toggle-report')->click();
        expect($page->locator('#report-wait'))->toHaveCount(0);
        $dropped = $page->evaluateHandle('() => ({ load: new Promise((resolve) => document.addEventListener("phem:drop", resolve, { once: true })) })');
        $this->end('sales', 'Sales rose');
        $page->evaluate('({ load }) => load.then(() => true)', $dropped);
        expect($page->locator('#sales'))->toHaveCount(0);

        // It loads when it shows again.
        $page->locator('#toggle-report')->click();
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
    }

    public function testABoundaryThatLoadedLoadsAgainWhenItShowsAgain(): void
    {
        $page = $this->openBoard();
        $this->end('sales', 'Sales rose');
        expect($page->locator('#sales'))->toBeVisible();

        $page->locator('#toggle-report')->click();
        expect($page->locator('#sales'))->toHaveCount(0);
        $page->locator('#toggle-report')->click();
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
    }

    /**
     * With a key, the new value is another boundary: its slow content renders beside the page too.
     */
    public function testABoundaryWithANewKeyLoadsBesideThePage(): void
    {
        $page = $this->openBoard();
        $page->locator('#toggle-year')->click();
        expect($page->locator('#year-wait'))->toHaveText('Loading 2026…');

        $page->locator('#next')->click();
        expect($page->locator('#year-wait'))->toHaveText('Loading 2027…');
        $this->end('2026', 'The old year');
        $this->end('2027', 'The new year');
        expect($page->locator('#year'))->toHaveText('The new year');

        $page->locator('#next')->click();
        expect($page->locator('#year-wait'))->toHaveText('Loading 2028…');
        expect($page->locator('#year'))->toHaveCount(0);
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $this->end('2028', 'The last year');
        expect($page->locator('#year'))->toHaveText('The last year');
    }

    public function testTwoBoundariesLoadAtTheSameTime(): void
    {
        $page = $this->openBoard();

        $page->locator('#toggle-cart')->click();
        expect($page->locator('#cart-wait'))->toBeVisible();
        $this->end('cart');
        expect($page->locator('#cart'))->toHaveText('0 items');
        expect($page->locator('#report-wait'))->toBeVisible();

        $this->end('sales', 'Sales rose');
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
        expect($page->locator('#cart'))->toHaveText('0 items');
        $page->locator('#add')->click();
        expect($page->locator('#cart'))->toHaveText('1 items');
    }

    public function testABoundaryInTheContentLoadsAfterIt(): void
    {
        $page = $this->openBoard();
        $page->locator('#like')->click();
        $this->end('sales', 'Sales rose');
        expect($page->locator('#notes-wait'))->toBeVisible();

        $page->locator('#star')->click();
        expect($page->locator('#star'))->toHaveText('1 stars');
        $this->end('notes', 'North first');

        expect($page->locator('#notes'))->toHaveText('North first');
        expect($page->locator('#star'))->toHaveText('1 stars');
    }

    public function testTheErrorSlotShowsWhatAClickChanged(): void
    {
        $page = $this->openBoard();
        $page->locator('#toggle-chart')->click();
        expect($page->locator('#chart-wait'))->toBeVisible();

        $page->locator('#next')->click();
        expect($page->locator('#report-wait'))->toHaveText('Loading the report of 2027…');
        $this->end('chart', 'The chart service is down.');

        expect($page->locator('#chart-error'))->toHaveText('No chart for 2027.');
        expect($page->locator('.phem-error'))->toHaveCount(0);
    }

    /**
     * The content read its data before the event, and could not hear it.
     */
    public function testTheContentLoadsAgainAfterAnEventThatItListensTo(): void
    {
        $page = $this->openBoard();
        $page->locator('#toggle-cart')->click();
        expect($page->locator('#cart-wait'))->toBeVisible();
        $this->guestbook()->waitForEntry($this->room.'-cart-started');

        $page->locator('#add')->click();
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $this->end('cart');

        expect($page->locator('#cart'))->toHaveText('1 items');
        $page->locator('#add')->click();
        expect($page->locator('#cart'))->toHaveText('2 items');
    }

    public function testAPushOfAnotherBrowserShowsAfterTheLoad(): void
    {
        $page = $this->openBoard();
        $this->waitForStream($page);

        $other = $this->openBoard();
        $other->locator('#push')->click();
        expect($other->locator('#pushes'))->toHaveText('1 pushes');
        expect($page->locator('[data-phem-push-pending]'))->toHaveCount(1);
        $this->end('sales', 'Sales rose');

        expect($page->locator('#title'))->toHaveText('Report of 2026, 1 pushes');
        expect($page->locator('#pushes'))->toHaveText('1 pushes');
        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
    }

    public function testAVisitLeavesALoadBehind(): void
    {
        $page = $this->openBoard();
        $page->locator('#other')->click();
        $page->waitForURL('**-other');
        expect($page->locator('#report-wait'))->toBeVisible();
        $this->end('sales', 'Sales of the first board');

        // The page of a Turbo visit loads with an event too.
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $this->end('other-sales', 'Sales of the other board');
        expect($page->locator('#sales'))->toHaveText('Sales of the other board in 2026');
        expect($page->locator('.phem-error'))->toHaveCount(0);
    }

    public function testALoadGoesAgainAfterTheConnectionWasLost(): void
    {
        $page = $this->openBoard();
        $this->guestbook()->waitForEntry($this->room.'-sales-started');
        $page->context()->setOffline(true);
        expect($page->locator('.phem-offline'))->toHaveCount(1);
        $page->locator('#like')->click();
        $this->end('sales', 'Sales rose');
        $page->context()->setOffline(false);

        expect($page->locator('#sales'))->toHaveText('Sales rose in 2026');
        expect($page->locator('#like'))->toHaveText('1 likes');
        expect($page->locator('.phem-error'))->toHaveCount(0);
    }

    /**
     * Opens the board in a new browser, while its report loads until end().
     */
    private function openBoard(): PageInterface
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $context->addInitScript(self::STREAMS_SCRIPT);

        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/suspense/loads/'.$this->room);
        expect($page->locator('#report-wait'))->toBeVisible();

        return $page;
    }

    private function end(string $part, string $text = 'Done'): void
    {
        $this->guestbook()->add($this->room.'-'.$part, $text);
    }

    private function guestbook(): Guestbook
    {
        return new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'));
    }
}
