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

namespace Phem\EventListener;

use Phem\BrowserHistory;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Tells the client to clear the history of the browser (see BrowserHistory) with the response of
 * a request that called clear(). The token is new for each clear, so a tab clears its cache once
 * for each token (see phem_history.js). It is not a secret.
 *
 * - **The cookie** (`phem_clear_history`): a logout is often a plain redirect, and Turbo follows
 *   it in fetch(), so the client never sees the headers of the redirect. A cookie of the redirect
 *   stays for the next page, also after a full page load. It is not HttpOnly: the client reads it.
 * - **The query string of a redirect:** a response with `Clear-Site-Data: "cookies"` (or `"*"`)
 *   makes the browser drop the cookie too. A redirect to the same site then gets the token in its
 *   URL, and the client removes it from the address bar.
 * - **The header** (`X-Phem-Clear-History`): the answer of an event, which the client reads with
 *   fetch(), also when the browser drops the cookie.
 *
 * An error response does not clear the history: a handler that fails changes nothing.
 */
final class ClearHistoryListener
{
    /**
     * The name of the cookie, of the query string parameter and of the header (with `X-Phem-`).
     */
    public const COOKIE = 'phem_clear_history';

    public const HEADER = 'X-Phem-Clear-History';

    /**
     * The seconds that the cookie lives: enough for the next page.
     */
    public const MAX_AGE = 60;

    public function __construct(
        private readonly BrowserHistory $history,
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->history->clears()) {
            return;
        }

        $response = $event->getResponse();
        if ($response->getStatusCode() >= 400) {
            return;
        }

        $request = $event->getRequest();
        $token = bin2hex(random_bytes(8));
        $path = '' === $request->getBasePath() ? '/' : $request->getBasePath().'/';

        $response->headers->setCookie(Cookie::create(self::COOKIE)
            ->withValue($token)
            ->withExpires(time() + self::MAX_AGE)
            ->withPath($path)
            ->withSecure($request->isSecure())
            ->withHttpOnly(false)
            ->withRaw()
            ->withSameSite(Cookie::SAMESITE_LAX));
        $response->headers->set(self::HEADER, $token);

        if ($response instanceof RedirectResponse && self::clearsCookies($response) && self::sameSite($response->getTargetUrl(), $request)) {
            $response->setTargetUrl(self::withToken($response->getTargetUrl(), $token));
        }
    }

    private static function clearsCookies(Response $response): bool
    {
        return 1 === preg_match('/"(cookies|\*)"/i', (string) $response->headers->get('Clear-Site-Data'));
    }

    /**
     * A relative URL, or an absolute URL of the host of the request.
     */
    private static function sameSite(string $url, Request $request): bool
    {
        // A browser reads `//host`, `/\host` and `\host` as a URL of another host.
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\') || str_starts_with($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);
        if (false === $parts) {
            return false;
        }

        if (!isset($parts['host'])) {
            return !isset($parts['scheme']);
        }

        return strtolower($parts['host']) === strtolower($request->getHost())
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);
    }

    private static function withToken(string $url, string $token): string
    {
        $fragment = '';
        $hash = strpos($url, '#');
        if (false !== $hash) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }

        return $url.(str_contains($url, '?') ? '&' : '?').self::COOKIE.'='.$token.$fragment;
    }
}
