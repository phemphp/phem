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

use Phem\Ui\IsoDate;
use Playwright\Locator\LocatorInterface;

use function Playwright\Testing\expect;

/**
 * Calendar: the browser selects the days and shows the months (the `phem-calendar` controller).
 * The server shows the months of a calendar whose parent owns the month, or that has its own
 * days. The examples use the days of the current year, as the examples of shadcn/ui.
 */
final class CalendarTest extends BaseUiTestCase
{
    public function testAClickSelectsADayAndTheButtonKeepsTheFocus(): void
    {
        $page = $this->visitComponent('calendar');
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $today = date('Y-m-d');
        $other = substr($today, 0, 8).('01' === substr($today, 8) ? '02' : '01');

        expect($this->cell($demo, $today))->toHaveAttribute('aria-selected', 'true');
        expect($this->day($demo, $today))->toHaveAttribute('aria-current', 'date');

        // A click selects the day in the browser: no request.
        $page->evaluate('() => { window.sends = 0; document.addEventListener("phem:send", () => window.sends++) }');

        $button = $this->day($demo, $other);
        $button->click();
        expect($this->cell($demo, $other))->toHaveAttribute('aria-selected', 'true');
        expect($this->cell($demo, $today))->not()->toHaveAttribute('aria-selected', 'true');
        expect($demo->locator('[data-slot="calendar-day"][data-selected]'))->toHaveCount(1);
        expect($button)->toBeFocused();

        // The keyboard clears the day: the button keeps the focus.
        $page->keyboard()->press('Enter');
        expect($demo->locator('[data-slot="calendar-day"][data-selected]'))->toHaveCount(0);
        expect($button)->toBeFocused();
        self::assertSame(0, $page->evaluate('() => window.sends'));

        // The browser shows another month and comes back: the selection stays, with no request.
        $button->click();
        $demo->getByRole('button', ['name' => 'Next month'])->click();
        expect($demo->locator('[data-slot="calendar-day"][data-selected]:not([data-outside])'))->toHaveCount(0);
        $demo->getByRole('button', ['name' => 'Previous month'])->click();
        expect($this->cell($demo, $other))->toHaveAttribute('aria-selected', 'true');
        expect($demo->locator('[data-slot="calendar-day"][data-selected]'))->toHaveCount(1);
        self::assertSame(0, $page->evaluate('() => window.sends'));
    }

    public function testTheButtonsShowTheNextAndThePreviousMonths(): void
    {
        $page = $this->visitComponent('calendar');
        $basic = $page->getByRole('region', ['name' => 'Basic']);
        $month = date('Y-m');

        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title($month));

