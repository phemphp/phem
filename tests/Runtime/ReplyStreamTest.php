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
use Phem\BrowserHistory;
use Phem\Dom\Attributes;
use Phem\Rendering\StreamChunk;
use Phem\Rendering\StreamOutput;
use Phem\Reply;
use Phem\ReplyStream;
use Phem\StreamClosed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReplyStreamTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'a line break at the end' => ["answer\n"];
        yield 'a digit first' => ['1answer'];
        yield 'a space' => ['the answer'];
    }

    #[DataProvider('badNames')]
    public function testRefusesATargetThatIsNotAName(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReplyStream(self::sink(), 'c1')->append($name, 'Marie');
    }

    #[DataProvider('badNames')]
    public function testRefusesAPhemStreamThatIsNotAName(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Attributes::streamTarget($name);
    }

    public function testTellsTheComponentThatGotAChunk(): void
    {
        $stream = new ReplyStream(self::sink(), 'c1');

        self::assertNull($stream->changedFiber());

        $stream->append('answer', 'Marie');

        self::assertSame('c1', $stream->changedFiber());
    }

    public function testTellsTheComponentThatGotAChunkBeforeTheStreamClosed(): void
    {
        $output = new class implements StreamOutput {
            public function send(StreamChunk $chunk): void
            {
                throw new StreamClosed();
            }
        };
        $stream = new ReplyStream($output, 'c1');

        try {
            $stream->append('answer', 'Marie');
            self::fail('The stream did not close.');
        } catch (StreamClosed) {
        }

        self::assertSame('c1', $stream->changedFiber());
    }

    public function testAHandlerOfAStreamedEventCannotClearTheHistory(): void
    {
        $dispatcher = new BrowserEventDispatcher();

        // The handler without #[Streamed] runs after the headers too.
        foreach ([new ReplyStream(self::sink(), 'c1'), new ReplyStream(streamedEvent: true)] as $stream) {
            try {
                new Reply($dispatcher, new BrowserHistory(), $stream)->clearHistory();
                self::fail('The history was cleared.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('sent its headers', $e->getMessage());
            }
        }

        new Reply($dispatcher, new BrowserHistory(), new ReplyStream())->clearHistory();
        $this->addToAssertionCount(1);
    }

    private static function sink(): StreamOutput
    {
        return new class implements StreamOutput {
            public function send(StreamChunk $chunk): void
            {
            }
        };
    }
}
