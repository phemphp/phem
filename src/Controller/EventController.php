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

namespace Phem\Controller;

use Phem\Async\ThenCall;
use Phem\Async\TimeLimit;
use Phem\BrowserEventDispatcher;
use Phem\Dom\UrlScheme;
use Phem\Event;
use Phem\HotReload\HotRefresh;
use Phem\Http\EndedLoad;
use Phem\Http\EventBody;
use Phem\Http\EventPayload;
use Phem\Http\EventRequest;
use Phem\Http\EventStream;
use Phem\Http\FeedStreams;
use Phem\Http\FileTree;
use Phem\Http\FlashedEvents;
use Phem\Http\HeaderValues;
use Phem\Http\RouteValues;
use Phem\Http\SameOrigin;
use Phem\Http\SessionRelease;
use Phem\Http\TurboStreams;
use Phem\Listener\HeardEvent;
use Phem\Metadata\ComponentMetadata;
use Phem\Path\PathResolver;
use Phem\Rendering\EventOutcome;
use Phem\Rendering\EventRenderer;
use Phem\Rendering\Fiber;
use Phem\Rendering\PathScope;
use Phem\Rendering\PreparedEvent;
use Phem\Rendering\StreamOutput;
use Phem\Rendering\Tree;
use Phem\Routing\PageMatcher;
use Phem\State\JoinedState;
use Phem\State\PageState;
use Phem\State\PersistedState;
use Phem\State\StateAccessor;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Phem\State\StateJson;
use Phem\State\StateSizeLimit;
use Phem\State\UrlQuery;
use Phem\Stream\SenderToken;
use Phem\Stream\Subscription;
use Phem\Upload\ResolvedUploads;
use Phem\Upload\UploadController;
use Phem\Upload\UploadResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * `POST <page URL>` with the `X-Phem-Event` header: runs an event handler of the page.
 * The events go to the URL of the page, so the access rules of the page apply to them too
 * (see PageLoader).
 */
final class EventController
{
    /**
     * The header of an event request.
     */
    public const HEADER = 'X-Phem-Event';

    /**
     * The start of the page name in the signature of a call (see Phem\Reply::then()): the state of
     * the page and a call are not valid for each other.
     */
    private const THEN = 'then:';

    /**
     * The statuses of a render that load the page again after a refresh.
     */
    private const GONE = [401, 403, 404, 410];

    /**
     * The headers of a redirect response that are not for the answer of the event.
     */
    private const REDIRECT_HEADERS = ['location', 'content-type', 'date'];

    /**
     * The types of the events that the browser starts itself: the same list as BROWSER_EVENTS in
     * assets/src/phem_controller.js.
     */
    private const BROWSER_EVENTS = ['load', 'poll', 'visible'];

