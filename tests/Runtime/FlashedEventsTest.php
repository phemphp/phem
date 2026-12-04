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

namespace Phem\Tests\Runtime;

use Phem\Http\FlashedEvents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class FlashedEventsTest extends TestCase
{
    private const EVENTS = [['name' => 'toast', 'detail' => ['message' => 'Saved']], ['name' => 'saved', 'detail' => 7]];

    public function testKeepWritesTheEventsToTheSessionAndSetsTheCookie(): void
    {
        [$request, $session] = self::request();
        $response = new Response();

        new FlashedEvents()->keep($request, $response, self::EVENTS);

        self::assertSame(self::EVENTS, $session->get(FlashedEvents::KEY)['events']);
        self::assertSame([], $session->getFlashBag()->peekAll(), 'not in the flash bag of the application');

        $cookie = self::cookie($response);
        self::assertNotNull($cookie);
        self::assertFalse($cookie->isCleared());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
    }

    public function testKeepAddsTheEventsAfterTheEventsOfAnEarlierRedirect(): void
    {
        [$request, $session] = self::request();
        $flash = new FlashedEvents();

        $flash->keep($request, new Response(), [self::EVENTS[0]]);
        $flash->keep($request, new Response(), [self::EVENTS[1]]);

        self::assertSame(self::EVENTS, $session->get(FlashedEvents::KEY)['events']);
    }

    public function testKeepDropsTheOldEventsOfAnEarlierRedirect(): void
    {
        [$request, $session] = self::request();
        $session->set(FlashedEvents::KEY, ['at' => time() - FlashedEvents::MAX_AGE - 1, 'events' => [self::EVENTS[0]]]);

        new FlashedEvents()->keep($request, new Response(), [self::EVENTS[1]]);

        self::assertSame([self::EVENTS[1]], $session->get(FlashedEvents::KEY)['events']);
    }

    public function testKeepStoresPlainValues(): void
    {
        [$request, $session] = self::request();
        $detail = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['message' => 'Saved'];
            }
        };

        new FlashedEvents()->keep($request, new Response(), [['name' => 'toast', 'detail' => $detail]]);

        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'Saved']]], $session->get(FlashedEvents::KEY)['events']);
    }

    public function testKeepWithNoEventsDoesNotStartTheSession(): void
    {
        [$request, $session] = self::request();
        $response = new Response();

        new FlashedEvents()->keep($request, $response, []);

        self::assertFalse($session->isStarted());
        self::assertNull(self::cookie($response));
    }

    public function testKeepWithNoSessionDropsTheEvents(): void
    {
        $request = new Request();
        $response = new Response();

        new FlashedEvents()->keep($request, $response, self::EVENTS);

        self::assertFalse($request->hasSession());
        self::assertNull(self::cookie($response));
    }

    public function testKeepDropsTheEventsOfAPrefetchAndAFrameRequest(): void
    {
        foreach (['X-Sec-Purpose' => 'prefetch', 'Purpose' => 'prefetch', 'Turbo-Frame' => 'list'] as $name => $value) {
            [$request, $session] = self::request();
            $request->headers->set($name, $value);

            new FlashedEvents()->keep($request, new Response(), self::EVENTS);

            self::assertFalse($session->isStarted(), $name);
        }
    }

    public function testAStatelessRouteDoesNotUseTheSession(): void
    {
        [$request, $session] = self::request();
        $request->attributes->set('_stateless', true);
        $session->set(FlashedEvents::KEY, ['at' => time(), 'events' => self::EVENTS]);
        $session->save();
        $flash = new FlashedEvents();

        $flash->keep($request, new Response(), self::EVENTS);

        self::assertSame([], $flash->take($request));
        self::assertFalse($session->isStarted());
    }

    public function testTakeWithNoCookieDoesNotReadTheSession(): void
    {
        [$request, $session] = self::request(flash: false);

        self::assertSame([], new FlashedEvents()->take($request));
        self::assertFalse($session->isStarted());
    }

    public function testTakeWithNoPreviousSessionDoesNotReadTheSession(): void
    {
        [$request, $session] = self::request(cookie: false);

        self::assertSame([], new FlashedEvents()->take($request));
        self::assertFalse($session->isStarted());
    }

    public function testTakeGivesTheEventsOneTime(): void
    {
        [$request, $session] = self::request();
        $session->set(FlashedEvents::KEY, ['at' => time(), 'events' => self::EVENTS]);
        $flash = new FlashedEvents();

        self::assertSame(self::EVENTS, $flash->take($request));
        self::assertSame([], $flash->take($request));
    }

    public function testTakeDropsOldEvents(): void
    {
        [$request, $session] = self::request();
        $session->set(FlashedEvents::KEY, ['at' => time() - FlashedEvents::MAX_AGE - 1, 'events' => self::EVENTS]);

        self::assertSame([], new FlashedEvents()->take($request));
        self::assertFalse($session->has(FlashedEvents::KEY));
    }

    public function testAPrefetchAndAFrameRequestDoNotTakeTheEvents(): void
    {
        $flash = new FlashedEvents();

        foreach (['X-Sec-Purpose' => 'prefetch', 'Purpose' => 'prefetch', 'Turbo-Frame' => 'list'] as $name => $value) {
            [$request, $session] = self::request();
            $session->set(FlashedEvents::KEY, ['at' => time(), 'events' => self::EVENTS]);
            $request->headers->set($name, $value);

            self::assertSame([], $flash->take($request), $name);
            self::assertSame(self::EVENTS, $session->get(FlashedEvents::KEY)['events'], $name);
        }
    }

    public function testTakeMarksTheRequest(): void
    {
        [$request, $session] = self::request();
        $flash = new FlashedEvents();

        $flash->take($request);

        self::assertFalse($request->attributes->has(FlashedEvents::ATTRIBUTE), 'no events');

        $session->set(FlashedEvents::KEY, ['at' => time(), 'events' => self::EVENTS]);
        $flash->take($request);

        self::assertTrue($request->attributes->get(FlashedEvents::ATTRIBUTE));
    }

    public function testForgetClearsTheCookieOnlyAfterATake(): void
    {
        [$request] = self::request();
        $flash = new FlashedEvents();
        $response = new Response();

        $flash->forget($request, $response);

        self::assertNull(self::cookie($response), 'no take');

        $flash->take($request);
        $flash->forget($request, $response);

        self::assertTrue(self::cookie($response)?->isCleared());
    }

    /**
     * A request with a session, the cookie of the session and the cookie of the events.
     *
     * @return array{Request, Session}
     */
    private static function request(bool $cookie = true, bool $flash = true): array
    {
        $session = new Session(new MockArraySessionStorage());
        $cookies = ($cookie ? [$session->getName() => 'abc'] : []) + ($flash ? [FlashedEvents::COOKIE => '1'] : []);
        $request = new Request(cookies: $cookies);
        $request->setSession($session);

        return [$request, $session];
    }

    private static function cookie(Response $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (FlashedEvents::COOKIE === $cookie->getName()) {
                return $cookie;
            }
        }

        return null;
    }
}
