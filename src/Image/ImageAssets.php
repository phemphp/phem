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

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The images of AssetMapper, by logical path (`images/hero.jpg`): the URL, the same as
 * `asset()`, and the size of the file. The size stays in a cache pool: its key is the public
 * path, which has the digest of the file, so a changed file gets its new size.
 *
 * With symfony/asset, the URL comes from the asset packages, as with `asset()`: the base path of
 * the request (an app in a subdirectory) and the `framework.assets.base_urls` apply.
 */
final class ImageAssets
{
    /**
     * The id of the cache pool (framework.cache.pools).
     */
    public const POOL = 'cache.phem.images';

    public function __construct(
        private readonly ?AssetMapperInterface $mapper = null,
        private readonly CacheItemPoolInterface $pool = new ArrayAdapter(),
        private readonly ?Packages $packages = null,
    ) {
    }

    /**
     * The image of the logical path, or null when AssetMapper does not have it.
     */
    public function find(string $path): ?ImageAsset
    {
        $public = $this->mapper?->getPublicPath($path);
        if (null === $public) {
            return null;
        }

        $item = $this->pool->getItem(hash('xxh128', $public));
        if (!$item->isHit()) {
            $source = $this->mapper->getAsset($path)?->sourcePath;
            $size = null !== $source ? ImageSize::of($source) : null;
            $this->pool->save($item->set(null !== $size ? [$size->width, $size->height] : null));
        }

        $size = $item->get();
        $url = $this->packages?->getUrl($path) ?? $public;

        return new ImageAsset($url, \is_array($size) && \is_int($size[0] ?? null) && \is_int($size[1] ?? null) ? new ImageSize($size[0], $size[1]) : null);
    }
}