    public function __construct(
        private readonly EventRenderer $events,
        private readonly StateCodec $codec,
        private readonly ?PageController $pages = null,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly PathResolver $paths = new PathResolver(),
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly TurboStreams $streams = new TurboStreams(),
        private readonly BrowserEventDispatcher $dispatcher = new BrowserEventDispatcher(),
        private readonly EventBody $body = new EventBody(),
        private readonly UrlQuery $url = new UrlQuery(),
        private readonly int $maxUploadSize = 8388608,
        private readonly StateCache $cache = new StateCache(),
        private readonly ?Subscription $subscription = null,
        private readonly SenderToken $sender = new SenderToken(),
        private readonly StateSizeLimit $limit = new StateSizeLimit(),
        private readonly FeedStreams $feeds = new FeedStreams(),
        private readonly ?UploadController $uploads = null,
        private readonly ?UploadResolver $resolver = null,
        private readonly ?PersistedState $persisted = null,
        private readonly HeaderValues $headers = new HeaderValues(),
        private readonly ?FlashedEvents $flash = null,
        private readonly ?PageMatcher $pageMatcher = null,
        private readonly EventStream $eventStream = new EventStream(),
        private readonly ?LoggerInterface $logger = null,
        private readonly ?HotRefresh $hot = null,
        private readonly SessionRelease $session = new SessionRelease(),
        private readonly TimeLimit $time = new TimeLimit(),
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // The upload of a file of an input with `data-phem-upload`, before its event.
        if (null !== $this->uploads && $request->headers->has(UploadController::HEADER)) {
            return ($this->uploads)($request);
        }

        if (!$request->headers->has(self::HEADER)) {
            return $this->notAnEvent($request);
        }

        if (!SameOrigin::check($request)) {
            throw new AccessDeniedHttpException('An event must come from the same origin.');
        }

        $multipart = EventBody::isMultipart($request);
        if ('json' !== $request->getContentTypeFormat() && !$multipart) {
            throw new UnsupportedMediaTypeHttpException('An event is JSON (Content-Type: application/json), or multipart/form-data with files.');
        }

        if ($multipart && [] === $request->request->all() && [] === $request->files->all()) {
            // PHP drops all the parts of a body larger than its post_max_size.
            throw new HttpException(413, 'An event with files is larger than the post_max_size option of PHP.');
        }

        $body = $this->body->json($request);
        if ($multipart && $this->filesAreTooLarge($request->files->all())) {
            throw new HttpException(413, \sprintf('The files of an event can have a maximum of %d bytes together (the phem.max_upload_size option).', $this->maxUploadSize));
        }

        $payload = EventPayload::fromJson($body);
        $json = $payload->state;
        if (null === $json) {
            if ($multipart) {
                // A miss would upload the files two times.
                throw new BadRequestHttpException('An event with files sends its state.');
            }

            if ($this->codec->isTooOld($payload->signature)) {
                return self::reload();
            }

            $json = $this->cache->find($payload->signature);
            if (null === $json) {
                // The browser sends the event again with its state. The handler did not run.
                return self::json(['state' => 'required'], 409);
            }
        }

        $page = (string) $request->attributes->get('_phem_page');
        $data = $this->codec->decode($json, $payload->signature, $page, $request);
        if (null === $data) {
            // The state is not valid any more: a new build or secret, too old, or another session.
            return self::reload();
        }

        // The route values of the page are in the signed state. The entities come from them again.
        $state = PageState::fromArray($data);
        if ($state->values !== array_intersect_key(RouteValues::fromRequest($request), $this->metadata->pathProps($page))) {
            // The state is for another URL of the page (`/items/3`, not `/items/4`, nor `/items/03`).
            return self::reload();
        }

        try {
            $props = $this->paths->resolve($page, $state->values);
        } catch (\UnexpectedValueException) {
            // An entity of the page is not there any more: the page shows a 404 response.
            return self::reload();
        }

        $call = null;
        if (null !== $payload->call) {
            $call = $this->callOf($payload->call, $page, $state, $request);
            if (null === $call) {
                return self::reload();
            }
        }

        $joined = null;
        if (null !== $payload->load) {
            $joined = $this->joined($payload, $payload->load, $state, $page, $request);
            if ($joined instanceof JsonResponse) {
                return $joined;
            }
        }

        // The #[Header] props come from the request of the event, as in the first render.
        $props += $this->headers->resolve($page, $request);

        // The first pass of a joined load renders on the state of the load (see LoadJoiner).
        $now = $joined->state ?? $state;
        $tree = new Tree($page, ($joined->load ?? $state)->fibers, $props, $state->values, shape: $now->shape->withMissing($payload->missing), feedItems: $payload->feedItems(), listeners: $now->listeners);

        // A hot refresh renders the full page with the code of now: only in debug mode.
        $hot = $payload->hot && [] === $payload->handlers ? $this->hot : null;
        $hot?->prepare();

        // After the checks of the state: a reload keeps the chunked uploads for the next try.
        $uploads = $multipart && null !== $this->resolver ? $this->resolver->resolve($request) : new ResolvedUploads($request->files->all());

        // The refreshes of the handlers get the token of the event (see SenderToken).
        $this->sender->startEvent([] === $payload->handlers, $payload->async);
        $end = function () use ($uploads): void {
            $this->sender->endEvent();
            $uploads->release();
        };

        $streams = false;
        try {
            $event = static fn (): Event => Event::fromArray($payload->event, $uploads->files);
            $eventRequest = EventRequest::of($request, $payload->event);
            $prepared = match (true) {
                null !== $joined => $this->events->join($tree, $joined, $this->dispatcher, $payload->stale),
                null !== $call => $this->events->prepareCall($tree, $call, $payload->bound, $this->dispatcher, $event, $payload->stale, $eventRequest),
                default => $this->events->prepare($tree, $payload->handlers, $payload->bound, $this->dispatcher, $event, $payload->stale, $eventRequest, null !== $hot),
            };
            $outcome = $prepared instanceof PreparedEvent ? $this->notStarted($payload, $prepared) : $prepared;
            if (null === $outcome && $prepared->streams()) {
                $response = $this->stream($request, $payload, $state, $page, $json, $props, $prepared, $end);
                // The stream ends the event (see Phem\Http\EventStream).
                $streams = true;

                return $response;
            }

            $outcome ??= $this->finish($request, $payload, $prepared);
        } catch (HttpExceptionInterface $e) {
            // A refresh of a page that this user cannot see now: the browser loads the page again.
            if ([] !== $payload->handlers || !\in_array($e->getStatusCode(), self::GONE, true)) {
                throw $e;
            }

            return self::reload();
        } finally {
            if (!$streams) {
                $end();
            }
        }

        if ($outcome->reload) {
            // The page changed since the browser rendered it (for example after a deploy). A hot
            // refresh tells the console of the browser why.
            $reason = null !== $hot ? $outcome->stale?->getMessage() : null;

            return null !== $reason ? self::json(['reload' => true, 'reason' => $reason], 409) : self::reload();
        }

        if (null !== $outcome->redirect) {
            return $this->redirect($request, $outcome->redirect, self::byUser($payload));
        }

        if ($outcome->dropped) {
            return self::json(['dropped' => true]);
        }

        if ($outcome->async) {
            $response = self::json($this->ofAsync($request, $payload, $state, $page, $outcome));
            $this->flash?->forget($request, $response);

            return $response;
        }

        // A new access token for the hub, before the old one expires (see Subscription).
        $this->subscription?->renew($page, $state->values, $request, $this->subscription->rendered($state->subscribed, ...$outcome->trees($tree)), $props);

        $data = $this->rendered($request, $payload, $tree, $state, $page, $json, $outcome, $hot);
        if (null !== $joined) {
            // The content of the other boundaries of the load does not go in the page.
            $data['joined'] = $joined->boundaries;
        }

        $response = self::json($data);
        $this->flash?->forget($request, $response);

        return $response;
    }

