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

use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

final class SidebarTest extends BaseUiTestCase
{
    public function testTheIconsStayWhenTheSidebarCollapses(): void
    {
        $page = $this->visitComponent('sidebar', newBrowser: true);
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $trigger = $demo->getByRole('button', ['name' => 'Toggle sidebar']);
        $sidebar = $demo->locator('[data-slot="sidebar"]');
        $tooltip = $demo->locator('a[href="/inbox"] [data-slot="tooltip-popup"]');

        // No dialog on a large screen, and no tooltip while the names show.
        expect($demo->getByRole('dialog'))->toHaveCount(0);
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        $demo->getByRole('link', ['name' => 'Inbox'])->hover();
        expect($tooltip)->toHaveAttribute('data-open', '');
        expect($tooltip)->toBeHidden();

        $trigger->click();
        expect($trigger)->toHaveAttribute('aria-expanded', 'false');
        $this->waitForWidth($page, 49);
        $demo->getByRole('link', ['name' => 'Inbox'])->hover();
        expect($tooltip)->toBeVisible();

        // The shortcut, and the rail at the edge.
        $page->keyboard()->press('ControlOrMeta+b');
        expect($sidebar)->toHaveAttribute('data-state', 'expanded');
        $this->waitForWidth($page, 256);
        $demo->locator('[data-slot="sidebar-rail"]')->click();
        expect($sidebar)->toHaveAttribute('data-state', 'collapsed');
    }

    public function testASidebarOutOfTheWindowTakesNoFocus(): void
    {
        $page = $this->visitComponent('sidebar', newBrowser: true);
        $region = $page->getByRole('region', ['name' => 'Off canvas']);
        $trigger = $region->getByRole('button', ['name' => 'Toggle sidebar']);

        expect($region->getByRole('link'))->toHaveCount(0);
        $trigger->click();
        expect($region->getByRole('link'))->toHaveCount(3);

        // The focus goes to the trigger when its link goes away.
        $region->getByRole('link', ['name' => 'Albums'])->focus();
        $trigger->evaluate('(el) => window.Stimulus.getControllerForElementAndIdentifier(el.closest(\'[data-controller="phem-sidebar"]\'), "phem-sidebar").close()');
        expect($trigger)->toBeFocused();
        expect($region->getByRole('link'))->toHaveCount(0);
    }

    public function testTheButtonsOpenTheirSubmenusAndTheirMenus(): void
    {
        $page = $this->visitComponent('sidebar', newBrowser: true);
        $submenus = $page->getByRole('region', ['name' => 'Submenus']);
        $documentation = $submenus->getByRole('button', ['name' => 'Documentation']);

        expect($submenus->getByRole('link', ['name' => 'Tutorials']))->toHaveCount(0);
        $documentation->click();
        expect($documentation)->toHaveAttribute('aria-expanded', 'true');
        expect($submenus->getByRole('link', ['name' => 'Tutorials']))->toBeVisible();
        $submenus->getByRole('button', ['name' => 'Help'])->click();
        expect($submenus->getByRole('link', ['name' => 'Support']))->toHaveCount(0);

        $menus = $page->getByRole('region', ['name' => 'Menus', 'exact' => true]);
        $menus->getByRole('link', ['name' => 'Design'])->hover();
        $menus->getByRole('button', ['name' => 'More for Design'])->click();
        expect($menus->getByRole('menuitem', ['name' => 'Rename']))->toBeVisible();
        $page->keyboard()->press('Escape');
        expect($menus->getByRole('menuitem'))->toHaveCount(0);

        $menus->getByRole('button', ['name' => 'Toggle sidebar'])->click();
        $menus->getByRole('button', ['name' => 'Ada Lovelace, account'])->click();
        expect($menus->getByRole('menuitem', ['name' => 'Log out']))->toBeVisible();
    }

    public function testTheDrawerOfASmallScreen(): void
    {
        $page = $this->visitComponent('sidebar', newBrowser: true);
        $page->setViewportSize(400, 800);
        $region = $page->getByRole('region', ['name' => 'Sections in place']);
        $trigger = $region->getByRole('button', ['name' => 'Toggle sidebar']);
        $drawer = $page->getByRole('dialog', ['name' => 'Sidebar']);

        expect($region->getByRole('button', ['name' => 'Members']))->toHaveCount(0);
        $trigger->click();
        expect($drawer)->toBeVisible();
        $page->keyboard()->press('Escape');
        expect($drawer)->toHaveCount(0);
        expect($trigger)->toBeFocused();

        // A choice in place closes the drawer.
        $trigger->click();
        $drawer->getByRole('button', ['name' => 'Members'])->click();
        expect($region->locator('p[role="status"]'))->toHaveText('Members settings');
        expect($drawer)->toHaveCount(0);

        // A larger screen shows the sidebar in the page, and frees the page.
        $trigger->click();
        expect($drawer)->toBeVisible();
        $page->setViewportSize(1200, 800);
        expect($drawer)->toHaveCount(0);
        expect($region->getByRole('button', ['name' => 'Members']))->toHaveAttribute('aria-current', 'page');
        $trigger->click();
        expect($trigger)->toHaveAttribute('aria-expanded', 'false');
    }

