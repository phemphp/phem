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

namespace Phem\Http;

use Phem\Rendering\StreamOutput;
use Phem\StreamClosed;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The streamed response of an event with a #[Streamed] handler (see
 * Phem\Controller\EventController): the headers first, then the handlers run, and their chunks go
 * to the browser at once (`chunk` frames). The answer of the event comes last (`answer` frame,
 * the JSON of an event with no stream), or an `error` frame with the status of the error.
 */
final class EventStream
{
    /**
     * The exception of a denied #[IsGranted]: the security of Symfony is optional.
     */
    private const ACCESS_DENIED = 'Symfony\Component\Security\Core\Exception\AccessDeniedException';

    /**
     * The ends of the events whose stream did not run yet (see onKernelTerminate()).
     *
     * @var \WeakMap<Request, \Closure(): void>
     */
    private \WeakMap $ends;

    public function __construct(
        private readonly LateRequestScope $scope = new LateRequestScope(),
        private readonly StreamConnection $connection = new SapiStreamConnection(),
        private readonly ?LoggerInterface $logger = null,
        private readonly bool $debug = false,
    ) {
        $this->ends = new \WeakMap();
    }

    /**
     * @param \Closure(StreamOutput): array<string, mixed> $run runs the handlers and returns the answer of the event
     * @param \Closure(): void                             $end ends the event, after the stream, or at the end of the request when the response did not send its content
     */
    public function response(Request $request, \Closure $run, \Closure $end): StreamedResponse
    {
        $this->ends[$request] = $end;
        $this->scope->prepare($request);

        return new StreamedResponse(fn () => $this->send($request, $run), 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            // No buffer in nginx: each frame goes to the browser at once.
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * `kernel.terminate`: ends the event of a response that did not send its content (a listener
     * of `kernel.response` replaced it, or it failed).
     */
    public function onKernelTerminate(TerminateEvent $event): void
    {
        $this->end($event->getRequest());
    }

    /**
     * @param \Closure(StreamOutput): array<string, mixed> $run
     */
    private function send(Request $request, \Closure $run): void
    {
        $output = new EventStreamOutput($this->connection);

        // The kernel finished the request: the handlers run as in it. The script does not stop
        // when the browser leaves: the next chunk throws StreamClosed, so the handler can stop.
        $leave = $this->scope->enter($request);
        $abort = ignore_user_abort(true);
        $error = null;

        // The headers go now: a login in the handler would give the session a new id, and without the
        // session cookie (see SessionSettings) the user would lose the session.
        if (SessionRelease::isReleased($request)) {
            $this->connection->flush();
        }

        try {
            $answer = $run($output);
            if (!$output->isClosed()) {
                $output->frame('answer', $answer);
            }
        } catch (StreamClosed) {
            // The browser does not read the answer.
        } catch (\Throwable $error) {
            $status = self::status($error);
            if ($status >= 500) {
                $this->logger?->critical('[phem] The #[Streamed] handler of an event of "{path}" failed: {message}', ['path' => $request->getPathInfo(), 'message' => $error->getMessage(), 'exception' => $error]);
            }

            if (!$output->isClosed()) {
                $output->frame('error', ['status' => $status] + self::retryAfter($error));
            }
        } finally {
            ignore_user_abort((bool) $abort);
            $leave();
            $this->end($request);
        }

        // As a request without a stream: the error page of the debug mode, and the exception of
        // a test.
        if (null !== $error && $this->debug && self::status($error) >= 500) {
            throw $error;
        }
    }

    /**
     * Ends the event of the request, one time.
     */
    private function end(Request $request): void
    {
        $end = $this->ends[$request] ?? null;
        unset($this->ends[$request]);
        $end?->__invoke();
    }

    /**
     * The status that the response would have without a stream.
     */
    private static function status(\Throwable $error): int
    {
        return match (true) {
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            is_a($error, self::ACCESS_DENIED) => 403,
            default => 500,
        };
    }

    /**
     * The seconds to wait of a #[RateLimit] (the `Retry-After` header without a stream).
     *
     * @return array{retryAfter?: int}
     */
    private static function retryAfter(\Throwable $error): array
    {
        $value = $error instanceof HttpExceptionInterface ? ($error->getHeaders()['Retry-After'] ?? null) : null;

        return is_numeric($value) ? ['retryAfter' => (int) $value] : [];
    }
}
