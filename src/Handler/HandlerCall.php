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

use Phem\Attribute\MappedArgument;

/**
 * A handler call with arguments in the markup: `onClick={{ pickReason(r) }}`. The call does not
 * run during the render: it gives a closure that keeps the handler and the arguments.
 */
final class HandlerCall
{
    /**
     * @param list<mixed> $arguments
     *
     * @return \Closure|null null for no handler (an optional prop)
     */
    public static function bind(mixed $handler, array $arguments): ?\Closure
    {
        if (null === $handler || false === $handler) {
            return null;
        }

        // Only a Closure, as phem_on(): a string or an array can also be callable (`'system'`).
        if (!$handler instanceof \Closure) {
            throw new \InvalidArgumentException(\sprintf('A handler call with arguments needs a function, "%s" given.', get_debug_type($handler)));
        }

        [$target, $bound] = self::unwrap($handler);
        $arguments = [...$bound, ...$arguments];
        self::checkMapped($target, \count($arguments));

        $call = function (mixed ...$rest) use ($target, $arguments): mixed {
            return $target(...$arguments, ...$rest);
        };

        $bindTo = new \ReflectionFunction($target)->getClosureThis();

        return \Closure::bind($call, $bindTo, self::class);
    }

    /**
     * The handler and the arguments of a call. A handler with no call has no arguments.
     *
     * @return array{\Closure, list<mixed>}
     */
    public static function unwrap(\Closure $handler): array
    {
        $function = new \ReflectionFunction($handler);
        if (self::class !== $function->getClosureScopeClass()?->name) {
            return [$handler, []];
        }

        $used = $function->getClosureUsedVariables();

        return [$used['target'], $used['arguments']];
    }

    /**
     * A mapped parameter (see Phem\Attribute\MappedArgument) gets the input of the event: an argument
     * of the call can't give it.
     */
    private static function checkMapped(\Closure $target, int $count): void
    {
        $sources = [MapForm::class => ['MapForm', 'the form'], MapDetail::class => ['MapDetail', 'the detail']];

        $function = new \ReflectionFunction($target);
        foreach ($function->getParameters() as $i => $parameter) {
            if ($i >= $count) {
                return;
            }

            $attribute = $parameter->getAttributes(MappedArgument::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            if (null !== $attribute) {
                throw new \LogicException(\sprintf('The parameter $%s of the handler "%s()" has #[%s]: the event gives its value, so the call in the markup can\'t give it an argument.', $parameter->getName(), $function->getName(), new \ReflectionClass($attribute->getName())->getShortName()));
            }
        }
    }
}
