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
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The recipe of the date picker: a Popover with a Calendar in it, and the date in the trigger. The
 * browser shows the date and the months, with no request.
 */
final class DatePickerTest extends BaseUiTestCase
{
    public function testAChoiceShowsInTheTriggerAndTheFocusStaysOnTheDay(): void
    {
        $page = $this->visitDatePicker();
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $trigger = $demo->locator('[data-slot="popover-trigger"]');

        expect($trigger)->toHaveText('Pick a date');
        $trigger->click();
        expect($demo->getByRole('dialog', ['name' => 'Pick a date']))->toBeVisible();

        // A day of another month: the browser shows the month, and the server does not know it.
        $month = IsoDate::addMonths(date('Y-m'), 2);
        $next = $demo->getByRole('button', ['name' => 'Next month']);
        $next->click();
        $next->click();
        $this->day($demo, $month.'-15')->click();

        expect($trigger)->toHaveText($this->text($month.'-15'));
        expect($demo->getByRole('grid'))->toHaveAttribute('aria-label', IsoDate::at($month.'-01')->format('F Y'));
        expect($demo->locator('[data-slot="calendar-day"][data-selected]'))->toHaveCount(1);

        // The popover stays open, and the keyboard goes on from the day.
        expect($this->day($demo, $month.'-15'))->toBeFocused();
        $page->keyboard()->press('ArrowRight');
        expect($this->day($demo, $month.'-16'))->toBeFocused();
        $page->keyboard()->press('Enter');
        expect($trigger)->toHaveText($this->text($month.'-16'));
        expect($this->day($demo, $month.'-16'))->toBeFocused();

        // The selected day clears the date.
        $page->keyboard()->press('Enter');
        expect($trigger)->toHaveText('Pick a date');

        $page->keyboard()->press('Escape');
        expect($demo->getByRole('dialog'))->toHaveCount(0);
        expect($trigger)->toBeFocused();
        $this->assertNoRequest($page);
    }

