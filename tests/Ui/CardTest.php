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

final class CardTest extends UiTestCase
{
    use InteractsWithPhem;

    private const array PARTS = [
        'Card' => 'card',
        'CardHeader' => 'card-header',
        'CardTitle' => 'card-title',
        'CardDescription' => 'card-description',
        'CardAction' => 'card-action',
        'CardContent' => 'card-content',
        'CardFooter' => 'card-footer',
    ];

    public function testTheCardIsADivWithTheColorsOfTheCard(): void
    {
        $this->mount('Phem\Ui\Card', ['children' => new Html('Orders')])
            ->assertSee('Orders')
            ->assertSelectorExists('div[data-slot="card"][data-size="default"][class~="bg-card"][class~="text-card-foreground"][class~="border-border"][class~="rounded-popup"]')
            ->assertSelectorNotExists('[data-slot="card"][role]')
            ->assertSelectorNotExists('[data-slot="card"][data-controller]');
    }

    #[DataProvider('sizes')]
    public function testEachSizeSetsTheSpaceOfTheCard(string $size, string $class): void
    {
        $this->mount('Phem\Ui\Card', ['size' => $size, 'children' => new Html('Orders')])
            ->assertSelectorExists(\sprintf('div[data-slot="card"][data-size="%s"][class~="%s"]', $size, $class));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sizes(): iterable
    {
        yield 'default' => ['default', '[--card-spacing:--spacing(4)]'];
        yield 'sm' => ['sm', '[--card-spacing:--spacing(3)]'];
    }

    public function testThePartsAreInTheCard(): void
    {
        $this->mount('Phem\Tests\Ui\App\CardDemo')
            ->assertSelectorExists('div#orders[data-slot="card"][data-size="sm"]')
            ->assertSelectorTextContains('#orders > [data-slot="card-header"] > [data-slot="card-title"] > h2', 'Orders')
            ->assertSelectorTextContains('#orders > [data-slot="card-header"] > [data-slot="card-description"]', 'The orders of this week.')
            ->assertSelectorTextContains('#orders > [data-slot="card-header"] > [data-slot="card-action"] > button', 'Export')
            ->assertSelectorTextContains('#orders > [data-slot="card-content"]', '12 orders')
            ->assertSelectorTextContains('#orders > [data-slot="card-footer"]', 'Updated today');
    }

    public function testTheCallerClassesMerge(): void
    {
        // The space of the caller replaces the space of the size.
        $this->mount('Phem\Ui\Card', ['className' => 'bg-muted [--card-spacing:--spacing(6)]', 'children' => new Html('Orders')])
            ->assertSelectorExists('div[data-slot="card"][class~="bg-muted"][class~="[--card-spacing:--spacing(6)]"][class~="text-card-foreground"]')
            ->assertSelectorNotExists('div[class~="bg-card"]')
            ->assertSelectorNotExists('div[class~="[--card-spacing:--spacing(4)]"]');

        $this->mount('Phem\Ui\CardTitle', ['className' => 'text-lg', 'children' => new Html('Orders')])
            ->assertSelectorExists('div[data-slot="card-title"][class~="text-lg"][class~="font-medium"]')
            ->assertSelectorNotExists('div[class~="text-base"]');

        $this->mount('Phem\Ui\CardContent', ['className' => 'px-0', 'children' => new Html('Orders')])
            ->assertSelectorExists('div[data-slot="card-content"][class="px-0"]');

        $this->mount('Phem\Ui\CardFooter', ['className' => 'bg-transparent', 'children' => new Html('Orders')])
            ->assertSelectorExists('div[data-slot="card-footer"][class~="bg-transparent"][class~="border-t"]')
            ->assertSelectorNotExists('div[class~="bg-muted/50"]');
    }

    public function testTheOtherAttributesGoToEachPart(): void
    {
        foreach (self::PARTS as $component => $slot) {
            $this->mount('Phem\Ui\\'.$component, ['id' => 'part', 'aria-label' => 'Orders', 'children' => new Html('Orders')])
                ->assertSelectorExists(\sprintf('div#part[data-slot="%s"][aria-label="Orders"]', $slot));
        }
    }

    public function testThePartsHaveNoDarkClass(): void
    {
        // The theme gives the dark values.
        self::assertStringNotContainsString('dark:', $this->mount('Phem\Tests\Ui\App\CardDemo')->html());
    }
}
