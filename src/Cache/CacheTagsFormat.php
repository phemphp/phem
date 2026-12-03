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
 * A purger that reads the cache tags of a response in one format: a header and a separator.
 * The container build fails when the `phem.cache.tags_header` or `phem.cache.tags_separator`
 * option does not match it (see Phem\DependencyInjection\CachePass).
 */
interface CacheTagsFormat
{
    /**
     * The header of the cache tags (`Surrogate-Key`). The case is not significant.
     */
    public static function tagsHeader(): string;

    /**
     * The separators of the cache tags that the cache reads.
     *
     * @return non-empty-list<string>
     */
    public static function tagsSeparators(): array;
}
