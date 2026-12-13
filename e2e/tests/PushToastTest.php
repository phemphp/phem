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
 * A toast of a push (`$streams->toPage(...)->toast->info()`) in two browsers: the other browser
 * shows it after the refresh of the same push, and the browser of the event shows only its own
 * reply.
 */
final class PushToastTest extends E2eTestCase
{
    private const TOASTS = '#toasts [data-phem-toast]';

    public function testThePushedToastShowsInTheOtherBrowserAfterTheRefresh(): void
    {
        $room = 'room-'.bin2hex(random_bytes(4));
        $alice = $this->visit('/push-toast/'.$room);
        self::assertResponseIsSuccessful();
        $bob = $this->visitInNewBrowser('/push-toast/'.$room);
        $this->waitForStream($alice);
        $this->waitForStream($bob);

        // The stats of the page of Bob when his toast shows.
        $bob->evaluate('() => window.addEventListener("phem:toast", () => { window.statsAtToast = document.getElementById("stats").textContent })');

        $this->sign($alice, 'Hello');
        expect($alice->locator(self::TOASTS))->toHaveCount(1);
        expect($alice->locator(self::TOASTS))->toContainText('You signed');

        expect($bob->locator(self::TOASTS))->toHaveCount(1);
        expect($bob->locator(self::TOASTS))->toContainText('Guestbook');
        expect($bob->locator(self::TOASTS))->toContainText('Someone signed: Hello');
        self::assertSame('1 entries', $bob->evaluate('() => window.statsAtToast'));
        expect($bob->locator('#stats'))->toHaveExactText('1 entries');

        // Bob signs: the hub sends his push to Alice after her own push, so when his toast shows,
        // Alice got her own push too, and did not show it.
        $this->sign($bob, 'Hi');
        expect($alice->locator(self::TOASTS))->toHaveCount(2);
        expect($alice->locator(self::TOASTS)->first())->toContainText('Someone signed: Hi');
        expect($alice->locator(self::TOASTS)->last())->toContainText('You signed');
        expect($alice->locator('#stats'))->toHaveExactText('2 entries');
    }

    private function sign(PageInterface $page, string $text): void
    {
        $page->getByLabel('Message')->fill($text);
        $page->locator('#sign')->click();
    }
}
