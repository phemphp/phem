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

use Phem\Html;
use Phem\Test\InteractsWithPhem;

final class EmptyTest extends UiTestCase
{
    use InteractsWithPhem;

    private const array PARTS = [
        'EmptyRoot' => 'empty',
        'EmptyHeader' => 'empty-header',
        'EmptyMedia' => 'empty-media',
        'EmptyTitle' => 'empty-title',
        'EmptyDescription' => 'empty-description',
        'EmptyContent' => 'empty-content',
    ];

    public function testTheEmptyStateIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\EmptyRoot', ['children' => new Html('No projects yet')])
            ->assertSee('No projects yet')
            ->assertSelectorExists('div[data-slot="empty"][class~="items-center"][class~="text-center"]')
            // The style of the border is ready, but only a class of the caller adds it.
            ->assertSelectorExists('div[data-slot="empty"][class~="border-dashed"][class~="border-border"]')
            ->assertSelectorNotExists('[data-slot="empty"][class~="border"]')
            ->assertSelectorNotExists('[data-slot="empty"][role]')
            ->assertSelectorNotExists('[data-slot="empty"][data-controller]');
    }

    public function testTheMediaHasTwoVariants(): void
    {
        $this->mount('Phem\Ui\EmptyMedia', ['children' => new Html('LT')])
            ->assertSelectorExists('div[data-slot="empty-media"][data-variant="default"][class~="bg-transparent"]')
            ->assertSelectorNotExists('div[class~="bg-muted"]');

        $this->mount('Phem\Ui\EmptyMedia', ['variant' => 'icon', 'children' => new Html('<svg></svg>')])
            ->assertSelectorExists('div[data-slot="empty-media"][data-variant="icon"][class~="bg-muted"][class~="size-8"] > svg')
            ->assertSelectorNotExists('div[class~="bg-transparent"]');
    }

    public function testThePartsAreInTheEmptyState(): void
    {
        $this->mount('Phem\Tests\Ui\App\EmptyDemo')
            ->assertSelectorExists('div#projects[data-slot="empty"][class~="border"][class~="border-dashed"][class~="border-border"]')
            ->assertSelectorExists('#projects > [data-slot="empty-header"] > [data-slot="empty-media"][data-variant="icon"] > svg[aria-hidden="true"]')
            ->assertSelectorTextContains('#projects > [data-slot="empty-header"] > [data-slot="empty-title"] > h2', 'No projects yet')
            ->assertSelectorTextContains('#projects > [data-slot="empty-header"] > [data-slot="empty-description"]', 'Create your first project.')
            ->assertSelectorTextContains('#projects > [data-slot="empty-content"] > button', 'Create a project');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\EmptyRoot', ['className' => 'border-solid p-12', 'children' => new Html('Empty')])
            ->assertSelectorExists('div[data-slot="empty"][class~="border-solid"][class~="p-12"][class~="border-border"]')
            ->assertSelectorNotExists('div[class~="border-dashed"]')
            ->assertSelectorNotExists('div[class~="p-6"]');

        $this->mount('Phem\Ui\EmptyContent', ['className' => 'flex-row gap-2', 'children' => new Html('Empty')])
            ->assertSelectorExists('div[data-slot="empty-content"][class~="flex-row"][class~="gap-2"][class~="items-center"]')
            ->assertSelectorNotExists('div[class~="flex-col"]')
            ->assertSelectorNotExists('div[class~="gap-2.5"]');
    }

    public function testTheOtherAttributesGoToEachPart(): void
    {
        foreach (self::PARTS as $component => $slot) {
            $this->mount('Phem\Ui\\'.$component, ['id' => 'part', 'aria-label' => 'Projects', 'children' => new Html('Empty')])
                ->assertSelectorExists(\sprintf('div#part[data-slot="%s"][aria-label="Projects"]', $slot));
        }
    }

    public function testThePartsHaveNoDarkClass(): void
    {
        // The theme gives the dark values.
        self::assertStringNotContainsString('dark:', $this->mount('Phem\Tests\Ui\App\EmptyDemo')->html());
    }
}
