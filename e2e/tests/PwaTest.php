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

use Playwright\Network\RouteInterface;

use function Playwright\Testing\expect;

/**
 * `phem.pwa`: pwa_head() links the web app manifest and registers the service worker. With no
 * network, the worker shows the copy of a page that loaded, or the offline page.
 */
final class PwaTest extends E2eTestCase
{
    private const URL = 'http://localhost:8001';

    public function testTheServiceWorkerShowsTheCopyOfAPageOrTheOfflinePage(): void
    {
        // Its own browser: the worker and its caches stay in this test. The app on port 8001 is a
        // real server (see Caddyfile): Playwright cannot send the fetch of the worker script to
        // the kernel.
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/pwa/home');

        expect($page->locator('link[rel="manifest"]'))->toHaveAttribute('href', '/pwa/manifest.webmanifest');
        self::assertSame('Phem e2e', $page->evaluate('fetch("/pwa/manifest.webmanifest").then((r) => r.json()).then((m) => m.name)'));

        // The worker installs (it keeps the offline page), then controls the page.
        $page->waitForFunction('() => navigator.serviceWorker.controller !== null');

        // A Turbo visit: the worker keeps a copy of the page.
        $page->locator('#other')->click();
        expect($page->locator('h1'))->toHaveText('Other');
        $page->waitForFunction(<<<'JS'
            () => caches.open("phem-pwa-pages").then((cache) => cache.match("/pwa/other")).then(Boolean)
            JS);

        // No network: the browser and the requests of the worker fail.
        $offline = static fn (RouteInterface $route) => $route->abort('internetdisconnected');
        $context->setOffline(true);
        $context->route('**/pwa/**', $offline);

        try {
            $page->goto(self::URL.'/pwa/other');
            expect($page->locator('h1'))->toHaveText('Other');

            $page->goto(self::URL.'/pwa/never-loaded');
            expect($page->locator('h1'))->toHaveText('Offline');
        } finally {
            $context->unroute('**/pwa/**', $offline);
            $context->setOffline(false);
        }
    }
}
