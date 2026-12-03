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

use Symfony\Contracts\Service\ResetInterface;

/**
 * The cache tags to purge at the end of the request, the command or the message (see
 * Phem\EventListener\CachePurgeFlushListener): one purge for all the flushes.
 */
final class CachePurge implements ResetInterface
{
    /**
     * @var array<string, true>
     */
    private array $tags = [];

    public function __construct(
        private readonly CachePurger $purger,
    ) {
    }

    /**
     * @param list<string> $tags
     */
    public function add(array $tags): void
    {
        foreach ($tags as $tag) {
            $this->tags[$tag] = true;
        }
    }

    /**
     * Purges the tags, once each, with one call of the purger.
     */
    public function flush(): void
    {
        if ([] === $this->tags) {
            return;
        }

        $tags = array_keys($this->tags);
        $this->tags = [];

        $this->purger->purge(array_map(strval(...), $tags));
    }

    public function reset(): void
    {
        $this->tags = [];
    }
}