        $next = $basic->getByRole('button', ['name' => 'Next month']);
        $next->click();
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(IsoDate::addMonths($month, 1)));
        expect($basic->getByRole('status'))->toHaveText($this->title(IsoDate::addMonths($month, 1)));
        expect($next)->toBeFocused();

        $previous = $basic->getByRole('button', ['name' => 'Previous month']);
        $previous->click();
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title($month));
        $previous->click();
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(IsoDate::addMonths($month, -1)));
        expect($previous)->toBeFocused();

        // The calendar keeps its own selection.
        $first = IsoDate::addMonths($month, -1).'-15';
        $this->day($basic, $first)->click();
        expect($this->cell($basic, $first))->toHaveAttribute('aria-selected', 'true');
    }

    public function testTheSelectsShowAMonthAndAYear(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Month and year selector']);
        $year = (int) date('Y');
        $month = $region->locator('select[aria-label="Month"]');

        $month->selectOption('3');
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'March '.$year);
        expect($region->locator('[data-slot="calendar-caption-label"]')->first())->toHaveText('Mar');

        // The select follows the buttons: March is a new choice after April.
        $region->getByRole('button', ['name' => 'Next month'])->click();
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'April '.$year);
        expect($month)->toHaveValue('4');
        $month->selectOption('3');
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'March '.$year);

        $region->locator('select[aria-label="Year"]')->selectOption((string) ($year - 10));
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'March '.($year - 10));
        expect($month)->toHaveValue('3');
    }

    public function testAClickMovesTheEndOfTheRange(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Range calendar']);
        $year = date('Y');
        $january = $region->locator('[data-slot="calendar-month"][data-month="'.$year.'-01"]');
        $february = $region->locator('[data-slot="calendar-month"][data-month="'.$year.'-02"]');

        // January 12, and 30 days after it.
        expect($region->locator('[data-slot="calendar-month"]'))->toHaveCount(2);
        expect($january->locator('[data-day="'.$year.'-01-12"][data-range-start]'))->toHaveCount(1);
        expect($january->locator('[data-day="'.$year.'-01-13"][data-range-middle]'))->toHaveCount(1);
        expect($february->locator('[data-day="'.$year.'-02-11"][data-range-end]'))->toHaveCount(1);

        $day = $january->locator('[data-day="'.$year.'-01-20"] button');
        $day->click();
        expect($january->locator('[data-day="'.$year.'-01-20"][data-range-end]'))->toHaveCount(1);
        expect($february->locator('[data-slot="calendar-day"][data-selected]:not([data-outside])'))->toHaveCount(0);
        expect($day)->toBeFocused();

        // The start has the color of a selected day, and a day in the middle has the muted color.
        $start = $january->locator('[data-day="'.$year.'-01-12"] button');
        $middle = $january->locator('[data-day="'.$year.'-01-15"] button');
        self::assertNotSame($middle->evaluate('el => getComputedStyle(el).backgroundColor'), $start->evaluate('el => getComputedStyle(el).backgroundColor'));
        self::assertSame('0px', $middle->evaluate('el => getComputedStyle(el).borderStartStartRadius'));
    }

    public function testAPresetSetsTheDayAndTheMonth(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Presets']);

        // The day is February 12, and the month is the month of today.
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(date('Y-m')));
        expect($region->locator('[data-slot="calendar-week"]'))->toHaveCount(6);

        $region->getByRole('button', ['name' => 'In 2 weeks'])->click();
        $day = IsoDate::addDays(date('Y-m-d'), 14);
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(substr($day, 0, 7)));
        expect($region->locator('[data-day="'.$day.'"][data-selected]:not([data-outside])'))->toHaveCount(1);

        // The buttons of the calendar change the month of the parent.
        $region->getByRole('button', ['name' => 'Next month'])->click();
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(IsoDate::addMonths(substr($day, 0, 7), 1)));
    }

    public function testABookedDayIsDisabledWithALine(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Booked dates']);
        $year = date('Y');

        expect($this->cell($region, $year.'-01-06'))->toHaveAttribute('aria-selected', 'true');
        expect($region->locator('[data-slot="calendar-day"][data-booked][data-disabled]'))->toHaveCount(15);

        $booked = $this->day($region, $year.'-01-12');
        expect($booked)->toBeDisabled();
        self::assertStringContainsString('line-through', $booked->evaluate('el => getComputedStyle(el).textDecorationLine'));
        self::assertSame('1', $this->cell($region, $year.'-01-12')->evaluate('el => getComputedStyle(el).opacity'));
        self::assertSame('none', $this->day($region, $year.'-01-11')->evaluate('el => getComputedStyle(el).textDecorationLine'));
    }

    public function testADayShowsATextUnderItsNumber(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Custom cell size']);
        $year = date('Y');
        $saturday = IsoDate::addDays($year.'-12-01', 6 - IsoDate::weekday($year.'-12-01'));

        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'December '.$year);
        expect($region->locator('[data-slot="calendar-caption-label"]')->first())->toHaveText('December');
        expect($this->day($region, $saturday)->locator('span'))->toHaveText('$120');
        expect($this->day($region, IsoDate::addDays($saturday, 2))->locator('span'))->toHaveText('$100');
        expect($region->locator('[data-slot="calendar-day"][data-outside] span'))->toHaveCount(0);

        // `--cell-size` is 3rem on a wide screen.
        self::assertSame([48, 48], $this->day($region, $saturday)->evaluate('el => [el.offsetWidth, el.offsetHeight]'));
        self::assertSame('12px', $this->day($region, $saturday)->locator('span')->evaluate('el => getComputedStyle(el).fontSize'));

        // The months of the parent: the next month has its own prices.
        $region->getByRole('button', ['name' => 'Next month'])->click();
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'January '.((int) $year + 1));
        expect($region->locator('[data-slot="calendar-day"]:not([data-outside]) span'))->toHaveCount(31);
    }

    public function testTheWeeksHaveTheirNumbers(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Week numbers']);

        expect($region->getByRole('rowheader')->first())->toHaveText('01');
        expect($region->locator('[data-slot="calendar-week"]')->first()->locator('td'))->toHaveCount(8);
        self::assertSame([28, 28], $region->locator('[data-slot="calendar-week-number"] div')->first()->evaluate('el => [el.offsetWidth, el.offsetHeight]'));
    }

    public function testARightToLeftCalendarChangesTheSidesOfTheButtons(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'RTL', 'exact' => true]);
        $previous = $region->getByRole('button', ['name' => 'Previous month']);
        $next = $region->getByRole('button', ['name' => 'Next month']);

        self::assertGreaterThan($next->evaluate('el => el.getBoundingClientRect().left'), $previous->evaluate('el => el.getBoundingClientRect().left'));
        self::assertSame('180deg', $previous->locator('svg')->evaluate('el => getComputedStyle(el).rotate'));

        // The first day of the week is on the right.
        $week = $region->locator('[data-slot="calendar-week"]')->first()->locator('td');
        self::assertGreaterThan($week->last()->evaluate('el => el.getBoundingClientRect().left'), $week->first()->evaluate('el => el.getBoundingClientRect().left'));
    }

    public function testTheArrowKeysMoveTheFocusBetweenTheDays(): void
    {
        $page = $this->visitComponent('calendar');
        $basic = $page->getByRole('region', ['name' => 'Basic']);
        $month = date('Y-m');

        // One tab stop: today.
        expect($basic->locator('[data-slot="calendar-day"] > button[tabindex="0"]'))->toHaveCount(1);
        expect($this->day($basic, date('Y-m-d')))->toHaveAttribute('tabindex', '0');

        $this->day($basic, $month.'-15')->focus();
        expect($this->day($basic, $month.'-15'))->toHaveAttribute('tabindex', '0');
        expect($basic->locator('[data-slot="calendar-day"] > button[tabindex="0"]'))->toHaveCount(1);

        $page->keyboard()->press('ArrowRight');
        expect($this->day($basic, $month.'-16'))->toBeFocused();
        $page->keyboard()->press('ArrowDown');
        expect($this->day($basic, $month.'-23'))->toBeFocused();
        $page->keyboard()->press('ArrowLeft');
        $page->keyboard()->press('ArrowUp');
        expect($this->day($basic, $month.'-15'))->toBeFocused();

        // The start and the end of the week, from Sunday to Saturday.
        $place = IsoDate::weekday($month.'-15');
        $page->keyboard()->press('End');
        expect($this->day($basic, IsoDate::addDays($month.'-15', 6 - $place)))->toBeFocused();
        $page->keyboard()->press('Home');
        expect($this->day($basic, IsoDate::addDays($month.'-15', -$place)))->toBeFocused();

        // Enter selects the day, and it keeps the focus.
        $page->keyboard()->press('Enter');
        expect($this->cell($basic, IsoDate::addDays($month.'-15', -$place)))->toHaveAttribute('aria-selected', 'true');
        expect($this->day($basic, IsoDate::addDays($month.'-15', -$place)))->toBeFocused();
    }

    public function testAKeyShowsTheMonthOfItsDayAndFocusesTheDay(): void
    {
        $page = $this->visitComponent('calendar');
        $basic = $page->getByRole('region', ['name' => 'Basic']);
        $month = date('Y-m');

        $this->day($basic, $month.'-15')->focus();

        $next = IsoDate::addMonths($month, 1);
        $page->keyboard()->press('PageDown');
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title($next));
        expect($this->day($basic, $next.'-15'))->toBeFocused();
        expect($basic->locator('[data-slot="calendar-day"] > button[tabindex="0"]'))->toHaveCount(1);

        $before = IsoDate::addMonths($next, -12);
        $page->keyboard()->press('Shift+PageUp');
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title($before));
        expect($this->day($basic, $before.'-15'))->toBeFocused();

        // Three weeks back: a day of the month before.
        $page->keyboard()->press('ArrowUp');
        $page->keyboard()->press('ArrowUp');
        $page->keyboard()->press('ArrowUp');
        $day = IsoDate::addDays($before.'-15', -21);
        expect($basic->getByRole('grid'))->toHaveAttribute('aria-label', $this->title(substr($day, 0, 7)));
        expect($this->day($basic, $day))->toBeFocused();
    }

    public function testAKeyAsksTheServerForTheMonthOfACalendarWithItsOwnDays(): void
    {
        $page = $this->visitComponent('calendar');
        $region = $page->getByRole('region', ['name' => 'Custom cell size']);
        $month = date('Y').'-12';

        // Only PHP renders the price of each day: the server shows the next month.
        $this->day($region, $month.'-15')->focus();
        $page->keyboard()->press('PageDown');

        $next = IsoDate::addMonths($month, 1);
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', $this->title($next));
        expect($this->day($region, $next.'-15'))->toBeFocused();
        expect($this->day($region, $next.'-15')->locator('span'))->toHaveText('$100');
    }

    public function testTheArrowKeysGoOverTheBookedDaysAndTurnInARightToLeftCalendar(): void
    {
        $page = $this->visitComponent('calendar');
        $booked = $page->getByRole('region', ['name' => 'Booked dates']);
        $year = date('Y');

        // The booked days: from January 12 to January 26.
        $this->day($booked, $year.'-01-11')->focus();
        $page->keyboard()->press('ArrowRight');
        expect($this->day($booked, $year.'-01-27'))->toBeFocused();
        $page->keyboard()->press('ArrowLeft');
        expect($this->day($booked, $year.'-01-11'))->toBeFocused();

        $rtl = $page->getByRole('region', ['name' => 'RTL', 'exact' => true]);
        $month = date('Y-m');

        $this->day($rtl, $month.'-15')->focus();
        $page->keyboard()->press('ArrowLeft');
        expect($this->day($rtl, $month.'-16'))->toBeFocused();
        $page->keyboard()->press('ArrowRight');
        $page->keyboard()->press('ArrowRight');
        expect($this->day($rtl, $month.'-14'))->toBeFocused();
    }

    /**
     * The sizes of the calendar of shadcn/ui (the `nova` style): a padding of 8 px, days of
     * 28 px, 16 px between the title and the grid, and 8 px above each week.
     */
    public function testTheCalendarHasTheSizesOfShadcn(): void
    {
        $page = $this->visitComponent('calendar');
        $calendar = $page->getByRole('region', ['name' => 'Basic'])->locator('[data-slot="calendar"]');

        $sizes = $calendar->evaluate(<<<'JS'
            (root) => {
                const origin = root.getBoundingClientRect()
                const box = (selector, index = 0) => {
                    const rect = root.querySelectorAll(selector)[index].getBoundingClientRect()

                    return [rect.left - origin.left, rect.top - origin.top, rect.width, rect.height].map((value) => Math.round(value * 100) / 100)
                }
                const style = (selector) => getComputedStyle(root.querySelector(selector))
                const weekdays = box('[data-slot=calendar-weekdays]')

                return {
                    width: origin.width,
                    padding: getComputedStyle(root).padding,
                    previous: box('[data-slot=calendar-previous]'),
                    next: box('[data-slot=calendar-next]'),
                    icon: box('[data-slot=calendar-previous] svg'),
                    caption: box('[data-slot=calendar-caption]'),
                    captionPadding: style('[data-slot=calendar-caption]').paddingInline,
                    label: [style('[data-slot=calendar-caption-label]').fontSize, style('[data-slot=calendar-caption-label]').lineHeight],
                    gridTop: box('[data-slot=calendar-grid]')[1],
                    weekday: [box('[data-slot=calendar-weekday]')[2], style('[data-slot=calendar-weekday]').fontSize],
                    firstWeek: Math.round((box('[data-slot=calendar-week]')[1] - weekdays[1] - weekdays[3]) * 100) / 100,
                    weekStep: box('[data-slot=calendar-week]', 1)[1] - box('[data-slot=calendar-week]')[1],
                    cell: box('[data-slot=calendar-day]').slice(2),
                    secondCell: box('[data-slot=calendar-day]', 1)[0] - box('[data-slot=calendar-day]')[0],
                    button: box('[data-slot=calendar-day] button').slice(2),
                    text: [style('[data-slot=calendar-day] button').fontSize, style('[data-slot=calendar-day] button').lineHeight],
                }
            }
            JS);

        self::assertSame([
            // 7 days of 28 px, the padding and the border of the example.
            'width' => 214,
            'padding' => '8px',
            'previous' => [9, 9, 28, 28],
            'next' => [177, 9, 28, 28],
            'icon' => [15, 15, 16, 16],
            'caption' => [9, 9, 196, 28],
            'captionPadding' => '28px',
            'label' => ['14px', '20px'],
            'gridTop' => 53,
            'weekday' => [28, '12.8px'],
            'firstWeek' => 8,
            'weekStep' => 36,
            'cell' => [28, 28],
            'secondCell' => 28,
            'button' => [28, 28],
            'text' => ['14px', '14px'],
        ], $sizes);

        // 16 px between two months.
        $months = $page->getByRole('region', ['name' => 'Range calendar'])->locator('[data-slot="calendar-month"]');
        $first = $months->first()->boundingBox();
        self::assertEqualsWithDelta(16.0, $months->last()->boundingBox()['x'] - $first['x'] - $first['width'], 0.01);
        self::assertEqualsWithDelta(196.0, $first['width'], 0.01);
    }

    private function cell(LocatorInterface $region, string $day): LocatorInterface
    {
        return $region->locator('[data-slot="calendar-day"][data-day="'.$day.'"]:not([data-outside])');
    }

    private function day(LocatorInterface $region, string $day): LocatorInterface
    {
        return $this->cell($region, $day)->locator('button');
    }

    /** The title of a month: `December 2026`. */
    private function title(string $month): string
    {
        return IsoDate::at($month.'-01')->format('F Y');
    }
}
