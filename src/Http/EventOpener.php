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

use Phem\Metadata\ComponentMetadata;
use Phem\Path\PathResolver;
use Phem\Rendering\Tree;
use Phem\State\PageState;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Restores the page of an event from its signed state: the state comes with the event or from the
 * cache of the server, and it must be for the URL of the request.
 */
final class EventOpener
{
    public function __construct(
        private readonly StateCodec $codec,
        private readonly StateCache $cache = new StateCache(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly PathResolver $paths = new PathResolver(),
        private readonly HeaderValues $headers = new HeaderValues(),
    ) {
    }

    /**
     * The opened event, or the answer of an event that cannot run: the browser sends its state, or
     * loads the page again.
     */
    public function open(Request $request, EventPayload $payload): OpenedEvent|JsonResponse
    {
        $json = $payload->state;
        if (null === $json) {
            if ($this->codec->isTooOld($payload->signature)) {
                return EventResponse::reload();
            }

            $json = $this->cache->find($payload->signature);
            if (null === $json) {
                // The browser sends the event again with its state. The handler did not run.
                return EventResponse::json(['state' => 'required'], 409);
            }
        }

        $page = (string) $request->attributes->get('_phem_page');
        $data = $this->codec->decode($json, $payload->signature, $page, $request);
        if (null === $data) {
            // The state is not valid any more: a new build or secret, too old, or another session.
            return EventResponse::reload();
        }

        // The route values of the page are in the signed state. The entities come from them again.
        $state = PageState::fromArray($data);
        if ($state->values !== array_intersect_key(RouteValues::fromRequest($request), $this->metadata->pathProps($page))) {
            // The state is for another URL of the page (`/items/3`, not `/items/4`, nor `/items/03`).
            return EventResponse::reload();
        }

        try {
            $props = $this->paths->resolve($page, $state->values);
        } catch (\UnexpectedValueException) {
            // An entity of the page is not there any more: the page shows a 404 response.
            return EventResponse::reload();
        }

        // The #[Header] props come from the request of the event, as in the first render.
        $props += $this->headers->resolve($page, $request);

        $tree = new Tree($page, $state->fibers, $props, $state->values, shape: $state->shape->withMissing($payload->missing), feedItems: $payload->feedItems(), listeners: $state->listeners);

        return new OpenedEvent($request, $payload, $page, $json, $state, $props, $tree);
    }
}
