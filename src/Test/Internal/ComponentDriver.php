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

use Phem\Async\ThenCall;
use Phem\BrowserEventDispatcher;
use Phem\Event;
use Phem\Http\EventRequest;
use Phem\Http\FeedStreams;
use Phem\Listener\HeardEvents;
use Phem\Rendering\EventOutcome;
use Phem\Rendering\EventRenderer;
use Phem\Rendering\FeedItem;
use Phem\Rendering\Fiber;
use Phem\Rendering\PreparedEvent;
use Phem\Rendering\Renderer;
use Phem\Rendering\RootElement;
use Phem\Rendering\StreamChunk;
use Phem\Rendering\SuspenseLoad;
use Phem\Rendering\Tree;
use Phem\State\PageState;
use Phem\State\StateAccessor;
use Phem\State\StateCodec;
use Phem\State\TreeShape;
use Phem\State\UrlQuery;
use Phem\StreamClosed;
use Phem\Upload\ResolvedUploads;
use Phem\Upload\UploadController;
use Phem\Upload\UploadResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Renders a component with its props, in the process of the test, and runs its events as the
 * EventController does. There is no HTTP request: the access rules of a page do not apply.
 *
 * @internal
 */
final class ComponentDriver implements Driver, StreamDriver, HearingDriver
{
    private Tree $tree;
    private string $html;
    /**
     * The state of the last render, after a JSON round trip, as the browser keeps it.
     */
    private PageState $state;
    private ?string $redirect = null;
    private string $url = '/';
    /**
     * @var list<object> the events of hear(), for the next event
     */
    private array $toHear = [];

    /**
     * @param array<string, mixed> $props
     */
    public function __construct(
        private readonly Renderer $renderer,
        private readonly StateAccessor $accessor,
        private readonly StateCodec $codec,
        private readonly EventRenderer $events,
        private readonly string $component,
        private readonly array $props = [],
        private readonly ?RequestStack $requests = null,
        private readonly ?ResetInterface $resetter = null,
        private readonly ?SessionInterface $session = null,
        private readonly BrowserEventDispatcher $dispatcher = new BrowserEventDispatcher(),
        private readonly UrlQuery $query = new UrlQuery(),
        private readonly FeedStreams $feeds = new FeedStreams(),
        private readonly ?UploadController $uploads = null,
        private readonly ?UploadResolver $resolver = null,
        private readonly ?ComponentToken $token = null,
        private readonly EntityProps $entities = new EntityProps(),
        private readonly TestStreamConnection $stream = new TestStreamConnection(),
        private readonly ?HeardEvents $heard = null,
    ) {
        $this->state = new PageState();
        // As the end of the stream of a page: the `<Suspense>` boundaries that are not lazy show
        // their children.
        $this->tree = new Tree($this->component, props: $this->props, suspense: SuspenseLoad::Inline);

        $this->html = $this->signedIn(fn (): string => $this->within($this->request('GET'), function (Request $request): string {
            $html = $this->renderer->render($this->tree);
            $this->url = UrlQuery::merge($this->url, $this->query->of($this->tree)['values']);

            return $this->withState($html, $this->save($request));
        }));
    }

    public function html(): string
    {
        return $this->html;
    }

    public function isDocument(): bool
    {
        return false;
    }

    public function dispatch(array $handlers, array $event, array $bound = [], array $stale = [], ?array $item = null, array $feeds = [], array $missing = [], ?array $call = null): EventResult
    {
        return $this->signedIn(fn (): EventResult => $this->send($handlers, $event, $bound, $stale, $item, $feeds, $missing, $call), $this->resetter);
    }

    /**
     * Sends the event, after the reset of the services. The entities of the props are found again
     * and the user is loaded again (see EntityProps and UserRefresher), as in a request.
     *
     * @param list<string>                                         $handlers
     * @param array<string, mixed>                                 $event
     * @param array<string, mixed>                                 $bound
     * @param list<string>                                         $stale
     * @param array{feed: string, token: string}|null              $item
     * @param list<array{feed: string, token: string, op: string}> $feeds
     * @param list<string>                                         $missing
     * @param array{data: string, signature: string}|null          $call
     */
    private function send(array $handlers, array $event, array $bound, array $stale, ?array $item, array $feeds, array $missing, ?array $call): EventResult
    {
        $this->redirect = null;

        $request = $this->request('POST');
        $files = $event['files'] ?? [];
        unset($event['files'], $event['async']);
        $request->files->replace(TestFiles::of(TestUploads::others($files)));

        // As the browser: the files of `data-phem-upload` go up before the event (see TestUploads).
        $uploads = new ResolvedUploads($request->files->all());
        if ([] !== TestUploads::of($files) && null !== $this->uploads && null !== $this->resolver) {
            $parts = TestUploads::send(TestUploads::of($files), $this->upload(...));
            if (\is_int($parts)) {
                return EventResult::error($parts);
            }

            $request->request->set(UploadResolver::PART, $parts);

            try {
                $uploads = $this->resolver->resolve($request);
            } catch (HttpExceptionInterface $e) {
                return EventResult::error($e->getStatusCode());
            }
        }

        // As the server reads them (see Phem\Http\EventPayload).
        $items = array_values(array_filter([
            null !== $item ? FeedItem::of($item['feed'], $item['token']) : null,
            ...array_map(static fn (array $f): ?FeedItem => FeedItem::of($f['feed'], $f['token'], \in_array($f['op'], ['append', 'prepend', 'update'], true) ? $f['op'] : null), $feeds),
        ]));

        try {
            return $this->run($request, $handlers, $event, $bound, $stale, $items, $missing, $uploads, $call);
        } finally {
            $uploads->release();
        }
    }

