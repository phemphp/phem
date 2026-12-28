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

use Playwright\Exception\TimeoutException;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Client\PlaywrightKernelClient;
use Playwright\Symfony\Test\PlaywrightTestCase;

/**
 * A test in a real browser. visit() opens a page in the first browser, and visitInNewBrowser()
 * opens a page in another browser (its own cookies and storage), as another user.
 *
 * When a test fails, each page goes to var/failures/: a screenshot and the HTML of the DOM.
 */
abstract class E2eTestCase extends PlaywrightTestCase
{
    /** The controllers that are not connected: `name` on the element `tag`. */
    private const string NOT_CONNECTED = <<<'JS'
        () => window.Stimulus ? [...document.querySelectorAll('[data-controller]')].flatMap((el) =>
            el.dataset.controller.split(/\s+/).filter(Boolean)
                .filter((name) => !window.Stimulus.getControllerForElementAndIdentifier(el, name))
                .map((name) => `${name} on <${el.localName}>`)) : ['Stimulus (window.Stimulus is not set)']
        JS;

    /**
     * Keeps the open EventSource objects of the page in window.openStreams. It wraps the
     * EventSource class, so it does not depend on the phem controller.
     */
    protected const STREAMS_SCRIPT = <<<'JS'
        (() => {
            const Native = window.EventSource
            if (!Native) return
            const open = window.openStreams = new Set()
            window.EventSource = class extends Native {
                constructor(...args) {
                    super(...args)
                    this.addEventListener('open', () => open.add(this))
                    this.addEventListener('error', () => this.readyState === Native.OPEN || open.delete(this))
                }

                close() {
                    open.delete(this)
                    super.close()
                }
            }
        })()
        JS;

    /** @var list<PageInterface> */
    private array $pages = [];
    /** @var \WeakMap<PlaywrightKernelClient, true> the clients with the script of the streams */
    private \WeakMap $watched;

    protected function setUp(): void
    {
        parent::setUp();

        $this->watched = new \WeakMap();
    }

    protected function visit(string $path): PageInterface
    {
        return $this->open(static::getPlaywrightClient(), $path);
    }

    protected function visitInNewBrowser(string $path): PageInterface
    {
        return $this->open(static::createPlaywrightClient(), $path);
    }

    /**
     * Saves the page when the test fails, for a page that a test opens with no visit().
     */
    protected function track(PageInterface $page): PageInterface
    {
        if (!\in_array($page, $this->pages, true)) {
            $this->pages[] = $page;
        }

        return $page;
    }

    /**
     * Waits until each controller of the page is connected: a lazy controller of
     * controllers.json connects after the page loads. A controller that is not enabled in
     * controllers.json never connects: the test names it.
     */
    protected function waitForControllers(PageInterface $page): void
    {
        try {
            $page->waitForFunction('() => ('.self::NOT_CONNECTED.')().length === 0', null, ['timeout' => 10_000]);
        } catch (TimeoutException) {
            self::fail('These controllers did not connect: '.implode(', ', $page->evaluate(self::NOT_CONNECTED)).'.');
        }
    }

    /** Waits until the EventSource of the page is open: the hub accepted the cookie of the page. */
    protected function waitForStream(PageInterface $page): void
    {
        $page->waitForFunction('() => window.openStreams?.size > 0');
    }

    /**
     * Waits until the element and its descendants run no animation and the box of the element
     * stays the same for two frames: the end of an open, a close or a move. A fixed wait is too
     * short on a busy machine. It ignores an animation with no end.
     */
    protected function waitForAnimations(LocatorInterface $locator): void
    {
        $locator->evaluate(<<<'JS'
            async (el) => {
                const frame = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))
                const box = () => JSON.stringify(el.getBoundingClientRect())
                // An animation with no end (a spinner) never finishes.
                const animations = () => el.getAnimations({ subtree: true }).filter((animation) => animation.effect?.getComputedTiming().endTime !== Infinity)
                for (;;) {
                    await Promise.allSettled(animations().map((animation) => animation.finished))
                    const before = box()
                    await frame()
                    if (box() === before && animations().every((animation) => animation.playState !== 'running')) return
                }
            }
            JS);
    }

    protected function tearDown(): void
    {
        // Before the parent closes the pages.
        if ($this->status()->isFailure() || $this->status()->isError()) {
            $this->savePages();
        }

        $this->pages = [];

        parent::tearDown();
    }

    private function open(PlaywrightKernelClient $client, string $path): PageInterface
    {
        if (!isset($this->watched[$client])) {
            $client->context()?->addInitScript(self::STREAMS_SCRIPT);
            $this->watched[$client] = true;
        }

        // The first browser visits again with the same page.
        return $this->track($client->visit($path));
    }

    private function savePages(): void
    {
        $dir = \dirname(__DIR__).'/var/failures';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        foreach ($this->pages as $i => $page) {
            $name = \sprintf('%s/%s-%s-%d', $dir, (new \ReflectionClass($this))->getShortName(), $this->name(), $i);

            // Each file on its own: the HTML can help when the screenshot fails.
            try {
                file_put_contents($name.'.html', $page->content());
            } catch (\Throwable) {
                // The page is closed: nothing to save.
            }

            try {
                $page->screenshot($name.'.png', ['fullPage' => true]);
            } catch (\Throwable) {
                // The page is closed, or it is too large for a screenshot.
            }
        }
    }
}
