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
 * Announces messages to screen readers after the response of an event, with no toast on the
 * screen. A handler calls `$reply->announce()`. A component or a service that the handler calls
 * gets this class with autowiring. After a redirect, the next page announces the messages.
 */
final class Announcements
{
    /**
     * The name of the browser event.
     */
    public const EVENT = 'announce';

    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher,
    ) {
    }

    /**
     * @throws \InvalidArgumentException for an empty message
     */
    public function announce(string $message): void
    {
        if ('' === trim($message)) {
            throw new \InvalidArgumentException('The message of an announcement cannot be empty.');
        }

        $this->dispatcher->dispatch(self::EVENT, ['message' => $message]);
    }

    /**
     * The message of the detail of an `announce` event, or null for a detail that the browser
     * does not announce.
     */
    public static function messageOf(mixed $detail): ?string
    {
        $message = \is_array($detail) ? $detail['message'] ?? null : $detail;

        return \is_string($message) && '' !== trim($message) ? $message : null;
    }
}
