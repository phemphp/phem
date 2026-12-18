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

    private const PROPS = ['src', 'alt', 'width', 'height', 'layout', 'sizes', 'quality', 'priority'];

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
        if ([] !== $unknown = array_diff(array_keys($props), self::PROPS)) {
            throw new \InvalidArgumentException(\sprintf('An <Image> has no prop "%s": its props are %s. The other attributes go to the <img>.', implode('", "', $unknown), implode(', ', self::PROPS)));
        }

        $src = $props['src'] ?? null;
        if (!\is_string($src) || '' === trim($src)) {
            throw new \InvalidArgumentException(\sprintf('The "src" of an <Image> is the logical path of an asset or a URL, "%s" given.', get_debug_type($src)));
        }

        $alt = $props['alt'] ?? null;
        if (!\is_string($alt)) {
            throw new \InvalidArgumentException(\sprintf('The <Image> of "%s" needs an "alt" text: alt="" for a decorative image, "%s" given.', $src, get_debug_type($alt)));
        }

        $layout = self::layout($props['layout'] ?? null);
        $quality = self::positive('quality', $props['quality'] ?? null) ?? $this->quality;
        if ($quality > 100) {
            throw new \InvalidArgumentException(\sprintf('The "quality" of an <Image> is from 1 to 100, %d given.', $quality));
        }

        $priority = $props['priority'] ?? false;
        if (!\is_bool($priority)) {
            throw new \InvalidArgumentException(\sprintf('The "priority" of an <Image> is a bool, "%s" given.', get_debug_type($priority)));
        }

        $sizes = $props['sizes'] ?? null;
        if (null !== $sizes && !\is_string($sizes)) {
            throw new \InvalidArgumentException(\sprintf('The "sizes" of an <Image> is a string, "%s" given.', get_debug_type($sizes)));
        }

        // The URL and the size of the file.
        $file = null;
        if (!self::isUrl($src)) {
            $asset = $this->assets->find($src) ?? throw new \LogicException(\sprintf('The image "%s" is not an asset of AssetMapper. Give the logical path of an asset (in a directory of framework.asset_mapper.paths), or a URL with "width" and "height".', $src));
            $src = $asset->url;
            $file = $asset->size;
        }

        // A space ends a URL in a srcset and in a Link header.
        $src = self::encoded($src);

        [$width, $height] = self::size($src, self::positive('width', $props['width'] ?? null), self::positive('height', $props['height'] ?? null), $file);

        // The copies at each width, when the URLs can resize the image.
        $srcset = null;
        $url = $src;
        if (null !== $this->urls && !self::isVector($src)) {
            $widths = $this->srcset->widths($layout, $width, $file?->width);
            $candidates = [];
            foreach ($widths as $w) {
                $candidate = $this->urls->url($src, $w, $quality);
                if (null === $candidate) {
                    $candidates = [];
                    break;
                }

                $candidates[$w] = self::encoded($candidate);
            }

            if ([] !== $candidates) {
                $srcset = implode(', ', array_map(static fn (int $w, string $candidate): string => $candidate.' '.$w.'w', array_keys($candidates), $candidates));
                $sizes ??= $this->srcset->sizes($layout, $width);
                // The copy at the width, or the largest copy: for the full width of the screen, or
                // when the file is smaller than the width.
                $url = $candidates[ImageLayout::FullWidth !== $layout && isset($candidates[$width]) ? $width : max($widths)];
            }
        }

        $attributes = array_filter([
            'src' => $url,
            'srcset' => $srcset,
            'sizes' => null !== $srcset ? $sizes : null,
            'alt' => $alt,
            'width' => (string) $width,
            'height' => (string) $height,
            'loading' => $priority ? 'eager' : 'lazy',
            'fetchpriority' => $priority ? 'high' : null,
            'decoding' => 'async',
        ], static fn (?string $value): bool => null !== $value);

        if (!$priority || self::isInline($src)) {
            return new ImageTag($attributes);
        }

        $preload = array_filter([
            'rel' => 'preload',
            'as' => 'image',
            'href' => $url,
            'imagesrcset' => $attributes['srcset'] ?? null,
            'imagesizes' => $attributes['sizes'] ?? null,
            'fetchpriority' => 'high',
        ], static fn (?string $value): bool => null !== $value);

        return new ImageTag($attributes, $preload);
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

    private static function layout(mixed $layout): ImageLayout
    {
        if (null === $layout || $layout instanceof ImageLayout) {
            return $layout ?? ImageLayout::Constrained;
        }

        return (\is_string($layout) ? ImageLayout::tryFrom($layout) : null)
            ?? throw new \InvalidArgumentException(\sprintf('The "layout" of an <Image> is "constrained", "fixed" or "full-width": "%s" given.', \is_scalar($layout) ? $layout : get_debug_type($layout)));
    }

    /**
     * A positive integer prop, or null.
     */
    private static function positive(string $name, mixed $value): ?int
    {
        if (null === $value) {
            return null;
        }

        if (\is_string($value) && 1 === preg_match('/^\d+$/', $value)) {
            $value = (int) $value;
        }

        if (!\is_int($value) || $value < 1) {
            throw new \InvalidArgumentException(\sprintf('The "%s" of an <Image> is a positive integer, %s given.', $name, \is_scalar($value) ? '"'.$value.'"' : '"'.get_debug_type($value).'"'));
        }

        return $value;
    }
}
