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

    private function open(): void
    {
        $this->html = (string) $this->request('GET', '/async-chat')->getContent();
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

    public function testTheSessionIsClosedBeforeTheHeadersAndTheHandlerCannotOpenIt(): void
    {
        // An environment with a session.
        $this->kernel = new TestKernel('flash', true);
        $this->kernel->boot();
        $this->open();

        $response = $this->async('session');
        self::assertSame([], $response->headers->getCookies());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('An #[Async, Streamed] handler cannot use the session');

        self::frames($response);
    }

    private function async(string $button): Response
    {
        return $this->event('/async-chat', $this->payload($button) + ['async' => self::TOKEN]);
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
