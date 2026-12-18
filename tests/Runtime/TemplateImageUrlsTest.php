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

namespace Phem\Tests\Runtime;

use Phem\Image\TemplateImageUrls;
use PHPUnit\Framework\TestCase;

final class TemplateImageUrlsTest extends TestCase
{
    public function testTheTemplateGetsTheValues(): void
    {
        $urls = new TemplateImageUrls('/cdn-cgi/image/width={width},quality={quality},format=auto{src}');

        self::assertSame('/cdn-cgi/image/width=640,quality=75,format=auto/assets/images/hero-3f2a1b.jpg', $urls->url('/assets/images/hero-3f2a1b.jpg', 640, 75));
        self::assertSame('https://example.imgix.net/a.jpg?w=320&q=50', new TemplateImageUrls('https://example.imgix.net{src}?w={width}&q={quality}')->url('/a.jpg', 320, 50));
    }

    public function testAnImageOfAnotherHostIsNotResized(): void
    {
        $urls = new TemplateImageUrls('/cdn/{width}{src}');

        self::assertNull($urls->url('https://example.com/a.jpg', 640, 75));
        self::assertNull($urls->url('//example.com/a.jpg', 640, 75));
        self::assertNull($urls->url('data:image/png;base64,AAAA', 640, 75));
    }

    public function testTheTemplateNeedsTheSourceAndTheWidth(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The image URL template "/cdn{src}" needs "{src}" and "{width}".');

        new TemplateImageUrls('/cdn{src}');
    }
}
