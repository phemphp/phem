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
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class PreloadListenerTest extends TestCase
{
    public function testTheResponseOfAPreloadSetsNoCookie(): void
    {
        $request = new Request();
        $request->headers->set(PreloadListener::HEADER, '1');

        $response = self::respond($request);

        self::assertSame([], $response->headers->getCookies());
        self::assertSame('text/html', $response->headers->get('Content-Type'));
    }

    public function testAnotherResponseKeepsItsCookies(): void
    {
        $response = self::respond(new Request());

        self::assertCount(1, $response->headers->getCookies());
    }

    public function testASubRequestOfAPreloadKeepsItsCookies(): void
    {
        $request = new Request();
        $request->headers->set(PreloadListener::HEADER, '1');

        $response = self::respond($request, HttpKernelInterface::SUB_REQUEST);

        self::assertCount(1, $response->headers->getCookies());
    }

    private static function respond(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $response = new Response('', 200, ['Content-Type' => 'text/html']);
        $response->headers->setCookie(Cookie::create('PHPSESSID', 'abc'));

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
