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

final class OverlaysTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testAClosedCollapsibleHidesItsPanel(): void
    {
        $this->mount(self::APP.'CollapsibleDemo')
            ->assertSelectorExists('[data-controller="phem-collapsible"][data-closed]')
            ->assertSelectorExists('button[data-phem-collapsible-target="trigger"][aria-expanded="false"]')
            ->assertSelectorExists('[data-phem-collapsible-target="panel"][hidden]');
    }

    public function testACollapsiblePanelCanBeHiddenUntilFound(): void
    {
        $this->mount(self::APP.'CollapsibleHiddenUntilFoundDemo')
            ->assertSelectorExists('[data-phem-collapsible-target="panel"][data-phem-collapsible-hidden-until-found][hidden="until-found"]');
    }

    public function testAnOpenCollapsibleShowsItsPanel(): void
    {
        $this->mount(self::APP.'CollapsibleDemo', ['open' => true])
            ->assertSelectorExists('[data-phem-collapsible-open-value="true"][data-open]')
            ->assertSelectorExists('button[data-panel-open][aria-expanded="true"]')
            ->assertSelectorExists('[data-phem-collapsible-target="panel"][data-open]:not([hidden])');
    }

    public function testTheAccordionLinksItsTriggersAndPanels(): void
    {
        $this->mount(self::APP.'AccordionDemo')
            ->assertSelectorExists('#faq[data-controller="phem-accordion"][data-phem-accordion-open-value=\'["start"]\']')
            ->assertSelectorExists('[data-value="what"][data-phem-accordion-target="item"]:not([data-open])')
            ->assertSelectorExists('#faq-what-trigger[aria-controls="faq-what-panel"][aria-expanded="false"]')
            ->assertSelectorExists('#faq-what-panel[role="region"][aria-labelledby="faq-what-trigger"][hidden="until-found"][data-phem-accordion-hidden-until-found]')
            ->assertSelectorExists('#faq-start-trigger[data-panel-open]')
            ->assertSelectorExists('#faq-start-panel[data-open]:not([hidden])')
            ->assertSelectorExists('#faq[data-orientation="vertical"] [data-phem-accordion-target="item"][data-orientation="vertical"] h3[data-orientation="vertical"] #faq-what-trigger[data-orientation="vertical"]')
            ->assertSelectorExists('#faq-what-panel[data-orientation="vertical"]');
    }

    public function testTheDialogIsANativeDialog(): void
    {
        $this->mount(self::APP.'DialogDemo')
            ->assertSelectorExists('[data-controller="phem-dialog"] button[data-phem-dialog-target="trigger"]')
            ->assertSelectorExists('dialog[data-phem-dialog-target="popup"] h2[data-phem-dialog-target="title"]')
            ->assertSelectorExists('dialog p[data-phem-dialog-target="description"]')
            ->assertSelectorExists('dialog button[data-phem-dialog-target="close"]');
    }

    public function testTheAlertDialogHasTheAlertDialogRole(): void
    {
        $html = $this->mount(self::APP.'AlertDialogDemo')
            ->assertSelectorExists('[data-phem-dialog-disable-pointer-dismissal-value="true"] dialog[role="alertdialog"][data-phem-dialog-target="popup"]')
            ->html();

        self::assertMatchesRegularExpression('/data-phem-dialog-target="trigger"[^>]*class="[^"]*text-red-700"|class="[^"]*text-red-700"[^>]*data-phem-dialog-target="trigger"/', $html);
    }

    public function testTheAlertDialogHasDetachedTriggersAViewportAndAPayload(): void
    {
        $this->mount(self::APP.'AlertDialogDetachedDemo')
            ->assertSelectorExists('button#alert-trigger-1[data-phem-dialog-for="alert-detached"][data-phem-dialog-payload="Discard draft?"]:not([data-phem-dialog-target])')
            ->assertSelectorExists('#alert-detached[data-controller="phem-dialog"][data-phem-dialog-trigger-id-value="alert-trigger-1"][data-phem-dialog-disable-pointer-dismissal-value="true"]')
            ->assertSelectorExists('#alert-detached dialog[data-phem-dialog-target="viewport"] > div[role="alertdialog"][data-phem-dialog-target="popup"]')
            ->assertSelectorExists('div[role="alertdialog"] h2 span[data-phem-dialog-target="payload"]');
    }

    public function testThePopoverHasItsPositionValues(): void
    {
        $this->mount(self::APP.'PopoverDemo')
            ->assertSelectorExists('[data-controller="phem-popover"][data-phem-popover-side-value="bottom"][data-phem-popover-align-value="center"][data-phem-popover-side-offset-value="8"]')
            ->assertSelectorExists('[data-phem-popover-target="popup"][popover="manual"][hidden] [data-phem-popover-target="arrow"][aria-hidden="true"][class~="absolute"]')
            ->assertSelectorExists('[data-phem-popover-target="popup"] h2[data-phem-popover-target="title"]');
    }

    public function testTheTooltipIsOnTop(): void
    {
        $this->mount(self::APP.'TooltipDemo')
            ->assertSelectorExists('[data-controller="phem-tooltip"][data-phem-tooltip-side-value="top"][data-phem-tooltip-side-offset-value="11"]')
            ->assertSelectorExists('button[data-phem-tooltip-target="trigger"][aria-label="Bold"][class~="border-0"]:not([class~="border"])')
            ->assertSelectorExists('[data-phem-tooltip-target="popup"][hidden]');
    }

    public function testATooltipHasDetachedTriggersWithAPayload(): void
    {
        $this->mount(self::APP.'TooltipDetachedDemo')
            ->assertSelectorExists('span#tools[data-controller="phem-tooltip"][data-phem-tooltip-open-value="true"][data-phem-tooltip-trigger-id-value="timer"]')
            ->assertSelectorExists('button#timer[data-phem-tooltip-for="tools"][data-phem-tooltip-payload="Set a timer"]:not([data-phem-tooltip-target])')
            ->assertSelectorExists('button#listen[class~="border"][class~="bg-background"]:not([class~="border-0"])')
            // A row of joined triggers has the radius on its outer corners only.
            ->assertSelectorExists('button#listen[class~="first-of-type:rounded-s-control"][class~="last-of-type:rounded-e-control"]')
            ->assertSelectorExists('button#timer[class~="border"][class~="border-s-0"]')
            ->assertSelectorExists('[data-phem-tooltip-target="popup"] [data-phem-tooltip-target="viewport"]');
    }

    public function testAPopoverHasDetachedTriggersWithAPayload(): void
    {
        $this->mount(self::APP.'PopoverDetachedDemo')
            ->assertSelectorExists('div#panels[data-controller="phem-popover"][data-phem-popover-trigger-id-value="activity"]')
            ->assertSelectorExists('button#activity[data-phem-popover-for="panels"][data-phem-popover-payload="activity"]:not([data-phem-popover-target])')
            ->assertSelectorExists('[data-phem-popover-target="viewport"] > template[data-payload="activity"]');
    }

    public function testAPreviewCardHasDetachedLinks(): void
    {
        $this->mount(self::APP.'PreviewCardDetachedDemo')
            ->assertSelectorExists('div#cards[data-controller="phem-popover"][data-phem-popover-open-on-hover-value="true"]')
            ->assertSelectorExists('a#art[href="/art"][data-phem-popover-for="cards"][data-phem-popover-payload="art"]:not([data-phem-popover-target])')
            ->assertSelectorExists('[data-phem-popover-target="viewport"] > template[data-payload="art"]');
    }

    public function testADialogHasDetachedTriggersAViewportAndACloseConfirmation(): void
    {
        $this->mount(self::APP.'DialogDetachedDemo')
            ->assertSelectorExists('div#shared[data-controller="phem-dialog"][data-phem-dialog-trigger-id-value="two"][data-phem-dialog-confirm-close-value="discard"][data-phem-dialog-final-focus-value="#after"]')
            ->assertSelectorExists('button#two[data-phem-dialog-for="shared"][data-phem-dialog-payload="Dialog 2"]:not([data-phem-dialog-target])')
            ->assertSelectorExists('dialog[data-phem-dialog-target="viewport"] > div[data-phem-dialog-target="popup"] [data-phem-dialog-target="payload"]')
            // In a viewport, the popup keeps the box of a dialog, and the caller places it.
            ->assertSelectorExists('div[data-phem-dialog-target="popup"][class~="border"][class~="bg-popover"][class~="outline-0"]:not([class~="fixed"])')
            ->assertSelectorExists('div#discard[data-controller="phem-dialog"] dialog[role="alertdialog"] button[data-phem-dialog-target="close"][data-phem-dialog-discard]');
    }

    public function testTheTabsSelectTheirDefaultValue(): void
    {
        $this->mount(self::APP.'TabsDemo')
            ->assertSelectorExists('[data-controller="phem-tabs"][data-phem-tabs-active-value="overview"][data-orientation="horizontal"]')
            ->assertSelectorExists('[data-value="overview"][data-phem-tabs-target="tab"][aria-selected="true"][data-active]')
            ->assertSelectorExists('[data-value="projects"][data-phem-tabs-target="tab"][aria-selected="false"]')
            ->assertSelectorExists('[data-value="overview"][data-phem-tabs-target="panel"]:not([hidden])')
            ->assertSelectorExists('[data-value="projects"][data-phem-tabs-target="panel"][hidden][data-hidden]')
            ->assertSelectorExists('[data-phem-tabs-target="list"] [data-phem-tabs-target="indicator"]')
            ->assertSelectorExists('button[role="tab"][type="button"][data-value="projects"]')
            ->assertSelectorNotExists('[data-phem-tabs-target="tab"][href]')
            // A panel with hiddenUntilFound: the browser search finds its text.
            ->assertSelectorExists('[data-value="account"][data-phem-tabs-target="panel"][hidden="until-found"][data-phem-tabs-hidden-until-found]')
            ->assertSelectorExists('[data-value="projects"][data-phem-tabs-target="panel"][hidden]:not([hidden="until-found"])');
    }

    public function testTheMenuPartsHaveTheTargetsOfTheirMenu(): void
    {
        $this->mount(self::APP.'MenuDemo')
            ->assertSelectorExists('[data-controller="phem-menu"][data-phem-menu-align-value="start"] > button[data-phem-menu-target="trigger"]')
            ->assertSelectorExists('[data-phem-menu-target="popup"][popover="manual"] button[data-phem-menu-target="item"]')
            ->assertSelectorExists('[data-phem-menu-target="popup"] [data-controller="phem-menu"][data-phem-menu-open-on-hover-value="true"][data-phem-menu-side-value="inline-end"]')
            ->assertSelectorExists('button[data-phem-menu-target="item"][data-phem-menu-close-on-click="false"]')
            ->assertSelectorExists('button[role="menuitemcheckbox"][aria-checked="true"][data-checked]')
            ->assertSelectorCount(2, 'button[role="menuitemcheckbox"][aria-checked="true"]')
            ->assertSelectorExists('[data-phem-menu-target="group"] button[role="menuitemradio"][data-value="date"][aria-checked="false"][data-unchecked]')
            ->assertSelectorExists('[data-phem-menu-target="group"] button[role="menuitemradio"][data-value="name"][aria-checked="true"][data-checked]')
            // A disabled item keeps the focus of the keyboard, as in Base UI: no `disabled` attribute.
            ->assertSelectorExists('#item-off[aria-disabled="true"][data-disabled]:not([disabled])')
            ->assertSelectorExists('#check-off[aria-disabled="true"][data-disabled]:not([disabled])')
            ->assertSelectorExists('[data-phem-menu-target="separator"][role="separator"][aria-orientation="horizontal"][data-orientation="horizontal"]')
            // Only a menu of a Menubar stops the animation of an instant open.
            ->assertSelectorNotExists('[data-phem-menu-target="popup"][class*="data-instant"]');
    }

    public function testTheItemsOfAMenuFollowTheDirectionOfTheText(): void
    {
        // Logical padding and alignment: the start is the right side in a right-to-left text.
        $this->mount(self::APP.'MenuDemo')
            ->assertSelectorExists('[data-slot="menu-item"][class~="ps-4"][class~="pe-8"][class~="text-start"]')
            ->assertSelectorExists('[data-slot="menu-checkbox-item"][class~="ps-2.5"][class~="pe-8"][class~="text-start"]')
            ->assertSelectorExists('[data-slot="menu-radio-item"][class~="ps-2.5"][class~="pe-8"][class~="text-start"]')
            ->assertSelectorExists('[data-slot="menu-submenu-trigger"][class~="ps-4"][class~="pe-2"][class~="text-start"]')
            ->assertSelectorNotExists('[role^="menuitem"][class~="text-left"]')
            // The caret of a submenu points to the submenu.
            ->assertSelectorExists('[data-slot="menu-submenu-trigger"] > svg[class~="[&:dir(rtl)]:rotate-180"]');
    }

    public function testAMenuHasDetachedTriggersAViewportAndAFilter(): void
    {
        $this->mount(self::APP.'MenuDetachedDemo')
            ->assertSelectorExists('button#file-trigger[data-phem-menu-for="file-menu"][data-phem-menu-payload="file"]:not([data-phem-menu-target])')
            ->assertSelectorExists('#file-menu[data-controller="phem-menu"][data-phem-menu-trigger-id-value="file-trigger"][data-phem-menu-auto-highlight-value="always"][data-phem-menu-filter-value="false"]')
            ->assertSelectorExists('#file-menu input[role="searchbox"][data-phem-menu-target="input"][aria-label="Filter"]')
            ->assertSelectorExists('#file-menu button[data-phem-menu-target="clear"]')
            ->assertSelectorExists('#file-menu div[data-phem-menu-target="empty"][hidden]')
            ->assertSelectorExists('#file-menu [data-phem-menu-target="list"] [data-phem-menu-target="viewport"] template[data-payload="file"]');
    }

    public function testAMenuIsModalUnlessThePointerOpensIt(): void
    {
        $this->mount(self::APP.'MenuOptionsDemo')
            ->assertSelectorExists('#modal[data-phem-menu-modal-value="true"]')
            ->assertSelectorExists('#hover[data-phem-menu-open-on-hover-value="true"]:not([data-phem-menu-modal-value])')
            // `disabled` on the root disables the trigger, and the trigger of a disabled submenu.
            ->assertSelectorExists('#off button[data-phem-menu-target="trigger"][disabled]')
            ->assertSelectorExists('#off-sub[aria-disabled="true"]');
    }

    public function testTheCheckItemsOfAMenuFollowTheStateRules(): void
    {
        $this->mount(self::APP.'MenuStateDemo')
            // A `checked` prop wins over `defaultChecked`.
            ->assertSelectorExists('#controlled[role="menuitemcheckbox"][aria-checked="false"][data-unchecked]:not([data-checked])')
            // `closeOnClick` removes the attribute that keeps the menu open.
            ->assertSelectorExists('#closes:not([data-phem-menu-close-on-click])')
            ->assertSelectorExists('#controlled[data-phem-menu-close-on-click="false"]')
            // The `value` of the group wins over its `defaultValue` and over the `checked` of an item.
            ->assertSelectorExists('#date[aria-checked="false"]')
            ->assertSelectorExists('#name[aria-checked="true"][data-checked]')
            // The group is not the group of an item of a submenu.
            ->assertSelectorExists('#inner[aria-checked="false"]')
            // With no group, `checked` gives the state.
            ->assertSelectorExists('#alone[role="menuitemradio"][aria-checked="true"]:not([data-value])');
    }

    public function testTheContextMenuPartsHaveTheContextMenuTargets(): void
    {
        $this->mount(self::APP.'ContextMenuDemo')
            ->assertSelectorExists('[data-controller="phem-context-menu"] [data-phem-context-menu-target="trigger"]')
            ->assertSelectorExists('[data-phem-context-menu-target="popup"] [data-phem-context-menu-target="item"]')
            ->assertSelectorNotExists('[data-phem-menu-target]');
    }
}
