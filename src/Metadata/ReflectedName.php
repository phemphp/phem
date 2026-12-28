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
 * Reads a class or a function by its name.
 *
 * @internal
 */
final class ReflectedName
{
    /**
     * The reflection of a class or a function by its name, or null for another name (a template).
     *
     * @return \ReflectionClass<object>|\ReflectionFunction|null
     */
    public static function of(string $name): \ReflectionClass|\ReflectionFunction|null
    {
        return match (true) {
            class_exists($name) => new \ReflectionClass($name),
            \function_exists($name) => new \ReflectionFunction($name),
            default => null,
        };
    }
}
