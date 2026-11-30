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

namespace Phem\Attribute;

/**
 * A page or a component that gets the Turbo Streams of other requests (see Phem\Stream\Streams):
 * `$this->streams->toPage(GuestbookPage::class)->refresh('entries')`. After each event handler of a
 * class component with #[Broadcast] that does not throw, the other browsers render the component
 * again. With #[Broadcast] on some handler methods, only these handlers do it.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION | \Attribute::TARGET_METHOD)]
final class Broadcast
{
    /**
     * @param string|array<array-key, mixed> $on       the entities that refresh it: a class, a list
     *                                                 of classes, or a map of a class to the fields
     *                                                 that refresh it
     *                                                 (`[Order::class => ['status']]`)
     * @param bool                           $handlers false: the handlers of the class component do
     *                                                 not refresh it in the other browsers, only
     *                                                 the streams of other requests do
     */
    public function __construct(
        public readonly string|array $on = [],
        public readonly bool $handlers = true,
    ) {
    }

    /**
     * The entities of `on`, with the fields that refresh after an update (none: all the fields).
     *
     * @return array<string, list<string>>
     *
     * @throws \LogicException when `on` is not valid
     */
    public function entities(): array
    {
        $entities = [];
        foreach ((array) $this->on as $key => $value) {
            [$class, $fields] = \is_int($key) ? [$value, []] : [$key, $value];
            if (!\is_string($class) || '' === $class || !\is_array($fields) || !array_is_list($fields)) {
                throw self::invalid(\is_int($key) ? get_debug_type($value) : $key);
            }

            $names = [];
            foreach ($fields as $field) {
                $names[] = \is_string($field) && '' !== $field ? $field : throw self::invalid($class);
            }

            $entities[ltrim($class, '\\')] = $names;
        }

        return $entities;
    }

    private static function invalid(string $what): \LogicException
    {
        return new \LogicException(\sprintf('The "on" argument of #[Broadcast] is a class, a list of classes, or a class with a list of its fields (`[Order::class => [\'status\']]`): "%s" is not one.', $what));
    }
}
