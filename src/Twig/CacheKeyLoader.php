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

namespace Phem\Twig;

use Phem\Manifest\Manifest;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Adds the manifest signature to the cache key of each template.
 */
final class CacheKeyLoader implements LoaderInterface
{
    /**
     * Change it when the compiled templates change: a Twig node, or a template that they use.
     */
    public const FORMAT = 2;

    public function __construct(
        private readonly LoaderInterface $loader,
        private readonly Manifest $manifest,
    ) {
    }

    public function getSourceContext(string $name): Source
    {
        return $this->loader->getSourceContext($name);
    }

    public function getCacheKey(string $name): string
    {
        return $this->loader->getCacheKey($name).':'.$this->manifest->twigSignature().':'.self::FORMAT;
    }

    public function isFresh(string $name, int $time): bool
    {
        return $this->loader->isFresh($name, $time);
    }

    public function exists(string $name): bool
    {
        return $this->loader->exists($name);
    }
}
