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

use Phem\EventListener\ClearHistoryListener;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The logout of a Symfony firewall clears the history of the browser: Symfony gives the listener
 * of LogoutEvent to the dispatcher of the firewall (see LogoutHistoryListener).
 */
final class LogoutHistoryTest extends TestCase
{
    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new TestKernel('security', true);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testTheLogoutOfTheFirewallClearsTheHistory(): void
    {
        $request = Request::create('/logout');
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        $cookies = array_values(array_filter($response->headers->getCookies(), static fn (Cookie $cookie): bool => ClearHistoryListener::COOKIE === $cookie->getName()));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('"cookies"', $response->headers->get('Clear-Site-Data'));
        self::assertCount(1, $cookies);

        // The firewall drops the cookies of the site: the URL of the redirect has the token too.
        $token = (string) $cookies[0]->getValue();
        self::assertStringEndsWith('/flash/shop?'.ClearHistoryListener::COOKIE.'='.$token, (string) $response->headers->get('Location'));
    }

    public function testAPageWithNoLogoutDoesNotClearTheHistory(): void
    {
        $request = Request::create('/flash/shop');
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has(ClearHistoryListener::HEADER));
    }
}
