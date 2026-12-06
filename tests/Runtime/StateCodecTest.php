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

use Phem\State\StateCodec;
use Phem\Tests\Fixtures\ShopCachedAboutPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require_once \dirname(__DIR__).'/Fixtures/CachedPages.php';

final class StateCodecTest extends TestCase
{
    private int $now = 1_000_000;

    public function testStateIsValidForItsPage(): void
    {
        $codec = $this->codec();
        [$json, $signature] = $codec->encode(['phem1' => ['n' => 1]], 'App\\A');

        self::assertSame("{\n\"phem1\":{\"n\":1}\n}", $json, 'one entry on each line (see StateJson)');
        self::assertMatchesRegularExpression('/^1000000\.[0-9a-f]{64}$/', $signature, 'the time it was issued, and the HMAC');
        self::assertSame(['phem1' => ['n' => 1]], $codec->decode($json, $signature, 'App\\A'));
        self::assertNull($codec->decode($json, $signature, 'App\\B'));
        self::assertNull($codec->decode('{"phem1":{"n":2}}', $signature, 'App\\A'));
    }

    public function testSignatureWithAnotherTimeIsNotValid(): void
    {
        $codec = $this->codec();
        [$json, $signature] = $codec->encode([], 'App\\A');

        self::assertNull($codec->decode($json, str_replace('1000000.', '1000500.', $signature), 'App\\A'), 'a newer time is forged');
        self::assertNull($codec->decode($json, substr($signature, 8), 'App\\A'), 'the HMAC alone (the format before the time)');
        self::assertNull($codec->decode($json, '', 'App\\A'));
    }

    public function testStateIsValidForItsMaximumAge(): void
    {
        $codec = $this->codec(maxAge: 60);
        [$json, $signature] = $codec->encode([], 'App\\A');

        $this->now += 60;
        self::assertSame([], $codec->decode($json, $signature, 'App\\A'));
        ++$this->now;
        self::assertNull($codec->decode($json, $signature, 'App\\A'), 'too old: the page reloads');

        $codec = $this->codec(maxAge: 0);
        [$json, $signature] = $codec->encode([], 'App\\A');
        $this->now += 10 * 365 * 86400;
        self::assertSame([], $codec->decode($json, $signature, 'App\\A'), '0: no limit');
    }

