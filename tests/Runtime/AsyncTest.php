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

use Phem\State\StateJson;
use Phem\Tests\Fixtures\HandlerCalls;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The #[Async] handlers and the calls of `$reply->then()`, as the browser sends and gets them
 * (tests/Fixtures/app/src/Ui/Async/).
 *
 * @phpstan-type Call array{handler: string, data: string, signature: string, async?: int}
 */
final class AsyncTest extends TestCase
{
    use FixtureApp;

    private const TOKEN = '0123456789abcdef01234567';

    private string $state = '';
    private string $signature = '';

    /**
     * The HTML of the page, and then of each answer.
     */
    private string $html = '';

    protected function setUp(): void
    {
        HandlerCalls::$calls = [];
        $this->open();
    }

    public function testTheMarkupTellsTheBrowserThatAHandlerIsAsync(): void
    {
        self::assertMatchesRegularExpression('/<button id="generate" data-phem-on-click="[^"]+" data-phem-async-click="120">/', $this->html);
        self::assertMatchesRegularExpression('/<button id="typed" data-phem-on-click="[^"]+" data-phem-async-click="0">/', $this->html, 'no limit');
        self::assertMatchesRegularExpression('/<button id="add" data-phem-on-click="[^"]+">/', $this->html);
        self::assertMatchesRegularExpression('/<form id="form" data-phem-on-submit="[^"]+" data-phem-async-submit="120" method="post">/', $this->html);
    }

