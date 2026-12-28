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

namespace Phem\Rendering;

use Phem\Handler\HandlerCall;
use Phem\Node;
use Phem\ReplyStream;

/**
 * Makes the stream of the reply of a handler (see Phem\Reply::$stream).
 */
final class ReplyStreams
{
    public function __construct(
        private readonly Renderer $renderer,
    ) {
    }

    /**
     * The stream of a handler call: its chunks go to the component of the handler (the object of
     * its closure, as a closure prop of a child, or the component of the markup), or nowhere with
     * no output.
     *
     * @param StreamOutput|null $output  where the chunks go, or null for a handler without #[Streamed]
     * @param bool              $streams whether the response of the event sent its headers before the handlers
     */
    public function of(Tree $tree, string $handler, \Closure $closure, ?StreamOutput $output, bool $streams): ReplyStream
    {
        $function = new \ReflectionFunction(HandlerCall::unwrap($closure)[0]);
        $name = \sprintf('the handler `%s()`', $function->getName());
        if (null === $output) {
            return new ReplyStream(handler: $name, streamedEvent: $streams);
        }

        $object = $function->getClosureThis();
        $fiber = (null !== $object ? $tree->fiberOf($object)?->id : null) ?? $tree->handlerOwner($handler);

        return new ReplyStream($output, $fiber, fn (Node $markup): string => $this->renderer->detached($markup, streams: $fiber), $name);
    }
}
