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

use Phem\Test\Internal\StreamedContent;
use Phem\Tests\Fixtures\HandlerCalls;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The #[Async, Streamed] handlers, as the browser gets their frames
 * (tests/Fixtures/app/src/Ui/Async/ChatPage.phem).
 */
final class AsyncStreamTest extends TestCase
{
    use FixtureApp;

    private const TOKEN = '0123456789abcdef01234567';

    private string $html = '';
    private string $state = '';
    private string $signature = '';

    protected function setUp(): void
    {
        HandlerCalls::$calls = [];
        $this->open();
    }

    /**
     * @param array<string, string> $cookies
     */
    private function open(array $cookies = []): void
    {
        $this->html = (string) $this->request('GET', '/async-chat', cookies: $cookies)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->html, $m), $this->html);
        [$this->state, $this->signature] = [html_entity_decode($m[1]), $m[2]];
    }

    public function testTheMethodOfACallStreamsItsChunksAndThenItsCalls(): void
    {
        $ask = json_decode((string) $this->event('/async-chat', $this->payload('ask'))->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        [$call] = $ask['calls'];
        self::assertSame(60, $call['async']);

        $response = $this->event('/async-chat', [
            'handler' => $call['handler'],
            'event' => ['type' => 'then'],
            'call' => ['data' => $call['data'], 'signature' => $call['signature']],
            'async' => self::TOKEN,
            'state' => $this->state,
            'signature' => $this->signature,
        ]);

        self::assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame([], HandlerCalls::$calls, 'the headers go before the handler');
        $frames = self::frames($response);
        self::assertSame(['Marie Curie', ' was ', 'a physicist'], array_column(array_column(\array_slice($frames, 0, 3), 1), 'text'));

        [$event, $answer] = $frames[3];
        self::assertSame('answer', $event);
        self::assertSame(['calls', 'events'], array_keys($answer), 'no HTML, no state and no signature');
        self::assertCount(1, $answer['calls']);
        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'Answered', 'type' => 'success']]], $answer['events']);
    }

    public function testAChunkCanHaveMarkup(): void
    {
        [[, $chunk], [$last]] = self::frames($this->async('rows'));

        self::assertSame('<b>Marie</b>', $chunk['html']);
        self::assertSame('answer', $last);
    }

    public function testARedirectComesAfterTheChunks(): void
    {
        [[, $chunk], [, $answer]] = self::frames($this->async('leaves'));

        self::assertSame('Bye', $chunk['text']);
        self::assertSame('/reports/2027', $answer['redirect']);
    }

    /**
     * The browser sends the event the wrong way after a deploy that adds the attribute.
     */
    public function testABrowserWithAnOldPageLoadsItAgain(): void
    {
        $response = $this->event('/async-chat', $this->payload('draft'));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame([], HandlerCalls::$calls);
    }

    public function testAHandlerThatChangesTheStateThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The #[Async] handler changed $messages of <Chat>');

        self::frames($this->async('changes'));
    }

    public function testTheHandlerUsesTheSessionOfTheBrowser(): void
    {
        $session = $this->openWithSession();

        $response = $this->async('session', $session);
        self::assertSame([], $response->headers->getCookies());
        [$chunk, $answer] = self::frames($response);
        self::assertSame('Cart: 3 items', $chunk[1]['text']);
        self::assertSame('answer', $answer[0]);
        // The browser sends the call with the same session: its signature is valid.
        self::assertStringContainsString('Assistant: done', $this->then($answer[1]['calls'][0], $session)['streams']);

        self::frames($this->async('writes', $session));
        self::assertSame('Cart: 4 items', self::frames($this->async('session', $session))[0][1]['text']);
    }

    public function testAHandlerWithNoSessionInTheBrowserReadsAnEmptyOne(): void
    {
        $this->openIn('flash');

        [$chunk, $answer] = self::frames($this->async('session'));

        self::assertSame('Cart: empty', $chunk[1]['text']);
        self::assertSame('answer', $answer[0]);

        // The call is signed for a browser with no session.
        self::assertStringContainsString('Assistant: done', $this->then($answer[1]['calls'][0])['streams']);
    }

    public function testAHandlerCannotStartTheSessionOfTheBrowser(): void
    {
        $this->openIn('flash');
        $response = $this->async('writes');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('An #[Async, Streamed] handler cannot start a session');

        self::frames($response);
    }

    /**
     * Opens the page in an environment with a session.
     */
    private function openIn(string $environment): void
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($environment, true);
        $this->kernel->boot();
        $this->open();
    }

    /**
     * Opens the page with a cart in the session of the browser. Returns its cookie.
     *
     * @return array<string, string>
     */
    private function openWithSession(): array
    {
        $this->openIn('flash');
        $session = $this->service('session.factory', SessionFactoryInterface::class)->createSession();
        $session->set('cart', '3 items');
        $session->save();

        $cookies = [$session->getName() => $session->getId()];
        $this->open($cookies);

        return $cookies;
    }

    /**
     * Sends a call of Phem\Reply::then(), as the browser does.
     *
     * @param array{handler: string, data: string, signature: string} $call
     * @param array<string, string>                                   $cookies
     *
     * @return array<string, mixed>
     */
    private function then(array $call, array $cookies = []): array
    {
        $response = $this->event('/async-chat', [
            'handler' => $call['handler'],
            'event' => ['type' => 'then'],
            'call' => ['data' => $call['data'], 'signature' => $call['signature']],
            'state' => $this->state,
            'signature' => $this->signature,
        ], cookies: $cookies);

        return json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function async(string $button, array $cookies = []): Response
    {
        return $this->event('/async-chat', $this->payload($button) + ['async' => self::TOKEN], cookies: $cookies);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $button): array
    {
        self::assertSame(1, preg_match('/<button id="'.$button.'" data-phem-on-click="([^"]+)"/', $this->html, $m), $button);

        return ['handler' => $m[1], 'event' => ['type' => 'click'], 'state' => $this->state, 'signature' => $this->signature];
    }

    /**
     * @return list<array{string, array<string, mixed>}> the name and the data of each frame
     */
    private static function frames(Response $response): array
    {
        self::assertInstanceOf(StreamedResponse::class, $response, (string) $response->getContent());
        preg_match_all('/^event: (\w+)\ndata: (.+)$/m', StreamedContent::of($response), $m, \PREG_SET_ORDER);

        return array_map(static fn (array $frame): array => [$frame[1], json_decode($frame[2], true, 512, \JSON_THROW_ON_ERROR)], $m);
    }
}
