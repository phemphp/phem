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
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * One call of an event handler, for the middleware (see HandlerMiddleware): the handler, its
 * component, the event, the reply, and the arguments of the call in the markup.
 */
final class HandlerCall
{
    public readonly \ReflectionFunction $function;
    /**
     * The component of the handler, or null for a static function.
     */
    public readonly ?object $component;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $arguments = null;

    /**
     * @param \Closure    $handler the event handler, without the arguments of the markup
     * @param Reply       $reply   the reply of this call (see Phem\Reply)
     * @param list<mixed> $bound   the arguments of the call in the markup, in order
     */
    public function __construct(
        public readonly \Closure $handler,
        public readonly Event $event,
        public readonly Reply $reply,
        private readonly array $bound = [],
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
        $this->function = new \ReflectionFunction($handler);
        $this->component = $this->function->getClosureThis();
    }

    /**
     * The name of the handler, for a person who reads it: `Counter::add()`, or `Counter closure`
     * for a closure in render().
     */
    public function name(): string
    {
        return HandlerName::of($this->function);
    }

    /**
     * The method of the handler, or null for a closure in render().
     */
    public function method(): ?\ReflectionMethod
    {
        $class = $this->function->getClosureScopeClass();
        $name = $this->function->getName();

        return null !== $class && $class->hasMethod($name) ? $class->getMethod($name) : null;
    }

    /**
     * The arguments of the call in the markup, by parameter name: `onClick={{ delete(item) }}`
     * gives `['item' => $item]` to `delete(Item $item)`. The other arguments get their values
     * after the middleware.
     *
     * @return array<string, mixed>
     *
     * @throws \ArgumentCountError when the call has more arguments than the handler has parameters
     */
    public function arguments(): array
    {
        return $this->arguments ??= CallableArguments::call($this->function, $this->bound);
    }

    /**
     * The attributes of the method or of the closure.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function attributes(string $class): array
    {
        return $this->attributes->of($this->handler, $class);
    }

    /**
     * The parameters of the handler: their names, types and attributes.
     *
     * @return list<ArgumentMetadata>
     */
    public function parameters(): array
    {
        return $this->attributes->arguments($this->handler);
    }
}
