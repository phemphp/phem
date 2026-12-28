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

namespace Phem\Http;

use Phem\BrowserEventDispatcher;
use Symfony\Component\HttpFoundation\Request;

/**
 * The browser events of the answer of an event.
 */
final class AnswerEvents
{
    public function __construct(
        private readonly BrowserEventDispatcher $dispatcher = new BrowserEventDispatcher(),
        private readonly ?FlashedEvents $flash = null,
    ) {
    }

    /**
     * The browser events of the handlers, then the toasts that they added to the flash bag with
     * `addFlash()`: they show now, and not on a later page (see FlashedEvents). Only an event of
     * the user takes them (see EventPayload::isByUser()): a refresh or a poll would take the toasts
     * that a page of another tab loads now.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    public function take(Request $request, bool $byUser): array
    {
        return [...$this->dispatcher->dispatched(), ...($byUser ? $this->flash?->take($request) ?? [] : [])];
    }

    /**
     * Keeps the toasts of the handlers in the flash bag, for a page with no Phem root. The other
     * events are dropped.
     */
    public function keepToasts(Request $request): void
    {
        $this->flash?->keep($request, array_values(array_filter($this->dispatcher->dispatched(), static fn (array $event): bool => 'toast' === $event['name'])));
    }
}
