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

use Phem\BrowserEventDispatcher;
use Phem\Reply;
use Phem\Tests\Fixtures\Replies;
use PHPUnit\Framework\TestCase;

final class ReplyTest extends TestCase
{
    public function testTheToastsOfAReplyHaveAMethodForEachType(): void
    {
        $dispatcher = new BrowserEventDispatcher();
        new Reply($dispatcher)->toast->success('The file is in your downloads.', title: 'Export complete', id: 'export');

        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'The file is in your downloads.', 'type' => 'success', 'title' => 'Export complete', 'id' => 'export']]], $dispatcher->dispatched());
    }

    public function testShowGivesAToastWithNoType(): void
    {
        $dispatcher = new BrowserEventDispatcher();
        new Reply($dispatcher)->toast->show('Saved');

        self::assertSame([['name' => 'toast', 'detail' => ['message' => 'Saved']]], $dispatcher->dispatched());
    }

    public function testAnnounceDispatchesTheMessageForScreenReaders(): void
    {
        $dispatcher = new BrowserEventDispatcher();
        new Reply($dispatcher)->announce('3 results');

        self::assertSame([['name' => 'announce', 'detail' => ['message' => '3 results']]], $dispatcher->dispatched());
    }

    public function testAnnounceRejectsAnEmptyMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The message of an announcement cannot be empty.');

        Replies::make()->announce(' ');
    }

    public function testDispatchSendsABrowserEvent(): void
    {
        $dispatcher = new BrowserEventDispatcher();
        new Reply($dispatcher)->dispatch('saved', ['id' => 1]);

        self::assertSame([['name' => 'saved', 'detail' => ['id' => 1]]], $dispatcher->dispatched());
    }

    public function testDispatchRejectsAReservedName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"phem:call"');

        Replies::make()->dispatch('call');
    }

    public function testRefreshTellsThatTheHandlerRendersTheFullPage(): void
    {
        $reply = Replies::make();
        self::assertFalse($reply->refreshes());

        $reply->refresh();
        self::assertTrue($reply->refreshes());
    }

    public function testClearFilesTellsThatTheHandlerTookTheFiles(): void
    {
        $reply = Replies::make();
        self::assertFalse($reply->clearsFiles());

        $reply->clearFiles();
        self::assertTrue($reply->clearsFiles());
    }

    public function testAReplyUsesTheDispatcherThatItGets(): void
    {
        $dispatcher = new BrowserEventDispatcher();
        $dispatcher->dispatch('first');

        // Two replies of one event send to the same dispatcher, in order.
        new Reply($dispatcher)->toast->show('Saved');
        new Reply($dispatcher)->dispatch('saved');

        self::assertSame(['first', 'toast', 'saved'], array_column($dispatcher->dispatched(), 'name'));
    }

    public function testThenKeepsTheMethodsAndTheirArguments(): void
    {
        $reply = Replies::make();
        $reply->then($this->show(...), 2026, 'Sales');
        $reply->then($this->show(...), 2027);

        self::assertCount(2, $reply->calls());
        self::assertSame([2026, 'Sales'], $reply->calls()[0][1]);
        self::assertSame('show', new \ReflectionFunction($reply->calls()[0][0])->getName());
    }

    public function testThenNeedsAMethod(): void
    {
        foreach ([fn () => null, static fn () => null, strtoupper(...), self::named(...)] as $closure) {
            try {
                Replies::make()->then($closure);
                self::fail('A closure that is not a method of an object passed.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('`$reply->then()` needs a method of a component, such as `$this->show(...)`', $e->getMessage());
            }
        }
    }

    public function testThenRefusesMoreArgumentsThanTheMethodHas(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('`$reply->then()` gives 3 arguments to `show()`, which has 2 parameters.');

        Replies::make()->then($this->show(...), 1, 2, 3);
    }

    public function testThenRefusesNamedArguments(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('`$reply->then()` gives the arguments of `show()` by position: remove the names.');

        Replies::make()->then($this->show(...), year: 2026);
    }

    private function show(int $year, string $summary = ''): void
    {
    }

    private static function named(): void
    {
    }
}
