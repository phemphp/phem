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

use Playwright\Dialog\DialogInterface;
use Playwright\Network\RouteInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * A lazy `phem-confirm` (see ConfirmPage.phem): a click before the file of the controller loads
 * sends no event. The event waits, and the dialog or window.confirm() asks when the controller
 * connects.
 */
final class ConfirmTest extends E2eTestCase
{
    private const string FILE = '**/phem_confirm_controller*.js';

    /** The request of the file of the controller, while the test holds it. */
    private ?RouteInterface $held = null;
    private ?\Closure $hold = null;

    public function testAClickBeforeTheControllerLoadsAsksWhenItLoads(): void
    {
        $page = $this->visitWithHeldController();

        $page->locator('#remove-2')->click();

        // The `phem` controller holds the event in the dispatch of the click.
        self::assertSame(0, $page->evaluate('window.queued'));
        expect($page->locator('#confirm'))->toBeHidden();
        expect($page->locator('#items li'))->toHaveCount(3);

        $this->loadController($page);

        expect($page->locator('#confirm'))->toBeVisible();
        expect($page->locator('#confirm-message'))->toHaveText('Delete Second?');
        expect($page->locator('#confirm-accept'))->toHaveText('Delete');

        $page->locator('#confirm-accept')->click();

        expect($page->locator('#items li'))->toHaveCount(2);
        expect($page->locator('#item-2'))->toHaveCount(0);
        self::assertSame(1, $page->evaluate('window.queued'));
    }

    public function testACancelAfterTheLoadSendsNoEvent(): void
    {
        $page = $this->visitWithHeldController();

        $page->locator('#remove-2')->click();
        $this->loadController($page);
        expect($page->locator('#confirm'))->toBeVisible();

        $page->locator('#confirm-back')->click();

        expect($page->locator('#confirm'))->toBeHidden();
        // The drop runs in the `close` event of the dialog: it came.
        self::assertSame(0, $page->evaluate('window.queued'));
        expect($page->locator('#items li'))->toHaveCount(3);
    }

    public function testAClickBeforeTheControllerLoadsAsksWithWindowConfirmWhenItLoads(): void
    {
        $page = $this->visitWithHeldController();
        $messages = [];
        $page->events()->onDialog(static function (DialogInterface $dialog) use (&$messages): void {
            $messages[] = $dialog->message();
            $dialog->accept();
        });

        $page->locator('#clear')->click();

        self::assertSame(0, $page->evaluate('window.queued'));
        expect($page->locator('#items li'))->toHaveCount(3);

        $this->loadController($page);

        expect($page->locator('#items li'))->toHaveCount(0);
        self::assertSame(['Delete all items?'], $messages);
        self::assertSame(1, $page->evaluate('window.queued'));
    }

    protected function tearDown(): void
    {
        try {
            if (null !== $this->hold) {
                static::getPlaywrightClient()->getPage()?->unroute(self::FILE, $this->hold);
            }

            // The page does not keep a request with no answer.
            $this->held?->fallback();
        } finally {
            $this->hold = null;
            $this->held = null;

            parent::tearDown();
        }
    }

    /**
     * Visits the page and holds the request of the file of the lazy controller: the page has its
     * `phem` controller, but not the `phem-confirm` controller. window.queued counts the
     * `phem:queue` events.
     */
    private function visitWithHeldController(): PageInterface
    {
        $this->hold = function (RouteInterface $route): void {
            $this->held = $route;
        };

        // A route of the page: the kernel client answers the requests with a route of the page,
        // and the routes of the page run before the routes of the context. The last route runs
        // first, and its fallback() goes to the kernel client.
        static::getPlaywrightClient()->getPage()?->route(self::FILE, $this->hold);

        $page = $this->visit('/confirm');
        self::assertResponseIsSuccessful();
        $page->waitForFunction('() => window.Stimulus?.getControllerForElementAndIdentifier(document.querySelector(\'[data-controller~="phem"]\'), "phem")');
        $page->evaluate('() => { window.queued = 0; addEventListener("phem:queue", () => window.queued++) }');
        self::assertFalse($page->evaluate('() => !!window.Stimulus.getControllerForElementAndIdentifier(document.querySelector("#remove-2"), "phem-confirm")'));

        return $page;
    }

    /** Answers the held request: the file loads, and the controller connects. */
    private function loadController(PageInterface $page): void
    {
        // A command to the browser gives the events of the browser to the route handler.
        $end = microtime(true) + 10;

        while (null === $this->held) {
            if (microtime(true) > $end) {
                self::fail('The browser did not request the file of the phem-confirm controller.');
            }

            $page->evaluate('0');
        }

        $this->held->fallback();
        $this->held = null;
    }
}
