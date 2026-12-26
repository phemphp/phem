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
use PHPUnit\Framework\Attributes\TestWith;

final class SidebarTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\SidebarDemo';

    public function testTheProviderHasTheStateAndTheWidths(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#layout[data-slot="sidebar-provider"][data-controller="phem-sidebar"][data-phem-sidebar-open-value="true"][class~="[--sidebar-width:20rem]"]:not([class~="[--sidebar-width:16rem]"]):not([data-phem-sidebar-cookie-value])');
    }

    public function testTheSidebarIsADrawerWithOneDialog(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('[data-slot="sidebar"][data-controller="phem-dialog"][data-phem-dialog-swipe-direction-value="left"][data-phem-sidebar-target="panel"][data-phem-sidebar-collapse="icon"][data-state="expanded"][data-collapsible=""][data-variant="sidebar"][data-side="left"]')
            ->assertSelectorExists('[data-slot="sidebar"] > [data-slot="sidebar-gap"] + dialog#main-sidebar[role="group"][aria-label="Main"][data-phem-dialog-target="popup"][data-phem-sidebar-target="dialog"][class~="z-5"]:not([class~="z-10"]):not([open])')
            ->assertSelectorExists('dialog > [data-slot="sidebar-inner"] > [data-slot="sidebar-rail"][aria-hidden="true"][tabindex="-1"][data-phem-sidebar-target="trigger"]');
    }

    #[TestWith(['left', 'left', 'md:border-r'])]
    #[TestWith(['right', 'right', 'md:border-l'])]
    public function testTheSideOfACollapsedSidebar(string $side, string $swipe, string $border): void
    {
        $this->mount(self::DEMO, ['open' => false, 'side' => $side, 'collapsible' => 'offcanvas'])
            ->assertSelectorExists('[data-phem-sidebar-open-value="false"] [data-slot="sidebar"][data-state="collapsed"][data-collapsible="offcanvas"][data-phem-dialog-swipe-direction-value="'.$swipe.'"] > dialog[class~="'.$border.'"]')
            ->assertSelectorExists('[data-slot="sidebar-trigger"][data-phem-sidebar-target="trigger"][aria-expanded="false"]');
    }

    public function testASidebarThatDoesNotCollapseIsNoDrawer(): void
    {
        $this->mount(self::DEMO, ['collapsible' => 'none'])
            ->assertSelectorExists('div#main-sidebar[data-slot="sidebar"][role="group"][aria-label="Main"][data-state="expanded"]:not([data-controller])')
            ->assertSelectorNotExists('dialog, [data-slot="sidebar-gap"]');
    }

    public function testTheTriggers(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div[data-slot="sidebar-inset"] button[data-slot="sidebar-trigger"][data-phem-sidebar-target="trigger"][aria-label="Toggle sidebar"][aria-expanded="true"][data-phem-shortcut="mod+b"][aria-keyshortcuts="Meta+B Control+B"] > svg[aria-hidden="true"]')
            ->assertSelectorExists('button[data-phem-sidebar-for="layout"][aria-label="Other"]:not([data-phem-sidebar-target]):not([aria-expanded]):not([data-phem-shortcut]):not([aria-keyshortcuts]):not(:has(svg))');
    }

    public function testALinkAndAButtonOfAMenu(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('li[data-slot="sidebar-menu-item"] a#home[href="/"][aria-current="page"][data-current=""][data-size="default"]:not([type])')
            ->assertSelectorExists('a#off[aria-disabled="true"]:not([href]):not([disabled])')
            ->assertSelectorExists('button#plain[type="button"][data-size="lg"][data-phem-dialog-target="close"][class~="border-sidebar-border"][class~="h-12"]')
            ->assertSelectorNotExists('[isactive], [current], [tooltip], [variant]');
    }

    public function testTheTooltipOfALinkIsNotReadTwice(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('a#home[data-controller="phem-tooltip"][data-phem-tooltip-side-value="right"] > [data-slot="tooltip-popup"][aria-hidden="true"]')
            ->assertSelectorCount(1, '[data-slot="tooltip-popup"]');

        $this->mount(self::DEMO, ['side' => 'right'])
            ->assertSelectorExists('a#home[data-phem-tooltip-side-value="left"]');
    }

    public function testAButtonOpensTheCollapsibleOfItsItem(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('[data-slot="collapsible"][class~="w-full"]:not([class~="w-48"]):not([class~="min-h-36"]) > button#docs[data-phem-collapsible-target="trigger"][aria-expanded="true"][data-panel-open=""]')
            ->assertSelectorExists('button#nested:not([data-phem-collapsible-target]):not([aria-expanded])')
            ->assertSelectorExists('ul[data-slot="sidebar-menu-sub"] > li[data-slot="sidebar-menu-sub-item"] > a#intro[aria-current="page"]');
    }

    public function testALabelOpensTheCollapsibleOfItsGroup(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#plain-label:not([type]):not([data-phem-collapsible-target])')
            ->assertSelectorExists('button#help-label[type="button"][disabled][data-phem-collapsible-target="trigger"][aria-expanded="false"]')
            ->assertSelectorExists('button#support:not([data-phem-collapsible-target])');
    }

    public function testAButtonOrAnActionOpensTheMenuOfItsItem(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('button#user[data-phem-menu-target="trigger"]:not([disabled])')
            ->assertSelectorExists('a#project:not([data-phem-menu-target]) + button#more[data-phem-menu-target="trigger"][class~="md:opacity-0"]');
    }

    public function testTheSkeletonAndTheSeparator(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorCount(2, '[data-slot="sidebar-menu-skeleton"] > [data-slot="skeleton"]')
            ->assertSelectorExists('[data-slot="skeleton"][style*="--skeleton-width: 55%"]')
            ->assertSelectorExists('[data-slot="sidebar-separator"][role="separator"][class~="data-[orientation=horizontal]:w-auto"]:not([class~="data-[orientation=horizontal]:w-full"])');
    }

    /** @param array<string, string> $cookies */
    #[TestWith([[], 'true'])]
    #[TestWith([['sidebar_state' => 'false'], 'false'])]
    #[TestWith([['sidebar_state' => 'true'], 'true'])]
    #[TestWith([['sidebar_state' => 'other'], 'true'])]
    public function testTheCookieGivesTheState(array $cookies, string $open): void
    {
        $this->visit('/sidebar', cookies: $cookies)
            ->assertSelectorExists('[data-phem-sidebar-cookie-value="sidebar_state"][data-phem-sidebar-open-value="'.$open.'"]')
            ->assertSelectorExists('main button[aria-expanded="'.$open.'"]');
    }
}
