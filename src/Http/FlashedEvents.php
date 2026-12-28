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
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * The browser events for a later request: the events of the `mount()` of a page that redirects,
 * and the toasts that the application adds with `addFlash()`. The toasts are in the flash bag of
 * the session (see FlashTypes), so a Twig page shows them with `app.flashes`. The other browser
 * events (an announcement, a custom event) are in a session attribute: a Twig page cannot show
 * them, and `app.flashes` with no types would list them. The next page render takes them (see
 * PageRenderer), and so does the answer of an event with handlers (see
 * Phem\Controller\EventController).
 *
 * A short-lived cookie marks the browser that has toasts waiting (see
 * Phem\EventListener\FlashMarkListener), so a page reads the flash bag only then, or when the
 * request already started the session: the other pages of a visitor with a session cookie do
 * not use the session, and they stay public.
 *
 * @internal
 */
final class FlashedEvents
{
    /**
     * The cookie that marks a browser with toasts in the flash bag.
     */
    public const COOKIE = 'phem_flash';

    /**
     * The session attribute of the browser events that are not toasts.
     */
    public const EVENTS = '_phem_events';

    /**
     * The request attribute of a page that shows browser events (see PwaPageCacheListener).
     */
    public const ATTRIBUTE = '_phem_flashed';

    /**
     * The life of the cookie in seconds, and of the browser events that are not toasts: older
     * events are dropped, so they never fire on an unrelated page later. After it, the toasts
     * stay in the flash bag, as all the flashes do, and the next page that reads the flash bag
     * shows them.
     */
    public const MAX_AGE = 60;

    /**
     * The request attribute of a request with the cookie that read the flash bag: its response
     * clears the cookie.
     */
    private const READ = '_phem_flash_read';

    public function __construct(
        private readonly FlashTypes $types = new FlashTypes(),
    ) {
    }