    public function testAnAsyncHandlerAnswersWithItsCallsAndNoPage(): void
    {
        $data = $this->async('generate');

        self::assertSame(['calls', 'events'], array_keys($data), 'no HTML, no state and no signature');
        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'Built', 'type' => 'success']]], $data['events']);
        self::assertCount(2, $data['calls']);
        [$show, $add] = $data['calls'];
        self::assertSame(['handler', 'data', 'signature'], array_keys($show), 'a normal method has no timeout');
        self::assertSame(self::fiber($this->handler('generate')), self::fiber($show['handler']));
        self::assertSame($this->handler('add'), $add['handler'], 'the same id as the handler of the markup, for phem:target');
        self::assertSame(['generate'], HandlerCalls::$calls);
        self::assertStringNotContainsString('Report', $show['data'], 'the browser does not get the names of the classes and the methods');
        self::assertStringNotContainsString('show', $show['data']);
    }

    public function testACallRunsOnTheStateThatThePageHasThen(): void
    {
        $data = $this->async('generate');

        // The user clicks while the handler runs.
        $this->update($this->click('add'));
        $this->update($this->call($data['calls'][0]));

        self::assertStringContainsString('<p id="summary">Sales of 0 in 2026</p>', $this->html);
        self::assertStringContainsString('>1</button>', $this->html, 'the click stays');

        $this->update($this->call($data['calls'][1]));

        self::assertStringContainsString('>2</button>', $this->html);
    }

    public function testTheMethodOfACallGetsTheReply(): void
    {
        $answer = $this->call($this->async('generate')['calls'][0]);

        self::assertSame('announce', $answer['events'][0]['name'] ?? null);
    }

    public function testTheMethodOfACallCanBeAPrivateMethodOfAParentClass(): void
    {
        $answer = $this->call($this->async('export')['calls'][0]);

        self::assertSame([['name' => 'announce', 'detail' => ['message' => 'Exported sales.csv']]], $answer['events'] ?? null);
    }

    public function testTheArgumentsKeepTheirTypes(): void
    {
        $this->update($this->call($this->async('typed')['calls'][0]));

        self::assertSame(1, preg_match('#<p id="summary">([^<]+)</p>#', $this->html, $m));
        self::assertSame('["Phem\\\\Tests\\\\Fixtures\\\\ClosedDates",4,"Large",null,1.0,[{"a":[1,null]}]]', html_entity_decode($m[1]));
    }

    public function testANormalHandlerCanStartAnAsyncMethod(): void
    {
        $start = $this->click('start');
        $this->update($start);
        self::assertStringContainsString('>1</button>', $this->html, 'the handler renders its component');

        [$build] = $start['calls'];
        self::assertSame(5, $build['async']);

        $built = $this->call($build, self::TOKEN);
        self::assertSame(['calls', 'events'], array_keys($built));

        $this->update($this->call($built['calls'][0]));
        self::assertStringContainsString('<p id="summary">north 1 in 2026</p>', $this->html);
    }

    public function testTheHandlerOfAFormGetsItsFields(): void
    {
        self::assertSame(1, preg_match('/<form id="form"[^>]* data-phem-on-submit="([^"]+)"/', $this->html, $m));
        $data = $this->send(['handler' => $m[1], 'event' => ['type' => 'submit', 'form' => ['guests' => '3', 'from' => '2026-01-01']], 'async' => self::TOKEN]);

        $this->update($this->call($data['calls'][0]));
        self::assertStringContainsString('guests 3 in 2026', $this->html);
    }

    public function testAnAsyncHandlerCanRedirect(): void
    {
        $data = $this->async('leaves');

        self::assertSame('/reports/2027', $data['redirect']);
        self::assertArrayNotHasKey('calls', $data);
    }

    public function testACallOfAComponentThatLeftThePageIsDropped(): void
    {
        $data = $this->async('generate');
        $this->update($this->click('toggle'));

        self::assertSame(['dropped' => true], $this->call($data['calls'][0]));
        self::assertSame(['generate'], HandlerCalls::$calls);
    }

    public function testAHandlerOfADisabledElementDoesNotRun(): void
    {
        self::assertSame(['calls' => [], 'events' => []], $this->async('off'));
        self::assertSame([], HandlerCalls::$calls);
    }

    public function testABrowserWithAnOldPageLoadsItAgain(): void
    {
        self::assertSame(['reload' => true], $this->click('generate'), 'the handler is #[Async] since the deploy');
        self::assertSame(['reload' => true], $this->async('add'), 'the handler is not #[Async] any more');
        self::assertSame([], HandlerCalls::$calls);
    }

    public function testACallIsSignedForItsPageAndItsUrl(): void
    {
        /** @var array{Call, Call} $calls */
        $calls = $this->async('generate')['calls'];
        [$show, $add] = $calls;

        self::assertSame(['reload' => true], $this->call([...$show, 'data' => str_replace('Sales', 'Costs', $show['data'])]), 'other arguments');
        self::assertSame(['reload' => true], $this->call([...$show, 'data' => $add['data']]), 'the data of another call');
        self::assertSame(['reload' => true], $this->call([...$show, 'data' => $this->state, 'signature' => $this->signature]), 'the state of the page is not a call');

        $this->open('/reports/2027');
        self::assertSame(['reload' => true], $this->call($show, uri: '/reports/2027'), 'the URL of another report');
        self::assertSame(['generate'], HandlerCalls::$calls);
    }

    public function testACallIsNotTheStateOfAPage(): void
    {
        [$show] = $this->async('generate')['calls'];
        $this->state = $show['data'];
        $this->signature = $show['signature'];

        self::assertSame(['reload' => true], $this->click('add'));
    }

    public function testABodyWithAnInvalidCallIsABadRequest(): void
    {
        $response = $this->event('/reports/2026', ['state' => $this->state, 'signature' => $this->signature, 'handler' => $this->handler('add'), 'event' => ['type' => 'then'], 'call' => ['data' => 1]]);

        self::assertSame(400, $response->getStatusCode());
    }

    #[DataProvider('mistakes')]
    public function testAHandlerThatNeedsThePageThrows(string $button, string $message): void
    {
        $response = $this->response(['handler' => $this->handler($button), 'event' => ['type' => 'click'], 'async' => self::TOKEN]);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString($message, html_entity_decode((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'the state' => ['changes', 'The #[Async] handler changed $count of <Report>, but the page does not keep the change'];
        yield 'an object of the state' => ['changesDraft', 'The #[Async] handler changed $draft of <Report>'];
        yield 'a feed' => ['appends', 'The #[Async] handler changed $log of <Report>'];
        yield 'refresh()' => ['refreshes', 'An #[Async] handler cannot call `$reply->refresh()`'];
        yield 'clearFiles()' => ['clears', 'An #[Async] handler cannot call `$reply->clearFiles()`'];
        yield 'a listener' => ['hears', 'a component of the page listens to it with #[On]'];
        yield 'a listener after the handler' => ['files', 'a component of the page listens to it with #[On]'];
        yield 'an object that JSON does not keep' => ['entity', 'The argument $value of `anything()` cannot go through `$reply->then()`: it has a "ArrayObject"'];
        yield 'a method that needs a form' => ['thenForm', '`$reply->then()` cannot call `form()`: its parameter $dates gets its value from the form'];
    }

    public function testACallThatIsTooLargeForAnEventThrows(): void
    {
        $kernel = new TestKernel('small_events', true);
        $kernel->boot();
        $this->kernel = $kernel;
        $this->open();

        $response = $this->response(['handler' => $this->handler('large'), 'event' => ['type' => 'click'], 'async' => self::TOKEN]);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('The arguments that `$reply->then()` gives to `Report::anything()` take', html_entity_decode((string) $response->getContent()));
    }

    private function open(string $uri = '/reports/2026'): void
    {
        $this->html = (string) $this->request('GET', $uri)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->html, $m), $this->html);
        [$this->state, $this->signature] = [html_entity_decode($m[1]), $m[2]];
    }

    private function handler(string $button): string
    {
        self::assertSame(1, preg_match('/<button id="'.$button.'" data-phem-on-click="([^"]+)"/', $this->html, $m), $button);

        return $m[1];
    }

    private static function fiber(string $handler): string
    {
        return strstr($handler, '.', true) ?: '';
    }

    /**
     * @return array<string, mixed>
     */
    private function click(string $button): array
    {
        return $this->send(['handler' => $this->handler($button), 'event' => ['type' => 'click']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function async(string $button): array
    {
        return $this->send(['handler' => $this->handler($button), 'event' => ['type' => 'click'], 'async' => self::TOKEN]);
    }

    /**
     * @param Call $call
     *
     * @return array<string, mixed>
     */
    private function call(array $call, ?string $async = null, string $uri = '/reports/2026'): array
    {
        return $this->send(['handler' => $call['handler'], 'event' => ['type' => 'then'], 'call' => ['data' => $call['data'], 'signature' => $call['signature']], 'async' => $async], $uri);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function send(array $payload, string $uri = '/reports/2026'): array
    {
        $response = $this->response($payload, $uri);
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(isset($data['reload']) ? 409 : 200, $response->getStatusCode(), (string) $response->getContent());

        return $data;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(array $payload, string $uri = '/reports/2026'): Response
    {
        return $this->event($uri, $payload + ['state' => $this->state, 'signature' => $this->signature]);
    }

    /**
     * Takes the state and the HTML of an answer, as the browser does.
     *
     * @param array<string, mixed> $answer
     */
    private function update(array $answer): void
    {
        self::assertArrayHasKey('signature', $answer, json_encode($answer, \JSON_THROW_ON_ERROR));
        $this->signature = $answer['signature'];
        $this->state = StateJson::apply($this->state, $answer['changes']);
        $this->html .= $answer['streams'];
    }
}
