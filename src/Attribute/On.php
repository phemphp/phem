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

namespace Phem\Attribute;

/**
 * The component listens to an event of the handlers of its page: `#[On(CartChanged::class)]`.
 * A handler dispatches the event with the Symfony EventDispatcher, or with a Messenger bus that
 * handles the message now. After the handlers, Phem runs the listeners of the components on the
 * page, and the same answer morphs them (see Phem\Listener\ListenerRounds).
 *
 * On a public method of a class component, the method runs, then the component renders again. It
 * gets the event by its type, and the arguments of a handler (the Reply, services). On a class
 * component with no #[State], the component renders again, so its mount() reads the new data.
 *
 * The event is the name of a class or an interface: an object of this type matches. With the
 * EventDispatcher, the name of the event matches too (`#[On('cart.changed')]`).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class On
{
    public function __construct(
        public readonly string $event,
    ) {
    }
}
