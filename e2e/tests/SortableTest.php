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

use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The `phem-sortable` controller: a drop calls the `onCall` handler of the list, in a list and
 * to another list of the group, with the pointer and with the keyboard.
 */
final class SortableTest extends E2eTestCase
{
    public function testDragMovesACardInItsColumn(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $this->drag($page, '#card-a', '#card-c', 0.75);
        expect($page->locator('#order'))->toHaveExactText('b,c,a|d');
        expect($page->locator('#todo li')->first())->toHaveExactText('b');
    }

    public function testDragShowsTheDropMarkerAndMovesTheCardOnRelease(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $a = $page->locator('#card-a')->boundingBox();
        $d = $page->locator('#card-d')->boundingBox();

        $mouse = $page->mouse();
        $mouse->move($a['x'] + $a['width'] / 2, $a['y'] + $a['height'] / 2);
        $mouse->down();
        $mouse->move($d['x'] + $d['width'] / 2, $d['y'] + $d['height'] * 0.75, ['steps' => 10]);

        // The card stays at its place: the marker of the other column shows the drop place.
        expect($page->locator('#todo li')->first())->toHaveExactText('a');
        expect($page->locator('#done'))->toHaveAttribute('data-drop', '');
        expect($page->locator('#todo'))->not()->toHaveAttribute('data-drop', '');

        $mouse->up();
        expect($page->locator('#order'))->toHaveExactText('b,c|d,a');
        expect($page->locator('#done'))->not()->toHaveAttribute('data-drop', '');
    }

    public function testEscapeCancelsADragWithTheMouse(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $a = $page->locator('#card-a')->boundingBox();
        $c = $page->locator('#card-c')->boundingBox();

        $mouse = $page->mouse();
        $mouse->move($a['x'] + $a['width'] / 2, $a['y'] + $a['height'] / 2);
        $mouse->down();
        $mouse->move($c['x'] + $c['width'] / 2, $c['y'] + $c['height'] * 0.75, ['steps' => 10]);
        expect($page->locator('#todo'))->toHaveAttribute('data-drop', '');

        $page->keyboard()->press('Escape');
        expect($page->locator('#todo'))->not()->toHaveAttribute('data-drop', '');

        $mouse->up();
        expect($page->locator('#todo li'))->toHaveCount(3);
        expect($page->locator('#todo li')->first())->toHaveExactText('a');
        expect($page->locator('#order'))->toHaveExactText('a,b,c|d');
    }

    public function testDragMovesACardToTheOtherColumn(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $this->drag($page, '#card-b', '#card-d', 0.25);
        expect($page->locator('#order'))->toHaveExactText('a,c|b,d');
        expect($page->locator('#done li')->first())->toHaveExactText('b');
    }

    public function testACardThatTheServerDoesNotMoveGoesBack(): void
    {
        $page = $this->visit('/sortable/refused');
        self::assertResponseIsSuccessful();
        $cards = "() => ['todo', 'done'].map((name) => [...document.querySelectorAll('#column-' + name + ' li')].map((li) => li.textContent).join(',')).join('|')";

        $this->drag($page, '#card-a', '#card-c', 0.75);
        expect($page->locator('#refused'))->toHaveExactText('1');
        $page->waitForFunction('('.$cards.")() === 'a,b,c|d'");

        $this->drag($page, '#card-b', '#card-d', 0.25);
        expect($page->locator('#refused'))->toHaveExactText('2');
        $page->waitForFunction('('.$cards.")() === 'a,b,c|d'");
    }

    public function testAClickOnALinkInACardOpensTheLink(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $page->locator('#card-a a')->click();

        self::assertStringEndsWith('#picked', $page->url());
        expect($page->locator('#order'))->toHaveExactText('a,b,c|d');
    }

    public function testTheGapMarkerKeepsAHoleAndOpensAGapAtTheDropPlace(): void
    {
        $page = $this->visit('/sortable?marker=gap');
        self::assertResponseIsSuccessful();

        // The press is on the link of card a.
        $a = $page->locator('#card-a')->boundingBox();
        $d = $page->locator('#card-d')->boundingBox();
        $mouse = $page->mouse();
        $mouse->move($a['x'] + $a['width'] / 2, $a['y'] + $a['height'] / 2);
        $mouse->down();
        $mouse->move($d['x'] + $d['width'] / 2, $d['y'] + $d['height'] * 0.25, ['steps' => 10]);

        // The card stays at its place as a hole, and a copy with no id follows the pointer.
        expect($page->locator('#card-a'))->toHaveAttribute('data-sortable-hole', '');
        expect($page->locator('#todo li')->first())->toHaveAttribute('id', 'card-a');
        $ghost = $page->locator('[data-sortable-ghost]');
        expect($ghost)->toHaveCount(1);
        expect($ghost)->toHaveText('a');
        self::assertSame(0, $ghost->locator('[id]')->count());
        $box = $ghost->boundingBox();
        self::assertEqualsWithDelta($d['x'] + $d['width'] / 2 - $a['width'] / 2, $box['x'], 1);

        // The other column opens a gap of the size of the card before card d, and draws no line.
        expect($page->locator('#card-d'))->toHaveAttribute('data-sortable-gap', 'start');
        expect($page->locator('#card-d'))->toHaveCSS('margin-top', $a['height'].'px');
        self::assertSame('none', $page->evaluate('() => getComputedStyle(document.getElementById("done"), "::after").content'));

        $mouse->up();
        expect($page->locator('#order'))->toHaveExactText('b,c|a,d');
        expect($ghost)->toHaveCount(0);
        expect($page->locator('#card-a'))->not()->toHaveAttribute('data-sortable-hole', '');
        expect($page->locator('#card-d'))->toHaveCSS('margin-top', '0px');
        // The drag was not a click on the link.
        self::assertStringNotContainsString('#picked', $page->url());
    }

    public function testKeyboardMovesACard(): void
    {
        $page = $this->visit('/sortable');
        self::assertResponseIsSuccessful();

        $page->locator('#card-c')->focus();
        $page->keyboard()->press('Space');
        $page->keyboard()->press('ArrowUp');
        $page->keyboard()->press('ArrowUp');
        $page->keyboard()->press('Space');

        expect($page->locator('#order'))->toHaveExactText('c,a,b|d');
        expect($page->locator('#card-c'))->toBeFocused();
    }

    // A drag with the mouse, from the center of `from` to a point of `to` (`at` is the part of
    // its height).
    private function drag(PageInterface $page, string $from, string $to, float $at): void
    {
        $a = $page->locator($from)->boundingBox();
        $b = $page->locator($to)->boundingBox();

        $mouse = $page->mouse();
        $mouse->move($a['x'] + $a['width'] / 2, $a['y'] + $a['height'] / 2);
        $mouse->down();
        $mouse->move($b['x'] + $b['width'] / 2, $b['y'] + $b['height'] * $at, ['steps' => 10]);
        $mouse->up();
    }
}
