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

use Phem\Event;
use Phem\Metadata\ComponentMetadata;
use Phem\Rendering\Renderer;
use Phem\Reply;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\Streams;

/**
 * Refreshes a class component with #[Broadcast] in the other browsers after its event handler
 * (see Phem\Attribute\Broadcast).
 */
final class BroadcastMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly Streams $streams,
        private readonly Renderer $renderer,
        private readonly BroadcastKeys $keys = new BroadcastKeys(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        $result = $next();

        $function = new \ReflectionFunction($handler);
        $component = $function->getClosureThis();
        if (null === $component || !$this->broadcasts($component, $function)) {
            return $result;
        }

        // A page with #[Broadcast] has no key: it gets the streams of other handlers only.
        $fiber = $this->renderer->fiberOf($component);
        if (null === $fiber || null === $this->keys->props($fiber->fqcn)) {
            return $result;
        }

        $this->streams->toComponent($fiber->fqcn, $this->keys->valuesOf($fiber))->refresh();

        return $result;
    }

    /**
     * Whether the handler refreshes its component: the component has #[Broadcast], and the
     * handler has it too when some handler methods have it.
     *
     * @throws \LogicException when a closure has #[Broadcast], and its component does not broadcast
     *                         or has #[Broadcast(handlers: false)]
     */
    private function broadcasts(object $component, \ReflectionFunction $handler): bool
    {
        $closure = $this->metadata->handlerBroadcasts($handler);
        if (!$this->metadata->broadcasts($component::class)) {
            if ($closure) {
                throw new \LogicException(\sprintf('A handler closure of "%s" has #[Broadcast], but the component does not broadcast: add #[Broadcast] to the class or to a handler method, so its pages connect to the hub.', $component::class));
            }

            return false;
        }

        if ($this->metadata->receivesOnly($component::class)) {
            if ($closure) {
                throw new \LogicException(\sprintf('A handler closure of "%s" has #[Broadcast], but the class has #[Broadcast(handlers: false)], so no handler refreshes it. Remove #[Broadcast] from the closure, or use #[Broadcast] on the class with no "handlers" argument.', $component::class));
            }

            return false;
        }

        $handlers = $this->metadata->broadcastHandlers($component::class);

        return $closure || [] === $handlers || \in_array($handler->getName(), $handlers, true);
    }
}
