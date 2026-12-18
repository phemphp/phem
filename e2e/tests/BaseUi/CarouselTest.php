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

namespace App\Tests\BaseUi;

use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * Carousel: the scroll snap of the browser, with the buttons, the keys, the drag and the autoplay
 * of the `phem-carousel` controller.
 */
final class CarouselTest extends BaseUiTestCase
{
    /**
     * Waits until an edge of a slide is on the same edge of the viewport, and gives the distance
     * (px) that remains: 0 when the slide is in its place. The `start` edge is the edge of the
     * content of the slide, after its padding: the gap between two slides.
     */
    private const string DISTANCE = <<<'JS'
        async (carousel, [slide, edge]) => {
            const viewport = carousel.querySelector('[data-slot="carousel-content"]')
            const item = carousel.querySelectorAll('[data-slot="carousel-item"]')[slide - 1]
            const vertical = carousel.dataset.orientation === 'vertical'
            const rtl = getComputedStyle(carousel).direction === 'rtl'

            const distance = () => {
                const view = viewport.getBoundingClientRect()
                const box = item.getBoundingClientRect()
                const style = getComputedStyle(item)
                if (vertical) return edge === 'end' ? view.bottom - box.bottom : box.top + parseFloat(style.paddingTop) - view.top

                const padding = parseFloat(style.paddingInlineStart)
                if (rtl) return edge === 'end' ? box.left - view.left : view.right - (box.right - padding)

                return edge === 'end' ? view.right - box.right : box.left + padding - view.left
            }

            const until = performance.now() + 5000
            while (Math.abs(distance()) >= 1 && performance.now() < until) await new Promise(requestAnimationFrame)

            return distance()
        }
        JS;

    public function testCarouselScrollsWithItsButtons(): void
    {
        $page = $this->visitComponent('carousel');
        $demo = $this->carousel($page, 'Demo');
        $previous = $demo->getByRole('button', ['name' => 'Previous slide']);
        $next = $demo->getByRole('button', ['name' => 'Next slide']);

        // The server render: the first slide, with no way back.
        expect($previous)->toHaveAttribute('aria-disabled', 'true');
        expect($next)->not()->toHaveAttribute('aria-disabled', 'true');
        $this->assertSlide($demo, 1);

        // The content of the slide 2 starts at the edge of the viewport: the gap is out of it.
        $next->click();
        $this->assertSlide($demo, 2);
        expect($previous)->not()->toHaveAttribute('aria-disabled', 'true');
        expect($demo)->toHaveAttribute('data-phem-carousel-index-value', '1');

        // Fast clicks go one slide each, to the last slide. Its button keeps the focus.
        $next->click();
        $next->click();
        $next->click();
        expect($next)->toHaveAttribute('aria-disabled', 'true');
        expect($next)->toBeFocused();
        $this->assertSlide($demo, 5);

        $previous->click();
        $this->assertSlide($demo, 4);
        expect($next)->not()->toHaveAttribute('aria-disabled', 'true');
    }

    public function testCarouselScrollsWithTheArrowKeys(): void
    {
        $page = $this->visitComponent('carousel');
        $demo = $this->carousel($page, 'Demo');

        $demo->getByRole('button', ['name' => 'Next slide'])->focus();
        $page->keyboard()->press('ArrowRight');
        $this->assertSlide($demo, 2);

        $page->keyboard()->press('ArrowRight');
        $this->assertSlide($demo, 3);

        $page->keyboard()->press('ArrowLeft');
        $this->assertSlide($demo, 2);
        expect($demo->getByRole('button', ['name' => 'Next slide']))->toBeFocused();
    }

    public function testCarouselSnapsAfterAMouseDrag(): void
    {
        $page = $this->visitComponent('carousel');
        $demo = $this->carousel($page, 'Demo');
        $viewport = $demo->locator('[data-slot="carousel-content"]');
        $box = $viewport->boundingBox();
        $mouse = $page->mouse();

        // A drag of more than half a slide to the left.
        $mouse->move($box['x'] + $box['width'] - 20, $box['y'] + $box['height'] / 2);
        $mouse->down();
        $mouse->move($box['x'] + 20, $box['y'] + $box['height'] / 2, ['steps' => 8]);
        expect($viewport)->toHaveAttribute('data-dragging', '');
        self::assertGreaterThan(0, $viewport->evaluate('(el) => el.scrollLeft'));
        $mouse->up();

        $this->assertSlide($demo, 2);
        expect($viewport)->not()->toHaveAttribute('data-dragging', '');
        expect($demo)->toHaveAttribute('data-phem-carousel-index-value', '1');
    }