    public function testTheFieldNamesTheTriggerWithItsLabelAndItsDate(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'In a field']);
        $day = date('Y-m').'-15';

        // A click on the label opens the calendar.
        $region->locator('label')->click();
        expect($region->getByRole('dialog', ['name' => 'Due date']))->toBeVisible();

        $this->day($region, $day)->click();
        expect($region->getByRole('button', ['name' => 'Due date '.$this->text($day), 'exact' => true]))->toHaveCount(1);
        expect($region->locator('input[name="due"]'))->toHaveValue($day);
        $this->assertNoRequest($page);
    }

    public function testARangeShowsItsTwoDays(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'Range']);
        $trigger = $region->locator('[data-slot="popover-trigger"]');
        $year = date('Y');

        expect($trigger)->toHaveText(\sprintf('Jan 20, %1$s - Feb 9, %1$s', $year));
        $trigger->click();
        expect($region->locator('[data-slot="calendar-month"]'))->toHaveCount(2);

        $this->day($region, $year.'-01-12')->click();
        expect($trigger)->toHaveText(\sprintf('Jan 12, %1$s - Feb 9, %1$s', $year));

        // An end keeps only its day, and a second click on it clears the range.
        $this->day($region, $year.'-01-12')->click();
        expect($trigger)->toHaveText('Jan 12, '.$year);
        $this->day($region, $year.'-01-12')->click();
        expect($trigger)->toHaveText('Pick the dates');
        expect($region->getByRole('dialog'))->toBeVisible();
        $this->assertNoRequest($page);
    }

    public function testTheDateOfBirthClosesThePopover(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'Date of birth']);
        $trigger = $region->locator('[data-slot="popover-trigger"]');

        $trigger->click();
        $region->locator('select[aria-label="Year"]')->selectOption('1990');
        $region->locator('select[aria-label="Month"]')->selectOption('5');
        $this->day($region, '1990-05-17')->click();

        expect($trigger)->toHaveText('May 17, 1990');
        expect($region->getByRole('dialog'))->toHaveCount(0);
        expect($trigger)->toBeFocused();
        $this->assertNoRequest($page);
    }

    public function testAPresetSetsTheDateAndTheMonth(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'Presets']);
        $trigger = $region->locator('[data-slot="popover-trigger"]');
        $day = IsoDate::addDays(date('Y-m-d'), 7);

        $trigger->click();
        $region->getByRole('button', ['name' => 'In a week'])->click();

        expect($trigger)->toHaveText($this->text($day));
        expect($this->day($region, $day))->toHaveAttribute('data-selected', '');

        // The calendar shows the month of the preset, also from another month.
        $region->getByRole('button', ['name' => 'Next month'])->click();
        $region->getByRole('button', ['name' => 'Today'])->click();
        expect($trigger)->toHaveText($this->text(date('Y-m-d')));
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', date('F Y'));
        expect($this->day($region, date('Y-m-d')))->toHaveAttribute('data-selected', '');
        $this->assertNoRequest($page);
    }

    public function testTheInputAndTheCalendarHaveTheSameDate(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'With an input']);
        $input = $region->getByRole('textbox', ['name' => 'Subscription date']);

        expect($input)->toHaveValue('June 1, '.date('Y'));

        // The calendar goes to the date of the text, also in another month.
        $input->fill('March 9, 2027');
        expect($region->locator('[data-slot="calendar-day"][data-selected]'))->toHaveAttribute('data-day', '2027-03-09');
        $input->press('ArrowDown');
        expect($region->getByRole('grid'))->toHaveAttribute('aria-label', 'March 2027');

        $region->getByRole('button', ['name' => 'Next month'])->click();
        $this->day($region, '2027-04-20')->click();
        expect($input)->toHaveValue('April 20, 2027');
        expect($region->getByRole('dialog'))->toHaveCount(0);

        // A text that is not a date selects no day, and stays in the input. The calendar keeps its
        // month: `April 20, 2` is not a day of the year 2.
        foreach (['April 20, 2', 'February 31, 2027', 'soon', ''] as $text) {
            $input->fill($text);
            expect($region->locator('[data-slot="calendar-day"][data-selected]'))->toHaveCount(0);
            expect($region->locator('[role="grid"]'))->toHaveAttribute('aria-label', 'April 2027');
            expect($region->locator('input[name="subscription"]'))->toHaveValue('');
            expect($input)->toHaveValue($text);
        }

        // The case of the letters does not matter: the input shows the date when the user leaves it.
        $input->fill('may 5, 2027');
        expect($region->locator('input[name="subscription"]'))->toHaveValue('2027-05-05');
        $input->press('Tab');
        expect($input)->toHaveValue('May 5, 2027');
        $this->assertNoRequest($page);
    }

    public function testTheInputReadsNaturalLanguage(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'Natural language']);
        $input = $region->getByRole('textbox', ['name' => 'Publication date']);
        $found = $region->locator('[data-slot="field-description"]');

        $input->fill('December 24, 2027');
        expect($found)->toHaveText('Goes live on December 24, 2027.');

        $day = date('Y-m-d', strtotime('2 weeks'));
        $input->fill('2 weeks');
        expect($found)->toHaveText('Goes live on '.$this->text($day).'.');
        $input->press('ArrowDown');
        expect($this->day($region, $day))->toHaveAttribute('data-selected', '');
    }

    public function testARightToLeftPopupAlignsWithTheRightSideOfTheTrigger(): void
    {
        $page = $this->visitDatePicker();
        $region = $page->getByRole('region', ['name' => 'RTL', 'exact' => true]);
        $trigger = $region->locator('[data-slot="popover-trigger"]');
        $popup = $region->getByRole('dialog');

        $trigger->click();
        expect($popup)->toBeVisible();
        $this->waitForAnimations($popup);

        $right = static fn (LocatorInterface $locator): float => (float) $locator->evaluate('el => el.getBoundingClientRect().right');
        self::assertEqualsWithDelta($right($trigger), $right($popup), 0.5);
    }

    /** Opens the page of the examples, and counts the requests that it sends. */
    private function visitDatePicker(): PageInterface
    {
        $page = $this->visitComponent('date-picker');
        $page->evaluate('() => { const fetch = window.fetch; window.requests = 0; window.fetch = (...args) => { window.requests++; return fetch(...args) } }');

        return $page;
    }

    private function assertNoRequest(PageInterface $page): void
    {
        self::assertSame(0, $page->evaluate('() => window.requests'));
    }

    private function day(LocatorInterface $region, string $day): LocatorInterface
    {
        return $region->locator('[data-slot="calendar-day"][data-day="'.$day.'"]:not([data-outside]) button');
    }

    /** The text of a date in a trigger or in an input: `December 18, 2026`. */
    private function text(string $day): string
    {
        return IsoDate::at($day)->format('F j, Y');
    }
}
