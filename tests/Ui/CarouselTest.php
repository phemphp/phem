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

/**
 * Carousel: the server render of the parts that the `phem-carousel` controller uses.
 */
final class CarouselTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';

    private const array VALUES = ['index', 'orientation', 'align', 'loop', 'autoplay'];

    public function testTheCarouselHasItsParts(): void
    {
        $carousel = $this->mount(self::APP.'CarouselDemo')
            ->assertSelectorExists('div[data-slot="carousel"][role="region"][aria-roledescription="carousel"][data-controller="phem-carousel"][data-orientation="horizontal"][class~="relative"][class~="[--carousel-gap:1rem]"][class~="max-w-xs"]')
            // The viewport scrolls natively, with the snap of the browser.
            ->assertSelectorExists('[data-slot="carousel"] > div[data-slot="carousel-content"][data-phem-carousel-target="viewport"][class~="overflow-x-auto"][class~="snap-x"][class~="snap-mandatory"][class~="scroll-smooth"][class~="data-dragging:snap-none"]')
            ->assertSelectorExists('[data-slot="carousel-content"] > div[data-slot="carousel-track"][class~="flex"][class~="-ms-(--carousel-gap)"]:not([class~="flex-col"])')
            ->assertSelectorCount(3, '[data-slot="carousel-track"] > div[data-slot="carousel-item"][data-phem-carousel-target="item"][role="group"][aria-roledescription="slide"][class~="basis-full"][class~="snap-center"][class~="ps-(--carousel-gap)"][class~="-scroll-ms-(--carousel-gap)"]')
            // The buttons are Buttons, with the label of the app and a caret that turns in a
            // right-to-left carousel.
            ->assertSelectorExists('button[data-slot="carousel-previous"][type="button"][data-phem-carousel-target="previous"][aria-label="Previous slide"][class~="absolute"][class~="-start-12"][class~="rounded-full"][class~="size-control"]:not([class~="rounded-control"]):not([class~="h-control"]) > svg[aria-hidden="true"][class~="[&:dir(rtl)]:rotate-180"]')
            ->assertSelectorExists('button[data-slot="carousel-next"][type="button"][data-phem-carousel-target="next"][aria-label="Next slide"][class~="absolute"][class~="-end-12"] > svg[aria-hidden="true"][class~="[&:dir(rtl)]:rotate-180"]');

        // A default value has no attribute.
        foreach (self::VALUES as $value) {
            $carousel->assertSelectorNotExists('[data-phem-carousel-'.$value.'-value]');
        }
    }

    public function testThePreviousButtonOfTheFirstSlideIsDisabled(): void
    {
        // It keeps the focus: `aria-disabled`, not `disabled`.
        $this->mount(self::APP.'CarouselDemo')
            ->assertSelectorExists('[data-slot="carousel-previous"][aria-disabled="true"][data-disabled]:not([disabled])')
            ->assertSelectorExists('[data-slot="carousel-next"]:not([aria-disabled]):not([data-disabled])');

        // With `loop`, "previous" goes to the last slide.
        $this->mount(self::APP.'CarouselDemo', ['wraps' => true])
            ->assertSelectorNotExists('[aria-disabled]')
            ->assertSelectorNotExists('[data-disabled]');

        $this->mount(self::APP.'CarouselDemo', ['index' => 2])
            ->assertSelectorExists('[data-slot="carousel"][data-phem-carousel-index-value="2"]')
            ->assertSelectorNotExists('[aria-disabled]')
            ->assertSelectorNotExists('[data-disabled]');
    }

    public function testAVerticalCarouselSetsItsValuesAndClasses(): void
    {
        $this->mount(self::APP.'CarouselVerticalDemo')
            ->assertSelectorExists('[data-slot="carousel"][dir="rtl"][data-orientation="vertical"][data-phem-carousel-index-value="2"][data-phem-carousel-orientation-value="vertical"][data-phem-carousel-align-value="start"][data-phem-carousel-loop-value="true"][data-phem-carousel-autoplay-value="2000"]')
            // The gap of the caller replaces the default.
            ->assertSelectorExists('[data-slot="carousel"][class~="[--carousel-gap:0.25rem]"]:not([class~="[--carousel-gap:1rem]"])')
            ->assertSelectorExists('[data-slot="carousel-content"][class~="overflow-y-auto"][class~="snap-y"]:not([class~="snap-x"]):not([id])')
            // The attributes of CarouselContent go to the track, as in shadcn/ui.
            ->assertSelectorExists('#track[data-slot="carousel-track"][class~="flex-col"][class~="-mt-(--carousel-gap)"][class~="h-[270px]"]:not([class~="-ms-(--carousel-gap)"])')
            ->assertSelectorCount(3, '[data-slot="carousel-item"][class~="basis-1/2"][class~="snap-start"][class~="pt-(--carousel-gap)"][class~="-scroll-mt-(--carousel-gap)"]:not([class~="basis-full"]):not([class~="ps-(--carousel-gap)"])')
            // The carets of the axis, with no rotation. The children replace a caret.
            ->assertSelectorExists('[data-slot="carousel-previous"][class~="-top-12"]:not([class~="-start-12"]) > svg:not([class~="[&:dir(rtl)]:rotate-180"])')
            ->assertSelectorExists('[data-slot="carousel-next"][class~="-bottom-12"]:not(:has(svg))')
            ->assertSelectorTextContains('[data-slot="carousel-next"]', 'Down');
    }

    public function testTheStatusPartsShowTheSlideAndTheCount(): void
    {
        $this->mount(self::APP.'CarouselDemo')
            ->assertSelectorTextContains('span[data-slot="carousel-current"][data-phem-carousel-target="current"]', '1')
            ->assertSelectorTextContains('span[data-slot="carousel-count"][data-phem-carousel-target="count"]', '3');

        $this->mount(self::APP.'CarouselDemo', ['index' => 2])
            ->assertSelectorTextContains('[data-slot="carousel-current"]', '3');
    }
}
