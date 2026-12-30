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

namespace Phem\Image;

use Phem\ImageLayout;

/**
 * The tags of an `<Image>` (see Phem\Image), from its props:
 *
 * - `src`: the URL of the asset, or the URL of the prop. With ImageUrls, the URL at the width.
 * - `srcset` and `sizes`: a URL for each width of Srcset, when ImageUrls can resize the image.
 *   An SVG gets none: a vector image has the same file at each width.
 * - `width` and `height`: from the props, or from the file. With one of them, the other one
 *   keeps the ratio of the file. They reserve the place of the image, so the page does not move
 *   when it loads.
 * - `loading="lazy"` and `decoding="async"`. With `priority`: `loading="eager"`,
 *   `fetchpriority="high"` and a `<link rel="preload">` with the same `srcset` and `sizes`. A
 *   `data:` or `blob:` image gets no preload: it is already in the page.
 */
final class ImageTags
{
    public const QUALITY = 75;

    public function __construct(
        private readonly ImageAssets $assets = new ImageAssets(),
        private readonly Srcset $srcset = new Srcset(),
        private readonly ?ImageUrls $urls = null,
        private readonly int $quality = self::QUALITY,
    ) {
    }

    /**
     * @param array<string, mixed> $props the props of the `<Image>`
     *
     * @throws \InvalidArgumentException for a prop that is not valid
     * @throws \LogicException           when the size of the image is not known
     */
    public function tag(array $props): ImageTag
    {
        $props = ImageProps::of($props);

        // The URL and the size of the file.
        $src = $props->src;
        $file = null;
        if (!self::isUrl($src)) {
            $asset = $this->assets->find($src) ?? throw new \LogicException(\sprintf('The image "%s" is not an asset of AssetMapper. Give the logical path of an asset (in a directory of framework.asset_mapper.paths), or a URL with "width" and "height".', $src));
            $src = $asset->url;
            $file = $asset->size;
        }

        // A space ends a URL in a srcset and in a Link header.
        $src = self::encoded($src);

        [$width, $height] = self::size($src, $props->width, $props->height, $file);

        // The copies at each width, when the URLs can resize the image.
        $copies = $this->copies($src, $props, $width, $file);
        $url = $src;
        if ([] !== $copies) {
            // The copy at the width, or the largest copy: for the full width of the screen, or
            // when the file is smaller than the width.
            $url = $copies[ImageLayout::FullWidth !== $props->layout && isset($copies[$width]) ? $width : max(array_keys($copies))];
        }

        $attributes = array_filter([
            'src' => $url,
            'srcset' => [] !== $copies ? self::srcset($copies) : null,
            'sizes' => [] !== $copies ? $props->sizes ?? $this->srcset->sizes($props->layout, $width) : null,
            'alt' => $props->alt,
            'width' => (string) $width,
            'height' => (string) $height,
            'loading' => $props->priority ? 'eager' : 'lazy',
            'fetchpriority' => $props->priority ? 'high' : null,
            'decoding' => 'async',
        ], static fn (?string $value): bool => null !== $value);

        return new ImageTag($attributes, $props->priority && !self::isInline($src) ? self::preload($attributes) : null);
    }

    /**
     * The URL of the copy at each width of the Srcset, by width. Empty when the image has only one
     * file.
     *
     * @return array<int, string>
     */
    private function copies(string $src, ImageProps $props, int $width, ?ImageSize $file): array
    {
        if (null === $this->urls || self::isVector($src)) {
            return [];
        }

        $copies = [];
        foreach ($this->srcset->widths($props->layout, $width, $file?->width) as $w) {
            $url = $this->urls->url($src, $w, $props->quality ?? $this->quality);
            if (null === $url) {
                return [];
            }

            $copies[$w] = self::encoded($url);
        }

        return $copies;
    }

    /**
     * @param non-empty-array<int, string> $copies the URLs, by width
     */
    private static function srcset(array $copies): string
    {
        return implode(', ', array_map(static fn (int $width, string $url): string => $url.' '.$width.'w', array_keys($copies), $copies));
    }

    /**
     * The attributes of the `<link rel="preload">` of an `<img>`.
     *
     * @param array<string, string> $attributes the attributes of the `<img>`
     *
     * @return array<string, string>
     */
    private static function preload(array $attributes): array
    {
        return array_filter([
            'rel' => 'preload',
            'as' => 'image',
            'href' => $attributes['src'],
            'imagesrcset' => $attributes['srcset'] ?? null,
            'imagesizes' => $attributes['sizes'] ?? null,
            'fetchpriority' => 'high',
        ], static fn (?string $value): bool => null !== $value);
    }

    /**
     * Whether the `src` is a URL, not the logical path of an asset.
     */
    public static function isUrl(string $src): bool
    {
        return str_starts_with($src, '/') || 1 === preg_match('#^[a-z][a-z0-9+.-]*:#i', $src);
    }

    /**
     * Whether the image is an SVG: the path of its URL ends with `.svg`.
     */
    private static function isVector(string $src): bool
    {
        return 1 === preg_match('/\.svg(?:[?#]|$)/i', $src);
    }

    /**
     * Whether the image is in the URL itself (`data:`) or in the memory of the browser (`blob:`).
     */
    private static function isInline(string $src): bool
    {
        return 1 === preg_match('/^(?:data|blob):/i', $src);
    }

    /**
     * The URL with its whitespace percent-encoded.
     */
    private static function encoded(string $url): string
    {
        return preg_replace_callback('/\s/', static fn (array $match): string => rawurlencode($match[0]), $url) ?? $url;
    }

    /**
     * The width and the height of the `<img>`.
     *
     * @return array{int, int}
     */
    private static function size(string $src, ?int $width, ?int $height, ?ImageSize $file): array
    {
        return match (true) {
            null !== $width && null !== $height => [$width, $height],
            null !== $file && null !== $width => [$width, max(1, (int) round($width * $file->height / $file->width))],
            null !== $file && null !== $height => [max(1, (int) round($height * $file->width / $file->height)), $height],
            null !== $file => [$file->width, $file->height],
            default => throw new \LogicException(\sprintf('The <Image> of "%s" needs a "width" and a "height": Phem reads the size only from the file of an AssetMapper asset (JPEG, PNG, GIF, WebP, AVIF or SVG).', $src)),
        };
    }
}
