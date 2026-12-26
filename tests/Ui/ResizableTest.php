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

final class ResizableTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\ResizableDemo';
    private const string BROKEN = 'Phem\Tests\Ui\App\ResizableBroken';

    public function testTheGroups(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#group[data-slot="resizable-panel-group"][data-controller="phem-resizable"][data-orientation="horizontal"][data-phem-resizable-orientation-value="horizontal"][data-phem-resizable-step-value="2"][class~="flex-row"][class~="h-80"]:not([data-phem-resizable-cookie-value])')
            ->assertSelectorExists('#main > div[data-controller="phem-resizable"][data-phem-resizable-orientation-value="vertical"][class~="flex-col"]:not([data-phem-resizable-step-value])');
    }

    public function testTheSizesOfThePanels(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#nav[data-phem-resizable-target="panel"][data-phem-resizable-size="240px"][data-phem-resizable-min="10rem"][data-phem-resizable-max="50%"][data-phem-resizable-collapsed-size="0%"][style="flex: 0 0 240px; min-width: 10rem; max-width: 50%; color: red"][class~="p-2"]:not([data-collapsed])')
            ->assertSelectorExists('#main[data-phem-resizable-size="60%"][style="flex: 0 1 60%; min-width: 0px"]:not([data-phem-resizable-min]):not([data-phem-resizable-max])')
            ->assertSelectorExists('#bottom[style="flex: 1 1 0px; min-height: 0px"]:not([data-phem-resizable-size])');
    }

    public function testAPanelCanStartCollapsed(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#top[data-collapsed=""][style="flex: 0 0 5%; min-height: 0px"]');
    }

    public function testTheHandles(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#nav + [data-slot="resizable-handle"][role="separator"][tabindex="0"][aria-label="Resize the navigation"][aria-orientation="vertical"][data-phem-resizable-target="handle"][class~="cursor-col-resize"] > [data-slot="resizable-handle-grip"]')
            ->assertSelectorExists('#top + [role="separator"][aria-label="Resize"][aria-orientation="horizontal"][aria-disabled="true"][data-disabled=""][class~="cursor-row-resize"]:not([tabindex]):not(:has(*))');
    }

    /** The user can change the cookie: a value that is not a size does not count. */
    #[TestWith([null, 'flex: 0 1 25%; min-width: 20%', 'flex: 0 1 75%; min-width: 0px'])]
    #[TestWith(['{"nav":30.5,"main":69.5}', 'flex: 0 1 30.5%; min-width: 20%', 'flex: 0 1 69.5%; min-width: 0px'])]
    #[TestWith(['{"nav":"240px"}', 'flex: 0 0 240px; min-width: 20%', 'flex: 0 1 75%; min-width: 0px'])]
    #[TestWith(['{"nav":"240px","main":70}', 'flex: 0 0 240px; min-width: 20%', 'flex: 70 1 70%; min-width: 0px'])]
    #[TestWith(['{"nav":"collapsed","main":96}', 'flex: 0 0 4%; min-width: 0px', 'flex: 96 1 96%; min-width: 0px'])]
    #[TestWith(['{"nav":"collapsed","main":"collapsed"}', 'flex: 0 0 4%; min-width: 0px', 'flex: 0 1 75%; min-width: 0px'])]
    #[TestWith(['{"nav":"1px; color: red","main":-3}', 'flex: 0 1 25%; min-width: 20%', 'flex: 0 1 75%; min-width: 0px'])]
    #[TestWith(['nav', 'flex: 0 1 25%; min-width: 20%', 'flex: 0 1 75%; min-width: 0px'])]
    public function testTheCookieGivesTheSizes(?string $cookie, string $nav, string $main): void
    {
        $this->visit('/resizable', cookies: null === $cookie ? [] : ['layout' => $cookie])
            ->assertSelectorExists('[data-phem-resizable-cookie-value="layout"] > #nav[data-phem-resizable-size="25%"][style="'.$nav.'"]')
            ->assertSelectorExists('#main[style="'.$main.'"]');
    }

    public function testACookieNeedsAnIdOnEachPanel(): void
    {
        $this->expectExceptionMessage('A ResizablePanel needs an "id" in a ResizablePanelGroup with a "cookie".');

        $this->mount(self::BROKEN, ['cookie' => 'layout']);
    }

    public function testASizeIsAPercentOrALength(): void
    {
        $this->expectExceptionMessage('A size of a ResizablePanel must be a percent ("25%") or a length in px, rem, em, vw or vh ("240px"), "calc(1px)" given.');

        $this->mount(self::BROKEN, ['size' => 'calc(1px)']);
    }
}
