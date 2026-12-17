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

use Phem\Rendering\StreamChunk;
use Phem\Rendering\StreamOutput;
use Phem\StreamClosed;

/**
 * Writes the frames of a #[Streamed] event to the response, in the format of server-sent events
 * (`text/event-stream`): a `chunk` frame for each chunk of a handler, then the `answer` frame, or
 * an `error` frame (see EventStream).
 */
final class EventStreamOutput implements StreamOutput
{
    private bool $closed = false;

    public function __construct(
        private readonly StreamConnection $connection = new SapiStreamConnection(),
    ) {
    }

    public function send(StreamChunk $chunk): void
    {
        if ($this->closed) {
            throw new StreamClosed();
        }

        $this->frame('chunk', $chunk->toArray());

        // The time limit of PHP counts the time with no chunk, not the time of the stream.
        $limit = (int) \ini_get('max_execution_time');
        if ($limit > 0) {
            set_time_limit($limit);
        }

        if (!$this->connection->isOpen()) {
            $this->closed = true;

            throw new StreamClosed();
        }
    }

    /**
     * Whether the browser closed the stream.
     */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Writes a frame and sends it now. The JSON has no line break, so it fits in one `data:` line.
     *
     * @param array<string, mixed> $data
     */
    public function frame(string $event, array $data): void
    {
        echo 'event: ', $event, "\ndata: ", json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION), "\n\n";
        $this->connection->flush();
    }
}
