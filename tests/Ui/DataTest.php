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

/**
 * Table, Pagination, and the rows of a table in a bound CheckboxGroup.
 */
final class DataTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheTableHasItsParts(): void
    {
        $this->mount(self::APP.'SortedTableDemo')
            // The root scrolls on a narrow screen: the attributes go on the <table>.
            ->assertSelectorExists('div[data-slot="table"][class~="overflow-x-auto"] > table[class~="caption-bottom"]')
            ->assertSelectorExists('table > caption[data-slot="table-caption"]')
            ->assertSelectorExists('table > thead[data-slot="table-header"] > tr[data-slot="table-row"] > th[data-slot="table-head"][scope="col"]')
            ->assertSelectorExists('table > tbody[data-slot="table-body"][class~="in-aria-busy:opacity-60"] > tr[data-slot="table-row"]')
            ->assertSelectorExists('table > tfoot[data-slot="table-footer"] > tr > td[data-slot="table-cell"]')
            // A cell with `header` is the header of its row, with the look of a cell.
            ->assertSelectorExists('tbody th[data-slot="table-cell"][scope="row"][class~="font-normal"]')
            ->assertSelectorExists('td[data-slot="table-cell"][class~="text-end"]')
            ->assertSelectorExists('th[data-slot="table-head"][class~="text-end"]');
    }

    public function testASortableHeadIsAButtonWithNoSortYet(): void
    {
        $this->mount(self::APP.'SortedTableDemo')
            ->assertSelectorCount(2, 'th > button[data-slot="table-sort-button"][type="button"][data-phem-on-click][data-phem-lock]')
            ->assertSelectorNotExists('th[aria-sort]')
            // A head with no sortKey is plain text.
            ->assertSelectorNotExists('th:nth-child(2) button')
            ->assertSelectorTextContains('tbody tr:first-child', 'A-1');
    }

    public function testAClickSortsUpThenDown(): void
    {
        $this->mount(self::APP.'SortedTableDemo')
            ->click('th:nth-child(3) button')
            ->assertState('sort', 'total')
            ->assertQuery('sort', 'total')
            ->assertSelectorExists('th:nth-child(3)[aria-sort="ascending"][data-sorted="ascending"]')
            ->assertSelectorCount(1, 'th[aria-sort]')
            ->assertSelectorTextContains('tbody tr:first-child', 'B-2')
            ->click('th:nth-child(3) button')
            ->assertState('sort', '-total')
            ->assertQuery('sort', '-total')
            ->assertSelectorExists('th:nth-child(3)[aria-sort="descending"]')
            ->assertSelectorTextContains('tbody tr:first-child', 'A-1')
            // Another column sorts up first.
            ->click('th:nth-child(1) button')
            ->assertState('sort', 'ref')
            ->assertSelectorExists('th:nth-child(1)[aria-sort="ascending"]')
            ->assertSelectorNotExists('th:nth-child(3)[aria-sort]');
    }

    public function testATableWithNoRowsShowsTheEmptyRow(): void
    {
        $this->mount(self::APP.'SortedTableDemo', ['rows' => []])
            ->assertSelectorExists('tbody > tr[data-slot="table-empty"] > td[colspan="3"]')
            ->assertSelectorTextContains('tr[data-slot="table-empty"]', 'No orders.');
    }

    public function testAHeadWithNoOnSortShowsTheSortWithNoButton(): void
    {
        $this->mount(self::APP.'PlainTableDemo', ['sort' => '-ref'])
            ->assertSelectorExists('th[aria-sort="descending"]')
            ->assertSelectorNotExists('th button');
    }

    public function testThePaginationShowsTheRangeOfThePage(): void
    {
        $this->mount(self::APP.'PagedDemo')
            ->assertSelectorExists('nav[data-slot="pagination"][aria-label="Pages"] > ul[data-slot="pagination-list"] > li[data-slot="pagination-item"] > button[data-slot="pagination-previous"]')
            ->assertSelectorExists('ul > li:last-child > button[data-slot="pagination-next"]')
            ->assertSelectorCount(6, 'button[data-slot="pagination-link"]')
            ->assertSelectorCount(1, '[data-slot="pagination-ellipsis"][aria-hidden="true"]')
            ->assertSelectorExists('button[data-slot="pagination-link"][aria-label="Page 1"][aria-current="page"][data-current]:not([data-phem-on-click])')
            ->assertSelectorExists('button[data-slot="pagination-link"][aria-label="Page 2"][data-phem-on-click][data-phem-lock]')
            // On the first page, Previous keeps the focus: it is aria-disabled, not disabled.
            ->assertSelectorExists('button[data-slot="pagination-previous"][aria-disabled="true"][data-disabled]:not([disabled]):not([data-phem-on-click])')
            ->assertSelectorExists('button[data-slot="pagination-next"][data-phem-on-click]');
    }

    public function testAClickGoesToAPage(): void
    {
        $this->mount(self::APP.'PagedDemo')
            ->click('button[aria-label="Page 5"]')
            ->assertState('page', 5)
            ->assertQuery('page', '5')
            ->assertSelectorExists('button[aria-label="Page 5"][aria-current="page"]')
            ->assertSelectorCount(2, '[data-slot="pagination-ellipsis"]')
            ->click('button[data-slot="pagination-next"]')
            ->assertState('page', 6)
            ->click('button[data-slot="pagination-previous"]')
            ->assertState('page', 5)
            ->click('button[aria-label="Page 10"]')
            ->assertSelectorExists('button[data-slot="pagination-next"][aria-disabled="true"]:not([data-phem-on-click])');
    }

    public function testYourOwnListUsesTheParts(): void
    {
        $this->mount(self::APP.'CustomPaginationDemo')
            ->assertSelectorExists('ul[data-slot="pagination-list"][class~="gap-4"] > li[data-slot="pagination-item"] > button[data-slot="pagination-link"]')
            ->assertSelectorTextContains('button[aria-current="page"]', '#2')
            ->assertSelectorCount(3, 'button[data-slot="pagination-link"]');
    }

    public function testTheShortFormShowsThePageNumbersOnly(): void
    {
        $this->mount(self::APP.'ShortPaginationDemo', ['page' => 3, 'pages' => 4])
            ->assertSelectorCount(4, 'button[data-slot="pagination-link"]')
            ->assertSelectorNotExists('[data-slot="pagination-previous"], [data-slot="pagination-next"], [data-slot="pagination-ellipsis"]')
            // No onPage: no handler, and no text of its own.
            ->assertSelectorNotExists('[data-phem-on-click]')
            ->assertSelectorNotExists('button[aria-label]')
            ->assertSelectorExists('button[aria-current="page"]');
    }

    public function testNoPageCountsAsOnePage(): void
    {
        $this->mount(self::APP.'ShortPaginationDemo', ['page' => 4, 'pages' => 0])
            ->assertSelectorCount(1, 'button[data-slot="pagination-link"]')
            ->assertSelectorExists('button[aria-current="page"]');
    }

    public function testABoundGroupRendersTheBoundValues(): void
    {
        $this->mount(self::APP.'SelectedRowsDemo')
            // The hidden select has the bound list, also `z` of another page.
            ->assertSelectorExists('[data-controller="phem-checkbox-group"] > select[multiple][hidden][data-phem-bind][data-phem-checkbox-group-target="input"]')
            ->assertSelectorExists('select option[value="b"][selected]')
            ->assertSelectorExists('select option[value="z"][selected]')
            ->assertSelectorExists('[data-controller="phem-checkbox-group"][data-phem-checkbox-group-value-value=\'["b","z"]\']')
            ->assertSelectorExists('[data-slot="checkbox"][data-value="b"][data-checked]')
            ->assertSelectorExists('[data-slot="checkbox"][data-value="a"][data-unchecked]')
            ->assertSelectorExists('thead [data-slot="checkbox"][data-indeterminate]')
            // The rows with a checked checkbox have the selected look: on the body, not the head.
            ->assertSelectorExists('tbody[class~="[&_tr:has([data-slot=checkbox][data-checked])]:bg-muted"]');
    }

    public function testTheBoundListGoesWithTheNextEvent(): void
    {
        $this->mount(self::APP.'SelectedRowsDemo')
            // The controller writes the checked values into the select (see its Vitest tests).
            ->fill('select[data-phem-checkbox-group-target="input"]', ['z'])
            ->click('#save')
            ->assertState('selected', ['z'])
            ->assertSelectorExists('[data-slot="checkbox"][data-value="b"][data-unchecked]')
            ->click('#clear')
            ->assertState('selected', [])
            ->assertSelectorNotExists('select option[selected]')
            ->assertSelectorNotExists('tbody [data-slot="checkbox"][data-checked]');
    }
}
