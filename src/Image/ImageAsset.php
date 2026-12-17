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
 * An image of AssetMapper: its public URL and the size of its file (see ImageAssets).
 */
final class ImageAsset
{
    public function __construct(
        public readonly string $url,
        public readonly ?ImageSize $size,
    ) {
    }
}
