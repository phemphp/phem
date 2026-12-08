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


namespace Phem\Metadata;

use Phem\Attribute\Context;
use Phem\Attribute\Header;
use Phem\Attribute\Id;
use Phem\Attribute\Path;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Binding\ComponentName;

/**
 * The #[Id] properties and parameters of the components (see Phem\Attribute\Id).
 */
final class IdMetadata
{
    /**
     * @var array<string, list<array{0: \ReflectionProperty, 1: bool}>>
     */
    private array $properties = [];

    /**
     * @var array<string, list<string>>
     */
    private array $parameters = [];

    /**
     * The #[Id] properties of a class component, each with whether it is a prop.
     *
     * @param class-string $class
     *
     * @return list<array{0: \ReflectionProperty, 1: bool}> the property, and whether it is a prop
     *
     * @throws \LogicException when an #[Id] property is static, readonly, promoted, state, a context or a route value, or its type is not a string
     */
    public function properties(string $class): array
    {
        if (isset($this->properties[$class])) {
            return $this->properties[$class];
        }

        $out = [];
        foreach (new \ReflectionClass($class)->getProperties() as $p) {
            if ([] === $p->getAttributes(Id::class)) {
                continue;
            }

            $what = \sprintf('The #[Id] property "%s" of <%s>', $p->getName(), ComponentName::short($class));
            if ($p->isStatic() || $p->isReadOnly() || $p->isPromoted() || [] !== $p->getAttributes(State::class) || [] !== $p->getAttributes(Context::class) || [] !== $p->getAttributes(Path::class) || [] !== $p->getAttributes(Header::class)) {
                throw new \LogicException($what.' must not be static, readonly, promoted, state, a context, a route value or a header: Phem sets it in each render.');
            }

            $prop = [] !== $p->getAttributes(Prop::class);
            if (!self::isString($p->getType(), $prop)) {
                throw new \LogicException($what.($prop ? ' is a prop, so its type must be ?string: the stable id replaces a missing value (null).' : ' must have the type string.'));
            }

            $out[] = [$p, $prop];
        }

        return $this->properties[$class] = $out;
    }

    /**
     * The names of the #[Id] parameters of a function component. They are not props.
     *
     * @return list<string>
     *
     * @throws \LogicException when an #[Id] parameter is variadic, a context, or its type is not a string
     */
    public function parameters(string $function): array
    {
        if (isset($this->parameters[$function])) {
            return $this->parameters[$function];
        }

        $out = [];
        foreach (new \ReflectionFunction($function)->getParameters() as $p) {
            if ([] === $p->getAttributes(Id::class)) {
                continue;
            }

            if ($p->isVariadic() || [] !== $p->getAttributes(Context::class) || !self::isString($p->getType(), false)) {
                throw new \LogicException(\sprintf('The #[Id] parameter "%s" of <%s> must have the type string, and must not be variadic or a context.', $p->getName(), ComponentName::short($function)));
            }

            $out[] = $p->getName();
        }

        return $this->parameters[$function] = $out;
    }

    /**
     * Whether the type is `string`, or `?string` when it must accept null.
     */
    private static function isString(?\ReflectionType $type, bool $nullable): bool
    {
        return $type instanceof \ReflectionNamedType && 'string' === $type->getName() && $type->allowsNull() === $nullable;
    }
}
