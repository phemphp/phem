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
 * Gives the URL of an image at a width: a CDN, an image server or a resizer of the application.
 * The `srcset` of an `<Image>` has a URL for each width (see ImageTags).
 *
 * Set the service with `phem.images.urls`, or set `phem.images.url` to a URL template (see
 * TemplateImageUrls).
 */
interface ImageUrls
{
    /**
     * The URL of the image at the width, or null when it cannot resize this image: the
     * `<Image>` then gets the URL of $src and no `srcset`.
     *
     * @param string $src     the public URL of the asset (`/assets/images/hero-3f2a1b.jpg`), or the URL of the `src` prop
     * @param int    $width   the width in pixels
     * @param int    $quality from 1 to 100
     */
    public function url(string $src, int $width, int $quality): ?string;
}
