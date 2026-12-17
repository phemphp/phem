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

namespace Phem\Rendering;

use Phem\StreamClosed;

/**
 * Where the chunks of a `#[Streamed]` handler go: the response of the event (see
 * Phem\Http\EventStreamOutput), or the chunks of a test.
 *
 * @internal
 */
interface StreamOutput
{
    /**
     * Sends the chunk to the browser now.
     *
     * @throws StreamClosed when the browser closed the stream
     */
    public function send(StreamChunk $chunk): void;
}