    /**
     * Runs the event with its files.
     *
     * @param list<string>                                $handlers
     * @param array<string, mixed>                        $event
     * @param array<string, mixed>                        $bound
     * @param list<string>                                $stale
     * @param list<FeedItem>                              $items
     * @param list<string>                                $missing
     * @param array{data: string, signature: string}|null $call
     */
    private function run(Request $request, array $handlers, array $event, array $bound, array $stale, array $items, array $missing, ResolvedUploads $uploads, ?array $call): EventResult
    {
        return $this->within($request, function (Request $request) use ($handlers, $event, $bound, $stale, $items, $missing, $uploads, $call): EventResult {
            // After the reset of the services: the handler gets managed entities.
            $tree = new Tree($this->component, $this->state->fibers, $this->entities->reload($this->props), shape: $this->shape()->withMissing($missing), feedItems: $items, listeners: $this->state->listeners);

            // As the browser sends them: JSON values.
            $bound = json_decode(json_encode((object) $bound, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

            // Not the chunks of an earlier event that failed.
            $this->stream->takeChunks();

            // As if a handler dispatched them: the listeners run after the handlers.
            $this->heard?->arm();
            foreach ($this->toHear as $heard) {
                $this->heard?->hear($heard);
            }

            $this->heard?->disarm();
            $this->toHear = [];

            $eventRequest = EventRequest::of($request, $event);
            $prepared = null;

            try {
                $event = static fn (): Event => Event::fromArray($event, $uploads->files);
                $prepared = null !== $call
                    ? $this->events->prepareCall($tree, $this->callOf($call, $request), $bound, $this->dispatcher, $event, $stale, $eventRequest)
                    : $this->events->prepare($tree, $handlers, $bound, $this->dispatcher, $event, $stale, $eventRequest);
                $outcome = $prepared instanceof EventOutcome ? $prepared : $this->events->finish($prepared, $this->stream);
            } catch (StreamClosed) {
                return EventResult::closed($this->chunks());
            } finally {
                $closed = $this->stream->isClosed();
                // An event with no stream can call a #[Streamed] method with `$reply->then()`: that one closes.
                if (!$prepared instanceof PreparedEvent || $prepared->streams()) {
                    $this->stream->closeAfter(null);
                }
            }

            // The handler caught StreamClosed and ended: the browser does not read the answer.
            if ($closed) {
                return EventResult::closed($this->chunks());
            }

            return $this->answer($request, $tree, $outcome)->withChunks($this->chunks());
        });
    }

    /**
     * The answer of an event that ran: a reload, a redirect, or the components to morph.
     */
    private function answer(Request $request, Tree $tree, EventOutcome $outcome): EventResult
    {
        if ($outcome->reload) {
            return EventResult::reload();
        }

        if (null !== $outcome->redirect) {
            return EventResult::redirect($this->redirect = $outcome->redirect->getTargetUrl(), $this->dispatched());
        }

        $calls = array_map(function (ThenCall $call) use ($request): array {
            [$data, $signature] = $this->codec->encode($call->toArray(), $this->component, $request);

            return ['handler' => $call->handler, 'data' => $data, 'signature' => $signature] + (null !== $call->timeout ? ['async' => $call->timeout] : []);
        }, $outcome->calls);

        if ($outcome->async || $outcome->dropped) {
            return EventResult::unchanged($this->dispatched(), $calls);
        }

        // The state of the last round of listeners (see Phem\Listener\ListenerRounds).
        $this->tree = $outcome->last($tree);
        $this->save($request);
        $this->url = UrlQuery::merge($this->url, $this->query->ofAll($outcome->trees($tree))['values']);

        // The morphs of each round, in their order: a later round morphs a fiber again.
        $updates = [];
        $streams = '';
        foreach ($outcome->trees($tree) as $round) {
            foreach ($round->changedFibers() as $fiber) {
                $updates[] = [$fiber->id, $fiber->wrapped()];
            }

            $streams .= $this->feeds->of($round);
        }

        return EventResult::updates($updates, $this->dispatched(), clearFiles: $outcome->clearFiles, streams: $streams, calls: $calls);
    }

    /**
     * The call that the browser sends back.
     *
     * @param array{data: string, signature: string} $call
     */
    private function callOf(array $call, Request $request): ThenCall
    {
        return ThenCall::fromArray($this->codec->decode($call['data'], $call['signature'], $this->component, $request)) ?? throw new \LogicException('The call of `$reply->then()` cannot be read.');
    }

    /**
     * The browser events of the last event, as the browser gets them: JSON values.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private function dispatched(): array
    {
        return json_decode(json_encode($this->dispatcher->dispatched(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
    }

    public function hear(object $event): void
    {
        if (null === $this->heard) {
            throw new \LogicException('hear() needs the phem.heard_events service.');
        }

        $this->toHear[] = $event;
    }

    public function closeStreamAfter(?int $chunks): void
    {
        $this->stream->closeAfter($chunks);
    }

    /**
     * The chunks of the last event, as the browser gets them.
     *
     * @return list<array<string, mixed>>
     */
    private function chunks(): array
    {
        return array_map(static fn (StreamChunk $chunk): array => $chunk->toArray(), $this->stream->takeChunks());
    }

    public function shape(): TreeShape
    {
        return $this->state->shape;
    }

    public function state(?string $fiber = null): array
    {
        return $this->state->fibers[$fiber ?? Fiber::idOf('/'.$this->component.'#0')] ?? [];
    }

    public function url(): string
    {
        return $this->url;
    }

    public function status(): int
    {
        return 200;
    }

    public function redirect(): ?string
    {
        return $this->redirect;
    }

    /**
     * Keeps the state of the last render as the browser does: signed JSON. A value that is not
     * a JSON value fails here, not in the browser.
     *
     * @return array{0: string, 1: string} the JSON and its signature
     */
    private function save(Request $request): array
    {
        $signed = $this->codec->encode($this->accessor->snapshot($this->tree)->toArray(), $this->component, $request);
        $data = $this->codec->decode($signed[0], $signed[1], $this->component, $request) ?? throw new \LogicException('The state of the component cannot be signed.');
        $this->state = PageState::fromArray($data);

        return $signed;
    }

    /**
     * A mounted page (or document) renders a `<Root>`: its state attributes are there.
     *
     * @param array{0: string, 1: string} $signed
     */
    private function withState(string $html, array $signed): string
    {
        return null !== $this->tree->rootFiber ? str_replace($this->tree->rootToken(), RootElement::state(...$signed, query: $this->query->of($this->tree)), $html) : $html;
    }

    private function request(string $method): Request
    {
        $request = Request::create('/', $method, server: 'POST' === $method ? ['CONTENT_TYPE' => 'application/json'] : []);

        // A mounted page is the page of the request, as in the kernel: its #[IsGranted] is a rule
        // of the page, and these rules do not apply here (see Phem\Handler\IsGrantedMiddleware).
        if (class_exists($this->component) && [] !== new \ReflectionClass($this->component)->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF)) {
            $request->attributes->set('_phem_page', $this->component);
        }

        if (null !== $this->session) {
            $request->setSession($this->session);
        }

        return $request;
    }

    /**
     * Runs the callback with the user of this component signed in (see ComponentToken), after
     * the reset of the services. The user is loaded again after the reset.
     *
     * @template T
     *
     * @param \Closure(): T $callback
     *
     * @return T
     */
    private function signedIn(\Closure $callback, ?ResetInterface $resetter = null): mixed
    {
        if (null !== $this->token) {
            return $this->token->run($callback, $resetter);
        }

        $resetter?->reset();

        return $callback();
    }

    /**
     * Runs the callback with the request in the request stack, as in a request of the kernel.
     *
     * @template T
     *
     * @param \Closure(Request): T $callback
     *
     * @return T
     */
    private function within(Request $request, \Closure $callback): mixed
    {
        $this->requests?->push($request);

        try {
            return $callback($request);
        } finally {
            $this->requests?->pop();
        }
    }

    /**
     * Sends a request of an upload to the UploadController, as the HTTP kernel does.
     */
    private function upload(Request $request): Response
    {
        try {
            return ($this->uploads ?? throw new \LogicException('No upload controller.'))($request);
        } catch (HttpExceptionInterface $e) {
            return new Response($e->getMessage(), $e->getStatusCode());
        }
    }
}
