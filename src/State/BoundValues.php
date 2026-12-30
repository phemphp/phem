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

use Phem\Metadata\ComponentMetadata;
use Phem\Rendering\Tree;
use Symfony\Component\Serializer\Exception\ExceptionInterface;

/**
 * Sets the values of the bound inputs (`<input phem:bind={{ query }} />`) on the #[State]
 * properties, after the first render of an event and before its handler.
 *
 * The values are not signed, so the browser can send any value: only a property (or a path in
 * it) that the first render binds gets a value, and the value must fit the type of the property.
 */
final class BoundValues
{
    public function __construct(
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly StateObjects $objects = new StateObjects(),
    ) {
    }

    /**
     * @param array<array-key, mixed> $bound "<fiber>.<property>" => the value from the browser
     *
     * @return array<string, array<string, bool>> the fields of each fiber id (a property, or a path: `address.city`) => whether the value fit (see Phem\State\StateValidator)
     */
    public function apply(Tree $tree, array $bound): array
    {
        $applied = [];
        foreach ($bound as $key => $value) {
            $entry = \is_string($key) ? $tree->bound($key) : null;
            if (null === $entry) {
                continue;
            }

            [$id, $name, $path] = $entry;
            $instance = $tree->fiberById($id)?->instance;
            if (null === $instance) {
                continue;
            }

            foreach ($this->metadata->stateProperties($instance::class) as $property) {
                if ($property->getName() !== $name) {
                    continue;
                }

                $current = $property->isInitialized($instance) ? $property->getValue($instance) : null;
                // Only a property of a class keeps objects (see StateObjects): an object in an
                // array is not a value of the state.
                $converted = match (true) {
                    [] === $path => $this->toProperty($property->getType(), $value, $current),
                    $property->isInitialized($instance) => $this->at($current, $path, $value, null !== StateObjects::classOf($property->getType())),
                    default => null,
                };

                if (null !== $converted) {
                    $property->setValue($instance, $converted->value);
                }

                $applied[$id][implode('.', [$name, ...$path])] = null !== $converted;
            }
        }

        return $applied;
    }

    /**
     * Converts a value of the browser to a declared type (see ValueConverter). A class that the
     * Serializer makes (a date, see StateObjects) gets the object of the value.
     *
     * @param mixed $current the current value of the property
     */
    private function toProperty(?\ReflectionType $type, mixed $value, mixed $current): ?ConvertedValue
    {
        $converted = ValueConverter::to($type, $value);
        if (null !== $converted) {
            return $converted;
        }

        $class = StateObjects::classOf($type);
        if (!\is_scalar($value) || null === $class) {
            return null;
        }

        // The text of a date has the format of the type of its input (see Attributes::bindValue()):
        // the loose parser of the Serializer reads all of them, after the default format. The
        // timezone is the timezone of the current date, as the field shows it. The keys are
        // DateTimeNormalizer::FORMAT_KEY and TIMEZONE_KEY, with no error when the Serializer is
        // not installed.
        $context = ['datetime_format' => null] + ($current instanceof \DateTimeInterface ? ['datetime_timezone' => $current->getTimezone()] : []);

        try {
            return new ConvertedValue($this->objects->fromState($class, $value, $context));
        } catch (ExceptionInterface|\TypeError|\ValueError) {
            return null;
        }
    }

    /**
     * Sets a value of the browser at a path: at a key that an array has, or at a property of an
     * object that can be written (see writable()).
     *
     * @param non-empty-list<int|string> $path
     * @param bool                       $objects whether the path can go into an object
     *
     * @return ConvertedValue|null the changed array or object, or null when the value does not fit
     */
    private function at(mixed $target, array $path, mixed $value, bool $objects): ?ConvertedValue
    {
        $key = array_shift($path);
        if (\is_object($target)) {
            return $objects ? $this->atProperty($target, (string) $key, $path, $value) : null;
        }

        if (!\is_array($target) || !\array_key_exists($key, $target)) {
            return null;
        }

        $converted = [] === $path ? ValueConverter::like($target[$key], $value) : $this->at($target[$key], $path, $value, $objects);
        if (null === $converted) {
            return null;
        }

        $target[$key] = $converted->value;

        return new ConvertedValue($target);
    }

    /**
     * Sets a value of the browser at a property of an object, or at a path in it. The object
     * changes in place (see StateCopies).
     *
     * @param list<int|string> $path
     */
    private function atProperty(object $object, string $name, array $path, mixed $value): ?ConvertedValue
    {
        $property = self::writable($object, $name);
        if (null === $property) {
            return null;
        }

        $current = $property->isInitialized($object) ? $property->getValue($object) : null;
        $converted = match (true) {
            [] === $path => $this->toProperty($property->getType(), $value, $current),
            $property->isInitialized($object) => $this->at($current, $path, $value, true),
            default => null,
        };

        if (null === $converted) {
            return null;
        }

        $property->setValue($object, $converted->value);

        return new ConvertedValue($object);
    }

    /**
     * A property of an object that a bound value can set: public, not static, and not readonly.
     */
    private static function writable(object $object, string $name): ?\ReflectionProperty
    {
        if (!property_exists($object, $name)) {
            return null;
        }

        $property = new \ReflectionProperty($object, $name);
        if (!$property->isPublic() || $property->isStatic() || $property->isReadOnly() || $property->isPrivateSet() || $property->isProtectedSet()) {
            return null;
        }

        return $property->isVirtual() && !$property->hasHook(\PropertyHookType::Set) ? null : $property;
    }
}
