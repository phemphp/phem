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

/**
 * The path of a bound field in a #[State] property (`phem:bind={{ rows[3].name }}`): it goes
 * through the values that the property has now, and checks each key. BoundValues sets a value of
 * the browser at this path.
 *
 * @internal
 */
final class BindPath
{
    /**
     * @var list<int|string>
     */
    private array $keys = [];

    /**
     * @param string $property the name of the property
     * @param string $label    the class and the property, for the errors
     * @param mixed  $value    the value at the keys
     * @param bool   $objects  whether the path can go into an object
     */
    private function __construct(
        private readonly string $property,
        private readonly string $label,
        private mixed $value,
        private readonly bool $objects,
    ) {
    }

    /**
     * The keys of a path, as PHP keys: "3" is 3 in an array.
     *
     * @param string      $fqcn the component, for the errors
     * @param list<mixed> $path
     *
     * @return list<int|string>
     *
     * @throws \LogicException when the property has no value at the path
     */
    public static function keys(object $component, string $property, array $path, string $fqcn): array
    {
        if ([] === $path) {
            return [];
        }

        $reflection = new \ReflectionProperty($component, $property);
        // Only a property of a class keeps objects (see StateObjects).
        $objects = null !== StateObjects::classOf($reflection->getType());

        $bind = new self($property, $fqcn.'::$'.$property, $reflection->getValue($component), $objects);
        foreach ($path as $segment) {
            \is_object($bind->value) ? $bind->intoObject($bind->value, $segment) : $bind->intoArray($segment);
        }

        return $bind->keys;
    }

    /**
     * Goes to a property of an object. BoundValues sets only a property that can be written.
     */
    private function intoObject(object $object, mixed $segment): void
    {
        $at = implode('.', [$this->property, ...$this->keys]);

        if ($object instanceof \UnitEnum) {
            throw new \LogicException(\sprintf('"phem:bind" binds a path in the #[State] property "%s", but the value at "%s" is the enum %s. Bind the enum itself: `phem:bind={{ %s }}`.', $this->label, $at, $object::class, $at));
        }

        if (!$this->objects) {
            throw new \LogicException(\sprintf('"phem:bind" binds a path in the #[State] property "%s", but the value at "%s" is a %s object. A path goes into an object only in a property whose type is a class: keep the object in a draft class.', $this->label, $at, $object::class));
        }

        if (!\is_string($segment) || !property_exists($object, $segment)) {
            throw new \LogicException(\sprintf('"phem:bind" binds a value of the #[State] property "%s", but its %s object has no property "%s".', $this->label, $object::class, \is_scalar($segment) ? $segment : get_debug_type($segment)));
        }

        $property = new \ReflectionProperty($object, $segment);
        $this->keys[] = $segment;
        $this->value = $property->isInitialized($object) ? $property->getValue($object) : null;
    }

    private function intoArray(mixed $segment): void
    {
        if (\is_string($segment) || \is_int($segment)) {
            // As PHP keys: "3" is 3.
            $segment = array_key_first([$segment => true]);
        }

        if (!\is_array($this->value) || (!\is_int($segment) && !\is_string($segment)) || !\array_key_exists($segment, $this->value)) {
            throw new \LogicException(\sprintf('"phem:bind" binds a value of the #[State] property "%s", but it has no key %s. Give the property all the keys of its bound fields.', $this->label, implode('', array_map(static fn (mixed $k): string => '['.(\is_int($k) || \is_string($k) ? json_encode($k, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) : get_debug_type($k)).']', [...$this->keys, $segment]))));
        }

        $this->keys[] = $segment;
        $this->value = $this->value[$segment];
    }
}
