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
 * Shows toast messages after the response of an event: it sends a `phem:toast` browser event (see
 * Phem\BrowserEventDispatcher), and the `phem-toast` controller shows it. A handler calls
 * `$reply->toast()`. A component or a service that the handler calls gets this class with
 * autowiring: `$this->toasts->error('The schedule starts before it ends.')`. After a redirect,
 * the next page shows the toasts.
 */
final class Toasts
{
    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher,
    ) {
    }

    /**
     * @param ToastType|null             $type     a type, or null for a toast with no type
     * @param int|null                   $duration the time on the screen in ms (up to
     *                                             Toast::MAX_DURATION), `0` to keep the toast until
     *                                             its close button, or null for the `duration`
     *                                             value of the controller
     * @param string|null                $title    a short title above the message
     * @param string|null                $id       a toast with the id of a toast on the screen
     *                                             updates it
     * @param string|null                $action   the label of an action button: a click on it
     *                                             calls the `onCall` handler around the
     *                                             `phem-toast` element
     * @param array<string, scalar|null> $data     the fields of the `[data-phem-toast-data]` parts
     *                                             of the template, and the data of the action
     * @param string|null                $anchor   the `id` of an element: the toast shows next to it
     * @param string|null                $viewport the `name` of the `phem-toast` element that shows
     *                                             the toast, or null for the element with no name
     *
     * @throws \InvalidArgumentException for an empty message, an empty title (id, action, anchor,
     *                                   viewport), data that is not a map of scalars, or a
     *                                   duration out of range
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
    ): void {
        $this->dispatcher->dispatch('toast', Toast::create($message, $type, $duration, $title, $id, $action, $data, $anchor, $viewport)->detail());
    }

    public function info(string $message, ?int $duration = null, ?string $title = null): void
    {
        $this->show($message, ToastType::Info, $duration, $title);
    }

    public function success(string $message, ?int $duration = null, ?string $title = null): void
    {
        $this->show($message, ToastType::Success, $duration, $title);
    }

    public function warning(string $message, ?int $duration = null, ?string $title = null): void
    {
        $this->show($message, ToastType::Warning, $duration, $title);
    }

    public function error(string $message, ?int $duration = null, ?string $title = null): void
    {
        $this->show($message, ToastType::Error, $duration, $title);
    }
}
