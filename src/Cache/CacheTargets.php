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

namespace Phem\Cache;

use Phem\Metadata\BroadcastMetadata;
use Phem\Metadata\CacheMetadata;
use Phem\Metadata\ComponentMetadata;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\EntityChange;
use Phem\Stream\EntityTarget;
use Phem\Stream\EntityTargets;
use Phem\Stream\Topics;

/**
 * The cache tags of an entity change: the URLs of the pages with #[Cache] that show the entity,
 * and the components with #[Broadcast(on: ...)] (see Phem\Attribute\Cache). A component tag
 * purges all the cached pages that render the component.
 */
final class CacheTargets
{
    private readonly EntityTargets $targets;

    /**
     * @param list<string> $names the pages with #[Cache], and the components with #[Broadcast(on: ...)]
     */
    public function __construct(
        Topics $topics,
        BroadcastKeys $keys,
        private readonly array $names = [],
        private readonly BroadcastMetadata $broadcasts = new BroadcastMetadata(),
        private readonly CacheMetadata $caches = new CacheMetadata(),
        private readonly ComponentMetadata $components = new ComponentMetadata(),
    ) {
        $this->targets = new EntityTargets($topics, $keys, $names, $this->watched(...), $broadcasts, $components);
    }

    /**
     * The entities of #[Cache(on: ...)] of each page, with their fields.
     *
     * @return array<string, array<class-string, list<string>>>
     */
    public function entities(): array
    {
        $entities = [];
        foreach ($this->names as $name) {
            if (!$this->components->isComponent($name)) {
                $entities[$name] = $this->caches->entityCaches($name);
            }
        }

        return $entities;
    }

    /**
     * Whether a cached page or a component has a class of `on` that the entity is an instance of.
     */
    public function watches(object $entity): bool
    {
        return $this->targets->watches($entity);
    }

    /**
     * The cache tags of a change, once each.
     *
     * @return list<string>
     */
    public function of(EntityChange $change): array
    {
        return array_values(array_unique(array_map(static fn (EntityTarget $target): string => $target->topic, $this->targets->of($change))));
    }

    /**
     * The entities that purge a page or a component: the classes of #[Cache(on: ...)] and of
     * #[Broadcast(on: ...)] of a page, and the classes of #[Broadcast(on: ...)] of a component.
     *
     * @return array<class-string, list<string>>
     */
    private function watched(string $name): array
    {
        $entities = $this->broadcasts->entityBroadcasts($name);
        if ($this->components->isComponent($name)) {
            return $entities;
        }

        foreach ($this->caches->entityCaches($name) as $class => $fields) {
            $entities[$class] = isset($entities[$class]) ? EntityTargets::merge($entities[$class], $fields) : $fields;
        }

        return $entities;
    }
}
