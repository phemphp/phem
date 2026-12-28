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

use Symfony\Contracts\Service\ResetInterface;

/**
 * The token of the refreshes and the toasts of an event (see Streams): each refresh that an event
 * request sends has it. The browser that sent the event does not render again the fibers that the
 * event rendered, and does not show a toast with the token (see PageToasts).
 */
final class SenderToken implements ResetInterface
{
    private bool $event = false;
    private bool $refresh = false;
    private ?string $token = null;
    private bool $refreshed = false;
    private bool $async = false;

    /**
     * The handlers of an event of a browser run: their refreshes get the token.
     *
     * @param bool        $refresh the event has no handler: the browser renders again after a push
     * @param string|null $async   the token that the browser made for an event with an #[Async]
     *                             handler: the page gets the pushes while the handler runs, before
     *                             the answer, so it knows the token before too
     */
    public function startEvent(bool $refresh = false, ?string $async = null): void
    {
        $this->event = true;
        $this->refresh = $refresh;
        $this->async = null !== $async;
        $this->token = $async;
    }

    /**
     * The handlers of the event ended: issued() keeps the token for the answer of the event.
     */
    public function endEvent(): void
    {
        $this->event = false;
        $this->refresh = false;
    }

    /**
     * Whether an event with no handler runs: the render of a push refresh. A write in it must not
     * refresh the other browsers (see Phem\Doctrine\EntityBroadcastListener).
     */
    public function isRefresh(): bool
    {
        return $this->event && $this->refresh;
    }

    /**
     * The token for a refresh: in an event, a new one at the first call. Else null. Null also for
     * an #[Async] handler: its answer renders nothing, so its browser needs the refresh too.
     */
    public function forRefresh(): ?string
    {
        $this->refreshed = $this->refreshed || $this->event;

        return $this->async ? null : $this->forToast();
    }

    /**
     * The token for a toast that the browser of the event does not show: the token of a refresh,
     * but the event has no refresh because of it. Else null.
     */
    public function forToast(): ?string
    {
        return $this->event ? $this->token ??= bin2hex(random_bytes(12)) : null;
    }

    /**
     * Whether a refresh has the token (see forRefresh()): the hub refreshes the other tabs of the
     * browser.
     */
    public function refreshes(): bool
    {
        return $this->refreshed;
    }

    /**
     * The token of this event, or null when no refresh and no toast has it. A token does not mean
     * a refresh: see refreshes().
     */
    public function issued(): ?string
    {
        return $this->token;
    }

    public function reset(): void
    {
        $this->event = false;
        $this->refresh = false;
        $this->token = null;
        $this->refreshed = false;
        $this->async = false;
    }
}
