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
 * The `on` argument of #[Broadcast] and #[Cache]: a class, a list of classes, or a map of a class
 * to its fields (`[Order::class => ['status']]`).
 */
final class EntitiesOn
{
    /**
     * The entities of `on`, with the fields that change it after an update (none: all the fields).
     *
     * @param string|array<array-key, mixed> $on
     * @param string                         $attribute the short name of the attribute, for the error
     *
     * @return array<string, list<string>>
     *
     * @throws \LogicException when `on` is not valid
     */
    public static function parse(string|array $on, string $attribute): array
    {
        $entities = [];
        foreach ((array) $on as $key => $value) {
            [$class, $fields] = \is_int($key) ? [$value, []] : [$key, $value];
            if (!\is_string($class) || '' === $class || !\is_array($fields) || !array_is_list($fields)) {
                throw self::invalid($attribute, \is_int($key) ? get_debug_type($value) : $key);
            }

            $names = [];
            foreach ($fields as $field) {
                $names[] = \is_string($field) && '' !== $field ? $field : throw self::invalid($attribute, $class);
            }

            $entities[ltrim($class, '\\')] = $names;
        }

        return $entities;
    }

    private static function invalid(string $attribute, string $what): \LogicException
    {
        return new \LogicException(\sprintf('The "on" argument of #[%s] is a class, a list of classes, or a class with a list of its fields (`[Order::class => [\'status\']]`): "%s" is not one.', $attribute, $what));
    }
}
