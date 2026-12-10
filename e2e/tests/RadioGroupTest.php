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

namespace App\Tests;

use function Playwright\Testing\expect;

/**
 * The `phem-radio-group` controller: radios that are not native inputs, with a hidden input.
 */
final class RadioGroupTest extends E2eTestCase
{
    public function testAClickOnALabelChecksTheRadioAndSendsTheValue(): void
    {
        $page = $this->visit('/radio-group');
        self::assertResponseIsSuccessful();

        expect($page->getByRole('radiogroup', ['name' => 'Apple']))->toBeVisible();
        expect($page->getByRole('radio', ['name' => 'Fuji']))->toBeChecked();
        expect($page->locator('#gala .indicator'))->toBeHidden();

        $page->getByText('Gala')->click();
        expect($page->getByRole('radio', ['name' => 'Gala']))->toBeChecked();
        expect($page->getByRole('radio', ['name' => 'Fuji']))->not()->toBeChecked();
        expect($page->locator('#gala .indicator'))->toBeVisible();
        expect($page->locator('#gala'))->toBeFocused();

        // The hidden input sends the value with phem:live.
        expect($page->locator('#apple'))->toHaveText('gala');
        expect($page->locator('#input'))->toHaveValue('gala');
    }

    public function testAClickOnTheTextOfALabelFocusesTheRadioWithNoFocusRing(): void
    {
        $page = $this->visit('/radio-group');
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);

        // The first click of the page, on the text of the label (not on the radio): the radio gets
        // the focus and shows no ring, as after a click on the radio itself.
        $point = $page->locator('#label-gala')->evaluate(<<<'JS'
            label => {
                const text = [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '')
                const range = document.createRange()
                range.selectNodeContents(text)
                const rect = range.getBoundingClientRect()

                return [rect.x + rect.width / 2, rect.y + rect.height / 2]
            }
            JS);
        $page->mouse()->click($point[0], $point[1]);
        expect($page->locator('#gala'))->toHaveAttribute('aria-checked', 'true');
        expect($page->locator('#gala'))->toBeFocused();
        self::assertFalse($page->evaluate("document.getElementById('gala').matches(':focus-visible')"));
    }

    public function testALabelClickWithNoPointerKeepsTheFocusRing(): void
    {
        $page = $this->visit('/radio-group');
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);

        // A key moves the focus first, then a script clicks the label: the click has no pointer, so
        // the radio shows the ring.
        $page->keyboard()->press('Tab');
        expect($page->locator('#fuji'))->toBeFocused();
        $page->evaluate("() => { document.getElementById('label-gala').click() }");
        expect($page->locator('#gala'))->toHaveAttribute('aria-checked', 'true');
        expect($page->locator('#gala'))->toBeFocused();
        self::assertTrue($page->evaluate("document.getElementById('gala').matches(':focus-visible')"));
    }

    public function testTheArrowKeysCheckTheNextRadioAndSkipADisabledRadio(): void
    {
        $page = $this->visit('/radio-group');
        self::assertResponseIsSuccessful();

        // The checked radio is the tab stop.
        $page->locator('#save')->focus();
        $page->keyboard()->press('Shift+Tab');
        expect($page->locator('#fuji'))->toBeFocused();

        $page->keyboard()->press('ArrowDown');
        expect($page->locator('#gala'))->toBeFocused();
        expect($page->locator('#gala'))->toHaveAttribute('aria-checked', 'true');

        $page->keyboard()->press('ArrowRight');
        expect($page->locator('#pink'))->toBeFocused();
        expect($page->locator('#pink'))->toHaveAttribute('data-checked', '');
        expect($page->locator('#honeycrisp'))->toHaveAttribute('data-disabled', '');

        $page->keyboard()->press('ArrowDown');
        expect($page->locator('#fuji'))->toBeFocused();
        expect($page->locator('#apple'))->toHaveText('fuji');

        // A click on a disabled radio does nothing.
        $page->locator('#label-honeycrisp')->click();
        expect($page->locator('#honeycrisp'))->toHaveAttribute('aria-checked', 'false');
    }

    public function testTheCheckedRadioStaysAfterAnEvent(): void
    {
        $page = $this->visit('/radio-group');
        self::assertResponseIsSuccessful();

        $page->locator('#pink')->click();
        expect($page->locator('#apple'))->toHaveText('pink');

        $page->locator('#save')->click();
        expect($page->locator('#saves'))->toHaveText('1');
        expect($page->locator('#pink'))->toHaveAttribute('aria-checked', 'true');
        expect($page->locator('#pink'))->toHaveAttribute('tabindex', '0');
        expect($page->locator('#pink .indicator'))->toBeVisible();
        expect($page->locator('#fuji .indicator'))->toBeHidden();
        expect($page->locator('#input'))->toHaveValue('pink');
    }

    // The input of the Phem\Ui RadioGroup is a bound text input with the `hidden` attribute. A
    // choice of the value of the first render sends it again, after another choice.
    public function testABoundTextInputSendsTheValueOfTheFirstRenderAgain(): void
    {
        $page = $this->visit('/radio-group-bound');
        self::assertResponseIsSuccessful();

        $page->locator('#label-gala')->click();
        expect($page->locator('#apple'))->toHaveText('gala');

        $page->locator('#label-fuji')->click();
        expect($page->locator('#apple'))->toHaveText('fuji');
        expect($page->locator('#input'))->toHaveValue('fuji');
    }
}
