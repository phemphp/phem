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

use Phem\Rendering\FeedItem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The JSON of an event (`POST <page URL>`), from the `phem` Stimulus controller (see EventBody).
 * The page comes from the route, not from the JSON.
 */
final class EventPayload
{
    /**
     * The maximum depth of the JSON body, as json_decode() counts it. The body from the browser
     * has a depth of 5, so a deeper body does not come from it.
     */
    public const MAX_DEPTH = 8;

    /**
     * The maximum number of stale fibers of an event.
     */
    public const MAX_STALE = 100;

    /**
     * The maximum number of handlers of a load event (the `<Suspense>` boundaries that load
     * together).
     */
    public const MAX_LOADS = 100;

    /**
     * The maximum length of the signed item of a feed (see Phem\Rendering\FeedItemToken).
     */
    public const MAX_ITEM = 1024;

    /**
     * The maximum number of items that pushes gave to the feeds of a page (see
     * Phem\Stream\FeedPush).
     */
    public const MAX_FEEDS = 100;

    /**
     * The types of the events that the browser sends with no action of the user: the load of a
     * <Suspense>, a poll, an element that becomes visible. The same list as BROWSER_EVENTS in
     * assets/src/phem_browser_events.js.
     */
    public const BROWSER_EVENTS = ['load', 'poll', 'visible'];

    /**
     * @param list<string>                                $handlers the handler ids: one, none, or the handlers of a load event
     * @param string|null                                 $state    the signed JSON of the page state, or null when the event sends only the signature
     * @param array<string, mixed>                        $event    the DOM event (type, value, checked, key, form, touched)
     * @param array<string, mixed>                        $bound    the values of the bound inputs that changed: "<fiber>.<property>" => value
     * @param list<string>                                $stale    the fibers whose element a push changed (see Phem\Rendering\Tree::markStale())
     * @param FeedItem|null                               $item     the item of a feed around the element of the event (see Phem\Feed)
     * @param list<FeedItem>                              $feeds    the items that pushes gave to the feeds of the page (see Phem\Stream\FeedPush)
     * @param bool                                        $hot      a hot refresh: a refresh after a build of `phemc watch` (see Phem\HotReload\HotRefresh)
     * @param string|null                                 $document the hash of the document of the page in the browser, for a hot refresh (see Phem\HotReload\HotDocument)
     * @param list<string>                                $missing  the fibers with no element in the page (see Phem\State\TreeShape::withMissing())
     * @param string|null                                 $async    the token of an event that the browser sent for an #[Async] handler (see Phem\Stream\SenderToken)
     * @param array{data: string, signature: string}|null $call     the signed call of Phem\Reply::then(), for its method in place of a handler of the markup
     * @param EndedLoad|null                              $load     the load whose boundaries join the state of the page
     */
    public function __construct(
        public readonly array $handlers,
        public readonly ?string $state,
        public readonly string $signature,
        public readonly array $event,
        public readonly array $bound = [],
        public readonly array $stale = [],
        public readonly ?FeedItem $item = null,
        public readonly array $feeds = [],
        public readonly bool $hot = false,
        public readonly ?string $document = null,
        public readonly array $missing = [],
        public readonly ?string $async = null,
        public readonly ?array $call = null,
        public readonly ?EndedLoad $load = null,
    ) {
    }

    /**
     * Whether the event loads `<Suspense>` boundaries.
     */
    public function isLoad(): bool
    {
        return 'load' === ($this->event['type'] ?? null);
    }

    /**
     * Whether the user started the event and it has a handler.
     */
    public function isByUser(): bool
    {
        return [] !== $this->handlers && self::startedByUser($this->event);
    }

    /**
     * Whether the user can have changed a form field with this event: each event of the user, but
     * not a click outside a form on an element that is not a checkbox or a radio.
     */
    public function changesFields(): bool
    {
        return $this->isByUser() && ('click' !== ($this->event['type'] ?? null) || null !== ($this->event['form'] ?? null) || null !== ($this->event['checked'] ?? null));
    }

    /**
     * Whether an action of the user started the event: not a refresh, and not an event of the
     * browser.
     *
     * @param array<string, mixed> $event
     */
    public static function startedByUser(array $event): bool
    {
        return true !== ($event['refresh'] ?? false) && !\in_array($event['type'] ?? null, self::BROWSER_EVENTS, true);
    }

