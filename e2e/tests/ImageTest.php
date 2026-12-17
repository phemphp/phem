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
 * The `<Image>` of an asset in the browser (src/Ui/Image/ImagePage.phem): its size comes from the
 * file, the browser preloads it, and it picks the copy of the srcset for the width of the screen.
 */
final class ImageTest extends E2eTestCase
{
    public function testTheImageHasTheSizeOfItsFileAndAPreload(): void
    {
        $page = $this->visit('/image');
        self::assertResponseIsSuccessful();

        $image = $page->locator('#hero');
        expect($image)->toHaveAttribute('width', '800');
        expect($image)->toHaveAttribute('height', '450');
        expect($image)->toHaveAttribute('fetchpriority', 'high');
        expect($image)->toHaveAttribute('sizes', '(min-width: 800px) 800px, 100vw');

        $page->waitForFunction('() => document.querySelector("#hero").complete && document.querySelector("#hero").naturalWidth > 0');
        self::assertSame(
            $page->evaluate('() => document.querySelector("#hero").srcset'),
            $page->evaluate('() => document.head.querySelector("link[rel=preload][as=image]")?.imageSrcset'),
            'the preload in the <head> has the candidates of the image',
        );
    }

    public function testTheBrowserPicksTheCopyForTheWidthOfTheScreen(): void
    {
        $page = $this->visit('/image');
        $loaded = '() => document.querySelector("#hero").complete && document.querySelector("#hero").currentSrc !== ""';

        $page->setViewportSize(375, 800);
        $page->reload();
        $page->waitForFunction($loaded);
        self::assertStringEndsWith('?w=640', $page->evaluate('() => document.querySelector("#hero").currentSrc'), 'the smallest copy on a phone');

        $page->setViewportSize(1280, 800);
        $page->reload();
        $page->waitForFunction($loaded);
        self::assertStringEndsWith('?w=800', $page->evaluate('() => document.querySelector("#hero").currentSrc'), 'the copy at the width of the image on a larger screen');
    }
}
