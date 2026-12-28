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
 * The morph of a list of keyed items: a component in an item has the key in its fiber id, so the
 * morph never moves its element into another item. And the morph of the bound fields that a
 * handler changes.
 */
final class MorphTest extends E2eTestCase
{
    public function testAKeptItemKeepsItsChildrenWhenItemsBeforeItChange(): void
    {
        $page = $this->visit('/morph/keyed-list');
        $this->waitForControllers($page);

        // Each element knows its key before the event.
        $page->evaluate('() => { for (const li of document.querySelectorAll("#pages li")) { li.was = li.dataset.phemKey; for (const child of li.children) child.was = li.dataset.phemKey } }');

        $five = $page->getByRole('button', ['name' => '5']);
        $five->click();
        expect($five)->toHaveAttribute('aria-current', 'page');

        // The items 4, 5 and 10 keep their element and their children. 2 and 3 go away, and the
        // new items have new elements.
        $kept = $page->evaluate('() => [...document.querySelectorAll("#pages li[data-phem-key]")].map((li) => [li.dataset.phemKey, li.was ?? null, li.firstElementChild.was ?? null])');
        self::assertSame([
            ['1', '1', '1'],
            ['gap-a', null, null],
            ['4', '4', '4'],
            ['5', '5', '5'],
            ['6', null, null],
            ['gap-b', 'gap-b', 'gap-b'],
            ['10', '10', '10'],
        ], $kept);
        expect($five)->toBeFocused();
    }

    public function testAHandlerSetsAllTheElementsOfABoundField(): void
    {
        $page = $this->visit('/morph/bound-fields');
        $this->waitForControllers($page);

        $page->getByRole('button', ['name' => 'Preset'])->click();
        expect($page->locator('output'))->toHaveText('l red 2026-12-20 2026-12-24');

        expect($page->locator('#size'))->toHaveValue('l');
        expect($page->getByRole('radio', ['name' => 'red']))->toBeChecked();
        self::assertSame(['2026-12-20', '2026-12-24'], $page->locator('#days')->evaluate('(select) => [...select.selectedOptions].map((option) => option.value)'));
    }

    public function testAComponentWithTheSameHtmlKeepsItsElement(): void
    {
        $page = $this->visit('/morph/unchanged');
        $this->waitForControllers($page);

        $page->getByText('More')->click();
        expect($page->locator('#block-details details'))->toHaveAttribute('open', '');

        $page->getByLabel('Name')->fill('Barbara');
        $page->getByRole('button', ['name' => 'Add'])->click();

        // Two renders in one answer: the handler adds the person, then the listener counts.
        expect($page->locator('output'))->toHaveText('1');
        self::assertSame(['Hi Ada', 'Hi Barbara', 'Hi Grace', 'Hi Linus'], $page->evaluate('() => [...document.querySelectorAll("#people li")].map((li) => li.textContent)'));

        // The answer has no HTML for the details: the browser keeps what the user opened.
        expect($page->locator('#block-details details'))->toHaveAttribute('open', '');
        // A field with no `phem:bind` gets the value of the server render, as before the submit.
        expect($page->getByLabel('Name'))->toHaveValue('');
    }

    public function testAComponentThatThePageDidNotHaveShowsWithItsState(): void
    {
        $page = $this->visit('/morph/missing');
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);
        expect($page->locator('#tally'))->toHaveCount(0);

        $toggle = $page->getByRole('button', ['name' => 'Toggle']);
        $toggle->click();
        expect($page->locator('#content #block-shown'))->toHaveText('Shown');
        $page->locator('#content #tally')->click();
        expect($page->locator('#tally'))->toHaveText('Count 1');

        $toggle->click();
        expect($page->locator('#content'))->toHaveCount(0);

        // The server keeps its state, and the browser has no element for it.
        $toggle->click();
        expect($page->locator('#content #tally'))->toHaveText('Count 1');
        expect($page->locator('#content #block-shown'))->toHaveText('Shown');
    }
}
