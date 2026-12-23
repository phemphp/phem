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
use Phem\Ui\Style;

final class LabelTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheLabelIsANativeLabel(): void
    {
        $this->mount('Phem\Ui\Label', ['htmlFor' => 'email', 'children' => new Html('Your email address')])
            ->assertSee('Your email address')
            // The HTML of docs/ui.md.
            ->assertSelectorExists('label[data-slot="label"][for="email"][class="text-sm font-bold text-foreground data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity) flex items-center gap-2 select-none has-[>[data-disabled]]:text-[color-mix(in_oklab,var(--disabled-foreground,var(--muted-foreground))_calc(var(--disabled-opacity,1)*100%),transparent)] peer-data-disabled:text-disabled-foreground peer-data-disabled:opacity-(--disabled-opacity) group-data-disabled:text-disabled-foreground group-data-disabled:opacity-(--disabled-opacity)"]')
            ->assertSelectorNotExists('[data-controller]')
            ->assertSelectorNotExists('[data-phem-field-target]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Label', ['className' => 'flex-col font-normal', 'children' => new Html('Email')])
            ->assertSelectorExists('label[class~="font-normal"][class~="flex"][class~="flex-col"]')
            ->assertSelectorNotExists('label[class~="font-bold"]');
    }

    public function testTheOtherAttributesGoToTheLabel(): void
    {
        $this->mount('Phem\Ui\Label', ['id' => 'email-label', 'data-test' => 'email', 'children' => new Html('Email')])
            ->assertSelectorExists('label#email-label[data-slot="label"][data-test="email"]');
    }

    public function testTheLabelSharesItsClassesWithTheFieldLabel(): void
    {
        $this->mount('Phem\Ui\FieldLabel', ['children' => new Html('Email')])
            ->assertSelectorExists('label[data-slot="field-label"][class="'.Style::LABEL.'"]');

        $label = $this->mount('Phem\Ui\Label', ['children' => new Html('Email')]);

        foreach (explode(' ', Style::LABEL) as $class) {
            $label->assertSelectorExists('label[data-slot="label"][class~="'.$class.'"]');
        }
    }
}
