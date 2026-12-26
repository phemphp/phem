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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * Calendar: the server render of the months and of the selection. The `phem-calendar` controller
 * selects the days and shows the other months in the browser. The server shows the months of a
 * calendar whose parent owns the month.
 */
final class CalendarTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheCalendarHasItsParts(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-mode="single"][class~="p-2"][class~="border"] > div[data-slot="calendar-months"] > nav[data-slot="calendar-nav"]')
            ->assertSelectorExists('nav > button[data-slot="calendar-previous"][type="button"][aria-label="Previous month"][data-phem-calendar-target="previous"]:not([aria-disabled])')
            ->assertSelectorExists('nav > button[data-slot="calendar-next"][aria-label="Next month"][data-phem-calendar-target="next"]:not([aria-disabled])')
            ->assertSelectorExists('div[data-slot="calendar-month"][data-month="2026-12"][data-phem-calendar-target="month"] > div[data-slot="calendar-caption"] > span[data-slot="calendar-caption-label"][role="status"][data-phem-calendar-target="title"]')
            ->assertSelectorTextContains('[data-slot="calendar-caption-label"]', 'December 2026')
            ->assertSelectorExists('table[data-slot="calendar-grid"][role="grid"][data-phem-calendar-target="grid"][aria-label="December 2026"][aria-multiselectable="false"] > thead[data-slot="calendar-weekdays"][aria-hidden="true"] > tr[data-slot="calendar-weekdays-row"]')
            ->assertSelectorCount(7, 'th[data-slot="calendar-weekday"][scope="col"]')
            ->assertSelectorExists('th[data-slot="calendar-weekday"][aria-label="Sunday"]:first-child')
            ->assertSelectorTextContains('th[data-slot="calendar-weekday"]:first-child', 'Su')
            // December 2026 starts on a Tuesday: 5 weeks, from November 29 to January 2.
            ->assertSelectorCount(5, 'tbody[data-slot="calendar-weeks"][data-phem-calendar-target="weeks"] > tr[data-slot="calendar-week"]')
            ->assertSelectorCount(35, 'td[data-slot="calendar-day"][role="gridcell"] > button[type="button"]:not([data-phem-on-click])')
            ->assertSelectorExists('tr:first-child > td[data-day="2026-11-29"][data-outside]:first-child')
            ->assertSelectorExists('tr:last-child > td[data-day="2027-01-02"][data-outside]:last-child')
            ->assertSelectorCount(4, 'td[data-outside]')
            ->assertSelectorExists('td[data-day="2026-12-18"][data-today]:not([data-outside]) > button[aria-label="Friday, December 18, 2026"][aria-current="date"]')
            ->assertSelectorCount(1, 'td[data-today]')
            ->assertSelectorNotExists('td[data-selected], input');
    }

    public function testTheBrowserKeepsTheSelection(): void
    {
        // No day has a handler: a click sends no request.
        $this->mount(self::APP.'OwnCalendarDemo', ['name' => 'date'])
            ->assertSelectorExists('div[data-slot="calendar"]:not([data-phem-calendar-selected-value]):not([data-phem-calendar-mode-value]):not([data-phem-calendar-required-value]):not([data-phem-calendar-optimistic-value])')
            ->assertSelectorExists('input[type="hidden"][name="date"][value=""][data-phem-calendar-target="hiddenInput"]')
            ->assertSelectorNotExists('td[data-slot="calendar-day"] > button[data-phem-on-click], td[data-selected]');

        $this->mount(self::APP.'OwnCalendarDemo', ['name' => 'date', 'defaultSelected' => '2026-12-24'])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2026-12-24"]')
            ->assertSelectorExists('td[data-day="2026-12-24"][data-selected][aria-selected="true"] > button[data-selected]:not([data-phem-on-click])')
            ->assertSelectorCount(1, 'td[data-selected]')
            ->assertSelectorCount(1, 'td > button[data-selected]')
            ->assertSelectorExists('input[type="hidden"][name="date"][value="2026-12-24"]');
    }

    public function testARequiredSelectionStays(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultSelected' => '2026-12-24', 'required' => true])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-required-value="true"]')
            ->assertSelectorExists('td[data-day="2026-12-24"][data-selected]');
    }

    public function testABoundCalendarHasAFieldForItsState(): void
    {
        $this->mount(self::APP.'BoundCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2026-12-10"] > input[type="hidden"][data-phem-bind][data-phem-calendar-target="hiddenInput"]')
            ->assertSelectorExists('td[data-day="2026-12-10"][data-selected] > button:not([data-phem-on-click])')
            // A handler of the parent sets the bound day.
            ->click('#preset')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2026-12-24"]')
            ->assertSelectorExists('td[data-day="2026-12-24"][data-selected]')
            ->assertSelectorCount(1, 'td[data-selected]');

        $this->mount(self::APP.'BoundCalendarDemo', ['range' => true])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-mode-value="range"][data-phem-calendar-selected-value="2026-12-08/2026-12-20"] > select[multiple][hidden][data-phem-bind][data-phem-calendar-target="hiddenInput"]')
            ->assertSelectorCount(2, 'select[data-phem-calendar-target="hiddenInput"] > option')
            ->assertSelectorExists('td[data-day="2026-12-08"][data-range-start]')
            ->assertSelectorExists('td[data-day="2026-12-20"][data-range-end]');
    }

    public function testALiveCalendarSendsEachChoice(): void
    {
        $this->mount(self::APP.'BoundCalendarDemo')
            ->assertSelectorExists('input[data-phem-bind]:not([data-phem-live])');

        // The browser still shows the months, and no day has a handler.
        $this->mount(self::APP.'BoundCalendarDemo', ['live' => true])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-month-value="2026-12"] > input[type="hidden"][data-phem-bind][data-phem-live]')
            ->assertSelectorNotExists('td > button[data-phem-on-click]')
            ->change('input[data-phem-live]', '2027-01-15')
            ->assertState('date', '2027-01-15')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2027-01-15"]');

        $this->mount(self::APP.'BoundCalendarDemo', ['range' => true, 'live' => true])
            ->assertSelectorExists('select[multiple][data-phem-bind][data-phem-live]');
    }

    public function testTheFirstMonthIsTheMonthOfTheSelection(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultSelected' => '2025-06-12'])
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2025-06"] td[data-day="2025-06-12"][data-selected]');

        $this->mount(self::APP.'OwnCalendarDemo', ['defaultSelected' => '2025-06-12', 'defaultMonth' => '2025-02'])
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2025-02"]')
            ->assertSelectorNotExists('td[data-selected]');

        // A value that is not a day is no selection.
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultSelected' => '2025-02-30'])
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2026-12"]')
            ->assertSelectorNotExists('td[data-selected]');
    }

    public function testTheBrowserShowsTheMonths(): void
    {
        // No handler in the calendar: a change of the month sends no request.
        $this->mount(self::APP.'OwnCalendarDemo', ['captionLayout' => 'dropdown'])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-month-value="2026-12"][data-phem-calendar-today-value="2026-12-18"]:not([data-phem-on-call]):not([data-phem-calendar-fixed-weeks-value]):not([data-phem-calendar-outside-days-value]):not([data-phem-calendar-locale-value]):not([data-phem-calendar-disabled-value]):not([data-phem-calendar-modifiers-value])')
            ->assertSelectorExists('select[aria-label="Month"][data-phem-calendar-target="monthSelect"] + [data-slot="calendar-caption-label"] > span[data-phem-calendar-target="monthName"]')
            ->assertSelectorExists('select[aria-label="Year"][data-phem-calendar-target="yearSelect"] + [data-slot="calendar-caption-label"] > span[data-phem-calendar-target="yearName"]')
            ->assertSelectorExists('[data-slot="calendar-dropdowns"] > [role="status"][data-phem-calendar-target="title"]')
            ->assertSelectorNotExists('[data-slot="calendar"] [data-phem-on-click], [data-slot="calendar"] [data-phem-on-change], [data-slot="calendar"] [data-phem-bind]');

        $this->mount(self::APP.'OwnCalendarDemo', ['fixedWeeks' => true, 'showOutsideDays' => false, 'showWeekNumber' => true, 'disabled' => ['2026-12-24'], 'modifiers' => ['booked' => ['2026-12-24', '2026-12-25']], 'min' => '2026-12-10'])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-fixed-weeks-value="true"][data-phem-calendar-outside-days-value="false"][data-phem-calendar-disabled-value=\'["2026-12-24"]\'][data-phem-calendar-modifiers-value=\'{"booked":["2026-12-24","2026-12-25"]}\']')
            ->assertSelectorExists('button[data-slot="calendar-previous"][data-phem-calendar-target="previous"][aria-disabled="true"][data-disabled]')
            ->assertSelectorCount(6, 'td[data-slot="calendar-week-number"] > div[data-phem-calendar-target="weekNumber"]');
    }

    public function testTheBrowserKnowsTheRulesOfTheSelection(): void
    {
        // A part out of the calendar selects a day in the browser, also when the server shows the months.
        $this->mount(self::APP.'MonthCalendarDemo', ['disabled' => ['2026-12-24']])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-today-value="2026-12-18"][data-phem-calendar-disabled-value=\'["2026-12-24"]\']:not([data-phem-calendar-month-value])');

        // With no `today`, the browser marks its own day. The first mark is the day of the server.
        $this->mount(self::APP.'DateValueDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-month-value]:not([data-phem-calendar-today-value])')
            ->assertSelectorExists(\sprintf('td[data-day="%s"][data-today] > button[aria-current="date"]', date('Y-m-d')));
    }

    public function testAValueShowsTheSelectionOutOfTheCalendar(): void
    {
        $this->mount(self::APP.'DateValueDemo')
            ->assertSelectorExists('div[data-slot="calendar"][id="stay"]')
            ->assertSelectorExists('span[data-slot="calendar-value"][data-phem-calendar-for="stay"][data-phem-calendar-date-style="long"][placeholder="Pick a date"][data-placeholder]')
            ->assertSelectorTextContains('[data-slot="calendar-value"]', 'Pick a date');

        $this->mount(self::APP.'DateValueDemo', ['value' => '2026-12-18'])
            ->assertSelectorExists('[data-slot="calendar-value"]:not([data-placeholder])')
            ->assertSelectorTextContains('[data-slot="calendar-value"]', 'December 18, 2026');

        // A value that is not a day is no selection.
        $this->mount(self::APP.'DateValueDemo', ['value' => '2026-02-30'])
            ->assertSelectorTextContains('[data-slot="calendar-value"]', 'Pick a date');
    }

    public function testAValueHasAStyle(): void
    {
        foreach (['short' => '12/8/2026', 'medium' => 'Dec 8, 2026', 'long' => 'December 8, 2026', 'full' => 'Tuesday, December 8, 2026'] as $style => $text) {
            $this->mount(self::APP.'DateValueDemo', ['value' => '2026-12-08', 'dateStyle' => $style])
                ->assertSelectorExists('[data-phem-calendar-date-style="'.$style.'"]')
                ->assertSelectorTextContains('[data-slot="calendar-value"]', $text);
        }
    }

    public function testAValueShowsTheTwoDaysOfARange(): void
    {
        $this->mount(self::APP.'DateValueDemo', ['value' => ['2026-12-08', '2026-12-18'], 'dateStyle' => 'medium'])
            ->assertSelectorTextContains('[data-slot="calendar-value"]', 'Dec 8, 2026 - Dec 18, 2026');

        $this->mount(self::APP.'DateValueDemo', ['value' => ['2026-12-08', '2026-12-08']])
            ->assertSeeHtml('>December 8, 2026</span>');

        $this->mount(self::APP.'DateValueDemo', ['value' => []])
            ->assertSelectorTextContains('[data-slot="calendar-value"]', 'Pick a date');
    }

    #[RequiresPhpExtension('intl')]
    public function testAValueHasTheLocaleOfItsCalendar(): void
    {
        $this->mount(self::APP.'DateValueDemo', ['value' => '2026-12-18', 'locale' => 'fr'])
            ->assertSelectorTextContains('[data-slot="calendar-value"]', '18 décembre 2026');

        // The digits 0 to 9, as in the browser.
        $this->mount(self::APP.'DateValueDemo', ['value' => '2026-12-18', 'locale' => 'ar-SA', 'dateStyle' => 'medium'])
            ->assertSelectorTextContains('[data-slot="calendar-value"]', '2026');
    }

    public function testTheButtonsShowThePreviousAndTheNextMonths(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-on-call]:not([data-phem-calendar-month-value])')
            ->assertSelectorExists('button[data-slot="calendar-previous"][data-phem-on-click][data-phem-lock]:not([data-phem-calendar-target])')
            ->click('button[data-slot="calendar-next"]')
            ->assertState('month', '2027-01')
            ->assertSelectorTextContains('[data-slot="calendar-caption-label"]', 'January 2027')
            ->assertSelectorExists('table[aria-label="January 2027"] td[data-day="2027-01-01"]:not([data-outside])')
            ->click('button[data-slot="calendar-previous"]')
            ->click('button[data-slot="calendar-previous"]')
            ->assertSelectorTextContains('[data-slot="calendar-caption-label"]', 'November 2026');
    }

    public function testMinAndMaxStopTheButtonsAndDisableTheDays(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo', ['min' => '2026-12-10', 'max' => '2027-01-20'])
            // On the month of `min`, Previous keeps the focus: it is aria-disabled, not disabled.
            ->assertSelectorExists('button[data-slot="calendar-previous"][aria-disabled="true"][data-disabled]:not([disabled]):not([data-phem-on-click])')
            ->assertSelectorExists('td[data-day="2026-12-09"][data-disabled] > button[disabled]:not([data-phem-on-click])')
            ->assertSelectorExists('td[data-day="2026-12-10"]:not([data-disabled]) > button:not([disabled])')
            ->click('button[data-slot="calendar-next"]')
            ->assertSelectorExists('button[data-slot="calendar-next"][aria-disabled="true"]:not([data-phem-on-click])')
            ->assertSelectorExists('td[data-day="2027-01-21"][data-disabled]')
            ->assertSelectorExists('button[data-slot="calendar-previous"][data-phem-on-click]');
    }

    public function testTheDaysAreThePartsOfTheKeyboardController(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-controller="phem-calendar"]:not([data-phem-calendar-min-value]):not([data-phem-calendar-max-value]):not([data-phem-calendar-week-starts-on-value])')
            ->assertSelectorCount(35, 'td[data-slot="calendar-day"] > button[data-phem-calendar-target="day"][data-phem-calendar-date]')
            ->assertSelectorExists('td[data-day="2026-12-18"] > button[data-phem-calendar-date="2026-12-18"]');

        $this->mount(self::APP.'OwnCalendarDemo', ['min' => '2026-12-10', 'max' => '2027-01-20', 'weekStartsOn' => 1, 'disabled' => ['2026-12-24']])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-min-value="2026-12-10"][data-phem-calendar-max-value="2027-01-20"][data-phem-calendar-week-starts-on-value="1"]')
            ->assertSelectorExists('td[data-day="2026-12-24"] > button[disabled][data-phem-calendar-target="day"][data-phem-calendar-date="2026-12-24"]');
    }

    public function testAKeyShowsTheMonthOfADayOutOfTheMonths(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo', ['max' => '2027-02-10'])
            ->call('[data-slot="calendar"]', ['day' => '2027-01-18'])
            ->assertState('month', '2027-01')
            ->assertSelectorExists('table[aria-label="January 2027"] td[data-day="2027-01-18"]:not([data-outside])')
            // The browser makes the detail: a wrong day changes nothing.
            ->call('[data-slot="calendar"]', ['day' => '2027-13-40'])
            ->call('[data-slot="calendar"]', ['month' => '2027-02'])
            ->call('[data-slot="calendar"]', 'tomorrow')
            ->assertState('month', '2027-01')
            // A day after `max` shows the month of `max`.
            ->call('[data-slot="calendar"]', ['day' => '2028-01-18'])
            ->assertSelectorTextContains('[data-slot="calendar-caption-label"]', 'February 2027');
    }

    public function testADisabledDayAndAModifierMarkTheirCells(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['disabled' => ['2026-12-24'], 'modifiers' => ['booked' => ['2026-12-24', '2026-12-25']]])
            ->assertSelectorExists('td[data-day="2026-12-24"][data-disabled][data-booked] > button[disabled][data-disabled]')
            ->assertSelectorExists('td[data-day="2026-12-25"][data-booked]:not([data-disabled]) > button:not([disabled])')
            ->assertSelectorCount(2, 'td[data-booked]')
            ->assertSelectorCount(1, 'td[data-disabled]');
    }

    public function testTheWeeksOfTheMonth(): void
    {
        // February 2026 starts on a Sunday: 4 weeks, and 6 with fixedWeeks.
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultMonth' => '2026-02'])
            ->assertSelectorCount(4, 'tr[data-slot="calendar-week"]')
            ->assertSelectorNotExists('td[data-outside]');

        $this->mount(self::APP.'OwnCalendarDemo', ['defaultMonth' => '2026-02', 'fixedWeeks' => true])
            ->assertSelectorCount(6, 'tr[data-slot="calendar-week"]')
            ->assertSelectorCount(14, 'td[data-outside]');

        // With Monday as the first day, its first week starts in January.
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultMonth' => '2026-02', 'weekStartsOn' => 1])
            ->assertSelectorCount(5, 'tr[data-slot="calendar-week"]')
            ->assertSelectorExists('th[data-slot="calendar-weekday"][aria-label="Monday"]:first-child')
            ->assertSelectorExists('tr:first-child > td[data-day="2026-01-26"]:first-child');
    }

    public function testTheDaysOfTheOtherMonthsCanHide(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['showOutsideDays' => false])
            ->assertSelectorCount(4, 'td[data-outside][data-hidden][class~="data-hidden:invisible"]:empty')
            ->assertSelectorCount(31, 'td[data-slot="calendar-day"] > button');
    }

    public function testTheNumbersOfTheWeeks(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['defaultMonth' => '2026-01', 'showWeekNumber' => true])
            ->assertSelectorExists('tr[data-slot="calendar-weekdays-row"] > th[data-slot="calendar-week-number-header"]:first-child')
            ->assertSelectorCount(5, 'tr[data-slot="calendar-week"] > td[data-slot="calendar-week-number"][role="rowheader"]:first-child')
            // The week of January 1 is week 1, with its days of December.
            ->assertSelectorTextContains('tr[data-slot="calendar-week"]:first-child > td[data-slot="calendar-week-number"]', '01')
            ->assertSelectorTextContains('tr[data-slot="calendar-week"]:last-child > td[data-slot="calendar-week-number"]', '05')
            ->assertSelectorExists('td[data-slot="calendar-day"][class~="[&:nth-child(2)[data-selected]_button]:rounded-s-(--cell-radius)"]');
    }

    public function testTheDropdownsShowAMonthAndAYear(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo', ['captionLayout' => 'dropdown'])
            ->assertSelectorExists('[data-slot="calendar-caption"] > [data-slot="calendar-dropdowns"] > span[data-slot="calendar-dropdown"] > select[aria-label="Month"][data-phem-on-change]')
            ->assertSelectorCount(12, 'select[aria-label="Month"] > option')
            ->assertSelectorExists('select[aria-label="Month"] > option[value="12"][selected]')
            ->assertSelectorTextContains('select[aria-label="Month"] + [data-slot="calendar-caption-label"][aria-hidden="true"]', 'Dec')
            // The last 100 years, to the year of today.
            ->assertSelectorCount(101, 'select[aria-label="Year"] > option')
            ->assertSelectorExists('select[aria-label="Year"] > option[value="1926"]:first-child')
            ->assertSelectorExists('select[aria-label="Year"] > option[value="2026"][selected]:last-child')
            ->assertSelectorTextContains('[data-slot="calendar-dropdowns"] > [role="status"]', 'December 2026')
            ->change('select[aria-label="Month"]', '3')
            ->assertState('month', '2026-03')
            ->assertSelectorExists('select[aria-label="Month"] > option[value="3"][selected]')
            ->change('select[aria-label="Year"]', '1999')
            ->assertState('month', '1999-03')
            ->assertSelectorExists('table[aria-label="March 1999"]');
    }

    public function testTheDropdownsHaveTheRangeOfMinAndMax(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo', ['captionLayout' => 'dropdown', 'min' => '2026-11-15', 'max' => '2028-02-10'])
            ->assertSelectorCount(3, 'select[aria-label="Year"] > option')
            ->assertSelectorExists('select[aria-label="Month"] > option[value="10"][disabled]')
            ->assertSelectorExists('select[aria-label="Month"] > option[value="11"]:not([disabled])')
            // A month before `min` shows the month of `min`.
            ->change('select[aria-label="Month"]', '1')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2026-11"]');
    }

    public function testTwoMonthsAreSideBySide(): void
    {
        $this->mount(self::APP.'MonthCalendarDemo', ['months' => 2, 'captionLayout' => 'dropdown'])
            ->assertSelectorCount(2, '[data-slot="calendar-months"] > [data-slot="calendar-month"]')
            ->assertSelectorCount(1, '[data-slot="calendar-nav"]')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2026-12"] + [data-slot="calendar-month"][data-month="2027-01"]')
            // The select of the second month keeps the first month before it.
            ->change('[data-month="2027-01"] select[aria-label="Month"]', '6')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2027-05"] + [data-slot="calendar-month"][data-month="2027-06"]');
    }

    public function testTheParentOwnsTheSelectionAndTheMonth(): void
    {
        $this->mount(self::APP.'OwnedCalendarDemo')
            // The server owns the selection: each day has the handler, and the browser shows the
            // choice before the answer.
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-optimistic-value="true"][data-phem-calendar-selected-value="2026-12-10"]')
            ->assertSelectorExists('td[data-day="2026-12-10"][data-selected] > button[data-selected][data-phem-on-click][data-phem-lock]')
            ->click('td[data-day="2026-12-24"] > button')
            ->assertState('date', '2026-12-24')
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2026-12-24"]')
            ->assertSelectorExists('td[data-day="2026-12-24"][data-selected]')
            ->assertSelectorTextContains('output', '2026-12-24')
            ->click('td[data-day="2026-12-24"] > button')
            ->assertState('date', null)
            ->assertSelectorNotExists('td[data-selected]')
            ->assertSelectorTextContains('output', 'none')
            ->click('button[data-slot="calendar-next"]')
            ->assertState('month', '2027-01')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2027-01"]')
            ->change('select[aria-label="Month"]', '4')
            ->assertState('month', '2027-04')
            // A handler of the parent sets the day and the month.
            ->click('#preset')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2027-01"] td[data-day="2027-01-05"][data-selected]');
    }

    public function testARangeHasAStartAMiddleAndAnEnd(): void
    {
        $this->mount(self::APP.'RangeCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"][data-mode="range"][data-phem-calendar-mode-value="range"][data-phem-calendar-selected-value="2026-01-12/2026-02-11"] table[aria-multiselectable="true"]')
            ->assertSelectorExists('[data-month="2026-01"] td[data-day="2026-01-12"][data-selected][data-range-start]:not([data-range-end]) > button[data-range-start][data-selected]')
            ->assertSelectorExists('[data-month="2026-01"] td[data-day="2026-01-13"][data-selected][data-range-middle] > button[data-range-middle]')
            ->assertSelectorExists('[data-month="2026-02"] td[data-day="2026-02-11"][data-selected][data-range-end] > button[data-range-end]')
            ->assertSelectorNotExists('[data-month="2026-02"] td[data-day="2026-02-12"][data-selected]');

        // The days of November in the grid of December are in the range too.
        $this->mount(self::APP.'OwnCalendarDemo', ['mode' => 'range', 'defaultSelected' => ['2026-11-28', '2026-12-03'], 'defaultMonth' => '2026-12'])
            ->assertSelectorExists('td[data-day="2026-11-29"][data-outside][data-range-middle]')
            ->assertSelectorExists('td[data-day="2026-12-03"][data-range-end]');
    }

    public function testAClickMovesAnEndOfTheRange(): void
    {
        $this->mount(self::APP.'RangeCalendarDemo')
            // A day after the start moves the end.
            ->click('[data-month="2026-01"] td[data-day="2026-01-20"] > button')
            ->assertState('range', ['2026-01-12', '2026-01-20'])
            // A day before the start moves the start.
            ->click('[data-month="2026-01"] td[data-day="2026-01-05"] > button')
            ->assertState('range', ['2026-01-05', '2026-01-20'])
            // An end keeps only its day: the start and the end of the range.
            ->click('[data-month="2026-01"] td[data-day="2026-01-20"] > button')
            ->assertState('range', ['2026-01-20', '2026-01-20'])
            ->assertSelectorExists('[data-month="2026-01"] td[data-day="2026-01-20"][data-range-start][data-range-end]')
            // The day of a range of one day clears the range.
            ->click('[data-month="2026-01"] td[data-day="2026-01-20"] > button')
            ->assertState('range', [])
            ->assertSelectorNotExists('td[data-selected]')
            ->click('[data-month="2026-01"] td[data-day="2026-01-08"] > button')
            ->assertState('range', ['2026-01-08', '2026-01-08']);
    }

    public function testTheServerShowsTheMonthsOfTheDaysWithAHandler(): void
    {
        // The handler of a day has its day: the browser can't make the days of another month.
        $this->mount(self::APP.'RangeCalendarDemo')
            ->assertSelectorExists('div[data-slot="calendar"]:not([data-phem-calendar-month-value])')
            ->click('button[data-slot="calendar-next"]')
            ->assertSelectorExists('[data-slot="calendar-month"][data-month="2026-02"] + [data-slot="calendar-month"][data-month="2026-03"]')
            ->click('[data-month="2026-03"] td[data-day="2026-03-20"] > button')
            ->assertState('range', ['2026-01-12', '2026-03-20']);
    }

    public function testARangeOfTheCalendarHasTwoInputs(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['mode' => 'range', 'defaultSelected' => ['2026-12-20', '2026-12-08'], 'name' => 'stay'])
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-calendar-selected-value="2026-12-08/2026-12-20"]')
            ->assertSelectorExists('input[type="hidden"][name="stay[from]"][value="2026-12-08"][data-phem-calendar-target="from"]')
            ->assertSelectorExists('input[type="hidden"][name="stay[to]"][value="2026-12-20"][data-phem-calendar-target="to"]');
    }

    public function testYourOwnMonthsUseTheParts(): void
    {
        $this->mount(self::APP.'CustomCalendarDemo')
            ->assertSelectorCount(35, 'td[data-slot="calendar-day"] > button > span')
            ->assertSelectorTextContains('td[data-day="2026-12-18"][data-today] > button', '18')
            ->assertSelectorExists('[data-slot="calendar-nav"] > [data-slot="calendar-previous"]')
            ->assertSelectorTextContains('[data-slot="calendar-caption-label"]', 'December 2026')
            ->assertSelectorCount(35, 'td[data-slot="calendar-day"] > button[data-phem-calendar-target="day"]')
            // Only PHP can render the children: the server shows the months, in the state of the calendar.
            ->assertSelectorExists('div[data-slot="calendar"][data-phem-on-call]:not([data-phem-calendar-month-value])')
            ->click('button[data-slot="calendar-next"]')
            ->assertState('shown', '2027-01', in: '[data-slot="calendar"]');
    }

    #[RequiresPhpExtension('intl')]
    public function testALocaleGivesTheNamesAndTheFirstDayOfTheWeek(): void
    {
        $this->mount(self::APP.'OwnCalendarDemo', ['locale' => 'fr', 'captionLayout' => 'dropdown'])
            ->assertSelectorExists('table[aria-label="décembre 2026"]')
            ->assertSelectorExists('th[data-slot="calendar-weekday"][aria-label="lundi"]:first-child')
            ->assertSelectorExists('td[data-day="2026-12-18"] > button[aria-label="vendredi 18 décembre 2026"]')
            ->assertSelectorTextContains('select[aria-label="Month"] > option[value="12"]', 'déc.')
            // Monday is the first day: the first week starts on November 30.
            ->assertSelectorExists('tr[data-slot="calendar-week"]:first-child > td[data-day="2026-11-30"]:first-child');

        // The digits 0 to 9, also in a locale with other digits.
        $this->mount(self::APP.'OwnCalendarDemo', ['locale' => 'ar-SA'])
            ->assertSelectorTextContains('td[data-day="2026-12-18"] > button', '18')
            ->assertSelectorExists('table[aria-label="ديسمبر 2026"]');
    }
}
