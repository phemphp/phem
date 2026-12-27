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
 * Turbo Streams for the subscribers of topics (see StreamPublisher).
 */
final class StreamUpdate
{
    /**
     * @param list<string> $topics
     * @param string       $data    the Turbo Streams
     * @param bool         $private whether only the subscribers with a token for a topic get it
     */
    public function __construct(
        public readonly array $topics,
        public readonly string $data,
        public readonly bool $private = false,
    ) {
    }
}
