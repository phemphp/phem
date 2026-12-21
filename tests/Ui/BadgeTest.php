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

final class BadgeTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheBadgeIsASpanWithTheDefaultVariant(): void
    {
        $this->mount('Phem\Ui\Badge', ['children' => new Html('New')])
            ->assertSee('New')
            ->assertSelectorExists('span[data-slot="badge"][data-variant="default"][class~="bg-primary"][class~="text-primary-foreground"]')
            ->assertSelectorNotExists('[data-slot="badge"][role]')
            ->assertSelectorNotExists('[data-slot="badge"][data-controller]');
    }

    /**
     * @param list<string> $classes
     */
    #[DataProvider('variants')]
    public function testEachVariantHasItsClasses(string $variant, array $classes): void
    {
        $badge = $this->mount('Phem\Ui\Badge', ['variant' => $variant, 'children' => new Html('New')]);

        foreach ($classes as $class) {
            $badge->assertSelectorExists(\sprintf('span[data-slot="badge"][data-variant="%s"][class~="%s"]', $variant, $class));
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function variants(): iterable
    {
        yield 'default' => ['default', ['bg-primary', 'text-primary-foreground', '[a&]:hover:bg-primary/80', 'border-transparent']];
        yield 'secondary' => ['secondary', ['bg-secondary', 'text-secondary-foreground', '[a&]:hover:bg-secondary/80', 'border-transparent']];
        yield 'destructive' => ['destructive', ['bg-destructive/10', 'text-destructive', '[a&]:hover:bg-destructive/20', 'border-transparent']];
        yield 'outline' => ['outline', ['border', 'border-border', 'text-foreground', '[a&]:hover:bg-accent', '[a&]:hover:text-accent-foreground']];
    }

    public function testTheBorderOfTheOutlineVariantReplacesTheTransparentBorder(): void
    {
        $this->mount('Phem\Ui\Badge', ['variant' => 'outline', 'children' => new Html('12')])
            ->assertSelectorExists('span[data-variant="outline"][class~="border-border"]')
            ->assertSelectorNotExists('span[class~="border-transparent"]');
    }

    public function testABadgeCanRenderAsALink(): void
    {
        $this->mount('Phem\Ui\Badge', ['tag' => 'a', 'href' => '/orders', 'children' => new Html('Orders')])
            ->assertSee('Orders')
            ->assertSelectorExists('a[href="/orders"][data-slot="badge"][data-variant="default"]')
            ->assertSelectorNotExists('a[role]')
            ->assertSelectorNotExists('a[tabindex]')
            ->assertSelectorNotExists('a[tag]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Badge', ['className' => 'rounded-full bg-blue-600', 'children' => new Html('New')])
            ->assertSelectorExists('span[data-slot="badge"][class~="rounded-full"][class~="bg-blue-600"][class~="text-primary-foreground"]')
            ->assertSelectorNotExists('span[class~="rounded-control"]')
            ->assertSelectorNotExists('span[class~="bg-primary"]');
    }

    public function testTheOtherAttributesGoToTheRoot(): void
    {
        $this->mount('Phem\Ui\Badge', ['id' => 'count', 'aria-label' => '12 unread', 'children' => new Html('12')])
            ->assertSelectorExists('span#count[data-slot="badge"][aria-label="12 unread"]');
    }

    public function testTheBadgeHasNoDarkClass(): void
    {
        foreach (['default', 'secondary', 'destructive', 'outline'] as $variant) {
            $html = $this->mount('Phem\Ui\Badge', ['variant' => $variant, 'children' => new Html('New')])->html();

            // The theme gives the dark values.
            self::assertStringNotContainsString('dark:', $html);
        }
    }
}
