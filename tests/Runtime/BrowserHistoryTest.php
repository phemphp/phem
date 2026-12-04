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

use Phem\Attribute\Page;
use Phem\BrowserEventDispatcher;
use Phem\BrowserHistory;
use Phem\EventListener\ClearHistoryListener;
use Phem\EventListener\LogoutHistoryListener;
use Phem\EventListener\PrivatePageCacheListener;
use Phem\PhemBundle;
use Phem\Reply;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * The history of the browser after a logout: the cookie that clears the Turbo cache of the tabs
 * (Phem\BrowserHistory), and `no-store` for the pages that used the session.
 */
final class BrowserHistoryTest extends TestCase
{
    public function testAResponseWithNoClearHasNoCookie(): void
    {
        $response = self::clearHistory(new BrowserHistory(), new Request());

        self::assertSame([], $response->headers->getCookies());
    }

    public function testClearSetsTheCookieWithANewTokenEachTime(): void
    {
        $history = new BrowserHistory();
        $history->clear();

        $first = self::cookie(self::clearHistory($history, new Request()));
        $second = self::cookie(self::clearHistory($history, new Request()));

        self::assertSame(1, preg_match('/\A[0-9a-f]{16}\z/', (string) $first->getValue()));
        self::assertNotSame($first->getValue(), $second->getValue());
        self::assertSame('/', $first->getPath());
        self::assertFalse($first->isHttpOnly(), 'the client reads it');
        self::assertFalse($first->isSecure());
        self::assertSame(Cookie::SAMESITE_LAX, $first->getSameSite());
        self::assertEqualsWithDelta(time() + ClearHistoryListener::MAX_AGE, $first->getExpiresTime(), 2);
    }

    public function testTheCookieHasTheBasePathAndIsSecureOnHttps(): void
    {
        $history = new BrowserHistory();
        $history->clear();
        $request = Request::create('https://example.com/app/index.php/logout', server: ['SCRIPT_FILENAME' => '/var/www/app/index.php', 'SCRIPT_NAME' => '/app/index.php']);

        $cookie = self::cookie(self::clearHistory($history, $request));

        self::assertSame('/app/', $cookie->getPath());
        self::assertTrue($cookie->isSecure());
    }

