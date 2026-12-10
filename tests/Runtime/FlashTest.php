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
use Phem\Test\Internal\StreamedContent;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The browser events of a page-load redirect: the flash bag of the session keeps them, and the
 * next page renders them in `data-phem-flash` (see Phem\Http\FlashedEvents). The toasts that a
 * Symfony controller adds with `addFlash()` show on a Phem page, and a Twig page shows the toasts
 * of Phem with `app.flashes` (see Phem\Tests\Fixtures\FlashController).
 */
final class FlashTest extends TestCase
{
    use FixtureApp;

    private const FLASH = 'data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Your cart is empty.&quot;,&quot;type&quot;:&quot;warning&quot;}}]"';

    /**
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->kernel = new TestKernel('flash', true);
        $this->kernel->boot();
    }

    public function testAMountThatRedirectsKeepsItsToastsForTheNextPage(): void
    {
        $guard = $this->visit('/flash/guard');

        self::assertSame(302, $guard->getStatusCode());
        self::assertSame('/flash/shop', $guard->headers->get('Location'));

        $shop = $this->visit('/flash/shop');

        self::assertSame(200, $shop->getStatusCode());
        self::assertStringContainsString(self::FLASH, (string) $shop->getContent());
        self::assertSame(1, preg_match('/<div id="phem-root"[^>]*>/', (string) $shop->getContent(), $root));
        self::assertStringContainsString(self::FLASH, $root[0], 'on the root element');
    }

    public function testTheNextPageShowsTheEventsOneTime(): void
    {
        $this->visit('/flash/guard');
        $this->visit('/flash/shop');

        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/shop')->getContent());
    }

    public function testTheNextPageClearsTheCookieAndTheLaterPagesDoNotUseTheSession(): void
    {
        $guard = $this->visit('/flash/guard');

        self::assertContains(FlashedEvents::COOKIE, array_map(static fn (Cookie $cookie): string => $cookie->getName(), $guard->headers->getCookies()));

        $shop = $this->visit('/flash/shop');
        $cleared = array_values(array_filter($shop->headers->getCookies(), static fn (Cookie $cookie): bool => FlashedEvents::COOKIE === $cookie->getName()));

        self::assertCount(1, $cleared);
        self::assertTrue($cleared[0]->isCleared());

        unset($this->cookies[FlashedEvents::COOKIE]);
        $later = $this->visit('/flash/shop');

        self::assertSame('no-cache, private', $later->headers->get('Cache-Control'), 'the default of Symfony, not the headers of a used session');
    }

    public function testAChainOfRedirectsKeepsTheEventsOfEachRedirect(): void
    {
        $this->visit('/flash/chain');
        $this->visit('/flash/guard');

        $content = (string) $this->visit('/flash/shop')->getContent();

        self::assertStringContainsString('Welcome back.', $content);
        self::assertStringContainsString('Your cart is empty.', $content);
        self::assertLessThan(strpos($content, 'Your cart is empty.'), strpos($content, 'Welcome back.'));
    }

    public function testAPrefetchAndAFrameRequestDoNotTakeTheEvents(): void
    {
        $this->visit('/flash/guard');

        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/shop', ['HTTP_X_SEC_PURPOSE' => 'prefetch'])->getContent());
        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/shop', ['HTTP_TURBO_FRAME' => 'list'])->getContent());
        self::assertStringContainsString(self::FLASH, (string) $this->visit('/flash/shop')->getContent());
    }

    public function testAPageWithNoSessionDoesNotStartOne(): void
    {
        $response = $this->visit('/flash/shop');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $response->headers->getCookies());
        self::assertSame('no-cache, private', $response->headers->get('Cache-Control'), 'the default of Symfony, not the headers of a used session');
        self::assertStringNotContainsString('data-phem-flash', (string) $response->getContent());
    }

    public function testAStreamedPageHasTheEvents(): void
    {
        $this->visit('/flash/guard?to=streamed');

        $response = $this->visit('/flash/streamed');
        self::assertInstanceOf(StreamedResponse::class, $response);

        self::assertSame(1, preg_match('/<div id="phem-root"[^>]*>/', StreamedContent::of($response), $root));
        self::assertStringContainsString('data-phem-streaming '.self::FLASH, $root[0]);
    }

    public function testAFlashOfASymfonyControllerShowsOnAPhemPage(): void
    {
        $save = $this->visit('/flash/save');

        self::assertSame(302, $save->getStatusCode());
        self::assertContains(FlashedEvents::COOKIE, array_map(static fn (Cookie $cookie): string => $cookie->getName(), $save->headers->getCookies()));

        $shop = (string) $this->visit('/flash/shop')->getContent();

        self::assertStringContainsString('data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Your profile is saved.&quot;,&quot;type&quot;:&quot;success&quot;}}]"', $shop);
        self::assertStringNotContainsString('For Twig only.', $shop, 'a flash of another type stays for Twig');
        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/shop')->getContent());
    }

    public function testATwigPageShowsTheToastsOfAMountRedirect(): void
    {
        $this->visit('/flash/chain');
        $this->visit('/flash/guard');

        $legacy = (string) $this->visit('/flash/legacy')->getContent();

        self::assertStringContainsString('<p class="alert alert-info">Welcome back.</p>', $legacy);
        self::assertStringContainsString('<p class="alert alert-warning">Your cart is empty.</p>', $legacy);
        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/shop')->getContent(), 'the Twig page took them');
    }

    public function testATwigPageThatListsAllTheFlashesShowsOnlyTheToasts(): void
    {
        $this->visit('/flash/announce');

        $all = $this->visit('/flash/all');

        self::assertSame(200, $all->getStatusCode());
        self::assertStringContainsString('<p class="alert alert-success">Saved.</p>', (string) $all->getContent());
        self::assertStringNotContainsString('3 results', (string) $all->getContent());
        self::assertStringContainsString('data-phem-flash="[{&quot;name&quot;:&quot;announce&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;3 results&quot;}}]"', (string) $this->visit('/flash/shop')->getContent(), 'the next Phem page announces it');
    }

    public function testAMountThatRendersShowsItsToasts(): void
    {
        $response = $this->visit('/flash/welcome');

        self::assertStringContainsString('data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Welcome back.&quot;,&quot;type&quot;:&quot;info&quot;}}]"', (string) $response->getContent());
        self::assertSame([], $response->headers->getCookies(), 'no session');
        self::assertSame('no-cache, private', $response->headers->get('Cache-Control'), 'the default of Symfony, not the headers of a used session');
    }

    public function testACachedPageDoesNotShowTheToastsOfItsMount(): void
    {
        self::assertStringNotContainsString('data-phem-flash', (string) $this->visit('/flash/cached-welcome')->getContent());
    }

    /**
     * A GET request of the browser, with the cookies of the earlier responses.
     *
     * @param array<string, string> $server
     */
    private function visit(string $uri, array $server = []): Response
    {
        $kernel = $this->fixtureKernel();
        $request = Request::create($uri, cookies: $this->cookies, server: $server);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }
}
