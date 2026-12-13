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

use Phem\Toast;
use Phem\ToastType;

/**
 * The toasts of a push, in the `phem-toast` element of each browser of the topic (see
 * PageStreams::$toast): `$streams->toPage(BoardPage::class)->toast->success('Ana moved PHEM-12',
 * title: 'Board')`. The methods are the methods of Phem\Toasts, with `$toSender`. Each method
 * returns the streams, for the next stream.
 *
 * The toast shows after the refreshes of the same request, also on other topics. The streams of
 * Streams::toComponent() show it only in the pages with an instance of the component (of its key)
 * after these refreshes. The browser that sent the event of the request does not show it: it gets
 * its own reply. With `$toSender`, it shows it too. The same toast goes to all the viewers: do not
 * push data for one user only.
 */
final class PageToasts
{
    /**
     * @internal PageStreams builds it
     */
    public function __construct(
        private readonly Streams $streams,
        private readonly PageStreams $page,
    ) {
    }

    /**
     * @param ToastType|null             $type     a type, or null for a toast with no type
     * @param int|null                   $duration the time on the screen in ms, `0` to keep the
     *                                             toast until its close button, or null for the
     *                                             `duration` value of the controller
     * @param string|null                $title    a short title above the message
     * @param string|null                $id       a toast with the id of a toast on the screen
     *                                             updates it
     * @param string|null                $action   the label of an action button, for the `onCall`
     *                                             handler around the toasts of the page
     * @param array<string, scalar|null> $data     the fields of the toast, and the data of its action
     * @param string|null                $anchor   the `id` of an element of the page: the toast
     *                                             shows next to it
     * @param string|null                $viewport the `name` of the `phem-toast` element that
     *                                             shows the toast
     * @param bool                       $toSender the browser that sent the event shows it too
     *
     * @throws \InvalidArgumentException for an empty message, an empty title (id, action, anchor,
     *                                   viewport), data that is not a map of scalars, a duration
     *                                   out of range, or a toast that JSON cannot encode
     */
    public function show(
        string $message,
        ?ToastType $type = null,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): PageStreams {
        $toast = Toast::create($message, $type, $duration, $title, $id, $action, $data, $anchor, $viewport);
        $targets = null !== $this->page->key ? BroadcastKeys::selector($this->page->key) : null;

        $this->streams->toast($this->page->topic, $targets, $toast, $toSender);

        return $this->page;
    }

    /**
     * A toast of the type info. The options are the options of show().
     *
     * @param array<string, scalar|null> $data
     *
     * @throws \InvalidArgumentException (see show())
     */
    public function info(
        string $message,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): PageStreams {
        return $this->show($message, ToastType::Info, $duration, $title, $id, $action, $data, $anchor, $viewport, $toSender);
    }

    /**
     * A toast of the type success. The options are the options of show().
     *
     * @param array<string, scalar|null> $data
     *
     * @throws \InvalidArgumentException (see show())
     */
    public function success(
        string $message,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): PageStreams {
        return $this->show($message, ToastType::Success, $duration, $title, $id, $action, $data, $anchor, $viewport, $toSender);
    }

    /**
     * A toast of the type warning. The options are the options of show().
     *
     * @param array<string, scalar|null> $data
     *
     * @throws \InvalidArgumentException (see show())
     */
    public function warning(
        string $message,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): PageStreams {
        return $this->show($message, ToastType::Warning, $duration, $title, $id, $action, $data, $anchor, $viewport, $toSender);
    }

    /**
     * A toast of the type error. The options are the options of show().
     *
     * @param array<string, scalar|null> $data
     *
     * @throws \InvalidArgumentException (see show())
     */
    public function error(
        string $message,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): PageStreams {
        return $this->show($message, ToastType::Error, $duration, $title, $id, $action, $data, $anchor, $viewport, $toSender);
    }
}
