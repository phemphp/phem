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

namespace Phem\Async;

use Phem\Attribute\Async;
use Phem\Attribute\On;
use Phem\Attribute\Validated;
use Phem\Handler\HandlerAttributes;
use Phem\Handler\HandlerCall;

/**
 * Finds the #[Async] of a handler, and refuses the attributes that need a change of the state.
 */
final class AsyncHandlers
{
    public function __construct(
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    /**
     * @param \Closure $handler the handler, or a handler call with arguments (see HandlerCall)
     *
     * @throws \LogicException when the handler has an attribute that #[Async] cannot have
     */
    public function of(\Closure $handler): ?Async
    {
        [$target] = HandlerCall::unwrap($handler);
        $async = $this->attributes->of($target, Async::class)[0] ?? null;
        if (null === $async) {
            return null;
        }

        $reason = match (true) {
            null === new \ReflectionFunction($target)->getClosureThis() => 'is static: only a method of a class component can be #[Async].',
            [] !== $this->attributes->of($target, Validated::class) => 'has #[Validated], which keeps the errors in the state. Validate in a normal handler, and start the #[Async] method from it with `$reply->then()`.',
            [] !== $this->attributes->of($target, On::class) => 'has #[On]: a listener runs in the event that it hears. Start the #[Async] method from it with `$reply->then()`.',
            default => null,
        };

        if (null !== $reason) {
            throw new \LogicException(\sprintf('The #[Async] handler `%s()` %s', new \ReflectionFunction($target)->getName(), $reason));
        }

        return $async;
    }

    /**
     * Whether a handler has #[Async], also when it cannot have it: of() refuses it before it runs,
     * and this does not throw after it ran.
     */
    public function has(\Closure $handler): bool
    {
        return [] !== new \ReflectionFunction(HandlerCall::unwrap($handler)[0])->getAttributes(Async::class);
    }

    /**
     * Whether a handler with no #[Async] can have it: a method that only the page calls, with no
     * attribute that #[Async] cannot have.
     */
    public function accepts(\Closure $handler): bool
    {
        [$target] = HandlerCall::unwrap($handler);
        $function = new \ReflectionFunction($target);
        $component = $function->getClosureThis();

        return null !== $component
            && method_exists($component, $function->getName())
            && 'mount' !== strtolower($function->getName())
            && [] === $this->attributes->of($target, Validated::class)
            && [] === $this->attributes->of($target, On::class);
    }
}