    public function testTheCookieKeepsTheState(): void
    {
        $page = $this->openLayout('/sidebar/one');
        $sidebar = $page->locator('[data-slot="sidebar"]');

        $page->getByRole('button', ['name' => 'Toggle sidebar'])->click();
        expect($sidebar)->toHaveAttribute('data-state', 'collapsed');

        // An event renders the page with the same state, and so does the next page.
        $page->getByRole('button', ['name' => 'Count 0'])->click();
        expect($page->getByRole('button', ['name' => 'Count 1']))->toBeVisible();
        expect($sidebar)->toHaveAttribute('data-state', 'collapsed');
        $page->getByRole('link', ['name' => 'Two'])->click();
        expect($page->getByRole('heading', ['name' => 'Two']))->toBeVisible();
        expect($page->locator('[data-phem-sidebar-open-value="false"]'))->toHaveCount(1);
        expect($sidebar)->toHaveAttribute('data-state', 'collapsed');

        // The page of the cache takes the new state.
        $page->getByRole('button', ['name' => 'Toggle sidebar'])->click();
        expect($sidebar)->toHaveAttribute('data-state', 'expanded');
        $page->goBack();
        expect($page->getByRole('heading', ['name' => 'One']))->toBeVisible();
        expect($sidebar)->toHaveAttribute('data-state', 'expanded');
    }

    public function testTheEdgeStaysInAPageFromRightToLeft(): void
    {
        $page = $this->openLayout('/sidebar/one');
        $page->evaluate("() => { document.documentElement.dir = 'rtl' }");

        // `left` is the left edge: the page starts after the sidebar.
        $page->waitForFunction("() => document.querySelector('main').getBoundingClientRect().left === 256");
        self::assertSame(0, (int) $page->evaluate("() => document.querySelector('[data-slot=\"sidebar-panel\"]').getBoundingClientRect().left"));
    }

    public function testALinkOfTheDrawerClosesIt(): void
    {
        foreach (['/sidebar/', '/sidebar/kept/'] as $path) {
            $page = $this->openLayout($path.'one');
            $page->setViewportSize(400, 800);
            $drawer = $page->getByRole('dialog', ['name' => 'Sidebar']);

            $page->getByRole('button', ['name' => 'Toggle sidebar'])->click();
            $drawer->getByRole('link', ['name' => 'Two'])->click();
            expect($page->getByRole('heading', ['name' => 'Two']))->toBeVisible();
            expect($drawer)->toHaveCount(0);

            $page->goBack();
            expect($page->getByRole('heading', ['name' => 'One']))->toBeVisible();
            expect($drawer)->toHaveCount(0);
            $page->getByRole('button', ['name' => 'Toggle sidebar'])->click();
            expect($drawer)->toBeVisible();
        }
    }

    public function testADialogOfTheSidebarIsNotNested(): void
    {
        $page = $this->openLayout('/sidebar/one');
        $page->getByRole('button', ['name' => 'Help'])->click();
        $dialog = $page->getByRole('dialog', ['name' => 'Help dialog']);

        expect($dialog)->toBeVisible();
        self::assertFalse($dialog->evaluate('(el) => el.hasAttribute("data-nested")'));
        $page->keyboard()->press('Escape');
        expect($dialog)->toHaveCount(0);

        // In the drawer, it is.
        $page->setViewportSize(400, 800);
        $page->getByRole('button', ['name' => 'Toggle sidebar'])->click();
        $page->getByRole('button', ['name' => 'Help'])->click();
        expect($dialog)->toHaveAttribute('data-nested', '');
        $page->keyboard()->press('Escape');
        expect($dialog)->toHaveCount(0);
        expect($page->getByRole('dialog', ['name' => 'Sidebar']))->toBeVisible();
    }

    private function openLayout(string $path): PageInterface
    {
        $page = $this->visitInNewBrowser($path);
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);

        return $page;
    }

    /** Waits until the panel of the first sidebar has this width (px). */
    private function waitForWidth(PageInterface $page, int $width): void
    {
        $page->waitForFunction("(width) => document.querySelector('[data-slot=\"sidebar-panel\"]').offsetWidth === width", $width);
    }
}
