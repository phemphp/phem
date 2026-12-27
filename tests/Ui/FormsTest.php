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

final class FormsTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    public function testTheFieldMarksItsParts(): void
    {
        $this->mount(self::APP.'FieldDemo')
            ->assertSelectorExists('form[data-controller="phem-form"] [data-controller="phem-field"][data-phem-field-validation-mode-value="onBlur"]')
            ->assertSelectorExists('[data-controller="phem-field"]#name')
            ->assertSelectorExists('label[for="name-control"][data-phem-field-target="label"]')
            ->assertSelectorExists('input#name-control[data-phem-field-target="control"][name="name"][required][value="Ada"]')
            ->assertSelectorExists('div#name-error-valueMissing[data-phem-field-target="error"][data-match="valueMissing"][hidden]')
            ->assertSelectorExists('p#name-description[data-phem-field-target="description"]')
            ->assertSelectorNotExists('#other');
    }

    public function testAFieldWithNoIdLinksItsPartsWithAStableId(): void
    {
        $document = $this->mount(self::APP.'FieldWithNoIdDemo')->document();
        $id = substr((string) $document->querySelector('input[data-phem-field-target="control"]')?->getAttribute('id'), 0, -8);

        self::assertMatchesRegularExpression('/^phem-[0-9a-f]{12}$/', $id);
        self::assertNotNull($document->querySelector('[data-controller="phem-field"]:not([id]) label:not([for])'), 'the controller gives the for: a label can wrap another control');
        self::assertNotNull($document->querySelector(\sprintf('div#%s-error[data-phem-field-target="error"]', $id)));
        self::assertNotNull($document->querySelector(\sprintf('p#%s-description[data-phem-field-target="description"]', $id)));
    }

    public function testTheControlOfAFieldWithNoIdKeepsItsOwnId(): void
    {
        $this->mount(self::APP.'FieldControlWithIdDemo')
            ->assertSelectorExists('input#email[data-phem-field-target="control"]')
            ->assertSelectorExists('p[id$="-description"][data-phem-field-target="description"]');
    }

    public function testAnInputOutOfAFieldIsNotAControl(): void
    {
        $this->mount(self::APP.'BoundInputDemo')
            ->assertSelectorExists('input[data-phem-bind][value="Grace"]:not([data-phem-field-target])');
    }

    public function testAFieldControlTakesTheStateOfTheApp(): void
    {
        $this->mount(self::APP.'BoundFieldControlDemo')
            ->assertSelectorExists('input#name-control[data-phem-field-target="control"][data-phem-bind][value="Grace"]');
    }

    public function testABoundDateFieldControlHasTheFormatOfItsType(): void
    {
        // The `type` reaches the input through the spread of the props of Input.
        $this->mount(self::APP.'BoundDateFieldControlDemo')
            ->assertSelectorExists('input#due-control[type="date"][value="2027-03-15"]');
    }

    public function testTheNumberFieldHasItsParts(): void
    {
        $this->mount(self::APP.'NumberFieldDemo')
            ->assertSelectorExists('[data-controller="phem-number-field"][data-phem-number-field-value-value="100"][data-phem-number-field-min-value="0"]')
            ->assertSelectorExists('[data-phem-number-field-target="scrubArea"] label')
            ->assertSelectorExists('[data-phem-number-field-target="group"] [data-phem-number-field-target="decrement"] + [data-phem-number-field-target="input"] + [data-phem-number-field-target="increment"]')
            ->assertSelectorExists('input[type="hidden"][name="amount"][data-phem-number-field-target="hiddenInput"]');
    }

    public function testTheNumberFieldGroupHasTheRadiusOnItsOuterCorners(): void
    {
        $tester = $this->mount(self::APP.'NumberFieldDemo');

        foreach (['decrement', 'input', 'increment'] as $part) {
            $tester->assertSelectorExists(\sprintf('[data-phem-number-field-target="%s"][class~="first:rounded-s-control"][class~="last:rounded-e-control"]', $part));
        }
    }

    public function testACallerClassWithTheSameVariantReplacesTheOuterRadius(): void
    {
        $this->mount('Phem\Ui\NumberFieldDecrement', ['className' => 'first:rounded-s-none'])
            ->assertSelectorExists('button[class~="first:rounded-s-none"][class~="last:rounded-e-control"]')
            ->assertSelectorNotExists('button[class~="first:rounded-s-control"]');
    }

    public function testTheOtpFieldHasOneInputForEachCharacter(): void
    {
        $this->mount(self::APP.'OTPFieldDemo')
            ->assertSelectorCount(3, '[data-controller="phem-otp-field"] [data-phem-otp-field-target="input"][data-phem-field-target="control"]')
            ->assertSelectorExists('[data-phem-otp-field-normalize-value="uppercase"][data-phem-otp-field-validation-type-value="alphanumeric"]')
            ->assertSelectorExists('input[type="hidden"][name="code"][data-phem-otp-field-target="hiddenInput"]');
    }

    public function testTheSliderPlacesItsThumbsOnTheServer(): void
    {
        $this->mount(self::APP.'SliderDemo')
            ->assertSelectorExists('[data-controller="phem-slider"][data-phem-slider-value-value="[20,60]"]')
            ->assertSelectorTextContains('output[data-phem-slider-target="value"]', '20 – 60')
            ->assertSelectorExists('[data-phem-slider-target="indicator"][style*="inset-inline-start: 20%; width: 40%"]')
            ->assertSelectorExists('[data-phem-slider-target="thumb"][data-index="1"][style*="inset-inline-start: 60%"] input[type="range"][aria-label="Maximum price"][value="60"]')
            ->assertSelectorExists('[data-phem-slider-target="thumb"][class~="-translate-1/2"][class~="[&:dir(rtl)]:translate-x-1/2"]')
            ->assertSelectorExists('[data-phem-slider-thumb-alignment-value="edge"][data-phem-slider-thumb-collision-behavior-value="swap"]')
            ->assertSelectorCount(2, 'input[type="range"][name="price[]"]');
    }

    public function testABoundSliderKeepsItsValueInAHiddenField(): void
    {
        $this->mount(self::APP.'SliderBoundDemo')
            // One thumb: a hidden input with the bound value.
            ->assertSelectorExists('#volume[data-phem-slider-value-value="40"] > input[type="hidden"][data-phem-slider-target="hiddenInput"][data-phem-bind][value="40"][data-phem-value="40"]')
            ->assertSelectorExists('#volume [data-phem-slider-target="thumb"] input[type="range"][value="40"]')
            // A range: a hidden `<select multiple>` with an option for each value.
            ->assertSelectorExists('#price[data-phem-slider-value-value="[20,60]"] > select[multiple][hidden][data-phem-slider-target="hiddenInput"][data-phem-bind]')
            ->assertSelectorCount(2, '#price > select option[selected]')
            ->assertSelectorExists('#price > select option[value="20"][selected] + option[value="60"][selected]')
            ->assertSelectorTextContains('#price output[data-phem-slider-target="value"]', '20 – 60')
            // A null value: the thumb shows `defaultValue`, and the hidden input has no value.
            ->assertSelectorExists('#level[data-phem-slider-value-value="3"] > input[type="hidden"][data-phem-slider-target="hiddenInput"][value=""]')
            ->assertSelectorExists('#level [data-phem-slider-target="thumb"] input[type="range"][value="3"]');
    }

    public function testABoundSliderSendsItsValueToTheState(): void
    {
        // The browser tests check a range: the controller gives the new values to the `<select>`.
        $this->mount(self::APP.'SliderBoundDemo')
            ->fill('#volume > input[type="hidden"]', '75')
            ->click('#save')
            ->assertState('volume', 75)
            ->assertSelectorExists('#volume[data-phem-slider-value-value="75"] > input[type="hidden"][value="75"][data-phem-value="75"]');
    }
}
