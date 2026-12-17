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

/**
 * The connection of the browser of a #[Streamed] event (see EventStreamOutput). The tests replace
 * it: their browser has no connection to close, and they read the output in their own buffer.
 */
interface StreamConnection
{
    /**
     * Sends the output of a frame to the browser now.
     */
    public function flush(): void;

    /**
     * Whether the browser still reads the stream. Called after each chunk is flushed: a server
     * sees a closed connection only when it writes.
     */
    public function isOpen(): bool;
}
