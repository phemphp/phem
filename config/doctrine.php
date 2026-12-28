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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Phem\Cache\CachePurge;
use Phem\Cache\CacheTargets;
use Phem\Doctrine\CachePurgeListener;
use Phem\Doctrine\DoctrineEntityFinder;
use Phem\Doctrine\DoctrineObjectIdentifier;
use Phem\Doctrine\DoctrineTransactionRunner;
use Phem\Doctrine\EntityBroadcastListener;
use Phem\Doctrine\EntityOnCheck;
use Phem\EventListener\CachePurgeFlushListener;
use Phem\Stream\EntityRefreshes;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('phem.transaction_runner', DoctrineTransactionRunner::class)
        ->args([service('doctrine')]);

    $services->set('phem.entity_finder', DoctrineEntityFinder::class)
        ->args([service('doctrine')]);

    $services->set('phem.object_identifier', DoctrineObjectIdentifier::class)
        ->args([service('doctrine')]);

    $services->set('phem.entity_refreshes', EntityRefreshes::class)
        ->args([
            '$streams' => service('phem.streams'),
            '$topics' => service('phem.topics'),
            '$keys' => service('phem.broadcast_keys'),
            '$broadcasters' => abstract_arg('the pages and the components with #[Broadcast(on: ...)], set by EntityBroadcastPass'),
            '$broadcasts' => service('phem.broadcast_metadata'),
            '$components' => service('phem.component_metadata'),
        ]);

    $services->set('phem.doctrine.entity_on_check', EntityOnCheck::class)
        ->args([service('doctrine')]);

    $services->set('phem.entity_broadcast_listener', EntityBroadcastListener::class)
        ->args([
            service('phem.entity_refreshes'),
            service('phem.doctrine.entity_on_check'),
            service('phem.sender_token'),
        ])
        // After the other onFlush listeners: their changes are in the unit of work.
        ->tag('doctrine.event_listener', ['event' => 'onFlush', 'priority' => -1024])
        ->tag('doctrine.event_listener', ['event' => 'postFlush'])
        ->tag('kernel.reset', ['method' => 'reset']);

    // The purge of the pages with #[Cache] (see CachePass).
    $services->set('phem.cache_targets', CacheTargets::class)
        ->args([
            '$topics' => service('phem.topics'),
            '$keys' => service('phem.broadcast_keys'),
            '$names' => abstract_arg('the pages with #[Cache] and the components with #[Broadcast(on: ...)], set by CachePass'),
            '$broadcasts' => service('phem.broadcast_metadata'),
            '$caches' => service('phem.cache_metadata'),
            '$components' => service('phem.component_metadata'),
        ]);

    $services->set('phem.cache_purge', CachePurge::class)
        ->args([service('phem.cache.purger')])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('phem.doctrine.cache_purge_listener', CachePurgeListener::class)
        ->args([
            service('phem.cache_targets'),
            service('phem.cache_purge'),
            service('phem.doctrine.entity_on_check'),
        ])
        // After the other onFlush listeners: their changes are in the unit of work.
        ->tag('doctrine.event_listener', ['event' => 'onFlush', 'priority' => -1024])
        ->tag('doctrine.event_listener', ['event' => 'postFlush'])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('phem.listener.cache_purge_flush', CachePurgeFlushListener::class)
        ->args([service('phem.cache_purge')])
        // Before the streams publish their refreshes (-50 and 0): a browser that refreshes gets the
        // new page. At the end of a process, it purges again after the other listeners: their
        // flushes purge too.
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -40])
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onProcessEnd', 'priority' => 8])
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onProcessEnd', 'priority' => -1024])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'onProcessEnd', 'priority' => 8])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'onProcessEnd', 'priority' => -1024])
        ->tag('kernel.event_listener', ['event' => 'Symfony\\Component\\Messenger\\Event\\WorkerMessageHandledEvent', 'method' => 'onProcessEnd', 'priority' => 8])
        ->tag('kernel.event_listener', ['event' => 'Symfony\\Component\\Messenger\\Event\\WorkerMessageHandledEvent', 'method' => 'onProcessEnd', 'priority' => -1024])
        // A message that failed after a flush: the changes of the flush are in the database.
        ->tag('kernel.event_listener', ['event' => 'Symfony\\Component\\Messenger\\Event\\WorkerMessageFailedEvent', 'method' => 'onProcessEnd', 'priority' => 8])
        ->tag('kernel.event_listener', ['event' => 'Symfony\\Component\\Messenger\\Event\\WorkerMessageFailedEvent', 'method' => 'onProcessEnd', 'priority' => -1024]);
};
