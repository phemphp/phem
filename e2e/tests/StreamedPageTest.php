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
        [$page, $room] = $this->openStreamedPage();

        $page->locator('#like span')->click();
        $page->locator('#like span')->click();
        $page->locator('#note')->fill('Call Ada');
        $page->locator('#note')->press('Enter');
        $page->locator('#filter')->fill('ada');

        expect($page->locator('#like'))->toHaveAttribute('aria-busy', 'true');
        expect($page->locator('#like'))->toHaveText('0 likes');
        expect($page->locator('#fallback'))->toBeVisible();

        $this->endStream($room);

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

    /**
     * A form with no `method` sends its fields in the URL when no handler gets its submit.
     */
    public function testAFormKeepsItsFieldsOutOfTheUrlWhenTheStreamFails(): void
    {
        [$page, $room] = $this->openStreamedPage();
        $url = $page->url();
        // As the server ends a stream that failed (see Phem\Http\PageStream).
        $page->evaluate('() => document.body.insertAdjacentHTML("beforeend", "<template data-phem-root-state data-phem-stream-error></template>")');
        $this->endStream($room);
        // The client ends the script when it starts.
        $page->waitForFunction('() => window.phemEarlyEvents === undefined');
        expect($page->locator('.phem-error'))->toHaveCount(0);

        $page->evaluate('() => { document.querySelector("#note").name = "note" }');
        $page->locator('#note')->fill('secret');
        $page->locator('#note')->press('Enter');

        expect($page->locator('.phem-error'))->toBeVisible();
        self::assertSame($url, $page->url());
        expect($page->locator('#note'))->toHaveValue('secret');
    }

    /**
     * Opens the page, and waits for its first chunk: the page loads until endStream().
     *
     * @return array{0: PageInterface, 1: string} the page, and the room of its report
     */
    private function openStreamedPage(): array
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $room = 'streamed-'.bin2hex(random_bytes(4));
        $page = $this->track($context->newPage());
        // `commit`: the page loads until the stream ends.
        $page->goto(self::URL.'/suspense/streamed/'.$room, ['waitUntil' => 'commit']);
        expect($page->locator('#fallback'))->toBeVisible();
        $page->waitForFunction('() => window.phemEarlyEvents !== undefined');

        return [$page, $room];
    }

    /**
     * The report renders now, and the stream ends.
     */
    private function endStream(string $room): void
    {
        new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'))->add($room, 'Sales rose');
    }
}
