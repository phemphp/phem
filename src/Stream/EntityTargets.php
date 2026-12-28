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

namespace Phem\Stream;

use Phem\Metadata\BroadcastMetadata;
use Phem\Metadata\ComponentMetadata;

/**
 * The URLs of the pages, and the instances of the components, that show the entity of a change:
 * the targets of the refreshes (see EntityRefreshes) and of the cache purges (see
 * Phem\Cache\CacheTargets).
 */
final class EntityTargets
{
    /**
     * @var array<class-string, list<array{0: string, 1: list<string>}>> entity class => [the page or the component, its fields]
     */
    private array $matches = [];

    /**
     * @param list<string>                                        $names    the pages and the components that watch entities
     * @param \Closure(string): array<class-string, list<string>> $entities the entities of a page or a component, with their fields
     */
    public function __construct(
        private readonly Topics $topics,
        private readonly BroadcastKeys $keys,
        private readonly array $names,
        private readonly \Closure $entities,
        private readonly BroadcastMetadata $broadcasts = new BroadcastMetadata(),
        private readonly ComponentMetadata $components = new ComponentMetadata(),
    ) {
    }

    /**
     * The entities of each page and component, with their fields.
     *
     * @return array<string, array<class-string, list<string>>>
     */
    public function entities(): array
    {
        $entities = [];
        foreach ($this->names as $name) {
            $entities[$name] = ($this->entities)($name);
        }

        return $entities;
    }

    /**
     * Whether a page or a component watches a class that the entity is an instance of.
     */
    public function watches(object $entity): bool
    {
        return [] !== $this->matches($entity);
    }

    /**
     * The targets of a change, once each.
     *
     * @return list<EntityTarget>
     */
    public function of(EntityChange $change): array
    {
        $targets = [];
        foreach ($this->matches($change->entity) as [$name, $fields]) {
            // An insert and a delete change all the fields.
            if ($change->updated && [] !== $fields && [] === array_intersect($fields, $change->fields)) {
                continue;
            }

            foreach ($this->targets($name, [$change->entity, ...$change->related]) as $target) {
                $targets[$target->topic.' '.$target->key] = $target;
            }
        }

        return array_values($targets);
    }

    /**
     * The fields of two classes that the entity is an instance of: a class with no fields
     * changes for all the fields.
     *
     * @param list<string>|null $fields the fields of the classes before, or null for none
     * @param list<string>      $of
     *
     * @return list<string>
     */
    public static function merge(?array $fields, array $of): array
    {
        if (null === $fields) {
            return $of;
        }

        if ([] === $fields || [] === $of) {
            return [];
        }

        return array_values(array_unique([...$fields, ...$of]));
    }

    /**
     * The pages and the components with a class that the entity is an instance of, with their
     * fields (none: all the fields).
     *
     * @return list<array{0: string, 1: list<string>}>
     */
    private function matches(object $entity): array
    {
        if (isset($this->matches[$entity::class])) {
            return $this->matches[$entity::class];
        }

        $matches = [];
        foreach ($this->names as $name) {
            $fields = null;
            foreach (($this->entities)($name) as $class => $of) {
                if ($entity instanceof $class) {
                    $fields = self::merge($fields, $of);
                }
            }

            if (null !== $fields) {
                $matches[] = [$name, $fields];
            }
        }

        return $this->matches[$entity::class] = $matches;
    }

    /**
     * The URLs of a page, or the instances of a component, that show one of the entities.
     *
     * @param list<object> $entities the entity of the change, and its related entities
     *
     * @return list<EntityTarget>
     */
    private function targets(string $name, array $entities): array
    {
        $component = $this->components->isComponent($name);

        // The route values of a page: a function page also gets services and the current user.
        $props = $component ? $this->broadcasts->broadcastKeyTypes($name) : $this->topics->paths($name);

        $targets = [];
        foreach ($props as $prop => $type) {
            foreach ($entities as $entity) {
                if (self::fits($type, $entity)) {
                    $targets[] = $component
                        ? new EntityTarget($this->topics->toComponent($name), $this->keys->ofProp($name, $prop, $entity))
                        : new EntityTarget($this->topics->toPageProp($name, $prop, $entity));
                }
            }
        }

        if ([] !== $targets) {
            return $targets;
        }

        return [$component
            ? new EntityTarget($this->topics->toComponent($name), $this->keys->ofComponent($name))
            : new EntityTarget($this->topics->pageTopic($name)),
        ];
    }

    /**
     * Whether a prop of this type can have the entity: a class type of the entity, also in a union.
     */
    private static function fits(?\ReflectionType $type, object $entity): bool
    {
        return match (true) {
            $type instanceof \ReflectionNamedType => !$type->isBuiltin() && is_a($entity, $type->getName()),
            $type instanceof \ReflectionUnionType => array_any($type->getTypes(), static fn (\ReflectionType $t): bool => self::fits($t, $entity)),
            default => false,
        };
    }
}
