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
use Phem\Attribute\Path;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Attribute\Url;
use Phem\Binding\ComponentName;
use Phem\Feed;
use Phem\State\StateObjects;
use Phem\State\StateValue;
use Phem\State\UrlQuery;
use Phem\Validation;

/**
 * What the class components keep between two events: their #[State] and #[Url] properties and their
 * feeds, and whether their mount() runs again.
 */
final class StateMetadata
{
    /**
     * @var array<string, list<\ReflectionProperty>>
     */
    private array $states = [];

    /**
     * @var array<string, list<array{\ReflectionProperty, class-string<StateValue>}>>
     */
    private array $stateValues = [];

    /**
     * @var array<string, list<array{\ReflectionProperty, class-string}>>
     */
    private array $stateObjects = [];

    /**
     * @var array<string, ?\ReflectionProperty>
     */
    private array $validations = [];

    /**
     * @var array<string, array<string, array{0: \ReflectionProperty, 1: Url}>>
     */
    private array $urls = [];

    /**
     * @var array<string, list<\ReflectionProperty>>
     */
    private array $feeds = [];

    /**
     * @var array<string, bool>
     */
    private array $mountArguments = [];

    /**
     * The #[State] properties of a class component: the state that the browser keeps.
     *
     * @param class-string $class
     *
     * @return list<\ReflectionProperty>
     */
    public function stateProperties(string $class): array
    {
        return $this->states[$class] ??= array_values(array_filter(
            (new \ReflectionClass($class))->getProperties(),
            static fn (\ReflectionProperty $p) => !$p->isStatic() && [] !== $p->getAttributes(State::class),
        ));
    }

    /**
     * The #[State] properties of a class component whose type is a StateValue, with the class.
     *
     * @param class-string $class
     *
     * @return list<array{\ReflectionProperty, class-string<StateValue>}>
     */
    public function stateValues(string $class): array
    {
        if (isset($this->stateValues[$class])) {
            return $this->stateValues[$class];
        }

        $out = [];
        foreach ($this->stateProperties($class) as $p) {
            $type = $p->getType();
            if ($type instanceof \ReflectionNamedType && is_subclass_of($type->getName(), StateValue::class)) {
                $out[] = [$p, $type->getName()];
            }
        }

        return $this->stateValues[$class] = $out;
    }

    /**
     * The #[State] properties of a class component whose type is a class that the Serializer
     * encodes (see Phem\State\StateObjects), with the class.
     *
     * @param class-string $class
     *
     * @return list<array{\ReflectionProperty, class-string}>
     */
    public function stateObjects(string $class): array
    {
        if (isset($this->stateObjects[$class])) {
            return $this->stateObjects[$class];
        }

        $out = [];
        foreach ($this->stateProperties($class) as $p) {
            $object = StateObjects::classOf($p->getType());
            if (null !== $object) {
                $out[] = [$p, $object];
            }
        }

        return $this->stateObjects[$class] = $out;
    }

    /**
     * The #[State] property of the type Validation of a class component (see Phem\Validation),
     * or null when the component has none.
     *
     * @param class-string $class
     *
     * @throws \LogicException when the component has more than one
     */
    public function validationProperty(string $class): ?\ReflectionProperty
    {
        if (\array_key_exists($class, $this->validations)) {
            return $this->validations[$class];
        }

        $found = array_values(array_filter($this->stateValues($class), static fn (array $v): bool => Validation::class === $v[1]));
        if (\count($found) > 1) {
            throw new \LogicException(\sprintf('<%s> has more than one #[State] property of the type Phem\Validation ("%s"). A component has at most one: it validates all its #[State] properties.', ComponentName::short($class), implode('", "', array_map(static fn (array $v): string => $v[0]->getName(), $found))));
        }

        return $this->validations[$class] = $found[0][0] ?? null;
    }

