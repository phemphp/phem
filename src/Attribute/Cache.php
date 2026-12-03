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

namespace Phem\Attribute;

use Phem\Metadata\EntitiesOn;

/**
 * A page (a class or a function) whose response a shared HTTP cache keeps: it gets
 * `Cache-Control: public, s-maxage=<maxAge>` and a header with its cache tags (see
 * Phem\EventListener\CachedPageListener). After a Doctrine flush that changes an entity of `on`,
 * Phem purges the tags of the pages that show it (see Phem\Cache\CachePurger).
 *
 * It is not the #[Cache] attribute of Symfony (Symfony\Component\HttpKernel\Attribute\Cache).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Cache
{
    /**
     * @param int                            $maxAge the seconds that the shared cache keeps the response (`s-maxage`)
     * @param string|array<array-key, mixed> $on     the entities that purge it: a class, a list of
     *                                               classes, or a map of a class to the fields that
     *                                               purge it (`[Order::class => ['status']]`)
     *
     * @throws \LogicException when the maximum age is not positive
     */
    public function __construct(
        public readonly int $maxAge,
        public readonly string|array $on = [],
    ) {
        if ($maxAge <= 0) {
            throw new \LogicException(\sprintf('The "maxAge" argument of #[Cache] is the seconds that the shared cache keeps the page: give a number over 0, not %d.', $maxAge));
        }
    }

    /**
     * The entities of `on`, with the fields that purge after an update (none: all the fields).
     *
     * @return array<string, list<string>>
     *
     * @throws \LogicException when `on` is not valid
     */
    public function entities(): array
    {
        return EntitiesOn::parse($this->on, 'Cache');
    }
}
