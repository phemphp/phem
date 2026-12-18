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

/**
 * The width and the height of an image file, in pixels.
 */
final class ImageSize
{
    public function __construct(
        public readonly int $width,
        public readonly int $height,
    ) {
    }

    /**
     * The size of the file as the browser shows it, or null when it is not an image or has no
     * size (an SVG with no `width`, `height` or `viewBox`). getimagesize() reads only the start
     * of the file. A JPEG that its EXIF orientation turns by a quarter (a photo of a phone) gets
     * its width and height swapped, as the browser does.
     */
    public static function of(string $path): ?self
    {
        if (!is_file($path)) {
            return null;
        }

        if (str_ends_with(strtolower($path), '.svg')) {
            return self::svg((string) file_get_contents($path, length: 8192));
        }

        $size = @getimagesize($path);
        if (false === $size || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        if (\IMAGETYPE_JPEG === $size[2] && \in_array(self::orientation($path), [5, 6, 7, 8], true)) {
            return new self($size[1], $size[0]);
        }

        return new self($size[0], $size[1]);
    }

    /**
     * The size of the `<svg>` tag: its `width` and `height` in pixels, or its `viewBox`.
     */
    public static function svg(string $xml): ?self
    {
        if (1 !== preg_match('/<svg\b([^>]*)>/i', $xml, $tag)) {
            return null;
        }

        preg_match_all('/([\w:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $tag[1], $matches, \PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            // One of the two quotes matched: the other group is empty.
            $attributes[strtolower($match[1])] = ($match[2] ?? '').($match[3] ?? '');
        }

        $width = self::pixels($attributes['width'] ?? '');
        $height = self::pixels($attributes['height'] ?? '');
        if (null !== $width && null !== $height) {
            return new self($width, $height);
        }

        // The viewBox gives the ratio: a width or a height in pixels gives the scale.
        $box = preg_split('/[\s,]+/', trim($attributes['viewbox'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if (4 !== \count($box) || !is_numeric($box[2]) || !is_numeric($box[3]) || (float) $box[2] <= 0 || (float) $box[3] <= 0) {
            return null;
        }

        [$boxWidth, $boxHeight] = [(float) $box[2], (float) $box[3]];

        return match (true) {
            null !== $width => new self($width, max(1, (int) round($width * $boxHeight / $boxWidth))),
            null !== $height => new self(max(1, (int) round($height * $boxWidth / $boxHeight)), $height),
            default => new self(max(1, (int) round($boxWidth)), max(1, (int) round($boxHeight))),
        };
    }

    /**
     * The EXIF orientation of a JPEG (1 to 8), or null when it has none. It reads the segments
     * before the image data, up to the `Exif` APP1 segment.
     */
    private static function orientation(string $path): ?int
    {
        $handle = @fopen($path, 'r');
        if (false === $handle) {
            return null;
        }

        try {
            if ("\xFF\xD8" !== fread($handle, 2)) {
                return null;
            }

            // Each segment: 0xFF, its marker, and its length (with the two bytes of the length).
            while (4 === \strlen($head = (string) fread($handle, 4)) && "\xFF" === $head[0]) {
                $length = self::number('n', $head, 2);
                if ("\xDA" === $head[1] || "\xD9" === $head[1] || $length < 2) {
                    return null;
                }

                if ("\xE1" !== $head[1]) {
                    fseek($handle, $length - 2, \SEEK_CUR);
                    continue;
                }

                $orientation = $length > 2 ? self::exifOrientation((string) fread($handle, $length - 2)) : null;
                if (null !== $orientation) {
                    return $orientation;
                }
            }

            return null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * The Orientation tag (0x0112) of the first IFD of an APP1 segment, or null when the segment
     * is not EXIF (XMP) or has no orientation.
     */
    private static function exifOrientation(string $segment): ?int
    {
        if (!str_starts_with($segment, "Exif\0\0")) {
            return null;
        }

        $tiff = substr($segment, 6);
        $order = substr($tiff, 0, 2);
        if ('II' !== $order && 'MM' !== $order) {
            return null;
        }

        [$short, $long] = 'II' === $order ? ['v', 'V'] : ['n', 'N'];
        $ifd = \strlen($tiff) >= 8 ? self::number($long, $tiff, 4) : 0;
        if ($ifd < 8 || \strlen($tiff) < $ifd + 2) {
            return null;
        }

        $count = self::number($short, $tiff, $ifd);
        for ($i = 0; $i < $count; ++$i) {
            $entry = $ifd + 2 + 12 * $i;
            if (\strlen($tiff) < $entry + 12) {
                return null;
            }

            if (0x0112 === self::number($short, $tiff, $entry)) {
                $orientation = self::number($short, $tiff, $entry + 8);

                return $orientation >= 1 && $orientation <= 8 ? $orientation : null;
            }
        }

        return null;
    }

    /**
     * An unsigned number of the binary data at the offset (see unpack()), or 0.
     */
    private static function number(string $format, string $data, int $offset): int
    {
        $values = unpack($format, $data, $offset);

        return false !== $values && \is_int($values[1] ?? null) ? $values[1] : 0;
    }

    /**
     * A length in pixels (`120`, `120px`, `120.5`), or null for another unit (`100%`, `2em`).
     */
    private static function pixels(string $value): ?int
    {
        if (1 !== preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/i', $value, $match)) {
            return null;
        }

        $pixels = (int) round((float) $match[1]);

        return $pixels > 0 ? $pixels : null;
    }
}
