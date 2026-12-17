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

use Phem\Image\ImageAssets;
use Phem\Image\ImageTags;
use Phem\Image\ImageUrls;
use Phem\Image\Srcset;
use Phem\Image\TemplateImageUrls;
use Phem\ImageLayout;
use PHPUnit\Framework\TestCase;

final class ImageTagsTest extends TestCase
{
    private string $hero;

    protected function setUp(): void
    {
        $this->hero = sys_get_temp_dir().'/phem-image-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($this->hero, ImageSizeTest::png(1600, 900));
    }

    protected function tearDown(): void
    {
        @unlink($this->hero);
    }

    public function testAnAssetGetsTheSizeOfItsFile(): void
    {
        $tag = $this->tags()->tag(['src' => 'images/hero.png', 'alt' => 'Hero']);

        self::assertSame(['src' => $this->url(), 'alt' => 'Hero', 'width' => '1600', 'height' => '900', 'loading' => 'lazy', 'decoding' => 'async'], $tag->attributes);
        self::assertNull($tag->preload);
        self::assertSame('', $tag->link());
    }

    public function testOneSideKeepsTheRatioOfTheFile(): void
    {
        self::assertSame(['400', '225'], self::sizeOf($this->tags()->tag(['src' => 'images/hero.png', 'alt' => '', 'width' => 400])->attributes));
        self::assertSame(['320', '180'], self::sizeOf($this->tags()->tag(['src' => 'images/hero.png', 'alt' => '', 'height' => '180'])->attributes), 'a number in a string');
        self::assertSame(['400', '400'], self::sizeOf($this->tags()->tag(['src' => 'images/hero.png', 'alt' => '', 'width' => 400, 'height' => 400])->attributes), 'both sides win over the file');
    }

    public function testAUrlNeedsItsSize(): void
    {
        self::assertSame(['48', '48'], self::sizeOf($this->tags()->tag(['src' => '/uploads/a.jpg', 'alt' => '', 'width' => 48, 'height' => 48])->attributes));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The <Image> of "https://example.com/a.jpg" needs a "width" and a "height"');

        $this->tags()->tag(['src' => 'https://example.com/a.jpg', 'alt' => '', 'width' => 48]);
    }

    public function testThePathIsAnAsset(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The image "images/missing.png" is not an asset of AssetMapper.');

        $this->tags()->tag(['src' => 'images/missing.png', 'alt' => '', 'width' => 48, 'height' => 48]);
    }

