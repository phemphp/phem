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

namespace Phem\Handler;

use Phem\Argument\CallableArguments;
use Phem\Event;
use Phem\Reply;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs an event handler through the HandlerMiddleware chain. The first middleware is the
 * outermost one.
 */
final class HandlerInvoker
{
    /**
     * @param iterable<HandlerMiddleware> $middlewares
     */
    public function __construct(
        private readonly iterable $middlewares = [],
        private readonly CallableArguments $arguments = new CallableArguments(),
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    /**
     * @param Reply        $reply   the reply of this handler call (see Phem\Reply)
     * @param Request|null $request the request of the event (see Phem\Http\EventRequest)
     */
    public function invoke(\Closure $handler, Event $event, Reply $reply, ?Request $request = null): mixed
    {
        [$handler, $bound] = MarkupCall::unwrap($handler);
        $call = new HandlerCall($handler, $event, $reply, $bound, $this->attributes);
        // After the middlewares: a handler that a middleware stops resolves no arguments.
        $next = fn (): mixed => $handler(...$this->arguments->of($handler, $request, $event, $reply, bound: $bound));
        $middlewares = $this->middlewares instanceof \Traversable ? iterator_to_array($this->middlewares, false) : $this->middlewares;

        foreach (array_reverse($middlewares) as $middleware) {
            $next = static fn (): mixed => $middleware->handle($call, $next);
        }

        return $next();
    }
}
