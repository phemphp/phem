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

namespace Phem\Test\Internal;

use Phem\Http\SapiStreamConnection;
use Phem\Http\StreamConnection;
use Phem\Rendering\StreamChunk;
use Phem\Rendering\StreamOutput;
use Phem\StreamClosed;

/**
 * The connection of the browser of a test: it closes after a number of chunks, as a click on a
 * `phem:cancel` element (see ComponentTester::closeStreamAfter()). For `mount()`, it is also the
 * output of the chunks.
 *
 * A test that drives the kernel in its own process (the CLI) has no connection: the output stays
 * in the buffer of the test. An application of the test environment that a web server runs (a
 * browser test) uses the connection of the server, as in production.
 *
 * @internal
 */
final class TestStreamConnection implements StreamConnection, StreamOutput
{
    private ?int $limit = null;
    private int $sent = 0;

    /**
     * @var list<StreamChunk>
     */
    private array $chunks = [];

    /**
     * @param StreamConnection $server    the connection of the web server
     * @param bool             $inProcess whether the test drives the kernel in its own process
     */
    public function __construct(
        private readonly StreamConnection $server = new SapiStreamConnection(),
        private readonly bool $inProcess = \PHP_SAPI === 'cli',
    ) {
    }

    /**
     * The next streamed event closes after this number of chunks, or null for no close.
     */
    public function closeAfter(?int $chunks): void
    {
        $this->limit = $chunks;
        $this->sent = 0;
    }

    /**
     * Counts the frame. In a test, the output stays in the buffer of the test (see
     * StreamedContent): a flush would send it past it.
     */
    public function flush(): void
    {
        ++$this->sent;

        if (!$this->inProcess) {
            $this->server->flush();
        }
    }

    public function isOpen(): bool
    {
        if (null !== $this->limit) {
            return $this->sent < $this->limit;
        }

        return $this->inProcess || $this->server->isOpen();
    }

    public function send(StreamChunk $chunk): void
    {
        if ($this->isClosed()) {
            throw new StreamClosed();
        }

        $this->chunks[] = $chunk;
        ++$this->sent;

        if (!$this->isOpen()) {
            throw new StreamClosed();
        }
    }

    /**
     * Whether the stream closed: the last event sent the number of chunks of closeAfter().
     */
    public function isClosed(): bool
    {
        return null !== $this->limit && $this->sent >= $this->limit;
    }

    /**
     * The chunks that send() got since the last closeAfter() or takeChunks().
     *
     * @return list<StreamChunk>
     */
    public function takeChunks(): array
    {
        $chunks = $this->chunks;
        $this->chunks = [];

        return $chunks;
    }
}