    public function testCarouselExamples(): void
    {
        $page = $this->visitComponent('carousel');

        // Sizes: more than one slide shows, so the last slides are one stop.
        $sizes = $this->carousel($page, 'Sizes');
        $next = $sizes->getByRole('button', ['name' => 'Next slide']);
        self::assertLessThan($sizes->locator('[data-slot="carousel-content"]')->boundingBox()['width'] / 1.5, $sizes->locator('[data-slot="carousel-item"]')->first()->boundingBox()['width']);
        $clicks = 0;
        while ('true' !== $next->getAttribute('aria-disabled') && $clicks < 5) {
            $next->click();
            ++$clicks;
        }

        self::assertContains($clicks, [2, 3], 'The 5 slides have 3 stops (a third of the carousel) or 4 stops (a half).');
        $this->assertSlide($sizes, 5, 'end');

        // Spacing: the variable sets the gap.
        $spacing = $this->carousel($page, 'Spacing');
        self::assertSame('4px', $spacing->locator('[data-slot="carousel-item"]')->nth(1)->evaluate('(el) => getComputedStyle(el).paddingInlineStart'));
        $spacing->getByRole('button', ['name' => 'Next slide'])->click();
        $this->assertSlide($spacing, 2);

        // Orientation: the vertical axis, with its keys and its buttons above and below.
        $vertical = $this->carousel($page, 'Orientation');
        $down = $vertical->getByRole('button', ['name' => 'Next slide']);
        $content = $vertical->locator('[data-slot="carousel-content"]');
        self::assertGreaterThan($vertical->getByRole('button', ['name' => 'Previous slide'])->boundingBox()['y'], $down->boundingBox()['y']);
        $down->focus();
        $page->keyboard()->press('ArrowRight');
        $page->keyboard()->press('ArrowDown');
        $this->assertSlide($vertical, 2);
        expect($vertical)->toHaveAttribute('data-phem-carousel-index-value', '1');
        self::assertSame(0, $content->evaluate('(el) => el.scrollLeft'));
        self::assertGreaterThan(0, $content->evaluate('(el) => el.scrollTop'));

        // Options: the loop goes from the first slide to the last, and back.
        $options = $this->carousel($page, 'Options');
        $previous = $options->getByRole('button', ['name' => 'Previous slide']);
        expect($previous)->not()->toHaveAttribute('aria-disabled', 'true');
        $previous->click();
        $this->assertSlide($options, 5);
        expect($options->getByRole('button', ['name' => 'Next slide']))->not()->toHaveAttribute('aria-disabled', 'true');
        $options->getByRole('button', ['name' => 'Next slide'])->click();
        $this->assertSlide($options, 1);

        // API: the status follows the slide.
        $api = $this->carousel($page, 'API');
        $status = $api->locator('[data-slot="carousel-current"]')->locator('xpath=..');
        expect($status)->toHaveText('Slide 1 of 5');
        $api->getByRole('button', ['name' => 'Next slide'])->click();
        expect($status)->toHaveText('Slide 2 of 5');
        $this->assertSlide($api, 2);

        // RTL: the slides go from right to left, and the buttons swap their sides.
        $rtl = $this->carousel($page, 'RTL');
        $forward = $rtl->getByRole('button', ['name' => 'الشريحة التالية']);
        $back = $rtl->getByRole('button', ['name' => 'الشريحة السابقة']);
        self::assertGreaterThan($forward->boundingBox()['x'], $back->boundingBox()['x']);
        $this->assertSlide($rtl, 1);
        $forward->focus();
        $page->keyboard()->press('ArrowRight');
        expect($rtl)->not()->toHaveAttribute('data-phem-carousel-index-value', '1');
        $page->keyboard()->press('ArrowLeft');
        $this->assertSlide($rtl, 2);
        $forward->click();
        $this->assertSlide($rtl, 3);
    }

    public function testCarouselAutoplayAdvancesAndStopsOnInteraction(): void
    {
        $page = $this->visitComponent('carousel');
        $autoplay = $this->carousel($page, 'Autoplay');
        $page->evaluate(<<<'JS'
            () => {
                window.autoplayed = []
                document.addEventListener('phem-carousel:select', (event) => {
                    if (event.target.closest('section[aria-label="Autoplay"]')) window.autoplayed.push(event.detail)
                })
            }
            JS);

        // The carousel goes to another slide with no action of the user. The listener can come
        // after the first slide of the autoplay, so the test waits for the next one.
        $page->waitForFunction('() => window.autoplayed.length > 0');
        self::assertSame('programmatic', $page->evaluate('window.autoplayed.at(-1).source'));

        // An action of the user stops the autoplay.
        $autoplay->getByRole('button', ['name' => 'Next slide'])->click();
        $index = (int) $autoplay->getAttribute('data-phem-carousel-index-value');
        $this->assertSlide($autoplay, $index + 1);
        $events = $page->evaluate('window.autoplayed.length');

        // The pointer leaves the carousel for another example, and that example works.
        $demo = $this->carousel($page, 'Demo');
        $demo->getByRole('button', ['name' => 'Next slide'])->click();
        $this->assertSlide($demo, 2);

        // More than the delay of the autoplay: no other slide comes.
        $page->evaluate('new Promise((resolve) => setTimeout(resolve, 2500))');
        self::assertSame($events, $page->evaluate('window.autoplayed.length'));
        expect($autoplay)->toHaveAttribute('data-phem-carousel-index-value', (string) $index);
    }

    /** The carousel of the example with the title. */
    private function carousel(PageInterface $page, string $example): LocatorInterface
    {
        return $page->getByRole('region', ['name' => $example, 'exact' => true])->locator('[data-slot="carousel"]');
    }

    /** The slide (from 1) stops with its edge on the edge of the viewport. */
    private function assertSlide(LocatorInterface $carousel, int $slide, string $edge = 'start'): void
    {
        self::assertEqualsWithDelta(0, $carousel->evaluate(self::DISTANCE, [$slide, $edge]), 1, \sprintf('The %s of the slide %d is not on the edge of the viewport.', $edge, $slide));
    }
}
