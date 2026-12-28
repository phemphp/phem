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

use Phem\State\TreeShape;

/**
 * Renders a component or a page for a ComponentTester, and runs its events.
 *
 * @internal
 */
interface Driver
{
    /**
     * The first render: a full HTML document, or the HTML of a component.
     */
    public function html(): string;

    /**
     * Whether html() is a full document (a page), not the HTML of a component.
     */
    public function isDocument(): bool;

    /**
     * Runs the event handlers of one event, as the `phem` Stimulus controller sends it.
     *
     * @param list<string>                                         $handlers the handler ids: none for a `phem:live` event or a refresh, more than one for a load of many boundaries
     * @param array<string, mixed>                                 $event    the DOM event (type, value, checked, key, form), and the files of the form (`files`)
     * @param array<string, mixed>                                 $bound    the bound fields that changed: "<fiber>.<property>" => value
     * @param list<string>                                         $stale    the components whose element a push changed (see Phem\Rendering\Tree::markStale())
     * @param array{feed: string, token: string}|null              $item     the item of a feed around the element of the event (see Phem\Feed)
     * @param list<array{feed: string, token: string, op: string}> $feeds    the items that pushes gave to the feeds of the page (see Phem\Stream\FeedPush)
     * @param list<string>                                         $missing  the components with no element in the page (see Phem\State\TreeShape::withMissing())
     * @param array{data: string, signature: string}|null          $call     the call of `$reply->then()` that the event runs (see EventResult::$calls)
     */
    public function dispatch(array $handlers, array $event, array $bound = [], array $stale = [], ?array $item = null, array $feeds = [], array $missing = [], ?array $call = null): EventResult;

    /**
     * The shape of the last render, as the browser keeps it.
     */
    public function shape(): TreeShape;

    /**
     * The #[State] properties of a component, as the browser keeps them.
     *
     * @param string|null $fiber the id of a fiber (its `data-phem-c`), or null for the root component
     *
     * @return array<string, mixed>
     */
    public function state(?string $fiber = null): array;

    /**
     * The URL that the browser shows, with the query of the #[Url] properties (see
     * Phem\State\UrlQuery): "/" and the query for a component.
     */
    public function url(): string;

    /**
     * The HTTP status of the last response: 200 for a component.
     */
    public function status(): int;

    /**
     * The URL of the last redirect response, if any.
     */
    public function redirect(): ?string;
}
