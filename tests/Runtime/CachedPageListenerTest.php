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

use Phem\Attribute\Cache;
use Phem\Cache\PageCacheTags;
use Phem\EventListener\CachedPageListener;
use Phem\Http\StatelessAuthentication;
use Phem\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CachedPageListenerTest extends TestCase
{
    public function testACachedPageIsPublicWithItsTags(): void
    {
        $event = self::event();

        new CachedPageListener()->onKernelResponse($event);

        self::assertSame('public, s-maxage=60', $event->getResponse()->headers->get('Cache-Control'));
        self::assertSame('phem:a, phem:b', $event->getResponse()->headers->get('Surrogate-Key'));
    }

    public function testAHeadRequestIsPublicToo(): void
    {
        $event = self::event(method: 'HEAD');

        new CachedPageListener()->onKernelResponse($event);

        self::assertSame('public, s-maxage=60', $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testASubRequestGetsNoCacheHeaders(): void
    {
        $event = self::event(type: HttpKernelInterface::SUB_REQUEST);

        new CachedPageListener()->onKernelResponse($event);

        self::assertFalse($event->getResponse()->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testAResponseWithACookieThrowsInDebug(): void
    {
        $event = self::event();
        $event->getResponse()->headers->setCookie(Cookie::create('REMEMBERME', 'token'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "App\Ui\PostPage" has #[Cache], but its response sets the cookies "REMEMBERME" for one visitor');

        new CachedPageListener(debug: true)->onKernelResponse($event);
    }

    public function testAResponseWithACookieStaysOutOfTheCacheInProduction(): void
    {
        $event = self::event();
        $event->getResponse()->headers->setCookie(Cookie::create('locale', 'fr'));
        $logger = new RecordingLogger();

        new CachedPageListener(logger: $logger)->onKernelResponse($event);

        self::assertFalse($event->getResponse()->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $event->getResponse()->headers->get('Cache-Control'));
        self::assertCount(1, $logger->logs);
        self::assertStringContainsString('sets the cookies "locale"', $logger->logs[0]);
    }

    public function testAMaxAgeOverTheStateMaxAgeStaysOutOfTheCacheInProduction(): void
    {
        $event = self::event(maxAge: 7200);
        $logger = new RecordingLogger();

        new CachedPageListener(stateMaxAge: 3600, logger: $logger)->onKernelResponse($event);

        self::assertFalse($event->getResponse()->headers->has('Surrogate-Key'));
        self::assertStringContainsString('has #[Cache(maxAge: 7200)], but a state is valid for 3600 seconds', $logger->logs[0] ?? '');
    }

    public function testAStateThatNeverExpiresTakesAnyMaxAge(): void
    {
        $event = self::event(maxAge: 86400);

        new CachedPageListener(stateMaxAge: 0, debug: true)->onKernelResponse($event);

        self::assertSame('public, s-maxage=86400', $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testTheTagsSeparatorIsAnOption(): void
    {
        $event = self::event();

        new CachedPageListener(separator: ' ')->onKernelResponse($event);

        self::assertSame('phem:a phem:b', $event->getResponse()->headers->get('Surrogate-Key'));
    }

    public function testARequestOfAStatelessFirewallThrowsInDebug(): void
    {
        $event = self::event();
        $event->getRequest()->attributes->set('_stateless', true);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'api'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "App\Ui\PostPage" has #[Cache], but a stateless firewall authenticated the request');

        new CachedPageListener(debug: true, stateless: new StatelessAuthentication($tokens))->onKernelResponse($event);
    }

    public function testARequestOfAStatelessFirewallStaysOutOfTheCacheInProduction(): void
    {
        $event = self::event();
        $event->getRequest()->attributes->set('_stateless', true);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'api'));
        $logger = new RecordingLogger();

        new CachedPageListener(logger: $logger, stateless: new StatelessAuthentication($tokens))->onKernelResponse($event);

        self::assertFalse($event->getResponse()->headers->has('Surrogate-Key'));
        self::assertStringContainsString('a stateless firewall authenticated the request', $logger->logs[0] ?? '');
    }

    public function testTheTokenOfAStatefulFirewallIsNotRead(): void
    {
        $event = self::event();
        $tokens = new TokenStorage();
        // A lazy firewall: getToken() would log the user in (for example with a remember-me cookie).
        $tokens->setInitializer(static fn () => throw new \LogicException('The lazy firewall must not authenticate.'));

        new CachedPageListener(debug: true, stateless: new StatelessAuthentication($tokens))->onKernelResponse($event);

        self::assertSame('public, s-maxage=60', $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testAnAuthorizationHeaderWithNoStatelessFirewallIsPublic(): void
    {
        $event = self::event();
        // For example the basic auth of a proxy in front of a staging server.
        $event->getRequest()->headers->set('Authorization', 'Basic c3RhZ2luZzpzZWNyZXQ=');

        new CachedPageListener(debug: true, stateless: new StatelessAuthentication(new TokenStorage()))->onKernelResponse($event);

        self::assertSame('public, s-maxage=60', $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testAnAnonymousRequestIsPublic(): void
    {
        $event = self::event();

        new CachedPageListener(debug: true, stateless: new StatelessAuthentication(new TokenStorage()))->onKernelResponse($event);

        self::assertSame('public, s-maxage=60', $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testAMaxAgeOverHalfTheStateMaxAgeThrowsInDebug(): void
    {
        $event = self::event(maxAge: 3600);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Give a maxAge of 1800 or less (half of phem.state_max_age).');

        new CachedPageListener(stateMaxAge: 3600, debug: true)->onKernelResponse($event);
    }

    public function testAMaxAgeOfHalfTheStateMaxAgeIsPublic(): void
    {
        $event = self::event(maxAge: 1800);

        new CachedPageListener(stateMaxAge: 3600, debug: true)->onKernelResponse($event);

        self::assertSame('public, s-maxage=1800', $event->getResponse()->headers->get('Cache-Control'));
    }

    private static function event(string $method = 'GET', int $type = HttpKernelInterface::MAIN_REQUEST, int $maxAge = 60): ResponseEvent
    {
        $request = Request::create('/posts/hello', $method);
        $request->attributes->set('_phem_page', 'App\Ui\PostPage');
        $request->attributes->set(PageCacheTags::ATTRIBUTE, [new Cache(maxAge: $maxAge), ['phem:a', 'phem:b']]);

        return new ResponseEvent(new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        }, $request, $type, new Response('ok'));
    }
}
