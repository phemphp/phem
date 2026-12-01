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
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * `phem.pwa`: pwa_head() links the web app manifest and registers the service worker. With no
 * network, the worker shows the copy of a page that loaded, or the offline page. It keeps no copy
 * of a page that used the session, unless the page has `#[Page(offline: true)]`. The install
 * button (phem-install) shows the install dialog of the browser, and pwa_head() dispatches the
 * events of the PWA on document.
 */
final class PwaTest extends E2eTestCase
{
    private const URL = 'http://localhost:8001';

    /**
     * A `beforeinstallprompt` event of the browser. Headless Chromium never dispatches it, so the
     * page dispatches its own event. prompt() keeps its calls in window.prompts.
     */
    private const INSTALL_PROMPT = <<<'JS'
        (outcome) => {
            window.prompts = 0
            const event = new Event('beforeinstallprompt')
            event.prompt = () => { window.prompts++; return Promise.resolve() }
            event.userChoice = Promise.resolve({ outcome, platform: 'web' })
            window.dispatchEvent(event)
        }
        JS;

    /**
     * Keeps the events of the PWA in window.pwaEvents: the name, and the outcome of
     * `phem-install:choice`. A Turbo visit keeps window, so the list stays after a visit.
     */
    private const EVENTS = <<<'JS'
        () => {
            window.pwaEvents = []
            for (const name of ['phem:installable', 'phem:installed', 'phem:pwa-updated', 'phem-install:choice']) {
                document.addEventListener(name, (e) => window.pwaEvents.push(e.detail?.outcome ? name + ':' + e.detail.outcome : name))
            }
        }
        JS;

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

    public function testTheServiceWorkerKeepsNoPageThatUsedTheSession(): void
    {
        // Its own browser, as in the first test.
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/pwa/home');
        $page->waitForFunction('() => navigator.serviceWorker.controller !== null');

        // Both pages use the session. Only /pwa/notes has #[Page(offline: true)].
        $page->goto(self::URL.'/pwa/private');
        expect($page->locator('h1'))->toHaveText('Private');
        $page->goto(self::URL.'/pwa/notes');
        expect($page->locator('h1'))->toHaveText('Notes');

        // The response of /pwa/private came first, so the worker made its decision before the
        // copy of /pwa/notes.
        $page->waitForFunction(<<<'JS'
            () => caches.open("phem-pwa-pages").then((cache) => cache.match("/pwa/notes")).then(Boolean)
            JS);
        self::assertFalse($page->evaluate('() => caches.open("phem-pwa-pages").then((cache) => cache.match("/pwa/private")).then(Boolean)'));
        self::assertSame('no', $page->evaluate('() => fetch("/pwa/private").then((r) => r.headers.get("X-Phem-Pwa-Cache"))'));

        // No network: the copy of /pwa/notes, and the offline page for /pwa/private.
        $offline = static fn (RouteInterface $route) => $route->abort('internetdisconnected');
        $context->setOffline(true);
        $context->route('**/pwa/**', $offline);

        try {
            $page->goto(self::URL.'/pwa/notes');
            expect($page->locator('h1'))->toHaveText('Notes');

            $page->goto(self::URL.'/pwa/private');
            expect($page->locator('h1'))->toHaveText('Offline');
        } finally {
            $context->unroute('**/pwa/**', $offline);
            $context->setOffline(false);
        }
    }

    public function testTheInstallButtonShowsTheInstallDialog(): void
    {
        $page = $this->openPwaPage('/pwa/home');
        $button = $page->locator('#install');

        // The browser cannot install the app: the button stays hidden.
        expect($button)->toBeHidden();

        $page->evaluate(self::INSTALL_PROMPT, 'accepted');
        expect($button)->toBeVisible();
        self::assertSame(['phem:installable'], $page->evaluate('window.pwaEvents'));
        self::assertTrue($page->evaluate('window.phemInstallPrompt instanceof Event'));

        // A Turbo visit: the button of the next page gets the event of window.phemInstallPrompt.
        $page->locator('#other')->click();
        expect($page->locator('h1'))->toHaveText('Other');
        expect($page->locator('#install'))->toBeVisible();

        // The click shows the dialog one time, and the button is hidden after the dialog.
        $page->locator('#install')->click();
        $page->waitForFunction('() => window.pwaEvents.includes("phem-install:choice:accepted")');
        expect($page->locator('#install'))->toBeHidden();
        self::assertSame(1, $page->evaluate('window.prompts'));
        self::assertNull($page->evaluate('window.phemInstallPrompt'));
    }

    public function testTheInstallButtonGivesTheDismissedOutcome(): void
    {
        $page = $this->openPwaPage('/pwa/home');
        $page->evaluate(self::INSTALL_PROMPT, 'dismissed');

        $page->locator('#install')->click();
        $page->waitForFunction('() => window.pwaEvents.includes("phem-install:choice:dismissed")');

        // The browser gives one dialog for each event: the button stays hidden until the next one.
        expect($page->locator('#install'))->toBeHidden();
        self::assertSame(['phem:installable', 'phem-install:choice:dismissed'], $page->evaluate('window.pwaEvents'));
    }

    public function testTheInstalledAppHidesTheInstallButton(): void
    {
        $page = $this->openPwaPage('/pwa/home');
        $page->evaluate(self::INSTALL_PROMPT, 'accepted');
        expect($page->locator('#install'))->toBeVisible();

        // The user installed the app from the menu of the browser, not with the button. A
        // function: the client runs an expression that is not a function two times.
        $page->evaluate('() => { window.dispatchEvent(new Event("appinstalled")) }');

        expect($page->locator('#install'))->toBeHidden();
        self::assertSame(['phem:installable', 'phem:installed'], $page->evaluate('window.pwaEvents'));
        self::assertNull($page->evaluate('window.phemInstallPrompt'));
        self::assertSame(0, $page->evaluate('window.prompts'));
    }

    public function testANewServiceWorkerDispatchesPwaUpdated(): void
    {
        $page = $this->openPwaPage('/pwa/home');

        // The first worker takes control of the page: it is not an update.
        $page->waitForFunction('() => navigator.serviceWorker.controller !== null');
        self::assertSame([], $page->evaluate('window.pwaEvents'));

        // A worker with another script URL is a new version. It takes control at once.
        $page->evaluate('() => { navigator.serviceWorker.register("/pwa/sw.js?version=2", { scope: "/pwa/" }) }');
        $page->waitForFunction('() => navigator.serviceWorker.controller.scriptURL.endsWith("?version=2")');

        $page->waitForFunction('() => window.pwaEvents.includes("phem:pwa-updated")');
        self::assertSame(['phem:pwa-updated'], $page->evaluate('window.pwaEvents'));
    }

    /**
     * Opens a page of the real server in its own browser (see the first test), and keeps the
     * events of the PWA in window.pwaEvents.
     */
    private function openPwaPage(string $path): PageInterface
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $page = $this->track($context->newPage());
        $page->goto(self::URL.$path);
        $page->evaluate(self::EVENTS);

        return $page;
    }
}
