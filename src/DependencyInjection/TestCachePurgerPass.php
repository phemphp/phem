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

use Phem\Cache\MemoryCachePurger;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * In the tests (`framework.test: true`), the cache purges go to a MemoryCachePurger: a test runs
 * with no HTTP cache.
 */
final class TestCachePurgerPass implements CompilerPassInterface
{
    /**
     * The service of the MemoryCachePurger.
     */
    public const ID = 'phem.test.cache_purger';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('test.service_container') || !$container->has('phem.cache.purger')) {
            return;
        }

        $container->setDefinition(self::ID, new Definition(MemoryCachePurger::class))->setPublic(true);
        $container->setAlias('phem.cache.purger', self::ID);
    }
}
