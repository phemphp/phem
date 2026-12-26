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

final class CommandTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\CommandDemo';
    private const string DIALOG = 'Phem\Tests\Ui\App\CommandDialogDemo';
    private const string SEARCH = 'Phem\Tests\Ui\App\CommandSearchDemo';

    public function testTheRootIsAnInlineComboboxThatKeepsTheText(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div[data-slot="command"][data-controller="phem-combobox"][data-phem-combobox-filter-value="contains"][data-phem-combobox-auto-highlight-value="always"][data-phem-combobox-keep-highlight-value="true"][data-phem-combobox-keep-text-value="true"][class~="max-w-sm"]')
            ->assertSelectorNotExists('[data-phem-combobox-loop-focus-value], [data-phem-combobox-highlight-item-on-hover-value], [data-phem-combobox-locale-value]')
            ->assertSelectorNotExists('[data-phem-combobox-target="popup"]');
    }

    public function testTheOptionsOfTheRoot(): void
    {
        $this->mount(self::SEARCH)
            ->assertSelectorExists('[data-slot="command"][data-phem-combobox-locale-value="fr_FR"][data-phem-combobox-loop-focus-value="false"][data-phem-combobox-highlight-item-on-hover-value="false"]')
            ->assertSelectorNotExists('[data-phem-combobox-filter-value]');
    }

    public function testTheInputHasAnIconAndAnId(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div[data-slot="command-input"][class~="h-12"]:not([class~="h-10"]) > svg[aria-hidden="true"] + input#palette-input[data-slot="command-input-control"]:not([class~="h-12"])[data-phem-combobox-target="input"][aria-label="Search commands"]');
    }

    public function testTheListHasTheGroupsAndTheEmptyTextIsAfterIt(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('[data-slot="command-list"][data-phem-combobox-target="list"][aria-label="Commands"][class~="max-h-72"]')
            ->assertSelectorExists('[data-slot="command-group"][role="group"][data-phem-combobox-target="group"] > [data-slot="command-group-heading"][data-phem-combobox-target="groupLabel"]')
            ->assertSelectorCount(1, '[data-slot="command-group-heading"]')
            ->assertSelectorExists('[data-slot="command-group"] + [data-slot="command-separator"][role="separator"][data-phem-combobox-target="separator"][class~="mx-0"]')
            ->assertSelectorExists('[data-slot="command-list"] + [data-slot="command-empty"][data-phem-combobox-target="empty"] > [data-phem-combobox-text=\'No result for "{query}"\']')
            ->assertSee('Files');
    }

    public function testACommandIsADivOrALink(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#palette-item-new[data-slot="command-item"][data-value="new"][data-keywords^="create"][data-keywords$="add"][data-phem-combobox-target="item"]:not([tabindex]):not([data-phem-dialog-target])')
            ->assertSelectorExists('#palette-item-new > span[data-slot="command-shortcut"][data-phem-combobox-aside]')
            ->assertSelectorExists('a#palette-item-docs[href="/docs"][tabindex="-1"]')
            ->assertSelectorNotExists('[tag], [keywords]');
    }

    public function testADisabledCommandHasNoLink(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#palette-item-open[data-label="Open a file"][aria-disabled="true"][data-disabled=""]')
            ->assertSelectorExists('a#palette-item-private[aria-disabled="true"][data-disabled=""]:not([href])');
    }

    public function testACommandClosesItsDialog(): void
    {
        $this->mount(self::DIALOG)
            ->assertSelectorExists('#palette-item-home[data-phem-dialog-target="close"]')
            ->assertSelectorExists('#palette-item-pin:not([data-phem-dialog-target])')
            ->assertSelectorExists('#palette-item-off:not([data-phem-dialog-target])');
    }

    public function testTheDialogHasANameAndTheClassesOfTheCaller(): void
    {
        $this->mount(self::DIALOG)
            ->assertSelectorExists('div#commands[data-slot="command-dialog"][data-controller="phem-dialog"][data-phem-dialog-dismiss-value="false"]')
            ->assertSelectorExists('#commands:not([class~="max-w-md"]) > dialog[data-slot="command-dialog-popup"][class~="max-w-md"][class~="p-0"] > h2[class~="sr-only"] + p[class~="sr-only"]')
            ->assertSelectorNotExists('dialog[class~="max-w-lg"], dialog[class~="p-4"], dialog[class~="-translate-y-1/2"], dialog[class~="top-1/2"], dialog[class~="-mt-8"]')
            ->assertSee('Go to')
            ->assertSee('Search the pages');
    }

    public function testACommandRunsItsHandler(): void
    {
        $this->mount(self::SEARCH)
            ->click('#palette-item-cut')
            ->assertSelectorTextContains('#done', 'cut');
    }
}
