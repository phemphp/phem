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

namespace App\Tests\BaseUi;

use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

final class ChartTest extends BaseUiTestCase
{
    public function testThePointerShowsTheNumbers(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="chart"]');
        $tooltip = $chart->locator('[data-slot="chart-tooltip-popup"]');

        expect($tooltip)->toBeHidden();
        $this->movePointer($page, $chart, 0.25, 0.5);
        expect($tooltip)->toBeVisible();
        expect($tooltip->locator('[data-slot="chart-tooltip-label"]'))->toHaveText('February');
        expect($tooltip->locator('[data-slot="chart-tooltip-item"]')->first())->toContainText('305');

        // The highlight has all the bars of the month, and the tooltip is not over them.
        self::assertTrue($chart->evaluate(<<<'JS'
            async (el) => {
                const box = (name) => el.querySelector(`[data-slot="${name}"]`).getBoundingClientRect()
                await Promise.all(el.querySelector('[data-slot="chart-tooltip-popup"]').getAnimations().map((animation) => animation.finished))
                const cursor = box('chart-cursor'), tooltip = box('chart-tooltip-popup')
                const bars = [...el.querySelectorAll('[data-slot="chart-bar"]')].slice(2, 4).map((bar) => bar.getBoundingClientRect())

                return bars.every((bar) => bar.left >= cursor.left && bar.right <= cursor.right) && (tooltip.left >= cursor.right || tooltip.right <= cursor.left)
            }
            JS));

