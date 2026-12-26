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
use Phem\Ui\Orientation;

final class ButtonGroupTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\ButtonGroupDemo';

    public function testTheGroupIsANativeGroup(): void
    {
        $this->mount('Phem\Ui\ButtonGroup', ['aria-label' => 'Actions', 'children' => new Html('<button>Save</button>')])
            ->assertSelectorExists('div[data-slot="button-group"][role="group"][data-orientation="horizontal"][aria-label="Actions"] > button')
            ->assertSelectorNotExists('[data-controller]')
            ->assertSelectorNotExists('[aria-orientation]')
            ->assertSelectorNotExists('div[class~="flex-col"]');
    }

    public function testTheCallerClassesReplaceTheClassesOfTheGroup(): void
    {
        $this->mount('Phem\Ui\ButtonGroup', ['className' => 'w-full mt-2'])
            ->assertSelectorExists('div[class~="w-full"][class~="mt-2"][class~="items-stretch"]')
            ->assertSelectorNotExists('div[class~="w-fit"]');
    }

    public function testTheSeparatorIsAcrossTheDirectionOfTheGroup(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#search[data-orientation="horizontal"] > [data-slot="button-group-separator"][role="separator"][aria-orientation="vertical"][data-orientation="vertical"]');

        $this->mount(self::DEMO, ['orientation' => Orientation::Vertical])
            ->assertSelectorExists('#search[data-orientation="vertical"][class~="flex-col"] > [data-slot="button-group-separator"][role="separator"][aria-orientation="horizontal"][data-orientation="horizontal"]');
    }

    public function testATextIsADivOrTheLabelOfAControl(): void
    {
        $this->mount('Phem\Ui\ButtonGroupText', ['children' => new Html('kg')])
            ->assertSelectorExists('div[data-slot="button-group-text"]')
            ->assertSee('kg');

        $this->mount(self::DEMO)
            ->assertSelectorExists('#search > label[data-slot="button-group-text"][for="query"] + input#query')
            ->assertSelectorNotExists('[tag]');
    }
}
