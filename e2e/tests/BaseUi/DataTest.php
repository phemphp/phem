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

/**
 * Table and Pagination: the server sorts, searches and pages the orders of OrderRepository.
 */
final class DataTest extends BaseUiTestCase
{
    public function testTheTableSortsOnTheServerAndKeepsTheSortInTheUrl(): void
    {
        $page = $this->visitComponent('table');
        $server = $page->getByRole('region', ['name' => 'Server data']);
        $total = $server->getByRole('button', ['name' => 'Total', 'exact' => true]);

        // The default sort: the newest orders first.
        expect($server->getByRole('columnheader', ['name' => 'Date']))->toHaveAttribute('aria-sort', 'descending');
        expect($this->firstOrder($server))->toHaveText('ORD-1030');

        $total->click();
        expect($server->getByRole('columnheader', ['name' => 'Total']))->toHaveAttribute('aria-sort', 'ascending');
        expect($server->getByRole('columnheader', ['name' => 'Date']))->not()->toHaveAttribute('aria-sort', 'descending');
        expect($this->firstOrder($server))->toHaveText('ORD-1001');
        $this->waitForQuery($page, 'sort', 'total');
        expect($total)->toBeFocused();

        // The keyboard sorts down: the button keeps the focus.
        $page->keyboard()->press('Enter');
        expect($server->getByRole('columnheader', ['name' => 'Total']))->toHaveAttribute('aria-sort', 'descending');
        expect($this->firstOrder($server))->toHaveText('ORD-1025');
        $this->waitForQuery($page, 'sort', '-total');
        expect($total)->toBeFocused();

        // A reload keeps the sort.
        $page->reload();
        $this->waitForControllers($page);
        expect($server->getByRole('columnheader', ['name' => 'Total']))->toHaveAttribute('aria-sort', 'descending');
        expect($this->firstOrder($server))->toHaveText('ORD-1025');
    }

    public function testThePaginationGoesToAPageAndBackGoesToThePreviousPage(): void
    {
        $page = $this->visitComponent('table');
        $server = $page->getByRole('region', ['name' => 'Server data']);
        $pages = $server->getByRole('navigation', ['name' => 'Pages of orders']);

        expect($pages->getByRole('button', ['name' => 'Previous']))->toHaveAttribute('aria-disabled', 'true');
        expect($pages->getByRole('button', ['name' => 'Page 1']))->toHaveAttribute('aria-current', 'page');

        $two = $pages->getByRole('button', ['name' => 'Page 2']);
        $two->click();
        expect($two)->toHaveAttribute('aria-current', 'page');
        expect($this->firstOrder($server))->toHaveText('ORD-1054');
        expect($two)->toBeFocused();
        $this->waitForQuery($page, 'page', '2');
        expect($pages->getByRole('button', ['name' => 'Previous']))->not()->toHaveAttribute('aria-disabled', 'true');

        $next = $pages->getByRole('button', ['name' => 'Next']);
        $next->click();
        expect($pages->getByRole('button', ['name' => 'Page 3']))->toHaveAttribute('aria-current', 'page');
        expect($this->firstOrder($server))->toHaveText('ORD-1049');
        expect($next)->toBeFocused();
        $this->waitForQuery($page, 'page', '3');

        // The page keeps its history (`history: true`): Back shows page 2 again.
        $page->goBack();
        $this->waitForQuery($page, 'page', '2');
        expect($pages->getByRole('button', ['name' => 'Page 2']))->toHaveAttribute('aria-current', 'page');
        expect($this->firstOrder($server))->toHaveText('ORD-1054');

        // On the last page, Next calls no handler.
        $pages->getByRole('button', ['name' => 'Page 6'])->click();
        expect($next)->toHaveAttribute('aria-disabled', 'true');
        expect($server->locator('tbody tr'))->toHaveCount(7);
    }

    public function testTheSearchGoesToTheFirstPageAndShowsTheEmptyRow(): void
    {
        $page = $this->visitComponent('table');
        $server = $page->getByRole('region', ['name' => 'Server data']);
        $search = $server->getByRole('searchbox', ['name' => 'Search orders']);

        $server->getByRole('button', ['name' => 'Page 2'])->click();
        $this->waitForQuery($page, 'page', '2');

        $search->fill('ada');
        expect($server->getByText('5 orders'))->toBeVisible();
        expect($server->getByRole('button', ['name' => 'Page 1']))->toHaveAttribute('aria-current', 'page');
        expect($server->locator('tbody tr'))->toHaveCount(5);
        $this->waitForQuery($page, 'q', 'ada');
        $this->waitForQuery($page, 'page', null);

        $search->fill('nobody');
        expect($server->getByRole('cell', ['name' => 'No orders match “nobody”.']))->toHaveAttribute('colspan', '5');
        expect($search)->toBeFocused();
    }

