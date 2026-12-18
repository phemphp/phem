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
 * The widths of the `srcset` of an `<Image>` and its `sizes`, from its layout and its width:
 *
 * - constrained: the width, twice the width (for the screens with a pixel ratio of 2), and the
 *   widths of the screens that are smaller than that. `sizes` is the width on a larger screen,
 *   and the width of the screen on a smaller one.
 * - fixed: the width and twice the width. `sizes` is the width.
 * - full-width: the widths of the screens. `sizes` is the width of the screen.
 *
 * A width is never larger than the file: a larger copy only costs bytes.
 *
 * The three layouts follow unpic (MIT, Matt Kane) and symfony/ux-image (MIT, Symfony).
 */
final class Srcset
{
    /**
     * The widths of the common screens, in pixels: the `deviceSizes` of Next.js.
     */
    public const WIDTHS = [640, 750, 828, 1080, 1200, 1920, 2048, 3840];

    /**
     * @var list<int> ascending
     */
    private readonly array $screens;

    /**
     * @param list<int> $screens the widths of the screens
     */
    public function __construct(array $screens = self::WIDTHS)
    {
        foreach ($screens as $width) {
            if ($width < 1) {
                throw new \InvalidArgumentException(\sprintf('The width of a screen is a positive integer, "%d" given.', $width));
            }
        }

        $screens = array_values(array_unique($screens));
        sort($screens);
        $this->screens = $screens;
    }

    /**
     * The widths of the `srcset`, ascending.
     *
     * @param int      $width the width of the `<Image>`
     * @param int|null $max   the width of the file, or null when it is not known (a URL)
     *
     * @return non-empty-list<int>
     */
    public function widths(ImageLayout $layout, int $width, ?int $max = null): array
    {
        $widths = match ($layout) {
            ImageLayout::Fixed => [$width, 2 * $width],
            ImageLayout::Constrained => [$width, 2 * $width, ...array_filter($this->screens, static fn (int $screen): bool => $screen < 2 * $width)],
            ImageLayout::FullWidth => $this->screens,
        };

        // The file is the largest copy.
        if (null !== $max) {
            $smaller = array_filter($widths, static fn (int $w): bool => $w <= $max);
            $widths = \count($smaller) < \count($widths) ? [...$smaller, $max] : $smaller;
        }

        $widths = array_values(array_unique($widths));
        sort($widths);

        return [] === $widths ? [$width] : $widths;
    }

    /**
     * The `sizes` of the `<img>`.
     */
    public function sizes(ImageLayout $layout, int $width): string
    {
        return match ($layout) {
            ImageLayout::Fixed => $width.'px',
            ImageLayout::Constrained => \sprintf('(min-width: %1$dpx) %1$dpx, 100vw', $width),
            ImageLayout::FullWidth => '100vw',
        };
    }
}