    /**
     * The outcome of a prepared event whose handlers do not run, or null when they do.
     */
    private function notStarted(EventPayload $payload, PreparedEvent $prepared): ?EventOutcome
    {
        // The element of the handler is disabled now: no handler runs, and the page stays.
        if (null !== $payload->async && [] === $prepared->closures) {
            return EventOutcome::async([]);
        }

        // The browser sends an #[Async] event out of the queue of the page. After a deploy that
        // adds or removes the attribute, it sends the event the wrong way.
        if ((null !== $payload->async) !== (null !== $prepared->async)) {
            return EventOutcome::reload();
        }

        return null;
    }

    /**
     * Runs the handlers of a prepared event. An #[Async] handler and a load run with the session
     * closed (see SessionRelease): the browser sends the other events of the page now.
     */
    private function finish(Request $request, EventPayload $payload, PreparedEvent $prepared): EventOutcome
    {
        $finish = fn (): EventOutcome => $this->events->finish($prepared);
        $async = $prepared->async;

        return match (true) {
            null !== $async => $this->session->during($request, fn (): EventOutcome => $this->time->during($async, $finish)),
            $payload->isLoad() => $this->session->during($request, $finish),
            default => $finish(),
        };
    }

    /**
     * The state of the page with the boundaries of a load that ended after other events changed the
     * page. The answer is `dropped` when the page does not have the boundaries any more, or when the
     * signature of the load is not valid now (the session is another one, after a login): a
     * boundary that still shows its fallback loads again then.
     */
    private function joined(EventPayload $payload, EndedLoad $load, PageState $state, string $page, Request $request): JoinedState|JsonResponse
    {
        $json = $load->state ?? $this->cache->find($load->signature);
        if (null === $json) {
            return self::json(['state' => 'required'], 409);
        }

        $data = $this->codec->decode($json, $load->signature, $page, $request);
        $loaded = null !== $data ? PageState::fromArray($data) : null;
        $joined = null !== $loaded && $loaded->values === $state->values
            ? JoinedState::of($state, $loaded, array_map(PathScope::fiberOf(...), $payload->handlers), $load->heard)
            : null;

        return $joined ?? self::json(['dropped' => true]);
    }

    /**
     * The answer of an event with an #[Async] handler: the calls of Phem\Reply::then(), and the
     * browser events. The page does not change, so there is no state and no signature.
     *
     * @return array<string, mixed>
     */
    private function ofAsync(Request $request, EventPayload $payload, PageState $state, string $page, EventOutcome $outcome): array
    {
        $data = ['calls' => $this->calls($outcome, $state, $page, $request), 'events' => $this->browserEvents($request, self::byUser($payload))];
        if ($this->sender->refreshes()) {
            // The hub refreshes this page and the other tabs: the answer rendered nothing.
            $data['rendered'] = [];
        }

        return $data;
    }

