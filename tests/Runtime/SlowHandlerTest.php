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

use Phem\Async\SlowHandlerCheck;
use Phem\Attribute\Async;
use Phem\Attribute\On;
use Phem\Attribute\Validated;
use Phem\BrowserEventDispatcher;
use Phem\Event;
use Phem\Handler\HandlerCall;
use Phem\Handler\MarkupCall;
use Phem\Profiler\PhemDataCollector;
use Phem\Reply;
use Phem\Tests\Fixtures\RecordingLogger;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Profiler\Profiler;

/**
 * The dev-mode check of the slow handlers with no #[Async] (see Phem\Async\SlowHandlerCheck). The
 * handlers of tests/Fixtures/app/src/Ui/SlowHandlers/ sleep longer than its threshold.
 */
final class SlowHandlerTest extends TestCase
{
    use FixtureApp;

    private const DOCS = 'https://phem.dev/events#keep-the-page-usable-during-a-slow-handler';
    private const ADD = 'Add #[Async] to it, and change the state in a method that it starts with $reply->then(). See '.self::DOCS;
    private const MOVE = 'Move the slow work to an #[Async] method of a class component, and start it with $reply->then(). See '.self::DOCS;

    private string $environment = 'slow_handlers';

    public function fixtureKernel(): TestKernel
    {
        if (null === $this->kernel) {
            $this->kernel = new TestKernel($this->environment, true);
            $this->kernel->boot();
        }

        return $this->kernel;
    }

    public function testTheAnswerWarnsOfASlowHandler(): void
    {
        $data = self::json($this->click('generate'));

        self::assertStringContainsString('built', $data['streams']);
        self::assertCount(1, $data['warnings'] ?? []);
        self::assertMatchesRegularExpression('/^SlowHandlersPage::generate\(\) took \d+ ms, and the page answers no other event during that time\. '.preg_quote(self::ADD, '/').'$/', $data['warnings'][0]);
    }

    public function testNoWarningForAnAsyncHandlerButOneForItsSlowMethod(): void
    {
        $data = self::json($this->click('generate-async'));

        self::assertArrayNotHasKey('warnings', $data);

        $data = self::json($this->send(['handler' => $data['calls'][0]['handler'], 'call' => ['data' => $data['calls'][0]['data'], 'signature' => $data['calls'][0]['signature']], 'event' => ['type' => 'then']]));

        self::assertStringContainsString('shown', $data['streams']);
        self::assertCount(1, $data['warnings'] ?? []);
        self::assertStringStartsWith('SlowHandlersPage::show() took ', $data['warnings'][0]);
    }

    public function testTheAnswerOfAStreamedHandlerWarns(): void
    {
        $response = $this->click('answer');
        self::assertInstanceOf(StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();
        self::assertStringContainsString('SlowHandlersPage::answer() took ', (string) ob_get_clean());
    }

    public function testNoWarningForARedirect(): void
    {
        $data = self::json($this->click('leave'));

        self::assertArrayHasKey('redirect', $data);
        self::assertArrayNotHasKey('warnings', $data);
        self::assertSame([], $this->service('phem.slow_handler_check', SlowHandlerCheck::class)->take());
    }

    public function testNoWarningUnderTheThreshold(): void
    {
        // The default: 500 ms.
        $this->environment = 'test';

        self::assertArrayNotHasKey('warnings', self::json($this->click('generate')));
    }

    /**
     * @param \Closure(self): \Closure $handler
     * @param non-empty-string         $fix
     */
    #[DataProvider('fixes')]
    public function testTheFixDependsOnTheHandler(\Closure $handler, string $name, string $fix): void
    {
        $logger = new RecordingLogger();
        $check = new SlowHandlerCheck(0, logger: $logger);

        self::assertSame('done', $check->handle(new HandlerCall($handler($this), new Event('click'), new Reply(new BrowserEventDispatcher())), static fn (): string => 'done'));

        [$warning] = $check->take();
        self::assertStringContainsString($name.' took ', $warning);
        self::assertStringEndsWith($fix, $warning);
        self::assertSame(['warning: [phem] '.$warning], $logger->logs);
        self::assertSame([], $check->take(), 'an event does not get the warnings of the event before');
    }

    /**
     * @return iterable<string, array{\Closure(self): \Closure, string, non-empty-string}>
     */
    public static function fixes(): iterable
    {
        yield 'a method' => [static fn (self $t): \Closure => $t->method(...), 'SlowHandlerTest::method()', self::ADD];
        yield 'a method with arguments in the markup' => [static fn (self $t): \Closure => MarkupCall::unwrap(MarkupCall::bind($t->method(...), [1]) ?? $t->method(...))[0], 'SlowHandlerTest::method()', self::ADD];
        yield 'a method with #[Validated]' => [static fn (self $t): \Closure => $t->validated(...), 'SlowHandlerTest::validated()', self::MOVE];
        yield 'a listener' => [static fn (self $t): \Closure => $t->listener(...), 'SlowHandlerTest::listener()', self::MOVE];
        yield 'the mount() of a listener' => [static fn (self $t): \Closure => $t->mount(...), 'SlowHandlerTest::mount()', self::MOVE];
        yield 'a static method' => [static fn (self $t): \Closure => self::statically(...), 'SlowHandlerTest::statically()', self::MOVE];
        yield 'a closure' => [static fn (self $t): \Closure => $t->closure(), 'SlowHandlerTest closure', self::MOVE];
    }

    public function testTheCheckNeverFailsAnEventWhoseHandlerRan(): void
    {
        $check = new SlowHandlerCheck(0);

        // A listener cannot be #[Async] (AsyncHandlers::of() throws), but its work is done.
        self::assertSame('done', $check->handle(new HandlerCall($this->asyncListener(...), new Event('click'), new Reply(new BrowserEventDispatcher())), static fn (): string => 'done'));
        self::assertSame([], $check->take());
    }

    public function testTheProfilerShowsTheAsyncEvent(): void
    {
        $this->environment = 'profiler';

        $collector = $this->collect('generate-async');

        self::assertSame('async', $collector->getOutcome());
        self::assertSame('SlowHandlersPage::generateAsync()', $collector->getHandler()['name'] ?? null);
    }

    public function method(int $id = 0): void
    {
    }

    #[Validated]
    public function validated(): void
    {
    }

    #[On('saved')]
    public function listener(): void
    {
    }

    public function mount(): void
    {
    }

    public static function statically(): void
    {
    }

    #[Async, On('saved')]
    public function asyncListener(): void
    {
    }

    private function closure(): \Closure
    {
        return function (): void {
        };
    }

    private function collect(string $button): PhemDataCollector
    {
        $profile = $this->service('profiler', Profiler::class)->loadProfileFromResponse($this->click($button));
        $collector = $profile?->getCollector('phem');
        self::assertInstanceOf(PhemDataCollector::class, $collector);

        return $collector;
    }

    private function click(string $button): Response
    {
        $html = (string) $this->request('GET', '/slow-handlers')->getContent();
        self::assertSame(1, preg_match('/<button id="'.$button.'" data-phem-on-click="([^"]+)"/', $html, $handler), $html);

        return $this->send(['handler' => $handler[1], 'event' => ['type' => 'click']] + (str_ends_with($button, '-async') ? ['async' => '0123456789abcdef01234567'] : []));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(array $payload): Response
    {
        $html = (string) $this->request('GET', '/slow-handlers')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $state));

        $response = $this->event('/slow-handlers', ['state' => html_entity_decode($state[1]), 'signature' => $state[2]] + $payload);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
