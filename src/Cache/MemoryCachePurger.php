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
 * Keeps the purges in memory, for the tests (`framework.test: true`).
 */
final class MemoryCachePurger implements CachePurger
{
    /**
     * @var list<list<string>>
     */
    private array $purges = [];

    public function purge(array $tags): void
    {
        $this->purges[] = $tags;
    }

    /**
     * The tags of each purge, in their order.
     *
     * @return list<list<string>>
     */
    public function purges(): array
    {
        return $this->purges;
    }

    /**
     * The tags of all the purges, once each.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return array_values(array_unique(array_merge(...$this->purges)));
    }

    public function reset(): void
    {
        $this->purges = [];
    }
}
