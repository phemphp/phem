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
 * The refreshes of an entity change for the pages and the components with
 * #[Broadcast(on: ...)] (see Phem\Attribute\Broadcast).
 */
final class EntityRefreshes
{
    private readonly EntityTargets $targets;

    /**
     * @param list<string> $broadcasters the pages and the components with #[Broadcast(on: ...)]
     */
    public function __construct(
        private readonly Streams $streams,
        Topics $topics,
        BroadcastKeys $keys,
        array $broadcasters = [],
        BroadcastMetadata $broadcasts = new BroadcastMetadata(),
        ComponentMetadata $components = new ComponentMetadata(),
    ) {
        $this->targets = new EntityTargets($topics, $keys, $broadcasters, $broadcasts->entityBroadcasts(...), $broadcasts, $components);
    }

    /**
     * The entities of each page and component with #[Broadcast(on: ...)], with their fields.
     *
     * @return array<string, array<class-string, list<string>>>
     */
    public function entities(): array
    {
        return $this->targets->entities();
    }

    /**
     * Whether a page or a component has a class of `on` that the entity is an instance of.
     */
    public function watches(object $entity): bool
    {
        return $this->targets->watches($entity);
    }

    /**
     * The targets of the refreshes of a change, once each.
     *
     * @return list<PageStreams>
     */
    public function of(EntityChange $change): array
    {
        return array_map(fn (EntityTarget $target): PageStreams => new PageStreams($this->streams, $target->topic, $target->key), $this->targets->of($change));
    }
}
