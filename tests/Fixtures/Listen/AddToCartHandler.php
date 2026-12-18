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

namespace Phem\Tests\Fixtures\Listen;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Changes the cart, then publishes the domain event on the event bus, after the command ran.
 */
#[AsMessageHandler(bus: 'command.bus')]
final class AddToCartHandler
{
    public function __construct(
        private readonly Cart $cart,
        #[Target('event.bus')] private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(AddToCart $command): void
    {
        $this->cart->add($command->sku);
        $this->eventBus->dispatch(new CartChanged($command->sku), [new DispatchAfterCurrentBusStamp()]);
    }
}
