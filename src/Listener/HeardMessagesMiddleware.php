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

namespace Phem\Listener;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;

/**
 * Hears the messages of a Messenger bus for the #[On] of the components (see HeardEvents). Each
 * bus has it right after `dispatch_after_current_bus` (see ListenerPass): outside the middleware
 * of the app, so a message is heard after the commit of `doctrine_transaction`, and a message with
 * a DispatchAfterCurrentBusStamp when it really runs.
 *
 * A message that a transport took and that did not run now is not heard: it runs later in a
 * worker, so the database does not have its changes yet.
 */
final class HeardMessagesMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly HeardEvents $heard,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $envelope = $stack->next()->handle($envelope, $stack);

        if (null === $envelope->last(SentStamp::class) || null !== $envelope->last(HandledStamp::class)) {
            $this->heard->hear($envelope->getMessage());
        }

        return $envelope;
    }
}
