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

use Phem\Attribute\MappedArgument;
use Phem\Binding\ComponentName;
use Phem\Handler\HandlerCall;
use Phem\Handler\HandlerFingerprint;
use Phem\Rendering\Tree;
use Phem\Reply;
use Phem\State\StateTypes;

/**
 * Makes the calls of `$reply->then()`, and gives their methods back in the next event. The type of
 * a parameter selects how JSON keeps its argument, as for a #[State] property (see StateTypes).
 */
final class ThenCalls
{
    public function __construct(
        private readonly StateTypes $types = new StateTypes(),
        private readonly AsyncHandlers $async = new AsyncHandlers(),
        private readonly HandlerFingerprint $fingerprints = new HandlerFingerprint(),
    ) {
    }

    /**
     * The calls of the reply of a handler of the page, in their order.
     *
     * @return list<ThenCall>
     *
     * @throws \LogicException when the page does not have the component of a call, or when an
     *                         argument cannot go through JSON
     */
    public function of(Reply $reply, Tree $tree): array
    {
        $calls = [];
        foreach ($reply->calls() as [$method, $arguments]) {
            $function = new \ReflectionFunction($method);
            $component = $function->getClosureThis();
            $fiber = null !== $component ? $tree->fiberOf($component)?->id : null;
            if (null === $component || null === $fiber) {
                throw new \LogicException(\sprintf('`$reply->then()` calls `%s()` of an object that is not a component of the page.', $function->getName()));
            }

            $calls[] = new ThenCall($fiber.'.'.$this->fingerprints->of($method), $this->toJson($function, $component::class, $arguments), $this->async->of($method)?->timeout, ComponentName::short($component::class).'::'.$function->getName());
        }

        return $calls;
    }

    /**
     * The method of a call with its arguments, or null when the component does not have it any
     * more (a deploy).
     */
    public function closure(object $component, ThenCall $call): ?\Closure
    {
        $method = $this->method($component, explode('.', $call->handler, 2)[1] ?? '');
        if (null === $method) {
            return null;
        }

        $parameters = new \ReflectionFunction($method)->getParameters();

        $arguments = [];
        foreach ($call->arguments as $i => $value) {
            $type = self::parameter($parameters, $i)?->getType();
            $arguments[] = $type instanceof \ReflectionNamedType ? $this->types->of($type)?->fromState($type, $value) ?? $value : $value;
        }

        return HandlerCall::bind($method, $arguments);
    }

    /**
     * The method with a fingerprint: the browser does not get the names of the methods. A parent
     * class can give the call a private method, which the component itself does not have.
     */
    private function method(object $component, string $fingerprint): ?\Closure
    {
        for ($class = new \ReflectionClass($component); false !== $class; $class = $class->getParentClass()) {
            foreach ($class->getMethods() as $method) {
                if ($method->isStatic() || $method->isAbstract()) {
                    continue;
                }

                $closure = $method->getClosure($component);
                if ($this->fingerprints->of($closure) === $fingerprint) {
                    return $closure;
                }
            }
        }

        return null;
    }

    /**
     * @param class-string $component
     * @param list<mixed>  $arguments
     *
     * @return list<mixed>
     */
    private function toJson(\ReflectionFunction $function, string $component, array $arguments): array
    {
        $parameters = $function->getParameters();
        foreach ($parameters as $parameter) {
            if ([] !== $parameter->getAttributes(MappedArgument::class, \ReflectionAttribute::IS_INSTANCEOF)) {
                throw new \LogicException(\sprintf('`$reply->then()` cannot call `%s()`: its parameter $%s gets its value from the form or the detail of an event, and the call has none.', $function->getName(), $parameter->getName()));
            }
        }

        $values = [];
        foreach ($arguments as $i => $value) {
            $parameter = self::parameter($parameters, $i) ?? throw new \LogicException(\sprintf('`$reply->then()` gives %d arguments to `%s()`, which has %d parameters.', \count($arguments), $function->getName(), \count($parameters)));

            try {
                $value = $this->types->of($parameter->getType())?->toState($value, $component, $parameter->getName()) ?? $value;
            } catch (\LogicException $e) {
                throw new \LogicException(\sprintf('The argument $%s of `%s()` cannot go through `$reply->then()`: %s', $parameter->getName(), $function->getName(), $e->getMessage()), 0, $e);
            }

            if (null !== $object = self::object($value, $parameter->getType())) {
                throw new \LogicException(\sprintf('The argument $%s of `%s()` cannot go through `$reply->then()`: it has a "%s", and the parameter has no type that gives it back. Give a value of JSON (a string, a number, an array), such as the id of an entity.', $parameter->getName(), $function->getName(), get_debug_type($object)));
            }

            $values[] = $value;
        }

        return $values;
    }

    /**
     * The parameter of an argument: a variadic parameter gets all the last ones.
     *
     * @param list<\ReflectionParameter> $parameters
     */
    private static function parameter(array $parameters, int $i): ?\ReflectionParameter
    {
        $last = $parameters[\count($parameters) - 1] ?? null;

        return $parameters[$i] ?? (true === $last?->isVariadic() ? $last : null);
    }

    /**
     * An object or a resource in a value, which JSON would not give back, or null. A parameter
     * with the type of a backed enum gets its case back.
     */
    private static function object(mixed $value, ?\ReflectionType $type = null): mixed
    {
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (null !== $object = self::object($item)) {
                    return $object;
                }
            }

            return null;
        }

        if (null === $value || \is_scalar($value) || ($value instanceof \BackedEnum && $type instanceof \ReflectionNamedType && $value::class === $type->getName())) {
            return null;
        }

        return $value;
    }
}
