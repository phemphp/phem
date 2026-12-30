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

use Phem\Binding\EnumCase;

/**
 * Converts a value of the browser (a string, a bool, a list of strings, or null) to a PHP type.
 * Each method returns null when the value does not fit.
 *
 * @internal
 */
final class ValueConverter
{
    /**
     * Converts a value to the type of a property. With no type, it takes any value of the browser.
     */
    public static function to(?\ReflectionType $type, mixed $value): ?ConvertedValue
    {
        if (!self::isBrowserValue($value)) {
            return null;
        }

        if (null === $type) {
            return new ConvertedValue($value);
        }

        $types = match (true) {
            $type instanceof \ReflectionNamedType => [$type],
            $type instanceof \ReflectionUnionType => $type->getTypes(),
            default => [],
        };

        $names = [];
        foreach ($types as $t) {
            if ($t instanceof \ReflectionNamedType) {
                $names[] = $t->getName();
            }
        }

        if ($type->allowsNull() && !\in_array('null', $names, true)) {
            $names[] = 'null';
        }

        // An empty field is null for a nullable property that does not take a string.
        if ('' === $value && \in_array('null', $names, true) && !array_intersect($names, ['string', 'mixed'])) {
            return new ConvertedValue(null);
        }

        return self::toOneOf($names, $value);
    }

    /**
     * Converts a value to the type of a current value, for a value in an array: a string, an int,
     * a float, a bool, or a backed enum. A null takes any value of the browser.
     */
    public static function like(mixed $current, mixed $value): ?ConvertedValue
    {
        if (!self::isBrowserValue($value)) {
            return null;
        }

        if (null === $current) {
            return new ConvertedValue($value);
        }

        if (!\is_array($current)) {
            $type = self::typeOf($current);

            return null !== $type ? self::toOneOf([$type], $value) : null;
        }

        return \is_array($value) ? self::likeItems($current, $value) : null;
    }

    /**
     * Converts a list to the type of the items of the current list, when they have one type.
     *
     * @param array<array-key, mixed> $current
     * @param array<array-key, mixed> $value
     */
    private static function likeItems(array $current, array $value): ?ConvertedValue
    {
        $types = array_unique(array_map(self::typeOf(...), $current));
        $type = 1 === \count($types) ? reset($types) : null;
        if (null === $type) {
            return new ConvertedValue(array_values($value));
        }

        $items = [];
        foreach ($value as $item) {
            $converted = self::toOneOf([$type], $item);
            if (null === $converted) {
                return null;
            }

            $items[] = $converted->value;
        }

        return new ConvertedValue($items);
    }

    /**
     * The type of a value in an array, for like().
     */
    private static function typeOf(mixed $value): ?string
    {
        return match (true) {
            $value instanceof \BackedEnum => $value::class,
            \is_string($value) => 'string',
            \is_int($value) => 'int',
            \is_float($value) => 'float',
            \is_bool($value) => 'bool',
            default => null,
        };
    }

    /**
     * The value as the first type that it fits.
     *
     * @param list<string> $types
     */
    private static function toOneOf(array $types, mixed $value): ?ConvertedValue
    {
        // The type of the value first (`int|string` keeps "3" a string), then a conversion.
        foreach ([true, false] as $exact) {
            foreach ($types as $type) {
                $converted = self::toType($type, $value, $exact);
                if (null !== $converted) {
                    return $converted;
                }
            }
        }

        return null;
    }

    private static function toType(string $type, mixed $value, bool $exact): ?ConvertedValue
    {
        $ok = match ($type) {
            'mixed' => self::isJson($value),
            'null' => null === $value,
            'string' => (\is_string($value) && mb_check_encoding($value, 'UTF-8')) || (!$exact && (\is_int($value) || \is_float($value))),
            'bool' => \is_bool($value),
            'true' => true === $value,
            'false' => false === $value,
            'int' => \is_int($value) || (!$exact && \is_string($value) && 1 === preg_match('/\A-?\d{1,18}\z/', $value)),
            'float' => (\is_float($value) && is_finite($value)) || (!$exact && (\is_int($value) || (\is_string($value) && 1 === preg_match('/\A-?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?\z/', $value) && is_finite((float) $value)))),
            'array', 'iterable' => \is_array($value) && self::isJson($value),
            default => false,
        };

        if ($ok) {
            return new ConvertedValue(match ($type) {
                'string' => \is_scalar($value) ? (string) $value : $value,
                'int' => \is_string($value) ? (int) $value : $value,
                'float' => \is_string($value) || \is_int($value) ? (float) $value : $value,
                default => $value,
            });
        }

        if ($exact || !is_subclass_of($type, \BackedEnum::class) || (!\is_string($value) && !\is_int($value))) {
            return null;
        }

        $case = EnumCase::from($type, $value);

        return null !== $case ? new ConvertedValue($case) : null;
    }

    /**
     * A value that the state can keep: text in UTF-8 and finite numbers, also in the keys and the
     * values of an array. The JSON of the state has no other (`?q=%FF`, `1e999`).
     */
    private static function isJson(mixed $value): bool
    {
        if (\is_string($value)) {
            return mb_check_encoding($value, 'UTF-8');
        }

        if (\is_float($value)) {
            return is_finite($value);
        }

        if (!\is_array($value)) {
            return true;
        }

        foreach ($value as $key => $item) {
            if (!self::isJson($key) || !self::isJson($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A value that a form field gives: a scalar, null, or a list of strings (`<select multiple>`,
     * checkboxes).
     */
    private static function isBrowserValue(mixed $value): bool
    {
        if (\is_array($value)) {
            return array_is_list($value) && array_all($value, static fn (mixed $v): bool => \is_string($v));
        }

        return null === $value || \is_scalar($value);
    }
}
