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

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\MappedAsset;

/**
 * The assets of a test, by logical path: their public path has the digest of the source path.
 */
final class ImageMapper implements AssetMapperInterface
{
    public int $reads = 0;

    /**
     * @param array<string, string> $files the source paths, by logical path
     */
    public function __construct(
        private readonly array $files,
    ) {
    }

    public function getAsset(string $logicalPath): ?MappedAsset
    {
        if (!isset($this->files[$logicalPath])) {
            return null;
        }

        ++$this->reads;

        return new MappedAsset($logicalPath, $this->files[$logicalPath], publicPath: $this->getPublicPath($logicalPath));
    }

    public function allAssets(): iterable
    {
        return [];
    }

    public function getAssetFromSourcePath(string $sourcePath): ?MappedAsset
    {
        return null;
    }

    public function getPublicPath(string $logicalPath): ?string
    {
        if (!isset($this->files[$logicalPath])) {
            return null;
        }

        return '/assets/'.$logicalPath.'-'.md5($this->files[$logicalPath]).'.'.pathinfo($logicalPath, \PATHINFO_EXTENSION);
    }
}