    public function testThePriorityImageLoadsFirstWithAPreload(): void
    {
        $tag = $this->tags()->tag(['src' => 'images/hero.png', 'alt' => 'Hero & co', 'priority' => true]);

        self::assertSame(['src' => $this->url(), 'alt' => 'Hero & co', 'width' => '1600', 'height' => '900', 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async'], $tag->attributes);
        self::assertSame('<link rel="preload" as="image" href="'.$this->url().'" fetchpriority="high">', $tag->link());
    }

    public function testTheUrlsGiveTheSrcset(): void
    {
        $tags = $this->tags(new TemplateImageUrls('/cdn/{width}/{quality}{src}'), new Srcset([640, 1080, 1920, 3840]), 60);
        $url = $this->url();

        $tag = $tags->tag(['src' => 'images/hero.png', 'alt' => '', 'width' => 800, 'priority' => true]);
        self::assertSame("/cdn/800/60{$url}", $tag->attributes['src']);
        self::assertSame("/cdn/640/60{$url} 640w, /cdn/800/60{$url} 800w, /cdn/1080/60{$url} 1080w, /cdn/1600/60{$url} 1600w", $tag->attributes['srcset'], 'no width larger than the file');
        self::assertSame('(min-width: 800px) 800px, 100vw', $tag->attributes['sizes']);
        self::assertSame(['rel' => 'preload', 'as' => 'image', 'href' => "/cdn/800/60{$url}", 'imagesrcset' => $tag->attributes['srcset'], 'imagesizes' => $tag->attributes['sizes'], 'fetchpriority' => 'high'], $tag->preload);

        $tag = $tags->tag(['src' => 'images/hero.png', 'alt' => '', 'layout' => 'full-width', 'sizes' => '50vw', 'quality' => '90']);
        self::assertSame("/cdn/1600/90{$url}", $tag->attributes['src'], 'the largest copy');
        self::assertSame("/cdn/640/90{$url} 640w, /cdn/1080/90{$url} 1080w, /cdn/1600/90{$url} 1600w", $tag->attributes['srcset']);
        self::assertSame('50vw', $tag->attributes['sizes'], 'the sizes of the prop');

        $tag = $tags->tag(['src' => 'images/hero.png', 'alt' => '', 'width' => 2000, 'layout' => ImageLayout::Fixed]);
        self::assertSame("/cdn/1600/60{$url}", $tag->attributes['src'], 'the file is smaller than the width');
        self::assertSame('2000', $tag->attributes['width']);
    }

    public function testNoSrcsetWhenTheUrlsCannotResizeTheImage(): void
    {
        $tags = $this->tags(new TemplateImageUrls('/cdn/{width}{src}'));

        $tag = $tags->tag(['src' => 'https://example.com/a.jpg', 'alt' => '', 'width' => 48, 'height' => 48, 'sizes' => '48px']);
        self::assertSame(['src' => 'https://example.com/a.jpg', 'alt' => '', 'width' => '48', 'height' => '48', 'loading' => 'lazy', 'decoding' => 'async'], $tag->attributes, 'no sizes with no srcset');

        $tag = $this->tags(new class implements ImageUrls {
            public function url(string $src, int $width, int $quality): ?string
            {
                return $width > 1000 ? null : $src.'?w='.$width;
            }
        })->tag(['src' => 'images/hero.png', 'alt' => '', 'layout' => 'full-width']);
        self::assertArrayNotHasKey('srcset', $tag->attributes, 'a srcset with all the widths, or none');
    }

    public function testAnSvgHasNoSrcset(): void
    {
        $tag = $this->tags(new TemplateImageUrls('/cdn/{width}{src}'))->tag(['src' => '/logos/acme.svg', 'alt' => 'Acme', 'width' => 120, 'height' => 40]);

        self::assertSame(['src' => '/logos/acme.svg', 'alt' => 'Acme', 'width' => '120', 'height' => '40', 'loading' => 'lazy', 'decoding' => 'async'], $tag->attributes, 'a vector image has the same file at each width');
    }

    public function testAnImageInItsUrlHasNoPreload(): void
    {
        $tag = $this->tags()->tag(['src' => 'data:image/png;base64,iVBORw0KGgo', 'alt' => '', 'width' => 4, 'height' => 3, 'priority' => true]);

        self::assertSame('eager', $tag->attributes['loading']);
        self::assertNull($tag->preload, 'a data: URL is already in the page: no Link header');
    }

    public function testTheSpacesOfTheUrlsAreEncoded(): void
    {
        $tag = $this->tags(new TemplateImageUrls('/cdn/{width}{src}'))->tag(['src' => '/uploads/team photo.jpg', 'alt' => '', 'width' => 400, 'height' => 300, 'layout' => 'fixed', 'priority' => true]);

        self::assertSame('/cdn/400/uploads/team%20photo.jpg', $tag->attributes['src']);
        self::assertSame('/cdn/400/uploads/team%20photo.jpg 400w, /cdn/800/uploads/team%20photo.jpg 800w', $tag->attributes['srcset'], 'a space ends a URL in a srcset');
        self::assertSame('/cdn/400/uploads/team%20photo.jpg', $tag->preload['href'] ?? null);
    }

    /**
     * @param array<string, mixed> $props
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProps')]
    public function testAPropMustBeValid(array $props, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->tags()->tag($props + ['src' => 'images/hero.png', 'alt' => '']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidProps(): iterable
    {
        yield 'no src' => [['src' => ''], 'The "src" of an <Image> is the logical path of an asset or a URL'];
        yield 'no alt' => [['alt' => null], 'The <Image> of "images/hero.png" needs an "alt" text'];
        yield 'an unknown prop' => [['title' => 'x'], 'An <Image> has no prop "title"'];
        yield 'a width with a unit' => [['width' => '40px'], 'The "width" of an <Image> is a positive integer, "40px" given.'];
        yield 'a zero height' => [['height' => 0], 'The "height" of an <Image> is a positive integer, "0" given.'];
        yield 'a quality over 100' => [['quality' => 120], 'The "quality" of an <Image> is from 1 to 100, 120 given.'];
        yield 'an unknown layout' => [['layout' => 'fill'], 'The "layout" of an <Image> is "constrained", "fixed" or "full-width": "fill" given.'];
        yield 'a priority that is not a bool' => [['priority' => 'false'], 'The "priority" of an <Image> is a bool, "string" given.'];
        yield 'sizes that are not a string' => [['sizes' => 50], 'The "sizes" of an <Image> is a string, "int" given.'];
    }

    private function tags(?ImageUrls $urls = null, Srcset $srcset = new Srcset(), int $quality = 75): ImageTags
    {
        return new ImageTags(new ImageAssets(new ImageMapper(['images/hero.png' => $this->hero])), $srcset, $urls, $quality);
    }

    private function url(): string
    {
        return '/assets/images/hero.png-'.md5($this->hero).'.png';
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return list<string>
     */
    private static function sizeOf(array $attributes): array
    {
        return [$attributes['width'], $attributes['height']];
    }
}
