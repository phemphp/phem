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

use Phem\Http\SessionRelease;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/** The session of a request while an #[Async] handler runs (see Phem\Http\SessionRelease). */
final class SessionReleaseTest extends TestCase
{
    /** The request attribute that tells the firewall of Symfony to write the token in the session. */
    private const FIREWALL = '_security_firewall_run';

    public function testTheSessionIsClosedWhileTheHandlerRuns(): void
    {
        $request = self::request();

        $started = new SessionRelease()->during($request, static fn (): bool => $request->getSession()->isStarted());

        self::assertFalse($started);
        self::assertTrue(SessionRelease::isReleased($request));
    }

    public function testTheHandlerCanOpenTheSessionAgain(): void
    {
        $request = self::request();

        $value = new SessionRelease()->during($request, static fn (): mixed => $request->getSession()->get('cart'));

        self::assertSame('3 items', $value);
        self::assertFalse(SessionRelease::isReleased($request), 'the request uses it again');
    }

    public function testASessionThatTheBrowserDoesNotHaveYetStaysOpen(): void
    {
        $request = self::request(cookie: false);

        self::assertTrue(new SessionRelease()->during($request, static fn (): bool => $request->getSession()->isStarted()), 'its cookie goes with the answer');
        self::assertFalse(SessionRelease::isReleased($request));
    }

    public function testARequestWithNoSessionRunsTheHandler(): void
    {
        $request = Request::create('/');

        self::assertSame('GET', new SessionRelease()->during($request, $request->getMethod(...)));
        self::assertFalse(SessionRelease::isReleased($request));

        // Only read it when the request used it.
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::assertFalse(new SessionRelease()->during($request, static fn (): bool => $request->getSession()->isStarted()));
    }

    public function testTheUserDoesNotGoBackToTheSession(): void
    {
        $request = self::request();
        $request->attributes->set(self::FIREWALL, '_security_main');
        $tokens = self::tokens();

        new SessionRelease($tokens)->during($request, static fn () => null);

        self::assertFalse($request->attributes->has(self::FIREWALL), 'a logout in another tab during the handler stays');
        self::assertFalse($request->getSession()->isStarted());
    }

    public function testALoginOrALogoutInTheHandlerGoesToTheSession(): void
    {
        $request = self::request();
        $request->attributes->set(self::FIREWALL, '_security_main');
        $tokens = self::tokens();

        new SessionRelease($tokens)->during($request, static fn () => $tokens->setToken(null));

        self::assertSame('_security_main', $request->attributes->get(self::FIREWALL));
    }

    public function testAChangeOfTheUserGoesToTheSessionThatStillHasIt(): void
    {
        $change = static fn (TokenStorage $tokens) => static fn () => $tokens->getToken()?->setAttribute('step', 2);

        $request = self::request(['_security_main' => 'the token']);
        $request->attributes->set(self::FIREWALL, '_security_main');
        $tokens = self::tokens();
        new SessionRelease($tokens)->during($request, $change($tokens));
        self::assertTrue($request->attributes->has(self::FIREWALL));

        // The user logged out in another tab: the session has no token now.
        $request = self::request();
        $request->attributes->set(self::FIREWALL, '_security_main');
        $tokens = self::tokens();
        new SessionRelease($tokens)->during($request, $change($tokens));
        self::assertFalse($request->attributes->has(self::FIREWALL));
    }

    public function testAnErrorOfTheHandlerKeepsTheRules(): void
    {
        $request = self::request();
        $request->attributes->set(self::FIREWALL, '_security_main');
        $tokens = self::tokens();

        $error = null;
        try {
            new SessionRelease($tokens)->during($request, static fn () => throw new \RuntimeException('Failed'));
        } catch (\RuntimeException $error) {
        }

        self::assertSame('Failed', $error->getMessage());

        self::assertFalse($request->attributes->has(self::FIREWALL));
    }

    public function testTheSessionClosesBeforeTheHeadersOfAStream(): void
    {
        $request = self::request();
        $request->attributes->set(self::FIREWALL, '_security_main');

        new SessionRelease(self::tokens())->beforeHeaders($request);

        self::assertTrue(SessionRelease::isReleased($request));
        self::assertFalse(SessionRelease::canOpen($request));
        self::assertFalse($request->attributes->has(self::FIREWALL), 'Symfony would write the token in the session with the headers');
    }

    public function testTheHeadersOfAStreamHaveTheCookieOfANewSession(): void
    {
        $request = self::request(cookie: false);
        $request->attributes->set(self::FIREWALL, '_security_main');

        new SessionRelease(self::tokens())->beforeHeaders($request);

        self::assertTrue($request->getSession()->isStarted(), 'the session listener of Symfony saves it and sends its cookie');
        self::assertTrue($request->attributes->has(self::FIREWALL), 'the new session gets the user');

        $request->getSession()->save();

        self::assertTrue(SessionRelease::isReleased($request), 'no listener opens it again');
        self::assertFalse(SessionRelease::canOpen($request));
    }

    public function testAStreamDoesNotOpenASessionThatTheRequestDidNotUse(): void
    {
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $release = new SessionRelease();
        $release->beforeHeaders($request);

        self::assertFalse(SessionRelease::canOpen($request));
        self::assertSame('GET', $release->afterHeaders($request, $request->getMethod(...)));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('An #[Async, Streamed] handler cannot use the session');
        $release->afterHeaders($request, static fn (): mixed => $request->getSession()->get('cart'));
    }

    /**
     * A request that used its session.
     *
     * @param array<string, mixed> $values
     */
    private static function request(array $values = [], bool $cookie = true): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $session->replace($values + ['cart' => '3 items']);

        $request = Request::create('/', cookies: $cookie ? [$session->getName() => $session->getId()] : []);
        $request->setSession($session);

        return $request;
    }

    private static function tokens(): TokenStorage
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', 'secret'), 'main'));

        return $tokens;
    }
}
