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

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The browser events of a page-load redirect, in the session: the `mount()` of a page that
 * redirects keeps them, and the next page render takes them (see PageRenderer).
 *
 * A short-lived cookie marks the browser that has events waiting, so a page reads the session
 * only then: the other pages of a visitor with a session cookie do not use the session, and
 * they stay public. The events are in their own session attribute, not in the flash bag of the
 * application (`app.flashes`).
 *
 * @internal
 */
final class FlashedEvents
{
    /**
     * The session attribute of the events.
     */
    public const KEY = '_phem_flash';

    /**
     * The cookie that marks a browser with events in the session.
     */
    public const COOKIE = 'phem_flash';

    /**
     * The request attribute of a request that took events (see PwaPageCacheListener).
     */
    public const ATTRIBUTE = '_phem_flashed';

    /**
     * The longest time in seconds between the redirect and the next page: older events are
     * dropped, so they never show on an unrelated page later.
     */
    public const MAX_AGE = 60;

    /**
     * The request attribute of a request that read the session: its response clears the cookie.
     */
    private const READ = '_phem_flash_read';

    /**
     * Keeps the events for the next page, after the events of an earlier redirect that no page
     * took yet (a chain of redirects). With no events, the session does not start. With no
     * session, the events are dropped, and so are the events of a prefetch (the browser can
     * keep its response and never show the next page), of a Turbo Frame request (the next
     * page renders in the frame, with no root element) and of a stateless route.
     *
     * @param list<array{name: string, detail: mixed}> $events
     */
    public function keep(Request $request, Response $response, array $events): void
    {
        if ([] === $events || !$request->hasSession() || self::skips($request)) {
            return;
        }

        // The session keeps plain values, as the JSON answer of an event: no objects.
        /** @var list<array{name: string, detail: mixed}> $events */
        $events = json_decode(json_encode($events, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $session = $request->getSession();
        $session->set(self::KEY, ['at' => time(), 'events' => [...self::fresh($session->get(self::KEY)), ...$events]]);

        $response->headers->setCookie(Cookie::create(self::COOKIE)
            ->withValue('1')
            ->withExpires(time() + self::MAX_AGE)
            ->withPath(self::path($request))
            ->withSecure($request->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX));
    }

    /**
     * Takes the events of the previous page, one time. Only a request with the cookie reads the
     * session. A prefetch, a Turbo Frame request and a stateless route do not read it.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    public function take(Request $request): array
    {
        if (!$request->cookies->has(self::COOKIE) || !$request->hasPreviousSession() || self::skips($request)) {
            return [];
        }

        $request->attributes->set(self::READ, true);

        $events = self::fresh($request->getSession()->remove(self::KEY));
        if ([] !== $events) {
            $request->attributes->set(self::ATTRIBUTE, true);
        }

        return $events;
    }

    /**
     * Clears the cookie when the request took the events.
     */
    public function forget(Request $request, Response $response): void
    {
        if (true !== $request->attributes->get(self::READ)) {
            return;
        }

        $response->headers->clearCookie(self::COOKIE, self::path($request), null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
    }

    /**
     * The events of a session value, or none when they are older than MAX_AGE.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private static function fresh(mixed $value): array
    {
        if (!\is_array($value) || !\is_int($value['at'] ?? null) || !\is_array($value['events'] ?? null) || time() - $value['at'] > self::MAX_AGE) {
            return [];
        }

        /** @var list<array{name: string, detail: mixed}> */
        return array_values($value['events']);
    }

    /**
     * The path of the cookie: the base path of the application.
     */
    private static function path(Request $request): string
    {
        return '' === $request->getBasePath() ? '/' : $request->getBasePath().'/';
    }

    /**
     * A request that does not use the events: a prefetch of a link (the browser can keep the
     * response and never show it), a Turbo Frame request, and a stateless route (it must not use
     * the session).
     */
    private static function skips(Request $request): bool
    {
        return 'prefetch' === $request->headers->get('X-Sec-Purpose')
            || 'prefetch' === $request->headers->get('Purpose')
            || $request->headers->has('Turbo-Frame')
            || $request->attributes->getBoolean('_stateless');
    }
}
