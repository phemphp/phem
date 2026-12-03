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

namespace Phem\Cache;

/**
 * Removes the responses with these tags from a shared HTTP cache (see Phem\Attribute\Cache): the
 * Souin cache of FrankenPHP by default (see SouinCachePurger), or a CDN. Set the service in the
 * `phem.cache.purger` option.
 */
interface CachePurger
{
    /**
     * A purge does not fail the work that changed the data: an implementation logs its errors.
     *
     * @param list<string> $tags the cache tags (the `phem.cache.tags_header` header of the responses)
     */
    public function purge(array $tags): void;
}
