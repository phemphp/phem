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
 * Sends browser events with the response of an event: after the morph, the browser dispatches
 * a `CustomEvent` named `phem:<name>`, with the detail. A handler sends them with its reply (see
 * Phem\Reply). A handler that fails sends none. After a redirect (of a handler, or of the
 * `mount()` of a page), the next page dispatches them on its root element, one time.
 */
final class BrowserEventDispatcher
{
    /**
     * The names of the events that the browser uses itself.
     */
    private const RESERVED = ['call', 'before-queue', 'queue', 'send', 'receive', 'done', 'error', 'rate-limited', 'upload-progress', 'clear-files', 'chunk'];

    /**
     * @var list<array{name: string, detail: mixed}>
     */
    private array $dispatched = [];

    /**
     * @param string $name   letters, digits and `_ - . :`, and not a name of the browser (`done`)
     * @param mixed  $detail a value that JSON can encode
     *
     * @throws \InvalidArgumentException for a name or a detail that is not valid
     */
    public function dispatch(string $name, mixed $detail = null): void
    {
        if (1 !== preg_match('/\A[\w.:-]+\z/', $name)) {
            throw new \InvalidArgumentException(\sprintf('The name of a browser event has only letters, digits and "_-.:", "%s" given.', $name));
        }

        if (\in_array($name, self::RESERVED, true)) {
            throw new \InvalidArgumentException(\sprintf('The browser uses the "phem:%s" event itself: give the browser event another name.', $name));
        }

        try {
            json_encode($detail, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException(\sprintf('The detail of the browser event "%s" cannot be JSON: %s.', $name, $e->getMessage()), 0, $e);
        }

        $this->dispatched[] = ['name' => $name, 'detail' => $detail];
    }

    /**
     * The browser events of dispatch(), in their order.
     *
     * @return list<array{name: string, detail: mixed}>
     *
     * @internal
     */
    public function dispatched(): array
    {
        return $this->dispatched;
    }

    /**
     * Removes the browser events, before a handler runs and between two requests.
     *
     * @internal
     */
    public function reset(): void
    {
        $this->dispatched = [];
    }

    /**
     * Keeps only the first browser events: the ones of the handlers, before a round of listeners
     * (see Phem\Listener\ListenerRounds). 0 removes them all.
     *
     * @internal
     */
    public function truncate(int $count): void
    {
        $this->dispatched = \array_slice($this->dispatched, 0, $count);
    }
}
