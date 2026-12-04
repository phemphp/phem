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
    private readonly Toasts $toasts;
    private readonly Announcements $announcements;
    private bool $refresh = false;
    private bool $clearFiles = false;

    /**
     * @param BrowserEventDispatcher $dispatcher sends the browser events with the response
     * @param BrowserHistory         $history    clears the history of the browser with the response
     */
    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher,
        private readonly BrowserHistory $history = new BrowserHistory(),
    ) {
        $this->toasts = new Toasts($dispatcher);
        $this->announcements = new Announcements($dispatcher);
    }

    /**
     * Shows a toast message after the morph (see Phem\Toasts):
     * `$reply->toast('No stock', ToastType::Error)`.
     *
     * @param ToastType|null             $type     a type, or null for a toast with no type
     * @param int|null                   $duration the time on the screen in ms, `0` to keep the
     *                                             toast until its close button, or null for the
     *                                             `duration` value of the controller
     * @param string|null                $title    a short title above the message
     * @param string|null                $id       a toast with the id of a toast on the screen
     *                                             updates it
     * @param string|null                $action   the label of an action button, for the `onCall`
     *                                             handler around the toasts
     * @param array<string, scalar|null> $data     the fields of the toast, and the data of its action
     * @param string|null                $anchor   the `id` of an element: the toast shows next to it
     * @param string|null                $viewport the `name` of the `phem-toast` element that
     *                                             shows the toast
     *
     * @throws \InvalidArgumentException for an empty message, an empty title (id, action, anchor,
     *                                   viewport), data that is not a map of scalars, or a
     *                                   duration out of range
     */
    public function toast(
        string $message,
        ?ToastType $type = null,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
    ): void {
        $this->toasts->show($message, $type, $duration, $title, $id, $action, $data, $anchor, $viewport);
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
     */
    public function clearHistory(): void
    {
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