    /**
     * Keeps the events for the next request: the toasts in the flash bag, after the toasts of an
     * earlier redirect, and the other events in the session. With no events, the session does
     * not start. With no session, the events are dropped, and so are the events of a prefetch
     * (the browser can keep its response and never show the next page), of a Turbo Frame
     * request (the next page renders in the frame, with no root element), of a stateless route, and
     * of an #[Async] handler that streams (its session does not open again).
     *
     * @param list<array{name: string, detail: mixed}> $events
     */
    public function keep(Request $request, array $events): void
    {
        if ([] === $events || !$request->hasSession() || self::skips($request) || !SessionRelease::canOpen($request)) {
            return;
        }

        $session = $request->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        // The session keeps plain values, as the JSON answer of an event: no objects.
        /** @var list<array{name: string, detail: mixed}> $events */
        $events = json_decode(json_encode($events, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $others = [];
        foreach ($events as $event) {
            if ('toast' !== $event['name']) {
                $others[] = $event;
            } elseif (null !== $flash = $this->types->flash($event['detail'])) {
                $session->getFlashBag()->add(...$flash);
            }
        }

        if ([] !== $others) {
            $session->set(self::EVENTS, ['at' => time(), 'events' => [...self::events($session->get(self::EVENTS)), ...$others]]);
        }
    }

    /**
     * Takes the browser events, one time: the events of the session, then the toasts of the flash
     * bag, in the order of their types. A request reads the session only when it has the cookie
     * or when it already used the session. A prefetch, a preload, a Turbo Frame request and a
     * stateless route do not read it.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    public function take(Request $request): array
    {
        $session = $this->session($request);
        if (null === $session) {
            return [];
        }

        if ($request->cookies->has(self::COOKIE)) {
            $request->attributes->set(self::READ, true);
        }

        $events = $session->has(self::EVENTS) ? self::events($session->remove(self::EVENTS)) : [];
        $bag = $session->getFlashBag();
        foreach (array_keys($bag->peekAll()) as $type) {
            if (!$this->types->owns($type)) {
                continue;
            }

            foreach ($bag->get($type) as $value) {
                if (null !== $event = $this->types->event($type, $value)) {
                    $events[] = $event;
                }
            }
        }

        return $events;
    }

    /**
     * Sets the cookie when the session has browser events, so the next page reads it. A session
     * that this request did not use got no events.
     */
    public function mark(Request $request, Response $response): void
    {
        if (!SessionUse::used($request) || SessionRelease::isReleased($request) || $request->attributes->getBoolean('_stateless')) {
            return;
        }

        $session = $request->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface || !$this->waits($session)) {
            return;
        }

        $response->headers->setCookie(self::cookie($request));
    }

    /**
     * Sets the cookie before the events are known: the response of a #[Streamed] handler sends
     * its headers before the handler runs (see Phem\Http\EventStream), and a redirect out of the
     * pages keeps the toasts in the session then (see keep()).
     */
    public function markAhead(Request $request, Response $response): void
    {
        if (!$request->hasSession() || self::skips($request) || !SessionRelease::canOpen($request)) {
            return;
        }

        $response->headers->setCookie(self::cookie($request));
    }

    /**
     * Clears the cookie when the request read the flash bag.
     */
    public function forget(Request $request, Response $response): void
    {
        if (true !== $request->attributes->get(self::READ)) {
            return;
        }

        $response->headers->clearCookie(self::COOKIE, self::path($request), null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
    }

    /**
     * The session, when the request can read it with no cost: the request already used the
     * session (its response is private), or the cookie says that browser events wait.
     */
    private function session(Request $request): ?FlashBagAwareSessionInterface
    {
        if (!$request->hasSession() || self::skips($request)) {
            return null;
        }

        $session = $request->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return null;
        }

        if (!SessionUse::used($request) && !($request->cookies->has(self::COOKIE) && $request->hasPreviousSession())) {
            return null;
        }

        // The next event or page takes them: a read would wait for the other requests of the user.
        if (SessionRelease::isReleased($request)) {
            return null;
        }

        return $session;
    }

    /**
     * Whether the session has a browser event: an event, or a toast in the flash bag.
     */
    private function waits(FlashBagAwareSessionInterface $session): bool
    {
        if ($session->has(self::EVENTS)) {
            return true;
        }

        foreach ($session->getFlashBag()->peekAll() as $type => $values) {
            if ([] !== $values && $this->types->owns($type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The browser events of the session value, or none when they are older than MAX_AGE.
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private static function events(mixed $value): array
    {
        if (!\is_array($value) || !\is_int($value['at'] ?? null) || !\is_array($value['events'] ?? null) || time() - $value['at'] > self::MAX_AGE) {
            return [];
        }

        $events = [];
        foreach ($value['events'] as $event) {
            if (\is_array($event) && \is_string($event['name'] ?? null)) {
                $events[] = ['name' => $event['name'], 'detail' => $event['detail'] ?? null];
            }
        }

        return $events;
    }

    /**
     * The path of the cookie: the base path of the application.
     */
    /**
     * The cookie that tells the next request to read the session (see take()).
     */
    private static function cookie(Request $request): Cookie
    {
        return Cookie::create(self::COOKIE)
            ->withValue('1')
            ->withExpires(time() + self::MAX_AGE)
            ->withPath(self::path($request))
            ->withSecure($request->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);
    }

    private static function path(Request $request): string
    {
        return '' === $request->getBasePath() ? '/' : $request->getBasePath().'/';
    }

    /**
     * A request that does not use the events: a prefetch of a link and a preload of a
     * `phem:prefetch="mount"` link (the browser can keep the response and never show it), a
     * Turbo Frame request, and a stateless route (it must not use the session).
     */
    private static function skips(Request $request): bool
    {
        return Prefetch::is($request)
            || $request->headers->has('Turbo-Frame')
            || $request->attributes->getBoolean('_stateless');
    }
}
