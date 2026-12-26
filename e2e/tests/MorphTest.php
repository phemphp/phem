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
}
