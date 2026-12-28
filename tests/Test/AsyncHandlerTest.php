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

namespace Phem\Tests\Test;

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\HandlerCalls;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The #[Async] handlers and the calls of `$reply->then()` of tests/Fixtures/app/src/Ui/Async, with
 * mount() and visit().
 */
final class AsyncHandlerTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see it).
    private const REPORT = 'App\Ui\Async\Report';
    private const CHAT = 'App\Ui\Async\Chat';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        HandlerCalls::$calls = [];
    }

    public function testAnActionRunsTheHandlerAndItsCalls(): void
    {
        foreach ([$this->mount(self::REPORT, ['year' => 2026]), $this->visit('/reports/2026')] as $tester) {
            $tester->click('#generate')
                ->assertSelectorTextContains('#summary', 'Sales of 0 in 2026')
                ->assertSelectorTextContains('#add', '1')
                ->assertToast('Built')
                ->assertAnnounced('Done');
        }

        self::assertSame(['generate', 'show', 'generate', 'show'], HandlerCalls::$calls);
    }

    public function testANormalHandlerStartsAnAsyncMethod(): void
    {
        foreach ([$this->mount(self::REPORT, ['year' => 2026]), $this->visit('/reports/2026')] as $tester) {
            $tester->click('#start')
                ->assertSelectorTextContains('#add', '1')
                ->assertSelectorTextContains('#summary', 'north 1 in 2026');
        }
    }

    public function testTheArgumentsKeepTheirTypes(): void
    {
        foreach ([$this->mount(self::REPORT, ['year' => 2026]), $this->visit('/reports/2026')] as $tester) {
            $tester->click('#typed')->assertSelectorTextContains('#summary', '4,"Large",null,1.0,[{"a":[1,null]}]]');
        }
    }

    public function testTheUserActsWhileTheHandlerRuns(): void
    {
        foreach ([$this->mount(self::REPORT, ['year' => 2026]), $this->visit('/reports/2026')] as $tester) {
            $tester->holdCalls()
                ->click('#generate')
                ->assertDontSee('Sales')
                ->click('#add')
                ->click('#add')
                ->runCalls()
                ->assertSelectorTextContains('#summary', 'Sales of 0 in 2026')
                ->assertSelectorTextContains('#add', '3')
                // The next actions run their calls again.
                ->click('#generate')
                ->assertSelectorTextContains('#summary', 'Sales of 3 in 2026');
        }
    }

    public function testACallOfAComponentThatLeftThePageDoesNotRun(): void
    {
        $this->visit('/reports/2026')
            ->holdCalls()
            ->click('#generate')
            ->click('#toggle')
            ->runCalls()
            ->assertStatus(200)
            ->assertSelectorNotExists('#report');

        self::assertSame(['generate'], HandlerCalls::$calls);
    }

    public function testRunCallsNeedsACall(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No call of `$reply->then()` waits: call holdCalls() before the action.');

        $this->mount(self::REPORT, ['year' => 2026])->click('#add')->runCalls();
    }

    public function testARedirectEndsTheAction(): void
    {
        foreach ([$this->mount(self::REPORT, ['year' => 2026]), $this->visit('/reports/2026')] as $tester) {
            $tester->click('#leaves')->assertRedirect('/reports/2027');
        }
    }

    public function testACallThatCallsItselfThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('An action ran more than 1000 calls of `$reply->then()`');

        $this->mount(self::REPORT, ['year' => 2026])->click('#forever');
    }

    public function testAnActionStreamsTheAnswerOfItsCall(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/async-chat')] as $tester) {
            $tester->click('#ask')
                ->assertStreamed('answer', 'Marie Curie was a physicist')
                ->assertSelectorExists('#answer:empty')
                ->assertSelectorTextContains('li:nth-child(1)', 'You: Who was Marie Curie?')
                ->assertSelectorTextContains('li:nth-child(2)', 'Assistant: Marie Curie was a physicist')
                ->assertToast('Answered');
        }
    }

    public function testTheUserActsBeforeTheAnswerOfACall(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/async-chat')] as $tester) {
            $tester->holdCalls()
                ->click('#ask')
                ->assertNotStreamed('answer')
                ->click('#ask')
                ->runCalls()
                ->assertStreamed('answer', 'Marie Curie was a physicist')
                ->assertSelectorCount(4, 'li');
        }
    }

    /**
     * The event of the click does not stream: the close waits for the stream of its call.
     */
    public function testTheBrowserClosesTheStreamOfACall(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/async-chat')] as $tester) {
            $tester->closeStreamAfter(1)
                ->click('#ask')
                ->assertStreamed('answer', 'Marie Curie')
                ->assertSelectorCount(1, 'li')
                ->click('#ask')
                ->assertSelectorCount(3, 'li');
        }
    }

    public function testAHandlerThatCatchesStreamClosedEnds(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/async-chat')] as $tester) {
            HandlerCalls::$calls = [];
            $tester->closeStreamAfter(2)->click('#draft')->assertStreamed('answer', 'One two');

            self::assertSame(['One ', 'closed'], HandlerCalls::$calls);
        }
    }
}
