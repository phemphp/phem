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
use PHPUnit\Framework\Attributes\DataProvider;

final class ItemTest extends UiTestCase
{
    use InteractsWithPhem;

    private const array PARTS = [
        'Item' => 'item',
        'ItemMedia' => 'item-media',
        'ItemContent' => 'item-content',
        'ItemTitle' => 'item-title',
        'ItemDescription' => 'item-description',
        'ItemActions' => 'item-actions',
        'ItemHeader' => 'item-header',
        'ItemFooter' => 'item-footer',
        'ItemGroup' => 'item-group',
    ];

    public function testTheItemIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\Item', ['children' => new Html('Report')])
            ->assertSee('Report')
            ->assertSelectorExists('div[data-slot="item"][data-variant="default"][data-size="default"][class~="border-transparent"]')
            ->assertSelectorNotExists('[data-slot="item"][role]')
            ->assertSelectorNotExists('[data-slot="item"][data-controller]');
    }

    /**
     * @param list<string> $classes
     */
    #[DataProvider('looks')]
    public function testEachVariantAndEachSizeHasItsClasses(string $component, string $prop, string $value, array $classes): void
    {
        $item = $this->mount('Phem\Ui\\'.$component, [$prop => $value, 'children' => new Html('Report')]);

        foreach ($classes as $class) {
            $item->assertSelectorExists(\sprintf('div[data-%s="%s"][class~="%s"]', $prop, $value, $class));
        }
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function looks(): iterable
    {
        yield 'outline' => ['Item', 'variant', 'outline', ['border', 'border-border']];
        yield 'muted' => ['Item', 'variant', 'muted', ['border-transparent', 'bg-muted/50']];
        yield 'default size' => ['Item', 'size', 'default', ['gap-3', 'px-4', 'py-3']];
        yield 'sm' => ['Item', 'size', 'sm', ['gap-2.5', 'px-3', 'py-2.5']];
        yield 'xs' => ['Item', 'size', 'xs', ['gap-2', 'px-2.5', 'py-2', 'in-data-[slot=menu-item]:p-0']];
        yield 'icon media' => ['ItemMedia', 'variant', 'icon', ["[&_svg:not([class*='size-'])]:size-4"]];
        yield 'image media' => ['ItemMedia', 'variant', 'image', ['size-10', 'overflow-hidden', '[&_img]:object-cover']];
    }

    public function testAnItemCanRenderAsALink(): void
    {
        $this->mount('Phem\Ui\Item', ['tag' => 'a', 'href' => '/orders', 'children' => new Html('Orders')])
            ->assertSelectorExists('a[href="/orders"][data-slot="item"][class~="[a&]:hover:bg-accent"]')
            ->assertSelectorNotExists('a[role]')
            ->assertSelectorNotExists('a[tag]');
    }

    public function testThePartsAreInTheItem(): void
    {
        $this->mount('Phem\Tests\Ui\App\ItemDemo')
            ->assertSelectorExists('div#files[data-slot="item-group"][role="list"][aria-label="Files"]')
            ->assertSelectorExists('#files > div#report[data-slot="item"][role="listitem"][data-variant="outline"][data-size="sm"]')
            ->assertSelectorTextContains('#report > [data-slot="item-header"]', 'Shared')
            ->assertSelectorExists('#report > [data-slot="item-media"][data-variant="icon"] > svg[aria-hidden="true"]')
            ->assertSelectorTextContains('#report > [data-slot="item-content"] > [data-slot="item-title"] > h3', 'Report')
            ->assertSelectorTextContains('#report > [data-slot="item-content"] > p[data-slot="item-description"]', 'The orders of the week.')
            ->assertSelectorTextContains('#report > [data-slot="item-actions"] > button', 'Open')
            ->assertSelectorTextContains('#report > [data-slot="item-footer"]', '2 pages')
            ->assertSelectorExists('#files > div[role="listitem"] > a#archive[href="/archive"]');
    }

    public function testTheSeparatorIsNotInTheListOfTheScreenReader(): void
    {
        $this->mount('Phem\Tests\Ui\App\ItemDemo')
            ->assertSelectorExists('#files > div[data-slot="item-separator"][role="presentation"][aria-hidden="true"]')
            ->assertSelectorNotExists('[role="separator"]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Item', ['variant' => 'muted', 'className' => 'bg-card p-6', 'children' => new Html('Report')])
            ->assertSelectorExists('div[data-slot="item"][class~="bg-card"][class~="p-6"]')
            ->assertSelectorNotExists('div[class~="bg-muted/50"]')
            ->assertSelectorNotExists('div[class~="px-4"]');

        $this->mount('Phem\Ui\ItemTitle', ['className' => 'block truncate', 'children' => new Html('Report')])
            ->assertSelectorExists('div[data-slot="item-title"][class~="block"][class~="truncate"]')
            ->assertSelectorNotExists('div[class~="flex"]');

        $this->mount('Phem\Ui\ItemDescription', ['className' => 'line-clamp-none', 'children' => new Html('Report')])
            ->assertSelectorExists('p[data-slot="item-description"][class~="line-clamp-none"]')
            ->assertSelectorNotExists('p[class~="line-clamp-2"]');
    }

    public function testTheOtherAttributesGoToEachPart(): void
    {
        foreach (self::PARTS as $component => $slot) {
            $this->mount('Phem\Ui\\'.$component, ['id' => 'part', 'aria-label' => 'Report', 'children' => new Html('Report')])
                ->assertSelectorExists(\sprintf('#part[data-slot="%s"][aria-label="Report"]', $slot));
        }

        $this->mount('Phem\Ui\ItemSeparator', ['id' => 'part'])
            ->assertSelectorExists('div#part[data-slot="item-separator"]');
    }

    public function testThePartsHaveNoDarkClass(): void
    {
        // The theme gives the dark values.
        self::assertStringNotContainsString('dark:', $this->mount('Phem\Tests\Ui\App\ItemDemo')->html());
    }
}
