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

namespace Phem\Stream;

/**
 * Keeps the updates in memory, for the tests (`framework.test: true`).
 */
final class MemoryPublisher implements StreamPublisher
{
    /**
     * @var list<array{topics: list<string>, data: string, private: bool, time: float}>
     */
    private array $updates = [];

    public function publish(array $groups): void
    {
        foreach (array_merge(...$groups) as $update) {
            $this->updates[] = ['topics' => $update->topics, 'data' => $update->data, 'private' => $update->private, 'time' => microtime(true)];
        }
    }

    /**
     * The updates in their order, with the time when they were published (in seconds).
     *
     * @return list<array{topics: list<string>, data: string, private: bool, time: float}>
     */
    public function updates(): array
    {
        return $this->updates;
    }
}