    public function testTheRowsPerPageSelectChangesThePages(): void
    {
        $page = $this->visitComponent('table');
        $server = $page->getByRole('region', ['name' => 'Server data']);

        $server->locator('[data-slot="select-trigger"]')->click();
        $page->getByRole('option', ['name' => '25'])->click();
        expect($server->locator('tbody tr'))->toHaveCount(25);
        expect($server->getByRole('button', ['name' => 'Page 3']))->toBeVisible();
        expect($server->getByRole('button', ['name' => 'Page 4']))->toHaveCount(0);
        $this->waitForQuery($page, 'perPage', '25');
    }

    public function testAnInvalidSortInTheUrlShowsTheDefaultSort(): void
    {
        $page = $this->visit('/base-ui/table?sort=evil&page=99');
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);
        $server = $page->getByRole('region', ['name' => 'Server data']);

        // The sort is not a key of the table: the default sort. The page is past the last page.
        expect($server->getByRole('columnheader', ['name' => 'Date']))->toHaveAttribute('aria-sort', 'descending');
        expect($server->getByRole('button', ['name' => 'Page 6']))->toHaveAttribute('aria-current', 'page');
        expect($this->firstOrder($server))->toHaveText('ORD-1034');

        $server->getByRole('button', ['name' => 'Previous'])->click();
        expect($server->getByRole('button', ['name' => 'Page 5']))->toHaveAttribute('aria-current', 'page');
        $this->waitForQuery($page, 'page', '5');
    }

    public function testTheParentCheckboxSelectsTheRowsAndTheBulkActionClearsThem(): void
    {
        $page = $this->visitComponent('table');
        $selection = $page->getByRole('region', ['name' => 'Row selection']);
        $all = $selection->getByRole('checkbox', ['name' => 'Select all orders']);
        $first = $selection->getByRole('checkbox', ['name' => 'Select ORD-1001']);
        $toolbar = $selection->getByRole('toolbar', ['name' => 'Selected orders']);

        expect($toolbar)->toBeHidden();

        // The browser shows the bar: the check sends no event.
        $first->click();
        expect($toolbar)->toBeVisible();
        expect($all)->toHaveAttribute('aria-checked', 'mixed');
        expect($selection->locator('tbody tr')->first())->toHaveCSS('background-color', $this->mutedColor($page));

        $all->click();
        expect($selection->locator('tbody [role="checkbox"][aria-checked="true"]'))->toHaveCount(5);
        expect($all)->toHaveAttribute('aria-checked', 'true');

        $first->click();
        expect($all)->toHaveAttribute('aria-checked', 'mixed');

        // The handler gets the 4 checked rows, and clears them.
        $selection->getByRole('button', ['name' => 'Archive selected'])->click();
        expect($page->getByText('4 orders archived'))->toBeVisible();
        expect($selection->locator('tbody [role="checkbox"][aria-checked="true"]'))->toHaveCount(0);
        expect($all)->toHaveAttribute('aria-checked', 'false');
        expect($toolbar)->toBeHidden();
    }

    public function testAMenuItemOfARowCallsItsHandlerWithTheRow(): void
    {
        $page = $this->visitComponent('table');
        $actions = $page->getByRole('region', ['name' => 'Row actions']);

        $actions->getByRole('button', ['name' => 'Actions of ORD-1002'])->click();
        $page->getByRole('menuitem', ['name' => 'Refund'])->click();
        expect($page->getByText('ORD-1002 refunded'))->toBeVisible();
    }

    public function testTheSortingExampleSortsWithNoUrl(): void
    {
        $page = $this->visitComponent('table');
        $sorting = $page->getByRole('region', ['name' => 'Sorting']);
        $first = $sorting->locator('tbody tr')->first()->locator('th');

        expect($first)->toHaveText('Earth');

        $sorting->getByRole('button', ['name' => 'Moons'])->click();
        expect($first)->toHaveText('Mercury');
        $sorting->getByRole('button', ['name' => 'Moons'])->click();
        expect($first)->toHaveText('Jupiter');
        expect($sorting->getByRole('columnheader', ['name' => 'Moons']))->toHaveAttribute('aria-sort', 'descending');
        self::assertSame('', parse_url($page->url(), \PHP_URL_QUERY) ?? '');
    }

    public function testTheBodyDimsWhileTheComponentIsBusy(): void
    {
        $page = $this->visitComponent('table');
        $loading = $page->getByRole('region', ['name' => 'Loading state']);
        $body = $loading->locator('tbody');

        expect($body)->toHaveCSS('opacity', '1');

        // A component that waits for its event has `aria-busy` (after 200 ms).
        $loading->evaluate('(el) => el.setAttribute("aria-busy", "true")');
        expect($body)->toHaveCSS('opacity', '0.6');
        $loading->evaluate('(el) => el.removeAttribute("aria-busy")');

        // `phem:loading` shows its element while the handler runs. The page records each change: the
        // PHP process of the test runs the handler, which takes 800 ms, so the element can go before
        // the test looks at it.
        $loading->evaluate(<<<'JS'
            (el) => {
                const visible = () => el.querySelector('[role="status"]').checkVisibility()
                window.loadingStates = [visible()]
                const record = () => {
                    if (window.loadingStates.at(-1) !== visible()) window.loadingStates.push(visible())
                }
                new MutationObserver(record).observe(el, { subtree: true, childList: true, attributes: true, attributeFilter: ['hidden'] })
            }
            JS);
        $loading->getByRole('button', ['name' => 'Refresh'])->click();
        $page->waitForFunction('() => window.loadingStates.length === 3', null, ['timeout' => 10_000]);
        self::assertSame([false, true, false], $page->evaluate('() => window.loadingStates'));
        expect($loading->getByText('Loaded 2 times.'))->toBeVisible();
        expect($loading->getByRole('status'))->toBeHidden();
    }

    public function testThePaginationKeepsThePageInTheUrl(): void
    {
        $page = $this->visitComponent('pagination');
        $hero = $page->getByRole('navigation', ['name' => 'Pages', 'exact' => true]);

        $hero->getByRole('button', ['name' => 'Page 5'])->click();
        expect($hero->getByRole('button', ['name' => 'Page 5']))->toHaveAttribute('aria-current', 'page');
        expect($hero->getByRole('button', ['name' => 'Page 5']))->toBeFocused();
        // Page 5 of 10: the ellipses on each side.
        expect($hero->locator('[data-slot="pagination-ellipsis"]'))->toHaveCount(2);
        $this->waitForQuery($page, 'page', '5');

        // Back to the first entry: Turbo gets the page again. The expect() of Playwright PHP
        // blocks the PHP process that answers the request, so wait in the browser.
        $page->goBack();
        $page->waitForFunction('() => document.querySelector(\'nav[aria-label="Pages"] [aria-current="page"]\')?.textContent.trim() === "1"');
        $this->waitForControllers($page);

        $page->reload();
        $this->waitForControllers($page);
        expect($hero->getByRole('button', ['name' => 'Previous']))->toHaveAttribute('aria-disabled', 'true');
    }

    public function testTheSiblingsAndBoundariesSetTheVisiblePages(): void
    {
        $page = $this->visitComponent('pagination');
        $example = $page->getByRole('region', ['name' => 'Siblings and boundaries']);

        $links = $example->locator('[data-slot="pagination-link"]');

        // Page 10 of 20, with 2 siblings and 2 boundaries: 1 2 … 8 9 10 11 12 … 19 20.
        self::assertSame(['1', '2', '8', '9', '10', '11', '12', '19', '20'], $links->evaluateAll('(els) => els.map((el) => el.textContent.trim())'));

        $example->getByRole('button', ['name' => 'Page 19'])->click();
        expect($example->getByRole('button', ['name' => 'Page 19']))->toHaveAttribute('aria-current', 'page');
        self::assertSame(['1', '2', '13', '14', '15', '16', '17', '18', '19', '20'], $links->evaluateAll('(els) => els.map((el) => el.textContent.trim())'));
    }

    /** The reference of the first order of the table. */
    private function firstOrder(LocatorInterface $region): LocatorInterface
    {
        return $region->locator('tbody tr')->first()->locator('th');
    }

    /** Waits until the URL has the value for the key, or has no key with `null`. */
    private function waitForQuery(PageInterface $page, string $key, ?string $value): void
    {
        $page->waitForFunction('([key, value]) => new URLSearchParams(location.search).get(key) === value', [$key, $value]);
    }

    /** The color of a selected row: `--muted`. */
    private function mutedColor(PageInterface $page): string
    {
        return $page->evaluate('() => { const el = document.createElement("div"); el.style.backgroundColor = "var(--muted)"; document.body.append(el); const color = getComputedStyle(el).backgroundColor; el.remove(); return color }');
    }
}
