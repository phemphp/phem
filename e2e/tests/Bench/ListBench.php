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

/**
 * The browser benchmark of an event on a page with a long list (`make bench-browser`): the rows
 * are components that do not change (see BenchListPage). The answer has a placeholder for each
 * row, so the time after the answer is the work of the client to keep the rows. It must grow with
 * the number of the rows, not with its square.
 *
 * For each size, it prints the median of the runs: the size of the answer, the morph events, the
 * time from the click to the end of the morph, and the part of it after the answer. The time
 * before the answer is the server: the kernel runs in the PHPUnit process.
 */
final class ListBench extends BenchTestCase
{
    private const array SIZES = [200, 1000];
    private const int RUNS = 7;

    /** Clicks on the button, and returns the numbers of the event after the next frame. */
    private const string CLICK = <<<'JS'
        () => new Promise((resolve) => {
            let clickedAt = 0, answeredAt = 0, answer = 0, morphs = 0
            const count = () => morphs++
            window.addEventListener('turbo:before-morph-element', count, true)

            const fetch = window.fetch
            window.fetch = async (...args) => {
                const response = await fetch(...args)
                answer = (await response.clone().text()).length
                answeredAt = performance.now()

                return response
            }

            document.addEventListener('phem:done', () => {
                // The task after the next frame: the browser has the new layout.
                requestAnimationFrame(() => setTimeout(() => {
                    const now = performance.now()
                    window.removeEventListener('turbo:before-morph-element', count, true)
                    window.fetch = fetch
                    resolve({ answer, morphs, total: now - clickedAt, client: now - answeredAt })
                }))
            }, { once: true })

            clickedAt = performance.now()
            document.querySelector('#refresh').click()
        })
        JS;

    public function testRefreshAPageWithALongList(): void
    {
        $rows = [];

        foreach (self::SIZES as $size) {
            $page = $this->visit(\sprintf('/bench/list/%d', $size));
            $this->waitForControllers($page);
            $elements = $page->evaluate("() => document.getElementsByTagName('*').length");
            $runs = [];

            for ($run = 1; $run <= self::RUNS; ++$run) {
                /** @var array{answer: int, morphs: int, total: float, client: float} $bench */
                $bench = $page->evaluate(self::CLICK);
                self::assertSame("Refreshed {$run} times", $page->locator('#refresh')->textContent());

                $runs[] = [
                    'answer (characters)' => $bench['answer'],
                    'morphed elements' => $bench['morphs'],
                    'click to done (ms)' => (float) $bench['total'],
                    'after the answer (ms)' => (float) $bench['client'],
                ];
            }

            $rows[] = ['rows' => $size, 'elements' => $elements] + self::median($runs);
        }

        self::report(\sprintf('Refresh a page with a long list (median of %d runs)', self::RUNS), $rows);
    }
}