    /**
     * The #[Url] properties of a class component, by query key (see Phem\Attribute\Url).
     *
     * @param class-string $class
     *
     * @return array<string, array{0: \ReflectionProperty, 1: Url}> key => the property and its attribute
     *
     * @throws \LogicException when a #[Url] property is not #[State], has a type that a query string cannot hold, has an `except` value that does not fit its type, or has the key of another property
     */
    public function urlProperties(string $class): array
    {
        if (isset($this->urls[$class])) {
            return $this->urls[$class];
        }

        $out = [];
        foreach ((new \ReflectionClass($class))->getProperties() as $p) {
            $attribute = $p->getAttributes(Url::class)[0] ?? null;
            if (null === $attribute) {
                continue;
            }

            $url = $attribute->newInstance();
            $key = $url->as ?? $p->getName();
            $short = ComponentName::short($class);

            if ($p->isStatic() || [] === $p->getAttributes(State::class)) {
                throw new \LogicException(\sprintf('The #[Url] property "%s" of <%s> must be a #[State] property.', $p->getName(), $short));
            }

            // PHP changes "." and " " in a query key to "_", and "[" starts a list.
            if (1 !== preg_match('/\A[A-Za-z0-9_-]+\z/', $key)) {
                throw new \LogicException(\sprintf('The query key "%s" of the #[Url] property "%s" of <%s> can have only letters, digits, "_" and "-".', $key, $p->getName(), $short));
            }

            if (!self::fitsQuery($p->getType())) {
                throw new \LogicException(\sprintf('The #[Url] property "%s" of <%s> must be a string, an int, a float, a bool, a backed enum, or an array of them.', $p->getName(), $short));
            }

            if (Url::DEFAULT !== $url->except && !(UrlQuery::isMap($url->except) ? PropType::acceptsArray($p->getType()) : UrlQuery::convert($p->getType(), UrlQuery::encode($url->except, $key)))) {
                throw new \LogicException(\sprintf('The "except" value of the #[Url] property "%s" of <%s> does not fit the type of the property.', $p->getName(), $short));
            }

            if (isset($out[$key])) {
                throw new \LogicException(\sprintf('The #[Url] properties "%s" and "%s" of <%s> have the same query key "%s".', $out[$key][0]->getName(), $p->getName(), $short, $key));
            }

            $out[$key] = [$p, $url];
        }

        return $this->urls[$class] = $out;
    }

    /**
     * The feed properties of a class component (see Phem\Feed): the public properties whose type
     * is Feed.
     *
     * @return list<\ReflectionProperty>
     *
     * @throws \LogicException when a Feed property is not public, is static, readonly or promoted, or has a Phem attribute
     */
    public function feedProperties(string $class): array
    {
        if (isset($this->feeds[$class])) {
            return $this->feeds[$class];
        }

        if (!class_exists($class)) {
            return $this->feeds[$class] = [];
        }

        $feeds = [];
        foreach (new \ReflectionClass($class)->getProperties() as $property) {
            $type = $property->getType();
            if (!$type instanceof \ReflectionNamedType || Feed::class !== $type->getName()) {
                continue;
            }

            $attributes = array_filter([State::class, Prop::class, Path::class, Header::class, Context::class], static fn (string $a): bool => [] !== $property->getAttributes($a));
            if (!$property->isPublic() || $property->isStatic() || $property->isReadOnly() || $property->isPromoted() || $type->allowsNull() || [] !== $attributes) {
                throw new \LogicException(\sprintf('The feed "%s::$%s" must be a public property with the type Feed, not static, readonly, promoted or nullable, and with no #[State], #[Prop], #[Path], #[Header] or #[Context]: Phem sets it on each new instance.', $class, $property->getName()));
            }

            $feeds[] = $property;
        }

        return $this->feeds[$class] = $feeds;
    }

    /**
     * Whether mount() of a class component runs each time that the component renders: the class
     * has a mount(), no #[State] property and no feed (see Phem\Feed).
     */
    public function mountsEachRender(string $class): bool
    {
        return class_exists($class) && method_exists($class, 'mount') && [] === $this->stateProperties($class) && [] === $this->feedProperties($class);
    }

    /**
     * Whether mount() of a class component has parameters: the renderer resolves them as the
     * arguments of a Symfony controller. A mount() with no parameters is a direct call.
     */
    public function mountTakesArguments(string $class): bool
    {
        return $this->mountArguments[$class] ??= class_exists($class) && method_exists($class, 'mount') && new \ReflectionMethod($class, 'mount')->getNumberOfParameters() > 0;
    }

    /**
     * Whether a query string can hold a value of this type: no type, a scalar, a backed enum, an
     * array, or a union of them.
     */
    private static function fitsQuery(?\ReflectionType $type): bool
    {
        return match (true) {
            null === $type => true,
            $type instanceof \ReflectionNamedType => \in_array($type->getName(), ['string', 'int', 'float', 'bool', 'true', 'false', 'null', 'array', 'mixed'], true) || is_subclass_of($type->getName(), \BackedEnum::class),
            $type instanceof \ReflectionUnionType => array_all($type->getTypes(), self::fitsQuery(...)),
            default => false,
        };
    }
}
