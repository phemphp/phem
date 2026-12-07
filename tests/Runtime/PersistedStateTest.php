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

use Phem\Attribute\State;
use Phem\State\PersistedState;
use Phem\State\StateCodec;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The signed state of a persistent component (see Phem\State\PersistedState).
 */
final class PersistedStateTest extends TestCase
{
    private const LAYOUT = 'App\\Ui\\AppLayout';

    private int $now = 1_000_000;

    public function testAValueIsValidForItsComponent(): void
    {
        $persisted = $this->persisted();
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);

        self::assertMatchesRegularExpression('/\A\{\n"collapsed":true\n\}\|\.1000000\.[0-9a-f]{64}\z/', $value, 'the JSON, a "|", the shape (none for a class that does not exist) and the signature of StateCodec');
        self::assertSame(['collapsed' => true], $persisted->decode(self::LAYOUT, $value, null));
    }

    public function testAValueWithAnotherMacIsNotValid(): void
    {
        $persisted = $this->persisted();
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);

        self::assertNull($persisted->decode(self::LAYOUT, str_replace('true', 'false', $value), null), 'another JSON');
        self::assertNull($persisted->decode(self::LAYOUT, str_replace('.1000000.', '.1000500.', $value), null), 'another time');
        self::assertNull($persisted->decode(self::LAYOUT, substr($value, 0, -1).('0' === substr($value, -1) ? '1' : '0'), null), 'another MAC');
        self::assertNull($persisted->decode(self::LAYOUT, (string) strstr($value, '|', true), null), 'no signature');
        self::assertNull($persisted->decode(self::LAYOUT, 'not json|'.substr($value, strrpos($value, '|') + 1), null), 'not JSON');
    }

    public function testAValueIsNotValidAfterTheMaximumAge(): void
    {
        $persisted = $this->persisted(maxAge: 60);
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);

        $this->now += 60;
        self::assertSame(['collapsed' => true], $persisted->decode(self::LAYOUT, $value, null));
        ++$this->now;
        self::assertNull($persisted->decode(self::LAYOUT, $value, null));
    }

    public function testAValueOfAnotherComponentIsNotValid(): void
    {
        $persisted = $this->persisted();
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);

        self::assertNull($persisted->decode('App\\Ui\\AdminLayout', $value, null));
    }

    public function testAValueOfAnotherKeyIsNotValid(): void
    {
        $persisted = $this->persisted();
        $value = $persisted->encode(PersistedState::identity(self::LAYOUT, 'a'), ['collapsed' => true]);

        self::assertSame(self::LAYOUT.'@a', PersistedState::identity(self::LAYOUT, 'a'));
        self::assertSame(self::LAYOUT, PersistedState::identity(self::LAYOUT, null));
        self::assertSame(['collapsed' => true], $persisted->decode(self::LAYOUT.'@a', $value, null));
        self::assertNull($persisted->decode(self::LAYOUT.'@b', $value, null));
        self::assertNull($persisted->decode(self::LAYOUT, $value, null), 'no key');
    }

    public function testAPageStateIsNotAPersistedState(): void
    {
        $codec = $this->codec();
        $persisted = new PersistedState($codec);

        [$json, $signature] = $codec->encode(['collapsed' => true], self::LAYOUT);
        self::assertNull($persisted->decode(self::LAYOUT, $json.'|'.$signature, null));

        // And the reverse: a persisted state is not the state of a page.
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);
        $at = (int) strrpos($value, '|');
        self::assertNull($codec->decode(substr($value, 0, $at), substr($value, $at + 1), self::LAYOUT));
    }

    public function testAValueIsValidOnlyInItsSession(): void
    {
        $requests = new RequestStack();
        $requests->push($this->request('s1'));
        $persisted = new PersistedState($this->codec(bindSession: true), $requests);
        $value = $persisted->encode(self::LAYOUT, ['collapsed' => true]);

        self::assertSame(['collapsed' => true], $persisted->decode(self::LAYOUT, $value, $this->request('s1')));
        self::assertNull($persisted->decode(self::LAYOUT, $value, $this->request('s2')), 'another session');
        self::assertNull($persisted->decode(self::LAYOUT, $value, $this->request(null)), 'no session');
    }

    public function testTheHeaderGivesTheValidEntries(): void
    {
        $persisted = $this->persisted();
        $state = ['note' => 'a|b, c=d ü'];
        $layout = $persisted->encode(self::LAYOUT, $state);
        $keyed = $persisted->encode(self::LAYOUT.'@a', ['collapsed' => true]);

        $header = implode(', ', [
            'malformed',
            rawurlencode(self::LAYOUT).'='.rawurlencode($layout),
            rawurlencode('App\\Ui\\Other').'='.rawurlencode($layout),
            rawurlencode(self::LAYOUT).'='.rawurlencode($persisted->encode(self::LAYOUT, ['note' => 'second'])),
            rawurlencode(self::LAYOUT.'@a').'='.rawurlencode($keyed),
            '='.rawurlencode($keyed),
        ]);

        self::assertSame([self::LAYOUT => $state, self::LAYOUT.'@a' => ['collapsed' => true]], $persisted->fromRequest($this->header($header)), 'the first valid entry of each identity');
        self::assertSame([], $persisted->fromRequest(Request::create('/')), 'no header');
    }

    public function testAHeaderAboveTheLimitIsIgnored(): void
    {
        $persisted = $this->persisted();
        $entry = rawurlencode(self::LAYOUT).'='.rawurlencode($persisted->encode(self::LAYOUT, ['collapsed' => true]));

        $header = $entry.', '.str_repeat('x', PersistedState::MAX_HEADER - \strlen($entry) - 2);
        self::assertSame(PersistedState::MAX_HEADER, \strlen($header));
        self::assertSame([self::LAYOUT => ['collapsed' => true]], $persisted->fromRequest($this->header($header)));

        self::assertSame([], $persisted->fromRequest($this->header($header.'x')), '4097 bytes');
    }

    public function testAValueIsNotValidAfterAChangeOfTheStateProperties(): void
    {
        $layout = new PersistedStateLayout();
        $codec = $this->codec();
        $persisted = new PersistedState($codec);

        $value = $persisted->encode($layout::class, ['collapsed' => true]);
        self::assertSame(['collapsed' => true], $persisted->decode($layout::class, $value, null));

        self::assertMatchesRegularExpression('/\|[0-9a-f]{32}\.1000000\./', $value, 'the shape of the class');

        // A value that the server signed for other #[State] properties of the class.
        $shape = hash('xxh128', 'collapsed:int');
        [$json, $signature] = $codec->encode(['collapsed' => true], 'persist:'.$layout::class.':'.$shape);
        self::assertNull($persisted->decode($layout::class, $json.'|'.$shape.'.'.$signature, null));
        self::assertSame([], $persisted->renewed($this->header(rawurlencode($layout::class).'='.rawurlencode($json.'|'.$shape.'.'.$signature))));
    }

    public function testAnEventSignsTheSameJsonAgain(): void
    {
        $persisted = $this->persisted();
        $browser = $persisted->encode(self::LAYOUT, ['width' => 240, 'collapsed' => true]);
        $json = (string) strstr($browser, '|', true);

        $this->now += 100;
        $header = rawurlencode(self::LAYOUT).'='.rawurlencode($browser).', '.rawurlencode(self::LAYOUT.'@a').'='.rawurlencode($browser);
        $renewed = $persisted->renewed($this->header($header));

        self::assertSame([self::LAYOUT], array_keys($renewed), 'a value of another identity is not valid');
        // The browser puts the value on the element that has the same JSON text.
        self::assertStringStartsWith($json.'|.1000100.', $renewed[self::LAYOUT]);
        self::assertSame(['collapsed' => true, 'width' => 240], $persisted->decode(self::LAYOUT, $renewed[self::LAYOUT], null));
        self::assertSame([], $persisted->renewed($this->header(rawurlencode(self::LAYOUT).'='.rawurlencode(str_replace('true', 'false', $browser)))), 'another JSON');
    }

    private function persisted(int $maxAge = 3600): PersistedState
    {
        return new PersistedState($this->codec($maxAge));
    }

    private function codec(int $maxAge = 3600, bool $bindSession = false): StateCodec
    {
        return new StateCodec('secret', $maxAge, $bindSession, fn (): int => $this->now);
    }

    private function header(string $value): Request
    {
        return Request::create('/', server: ['HTTP_X_PHEM_PERSIST' => $value]);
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

/**
 * A persistent layout with a state (see testAValueIsNotValidAfterAChangeOfTheStateProperties()).
 */
final class PersistedStateLayout
{
    #[State]
    public bool $collapsed = false;
}
