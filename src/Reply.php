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

/**
 * The reply of an event handler: the toasts, the screen reader messages and the browser events
 * that go with the response, and what the browser does after the morph. The handler declares
 * `Reply $reply` at any position, alone or with the Event, or not at all. A handler that fails
 * sends no browser events. After a redirect, the next page shows them.
 */
final class Reply
{
    /**
     * Shows toast messages after the morph (see Phem\Toasts): `$reply->toast->error('No stock')`,
     * with a method for each type, or `$reply->toast->show('Saved')` for a toast with no type.
     */
    public readonly Toasts $toast;

    /**
     * The output of a `#[Streamed]` handler, sent while it runs (see Phem\ReplyStream):
     * `$reply->stream->append('answer', $token)`.
     */
    public readonly ReplyStream $stream;

    private readonly Announcements $announcements;
    private bool $refresh = false;
    private bool $clearFiles = false;

    /**
     * @param BrowserEventDispatcher $dispatcher sends the browser events with the response
     * @param BrowserHistory         $history    clears the history of the browser with the response
     * @param ReplyStream            $stream     the output of a #[Streamed] handler
     */
    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher,
        private readonly BrowserHistory $history = new BrowserHistory(),
        ReplyStream $stream = new ReplyStream(),
    ) {
        $this->stream = $stream;
        $this->toast = new Toasts($dispatcher);
        $this->announcements = new Announcements($dispatcher);
    }

    /**
     * Announces the message to screen readers after the morph, with no toast on the screen. Use
     * it for a change that a screen reader does not see, as the new number of results of a
     * search: `$reply->announce('3 results')`.
     *
     * @throws \InvalidArgumentException for an empty message
     */
    public function announce(string $message): void
    {
        $this->announcements->announce($message);
    }

    /**
     * Sends a browser event with the response: after the morph, the browser dispatches a
     * `CustomEvent` named `phem:<name>`, with the detail (see Phem\BrowserEventDispatcher).
     *
     * @param string $name   letters, digits and `_ - . :`, and not a name of the browser (`done`)
     * @param mixed  $detail a value that JSON can encode
     *
     * @throws \InvalidArgumentException for a name or a detail that is not valid
     */
    public function dispatch(string $name, mixed $detail = null): void
    {
        $this->dispatcher->dispatch($name, $detail);
    }

    /**
     * Renders the full page after the handler. By default, only the component of the handler,
     * the components whose state changed, and their children with new props render again. Call
     * it when the handler changes data that other components read.
     */
    public function refresh(): void
    {
        $this->refresh = true;
    }

    /**
     * Empties the file inputs that sent their files with the submit, in the browser, after the
     * morph. By default, the morph keeps the files of an input, and the next submit sends them
     * again. Call it when the handler took the files (for example, it stored them).
     */
    public function clearFiles(): void
    {
        $this->clearFiles = true;
    }

    /**
     * Tells all the tabs of the browser to drop the copies of the pages that they keep in memory,
     * so the Back button does not show them again (see Phem\BrowserHistory). Call it when the
     * user changes without a logout of the firewall: a deleted account, another team. It works
     * with a redirect too.
     *
     * @throws \LogicException in an event with a #[Streamed] handler: its response sent its headers already
     */
    public function clearHistory(): void
    {
        if ($this->stream->headersSent()) {
            throw new \LogicException('A handler of an event with a #[Streamed] handler cannot clear the history: the response sent its headers before the handlers ran. Clear it in another event.');
        }

        $this->history->clear();
    }

    /**
     * Whether the handler asked for a render of the full page (see refresh()).
     */
    public function refreshes(): bool
    {
        return $this->refresh;
    }

    /**
     * Whether the handler took the files of the form (see clearFiles()).
     */
    public function clearsFiles(): bool
    {
        return $this->clearFiles;
    }
}
