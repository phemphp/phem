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

use Phem\HotReload\HotRefresh;
use Phem\Rendering\EventOutcome;
use Phem\Rendering\Fiber;
use Phem\State\PersistedState;
use Phem\State\StateAccessor;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Phem\State\StateJson;
use Phem\State\StateSizeLimit;
use Phem\State\UrlQuery;
use Phem\Stream\SenderToken;

/**
 * Builds the answer of an event that rendered (see RedirectAnswer for an event that redirected).
 */
final class EventAnswer
{
    public function __construct(
        private readonly StateCodec $codec,
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly StateCache $cache = new StateCache(),
        private readonly StateSizeLimit $limit = new StateSizeLimit(),
        private readonly UrlQuery $url = new UrlQuery(),
        private readonly TurboStreams $streams = new TurboStreams(),
        private readonly FeedStreams $feeds = new FeedStreams(),
        private readonly AnswerEvents $events = new AnswerEvents(),
        private readonly SenderToken $sender = new SenderToken(),
        private readonly ?PersistedState $persisted = null,
    ) {
    }

    /**
     * The data of the answer: the morphs, the changes of the state and the browser events. The
     * morphs of each round of listeners follow the ones of the handlers, and the state is the one
     * of the last round (see Phem\Listener\ListenerRounds). A hot refresh also gets the document
     * around the root element.
     *
     * @return array<string, mixed>
     */
    public function data(OpenedEvent $event, EventOutcome $outcome, ?HotRefresh $hot = null): array
    {
        $last = $outcome->last($event->tree);
        [$next, $signature] = $this->codec->encode($this->state->snapshot($last, $event->state->subscribed)->toArray(), $event->page, $event->request);
        $this->limit->check($next, $last);

        // The next event can send only the signature (see StateCache).
        $this->cache->save($signature, $next);

        $query = $this->url->ofAll($outcome->trees($event->tree));
        // Only the entries of the state that changed: the browser has the state of this event.
        $changes = (object) StateJson::changes($event->json, $next);
        // The morphs go first: a feed stream can change an element of a morph (see FeedStreams).
        $streams = '';
        foreach ($outcome->trees($event->tree) as $round) {
            $streams .= $this->streams->updates($round, $event->tree->shape, $event->payload->changesFields()).$this->feeds->of($round);
        }

        $data = ['streams' => $streams, 'changes' => $changes, 'signature' => $signature, 'query' => ['values' => (object) $query['values'], 'push' => $query['push']], 'events' => $this->events->take($event->request, $event->payload->isByUser())];

        // The refreshes of this event skip the fibers that it rendered, in this browser, and its
        // toasts do not show (see Phem\Stream\PageToasts). With no refresh, there is no
        // `rendered`: the browser syncs its other tabs itself (see TabSync).
        if (null !== $token = $this->sender->issued()) {
            $data['sender'] = $token;

            if ($this->sender->refreshes()) {
                $rendered = [];
                foreach ($outcome->trees($event->tree) as $round) {
                    $rendered += array_fill_keys(array_map(static fn (Fiber $f): string => $f->id, $round->rendered()), true);
                }

                $data['rendered'] = array_keys($rendered);
            }
        }

        // The values of the persistent components, signed again: they get no older than the state
        // of the page (see PersistedState::renewed()).
        if ([] !== $renewed = $this->persisted?->renewed($event->request) ?? []) {
            $data['persist'] = $renewed;
        }

        if (null !== $hot) {
            // The document around the root element, when it changed (see HotDocument).
            $data += $hot->answer($outcome->html, $event->tree->rootToken(), $event->payload->document);
        }

        if ($outcome->clearFiles) {
            // The browser empties the file inputs that sent files (see Reply::clearFiles()).
            $data['clearFiles'] = true;
        }

        if ([] !== $outcome->warnings) {
            // The dev-mode check (see SkippedRenderCheck): the phem controller logs them.
            $data['warnings'] = $outcome->warnings;
        }

        return $data;
    }
}
