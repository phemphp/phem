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
}
