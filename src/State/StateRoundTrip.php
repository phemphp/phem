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

namespace Phem\State;

use Phem\Binding\ComponentName;

/**
 * Checks that the Serializer gives back the objects in the arrays of a #[State] object
 * (`@var list<LineDraft>`): it restores the state as the next event does, and compares the
 * objects. Only the type of a property tells the Serializer the class of an item, and a type that
 * it can't restore (no `@var` tag, an array shape, another class in the list) gives arrays or
 * other objects on the next event, with no error.
 *
 * A check runs once for each layout of the objects in the arrays: the class of the object, and
 * the path and the class of each object in an array (the numeric keys count as one).
 */
final class StateRoundTrip
{
    private const FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

    /**
     * The most layouts that the check keeps: the string keys of a map make new layouts.
     */
    private const MAX_LAYOUTS = 256;

    /**
     * @var array<string, true> the layouts that the Serializer restores
     */
    private array $restored = [];

    /**
     * @param \Closure(mixed): object $restore   gives the object of a JSON value of the state
     * @param class-string            $component the class of the component, for the errors
     *
     * @throws \LogicException when the next event does not get the same objects
     */
    public function check(object $value, mixed $state, \Closure $restore, string $component, string $property): void
    {
        $layout = [];
        self::layout($value, '', false, $layout, new \SplObjectStorage());
        if ([] === $layout) {
            return;
        }

        $key = $value::class.'|'.implode('|', array_keys($layout));
        if (isset($this->restored[$key])) {
            return;
        }

        try {
            $restored = $restore(json_decode(json_encode($state, self::FLAGS), true, 512, \JSON_THROW_ON_ERROR));
        } catch (\Throwable $e) {
            $class = ComponentName::short(reset($layout));

            throw new \LogicException(\sprintf('<%s> keeps %s objects in arrays of #[State] $%s, but the Serializer cannot restore them on the next event (%s). Keep the objects of an array in a list or a map of one class, like "@var list<%s>", or map the classes with #[DiscriminatorMap].', ComponentName::short($component), $class, $property, $e->getMessage(), $class), 0, $e);
        }

        self::compare($value, $restored, $property, $value, $property, false, ComponentName::short($component), new \SplObjectStorage());

        if (\count($this->restored) >= self::MAX_LAYOUTS) {
            $this->restored = [];
        }

        $this->restored[$key] = true;
    }

    /**
     * The path and the class of each object in an array, at any depth.
     *
     * @param array<string, class-string>     $layout
     * @param \SplObjectStorage<object, null> $seen   the objects of the path, against a cycle
     */
    private static function layout(mixed $value, string $path, bool $inArray, array &$layout, \SplObjectStorage $seen): void
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                self::layout($item, $path.'.'.(\is_int($key) ? '*' : $key), true, $layout, $seen);
            }

            return;
        }

        if (!\is_object($value) || $seen->offsetExists($value)) {
            return;
        }

        if ($inArray) {
            $layout[$path.':'.$value::class] = $value::class;
        }

        if ($value instanceof \UnitEnum) {
            return;
        }

        $seen->offsetSet($value);

        foreach (self::properties($value) as $name => $property) {
            self::layout($property, $path.'.'.$name, false, $layout, $seen);
        }

        $seen->offsetUnset($value);
    }

    /**
     * Throws for the first object in an array that the restored value does not have.
     *
     * @param \SplObjectStorage<object, null> $seen
     */
    private static function compare(mixed $value, mixed $restored, string $path, object $owner, string $property, bool $inArray, string $component, \SplObjectStorage $seen): void
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                self::compare($item, \is_array($restored) ? $restored[$key] ?? null : null, $path.'.'.$key, $owner, $property, true, $component, $seen);
            }

            return;
        }

        if (!\is_object($value) || $seen->offsetExists($value)) {
            return;
        }

        if ($inArray && (!\is_object($restored) || $restored::class !== $value::class)) {
            throw new \LogicException(self::lost($value, $restored, $path, $owner, $property, $component));
        }

        if ($value instanceof \UnitEnum || !\is_object($restored)) {
            return;
        }

        $seen->offsetSet($value);

        $restoredProperties = self::properties($restored);
        foreach (self::properties($value) as $name => $item) {
            self::compare($item, $restoredProperties[$name] ?? null, $path.'.'.$name, $value, $name, false, $component, $seen);
        }

        $seen->offsetUnset($value);
    }

    /**
     * The error of an object in an array that the next event does not get.
     */
    private static function lost(object $value, mixed $restored, string $path, object $owner, string $property, string $component): string
    {
        $class = ComponentName::short($value::class);
        $owner = ComponentName::short($owner::class);

        if (\is_object($restored)) {
            return \sprintf('<%s> keeps a %s object in #[State] $%s, but the next event gets a %s: the Serializer gives the items of %s::$%s the class of its type. Keep only %s objects in it, or map the classes with #[DiscriminatorMap].', $component, $class, $path, ComponentName::short($restored::class), $owner, $property, ComponentName::short($restored::class));
        }

        return \sprintf('<%s> keeps a %s object in #[State] $%s, but the next event gets %s: the Serializer does not know its type. Give %s::$%s a "@var list<%s>" tag (or another list or map of %s), and install symfony/property-info, phpstan/phpdoc-parser and phpdocumentor/type-resolver with composer require (not --dev).', $component, $class, $path, self::describe($restored), $owner, $property, $class, $class);
    }

    private static function describe(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            \is_array($value) => 'an array',
            default => 'a value of type '.get_debug_type($value),
        };
    }

    /**
     * The values of the initialized public properties of an object.
     *
     * @return array<string, mixed>
     */
    private static function properties(object $object): array
    {
        $values = [];
        foreach (new \ReflectionObject($object)->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
            if (!$p->isStatic() && $p->isInitialized($object)) {
                $values[$p->getName()] = $p->getValue($object);
            }
        }

        return $values;
    }
}
