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

namespace Phem\Tests\Fixtures;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * A stand-in for DoctrineBundle: Phem loads its Doctrine services when the kernel has a bundle
 * with this name. The test sets the `doctrine` service, and adds the listeners of the
 * `doctrine.event_listener` tag to its entity manager (see CachePurgeContainerTest). As in
 * DoctrineBundle, the services resetter resets the `doctrine` service (see ShopRegistry).
 */
final class DoctrineBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->setDefinition('doctrine', new Definition(ManagerRegistry::class))
            ->setSynthetic(true)
            ->setPublic(true)
            ->addTag('kernel.reset', ['method' => 'reset', 'on_invalid' => 'ignore']);

        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $listeners = [];
                foreach ($container->findTaggedServiceIds('doctrine.event_listener') as $id => $tags) {
                    $listeners[$id] = $tags;
                    $container->getDefinition($id)->setPublic(true);
                }

                // The doctrine.event_listener tags of each service.
                $container->setParameter('test.doctrine_listeners', $listeners);
            }
        }, PassConfig::TYPE_BEFORE_REMOVING);
    }
}