    /**
     * @throws BadRequestHttpException when the body is not JSON, is too deep, or has no handler
     */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, self::MAX_DEPTH);
        if (!\is_array($data) || !\array_key_exists('handler', $data)) {
            throw new BadRequestHttpException('An event needs a handler.');
        }

        $event = \is_array($data['event'] ?? null) ? $data['event'] : [];

        return new self(
            self::handlers($data['handler'], \is_array($data['bound'] ?? null), $event),
            \is_string($data['state'] ?? null) ? $data['state'] : null,
            (string) ($data['signature'] ?? ''),
            $event,
            \is_array($data['bound'] ?? null) ? $data['bound'] : [],
            self::stale($data['stale'] ?? null),
            self::item($data['item'] ?? null),
            self::feeds($data['feeds'] ?? null),
            true === ($event['hot'] ?? null) && true === ($event['refresh'] ?? null),
            \is_string($event['document'] ?? null) && 1 === preg_match('/\A[0-9a-f]{32}\z/', $event['document']) ? $event['document'] : null,
            self::fibers($data['missing'] ?? null),
            \is_string($data['async'] ?? null) && 1 === preg_match('/\A[0-9a-f]{24}\z/', $data['async']) ? $data['async'] : null,
            self::call($data['call'] ?? null),
            EndedLoad::fromPayload($data['load'] ?? null),
        );
    }

    /**
     * @return array{data: string, signature: string}|null
     *
     * @throws BadRequestHttpException when the value does not come from the browser
     */
    private static function call(mixed $call): ?array
    {
        if (null === $call) {
            return null;
        }

        if (!\is_array($call) || !\is_string($call['data'] ?? null) || !\is_string($call['signature'] ?? null)) {
            throw new BadRequestHttpException('A call has its data and its signature.');
        }

        return ['data' => $call['data'], 'signature' => $call['signature']];
    }

    /**
     * The items of the event and of the pushes, for the tree (see Phem\Rendering\Tree).
     *
     * @return list<FeedItem>
     */
    public function feedItems(): array
    {
        return null !== $this->item ? [$this->item, ...$this->feeds] : $this->feeds;
    }

    /**
     * The item of a feed of the `item` value: the id of the feed element and the signed item (see
     * Phem\Rendering\FeedItemToken), or null.
     *
     * @throws BadRequestHttpException when the value does not come from the browser
     */
    private static function item(mixed $item, bool $push = false): ?FeedItem
    {
        if (null === $item && !$push) {
            return null;
        }

        $feed = \is_array($item) ? ($item['feed'] ?? null) : null;
        $token = \is_array($item) ? ($item['token'] ?? null) : null;
        $operation = $push && \is_array($item) ? ($item['op'] ?? null) : null;
        if (!\is_string($feed) || !\is_string($token) || \strlen($token) > self::MAX_ITEM || ($push && !\in_array($operation, ['append', 'prepend', 'update'], true))) {
            throw new BadRequestHttpException('An item of a feed has the id of its feed and its signed item, and an item of a push has its change.');
        }

        /* @var 'append'|'prepend'|'update'|null $operation */
        return FeedItem::of($feed, $token, $operation) ?? throw new BadRequestHttpException('An item of a feed has the id of its feed and its signed item.');
    }

    /**
     * The items of the `feeds` list, at most MAX_FEEDS.
     *
     * @return list<FeedItem>
     */
    private static function feeds(mixed $feeds): array
    {
        if (null === $feeds) {
            return [];
        }

        if (!\is_array($feeds) || !array_is_list($feeds) || \count($feeds) > self::MAX_FEEDS) {
            throw new BadRequestHttpException(\sprintf('An event has a list of %d items of feeds at most.', self::MAX_FEEDS));
        }

        return array_map(static fn (mixed $item): FeedItem => self::item($item, true) ?? throw new BadRequestHttpException('An item of a feed is not valid.'), $feeds);
    }

    /**
     * The handler ids of the `handler` value: a string, null for an event with only the bound
     * values or a refresh, or a list for a `load` event.
     *
     * @param array<string, mixed> $event
     *
     * @return list<string>
     */
    private static function handlers(mixed $handler, bool $bound, array $event): array
    {
        if (\is_string($handler)) {
            return [$handler];
        }

        if (null === $handler && $bound) {
            return [];
        }

        if (!\is_array($handler) || [] === $handler || !array_is_list($handler) || 'load' !== ($event['type'] ?? null)) {
            throw new BadRequestHttpException('An event needs a handler. Only a load event has a list of handlers.');
        }

        if (\count($handler) > self::MAX_LOADS) {
            throw new BadRequestHttpException(\sprintf('A load event has %d handlers at most.', self::MAX_LOADS));
        }

        $ids = [];
        foreach ($handler as $id) {
            if (!\is_string($id)) {
                throw new BadRequestHttpException('The handlers of a load event are strings.');
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * The fiber ids of the `stale` list, at most MAX_STALE.
     *
     * @return list<string>
     */
    private static function stale(mixed $stale): array
    {
        if (\is_array($stale) && \count($stale) > self::MAX_STALE) {
            throw new BadRequestHttpException(\sprintf('An event has %d stale components at most.', self::MAX_STALE));
        }

        return self::fibers($stale);
    }

    /**
     * The fiber ids of a list. A value that is not a fiber id is ignored.
     *
     * @return list<string>
     */
    private static function fibers(mixed $ids): array
    {
        if (!\is_array($ids)) {
            return [];
        }

        return array_values(array_filter($ids, static fn (mixed $id): bool => \is_string($id) && 1 === preg_match('/\Aphem[0-9a-f]{12}\z/', $id)));
    }
}
