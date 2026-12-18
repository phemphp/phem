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
 * The `phem-carousel` controller: slides in a native scroll container.
 */
final class CarouselTest extends E2eTestCase
{
    public function testAHandlerScrollsToASlide(): void
    {
        $page = $this->open('/carousel');

        expect($page->locator('#previous'))->toHaveAttribute('aria-disabled', 'true');
        self::assertSame(0, $page->evaluate("document.getElementById('viewport').scrollLeft"));

        $page->locator('#go')->click();

        expect($page->locator('#carousel'))->toHaveAttribute('data-phem-carousel-index-value', '2');
        $this->waitForScroll($page, 400);
        expect($page->locator('#current'))->toHaveText('3');
        expect($page->locator('#previous'))->not()->toHaveAttribute('aria-disabled', 'true');
    }

    public function testTheMorphKeepsTheSlideOfTheUser(): void
    {
        $page = $this->open('/carousel');

        $page->locator('#next')->click();
        expect($page->locator('#carousel'))->toHaveAttribute('data-phem-carousel-index-value', '1');
        $this->waitForScroll($page, 200);

        // The server render has the slide 0 again: the same value as before.
        $page->locator('#save')->click();
        expect($page->locator('#saves'))->toHaveText('1');

        expect($page->locator('#carousel'))->toHaveAttribute('data-phem-carousel-index-value', '1');
        expect($page->locator('#current'))->toHaveText('2');
        self::assertSame(200, $page->evaluate("document.getElementById('viewport').scrollLeft"));

        // A new server value scrolls, from the slide of the user.
        $page->locator('#go')->click();
        $this->waitForScroll($page, 400);
        expect($page->locator('#current'))->toHaveText('3');
    }

    public function testAScrollOfTheUserSelectsTheNearestSlide(): void
    {
        $page = $this->open('/carousel');
        $page->evaluate(<<<'JS'
            () => {
                window.selections = []
                document.addEventListener('phem-carousel:select', (event) => window.selections.push(event.detail))
            }
            JS);

        // The browser snaps to the last slide.
        $page->evaluate("document.getElementById('viewport').scrollTo({ left: 590, behavior: 'instant' })");

        expect($page->locator('#current'))->toHaveText('4');
        expect($page->locator('#next'))->toHaveAttribute('aria-disabled', 'true');
        $this->waitForScroll($page, 600);
        self::assertSame(['index' => 3, 'count' => 4], array_intersect_key($page->evaluate('window.selections.at(-1)'), ['index' => 0, 'count' => 0]));
    }

    public function testAMouseDragScrollsAndAPressOnALinkDoesNot(): void
    {
        $page = $this->open('/carousel');
        $mouse = $page->mouse();

        // A press on the link of the slide 1 starts no drag.
        $link = $page->locator('#link')->boundingBox();
        $mouse->move($link['x'] + 150, $link['y'] + 20);
        $mouse->down();
        $mouse->move($link['x'] + 30, $link['y'] + 20, ['steps' => 5]);
        expect($page->locator('#viewport'))->not()->toHaveAttribute('data-dragging', '');
        self::assertSame(0, $page->evaluate("document.getElementById('viewport').scrollLeft"));
        // The release is under the link: no click on it.
        $mouse->move($link['x'] + 30, $link['y'] + 70);
        $mouse->up();

        // A press under the link drags the slides.
        $slide = $page->locator('#slide-1')->boundingBox();
        $mouse->move($slide['x'] + 150, $slide['y'] + 70);
        $mouse->down();
        $mouse->move($slide['x'] + 30, $slide['y'] + 70, ['steps' => 5]);
        expect($page->locator('#viewport'))->toHaveAttribute('data-dragging', '');
        self::assertSame(120, $page->evaluate("document.getElementById('viewport').scrollLeft"));
        $mouse->up();

        $this->waitForScroll($page, 200);
        expect($page->locator('#viewport'))->not()->toHaveAttribute('data-dragging', '');
        expect($page->locator('#current'))->toHaveText('2');
    }

    private function open(string $path): PageInterface
    {
        $page = $this->visit($path);
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);

        return $page;
    }

    private function waitForScroll(PageInterface $page, int $left): void
    {
        $page->waitForFunction(\sprintf("() => document.getElementById('viewport').scrollLeft === %d", $left));
    }
}
