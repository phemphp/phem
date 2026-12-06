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

namespace Phem\Http;

use Psr\Cache\CacheItemPoolInterface;

/**
 * The early hints of each page route: the hints (see PreloadLinks) that the renders of the
 * route share. The next request to the route sends them in a `103 Early Hints` before the page
 * renders (see Phem\EventListener\EarlyHintsListener).
 *
 * The 103 goes to all the URLs of the route, so a hint that comes from the route values of one
 * URL must not go in it. On a route with route values, the hints start with the hints that two
 * renders of different URLs share, and each next render keeps only the hints that it has too.
 * So no render adds a hint, and the cache has one item for each route. A new hint comes when the
 * item expires.
 */
final class EarlyHints
{
    /**
     * The id of the cache pool (framework.cache.pools).
     */
    public const POOL = 'cache.phem.early_hints';

    public function __construct(
        private readonly CacheItemPoolInterface $pool,
    ) {
    }

    /**
     * The `Link` header of the hints that the renders of the route share, or null.
     */
    public function find(string $route): ?string
    {
        $item = $this->item($route);

        return null !== $item && null === $item['first'] ? PreloadLinks::header($item['hints']) : null;
    }

    /**
     * Adds a render of the route to its hints.
     *
     * @param string|null  $url   a key of the URL of the render (the same for the same route
     *                            values), or null for a route with no route values
     * @param list<string> $hints the hints of the render (see PreloadLinks::values())
     */
    public function add(string $route, ?string $url, array $hints): void
    {
        $item = $this->item($route);

        // A route with no route values: each render has the same hints.
        if (null === $url) {
            $new = ['first' => null, 'hints' => $hints];
        } elseif (null === $item) {
            // The first URL: its hints wait for the render of another URL.
            $new = ['first' => $url, 'hints' => $hints];
        } else {
            // Another URL ends the wait, and each render keeps only the hints that it has too.
            $first = null !== $item['first'] && $item['first'] === $url ? $url : null;
            $new = ['first' => $first, 'hints' => array_values(array_intersect($item['hints'], $hints))];
        }

        if ($new === $item) {
            return;
        }

        $this->pool->save($this->pool->getItem($this->key($route))->set($new));
    }

    /**
     * @return array{first: string|null, hints: list<string>}|null
     */
    private function item(string $route): ?array
    {
        $item = $this->pool->getItem($this->key($route))->get();
        if (!\is_array($item) || !\array_key_exists('first', $item) || !\is_array($item['hints'] ?? null)) {
            return null;
        }

        return [
            'first' => \is_string($item['first']) ? $item['first'] : null,
            'hints' => array_values(array_filter($item['hints'], \is_string(...))),
        ];
    }

    /**
     * A hash, so the key has only the characters that PSR-6 accepts.
     */
    private function key(string $route): string
    {
        return hash('xxh128', $route);
    }
}
