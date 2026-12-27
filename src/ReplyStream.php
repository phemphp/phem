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

namespace Phem;

use Phem\Dom\Attributes;
use Phem\Rendering\StreamChunk;
use Phem\Rendering\StreamOutput;

/**
 * The output of a `#[Streamed]` handler (`$reply->stream`): text or markup that goes to the
 * browser while the handler runs. A chunk goes to the `phem:stream="<target>"` element of the
 * component of the handler. The answer of the event morphs the page at the end, as for any other
 * event: the element then shows its server render again, so keep the final content in the state
 * or in the database.
 */
final class ReplyStream
{
    private bool $sent = false;

    /**
     * @param StreamOutput|null             $output        where the chunks go, or null for a handler without #[Streamed]
     * @param string                        $fiber         the id of the component of the handler
     * @param (\Closure(Node): string)|null $render        renders markup outside the page (see Phem\Rendering\Renderer::detached())
     * @param string                        $handler       the name of the handler, for the messages
     * @param bool                          $streamedEvent whether another handler of the event streams: the response sent its headers before the handlers
     */
    public function __construct(
        private readonly ?StreamOutput $output = null,
        private readonly string $fiber = '',
        private readonly ?\Closure $render = null,
        private readonly string $handler = 'the handler',
        private readonly bool $streamedEvent = false,
    ) {
    }

    /**
     * Sends the content now, to the end of the `phem:stream="<target>"` element. A string is
     * text (the browser escapes it); a Node is markup: `$reply->stream->append('log', <li>{{ row }}</li>)`.
     *
     * @throws StreamClosed    when the browser closed the stream
     * @throws \LogicException in a handler without #[Streamed]
     */
    public function append(string $target, string|Node $content): void
    {
        $this->send($target, $content, false);
    }

    /**
     * Sends the content now, in the place of the content of the `phem:stream="<target>"` element:
     * `$reply->stream->replace('progress', '40 of 120 rows')`.
     *
     * @throws StreamClosed    when the browser closed the stream
     * @throws \LogicException in a handler without #[Streamed]
     */
    public function replace(string $target, string|Node $content): void
    {
        $this->send($target, $content, true);
    }

    /**
     * Whether the response of the event sent its headers before the handler ran: the handler, or
     * another handler of the event, has #[Streamed].
     *
     * @internal
     */
    public function headersSent(): bool
    {
        return null !== $this->output || $this->streamedEvent;
    }

    /**
     * The id of the component whose `phem:stream` elements got a chunk, or null when the handler
     * sent none.
     *
     * @internal
     */
    public function changedFiber(): ?string
    {
        return $this->sent ? $this->fiber : null;
    }

    private function send(string $target, string|Node $content, bool $replace): void
    {
        if (null === $this->output) {
            throw new \LogicException(\sprintf('Add #[Streamed] to %s to stream its output with $reply->stream.', $this->handler));
        }

        if (!Attributes::isStreamName($target)) {
            throw new \InvalidArgumentException(\sprintf('The target of a stream is the name of a `phem:stream` element: letters, digits, "_" and "-", starting with a letter, "%s" given.', $target));
        }

        $html = $content instanceof Node;
        if ($html) {
            $render = $this->render ?? throw new \LogicException('A stream with no renderer cannot send markup.');
            $content = $render($content);
        }

        // Before the send: a closed stream throws after the chunk went to the browser.
        $this->sent = true;
        $this->output->send(new StreamChunk($this->fiber, $target, $content, $html, $replace));
    }
}