    #[DataProvider('errorStatuses')]
    public function testAnErrorResponseHasNoCookie(int $status): void
    {
        $history = new BrowserHistory();
        $history->clear();

        $response = self::clearHistory($history, new Request(), response: new Response('', $status));

        self::assertSame([], $response->headers->getCookies());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function errorStatuses(): iterable
    {
        yield 'a reload of the page' => [409];
        yield 'a failed handler' => [500];
    }

    public function testARedirectHasTheCookie(): void
    {
        $history = new BrowserHistory();
        $history->clear();

        self::cookie(self::clearHistory($history, new Request(), response: new Response('', 302)));
    }

    public function testTheHeaderHasTheTokenOfTheCookie(): void
    {
        $history = new BrowserHistory();
        $history->clear();

        $response = self::clearHistory($history, new Request());

        self::assertSame(self::cookie($response)->getValue(), $response->headers->get(ClearHistoryListener::HEADER));
    }

    #[DataProvider('clearSiteDataRedirects')]
    public function testARedirectThatClearsTheCookiesHasTheTokenInItsUrl(string $target, string $clearSiteData, string $expected): void
    {
        $history = new BrowserHistory();
        $history->clear();
        $redirect = new RedirectResponse($target, headers: ['Clear-Site-Data' => $clearSiteData]);

        self::clearHistory($history, Request::create('http://example.com/logout'), response: $redirect);

        $token = (string) self::cookie($redirect)->getValue();
        self::assertSame(str_replace('TOKEN', $token, $expected), $redirect->getTargetUrl());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function clearSiteDataRedirects(): iterable
    {
        yield 'a path' => ['/login', '"cookies", "storage"', '/login?phem_clear_history=TOKEN'];
        yield 'all the data' => ['/login', '"*"', '/login?phem_clear_history=TOKEN'];
        yield 'a query and a fragment' => ['/login?next=%2Fhome#form', '"cookies"', '/login?next=%2Fhome&phem_clear_history=TOKEN#form'];
        yield 'the same host' => ['https://example.com/', '"cookies"', 'https://example.com/?phem_clear_history=TOKEN'];
        yield 'another host' => ['https://other.example/', '"cookies"', 'https://other.example/'];
        yield 'a protocol-relative URL' => ['//other.example/', '"cookies"', '//other.example/'];
        yield 'a backslash URL' => ['/\\other.example/', '"cookies"', '/\\other.example/'];
        yield 'no cookies to clear' => ['/login', '"cache", "storage"', '/login'];
    }

    public function testARedirectThatKeepsTheCookiesKeepsItsUrl(): void
    {
        $history = new BrowserHistory();
        $history->clear();
        $redirect = new RedirectResponse('/login');

        self::clearHistory($history, new Request(), response: $redirect);

        self::assertSame('/login', $redirect->getTargetUrl());
    }

    public function testASubRequestHasNoCookie(): void
    {
        $history = new BrowserHistory();
        $history->clear();

        $response = self::clearHistory($history, new Request(), HttpKernelInterface::SUB_REQUEST);

        self::assertSame([], $response->headers->getCookies());
    }

    public function testResetForgetsTheClear(): void
    {
        $history = new BrowserHistory();
        $history->clear();
        $history->reset();

        self::assertFalse($history->clears());
    }

    public function testClearHistoryOfAReplyClearsTheHistory(): void
    {
        $history = new BrowserHistory();

        new Reply(new BrowserEventDispatcher(), $history)->clearHistory();

        self::assertTrue($history->clears());
    }

    public function testALogoutClearsTheHistory(): void
    {
        $history = new BrowserHistory();

        new LogoutHistoryListener($history)->onLogout(new LogoutEvent(new Request(), null));

        self::assertTrue($history->clears());
    }

    public function testAPageThatUsedTheSessionGetsNoStore(): void
    {
        $request = self::pageRequest();
        $request->getSession()->get('user');

        $response = self::privatePage($request);

        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testNoStoreKeepsTheHeadersOfTheSessionListener(): void
    {
        $request = self::pageRequest();
        $request->getSession()->get('user');
        $response = new Response();
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('must-revalidate');

        self::privatePage($request, $response);

        self::assertSame('max-age=0, must-revalidate, no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testAPageWithNoAutoCacheControlKeepsItsCacheControl(): void
    {
        $request = self::pageRequest();
        $request->getSession()->get('user');
        $response = new Response();
        $response->setPublic();
        $response->setMaxAge(60);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        self::privatePage($request, $response);

        self::assertSame('max-age=60, public', $response->headers->get('Cache-Control'));
    }

    public function testAPageThatDidNotUseTheSessionHasNoNoStore(): void
    {
        self::assertFalse(self::privatePage(self::pageRequest())->headers->hasCacheControlDirective('no-store'));
        self::assertFalse(self::privatePage(self::pageRequest(session: false))->headers->hasCacheControlDirective('no-store'));
    }

    public function testARouteThatIsNotAPageHasNoNoStore(): void
    {
        $request = self::pageRequest(page: null);
        $request->getSession()->get('user');

        self::assertFalse(self::privatePage($request)->headers->hasCacheControlDirective('no-store'));
    }

    public function testAnOfflinePageHasNoNoStore(): void
    {
        $request = self::pageRequest();
        $request->attributes->set(Page::OFFLINE, true);
        $request->getSession()->get('user');

        self::assertFalse(self::privatePage($request)->headers->hasCacheControlDirective('no-store'), 'the service worker keeps it');
    }

    public function testASubRequestHasNoNoStore(): void
    {
        $request = self::pageRequest();
        $request->getSession()->get('user');

        self::assertFalse(self::privatePage($request, type: HttpKernelInterface::SUB_REQUEST)->headers->hasCacheControlDirective('no-store'));
    }

    public function testTheServices(): void
    {
        $container = self::load([]);

        self::assertSame(BrowserHistory::class, $container->getDefinition('phem.browser_history')->getClass());
        self::assertSame('phem.browser_history', (string) $container->getAlias(BrowserHistory::class));
        self::assertSame(ClearHistoryListener::class, $container->getDefinition('phem.listener.clear_history')->getClass());
        self::assertSame(LogoutHistoryListener::class, $container->getDefinition('phem.listener.logout_history')->getClass());
        self::assertSame([['event' => LogoutEvent::class, 'method' => 'onLogout']], $container->getDefinition('phem.listener.logout_history')->getTag('kernel.event_listener'));
        self::assertSame([['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -999]], $container->getDefinition('phem.listener.private_page_cache')->getTag('kernel.event_listener'));
    }

    public function testPrivatePagesNoStoreFalseRemovesTheListener(): void
    {
        self::assertFalse(self::load(['private_pages_no_store' => false])->hasDefinition('phem.listener.private_page_cache'));
    }

    private static function clearHistory(BrowserHistory $history, Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, Response $response = new Response()): Response
    {
        new ClearHistoryListener($history)->onKernelResponse(new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $type, $response));

        return $response;
    }

    private static function cookie(Response $response): Cookie
    {
        $cookies = $response->headers->getCookies();
        self::assertCount(1, $cookies);
        self::assertSame(ClearHistoryListener::COOKIE, $cookies[0]->getName());

        return $cookies[0];
    }

    private static function pageRequest(?string $page = 'App\Ui\AccountPage', bool $session = true): Request
    {
        $request = new Request();
        if (null !== $page) {
            $request->attributes->set('_phem_page', $page);
        }

        if ($session) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }

        return $request;
    }

    private static function privatePage(Request $request, Response $response = new Response(), int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        new PrivatePageCacheListener()->onKernelResponse(new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $type, $response));

        return $response;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = new PhemBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
