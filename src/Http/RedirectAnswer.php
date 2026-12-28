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

use Phem\Dom\UrlScheme;
use Phem\Routing\PageMatcher;
use Phem\Stream\SenderToken;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the answer of an event that redirected: the browser visits the URL, and the page does not
 * render. The next page shows the browser events, which the browser keeps for it. A URL of the
 * application that is not a page (a Symfony controller with a Twig page) has no Phem root to show
 * them: its toasts go in the flash bag, for `app.flashes`, and the other events are dropped.
 */
final class RedirectAnswer
{
    /**
     * The headers of a redirect response that are not for the answer of the event.
     */
    private const HEADERS = ['location', 'content-type', 'date'];

    public function __construct(
        private readonly AnswerEvents $events = new AnswerEvents(),
        private readonly SenderToken $sender = new SenderToken(),
        private readonly ?FlashedEvents $flash = null,
        private readonly ?PageMatcher $pageMatcher = null,
    ) {
    }

    /**
     * The response, with the headers and the cookies of the redirect response.
     */
    public function response(Request $request, RedirectResponse $redirect, bool $byUser): JsonResponse
    {
        $response = EventResponse::json($this->data($request, $redirect, $byUser));
        foreach ($redirect->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            if (!\in_array(strtolower($name), self::HEADERS, true)) {
                $response->headers->set($name, $values);
            }
        }

        foreach ($redirect->headers->getCookies() as $cookie) {
            $response->headers->setCookie($cookie);
        }

        if (!$this->leavesPages($request, $redirect)) {
            $this->flash?->forget($request, $response);
        }

        return $response;
    }

    /**
     * The data of the answer: its URL, the browser events for the next page, and the token of the event
     * (`sender`): the page that leaves does not show the toasts of the event (see
     * Phem\Stream\PageToasts).
     *
     * @return array{redirect: string, events?: list<array{name: string, detail: mixed}>, sender?: string}
     */
    public function data(Request $request, RedirectResponse $redirect, bool $byUser): array
    {
        $data = ['redirect' => self::url($redirect)];
        $events = [];
        if (!$this->leavesPages($request, $redirect)) {
            $events = $this->events->take($request, $byUser);
        } else {
            $this->events->keepToasts($request);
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
     * Marks a response that sends its headers before a #[Streamed] handler runs: the handler can
     * redirect out of the pages, and data() keeps the toasts in the flash bag then.
     */
    public function markAhead(Request $request, Response $response): void
    {
        if (null !== $this->pageMatcher) {
            $this->flash?->markAhead($request, $response);
        }
    }

    /**
     * Whether the redirect goes to a URL of the application that is not a page.
     */
    private function leavesPages(Request $request, RedirectResponse $redirect): bool
    {
        return null !== $this->flash && null !== $this->pageMatcher && $this->pageMatcher->leavesPages(self::url($redirect), $request);
    }

    /**
     * The URL of the redirect: a relative URL, or an `http:` or `https:` URL. The Turbo visit of the
     * browser would run a `javascript:` URL as a script.
     *
     * @throws \UnexpectedValueException for another scheme
     */
    private static function url(RedirectResponse $response): string
    {
        $url = $response->getTargetUrl();
        $scheme = UrlScheme::of($url);
        if (null !== $scheme && !\in_array($scheme, ['http', 'https'], true)) {
            throw new \UnexpectedValueException(\sprintf('An event handler can redirect only to a relative, http or https URL, "%s:" given.', $scheme));
        }

        return $url;
    }
}