    public function testStateCanBeValidOnlyInItsSession(): void
    {
        $codec = $this->codec(bindSession: true);
        [$json, $signature] = $codec->encode([], 'App\\A', $this->request('s1'));

        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s1')));
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s2')), 'another session');
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request(null)), 'no session');

        // A page that starts the session: the next request has the cookie of the new session.
        $request = $this->request(null);
        $request->getSession()->setId('s3');
        $request->getSession()->set('cart', [7]);
        [$json, $signature] = $codec->encode([], 'App\\A', $request);

        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s3')));
    }

    /**
     * Symfony sends no cookie for a new session with no data, so the next request has no session.
     * A listener of the response can still fill it (the token of a remember-me login): the state
     * is valid with no session, and in that session.
     */
    public function testAPageThatOnlyReadsANewSessionIsValidWithNoSessionAndInThatSession(): void
    {
        $codec = $this->codec(bindSession: true);
        $request = $this->request(null);
        $request->getSession()->setId('s3');
        $request->getSession()->get('cart');
        [$json, $signature] = $codec->encode([], 'App\\A', $request);

        self::assertTrue($request->getSession()->isStarted());
        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request(null)), 'Symfony sends no cookie');
        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s3')), 'a listener of the response filled the session');
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s4')), 'another session');
    }

    /** A session of the cookie that the request leaves empty (it expired on the server). */
    public function testAnEmptySessionOfTheCookieIsValidWithNoSessionAndInThatSession(): void
    {
        $codec = $this->codec(bindSession: true);
        $request = $this->request('s1');
        $request->getSession()->setId('s1');
        $request->getSession()->get('cart');
        [$json, $signature] = $codec->encode([], 'App\\A', $request);

        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request(null)), 'Symfony clears the cookie');
        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s1')));
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s2')), 'another session');
    }

    /** A session with data has one HMAC: the state is valid only in it. */
    public function testASessionWithDataSignsOnlyItsId(): void
    {
        $codec = $this->codec(bindSession: true);
        $request = $this->request(null);
        $request->getSession()->setId('s3');
        $request->getSession()->set('cart', [7]);
        [, $signature] = $codec->encode([], 'App\\A', $request);

        self::assertCount(2, explode('.', $signature));
    }

    /** A firewall that logs the user in by remember-me changes the session id before the event. */
    public function testAnEventChecksTheSessionOfTheCookieAfterTheSessionChangesItsId(): void
    {
        $codec = $this->codec(bindSession: true);
        [$json, $signature] = $codec->encode([], 'App\\A', $this->request('s1'));

        $request = $this->request('s1');
        $request->getSession()->setId('s2');
        $request->getSession()->set('token', 't');

        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $request));
    }

    public function testASignatureHasAtMostTwoHmacs(): void
    {
        $codec = $this->codec(bindSession: true);
        $request = $this->request(null);
        $request->getSession()->setId('s3');
        $request->getSession()->get('cart');
        [$json, $signature] = $codec->encode([], 'App\\A', $request);

        self::assertCount(3, explode('.', $signature));
        self::assertNull($codec->decode($json, $signature.'.'.str_repeat('0', 64), 'App\\A', $this->request(null)));
        self::assertNull($codec->decode($json, explode('.', $signature)[0], 'App\\A', $this->request(null)), 'no HMAC');
    }

    public function testStateCanBeValidInAllSessions(): void
    {
        $codec = $this->codec(bindSession: false);
        [$json, $signature] = $codec->encode([], 'App\\A', $this->request('s1'));

        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s2')));
    }

    /** A state that leaks (a log, a shared HAR file) is valid for one hour, and only in its session. */
    public function testStateIsBoundToTheSessionForOneHourByDefault(): void
    {
        $codec = new StateCodec('secret', clock: fn (): int => $this->now);
        [$json, $signature] = $codec->encode([], 'App\\A', $this->request('s1'));

        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s2')), 'another session');

        $this->now += 3600;
        self::assertSame([], $codec->decode($json, $signature, 'App\\A', $this->request('s1')));
        ++$this->now;
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s1')), 'too old');
    }

    /** A shared cache gives the same state to all the visitors of a page with #[Cache]. */
    public function testTheStateOfACachedPageIsNotBoundToTheSession(): void
    {
        $codec = $this->codec(bindSession: true);
        [$json, $signature] = $codec->encode([], ShopCachedAboutPage::class, $this->request('s1'));

        self::assertSame([], $codec->decode($json, $signature, ShopCachedAboutPage::class, $this->request('s2')), 'another session');
        self::assertSame([], $codec->decode($json, $signature, ShopCachedAboutPage::class, $this->request(null)), 'no session');
        self::assertNull($codec->decode($json, $signature, 'App\\A', $this->request('s2')), 'only for its page');
    }

    /** The time is in the signature: the server knows the age before it has the JSON (see StateCache). */
    public function testAgeOfASignature(): void
    {
        $codec = $this->codec(maxAge: 60);
        [, $signature] = $codec->encode([], 'App\\A');

        $this->now += 60;
        self::assertFalse($codec->isTooOld($signature));
        ++$this->now;
        self::assertTrue($codec->isTooOld($signature));
        self::assertFalse($this->codec(maxAge: 0)->isTooOld($signature), 'no limit');
        self::assertFalse($codec->isTooOld('not a signature'), 'decode() rejects it');
    }

    private function codec(int $maxAge = 3600, bool $bindSession = false): StateCodec
    {
        return new StateCodec('secret', $maxAge, $bindSession, fn (): int => $this->now);
    }

    /** A request with the session cookie of a session id, or without a session cookie. */
    private function request(?string $sessionId): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/', cookies: null !== $sessionId ? [$session->getName() => $sessionId] : []);
        $request->setSession($session);

        return $request;
    }
}
