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

namespace Phem\Tests\Runtime;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Phem\Cache\MemoryCachePurger;
use Phem\Doctrine\CachePurgeListener;
use Phem\Stream\Topics;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The purge of the cached pages in the container of an app with Doctrine (see
 * Phem\Tests\Fixtures\DoctrineBundle): the services, their arguments and their listeners.
 */
final class CachePurgeContainerTest extends TestCase
{
    private ?TestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    public function testAFlushPurgesTheCachedPagesOfTheEntityAtTheEndOfTheRequest(): void
    {
        $this->kernel = new TestKernel('doctrine', true);
        $this->kernel->boot();
        $manager = self::manager();
        $doctrine = $this->createStub(ManagerRegistry::class);
        $doctrine->method('getManagerForClass')->willReturnCallback(static fn (string $class): ?EntityManager => str_starts_with($class, 'Phem\\Tests\\Fixtures\\Shop\\') ? $manager : null);
        $container = $this->kernel->getContainer();
        $container->set('doctrine', $doctrine);
        $services = $container->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $services);

        // DoctrineBundle adds the listeners of the doctrine.event_listener tag to the entity manager.
        $listeners = $container->getParameter('test.doctrine_listeners');
        self::assertIsArray($listeners);
        self::assertSame([['event' => 'onFlush', 'priority' => -1024], ['event' => 'postFlush']], $listeners['phem.doctrine.cache_purge_listener'] ?? null);
        $listener = $services->get('phem.doctrine.cache_purge_listener');
        self::assertInstanceOf(CachePurgeListener::class, $listener);
        $manager->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], $listener);

        $manager->persist(new ShopOrder());
        $manager->flush();

        $purger = $services->get('phem.test.cache_purger');
        self::assertInstanceOf(MemoryCachePurger::class, $purger);
        self::assertSame([], $purger->purges(), 'at the end of the request');

        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new TerminateEvent($this->kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);

        $topics = $services->get('phem.topics');
        self::assertInstanceOf(Topics::class, $topics);
        self::assertSame([[$topics->pageTopic('App\Ui\Cache\CachedOrdersPage')]], $purger->purges());
    }

    private static function manager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Fixtures/Shop'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        return $manager;
    }
}
