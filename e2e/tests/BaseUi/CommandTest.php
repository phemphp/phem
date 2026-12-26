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

use function Playwright\Testing\expect;

final class CommandTest extends BaseUiTestCase
{
    public function testTheFilterAndTheHighlight(): void
    {
        $page = $this->visitComponent('command');
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $input = $demo->getByRole('combobox', ['name' => 'Search commands']);
        $line = $demo->locator('[data-slot="command-separator"]');

        // The first command has the highlight, and the arrow keys skip a disabled command.
        expect($demo->getByRole('option', ['name' => 'Calendar']))->toHaveAttribute('data-highlighted', '');
        $input->focus();
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('ArrowDown');
        expect($demo->getByRole('option', ['name' => 'Profile ⌘P']))->toHaveAttribute('data-highlighted', '');

        // A choice keeps the text, the filter and the highlight.
        $input->pressSequentially('i');
        expect($demo->getByRole('option'))->toHaveCount(4);
        expect($line)->toBeVisible();
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('Enter');
        expect($input)->toHaveValue('i');
        expect($demo->getByRole('option', ['name' => 'Profile ⌘P']))->toHaveAttribute('data-highlighted', '');

        // The filter does not search the shortcut, and a line shows only between two groups.
        $input->fill('⌘');
        expect($demo->getByRole('option'))->toHaveCount(0);
        expect($demo->locator('[data-slot="command-empty"]'))->toHaveText('No results found.');
        expect($line)->toBeHidden();
        $input->fill('bill');
        expect($demo->getByRole('option'))->toHaveCount(1);
        expect($demo->getByRole('group'))->toHaveCount(1);
        expect($line)->toBeHidden();
    }

    public function testTheDialog(): void
    {
        $page = $this->visitComponent('command');
        $dialog = $page->getByRole('dialog', ['name' => 'Command palette']);
        $input = $dialog->getByRole('combobox', ['name' => 'Search commands']);
        $trigger = $page->getByRole('button', ['name' => 'Search commands']);

        // The shortcut opens the palette, with the focus in the input. Enter runs the command and
        // closes it, and the focus goes back.
        $trigger->focus();
        $page->keyboard()->press('ControlOrMeta+k');
        expect($input)->toBeFocused();
        $input->pressSequentially('calcu');
        expect($dialog->getByRole('option'))->toHaveCount(1);
        $page->keyboard()->press('Enter');
        expect($dialog)->toBeHidden();
        expect($trigger)->toBeFocused();

        // Each open starts with an empty search. A click on a command, and Escape, close it.
        $trigger->click();
        expect($input)->toHaveValue('');
        expect($dialog->getByRole('option'))->toHaveCount(3);
        expect($dialog->getByRole('option', ['name' => 'Calendar']))->toHaveAttribute('data-highlighted', '');
        $dialog->getByRole('option', ['name' => 'Search Emoji'])->click();
        expect($dialog)->toBeHidden();
        $trigger->click();
        $input->pressSequentially('ca');
        $page->keyboard()->press('Escape');
        expect($dialog)->toBeHidden();
    }

    public function testACommandRunsItsHandler(): void
    {
        $page = $this->visitComponent('command');
        $actions = $page->getByRole('region', ['name' => 'Actions']);
        $input = $actions->getByRole('combobox', ['name' => 'Search the actions']);
        $status = $actions->locator('p[role="status"]');

        // A keyword finds the command. The text stays, so Enter runs it again.
        $input->pressSequentially('new');
        expect($actions->getByRole('option'))->toHaveCount(1);
        $page->keyboard()->press('Enter');
        expect($status)->toHaveText('4 tasks');
        $page->keyboard()->press('Enter');
        expect($status)->toHaveText('5 tasks');
        expect($input)->toHaveValue('new');
        expect($actions->getByRole('option'))->toHaveCount(1);

        // The command that the server disables loses the highlight.
        $input->fill('');
        $actions->getByRole('option', ['name' => 'Clear all the tasks'])->click();
        expect($status)->toHaveText('0 tasks');
        expect($actions->getByRole('option', ['name' => 'Clear all the tasks']))->toHaveAttribute('aria-disabled', 'true');
        expect($actions->getByRole('option', ['name' => 'Add a task']))->toHaveAttribute('data-highlighted', '');

        $input->fill('zzz');
        expect($actions->locator('[data-slot="command-empty"]'))->toHaveText('No action for "zzz"');
    }

    public function testALongListKeepsTheHighlightInView(): void
    {
        $page = $this->visitComponent('command');
        $region = $page->getByRole('region', ['name' => 'Scrollable']);
        $input = $region->getByRole('combobox');
        $list = $region->getByRole('listbox');
        $inView = <<<'JS'
            () => {
                const palette = document.querySelector('#command-scrollable-item-home').closest('[data-slot="command"]');
                const list = palette.querySelector('[role="listbox"]').getBoundingClientRect();
                const item = palette.querySelector('[data-highlighted]').getBoundingClientRect();

                return item.top >= list.top && item.bottom <= list.bottom;
            }
            JS;

        $input->focus();
        $page->keyboard()->press('ArrowUp');
        expect($region->getByRole('option', ['name' => 'Help & Support']))->toHaveAttribute('data-highlighted', '');
        $page->waitForFunction($inView);

        // After the last command, the first one, with the heading of its group.
        $page->keyboard()->press('ArrowDown');
        expect($region->getByRole('option', ['name' => 'Home']))->toHaveAttribute('data-highlighted', '');
        $page->waitForFunction("() => document.querySelector('#command-scrollable-item-home').closest('[role=\"listbox\"]').scrollTop <= 4");

        // The user scrolls the list, and types: the first match is in view.
        $list->evaluate('(el) => { el.scrollTop = el.scrollHeight; }');
        $input->pressSequentially('o');
        expect($region->getByRole('option', ['name' => 'Home']))->toHaveAttribute('data-highlighted', '');
        $page->waitForFunction($inView);
    }

    public function testTheServerSearches(): void
    {
        $page = $this->visitComponent('command');
        $region = $page->getByRole('region', ['name' => 'Server search']);
        $input = $region->getByRole('combobox', ['name' => 'Search the movies']);

        expect($region->locator('text=Type a title or a year.'))->toBeVisible();
        $input->pressSequentially('godfather');
        expect($region->getByRole('option'))->toHaveCount(2);
        $page->keyboard()->press('ArrowDown');
        $page->keyboard()->press('Enter');
        expect($region->locator('p[role="status"]'))->toHaveText('Opened: The Godfather Part II');

        // The choice sends no new search.
        expect($input)->toHaveValue('godfather');
        expect($region->getByRole('option'))->toHaveCount(2);

        $input->fill('zzz');
        expect($region->locator('text=No movie found.'))->toBeVisible();
        $input->fill('will_error');
        expect($region->locator('text=The search failed. Try again.'))->toBeVisible();
    }

    public function testALinkOpensItsPage(): void
    {
        $page = $this->visitComponent('command');
        $region = $page->getByRole('region', ['name' => 'Links']);
        $page->evaluate("() => document.addEventListener('click', (event) => { const link = event.target.closest('a'); if (link) { event.preventDefault(); window.opened = link.href; } })");

        $region->getByRole('combobox')->focus();
        $page->keyboard()->type('pop');
        $page->keyboard()->press('Enter');
        self::assertSame('https://phem.dev/ui/popover/', $page->evaluate('() => window.opened'));

        // Tab goes out of the list, not to its links.
        $page->keyboard()->press('Tab');
        self::assertFalse($page->evaluate("() => document.activeElement.matches('[data-slot=\"command-item\"]')"));
    }
}
