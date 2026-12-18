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

final class ListsTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheScrollAreaHasItsParts(): void
    {
        $this->mount(self::APP.'ScrollAreaDemo')
            ->assertSelectorExists('[data-controller="phem-scroll-area"] [data-phem-scroll-area-target="viewport"] [data-phem-scroll-area-target="content"]')
            // The controller gives the viewport its `tabindex`, only when it scrolls.
            ->assertSelectorExists('[data-phem-scroll-area-target="viewport"]:not([tabindex])')
            ->assertSelectorExists('[data-phem-scroll-area-target="scrollbar"][data-orientation="vertical"] [data-phem-scroll-area-target="thumb"]');
    }

    public function testASelectWithNoValueShowsItsPlaceholder(): void
    {
        $this->mount(self::APP.'SelectDemo')
            ->assertSelectorExists('[data-controller="phem-select"]:not([data-phem-select-value-value])')
            // No loop by default, as in Base UI.
            ->assertSelectorExists('[data-controller="phem-select"][data-phem-select-loop-focus-value="false"]')
            ->assertSelectorExists('[data-phem-select-target="icon"][aria-hidden="true"]')
            ->assertSelectorExists('[data-phem-select-target="itemIndicator"][aria-hidden="true"]')
            ->assertSelectorExists('#apple-label[data-phem-select-target="label"]')
            ->assertSelectorExists('button[data-phem-select-target="trigger"][aria-labelledby="apple-label"]')
            ->assertSelectorExists('[data-phem-select-target="value"][data-placeholder][placeholder="Select apple"]')
            ->assertSelectorTextContains('[data-phem-select-target="value"]', 'Select apple')
            ->assertSelectorExists('input[name="apple"][data-phem-select-target="input"]')
            ->assertSelectorExists('[data-phem-select-target="popup"][popover="manual"] [data-phem-select-target="item"][data-value="gala"]')
            ->assertSelectorExists('[data-phem-select-target="value"][data-phem-select-template="{first} (+{others} more)"][data-phem-select-markup]');
    }

    public function testALiveSelectSendsEachChoice(): void
    {
        $this->mount(self::APP.'SelectLiveDemo')
            ->assertSelectorExists('[data-controller="phem-select"] input[data-phem-select-target="input"][data-phem-bind][data-phem-live][value="name"]')
            ->change('[data-controller="phem-select"] input[data-phem-select-target="input"]', 'date')
            ->assertState('sort', 'date');
    }

    public function testASelectWithAValueMarksItsItem(): void
    {
        $this->mount(self::APP.'SelectDemo', ['value' => 'fuji'])
            ->assertSelectorExists('[data-phem-select-value-value="fuji"]')
            ->assertSelectorExists('[data-phem-select-target="value"]:not([data-placeholder])')
            ->assertSelectorExists('[data-value="fuji"][data-selected]');
    }

    public function testTheMenubarTriggersHaveNoCaret(): void
    {
        $this->mount(self::APP.'MenubarDemo')
            ->assertSelectorExists('[data-controller="phem-menubar"][role="menubar"] [data-controller="phem-menu"] button[data-phem-menu-target="trigger"]')
            ->assertSelectorNotExists('button[data-phem-menu-target="trigger"] svg');
    }

    public function testTheItemsOfAMenubarMenuFollowTheDirectionOfTheText(): void
    {
        $this->mount(self::APP.'MenubarDemo')
            ->assertSelectorCount(2, '[data-slot="menu-item"][class~="ps-4"][class~="pe-4"][class~="text-start"]')
            ->assertSelectorExists('[data-slot="menu-checkbox-item"][class~="ps-2.5"][class~="pe-4"][class~="text-start"]')
            ->assertSelectorNotExists('[role^="menuitem"][class~="text-left"]');
    }

    public function testOnlyAMenuOfAMenubarStopsTheAnimationOfAnInstantOpen(): void
    {
        $this->mount(self::APP.'MenubarDemo')
            ->assertSelectorCount(2, '[data-phem-menu-target="popup"]')
            ->assertSelectorCount(2, '[data-phem-menu-target="popup"][class~="data-instant:transition-none"]');
    }

    public function testTheNavigationMenuHasItsParts(): void
    {
        $this->mount(self::APP.'NavigationMenuDemo')
            ->assertSelectorExists('nav[data-phem-navigation-menu-collision-padding-inline-value="20"][data-phem-navigation-menu-flip-value="false"]:not([data-phem-navigation-menu-collision-padding-value])[data-phem-navigation-menu-align-offset-value="-8"]')
            ->assertSelectorExists('nav[data-controller="phem-navigation-menu"] ul[data-phem-navigation-menu-target="list"] li[data-value="overview"] button[data-phem-navigation-menu-target="trigger"] [data-phem-navigation-menu-target="icon"]')
            ->assertSelectorExists('[data-phem-navigation-menu-target="content"][hidden] a[data-phem-navigation-menu-target="link"]')
            ->assertSelectorExists('[data-phem-navigation-menu-target="positioner"][popover="manual"][hidden] [data-phem-navigation-menu-target="popup"] [data-phem-navigation-menu-target="viewport"]')
            ->assertSelectorExists('nav[data-controller="phem-navigation-menu"][class~="min-w-max"]')
            // In the list, the trigger and the link have the look of the list. In a content, the
            // `card` prop gives them the look of a card.
            ->assertSelectorExists('li[data-value="overview"] > button[data-phem-navigation-menu-target="trigger"][class~="flex"][class~="h-control"]:not([class~="block"])')
            ->assertSelectorExists('a[href="/blog"][class~="flex"][class~="h-control"]')
            ->assertSelectorExists('a[href="/start"][class~="block"][class~="p-2"]:not([class~="h-control"])')
            ->assertSelectorExists('li[data-value="handbook"] > button[data-phem-navigation-menu-target="trigger"][class~="block"][class~="p-2"][class~="data-pressed:bg-accent"]:not([class~="h-control"])')
            // A menu in a content is a submenu, as in Base UI: a `<div>` with the width of its place.
            ->assertSelectorExists('[data-phem-navigation-menu-target="content"] div#handbook-menu[data-controller="phem-navigation-menu"]:not([class~="min-w-max"])');
    }
}