    /**
     * The calls of Phem\Reply::then(), signed for the page and its route values.
     *
     * @return list<array{handler: string, data: string, signature: string, async?: int}>
     */
    private function calls(EventOutcome $outcome, PageState $state, string $page, Request $request): array
    {
        $calls = [];
        foreach ($outcome->calls as $call) {
            [$data, $signature] = $this->codec->encode(['call' => $call->toArray(), 'path' => $state->values], self::THEN.$page, $request);
            $this->limit->checkCall($data, $call);
            $calls[] = ['handler' => $call->handler, 'data' => $data, 'signature' => $signature] + (null !== $call->timeout ? ['async' => $call->timeout] : []);
        }

        return $calls;
    }

    /**
     * The call that the browser sent back, or null when its signature is not valid any more, or
     * when it is for another URL of the page.
     *
     * @param array{data: string, signature: string} $call
     */
    private function callOf(array $call, string $page, PageState $state, Request $request): ?ThenCall
    {
        $data = $this->codec->decode($call['data'], $call['signature'], self::THEN.$page, $request);
        if (null === $data || ($data['path'] ?? null) !== $state->values) {
            return null;
        }

        return ThenCall::fromArray($data['call'] ?? null);
    }

    /**
     * The answer of an event with a #[Streamed] handler: its headers go first, then the chunks of
     * the handlers, then the answer of the event (see Phem\Http\EventStream). The hub gets the
     * topics of the page before the handlers: the cookie goes with the headers, and a component
     * that a handler adds gets its topics at the next event. The flash cookie goes with the
     * headers too: a redirect out of the pages keeps the toasts in the session (see redirectData()).
     * An #[Async] handler renders nothing, and its session closes before the headers: the handler
     * opens it again when it uses it.
     *
     * @param array<string, mixed> $props the resolved props of the page
     * @param \Closure(): void     $end   ends the event
     */
    private function stream(Request $request, EventPayload $payload, PageState $state, string $page, string $json, array $props, PreparedEvent $prepared, \Closure $end): StreamedResponse
    {
        $tree = $prepared->tree;
        $async = $prepared->async;
        if (null !== $async) {
            $this->session->beforeHeaders($request);
        } else {
            $this->subscription?->renew($page, $state->values, $request, $this->subscription->rendered($state->subscribed, $tree), $props);
        }

        $run = function (StreamOutput $output) use ($request, $payload, $tree, $state, $page, $json, $prepared, $async): array {
            $handlers = fn (): EventOutcome => $this->events->finish($prepared, $output);

            try {
                $outcome = null !== $async ? $this->session->afterHeaders($request, fn (): EventOutcome => $this->time->during($async, $handlers)) : $handlers();
            } finally {
                // As without a stream: the answer is not a part of the event.
                $this->sender->endEvent();
            }

            if ($outcome->reload) {
                return ['reload' => true];
            }

            if (null !== $outcome->redirect) {
                if ([] !== $outcome->redirect->headers->getCookies()) {
                    $this->logger?->warning('[phem] A #[Streamed] handler redirected with cookies: they are dropped, because the response sent its headers before the handler ran.');
                }

                return $this->redirectData($request, $outcome->redirect, self::byUser($payload));
            }

            if ($outcome->async) {
                return $this->ofAsync($request, $payload, $state, $page, $outcome);
            }

            return $this->rendered($request, $payload, $tree, $state, $page, $json, $outcome);
        };

        $response = $this->eventStream->response($request, $run, $end);
        // An #[Async] handler does not mark it: each click would read the session. Its toasts wait in the flash bag.
        if (null !== $this->pageMatcher && null === $async) {
            $this->flash?->markAhead($request, $response);
        }

        return $response;
    }

