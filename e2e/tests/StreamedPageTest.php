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

use function Playwright\Testing\expect;

/**
 * A page that streams a `<Suspense>`: the user can use the page before the end of the stream.
 */
final class StreamedPageTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): the kernel client sends a response at
     * its end, so the browser would get no stream.
     */
    private const URL = 'http://localhost:8001';

    public function testTheEventsOfTheUserGoWhenTheStreamEnds(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $room = 'streamed-'.bin2hex(random_bytes(4));
        $page = $this->track($context->newPage());
        // `commit`: the page loads until the stream ends.
        $page->goto(self::URL.'/suspense/streamed/'.$room, ['waitUntil' => 'commit']);
        expect($page->locator('#fallback'))->toBeVisible();
        $page->waitForFunction('() => window.phemEarlyEvents !== undefined');

        $page->locator('#like span')->click();
        $page->locator('#like span')->click();
        $page->locator('#note')->fill('Call Ada');
        $page->locator('#note')->press('Enter');
        $page->locator('#filter')->fill('ada');

        expect($page->locator('#like'))->toHaveAttribute('aria-busy', 'true');
        expect($page->locator('#like'))->toHaveText('0 likes');
        expect($page->locator('#fallback'))->toBeVisible();

        // The report renders now, and the stream ends.
        new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'))->add($room, 'Sales rose');

        expect($page->locator('#report'))->toHaveText('Sales rose');
        expect($page->locator('#like'))->toHaveText('2 likes');
        expect($page->locator('#notes'))->toHaveText('Call Ada');
        expect($page->locator('#note'))->toHaveValue('');
        expect($page->locator('#filtered'))->toHaveText('ada');
        expect($page->locator('[aria-busy]'))->toHaveCount(0);
        expect($page->locator('[data-phem-early-events]'))->toHaveCount(0);

        // The next event goes at once.
        $page->locator('#like span')->click();
        expect($page->locator('#like'))->toHaveText('3 likes');
    }
}
