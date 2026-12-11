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

namespace App\Tests\Bench;

use App\Tests\E2eTestCase;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The browser benchmark of a move on a board (`make bench-browser`), as in issue #39: a board of
 * cards with an actions menu, a context menu and an alert dialog each (see BenchBoardPage). A
 * click on "Move to Doing" in the actions menu of a card renders the board, and the handler
 * refreshes the browsers of the board (#[Broadcast]).
 *
 * For each size, it prints the median of the runs: the event requests of the browser (the event,
 * and the refresh of its own push), the morph events, the long animation frames, and the time
 * from the click to the end of the work of the push. The time includes the server: the kernel
 * runs in the PHPUnit process.
 */
final class BoardBench extends E2eTestCase
{
    private const array SIZES = [10, 34, 68];
    private const int RUNS = 7;

    /** Counts the work of the page from the click on a menu item (see measure()). */
    private const string RECORDER = <<<'JS'
        () => {
            const bench = window.bench = { clickedAt: null, settledAt: null, done: false, sends: 0, pushes: 0, morphElements: 0, morphAttributes: 0, frames: [] }
            const counting = () => bench.clickedAt !== null
            window.addEventListener('click', (event) => {
                if (event.target instanceof Element && event.target.closest('[role=menuitem]')) bench.clickedAt ??= performance.now()
            }, true)
            window.addEventListener('turbo:before-morph-element', () => counting() && bench.morphElements++, true)
            window.addEventListener('turbo:before-morph-attribute', () => counting() && bench.morphAttributes++, true)
            // A refresh has no `phem:send`: count the requests of the events.
            const fetch = window.fetch
            window.fetch = function (input, init) {
                if (counting() && new Headers(init?.headers).has('X-Phem-Event')) bench.sends++

                return fetch.apply(this, arguments)
            }
            document.addEventListener('phem:done', () => { if (counting()) bench.done = true }, true)
            // The pushes of the open streams, and of a stream that opens later (a new connection).
            const count = (source) => source.addEventListener('message', () => counting() && bench.pushes++)
            for (const source of window.openStreams) count(source)
            const Native = window.EventSource
            window.EventSource = class extends Native {
                constructor(...args) {
                    super(...args)
                    count(this)
                }
            }
            const keep = (entries) => {
                for (const entry of entries) bench.frames.push({ start: entry.startTime, duration: entry.duration })
            }
            bench.observer = new PerformanceObserver((list) => keep(list.getEntries()))
            bench.observer.observe({ type: 'long-animation-frame' })
            // The observer gets the entries later: results() takes the entries that wait.
            bench.flush = () => keep(bench.observer.takeRecords())
        }
        JS;

    /** The event, its push and the refresh of the push ended: the root runs and waits for nothing. */
    private const string SETTLED = <<<'JS'
        () => {
            const bench = window.bench
            if (!bench.done || bench.pushes === 0) return false

            const root = window.Stimulus.getControllerForElementAndIdentifier(document.querySelector('[data-controller~="phem"]'), 'phem')
            if (root.busy > 0 || root.refreshing > 0 || root.pushing > 0 || root.held.length > 0) return false

            bench.settledAt ??= performance.now()

            return true
        }
        JS;

    public function testMoveACard(): void
    {
        $rows = [];

        foreach (self::SIZES as $size) {
            $runs = [];

            for ($run = 0; $run < self::RUNS; ++$run) {
                $runs[] = $this->measure($size, \sprintf('b%d-%d-%s', $size, $run, bin2hex(random_bytes(3))));
            }

            $rows[] = ['cards' => $size] + self::median($runs);
        }

        self::report($rows);
    }

    /**
     * @return array<string, int|float>
     */
    private function measure(int $size, string $board): array
    {
        $page = $this->visit(\sprintf('/bench/board/%s/%d', $board, $size));
        $this->waitForControllers($page);
        $this->waitForStream($page);
        $page->evaluate(self::RECORDER);

        $page->getByRole('button', ['name' => 'Actions of card 0', 'exact' => true])->click();
        $page->getByRole('menuitem', ['name' => 'Move to Doing'])->click();
        $page->waitForFunction(self::SETTLED, null, ['timeout' => 30_000]);
        expect($page->locator('section[aria-label=Doing] #card-0'))->toBeVisible();

        return $this->results($page);
    }

    /**
     * @return array<string, int|float>
     */
    private function results(PageInterface $page): array
    {
        /** @var array{controllers: int, elements: int, sends: int, morphElements: int, morphAttributes: int, frames: list<float>, time: float} $bench */
        $bench = $page->evaluate(<<<'JS'
            async () => {
                const bench = window.bench
                // The frame of the last morph ends before the next frame.
                await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))
                bench.flush()
                const frames = bench.frames.filter((frame) => frame.start + frame.duration >= bench.clickedAt).map((frame) => frame.duration)

                return {
                    controllers: window.Stimulus.controllers.length,
                    elements: document.getElementsByTagName('*').length,
                    sends: bench.sends,
                    morphElements: bench.morphElements,
                    morphAttributes: bench.morphAttributes,
                    frames,
                    time: bench.settledAt - bench.clickedAt,
                }
            }
            JS);

        return [
            'controllers' => $bench['controllers'],
            'elements' => $bench['elements'],
            'requests' => $bench['sends'],
            'morphed elements' => $bench['morphElements'],
            'morphed attributes' => $bench['morphAttributes'],
            'long frames (ms)' => array_sum($bench['frames']),
            'longest frame (ms)' => [] === $bench['frames'] ? 0 : max($bench['frames']),
            'click to settled (ms)' => $bench['time'],
        ];
    }

    /**
     * @param non-empty-list<array<string, int|float>> $runs
     *
     * @return array<string, int|float>
     */
    private static function median(array $runs): array
    {
        $median = [];

        foreach (array_keys($runs[0]) as $metric) {
            $values = array_column($runs, $metric);
            sort($values);
            $median[$metric] = $values[intdiv(\count($values), 2)];
        }

        return $median;
    }

    /**
     * @param list<array<string, int|float>> $rows
     */
    private static function report(array $rows): void
    {
        $lines = ['', \sprintf('Move a card on a board (median of %d runs)', self::RUNS), ''];
        $lines[] = '| '.implode(' | ', array_keys($rows[0])).' |';
        $lines[] = '|'.str_repeat('---:|', \count($rows[0]));

        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', array_map(static fn (int|float $v): string => \is_float($v) ? number_format($v) : (string) $v, $row)).' |';
        }

        fwrite(\STDERR, implode("\n", $lines)."\n\n");
        self::assertNotEmpty($rows);
    }
}
