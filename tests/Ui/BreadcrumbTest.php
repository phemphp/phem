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
 * Breadcrumb, and a Menu in one of its items.
 */
final class BreadcrumbTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheBreadcrumbHasItsParts(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            // The kit has no text of its own: the label is the label of the app.
            ->assertSelectorExists('nav[data-slot="breadcrumb"][aria-label="Breadcrumb"][class~="mb-4"] > ol[data-slot="breadcrumb-list"] > li[data-slot="breadcrumb-item"]')
            ->assertSelectorCount(4, 'ol > li[data-slot="breadcrumb-item"]')
            ->assertSelectorCount(3, 'ol > li[data-slot="breadcrumb-separator"][role="presentation"][aria-hidden="true"]')
            ->assertSelectorExists('li[data-slot="breadcrumb-item"][class~="inline-flex"][class~="font-medium"]')
            // One gap for every width: the items do not move when the frame of a preview grows.
            ->assertSelectorExists('ol[data-slot="breadcrumb-list"][class~="gap-2.5"]:not([class*="sm:"])');
    }

    public function testALinkIsAnAnchorWithItsAttributes(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            ->assertSelectorExists('li > a[data-slot="breadcrumb-link"][href="/"][data-turbo-action="replace"]')
            ->assertSelectorTextContains('a[data-slot="breadcrumb-link"]', 'Home');
    }

    public function testTheCurrentPageIsNotALink(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            ->assertSelectorExists('ol > li:last-child > span[data-slot="breadcrumb-page"][role="link"][aria-disabled="true"][aria-current="page"]')
            ->assertSelectorNotExists('ol > li:last-child a');
    }

    public function testASeparatorShowsACaretOrItsChildren(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            // The caret points to the left in a right-to-left text.
            ->assertSelectorCount(2, 'li[data-slot="breadcrumb-separator"] > svg[aria-hidden="true"][class~="[&:dir(rtl)]:rotate-180"]')
            ->assertSelectorTextContains('li[data-slot="breadcrumb-separator"]:not(:has(svg))', '/');
    }

    public function testTheEllipsisIsHiddenFromScreenReaders(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            ->assertSelectorExists('span[data-slot="breadcrumb-ellipsis"][role="presentation"][aria-hidden="true"] > svg');
    }

    public function testAMenuTriggerHasTheLookOfALink(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo')
            ->assertSelectorCount(2, 'li[data-slot="breadcrumb-item"] button[data-slot="menu-trigger"][type="button"][data-phem-menu-target="trigger"][class~="bg-transparent"][class~="hover:text-foreground"]:not([class~="h-control"])')
            // With no caret: the ellipsis only, and the label of the app.
            ->assertSelectorExists('button[data-slot="menu-trigger"][aria-label="More levels"] > [data-slot="breadcrumb-ellipsis"]:only-child')
            // With its caret.
            ->assertSelectorExists('button[data-slot="menu-trigger"]:not([aria-label]) > svg')
            ->assertSelectorNotExists('button[data-slot="menu-trigger"][disabled]');
    }

    public function testADisabledMenuDisablesItsTrigger(): void
    {
        $this->mount(self::APP.'BreadcrumbDemo', ['disabled' => true])
            ->assertSelectorExists('button[data-slot="menu-trigger"][aria-label="More levels"][disabled][data-disabled]');
    }
}
