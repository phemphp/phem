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

/**
 * The answer to an event: the components to morph, the changes of the feeds and the browser
 * events, a redirect, or a reload (409).
 *
 * @phpstan-type Call array{handler: string, data: string, signature: string, async?: int}
 *
 * @internal
 */
final class EventResult
{
    /**
     * @param list<array{0: string, 1: string}>        $updates    the fiber id and the new HTML of its element (see Phem\Rendering\Fiber::wrapped()), in the order of the morphs
     * @param list<array{name: string, detail: mixed}> $dispatched the browser events of the handler (see Phem\BrowserEventDispatcher)
     * @param string|null                              $sender     the token of the refreshes of the event (see Phem\Stream\SenderToken)
     * @param bool                                     $clearFiles whether the handler took the files of the form (see Phem\Reply::clearFiles())
     * @param list<string>                             $rendered   the ids of the fibers that the event rendered, with a sender
     * @param string                                   $streams    the Turbo Streams of the feeds, after the morphs (see Phem\Http\FeedStreams)
     * @param list<array<string, mixed>>               $chunks     the chunks of a #[Streamed] handler, before the answer (see Phem\Rendering\StreamChunk::toArray())
     * @param bool                                     $closed     whether the browser closed the stream: no answer (see Phem\StreamClosed)
     * @param list<Call>                               $calls      the calls of `$reply->then()`, as the browser gets them
     * @param bool                                     $unchanged  whether the page did not render (see unchanged())
     */
    private function __construct(
        public readonly array $updates = [],
        public readonly array $dispatched = [],
        public readonly ?string $sender = null,
        public readonly ?string $redirect = null,
        public readonly bool $reload = false,
        public readonly int $status = 200,
        public readonly bool $clearFiles = false,
        public readonly array $rendered = [],
        public readonly string $streams = '',
        public readonly array $chunks = [],
        public readonly bool $closed = false,
        public readonly array $calls = [],
        public readonly bool $unchanged = false,
    ) {
    }

    /**
     * The same result, after the chunks of a #[Streamed] handler.
     *
     * @param list<array<string, mixed>> $chunks
     */
    public function withChunks(array $chunks): self
    {
        return new self($this->updates, $this->dispatched, $this->sender, $this->redirect, $this->reload, $this->status, $this->clearFiles, $this->rendered, $this->streams, $chunks, $this->closed, $this->calls, $this->unchanged);
    }

    /**
     * The browser closed the stream of a #[Streamed] handler after these chunks: it got no answer.
     *
     * @param list<array<string, mixed>> $chunks
     */
    public static function closed(array $chunks): self
    {
        return new self(chunks: $chunks, closed: true);
    }

    /**
     * @param list<array{0: string, 1: string}>        $updates
     * @param list<array{name: string, detail: mixed}> $dispatched
     * @param list<string>                             $rendered
     * @param list<Call>                               $calls
     */
    public static function updates(array $updates, array $dispatched = [], ?string $sender = null, bool $clearFiles = false, array $rendered = [], string $streams = '', array $calls = []): self
    {
        return new self($updates, $dispatched, $sender, clearFiles: $clearFiles, rendered: $rendered, streams: $streams, calls: $calls);
    }

    /**
     * The answer of an #[Async] handler, or of a call whose component is not in the page any more:
     * the page keeps its state and its HTML.
     *
     * @param list<array{name: string, detail: mixed}> $dispatched
     * @param list<Call>                               $calls
     */
    public static function unchanged(array $dispatched = [], array $calls = []): self
    {
        return new self(dispatched: $dispatched, calls: $calls, unchanged: true);
    }

    /**
     * @param list<array{name: string, detail: mixed}> $dispatched the browser events that the next page shows
     * @param string|null                              $sender     the token of the toasts of the event (see Phem\Stream\SenderToken)
     */
    public static function redirect(string $url, array $dispatched = [], ?string $sender = null): self
    {
        return new self(dispatched: $dispatched, sender: $sender, redirect: $url);
    }

    public static function reload(): self
    {
        return new self(reload: true, status: 409);
    }

    /**
     * An error response that the test can assert (for example 403).
     */
    public static function error(int $status): self
    {
        return new self(status: $status);
    }
}
