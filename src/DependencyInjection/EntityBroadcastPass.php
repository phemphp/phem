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

namespace Phem\DependencyInjection;

use Phem\Metadata\BroadcastMetadata;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives Phem\Stream\EntityRefreshes the pages and the components of the manifest with
 * #[Broadcast(on: ...)]. With none, it removes the Doctrine listener of the refreshes.
 */
final class EntityBroadcastPass implements CompilerPassInterface
{
    /**
     * @throws \LogicException when the `on` of a #[Broadcast] is not valid
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('phem.entity_refreshes')) {
            return;
        }

        $metadata = new BroadcastMetadata();

        $broadcasters = [];
        foreach (ManifestNames::of($container) as $name) {
            if (self::hasEntities($metadata, $name)) {
                $broadcasters[] = $name;
            }
        }

        if ([] === $broadcasters) {
            $container->removeDefinition('phem.entity_refreshes');
            $container->removeDefinition('phem.entity_broadcast_listener');

            return;
        }

        $container->getDefinition('phem.entity_refreshes')->replaceArgument('$broadcasters', $broadcasters);
    }

    /**
     * Whether a page or a component has #[Broadcast] with entities. An invalid `on` fails the
     * build, not each Doctrine flush.
     *
     * @throws \LogicException when `on` is not valid
     */
    public static function hasEntities(BroadcastMetadata $metadata, string $name): bool
    {
        return [] !== $metadata->entityBroadcasts($name);
    }
}
