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
 * A slow #[Async] handler: the user can use the page while it runs.
 */
final class AsyncTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): the kernel client takes one request
     * at a time.
     */
    private const URL = 'http://localhost:8001';

    public function testThePageTakesTheOtherEventsWhileAnAsyncHandlerRuns(): void
    {
        [$page, $room] = $this->openReport();

        $page->locator('#generate')->click();
        expect($page->locator('#wait'))->toBeVisible();
        expect($page->locator('#generate'))->toHaveAttribute('aria-disabled', 'true');

        // The handler still runs. Each click takes the lock of the session.
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('2 likes');
        $page->locator('#note')->fill('Call Ada');
        expect($page->locator('#generate'))->toHaveAttribute('aria-disabled', 'true');
        expect($page->locator('#generate'))->toHaveAttribute('aria-busy', 'true');
        // `phem:lock`: the second click does nothing.
        $page->locator('#generate')->click(['force' => true]);
        expect($page->locator('#wait'))->toBeVisible();
        expect($page->locator('#summary'))->toHaveText('');

        $this->endReport($room);

        expect($page->locator('#summary'))->toHaveText('Sales rose after 0 of 2 likes');
        expect($page->locator('#wait'))->toBeHidden();
        expect($page->locator('#like'))->toHaveText('2 likes');
        expect($page->locator('#note'))->toHaveValue('Call Ada');
        expect($page->locator('#generate'))->not()->toHaveAttribute('aria-disabled', 'true');

        // The session has the clicks: the handler did not write its old copy.
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('3 likes');
    }

    /**
     * The token of the push is the one of the event of the page before: that page can't show its
     * answer any more.
     */
    public function testAPushedToastShowsOnTheNextPageOfTheUser(): void
    {
        [$page, $room] = $this->openReport();
        $page->locator('#generate')->click();
        expect($page->locator('#wait'))->toBeVisible();

        $page->locator('#reports')->click();
        expect($page->locator('h1'))->toHaveText('Reports');
        $this->waitForStream($page);
        $this->waitForControllers($page);
        $this->endReport($room);

        expect($page->locator('#toasts [data-phem-toast]'))->toHaveCount(1);
        expect($page->locator('#toasts [data-phem-toast]'))->toContainText('A new report is ready.');
    }

    public function testTheBackButtonShowsAButtonWithNoLock(): void
    {
        [$page, $room] = $this->openReport();
        $page->locator('#generate')->click();
        expect($page->locator('#wait'))->toBeVisible();
        $page->locator('#reports')->click();
        expect($page->locator('h1'))->toHaveText('Reports');

        $page->goBack();

        // The handler of the page before still runs, but its answer does not come to this page.
        expect($page->locator('#generate'))->toBeVisible();
        expect($page->locator('#wait'))->toBeHidden();
        expect($page->locator('[aria-busy], [aria-disabled]'))->toHaveCount(0);

        $this->endReport($room);
        $page->locator('#generate')->click();
        expect($page->locator('#summary'))->toHaveText('Sales rose after 0 of 0 likes');
    }

    /**
     * Opens the page of a report whose handler runs until endReport().
     *
     * @return array{0: PageInterface, 1: string} the page, and the room of its report
     */
    private function openReport(): array
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $context->addInitScript(self::STREAMS_SCRIPT);

        $room = 'async-'.bin2hex(random_bytes(4));
        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/async/report/'.$room);

        return [$page, $room];
    }

    private function endReport(string $room): void
    {
        new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'))->add($room, 'Sales rose');
    }
}
