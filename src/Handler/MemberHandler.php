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

/**
 * A member path as a handler: `onClick={{ tabs.select }}` (`phem_method(tabs, 'select')`). A
 * method is a closure on its object, and a key of an array or a property keeps its value.
 */
final class MemberHandler
{
    public static function of(mixed $object, string $member): mixed
    {
        if (\is_array($object)) {
            return $object[$member] ?? null;
        }

        if (!\is_object($object)) {
            return null;
        }

        $method = [$object, $member];
        if (\is_callable($method)) {
            return \Closure::fromCallable($method);
        }

        return $object->{$member} ?? null;
    }
}
