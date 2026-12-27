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

final class KbdTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheKeyIsAKbdWithTheMutedBackground(): void
    {
        $this->mount('Phem\Ui\Kbd', ['children' => new Html('Ctrl')])
            ->assertSee('Ctrl')
            ->assertSelectorExists('kbd[data-slot="kbd"][class~="bg-muted"][class~="text-foreground"][class~="rounded-control"]')
            ->assertSelectorExists('kbd[data-slot="kbd"][class~="font-[family-name:inherit]"]')
            ->assertSelectorNotExists('kbd[class~="text-muted-foreground"]')
            ->assertSelectorNotExists('kbd[class~="font-sans"]')
            ->assertSelectorExists('kbd[data-slot="kbd"][class~="h-5"][class~="min-w-5"][class~="pointer-events-none"][class~="select-none"]')
            ->assertSelectorNotExists('[data-slot="kbd"][role]')
            ->assertSelectorNotExists('[data-slot="kbd"][data-controller]');
    }

    public function testTheGroupIsAKbdAroundItsKeys(): void
    {
        $this->mount('Phem\Tests\Ui\App\KbdDemo')
            ->assertSelectorExists('kbd#palette[data-slot="kbd-group"][class="inline-flex items-center gap-1 [&:dir(rtl)]:flex-row-reverse font-[family-name:inherit]"]')
            ->assertSelectorCount(2, 'kbd#palette > kbd[data-slot="kbd"]')
            ->assertSelectorTextContains('kbd#palette', 'Ctrl')
            ->assertSelectorNotExists('[data-slot="kbd-group"][role]')
            ->assertSelectorNotExists('[data-slot="kbd-group"][data-controller]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Kbd', ['className' => 'rounded-full bg-accent', 'children' => new Html('K')])
            ->assertSelectorExists('kbd[data-slot="kbd"][class~="rounded-full"][class~="bg-accent"][class~="text-foreground"]')
            ->assertSelectorNotExists('kbd[class~="rounded-control"]')
            ->assertSelectorNotExists('kbd[class~="bg-muted"]');

        $this->mount('Phem\Ui\KbdGroup', ['className' => 'gap-0.5', 'children' => new Html('K')])
            ->assertSelectorExists('kbd[data-slot="kbd-group"][class~="gap-0.5"]')
            ->assertSelectorNotExists('kbd[class~="gap-1"]');
    }

    public function testTheOtherAttributesGoToTheRoot(): void
    {
        $this->mount('Phem\Ui\Kbd', ['id' => 'up', 'data-key' => 'ArrowUp', 'children' => new Html('↑')])
            ->assertSelectorExists('kbd#up[data-slot="kbd"][data-key="ArrowUp"]');

        $this->mount('Phem\Ui\KbdGroup', ['id' => 'save', 'children' => new Html('S')])
            ->assertSelectorExists('kbd#save[data-slot="kbd-group"]');
    }

    public function testAKeyInAButtonIsInsideTheButton(): void
    {
        $this->mount('Phem\Tests\Ui\App\KbdDemo')
            ->assertSelectorCount(1, 'button[data-slot="button"] > kbd[data-slot="kbd"][class~="pointer-events-none"]');
    }

    public function testTheKeysHaveNoDarkClass(): void
    {
        $html = $this->mount('Phem\Tests\Ui\App\KbdDemo')->html();

        // The theme gives the dark values.
        self::assertStringNotContainsString('dark:', $html);
    }
}
