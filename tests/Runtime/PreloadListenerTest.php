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
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class PreloadListenerTest extends TestCase
{
    public function testAPreloadDoesNotStartASessionInTheBrowser(): void
    {
        $response = self::respond(self::preload());

        self::assertSame(['REMEMBERME'], self::names($response));
        self::assertSame('text/html', $response->headers->get('Content-Type'));
    }

    /** A remember-me login or a new session id: the server already keeps the change. */
    public function testAPreloadOfABrowserWithASessionKeepsItsCookies(): void
    {
        $response = self::respond(self::preload(['MOCKSESSID' => 'old']));

        self::assertSame(['MOCKSESSID', 'REMEMBERME'], self::names($response));
    }

    /** The preloaded page left the session empty: Symfony clears its cookie. */
    public function testAPreloadDoesNotEndTheSessionOfTheBrowser(): void
    {
        $response = self::respond(self::preload(['MOCKSESSID' => 'old']), cleared: true);

        self::assertSame(['REMEMBERME'], self::names($response));
    }

    public function testAnotherResponseKeepsItsCookies(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        self::assertSame(['MOCKSESSID', 'REMEMBERME'], self::names(self::respond($request)));
    }

    public function testASubRequestOfAPreloadKeepsItsCookies(): void
    {
        $response = self::respond(self::preload(), HttpKernelInterface::SUB_REQUEST);

        self::assertSame(['MOCKSESSID', 'REMEMBERME'], self::names($response));
    }

    /**
     * @param array<string, string> $cookies
     */
    private static function preload(array $cookies = []): Request
    {
        $request = Request::create('/', cookies: $cookies);
        $request->headers->set(PreloadListener::HEADER, '1');
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    /**
     * @return list<string>
     */
    private static function names(Response $response): array
    {
        return array_map(static fn (Cookie $cookie): string => $cookie->getName(), $response->headers->getCookies());
    }

    private static function respond(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $cleared = false): Response
    {
        $response = new Response('', 200, ['Content-Type' => 'text/html']);
        if ($cleared) {
            $response->headers->clearCookie('MOCKSESSID');
        } else {
            $response->headers->setCookie(Cookie::create('MOCKSESSID', 'abc'));
        }

        $response->headers->setCookie(Cookie::create('REMEMBERME', 'token'));

        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };

        (new PreloadListener())->onKernelResponse(new ResponseEvent($kernel, $request, $type, $response));

        return $response;
    }
}
