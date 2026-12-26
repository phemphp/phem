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

final class InputGroupTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\InputGroupDemo';

    public function testTheGroupIsANativeGroup(): void
    {
        $this->mount('Phem\Ui\InputGroup', ['id' => 'search', 'className' => 'w-64', 'children' => new Html('<input>')])
            ->assertSelectorExists('div#search[data-slot="input-group"][role="group"][class~="w-64"][class~="border-input"] > input')
            ->assertSelectorNotExists('div[class~="w-full"]')
            ->assertSelectorNotExists('[data-controller]');
    }

    public function testTheInputIsTheControlOfItsField(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#price-group > input#price-control[data-slot="input-group-input"][data-input-group-control][name="price"][value="10"][data-phem-field-target="control"][class~="border-0"]')
            ->assertSelectorNotExists('#price-group input[class~="border"]')
            ->assertSelectorNotExists('#price-group input[class~="w-40"]');
    }

    public function testTheTextareaIsTheControlOfItsField(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#note-group > textarea#note-control[data-slot="input-group-textarea"][data-input-group-control][name="note"][disabled][data-disabled=""][data-phem-field-target="control"][class~="border-0"]')
            ->assertSee('Hello');
    }

    public function testAnAddonIsADivOrTheLabelOfTheControl(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#price-group > label[data-slot="input-group-addon"][data-align="inline-start"][for="price-control"] > span[data-slot="input-group-text"]')
            ->assertSelectorExists('#price-group > input + div[data-slot="input-group-addon"][data-align="inline-end"]')
            ->assertSelectorNotExists('[tag]')
            ->assertSelectorNotExists('[align]');
    }

    #[DataProvider('sizes')]
    public function testTheSizeOfAButton(string $size, string $class): void
    {
        $this->mount('Phem\Ui\InputGroupButton', ['size' => $size, 'children' => new Html('Copy')])
            ->assertSelectorExists('button[type="button"][data-slot="input-group-button"][data-size="'.$size.'"][class~="border-0"][class~="'.$class.'"]')
            ->assertSelectorNotExists('button[class~="h-control"]')
            ->assertSelectorNotExists('button[size]');
    }

    /** @return iterable<string, array{string, string}> */
    public static function sizes(): iterable
    {
        yield 'xs' => ['xs', 'h-6'];
        yield 'sm' => ['sm', 'h-7'];
        yield 'icon-xs' => ['icon-xs', 'size-6'];
        yield 'icon-sm' => ['icon-sm', 'size-7'];
    }
}