        $page->mouse()->move(0, 0);
        expect($tooltip)->toBeHidden();
    }

    public function testTheKeyboardShowsTheNumbers(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Lines', 'exact' => true])->locator('[data-slot="chart"]');
        $status = $chart->getByRole('status');

        $chart->locator('[data-slot="chart-plot"]')->focus();
        $page->keyboard()->press('ArrowRight');
        expect($status)->toHaveText('January, Desktop 186, Mobile 80');
        $page->keyboard()->press('End');
        expect($status)->toHaveText('June, Desktop 214, Mobile 140');
        expect($chart->locator('[data-slot="chart-active-dot"]')->first())->toBeVisible();

        $page->keyboard()->press('Escape');
        expect($chart->locator('[data-slot="chart-tooltip-popup"]'))->toBeHidden();
    }

    /** The server gives percents: the ends of the bars are at the ticks of the axis in the browser. */
    public function testTheBarsHaveTheirHeight(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="chart"]');

        $heights = $chart->evaluate(<<<'JS'
            (el) => {
                const plot = el.querySelector('[data-slot="chart-plot"]').getBoundingClientRect().height

                return [...el.querySelectorAll('[data-slot="chart-bar"]')].map((bar) => Math.round((bar.getBoundingClientRect().height / plot) * 400))
            }
            JS);

        self::assertIsArray($heights);
        foreach ([186, 80, 305, 200, 237, 120, 73, 190, 209, 130, 214, 140] as $index => $value) {
            self::assertEqualsWithDelta($value, $heights[$index], 2);
        }
    }

    public function testASliceShowsItsNumber(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Pie'])->locator('[data-slot="chart"]');
        $tooltip = $chart->locator('[data-slot="chart-tooltip-popup"]');

        $this->movePointer($page, $chart, 0.75, 0.3);
        expect($tooltip)->toContainText('Chrome');
        expect($tooltip)->toContainText('275');
        expect($chart->locator('[data-slot="chart-slice"][data-active]'))->toHaveCount(1);

        // The corner of the box is not in the pie.
        $this->movePointer($page, $chart, 0.02, 0.02);
        expect($tooltip)->toBeHidden();
    }

    /** The pointer finds the corner in its direction, and the dots are on the corners of the shapes. */
    public function testTheCornersOfARadar(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Radar', 'exact' => true])->locator('[data-slot="chart"]');
        $tooltip = $chart->locator('[data-slot="chart-tooltip-popup"]');

        // On the right and a little up: the second of six corners.
        $this->movePointer($page, $chart, 0.8, 0.4);
        expect($tooltip->locator('[data-slot="chart-tooltip-label"]'))->toHaveText('Speed');
        expect($tooltip)->toContainText('95');

        self::assertTrue($chart->evaluate(<<<'JS'
            (el) => [...el.querySelectorAll('[data-slot="chart-active-dot"]')].every((dot, index) => {
                const line = el.querySelectorAll('[data-slot="chart-line"]')[index]
                const box = dot.getBoundingClientRect()
                const [x, y] = line.getAttribute('d').split('L')[1].split(' ').map(Number)
                const corner = new DOMPoint(x, y).matrixTransform(line.getScreenCTM())

                return Math.hypot(box.left + box.width / 2 - corner.x, box.top + box.height / 2 - corner.y) < 1
            })
            JS));

        $page->mouse()->move(0, 0);
        expect($tooltip)->toBeHidden();
    }

    /** The names around the web are in the chart, and not on the web. */
    public function testTheNamesAroundARadar(): void
    {
        $page = $this->visitComponent('chart', newBrowser: true);
        $chart = $page->getByRole('region', ['name' => 'Radar', 'exact' => true])->locator('[data-slot="chart"]');

        foreach ([260, 700] as $width) {
            $page->setViewportSize($width, 800);

            self::assertSame([], $chart->evaluate(<<<'JS'
                (el) => {
                    const chart = el.getBoundingClientRect(), plot = el.querySelector('[data-slot="chart-plot"]').getBoundingClientRect()
                    const radius = plot.width / 2, x = plot.left + radius, y = plot.top + radius

                    return [...el.querySelectorAll('[data-slot="chart-x-axis"] span')].filter((name) => {
                        const box = name.getBoundingClientRect()
                        const away = Math.hypot(Math.max(box.left - x, 0, x - box.right), Math.max(box.top - y, 0, y - box.bottom))

                        return box.left < chart.left - 1 || box.right > chart.right + 1 || away < radius
                    }).map((name) => name.textContent)
                }
                JS));
        }
    }

    public function testARingShowsItsNumber(): void
    {
        $page = $this->visitComponent('chart');
        $chart = $page->getByRole('region', ['name' => 'Radial'])->locator('[data-slot="chart"]');
        $tooltip = $chart->locator('[data-slot="chart-tooltip-popup"]');

        // The outer ring, then the background of the inner one.
        $this->movePointer($page, $chart, 0.97, 0.5);
        expect($tooltip)->toContainText('Chrome');
        expect($tooltip)->toContainText('275');
        $this->movePointer($page, $chart, 0.5, 0.68);
        expect($tooltip)->toContainText('Other');
        expect($chart->locator('[data-slot="chart-ring"][data-active]'))->toHaveCount(1);

        // The hole has no ring.
        $this->movePointer($page, $chart, 0.5, 0.5);
        expect($tooltip)->toBeHidden();
    }

    public function testAnEventDrawsTheChartAgain(): void
    {
        $page = $this->visitComponent('chart');
        $region = $page->getByRole('region', ['name' => 'Update']);
        $rows = $region->locator('[data-phem-chart-target="row"]');
        $line = $region->locator('[data-slot="chart-line"]');

        expect($rows)->toHaveCount(30);
        $before = $line->getAttribute('d');
        $region->getByRole('combobox', ['name' => 'Period'])->selectOption('7');
        expect($rows)->toHaveCount(7);
        self::assertNotSame($before, $line->getAttribute('d'));

        // The tooltip has the new rows.
        $region->locator('[data-slot="chart-plot"]')->focus();
        $page->keyboard()->press('Home');
        expect($region->locator('[data-slot="chart-tooltip-label"]'))->toHaveText('Dec 23');
    }

    /** The texts below the chart never touch, whatever its width. */
    public function testTheAxisHidesTheNamesThatDoNotFit(): void
    {
        $page = $this->visitComponent('chart', newBrowser: true);
        $region = $page->getByRole('region', ['name' => 'Update']);
        $region->getByRole('combobox', ['name' => 'Period'])->selectOption('90');
        expect($region->locator('[data-phem-chart-target="row"]'))->toHaveCount(90);

        $shown = [];
        foreach ([360, 700, 1200] as $width) {
            $page->setViewportSize($width, 800);
            $boxes = $region->locator('[data-slot="chart-x-axis"]')->evaluate('(el) => [...el.children].map((label) => label.getBoundingClientRect()).filter((box) => box.width > 0).map((box) => [box.left, box.right])');
            self::assertIsArray($boxes);
            $shown[] = \count($boxes);

            for ($i = 1; $i < \count($boxes); ++$i) {
                self::assertGreaterThan($boxes[$i - 1][1], $boxes[$i][0]);
            }
        }

        self::assertGreaterThan(1, $shown[0]);
        self::assertGreaterThan($shown[0], $shown[2]);
    }

    /** Moves the pointer to a place of the plot, from 0 to 1 on each axis. */
    private function movePointer(PageInterface $page, LocatorInterface $chart, float $x, float $y): void
    {
        $plot = $chart->locator('[data-slot="chart-plot"]');
        $plot->scrollIntoViewIfNeeded();
        $box = $plot->boundingBox();
        self::assertNotNull($box);

        $page->mouse()->move($box['x'] + $x * $box['width'], $box['y'] + $y * $box['height']);
    }
}
