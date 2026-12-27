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

namespace Phem\Tests\Ui;

use Phem\Test\InteractsWithPhem;
use Phem\Ui\ChartAxis;
use Phem\Ui\ChartCurve;
use Phem\Ui\ChartFormat;
use Phem\Ui\ChartPie;
use Phem\Ui\ChartPlot;
use Phem\Ui\ChartRadar;
use Phem\Ui\ChartRadial;
use Phem\Ui\ChartRoundText;
use Phem\Ui\ChartRows;
use Phem\Ui\ChartScale;
use Phem\Ui\ChartSeries;
use Phem\Ui\ChartStack;
use Phem\Ui\ChartType;
use Phem\Ui\Orientation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class ChartTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\ChartDemo';
    private const array DATA = [
        ['name' => 'One', 'short' => '1', 'a' => 10, 'b' => 30],
        ['name' => 'Two', 'short' => '2', 'a' => '20.5', 'b' => null],
        ['name' => 'Three', 'short' => '3', 'a' => 40, 'b' => 10],
    ];

    public function testThePartsOfABarChart(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA, 'label' => 'Numbers', 'field' => 'short'])
            ->assertSelectorExists('div#chart[data-slot="chart"][data-type="bar"][data-controller="phem-chart"][data-phem-chart-axis-value="x"][class~="h-64"][style="--chart-band: 33.333%; color: red"]')
            ->assertSelectorExists('[data-slot="chart-plot"][role="img"][aria-label="Numbers"][data-phem-chart-target="plot"]')
            ->assertSelectorExists('[data-slot="chart-grid"][aria-hidden="true"]')
            ->assertSelectorExists('#overlay[data-slot="chart-overlay"]')
            ->assertSelectorCount(5, '[data-slot="chart-bar"]')
            ->assertSelectorCount(3, '[data-slot="chart-x-axis"] > span')
            ->assertSelectorTextContains('[data-slot="chart-x-axis"]', '123')
            ->assertSelectorTextContains('[data-slot="chart-y-axis"]', '010203040')
            ->assertSelectorTextContains('[data-slot="chart-legend"]', 'Alpha')
            ->assertSelectorNotExists('[data-slot="chart"] svg');
    }

    /** The screen reader and the tooltip read this table. */
    public function testTheTableHasTheNumbers(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA])
            ->assertSelectorTextContains('caption', 'Alpha, Beta')
            ->assertSelectorTextContains('thead', 'Name')
            ->assertSelectorExists('tr[data-phem-chart-target="row"][data-phem-chart-x="16.667"][data-phem-chart-y="25"]:not([data-phem-chart-color]) > th[scope="row"] + td[data-phem-chart-y="75"] + td[data-phem-chart-y="25"]')
            ->assertSelectorTextContains('tbody tr:nth-child(2) td:nth-child(2)', '20.5')
            ->assertSelectorExists('tbody tr:nth-child(2) td:nth-child(3):not([data-phem-chart-y]):empty');
    }

    public function testTheTooltipIsHiddenUntilTheControllerShowsIt(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'line'])
            ->assertSelectorExists('[data-slot="chart-tooltip-popup"][data-phem-chart-target="popup"][aria-hidden="true"][hidden]')
            ->assertSelectorExists('[data-slot="chart-cursor"][hidden]')
            ->assertSelectorCount(2, '[data-phem-chart-target="dot"][hidden]')
            ->assertSelectorCount(2, '[data-phem-chart-target="item"]')
            ->assertSelectorExists('[data-phem-chart-target="status"][role="status"]');
    }

    /** A value with no neighbor has no line: a dot shows it. */
    public function testALine(): void
    {
        $component = $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'line']);
        $component
            ->assertSelectorExists('path[data-slot="chart-line"][d="M0 75L50 48.75L100 0"][vector-effect="non-scaling-stroke"]')
            ->assertSelectorExists('path[data-slot="chart-line"][d="M0 25M100 75"]')
            ->assertSelectorCount(2, '[data-slot="chart-dot"]')
            ->assertSelectorNotExists('[data-slot="chart-area"]');

        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'line', 'dots' => true])->assertSelectorCount(5, '[data-slot="chart-dot"]');
    }

    public function testAnArea(): void
    {
        $this->mount(self::DEMO, ['data' => [self::DATA[0], self::DATA[2]], 'type' => 'area', 'stack' => 'normal'])
            ->assertSelectorExists('path[data-slot="chart-area"][d="M0 83.333L100 33.333L100 100L0 100Z"]')
            ->assertSelectorExists('path[data-slot="chart-area"][d="M0 33.333L100 16.667L100 33.333L0 83.333Z"]');
    }

    public function testAPie(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA, 'series' => ['b' => 'Beta'], 'type' => 'pie', 'axes' => false, 'colors' => ['Three' => 'red']])
            ->assertSelectorExists('[data-phem-chart-axis-value="none"]')
            ->assertSelectorCount(2, '[data-slot="chart-slice"]')
            ->assertSelectorExists('[data-slot="chart-slice"][data-phem-chart-target="mark"][data-phem-chart-index="2"][style="--chart-color: red"]')
            ->assertSelectorExists('tr[data-phem-chart-color="var(--chart-1)"]')
            ->assertSelectorCount(3, '[data-slot="chart-legend"] > li')
            ->assertSelectorTextContains('[data-slot="chart-labels"]', '75%25%')
            ->assertSelectorNotExists('[data-slot="chart-cursor"]');
    }

    /** Each point of the tooltip has its own place: the corners are around the center. */
    public function testARadar(): void
    {
        $data = [...self::DATA, ['name' => 'Four', 'short' => '4', 'a' => 20, 'b' => 20]];

        $this->mount(self::DEMO, ['data' => $data, 'type' => 'radar', 'dots' => true, 'field' => 'short'])
            ->assertSelectorExists('[data-type="radar"][data-phem-chart-axis-value="angle"]')
            ->assertSelectorExists('path[data-slot="chart-line"][d="M50 37.5L75.625 50L50 100L25 50Z"][style="--chart-color: var(--chart-1)"]')
            // The corner "Two" has no value: the shape is open there, and its area goes to the center.
            ->assertSelectorExists('path[data-slot="chart-line"][d="M50 62.5L25 50L50 12.5"]')
            ->assertSelectorExists('path[data-slot="chart-area"][d="M50 62.5L25 50L50 12.5L50 50Z"]')
            ->assertSelectorCount(7, '[data-slot="chart-dot"]')
            ->assertSelectorExists('tr[data-phem-chart-x="75.625"][data-phem-chart-y="50"] > td[data-phem-chart-x="75.625"][data-phem-chart-y="50"] + td:not([data-phem-chart-x]):empty')
            ->assertSelectorCount(8, '[data-slot="chart-grid"] path')
            ->assertSelectorTextContains('[data-slot="chart-x-axis"]', '1234')
            ->assertSelectorTextContains('[data-slot="chart-y-axis"]', '010203040')
            ->assertSelectorTextContains('[data-slot="chart-legend"]', 'Beta')
            ->assertSelectorCount(2, '[data-phem-chart-target="dot"][hidden]')
            ->assertSelectorNotExists('[data-slot="chart-cursor"], [data-slot="chart-bar"]');
    }

    public function testARadarOfLinesHasNoArea(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'radar', 'series' => ['a' => ['type' => 'line']], 'shape' => 'circle'])
            ->assertSelectorExists('[data-slot="chart-line"]')
            ->assertSelectorNotExists('[data-slot="chart-area"]')
            ->assertSelectorExists('[data-slot="chart-grid"] path[d^="M50 37.5A12.5 12.5"]');
    }

    /** A value out of the axis stays on its end, and it has no point. */
    public function testTheEndsOfARadar(): void
    {
        $series = ChartSeries::all(['a' => 'A'], ChartType::Radar, ChartStack::None);
        $radar = new ChartRadar(new ChartPlot($series, ChartRows::of([['n' => 'One', 'a' => 5], ['n' => 'Two', 'a' => 15], ['n' => 'Three', 'a' => 30], ['n' => 'Four', 'a' => null]], 'n', $series), min: 10, max: 20));

        self::assertSame('M50 50L75 50L50 100', $radar->paths(0)['line']);
        self::assertSame([null, [75.0, 50.0], null, null], array_map(static fn (int $row): ?array => $radar->point(0, $row), range(0, 3)));

        // The tooltip of an empty row is almost at the center, in the direction of its corner.
        self::assertSame([49.0, 50.0], $radar->anchor(3));
    }

    /** A point between two empty values has no line: a dot shows it. The last corner is next to the first. */
    public function testTheLonePointsOfARadar(): void
    {
        $lone = static function (array $values): array {
            $series = ChartSeries::all(['a' => 'A'], ChartType::Radar, ChartStack::None);

            return (new ChartRadar(new ChartPlot($series, ChartRows::of(array_map(static fn (?int $value): array => ['n' => 'x', 'a' => $value], $values), 'n', $series))))->lonePoints(0);
        };

        self::assertSame([2], $lone([1, null, 3, null, 5]));
        self::assertSame([0], $lone([1, null, null]));
        self::assertSame([0], $lone([1]));
        self::assertSame([], $lone([1, 2, 3]));
        self::assertSame([], $lone([null, null]));
    }

    public function testARadialChart(): void
    {
        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'radial', 'series' => ['b' => 'Beta'], 'colors' => ['Three' => 'red'], 'field' => 'short'])
            ->assertSelectorExists('[data-type="radial"][data-phem-chart-axis-value="none"]')
            ->assertSelectorCount(3, '[data-slot="chart-ring"][data-phem-chart-target="mark"]')
            ->assertSelectorCount(3, '[data-slot="chart-track"]')
            ->assertSelectorCount(2, '[data-slot="chart-bar"]')
            ->assertSelectorExists('[data-phem-chart-index="2"] > [data-slot="chart-bar"][style="--chart-color: red"]')
            ->assertSelectorExists('tr[data-phem-chart-color="var(--chart-1)"]')
            ->assertSelectorCount(3, '[data-slot="chart-legend"] > li')
            ->assertSelectorTextContains('[data-slot="chart-labels"]', '3010')
            ->assertSelectorTextContains('[data-slot="chart-y-axis"]', 'OneTwoThree')
            // The end of the axis (30) is at the place of its start.
            ->assertSelectorCount(3, '[data-slot="chart-x-axis"] span')
            ->assertSelectorTextContains('[data-slot="chart-x-axis"]', '01020')
            ->assertSelectorNotExists('[data-slot="chart-cursor"], [data-slot="chart-active-dot"]');
    }

    public function testTheSeriesOfARadialChart(): void
    {
        // Side by side in their ring, or one after the other in a stack.
        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'radial', 'endAngle' => 270])
            ->assertSelectorCount(5, '[data-slot="chart-bar"]')
            ->assertSelectorCount(2, '[data-slot="chart-legend"] > li')
            ->assertSelectorExists('[data-slot="chart-bar"][style="--chart-color: var(--chart-2)"]')
            ->assertSelectorTextContains('[data-slot="chart-x-axis"]', '010203040');

        $this->mount(self::DEMO, ['data' => self::DATA, 'type' => 'radial', 'endAngle' => 270, 'stack' => 'percent'])
            ->assertSelectorTextContains('[data-slot="chart-x-axis"]', '0%25%50%75%100%');
    }

    public function testTheRings(): void
    {
        $plot = self::plot(['a' => [10, 40]]);
        $radial = new ChartRadial($plot, 0, 180, 0);

        // Two rings of 22.222 with a space of 5.556 between them. The first one is outside.
        self::assertSame('M50 0A50 50 0 0 1 69.134 3.806A50 50 0 0 1 85.355 14.645L69.642 30.358A27.778 27.778 0 0 0 60.63 24.337A27.778 27.778 0 0 0 50 22.222Z', $radial->bars(0)[0]['path']);
        self::assertSame($radial->track(1), $radial->bars(1)[0]['path']);
        self::assertSame([[0.0, 0.0], [10.0, 0.125], [20.0, 0.25], [30.0, 0.375], [40.0, 0.5]], array_map(array_values(...), $radial->ticks()));

        // A stack: its first bar ends a little before the second one.
        $stack = new ChartRadial(self::plot(['a' => [20], 'b' => [20]], ChartStack::Normal), 0, 180, 50);
        self::assertStringStartsWith('M50 0A50 50 0 0 1 84.881 14.176A50 50 0 0 1 99.982 48.667L', $stack->bars(0)[0]['path']);
        self::assertStringStartsWith('M100 50', $stack->bars(0)[1]['path']);
        self::assertSame([40.0], array_column($stack->ends(0), 'total'));
    }

    /** Around the circle, each second text hides first. */
    public function testTheTextsAroundHideByStep(): void
    {
        $labels = ChartRoundText::around(array_fill(0, 24, 'Name'), array_map(static fn (int $row): float => $row / 24.0, range(0, 23)));
        $needed = array_map(static fn (array $label): float => (float) explode(' - ', explode('max-height: ', $label['style'])[1] ?? ' - 0')[1], $labels);

        self::assertSame(0.0, $needed[0]);
        self::assertGreaterThan($needed[2], $needed[1]);
        self::assertGreaterThan($needed[4], $needed[2]);
        self::assertSame($needed[1], $needed[23]);
        self::assertStringStartsWith('left: calc(50% + (50% + 0.5rem) * 1); top: calc(50% + (50% + 0.5rem) * 0); translate: 0% -50%;', $labels[6]['style']);
        self::assertStringContainsString('translate: -50% -100%; max-width: 100cqw', $labels[0]['style']);
    }

    public function testALabelAtTheSamePlaceDoesNotShow(): void
    {
        $labels = ChartRoundText::at([['10', [50.0, 0.0]], ['20', [50.0, 0.0]], ['30', [50.0, 50.0]]]);

        self::assertSame(['10', '30'], array_column($labels, 'text'));
        self::assertSame('left: 50%; top: 0%', $labels[0]['style']);
        self::assertSame('left: 50%; top: 50%; max-height: calc((var(--chart-size) - 2.4em) * 9999)', $labels[1]['style']);
    }

    /** @param array<string, mixed> $props */
    #[DataProvider('mistakes')]
    public function testAMistakeHasAClearMessage(array $props, string $message): void
    {
        $this->expectExceptionMessage($message);

        $this->mount(self::DEMO, $props + ['data' => self::DATA])->html();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function mistakes(): iterable
    {
        yield 'two series in a pie' => [['type' => 'pie', 'axes' => false], 'A pie, or a Chart with a color for each category, has one series.'];
        yield 'an axis in a pie' => [['type' => 'pie', 'series' => ['a' => 'A']], 'A pie has no ChartGrid.'];
        yield 'a pie in bars' => [['series' => ['a' => ['type' => 'pie']]], 'cannot have a series of the type "pie"'];
        yield 'bars in a radar' => [['type' => 'radar', 'series' => ['a' => ['type' => 'bar']]], 'A Chart of the type "radar" cannot have a series of the type "bar"'];
        yield 'a line in a radial chart' => [['type' => 'radial', 'series' => ['a' => 'A', 'b' => ['type' => 'line']]], 'cannot have a series of the type "line"'];
        yield 'a stack in a radar' => [['type' => 'radar', 'stack' => 'normal'], 'A radar has no stack'];
        yield 'a color for each corner' => [['type' => 'radar', 'colorBy' => 'category', 'series' => ['a' => 'A']], 'a color for each category, has one series'];
        yield 'a negative ring' => [['type' => 'radial', 'data' => [['name' => 'One', 'a' => -1, 'b' => 2]]], 'A radial Chart has no negative value'];
        yield 'an end before the start' => [['type' => 'radial', 'startAngle' => 90, 'endAngle' => 0], 'The "endAngle" of a Chart (0) must be higher'];
        yield 'more than a turn' => [['type' => 'radial', 'endAngle' => 361], 'by 360 at most'];
        yield 'names of rings with no space' => [['type' => 'radial', 'startAngle' => -90, 'endAngle' => 90], 'use the "startAngle" 0'];
        yield 'horizontal lines' => [['type' => 'line', 'orientation' => 'horizontal'], 'A horizontal Chart has only bars.'];
        yield 'an unknown option' => [['series' => ['a' => ['colour' => 'red']]], 'unknown option "colour"'];
        yield 'a line in percent stacks' => [['stack' => 'percent', 'series' => ['a' => 'A', 'b' => ['type' => 'line']]], 'each series must be in a stack'];
        yield 'the ends of the axis' => [['min' => 5, 'max' => 5], 'must be lower than its "max"'];
        yield 'a text' => [['data' => [['name' => 'One', 'a' => 'ten']]], 'must be a number or null'];
        yield 'a negative slice' => [['type' => 'pie', 'axes' => false, 'series' => ['a' => 'A'], 'data' => [['name' => 'One', 'a' => -1]]], 'A pie has no negative value'];
    }

    /** @param array<string, mixed> $props */
    #[TestWith([[]])]
    #[TestWith([['type' => 'line', 'curve' => 'smooth']])]
    #[TestWith([['type' => 'area', 'stack' => 'percent']])]
    #[TestWith([['orientation' => 'horizontal']])]
    #[TestWith([['type' => 'pie', 'series' => ['a' => 'A'], 'axes' => false]])]
    #[TestWith([['type' => 'radar', 'dots' => true]])]
    #[TestWith([['type' => 'radial']])]
    public function testNoRowsRenderAnEmptyChart(array $props): void
    {
        $this->mount(self::DEMO, $props + ['data' => []])
            ->assertSelectorExists('[data-slot="chart-plot"]')
            ->assertSelectorNotExists('[data-slot="chart-bar"], [data-slot="chart-slice"], [data-slot="chart-dot"]');
    }

    /** @param list<float> $ticks */
    #[TestWith([0, 305, false, [0, 100, 200, 300, 400]])]
    #[TestWith([0, 100, false, [0, 25, 50, 75, 100]])]
    #[TestWith([-6200, 27800, true, [-10000, 0, 10000, 20000, 30000]])]
    #[TestWith([0, 0, true, [0, 1]])]
    #[TestWith([0, 3, true, [0, 1, 2, 3]])]
    #[TestWith([0, 0.3, false, [0, 0.1, 0.2, 0.3]])]
    #[TestWith([-8, 0, true, [-8, -6, -4, -2, 0]])]
    public function testTheTicksAreRound(float $low, float $high, bool $integers, array $ticks): void
    {
        self::assertEqualsWithDelta($ticks, ChartScale::of($low, $high, integers: $integers)->ticks(), 1e-9);
    }

    public function testTheEndsOfTheAppStay(): void
    {
        $scale = ChartScale::of(0, 305, min: 95, max: 310);
        self::assertSame([95.0, 310.0], [$scale->min, $scale->max]);
        self::assertSame([100.0, 200.0, 300.0], $scale->ticks());
        self::assertSame(0.0, $scale->clamped(10));

        // All the values are on the other side of the end.
        self::assertGreaterThan(500, ChartScale::of(0, 300, min: 500)->max);
        self::assertLessThan(-10, ChartScale::of(0, 300, max: -10)->min);
    }

    public function testTheTextsOfTheNumbers(): void
    {
        $plain = new ChartFormat();
        self::assertSame(['1,234.5', '-3', '0.125'], array_map($plain->value(...), [1234.5, -3.0, 0.125]));
        self::assertSame(['0', '5K', '10K', '15K'], $plain->ticks(ChartScale::of(0, 15000)));
        self::assertSame(['0', '0.5M', '1M', '1.5M'], $plain->ticks(ChartScale::of(0, 1_500_000)));
        self::assertSame(['0', '0.1', '0.2'], $plain->ticks(ChartScale::of(0, 0.2, 2)));

        $money = new ChartFormat(['style' => 'currency', 'currency' => 'EUR'], 'en_US');
        self::assertSame('€1,234.50', $money->value(1234.5));
        self::assertSame(['€0', '€500', '€1,000'], $money->ticks(ChartScale::of(0, 1000, 2)));

        $percent = new ChartFormat(['style' => 'percent'], 'en_US');
        self::assertSame('42%', $percent->value(0.42));
        self::assertSame(['0%', '50%', '100%'], $percent->ticks(ChartScale::of(0, 1, 2)));
    }

    /** The positive and the negative values of a stack go each on their side of zero. */
    public function testAStackWithNegativeValues(): void
    {
        $plot = self::plot(['a' => [10], 'b' => [-5], 'c' => [10], 'd' => [-15]], ChartStack::Normal);
        self::assertSame([-20.0, 20.0], [$plot->scale->min, $plot->scale->max]);

        [$bars] = $plot->bars(0);
        self::assertSame([[50.0, 25.0], [37.5, 12.5], [75.0, 25.0], [0.0, 37.5]], array_map(static fn (array $bar): array => [$bar['start'], $bar['size']], $bars));
        self::assertSame([false, false, true, true], array_column($bars, 'last'));
        self::assertSame([20.0, -20.0], [$bars[2]['total'], $bars[3]['total']]);
    }

    public function testTheStacksOfTheSeries(): void
    {
        $series = ChartSeries::all(['a' => ['stack' => 'x'], 'b' => ['stack' => 'x'], 'c' => 'C', 'd' => ['type' => 'line']], ChartType::Bar, ChartStack::None);
        self::assertSame(['x', 'x', null, null], array_column($series, 'stack'));
        self::assertSame(['a', 'b', 'C', 'd'], array_column($series, 'label'));

        // Each row has the same number of places, also when a value is empty.
        $plot = new ChartPlot($series, ChartRows::of([['n' => 'One', 'a' => 1, 'b' => 2, 'c' => null, 'd' => 9]], 'n', $series));
        self::assertCount(2, $plot->bars(0));
        self::assertSame([], $plot->bars(0)[1]);

        $series = ChartSeries::all(['a' => 'A', 'b' => ['stack' => false], 'c' => ['type' => 'line']], ChartType::Bar, ChartStack::Normal);
        self::assertSame(['', null, null], array_column($series, 'stack'));
    }

    public function testAPercentStackIsFull(): void
    {
        $plot = self::plot(['a' => [1, 0], 'b' => [2, 0]], ChartStack::Percent);
        self::assertSame([0.0, 100.0], [$plot->scale->min, $plot->scale->max]);
        self::assertEqualsWithDelta(100.0, $plot->end(1, 0), 1e-9);
        self::assertSame([[]], $plot->bars(1));

        // The sum of these percents is a little more than 100: the axis still has the last point.
        $plot = self::plot(['a' => [11913.03], 'b' => [18776.14]], ChartStack::Percent, ChartType::Area);
        self::assertNotNull($plot->end(1, 0));
    }

    public function testTheColorsDoNotRepeat(): void
    {
        self::assertSame('var(--chart-8)', ChartSeries::color(7));
        self::assertSame('var(--muted-foreground)', ChartSeries::color(8));
    }

    /** A smooth line never shows a value that is higher or lower than its neighbors. */
    public function testASmoothLineStaysBetweenItsPoints(): void
    {
        mt_srand(7);

        for ($run = 0; $run < 50; ++$run) {
            $points = array_map(static fn (int $x): array => [$x * 10.0, (float) mt_rand(0, 100)], range(0, 9));
            preg_match_all('/C(\S+) (\S+) (\S+) (\S+) (\S+) ([^C]+)/', ChartCurve::Smooth->path($points), $curves, \PREG_SET_ORDER);
            self::assertCount(9, $curves);

            foreach ($curves as $i => [, , $y1, , $y2, , $y]) {
                [$low, $high] = [min($points[$i][1], $points[$i + 1][1]), max($points[$i][1], $points[$i + 1][1])];
                self::assertSame((float) $y, $points[$i + 1][1]);

                foreach ([$y1, $y2] as $control) {
                    self::assertGreaterThanOrEqual($low - 0.001, (float) $control);
                    self::assertLessThanOrEqual($high + 0.001, (float) $control);
                }
            }
        }
    }

    public function testAStepLine(): void
    {
        self::assertSame('H5V8H10', ChartCurve::Step->path([[0.0, 2.0], [10.0, 8.0]]));
    }

    public function testTheSlices(): void
    {
        $pie = new ChartPie([1.0, 1.0, null, 2.0]);
        self::assertSame([0.25, 0.25, 0.0, 0.5], $pie->shares);
        self::assertSame('M50 0A50 50 0 0 1 85.355 14.645A50 50 0 0 1 100 50L50 50Z', $pie->path(0));
        self::assertSame('', $pie->path(2));

        // One slice is a full circle, also with a hole.
        self::assertSame('M50 0A50 50 0 0 1 50 100A50 50 0 0 1 50 0Z', (new ChartPie([3.0]))->path(0));
        self::assertSame('M50 0A50 50 0 0 1 50 100A50 50 0 0 1 50 0M50 25A25 25 0 0 0 50 75A25 25 0 0 0 50 25Z', (new ChartPie([3.0], 50))->path(0));
        self::assertSame('', (new ChartPie([0.0]))->path(0));
    }

    /** The CSS hides the names at the odd places first. */
    public function testTheAxisHidesTheNamesByStep(): void
    {
        $plot = self::plot(['a' => array_fill(0, 5, 1)], type: ChartType::Bar);
        $styles = array_column(ChartAxis::of($plot, new ChartFormat(), Orientation::Horizontal), 'style');

        self::assertSame('inset-inline-start: 10%', $styles[0]);
        self::assertStringEndsWith('max-width: calc((20% - 6ch) * 9999)', $styles[1]);
        self::assertStringEndsWith('max-width: calc((40% - 6ch) * 9999)', $styles[2]);
        self::assertStringEndsWith('max-width: calc((80% - 6ch) * 9999)', $styles[4]);
    }

    public function testTheRowsCanBeObjects(): void
    {
        $series = ChartSeries::all(['total' => 'Total'], ChartType::Bar, ChartStack::None);
        $rows = ChartRows::of([(object) ['at' => new \DateTimeImmutable('2026-12-26'), 'total' => 5], (object) ['at' => Orientation::Vertical]], 'at', $series);

        self::assertSame(['2026-12-26', 'vertical'], $rows->categories);
        self::assertSame([[5.0, null]], $rows->values);
    }

    /** @param array<string, list<float|int|null>> $values */
    private static function plot(array $values, ChartStack $stack = ChartStack::None, ChartType $type = ChartType::Bar): ChartPlot
    {
        $series = ChartSeries::all(array_combine(array_keys($values), array_keys($values)), $type, $stack);
        $data = [];

        foreach ($values as $key => $numbers) {
            foreach ($numbers as $row => $number) {
                $data[$row] = ($data[$row] ?? ['name' => 'Row '.($row + 1)]) + [$key => $number];
            }
        }

        return new ChartPlot($series, ChartRows::of($data, 'name', $series), $stack);
    }
}
