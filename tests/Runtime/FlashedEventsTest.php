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

use Phem\EventListener\PreloadListener;
use Phem\Http\FlashedEvents;
use Phem\Http\FlashTypes;
use Phem\Http\SessionRelease;
use Phem\Toast;
use Phem\ToastType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class FlashedEventsTest extends TestCase
{
    private const EVENTS = [['name' => 'toast', 'detail' => ['message' => 'Saved', 'type' => 'success']], ['name' => 'saved', 'detail' => 7]];

    public function testKeepAddsTheToastsToTheFlashBagAndTheOtherEventsToTheSession(): void
    {
        [$request, $session] = self::request();

        new FlashedEvents()->keep($request, self::EVENTS);

        self::assertEquals(['success' => [new Toast('Saved', ToastType::Success)]], $session->getFlashBag()->peekAll(), 'no event that app.flashes cannot show');
        self::assertSame([self::EVENTS[1]], $session->get(FlashedEvents::EVENTS)['events']);
    }

    public function testKeepAddsTheEventsAfterTheEventsOfAnEarlierRedirect(): void
    {
        [$request, $session] = self::request();
        $flash = new FlashedEvents();

        $flash->keep($request, [['name' => 'announce', 'detail' => ['message' => 'Welcome']]]);
        $flash->keep($request, [self::EVENTS[1]]);

        self::assertSame([['name' => 'announce', 'detail' => ['message' => 'Welcome']], self::EVENTS[1]], $session->get(FlashedEvents::EVENTS)['events']);
    }

    public function testKeepAddsAToastWithNoTypeToTheInfoType(): void
    {
        [$request, $session] = self::request();

        new FlashedEvents()->keep($request, [['name' => 'toast', 'detail' => 'Plain'], ['name' => 'toast', 'detail' => ['message' => '']]]);

        self::assertEquals(['info' => [new Toast('Plain')]], $session->getFlashBag()->peekAll(), 'a toast with no message shows nothing');
    }

    public function testKeepAddsTheToastsAfterTheToastsOfAnEarlierRedirect(): void
    {
        [$request, $session] = self::request();
        $flash = new FlashedEvents();

        $flash->keep($request, [['name' => 'toast', 'detail' => ['message' => 'Welcome', 'type' => 'success']]]);
        $flash->keep($request, [self::EVENTS[0]]);

        self::assertEquals([new Toast('Welcome', ToastType::Success), new Toast('Saved', ToastType::Success)], $session->getFlashBag()->peek('success'));
    }

    public function testKeepStoresPlainValues(): void
    {
        [$request, $session] = self::request();
        $detail = new class implements \JsonSerializable {
            /**
             * @return array{id: int}
             */
            public function jsonSerialize(): array
            {
                return ['id' => 7];
            }
        };

        new FlashedEvents()->keep($request, [['name' => 'saved', 'detail' => $detail]]);

        self::assertSame([['name' => 'saved', 'detail' => ['id' => 7]]], $session->get(FlashedEvents::EVENTS)['events']);
    }

    public function testKeepWithNoEventsDoesNotStartTheSession(): void
    {
        [$request, $session] = self::request();

        new FlashedEvents()->keep($request, []);

        self::assertFalse($session->isStarted());
    }

    public function testKeepWithNoSessionDropsTheEvents(): void
    {
        $request = new Request();

        new FlashedEvents()->keep($request, self::EVENTS);

        self::assertFalse($request->hasSession());
    }

    public function testKeepDropsTheEventsOfAPrefetchAPreloadAFrameRequestAndAStatelessRoute(): void
    {
        foreach (['X-Sec-Purpose' => 'prefetch', 'Purpose' => 'prefetch', PreloadListener::HEADER => '1', 'Turbo-Frame' => 'list', '_stateless' => true] as $name => $value) {
            [$request, $session] = self::request();
            if (true === $value) {
                $request->attributes->set($name, true);
            } else {
                $request->headers->set($name, $value);
            }

            new FlashedEvents()->keep($request, self::EVENTS);

            self::assertFalse($session->isStarted(), $name);
        }
    }

    public function testAnAsyncHandlerThatStreamsKeepsTheEventsInTheSessionOfTheBrowser(): void
    {
        foreach ([true, false] as $cookie) {
            [$request, $session] = self::request(cookie: $cookie, flash: false);
            $release = new SessionRelease();
            $release->beforeHeaders($request);
            $release->onHeaders($request, new Response());

            new FlashedEvents()->keep($request, self::EVENTS);

            self::assertSame($cookie, $session->isStarted(), $cookie ? 'the session opens' : 'the browser cannot get a new session');
        }
    }

    public function testTakeGivesTheEventsOneTime(): void
    {
        [$request] = self::request(self::EVENTS);
        $flash = new FlashedEvents();

        self::assertSame([self::EVENTS[1], self::EVENTS[0]], $flash->take($request), 'the events, then the toasts');
        self::assertSame([], $flash->take($request));
    }

    public function testTakeDropsOldEvents(): void
    {
        [$request, $session] = self::request();
        $session->set(FlashedEvents::EVENTS, ['at' => time() - FlashedEvents::MAX_AGE - 1, 'events' => [self::EVENTS[1]]]);

        self::assertSame([], new FlashedEvents()->take($request));
        self::assertFalse($session->has(FlashedEvents::EVENTS));
    }

    public function testKeepDropsTheOldEventsOfAnEarlierRedirect(): void
    {
        [$request, $session] = self::request();
        $session->set(FlashedEvents::EVENTS, ['at' => time() - FlashedEvents::MAX_AGE - 1, 'events' => [['name' => 'announce', 'detail' => 'Old']]]);

        new FlashedEvents()->keep($request, [self::EVENTS[1]]);

        self::assertSame([self::EVENTS[1]], $session->get(FlashedEvents::EVENTS)['events']);
    }

    public function testTakeGivesTheFlashesOfTheApplication(): void
    {
        [$request, $session] = self::request();
        $bag = $session->getFlashBag();
        $bag->add('error', 'Your link has expired.');
        $bag->add('success', ['message' => 'Import done', 'title' => 'CSV', 'duration' => 0]);
        $bag->add('warning', ['message' => 'Odd', 'type' => 'error']);
        $bag->add('notice', 'Logged out.');
        $bag->add('alert', 'For Twig only.');

        self::assertSame([
            ['name' => 'toast', 'detail' => ['message' => 'Your link has expired.', 'type' => 'error']],
            ['name' => 'toast', 'detail' => ['message' => 'Import done', 'type' => 'success', 'duration' => 0, 'title' => 'CSV']],
            ['name' => 'toast', 'detail' => ['message' => 'Odd', 'type' => 'error']],
            ['name' => 'toast', 'detail' => ['message' => 'Logged out.', 'type' => 'info']],
        ], new FlashedEvents(new FlashTypes(['notice' => 'info']))->take($request));
        self::assertSame(['alert' => ['For Twig only.']], $bag->peekAll(), 'the other types stay for Twig');
    }

    public function testTakeSkipsAValueThatIsNotAToast(): void
    {
        [$request, $session] = self::request();
        $session->getFlashBag()->add('error', 42);
        $session->set(FlashedEvents::EVENTS, ['at' => time(), 'events' => ['not an event', ['detail' => 7]]]);

        self::assertSame([], new FlashedEvents()->take($request));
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

    public function testTakeReadsAStartedSessionWithNoCookie(): void
    {
        [$request, $session] = self::request(flash: false);
        $session->getFlashBag()->add('success', 'Profile saved.');

        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'Profile saved.', 'type' => 'success']]], new FlashedEvents()->take($request));
    }

    public function testAPrefetchAPreloadAFrameRequestAndAStatelessRouteDoNotTakeTheEvents(): void
    {
        $flash = new FlashedEvents();

        foreach (['X-Sec-Purpose' => 'prefetch', 'Purpose' => 'prefetch', PreloadListener::HEADER => '1', 'Turbo-Frame' => 'list', '_stateless' => true] as $name => $value) {
            [$request, $session] = self::request(self::EVENTS);
            if (true === $value) {
                $request->attributes->set($name, true);
            } else {
                $request->headers->set($name, $value);
            }

            self::assertSame([], $flash->take($request), $name);
            self::assertCount(1, $session->getFlashBag()->peekAll(), $name);
            self::assertCount(1, $session->get(FlashedEvents::EVENTS)['events'], $name);
        }
    }

    public function testMarkSetsTheCookieWhenEventsWait(): void
    {
        [$request, $session] = self::request(flash: false);
        $flash = new FlashedEvents();
        $response = new Response();

        $flash->mark($request, $response);

        self::assertNull(self::cookie($response), 'no started session');

        $session->getFlashBag()->add('alert', 'For Twig only.');
        $flash->mark($request, $response);

        self::assertNull(self::cookie($response), 'no browser event');

        $session->getFlashBag()->add('success', 'Saved');
        $flash->mark($request, $response);

        $cookie = self::cookie($response);
        self::assertNotNull($cookie);
        self::assertFalse($cookie->isCleared());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
    }

    public function testMarkSkipsAStatelessRoute(): void
    {
        [$request, $session] = self::request(flash: false);
        $session->getFlashBag()->add('success', 'Saved');
        $request->attributes->set('_stateless', true);
        $response = new Response();

        new FlashedEvents()->mark($request, $response);

        self::assertNull(self::cookie($response));
    }

    public function testMarkAheadSetsTheCookieBeforeTheEventsWait(): void
    {
        [$request] = self::request(flash: false);
        $response = new Response();

        new FlashedEvents()->markAhead($request, $response);

        $cookie = self::cookie($response);
        self::assertNotNull($cookie, 'a #[Streamed] handler can keep toasts after the headers');
        self::assertFalse($cookie->isCleared());

        $stateless = new Response();
        $request->attributes->set('_stateless', true);
        new FlashedEvents()->markAhead($request, $stateless);

        self::assertNull(self::cookie($stateless));
        $none = new Response();
        new FlashedEvents()->markAhead(new Request(), $none);
        self::assertNull(self::cookie($none), 'no session');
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

    public function testForgetWithNoCookieSetsNone(): void
    {
        [$request, $session] = self::request(flash: false);
        $session->getFlashBag()->add('success', 'Saved');
        $flash = new FlashedEvents();
        $response = new Response();

        $flash->take($request);
        $flash->forget($request, $response);

        self::assertNull(self::cookie($response));
    }

    /**
     * A request with a session, the cookie of the session and the cookie of the events. The
     * events wait in the flash bag of the session, which is not started.
     *
     * @param list<array{name: string, detail: mixed}> $events
     *
     * @return array{Request, Session}
     */
    private static function request(array $events = [], bool $cookie = true, bool $flash = true): array
    {
        $storage = new MockArraySessionStorage();
        $session = new Session($storage);

        if ([] !== $events) {
            $request = new Request();
            $request->setSession($session);
            new FlashedEvents()->keep($request, $events);
            $session->save();
            $session = new Session($storage);
        }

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
