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
 * The checked props of an `<Image>` (see Phem\Image).
 */
final class ImageProps
{
    private const PROPS = ['src', 'alt', 'width', 'height', 'layout', 'sizes', 'quality', 'priority'];

    private function __construct(
        /** The logical path of an asset, or a URL. */
        public readonly string $src,
        public readonly string $alt,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ImageLayout $layout,
        public readonly ?string $sizes,
        public readonly ?int $quality,
        public readonly bool $priority,
    ) {
    }

    /**
     * @param array<string, mixed> $props the props of the `<Image>`
     *
     * @throws \InvalidArgumentException for a prop that is not valid
     */
    public static function of(array $props): self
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

        $quality = self::positive('quality', $props['quality'] ?? null);
        if (null !== $quality && $quality > 100) {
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

        return new self(
            $src,
            $alt,
            self::positive('width', $props['width'] ?? null),
            self::positive('height', $props['height'] ?? null),
            $layout,
            $sizes,
            $quality,
            $priority,
        );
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
