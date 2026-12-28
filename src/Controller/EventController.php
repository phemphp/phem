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

use Phem\BrowserEventDispatcher;
use Phem\Event;
use Phem\HotReload\HotRefresh;
use Phem\Http\EventAnswer;
use Phem\Http\EventBody;
use Phem\Http\EventOpener;
use Phem\Http\EventReader;
use Phem\Http\EventRequest;
use Phem\Http\EventResponse;
use Phem\Http\EventStream;
use Phem\Http\FlashedEvents;
use Phem\Http\OpenedEvent;
use Phem\Http\RedirectAnswer;
use Phem\Rendering\EventRenderer;
use Phem\Rendering\PreparedEvent;
use Phem\Rendering\StreamOutput;
use Phem\Rendering\Tree;
use Phem\Stream\SenderToken;
use Phem\Stream\Subscription;
use Phem\Upload\ResolvedUploads;
use Phem\Upload\UploadController;
use Phem\Upload\UploadResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * `POST <page URL>` with the `X-Phem-Event` header: runs an event handler of the page.
 * The events go to the URL of the page, so the access rules of the page apply to them too
 * (see PageLoader).
 *
 * EventReader reads the request, EventOpener restores the page from its state, EventRenderer runs
 * the handlers and renders, and EventAnswer or RedirectAnswer builds the answer.
 */
final class EventController
{
    /**
     * The header of an event request.
     */
    public const HEADER = 'X-Phem-Event';

    /**
     * The statuses of a render that load the page again after a refresh.
     */
    private const GONE = [401, 403, 404, 410];

    public function __construct(
        private readonly EventRenderer $events,
        private readonly EventOpener $opener,
        private readonly EventAnswer $answer,
        private readonly RedirectAnswer $redirects = new RedirectAnswer(),
        private readonly EventReader $reader = new EventReader(),
        private readonly EventStream $eventStream = new EventStream(),
        private readonly BrowserEventDispatcher $dispatcher = new BrowserEventDispatcher(),
        private readonly SenderToken $sender = new SenderToken(),
        private readonly ?PageController $pages = null,
        private readonly ?Subscription $subscription = null,
        private readonly ?UploadController $uploads = null,
        private readonly ?UploadResolver $resolver = null,
        private readonly ?FlashedEvents $flash = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?HotRefresh $hot = null,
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

        $event = $this->opener->open($request, $this->reader->read($request));

        return $event instanceof OpenedEvent ? $this->run($event) : $event;
    }

    /**
     * Runs the handlers of the event, and answers with the render of the page after them.
     */
    private function run(OpenedEvent $event): Response
    {
        $request = $event->request;
        $payload = $event->payload;

        // A hot refresh renders the full page with the code of now: only in debug mode.
        $hot = $payload->hot && [] === $payload->handlers ? $this->hot : null;
        $hot?->prepare();

        // After the checks of the state: a reload keeps the chunked uploads for the next try.
        $uploads = EventBody::isMultipart($request) && null !== $this->resolver ? $this->resolver->resolve($request) : new ResolvedUploads($request->files->all());

        // The refreshes of the handlers get the token of the event (see SenderToken).
        $this->sender->startEvent([] === $payload->handlers);
        $end = function () use ($uploads): void {
            $this->sender->endEvent();
            $uploads->release();
        };

        $streams = false;
        try {
            $prepared = $this->events->prepare($event->tree, $payload->handlers, $payload->bound, $this->dispatcher, static fn (): Event => Event::fromArray($payload->event, $uploads->files), $payload->stale, EventRequest::of($request, $payload->event), null !== $hot);
            if ($prepared instanceof PreparedEvent && $prepared->streams()) {
                $response = $this->stream($event, $prepared, $end);
                // The stream ends the event (see Phem\Http\EventStream).
                $streams = true;

                return $response;
            }

            $outcome = $prepared instanceof PreparedEvent ? $this->events->finish($prepared) : $prepared;
        } catch (HttpExceptionInterface $e) {
            // A refresh of a page that this user cannot see now: the browser loads the page again.
            if ([] !== $payload->handlers || !\in_array($e->getStatusCode(), self::GONE, true)) {
                throw $e;
            }

            return EventResponse::reload();
        } finally {
            if (!$streams) {
                $end();
            }
        }

        if ($outcome->reload) {
            // The page changed since the browser rendered it (for example after a deploy). A hot
            // refresh tells the console of the browser why.
            return EventResponse::reload(null !== $hot ? $outcome->stale?->getMessage() : null);
        }

        if (null !== $outcome->redirect) {
            return $this->redirects->response($request, $outcome->redirect, $payload->isByUser());
        }

        $this->renewSubscription($event, ...$outcome->trees($event->tree));

        $response = EventResponse::json($this->answer->data($event, $outcome, $hot));
        $this->flash?->forget($request, $response);

        return $response;
    }

    /**
     * The answer of an event with a #[Streamed] handler: its headers go first, then the chunks of
     * the handlers, then the answer of the event (see Phem\Http\EventStream). The hub gets the
     * topics of the page before the handlers: the cookie goes with the headers, and a component
     * that a handler adds gets its topics at the next event. The flash cookie goes with the
     * headers too: a redirect out of the pages keeps the toasts in the session (see RedirectAnswer).
     *
     * @param \Closure(): void $end ends the event
     */
    private function stream(OpenedEvent $event, PreparedEvent $prepared, \Closure $end): StreamedResponse
    {
        $this->renewSubscription($event, $event->tree);

        $run = function (StreamOutput $output) use ($event, $prepared): array {
            try {
                $outcome = $this->events->finish($prepared, $output);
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

                return $this->redirects->data($event->request, $outcome->redirect, $event->payload->isByUser());
            }

            return $this->answer->data($event, $outcome);
        };

        $response = $this->eventStream->response($event->request, $run, $end);
        $this->redirects->markAhead($event->request, $response);

        return $response;
    }

    /**
     * A new access token for the hub, before the old one expires (see Subscription).
     */
    private function renewSubscription(OpenedEvent $event, Tree ...$trees): void
    {
        $this->subscription?->renew($event->page, $event->state->values, $event->request, $this->subscription->rendered($event->state->subscribed, ...$trees), $event->props);
    }

    /**
     * A POST request of the page URL that is not an event: the page renders when its route
     * accepts POST.
     */
    private function notAnEvent(Request $request): Response
    {
        $methods = (array) $request->attributes->get('_phem_methods', []);
        if (null === $this->pages || ([] !== $methods && !\in_array('POST', $methods, true))) {
            throw new MethodNotAllowedHttpException($methods ?: ['GET'], \sprintf('An event needs the %s header.', self::HEADER));
        }

        return ($this->pages)($request);
    }
}