    /**
     * The answer of an event that rendered: the morphs, the changes of the state and the browser
     * events. The morphs of each round of listeners follow the ones of the handlers, and the state
     * is the one of the last round (see Phem\Listener\ListenerRounds). A hot refresh also gets
     * the document around the root element.
     *
     * @return array<string, mixed>
     */
    private function rendered(Request $request, EventPayload $payload, Tree $tree, PageState $state, string $page, string $json, EventOutcome $outcome, ?HotRefresh $hot = null): array
    {
        $last = $outcome->last($tree);
        [$next, $signature] = $this->codec->encode($this->state->snapshot($last, $state->subscribed)->toArray(), $page, $request);
        $this->limit->check($next, $last);

        // The next event can send only the signature (see StateCache).
        $this->cache->save($signature, $next);

        $query = $this->url->ofAll($outcome->trees($tree));
        // Only the entries of the state that changed: the browser has the state of this event.
        $changes = (object) StateJson::changes($json, $next);
        // The morphs go first: a feed stream can change an element of a morph (see FeedStreams).
        $streams = '';
        foreach ($outcome->trees($tree) as $round) {
            $streams .= $this->streams->updates($round, $tree->shape, self::changesFields($payload)).$this->feeds->of($round);
        }

        $data = ['streams' => $streams, 'changes' => $changes, 'signature' => $signature, 'query' => ['values' => (object) $query['values'], 'push' => $query['push']], 'events' => $this->browserEvents($request, self::byUser($payload))];

        // The refreshes of this event skip the fibers that it rendered, in this browser, and its
        // toasts do not show (see Phem\Stream\PageToasts). With no refresh, there is no
        // `rendered`: the browser syncs its other tabs itself (see TabSync).
        if (null !== $token = $this->sender->issued()) {
            $data['sender'] = $token;

            if ($this->sender->refreshes()) {
                $rendered = [];
                foreach ($outcome->trees($tree) as $round) {
                    $rendered += array_fill_keys(array_map(static fn (Fiber $f): string => $f->id, $round->rendered()), true);
                }

                $data['rendered'] = array_keys($rendered);
            }
        }

        // The values of the persistent components, signed again: they get no older than the state
        // of the page (see PersistedState::renewed()).
        if ([] !== $renewed = $this->persisted?->renewed($request) ?? []) {
            $data['persist'] = $renewed;
        }

        if (null !== $hot) {
            // The document around the root element, when it changed (see HotDocument).
            $data += $hot->answer($outcome->html, $tree->rootToken(), $payload->document);
        }

        if ([] !== $outcome->calls) {
            $data['calls'] = $this->calls($outcome, $state, $page, $request);
        }

        if (JoinedState::isPending($state)) {
            // What a load that runs now does not know (see Loads in phem_loads.js).
            if (null !== $outcome->html) {
                $data['refreshed'] = true;
            }

            if ([] !== $outcome->heard) {
                $data['heard'] = array_values(array_unique(array_merge(...array_map(static fn (HeardEvent $heard): array => $heard->fingerprints(), $outcome->heard))));
            }
        }

        if ($outcome->clearFiles) {
            // The browser empties the file inputs that sent files (see Reply::clearFiles()).
            $data['clearFiles'] = true;
        }

        if ([] !== $outcome->warnings) {
            // The dev-mode checks (see EventRenderer): the phem controller logs them.
            $data['warnings'] = $outcome->warnings;
        }

        return $data;
    }

    /**
     * The browser events of the handlers, then the toasts that they added to the flash bag with
     * `addFlash()`: they show now, and not on a later page (see FlashedEvents). Only an event of
     * the user takes them (see byUser()): a refresh or a poll would take the toasts that a page
     * of another tab loads now.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private function browserEvents(Request $request, bool $byUser): array
    {
        return [...$this->dispatcher->dispatched(), ...($byUser ? $this->flash?->take($request) ?? [] : [])];
    }

    /**
     * Whether the user started the event: it has a handler, and it is not a refresh nor an event
     * of the browser (the load of a <Suspense>, a poll, an element that becomes visible).
     */
    private static function byUser(EventPayload $payload): bool
    {
        return [] !== $payload->handlers && true !== ($payload->event['refresh'] ?? false) && !\in_array($payload->event['type'] ?? null, self::BROWSER_EVENTS, true);
    }

    /**
     * Whether the user can have changed a form field with this event: each event of the user, but
     * not a click outside a form on an element that is not a checkbox or a radio.
     */
    private static function changesFields(EventPayload $payload): bool
    {
        $event = $payload->event;

        return self::byUser($payload) && ('click' !== ($event['type'] ?? null) || null !== ($event['form'] ?? null) || null !== ($event['checked'] ?? null));
    }

    /**
     * The answer of a redirect: the browser visits the URL, and the page does not render. The
     * next page shows the browser events, which the browser keeps for it. A URL of the
     * application that is not a page (a Symfony controller with a Twig page) has no Phem root
     * to show them: its toasts go in the flash bag, for `app.flashes`, and the other events are
     * dropped.
     */
    private function redirect(Request $request, RedirectResponse $redirect, bool $byUser): JsonResponse
    {
        $response = self::redirectAnswer($redirect, $this->redirectData($request, $redirect, $byUser));
        if (!$this->leavesPages($request, $redirect)) {
            $this->flash?->forget($request, $response);
        }

        return $response;
    }

