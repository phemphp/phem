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
use Phem\Ui\ValueFormat;

final class DisplayTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheProgressShowsItsValue(): void
    {
        $this->mount('Phem\Tests\Ui\App\ProgressDemo')
            ->assertSelectorExists('#export[role="progressbar"][aria-valuenow="20"][aria-labelledby="export-label"][data-progressing]')
            ->assertSelectorExists('#export-label[data-progressing]')
            ->assertSelectorTextContains('#export span[aria-hidden]', '20%')
            ->assertSelectorExists('#export div[style*="width: 20%"]');
    }

    public function testANullProgressIsIndeterminate(): void
    {
        $this->mount('Phem\Tests\Ui\App\ProgressDemo', ['value' => null])
            ->assertSelectorExists('#export[data-indeterminate]:not([aria-valuenow])');
    }

    public function testAFullProgressIsComplete(): void
    {
        $this->mount('Phem\Tests\Ui\App\ProgressDemo', ['value' => 100.0])
            ->assertSelectorExists('#export[data-complete]');
    }

    public function testTheFormatAndTheLocaleChangeTheTextOfTheValue(): void
    {
        // A decimal: the value, with the separators of the locale.
        $this->mount('Phem\Ui\Meter', ['value' => 1234.5, 'max' => 2000, 'format' => ['style' => 'decimal'], 'locale' => 'de-DE'])
            ->assertSelectorExists('[role="meter"][aria-valuetext="1.234,5"]');

        // The same in markup.
        $this->mount('Phem\Tests\Ui\App\MeterFormatDemo')
            ->assertSelectorExists('[role="meter"][aria-valuetext="1.234,5"]');

        // A currency.
        $this->mount('Phem\Ui\Meter', ['value' => 1234.5, 'max' => 2000, 'format' => ['style' => 'currency', 'currency' => 'EUR', 'maximumFractionDigits' => 0], 'locale' => 'en-US'])
            ->assertSelectorExists('[role="meter"][aria-valuetext="€1,235"]');

        // A locale alone: the percent of the range, in the format of the locale.
        $this->mount('Phem\Ui\Progress', ['value' => 24, 'locale' => 'de-DE'])
            ->assertSelectorExists("[role=\"progressbar\"][aria-valuetext=\"24\u{a0}%\"]");
    }

    public function testAFormatNeedsAKnownStyle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "style" of a format must be "percent", "decimal" or "currency", "unit" given.');

        (new ValueFormat(['style' => 'unit']))->format(1, 1);
    }

    public function testTheMeterShowsItsValue(): void
    {
        $this->mount('Phem\Tests\Ui\App\MeterDemo')
            ->assertSelectorExists('#storage[role="meter"][aria-valuenow="24"][aria-valuetext="24%"]')
            ->assertSelectorExists('#storage div[style*="width: 24%"]');
    }

    public function testADisabledFieldsetDisablesItsFields(): void
    {
        // The native `disabled` of the fieldset disables each control in it, and the fieldset
        // gets `data-disabled` for the styles.
        $this->mount('Phem\Tests\Ui\App\FieldsetDisabledDemo')
            ->assertSelectorExists('fieldset[disabled][data-disabled] input[name="company"]')
            ->assertSelectorExists('fieldset[disabled][data-disabled] input[name="tax"]');
    }

    public function testTheFieldsetHasALegendAndASeparator(): void
    {
        $this->mount('Phem\Tests\Ui\App\FieldsetDemo')
            ->assertSelectorTextContains('fieldset legend', 'Billing details')
            // A legend is not a flex item: the fieldset gives it the margin of its gap.
            ->assertSelectorExists('fieldset[class~="[--fieldset-gap:1rem]"][class~="gap-[var(--fieldset-gap)]"][class~="[&>legend]:mb-[var(--fieldset-gap)]"]')
            ->assertSelectorExists('fieldset input[name="company"]')
            ->assertSelectorExists('[role="separator"][aria-orientation="vertical"][data-orientation="vertical"]');
    }

    public function testTheSkeletonMergesTheClassesOfTheCaller(): void
    {
        $this->mount('Phem\Tests\Ui\App\SkeletonDemo')
            // The base classes, then the size of the caller: the HTML of docs/ui.md.
            ->assertSelectorExists('div#line[data-slot="skeleton"][class="animate-pulse rounded-control bg-muted motion-reduce:animate-none h-4 w-[250px]"]')
            // The radius of the caller replaces rounded-control, and the other attributes go to the div.
            ->assertSelectorExists('div#avatar[data-slot="skeleton"][aria-hidden="true"][class="animate-pulse bg-muted motion-reduce:animate-none size-12 rounded-full"]')
            // The children go into the div.
            ->assertSelectorTextContains('#name[data-slot="skeleton"]', 'Loading the name');
    }
}
