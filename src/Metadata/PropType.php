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

/**
 * The type of a property.
 *
 * @internal
 */
final class PropType
{
    /**
     * Whether a property of this type can get an array: no type, `array`, `iterable`, `mixed`, or
     * a union with one.
     */
    public static function acceptsArray(?\ReflectionType $type): bool
    {
        return match (true) {
            null === $type => true,
            $type instanceof \ReflectionNamedType => \in_array($type->getName(), ['array', 'iterable', 'mixed'], true),
            $type instanceof \ReflectionUnionType => array_any($type->getTypes(), self::acceptsArray(...)),
            default => false,
        };
    }
}
