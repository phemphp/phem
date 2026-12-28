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

use Dom\HTMLDocument;
use Phem\Http\EventBody;
use Phem\Rendering\Fiber;
use Phem\Rendering\KeptRuns;
use Phem\State\PageState;
use Phem\State\StateJson;
use Phem\State\TreeShape;
use Phem\State\UrlQuery;
use Phem\Upload\UploadResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

/**
 * Loads a page with the HTTP kernel, and sends its events to the URL of the page, as the
 * `phem` Stimulus controller does.
 *
 * @internal
 */
final class PageDriver implements Driver, StreamDriver
{
    private string $html = '';
    private string $page = '';
    private string $state = '{}';
    private string $signature = '';
    /**
     * The size under which an event sends the state (see StateCache::inlineSize()).
     */
    private int|float $inline = \INF;
    private int $status = 0;
    private ?string $redirect = null;
    private string $url;
    private ?int $closeAfter = null;

    /**
     * @param ServerErrors              $errors     the listener that keeps the exception of a server error
     * @param array<string, string>     $server     more server values and headers (`HTTP_ACCEPT_LANGUAGE`) for each request
     * @param CookieJar                 $cookies    the cookies of the browser
     * @param FormSubmission|null       $submission the form that the browser sends to the URL, or null for a GET
     * @param TestStreamConnection|null $stream     the connection of the #[Streamed] events (see closeStreamAfter())
     */
    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly ServerErrors $errors,
        private readonly string $uri,
        private readonly array $server = [],
        private readonly CookieJar $cookies = new CookieJar(),
        private readonly KeptRuns $runs = new KeptRuns(),
        private readonly ?FormSubmission $submission = null,
        private readonly ?TestStreamConnection $stream = null,
    ) {
        $this->url = $this->uri;

        [$request, , $content] = $this->send($this->firstRequest());
        $this->html = self::finishStream($content);
        $this->page = (string) $request->attributes->get('_phem_page', '');

        if (1 === preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"(?: data-phem-query-value="([^"]*)")?(?: data-phem-state-inline-value="(\d+)")?/', $this->html, $m)) {
            $this->state = html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5);
            $this->signature = html_entity_decode($m[2], \ENT_QUOTES | \ENT_HTML5);

            if (isset($m[3]) && '' !== $m[3]) {
                $this->query(json_decode(html_entity_decode($m[3], \ENT_QUOTES | \ENT_HTML5), true, 512, \JSON_THROW_ON_ERROR));
            }

            if (isset($m[4])) {
                $this->inline = (int) $m[4];
            }
        }
    }

    public function html(): string
    {
        return $this->html;
    }

    /**
     * The request of the page: a GET, or the POST of a form, as the browser sends it.
     */
    private function firstRequest(): Request
    {
        $cookies = $this->cookies->for($this->uri);
        if (null === $this->submission || 'POST' !== $this->submission->method) {
            return Request::create($this->uri, 'GET', cookies: $cookies, server: $this->server);
        }

        // As the browser: a form POST sends the origin of the page that sends it (the stateless
        // CSRF check of Symfony reads these headers). A URL with no host is on localhost, as
        // Request::create() makes it.
        $origin = $this->submission->origin ?: 'http://localhost';
        $target = RelativeUrl::origin($this->uri) ?: 'http://localhost';
        $server = [
            'CONTENT_TYPE' => FormSubmission::MULTIPART === $this->submission->enctype ? FormSubmission::MULTIPART.'; boundary=phem' : $this->submission->enctype,
            'HTTP_SEC_FETCH_SITE' => $origin === $target ? 'same-origin' : 'cross-site',
            'HTTP_ORIGIN' => $origin,
        ] + $this->server;

        return Request::create($this->uri, 'POST', $this->submission->parameters, $cookies, TestFiles::of($this->submission->files), $server, $this->submission->content);
    }

    public function isDocument(): bool
    {
        return true;
    }

    public function dispatch(array $handlers, array $event, array $bound = [], array $stale = [], ?array $item = null, array $feeds = [], array $missing = [], ?array $call = null): EventResult
    {
        if ('' === $this->signature) {
            throw new \LogicException(\sprintf('The response of "%s" is not a page with a state (status %d): it has no events.', $this->uri, $this->status));
        }

        $this->redirect = null;
        $files = $event['files'] ?? [];
        unset($event['files']);

        // As the browser: the files of `data-phem-upload` go up before the event.
        $uploads = [];
        if ([] !== TestUploads::of($files)) {
            $send = function (Request $request): Response {
                $request->cookies->add($this->cookies->for($this->url));

                return $this->send($request)[1];
            };
            $uploads = TestUploads::send(TestUploads::of($files), $send, $this->url, $this->server);
            if (\is_int($uploads)) {
                return EventResult::error($uploads);
            }
        }

        $files = TestUploads::others($files);

        // As the browser: only the signature of a large state, and the state again when the server
        // does not have it. The items of the feeds and the missing components go next to the event.
        $extra = (null !== $item ? ['item' => $item] : []) + ([] !== $feeds ? ['feeds' => $feeds] : []) + ([] !== $missing ? ['missing' => $missing] : []) + (null !== $call ? ['call' => $call] : []);
        // As the browser: a token of its own for an #[Async] handler, and a timeout that stays in the page.
        if (isset($event['async'])) {
            $extra['async'] = bin2hex(random_bytes(12));
            unset($event['async']);
        }

        $this->stream?->closeAfter($this->closeAfter);
        $response = null;

        try {
            [$response, $content] = $this->post($handlers, $event, $bound, $files, [] !== $files || [] !== $uploads || \strlen($this->state) < $this->inline, $stale, $extra, $uploads);
            if ([] === $files && [] === $uploads && 409 === $response->getStatusCode() && '{"state":"required"}' === $content) {
                [$response, $content] = $this->post($handlers, $event, $bound, $files, true, $stale, $extra);
            }
        } finally {
            // An event with no stream can call a #[Streamed] method with `$reply->then()`: that one closes.
            if (null === $response || self::isStream($response)) {
                $this->closeAfter = null;
            }

            $this->stream?->closeAfter(null);
        }

        if (409 === $response->getStatusCode()) {
            return EventResult::reload();
        }

        if (200 !== $response->getStatusCode()) {
            return EventResult::error($response->getStatusCode());
        }

        $chunks = [];
        if (self::isStream($response)) {
            // As the browser: the chunks of a #[Streamed] handler, then the answer, or an error.
            [$chunks, $frame, $content] = self::frames($content);
            if (null === $frame) {
                return EventResult::closed($chunks);
            }

            if ('error' === $frame) {
                $error = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
                $this->status = \is_array($error) && \is_int($error['status'] ?? null) ? $error['status'] : 500;

                return EventResult::error($this->status)->withChunks($chunks);
            }
        }

        $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($data)) {
            throw new \UnexpectedValueException('An event answered with no JSON object.');
        }

        if (true === ($data['reload'] ?? false)) {
            return EventResult::reload()->withChunks($chunks);
        }

        if (\is_string($data['redirect'] ?? null)) {
            return EventResult::redirect($this->redirect = $data['redirect'], \is_array($data['events'] ?? null) ? $data['events'] : [], \is_string($data['sender'] ?? null) ? $data['sender'] : null)->withChunks($chunks);
        }

        $calls = self::calls($data['calls'] ?? []);
        // An #[Async] handler, or a call whose component is not in the page: no HTML and no state.
        if (!isset($data['signature'])) {
            return EventResult::unchanged(self::events($data['events'] ?? []), $calls)->withChunks($chunks);
        }

        // As the browser: the runs of kept fibers are in the shape before the event, and the
        // response has only the entries of the state that changed.
        [$morphs, $feedStreams] = self::split((string) $data['streams']);
        $updates = $this->updates($morphs);
        $this->state = StateJson::apply($this->state, \is_array($data['changes'] ?? null) ? $data['changes'] : []);
        $this->signature = (string) $data['signature'];
        $this->query($data['query'] ?? null);

        $rendered = \is_array($data['rendered'] ?? null) ? array_values(array_filter($data['rendered'], \is_string(...))) : [];

        return EventResult::updates($updates, self::events($data['events'] ?? []), \is_string($data['sender'] ?? null) ? $data['sender'] : null, true === ($data['clearFiles'] ?? false), $rendered, $feedStreams, $calls)->withChunks($chunks);
    }

    public function closeStreamAfter(?int $chunks): void
    {
        if (null === $this->stream) {
            throw new \LogicException('Closing a stream needs `framework.test: true` in the test environment.');
        }

        $this->closeAfter = $chunks;
    }

    private static function isStream(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Type'), 'text/event-stream');
    }

    /**
     * The frames of the response of a #[Streamed] event (see Phem\Http\EventStream): the data of
     * its chunks, then the name and the data of the last frame (`answer` or `error`), or null when
     * the stream closed with no answer.
     *
     * @return array{0: list<array<string, mixed>>, 1: string|null, 2: string}
     */
    private static function frames(string $content): array
    {
        $chunks = [];
        foreach (explode("\n\n", trim($content)) as $frame) {
            if (1 !== preg_match('/^event: (\w+)\ndata: (.*)$/s', $frame, $m)) {
                continue;
            }

            if ('chunk' !== $m[1]) {
                return [$chunks, $m[1], $m[2]];
            }

            $chunk = json_decode($m[2], true, 512, \JSON_THROW_ON_ERROR);
            if (\is_array($chunk)) {
                $chunks[] = $chunk;
            }
        }

        return [$chunks, null, ''];
    }

    /**
     * Posts an event to the URL that the browser shows, as the controller sends it.
     *
     * @param list<string>                      $handlers
     * @param array<string, mixed>              $event
     * @param array<string, mixed>              $bound
     * @param list<array{0: string, 1: string}> $files    [field name, path] pairs
     * @param list<string>                      $stale
     * @param array<string, mixed>              $extra    the items of the feeds, the missing components and the call (see dispatch())
     * @param list<string>                      $uploads  the `_phem_uploads[]` parts (see TestUploads)
     *
     * @return array{0: Response, 1: string} the response and its content
     */
    private function post(array $handlers, array $event, array $bound, array $files, bool $withState, array $stale = [], array $extra = [], array $uploads = []): array
    {
        $state = $withState ? ['state' => $this->state] : [];
        // As the browser: one id, null for no handler, or a list for a load of many boundaries.
        $handler = match (\count($handlers)) {
            0 => null,
            1 => $handlers[0],
            default => $handlers,
        };
        $body = json_encode($state + ['signature' => $this->signature, 'handler' => $handler, 'event' => $event, 'bound' => (object) $bound] + ([] !== $stale ? ['stale' => $stale] : []) + $extra, \JSON_THROW_ON_ERROR);

        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PHEM_EVENT' => '1',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ] + $this->server;

        $parts = [EventBody::PART => $body] + ([] !== $uploads ? [UploadResolver::PART => $uploads] : []);
        $request = [] === $files && [] === $uploads
            ? Request::create($this->url, 'POST', cookies: $this->cookies->for($this->url), server: ['CONTENT_TYPE' => 'application/json'] + $server, content: $body)
            : Request::create($this->url, 'POST', $parts, $this->cookies->for($this->url), TestFiles::of($files), ['CONTENT_TYPE' => 'multipart/form-data; boundary=phem'] + $server);

        [, $response, $content] = $this->send($request);

        return [$response, $content];
    }

    public function shape(): TreeShape
    {
        return PageState::fromArray((array) json_decode($this->state, true))->shape;
    }

    public function state(?string $fiber = null): array
    {
        $data = json_decode($this->state, true, 512, \JSON_THROW_ON_ERROR);
        $fibers = \is_array($data) ? PageState::fromArray($data)->fibers : [];

        return $fibers[$fiber ?? Fiber::idOf('/'.$this->page.'#0')] ?? [];
    }

    public function url(): string
    {
        return $this->url;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function redirect(): ?string
    {
        return $this->redirect;
    }

    /**
     * Handles a request as a server does, and keeps the cookies of the response in the browser. A
     * server error throws its exception.
     *
     * @return array{0: Request, 1: Response, 2: string} the request, the response and its content
     */
    private function send(Request $request): array
    {
        // Not the exception of an earlier request.
        $this->errors->reset();

        $response = $this->kernel->handle($request);

        $content = StreamedContent::of($response);

        if ($this->kernel instanceof TerminableInterface) {
            $this->kernel->terminate($request, $response);
        }

        $error = $this->errors->first();
        if ($response->getStatusCode() >= 500 && $error instanceof \Throwable) {
            throw $error;
        }

        $this->status = $response->getStatusCode();
        $this->redirect = $response->isRedirect() ? $response->headers->get('Location') : null;

        $this->cookies->keep($request, $response);

        return [$request, $response, $content];
    }

    /**
     * The page as the browser has it at the end of a stream (see Phem\Http\PageRenderer).
     */
    private static function finishStream(string $html): string
    {
        if (!str_contains($html, 'data-phem-streaming')) {
            return $html;
        }

        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');
        $root = $document->querySelector('[data-phem-streaming]');
        if (null === $root) {
            return $html;
        }

        // The scripts of the stream leave the page when they run.
        $document->querySelector('script[data-phem-early-events]')?->remove();

        foreach ($document->querySelectorAll('template[data-phem-for]') as $template) {
            $target = $root->querySelector('[data-phem-c="'.$template->getAttribute('data-phem-for').'"]');
            if (null !== $target) {
                // The HTML parses as the content of the parent of the fallback.
                $container = $document->createElement($target->parentElement->localName ?? 'div');
                $container->innerHTML = $template->innerHTML;
                $target->replaceWith(...iterator_to_array($container->childNodes, false));
            }

            if ('script' === $template->nextElementSibling?->localName) {
                $template->nextElementSibling->remove();
            }

            $template->remove();
        }

        $state = $document->querySelector('template[data-phem-root-state]');
        if (null === $state || $state->hasAttribute('data-phem-stream-error')) {
            throw new \LogicException('The stream of the page failed after the page: the page has no state (see the log).');
        }

        $root->removeAttribute('data-phem-streaming');
        foreach ($state->attributes as $attribute) {
            if ('data-phem-root-state' !== $attribute->name) {
                $root->setAttribute($attribute->name, $attribute->value);
            }
        }

        $state->remove();

        return $document->saveHtml();
    }

    /**
     * Writes the query of the #[Url] properties into the URL, as the browser does.
     */
    private function query(mixed $query): void
    {
        /**
         * @var array<string, string|list<string>|null> $values
         */
        $values = \is_array($query) && \is_array($query['values'] ?? null) ? $query['values'] : [];
        $this->url = UrlQuery::merge($this->url, $values);
    }

    /**
     * @return list<array{name: string, detail: mixed}>
     */
    private static function events(mixed $events): array
    {
        if (!\is_array($events)) {
            throw new \UnexpectedValueException('The browser events of an event answer are not a list.');
        }

        $list = [];
        foreach ($events as $event) {
            if (!\is_array($event) || !\is_string($event['name'] ?? null)) {
                throw new \UnexpectedValueException('A browser event of an event answer has no name.');
            }

            $list[] = ['name' => $event['name'], 'detail' => $event['detail'] ?? null];
        }

        return $list;
    }

    /**
     * The signed calls of `$reply->then()` (see Phem\Controller\EventController).
     *
     * @return list<array{handler: string, data: string, signature: string, async?: int}>
     */
    private static function calls(mixed $calls): array
    {
        $list = [];
        foreach (\is_array($calls) ? $calls : [] as $call) {
            if (!\is_array($call) || !\is_string($call['handler'] ?? null) || !\is_string($call['data'] ?? null) || !\is_string($call['signature'] ?? null)) {
                throw new \UnexpectedValueException('A call of an event answer has no handler, data or signature.');
            }

            $list[] = ['handler' => $call['handler'], 'data' => $call['data'], 'signature' => $call['signature']] + (\is_int($call['async'] ?? null) ? ['async' => $call['async']] : []);
        }

        return $list;
    }

    /**
     * The fibers in the Turbo Streams of an event, with a placeholder for each kept fiber of a run
     * (see KeptRuns).
     *
     * @return list<array{0: string, 1: string}> the fiber id and the new HTML of its element, in the order of the streams
     */
    private function updates(string $streams): array
    {
        $before = $this->shape();

        $updates = [];
        foreach (self::streams($streams) as [$id, $html]) {
            $updates[] = [$id, $this->runs->expand($html, $before) ?? throw new \UnexpectedValueException(\sprintf('The event keeps a run of components in "%s" that the shape of the page does not have.', $id))];
        }

        return $updates;
    }

    /**
     * The Turbo Streams of an event in two parts: the morphs of the fibers (see TurboStreams), and
     * the changes of the feeds after them (see Phem\Http\FeedStreams).
     *
     * @return array{0: string, 1: string}
     */
    private static function split(string $streams): array
    {
        $close = '</template></turbo-stream>';
        $last = strrpos($streams, '<turbo-stream action="replace" method="morph" targets="[data-phem-c=');
        if (false === $last) {
            return ['', $streams];
        }

        // A template of a morph has no `</template></turbo-stream>`: its kept components are empty
        // templates.
        $end = strpos($streams, $close, $last);
        if (false === $end) {
            return [$streams, ''];
        }

        $end += \strlen($close);

        return [substr($streams, 0, $end), substr($streams, $end)];
    }

    /**
     * The fibers in the Turbo Streams of an event (see TurboStreams). A string parser, not an
     * HTML parser: an HTML parser drops the table rows of a `<template>` in some contexts.
     *
     * @return list<array{0: string, 1: string}> the fiber id and the new HTML of its element, in the order of the streams
     */
    private static function streams(string $streams): array
    {
        $open = '#<turbo-stream action="replace" method="morph" targets="\[data-phem-c=([^"\]]*)\]"><template>#';
        $close = '</template></turbo-stream>';
        $parts = preg_split($open, $streams, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [];

        $updates = [];
        for ($i = 1, $n = \count($parts); $i + 1 < $n; $i += 2) {
            $updates[] = [$parts[$i], str_ends_with($parts[$i + 1], $close) ? substr($parts[$i + 1], 0, -\strlen($close)) : $parts[$i + 1]];
        }

        return $updates;
    }
}
