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

namespace Phem;

/**
 * The `<Image>` tag: an `<img>` with its size, `srcset`, `sizes`, lazy loading and decoding,
 * and, with `priority`, a preload with `fetchpriority="high"` (see Phem\Image\ImageTags).
 * phemc compiles it to `phem_image()` and an `<img>` in the template of its parent, so it is
 * not a component with a fiber.
 *
 * - `src`: the logical path of an AssetMapper asset (its size comes from the file), or a URL
 *   (`/…`, `http://…`, `https://…`, `//…`) with `width` and `height`.
 * - `alt`: required. `alt=""` for a decorative image.
 * - `width`, `height`, `layout` (see ImageLayout), `sizes`, `quality` and `priority`.
 * - The other attributes go to the `<img>`, after the attributes of Phem: they win.
 */
final class Image
{
    private function __construct()
    {
    }
}