    /**
     * The data of the answer of a redirect: its URL, the browser events for the next page, and
     * the token of the event (`sender`): the page that leaves does not show the toasts of the
     * event (see Phem\Stream\PageToasts).
     *
     * @return array{redirect: string, events?: list<array{name: string, detail: mixed}>, sender?: string}
     */
    private function redirectData(Request $request, RedirectResponse $redirect, bool $byUser): array
    {
        $data = ['redirect' => self::redirectUrl($redirect)];
        $events = [];
        if (!$this->leavesPages($request, $redirect)) {
            $events = $this->browserEvents($request, $byUser);
        } else {
            $this->flash?->keep($request, array_values(array_filter($this->dispatcher->dispatched(), static fn (array $event): bool => 'toast' === $event['name'])));
        }

        if ([] !== $events) {
            $data['events'] = $events;
        }

        if (null !== $sender = $this->sender->issued()) {
            $data['sender'] = $sender;
        }

        return $data;
    }

    /**
     * Whether the redirect goes to a URL of the application that is not a page.
     */
    private function leavesPages(Request $request, RedirectResponse $redirect): bool
    {
        return null !== $this->flash && null !== $this->pageMatcher && $this->pageMatcher->leavesPages(self::redirectUrl($redirect), $request);
    }

    /**
     * A POST request of the page URL that is not an event: the page renders when its route
     * accepts POST. When it does not, the browser submitted a form with a handler itself, because
     * the client did not start yet (see PhemRuntime::onSubmit()): it gets the page again.
     */
    private function notAnEvent(Request $request): Response
    {
        $methods = (array) $request->attributes->get('_phem_methods', []);
        if (null === $this->pages || ([] !== $methods && !\in_array('POST', $methods, true))) {
            if ('form' === $request->getContentTypeFormat()) {
                // With the host: a path can start with `//`, which is the URL of another host.
                return new RedirectResponse($request->getSchemeAndHttpHost().$request->getRequestUri(), Response::HTTP_SEE_OTHER);
            }

            throw new MethodNotAllowedHttpException($methods ?: ['GET'], \sprintf('An event needs the %s header.', self::HEADER));
        }

        return ($this->pages)($request);
    }

    /**
     * Whether the files are larger than `phem.max_upload_size` together.
     *
     * @param array<mixed> $files the files of the request, in their PHP shape
     */
    private function filesAreTooLarge(array $files): bool
    {
        return 0 !== $this->maxUploadSize && FileTree::size($files) > $this->maxUploadSize;
    }

    /**
     * The answer of a redirect (see redirectData()), with the headers and the cookies of the
     * redirect response.
     *
     * @param array<string, mixed> $data
     */
    private static function redirectAnswer(RedirectResponse $response, array $data): JsonResponse
    {
        $json = self::json($data);
        foreach ($response->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            if (!\in_array(strtolower($name), self::REDIRECT_HEADERS, true)) {
                $json->headers->set($name, $values);
            }
        }

        foreach ($response->headers->getCookies() as $cookie) {
            $json->headers->setCookie($cookie);
        }

        return $json;
    }

    /**
     * The URL of a redirect: a relative URL, or an `http:` or `https:` URL. The Turbo visit of the
     * browser would run a `javascript:` URL as a script.
     *
     * @throws \UnexpectedValueException for another scheme
     */
    private static function redirectUrl(RedirectResponse $response): string
    {
        $url = $response->getTargetUrl();
        $scheme = UrlScheme::of($url);
        if (null !== $scheme && !\in_array($scheme, ['http', 'https'], true)) {
            throw new \UnexpectedValueException(\sprintf('An event handler can redirect only to a relative, http or https URL, "%s:" given.', $scheme));
        }

        return $url;
    }

    /**
     * The answer that loads the page again: the handlers do not run. A hot refresh in debug mode
     * also gets the reason (see __invoke()).
     */
    public static function reload(): JsonResponse
    {
        return self::json(['reload' => true], 409);
    }

    /**
     * An answer to the `phem` controller, which reads it with fetch() and JSON.parse() only.
     * The JSON has no HEX escapes: it is never in HTML, and the `nosniff` header stops a browser
     * that reads the response as HTML.
     *
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status, ['X-Content-Type-Options' => 'nosniff']);
        $response->setEncodingOptions(\JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }
}
