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

use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The components with `<html dir="rtl">`: each part has the place of a mirror, except the parts that
 * stay from left to right (the code, the keys) or that have a physical side (Drawer, Sidebar, Toast).
 */
final class RtlTest extends BaseUiTestCase
{
    /** Sets the direction before the first render of the page, when the URL ends with `#rtl`. */
    private const string DIRECTION = <<<'JS'
        if (location.hash === '#rtl') {
            new MutationObserver((_, observer) => {
                if (!document.documentElement) return
                document.documentElement.dir = 'rtl'
                observer.disconnect()
            }).observe(document, { childList: true })
        }
        JS;

    /**
     * The space from each part to the edge of the page where the text starts, and its width. It
     * leaves out the parts in a line of text (the bidi algorithm orders them), the examples with a
     * direction of their own, and the turning spinners.
     */
    private const string BOXES = <<<'JS'
        async () => {
            // An animation of a scroll timeline, or with no end, never finishes.
            const animations = document.getAnimations().filter((animation) => animation.timeline === document.timeline && animation.effect?.getComputedTiming().endTime !== Infinity)
            await Promise.allSettled(animations.map((animation) => animation.finished))

            const rtl = document.documentElement.dir === 'rtl'
            const width = document.documentElement.clientWidth
            const out = {}

            document.querySelectorAll('main [data-slot]').forEach((el, i) => {
                const css = getComputedStyle(el)
                const box = el.getBoundingClientRect()
                if (!box.width || css.display === 'inline') return
                if (el.closest('section[aria-label="RTL"], [data-slot="spinner"], [data-slot="kbd"], [data-slot="kbd-group"], [data-slot="otp-field"], [data-slot="code-block"], [data-slot^="sidebar"], [data-slot="drawer-swipe-area"], [data-slot="toast-viewport"], [data-slot="questionnaire-progress"]')) return

                const sides = [css.paddingLeft, css.paddingRight, css.borderLeftWidth, css.borderRightWidth, css.borderTopLeftRadius, css.borderTopRightRadius]
                if (rtl) for (let k = 0; k < sides.length; k += 2) sides.splice(k, 2, sides[k + 1], sides[k])
                out[`${i} ${el.dataset.slot} in ${el.closest('section')?.ariaLabel}`] = { start: rtl ? width - box.right : box.left, width: box.width, sides: sides.join(' ') }
            })

            return out
        }
        JS;

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        foreach (self::families() as $slug) {
            yield $slug => [$slug];
        }
    }

    #[DataProvider('pages')]
    public function testThePageIsAMirror(string $slug): void
    {
        $page = $this->visitComponent($slug);
        $ltr = $page->evaluate(self::BOXES);

        $this->reloadFromRightToLeft($page);
        $rtl = $page->evaluate(self::BOXES);

        self::assertSame(array_keys($ltr), array_keys($rtl));

        // The width of a text changes a little when its punctuation goes to the other side.
        $wrong = [];

        foreach ($ltr as $part => $box) {
            $other = $rtl[$part];

            if (abs($box['start'] - $other['start']) > 2.5 || abs($box['width'] - $other['width']) > 2.5 || $box['sides'] !== $other['sides']) {
                $wrong[$part] = ['ltr' => $box, 'rtl' => $other];
            }
        }

        self::assertSame([], $wrong);
    }

    public function testTheDrawerStaysOnItsSide(): void
    {
        $page = $this->visitComponent('drawer');
        $this->reloadFromRightToLeft($page);

        $page->getByRole('region', ['name' => 'Demo'])->getByRole('button')->click();
        $drawer = $page->getByRole('dialog');
        expect($drawer)->toBeVisible();
        $this->waitForAnimations($drawer);

        // The right drawer has 48px outside the page, for the swipe.
        self::assertEqualsWithDelta($page->evaluate('() => innerWidth') + 48, $this->box($drawer)['right'], 1);
    }

    public function testThePopupsAlignOnTheRight(): void
    {
        $page = $this->visitComponent('select');
        $this->reloadFromRightToLeft($page);

        // The text of the selected item is on the text of the value.
        $trigger = $page->getByRole('region', ['name' => 'Demo'])->getByRole('combobox');
        $value = $this->box($trigger->locator('[data-slot="select-value"]'));
        $trigger->click();
        $popup = $page->locator('[data-slot="select-popup"][data-open]');
        $this->waitForAnimations($popup);
        self::assertEqualsWithDelta($value['right'], $this->box($popup->locator('[data-slot="select-item-text"]')->first())['right'], 1);
    }

    public function testALeftToRightPartOfThePageKeepsItsIcons(): void
    {
        $page = $this->visitComponent('carousel');
        $this->reloadFromRightToLeft($page);

        $icon = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="carousel-next"] svg');
        expect($icon)->toHaveCSS('rotate', '180deg');

        $page->getByRole('region', ['name' => 'Demo'])->evaluate('(el) => { el.dir = "ltr" }');
        expect($icon)->toHaveCSS('rotate', 'none');
    }

    private function reloadFromRightToLeft(PageInterface $page): void
    {
        $page->addInitScript(self::DIRECTION);
        $page->evaluate('() => { location.hash = "rtl" }');
        $page->reload();
        $this->waitForControllers($page);

        expect($page->locator('html'))->toHaveAttribute('dir', 'rtl');
    }

    /** @return array{left: float, right: float} */
    private function box(LocatorInterface $element): array
    {
        return $element->evaluate('(el) => { const { left, right } = el.getBoundingClientRect(); return { left, right } }');
    }
}
