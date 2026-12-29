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

use Phem\Http\EventStream;
use Phem\Http\LateRequestScope;
use Phem\Http\SessionRelease;
use Phem\Http\StreamConnection;
use Phem\Rendering\StreamChunk;
use Phem\Rendering\StreamOutput;
use Phem\StreamClosed;
use Phem\Test\Internal\StreamedContent;
use Phem\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class EventStreamTest extends TestCase
{
    public function testWritesTheChunksThenTheAnswer(): void
    {
        /** @var \ArrayObject<int, true> $ended */
        $ended = new \ArrayObject();
        $response = $this->stream()->response(Request::create('/'), static function (StreamOutput $output): array {
            $output->send(new StreamChunk('c1', 'answer', 'Grüße "1/2"'));
            $output->send(new StreamChunk('c1', 'log', '<li>1</li>', html: true, replace: true));

            return ['signature' => 's2', 'changes' => ['c1' => ['count' => 1.0]]];
        }, static function () use ($ended): void {
            $ended[] = true;
        });

        self::assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('no', $response->headers->get('X-Accel-Buffering'));
        self::assertCount(0, $ended, 'the event ends after the stream');

        self::assertSame(
            "event: chunk\ndata: {\"fiber\":\"c1\",\"target\":\"answer\",\"text\":\"Grüße \\\"1/2\\\"\"}\n\n"
            ."event: chunk\ndata: {\"fiber\":\"c1\",\"target\":\"log\",\"html\":\"<li>1</li>\",\"replace\":true}\n\n"
            ."event: answer\ndata: {\"signature\":\"s2\",\"changes\":{\"c1\":{\"count\":1.0}}}\n\n",
            StreamedContent::of($response),
        );
        self::assertCount(1, $ended);
    }

    public function testWritesTheStatusOfAnErrorAndLogsAServerError(): void
    {
        $logger = new RecordingLogger();
        $response = $this->stream(logger: $logger)->response(Request::create('/'), static function (StreamOutput $output): array {
            $output->send(new StreamChunk('c1', 'answer', 'Marie'));

            throw new \RuntimeException('The model is down.');
        }, static function (): void {
        });

        self::assertStringEndsWith("event: error\ndata: {\"status\":500}\n\n", StreamedContent::of($response));
        self::assertSame(['critical: [phem] The #[Streamed] handler of an event of "/" failed: The model is down.'], $logger->logs);
    }

    public function testWritesTheStatusOfAnHttpErrorWithItsWait(): void
    {
        $logger = new RecordingLogger();
        $denied = $this->stream(logger: $logger)->response(Request::create('/'), static fn (): array => throw new AccessDeniedHttpException(), static function (): void {
        });
        $limited = $this->stream()->response(Request::create('/'), static fn (): array => throw new TooManyRequestsHttpException(60), static function (): void {
        });

        self::assertSame("event: error\ndata: {\"status\":403}\n\n", StreamedContent::of($denied));
        self::assertSame("event: error\ndata: {\"status\":429,\"retryAfter\":60}\n\n", StreamedContent::of($limited));
        self::assertSame([], $logger->logs, 'a client error is not logged');
    }

    public function testThrowsAServerErrorAfterItsFrameInTheDebugMode(): void
    {
        $response = $this->stream(debug: true)->response(Request::create('/'), static fn (): array => throw new \RuntimeException('The model is down.'), static function (): void {
        });

        $written = '';

        try {
            StreamedContent::of($response, static function (string $data) use (&$written): void {
                $written .= $data;
            });
            self::fail('The error is not thrown.');
        } catch (\RuntimeException $e) {
            self::assertSame('The model is down.', $e->getMessage());
        }

        self::assertSame("event: error\ndata: {\"status\":500}\n\n", $written);
    }

    public function testThrowsStreamClosedWhenTheBrowserLeftAndWritesNoAnswer(): void
    {
        $connection = new class implements StreamConnection {
            public bool $open = true;

            public function flush(): void
            {
            }

            public function isOpen(): bool
            {
                return $this->open;
            }
        };
        $sent = [];
        $ended = false;
        $response = $this->stream($connection)->response(Request::create('/'), static function (StreamOutput $output) use ($connection, &$sent): array {
            $output->send(new StreamChunk('c1', 'answer', 'One'));
            $sent[] = 'One';
            $connection->open = false;

            try {
                $output->send(new StreamChunk('c1', 'answer', 'Two'));
            } catch (StreamClosed) {
                $sent[] = 'closed';
            }

            // A handler that catches StreamClosed goes on: the next chunk throws again.
            $output->send(new StreamChunk('c1', 'answer', 'Three'));

            return [];
        }, static function () use (&$ended): void {
            $ended = true;
        });

        $content = StreamedContent::of($response);

        self::assertSame(['One', 'closed'], $sent);
        self::assertStringNotContainsString('event: answer', $content);
        self::assertStringNotContainsString('Three', $content);
        self::assertTrue($ended);
    }

    public function testTheHeadersGoBeforeAHandlerThatCanOpenTheSessionAgain(): void
    {
        $connection = new class implements StreamConnection {
            public int $flushes = 0;

            public function flush(): void
            {
                ++$this->flushes;
            }

            public function isOpen(): bool
            {
                return true;
            }
        };
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        new SessionRelease()->beforeHeaders($request);

        $before = null;
        StreamedContent::of($this->stream($connection)->response($request, static function () use ($connection, &$before): array {
            $before = $connection->flushes;

            return [];
        }, static fn () => null));

        self::assertSame(1, $before, 'a new session id in the handler would have no cookie');
    }

    public function testEndsTheEventOneTimeAlsoWhenTheResponseSendsNothing(): void
    {
        $stream = $this->stream();
        $kernel = $this->createStub(HttpKernelInterface::class);
        /** @var \ArrayObject<int, true> $ended */
        $ended = new \ArrayObject();
        $end = static function () use ($ended): void {
            $ended[] = true;
        };

        // A listener of kernel.response replaced the streamed response: the request ends it.
        $request = Request::create('/');
        $stream->response($request, static fn (): array => [], $end);
        $stream->onKernelTerminate(new TerminateEvent($kernel, $request, new Response()));
        $stream->onKernelTerminate(new TerminateEvent($kernel, $request, new Response()));

        self::assertCount(1, $ended);

        // The stream ended it: the end of the request does not end it again.
        $request = Request::create('/');
        $response = $stream->response($request, static fn (): array => [], $end);
        StreamedContent::of($response);
        $stream->onKernelTerminate(new TerminateEvent($kernel, $request, $response));

        self::assertCount(2, $ended);
    }

    private function stream(?StreamConnection $connection = null, ?RecordingLogger $logger = null, bool $debug = false): EventStream
    {
        $connection ??= new class implements StreamConnection {
            public function flush(): void
            {
            }

            public function isOpen(): bool
            {
                return true;
            }
        };

        return new EventStream(new LateRequestScope(), $connection, $logger, $debug);
    }
}
