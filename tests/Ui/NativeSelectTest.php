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

final class NativeSelectTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheSelectIsANativeSelectInABoxWithTheIcon(): void
    {
        $this->mount('Phem\Ui\NativeSelect', ['aria-label' => 'Status', 'autocomplete' => 'off'])
            ->assertSelectorExists('div[data-slot="native-select"][data-size="default"] > select[data-slot="native-select-control"][aria-label="Status"][autocomplete="off"][class~="h-control"]')
            ->assertSelectorExists('select + svg[data-slot="native-select-icon"][aria-hidden="true"]')
            ->assertSelectorNotExists('div[aria-label]')
            ->assertSelectorNotExists('[data-controller]')
            ->assertSelectorNotExists('[data-phem-field-target]')
            ->assertSelectorNotExists('select[id]')
            ->assertSelectorNotExists('select[disabled]')
            ->assertSelectorNotExists('select[data-disabled]');
    }

    public function testTheSmallSize(): void
    {
        $this->mount('Phem\Ui\NativeSelect', ['size' => 'sm'])
            ->assertSelectorExists('div[data-size="sm"] > select[data-size="sm"][class~="h-[calc(var(--control-height,2rem)-0.25rem)]"]')
            ->assertSelectorNotExists('select[class~="h-control"]')
            ->assertSelectorNotExists('select[size]');
    }

    public function testADisabledSelect(): void
    {
        $this->mount('Phem\Ui\NativeSelect', ['disabled' => true])
            ->assertSelectorExists('select[disabled][data-disabled=""]');
    }

    public function testTheCallerClassesGoOnTheBox(): void
    {
        $this->mount('Phem\Ui\NativeSelect', ['className' => 'w-full mt-2', 'children' => new Html('')])
            ->assertSelectorExists('div[data-slot="native-select"][class~="w-full"][class~="mt-2"][class~="relative"]')
            ->assertSelectorNotExists('div[class~="w-fit"]')
            ->assertSelectorNotExists('select[class~="mt-2"]');
    }

    public function testTheOptionsAndTheGroups(): void
    {
        $this->mount(self::APP.'NativeSelectDemo')
            ->assertSelectorExists('select[name="team"][required] > option[data-slot="native-select-option"][value=""]')
            ->assertSelectorExists('select > optgroup[data-slot="native-select-opt-group"][label="Product"]:not([disabled]) > option[value="design"][selected]')
            ->assertSelectorCount(1, 'option[selected]')
            ->assertSelectorExists('option[value="research"][disabled]')
            ->assertSelectorExists('optgroup[label="Operations"][disabled] > option[value="support"]:not([disabled])')
            ->assertSelectorTextContains('option[value="design"]', 'Design');
    }

    public function testTheSelectIsTheControlOfItsField(): void
    {
        // The label points to the control of the field, so the `id` of the field wins.
        $this->mount(self::APP.'NativeSelectDemo')
            ->assertSelectorExists('label[for="team-control"]')
            ->assertSelectorExists('select#team-control[data-phem-field-target="control"]')
            ->assertSelectorNotExists('#own');

        $this->mount(self::APP.'NativeSelectInFieldWithNoIdDemo')
            ->assertSelectorExists('select#own[data-phem-field-target="control"]');
    }

    public function testABoundSelectShowsTheStateAndNotItsDefaultValue(): void
    {
        $this->mount(self::APP.'BoundNativeSelectDemo')
            ->assertSelectorExists('select#color[data-phem-bind$=".color"][data-phem-live] > option[value="green"][selected]')
            ->assertSelectorCount(1, '#color > option[selected]')
            ->assertSelectorExists('select#level[data-phem-bind$=".level"]:not([data-phem-live]) > option[value="2"][selected]')
            ->assertSelectorCount(1, '#level > option[selected]')
            ->assertSelectorNotExists('#none > option[selected]');
    }

    public function testAChoiceGoesToTheStateAndTheServerCanChangeIt(): void
    {
        $this->mount(self::APP.'BoundNativeSelectDemo')
            ->fill('#level', '1')
            ->change('#color', 'blue')
            ->assertSelectorTextContains('output', 'blue Low')
            ->assertSelectorExists('#color > option[value="blue"][selected]')
            ->click('#change')
            ->assertSelectorTextContains('output', 'red Low')
            ->assertSelectorExists('#color > option[value="red"][selected]')
            ->assertSelectorCount(1, '#color > option[selected]');
    }
}
