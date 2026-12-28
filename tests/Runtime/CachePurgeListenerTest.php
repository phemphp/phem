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
use Phem\Cache\CachePurge;
use Phem\Cache\CacheTargets;
use Phem\Cache\MemoryCachePurger;
use Phem\Doctrine\CachePurgeListener;
use Phem\Doctrine\DoctrineEntityFinder;
use Phem\Doctrine\DoctrineObjectIdentifier;
use Phem\Doctrine\EntityOnCheck;
use Phem\Metadata\ComponentMetadata;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\PathTopicValues;
use Phem\Stream\Topics;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\Shop\ShopOrderLine;
use Phem\Tests\Fixtures\Shop\ShopTag;
use Phem\Tests\Fixtures\ShopAlerts;
use Phem\Tests\Fixtures\ShopCachedObjectPage;
use Phem\Tests\Fixtures\ShopCachedOrderPage;
use Phem\Tests\Fixtures\ShopCachedOrdersPage;
use Phem\Tests\Fixtures\ShopCachedStatusPage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__).'/Fixtures/EntityBroadcasting.php';
require_once \dirname(__DIR__).'/Fixtures/CachedPages.php';

#[RequiresPhpExtension('pdo_sqlite')]
final class CachePurgeListenerTest extends TestCase
{
    use LargeFlush;

    private EntityManager $manager;
    private ManagerRegistry $doctrine;
    private ComponentMetadata $metadata;
    private Topics $topics;
    private BroadcastKeys $keys;
    private MemoryCachePurger $purger;
    private CachePurge $purge;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Fixtures/Shop'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        $this->manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->manager)->createSchema($this->manager->getMetadataFactory()->getAllMetadata());

        $this->doctrine = $doctrine = $this->createStub(ManagerRegistry::class);
        $doctrine->method('getManagerForClass')->willReturnCallback(fn (string $class): ?EntityManager => str_starts_with($class, 'Phem\\Tests\\Fixtures\\Shop\\') ? $this->manager : null);

        $this->metadata = new ComponentMetadata();
        $identifier = new DoctrineObjectIdentifier($doctrine);
        $this->topics = new Topics($this->metadata, 's3cret', values: new PathTopicValues($this->metadata, $identifier, new DoctrineEntityFinder($doctrine)));
        $this->keys = new BroadcastKeys('s3cret', $identifier, $this->metadata);
        $this->purger = new MemoryCachePurger();
        $this->purge = new CachePurge($this->purger);

        $this->listen([ShopCachedOrderPage::class, ShopCachedStatusPage::class, ShopCachedOrdersPage::class, ShopAlerts::class]);
    }

    public function testAnInsertPurgesWithTheNewIdentifierAfterTheFlush(): void
    {
        $order = new ShopOrder();
        $this->manager->persist($order);
        $this->manager->flush();

        self::assertNotNull($order->id);
        self::assertEqualsCanonicalizing([
            ShopCachedOrderPage::class.'?order%5Bid%5D='.$order->id,
            ShopCachedStatusPage::class.'?order%5Bid%5D='.$order->id,
            ShopCachedOrdersPage::class,
            ShopAlerts::class,
        ], $this->purged());
    }

    public function testThePurgeWaitsForTheEndOfTheRequest(): void
    {
        $this->manager->persist(new ShopOrder());
        $this->manager->flush();

        self::assertSame([], $this->purger->purges(), 'CachePurgeFlushListener flushes the purge');
    }

    public function testAnUpdatePurgesForTheFieldsOfOn(): void
    {
        $order = $this->saved(new ShopOrder());

        $order->note = 'Ring twice';
        $this->manager->flush();

        self::assertEqualsCanonicalizing([ShopCachedOrderPage::class.'?order%5Bid%5D='.$order->id, ShopCachedOrdersPage::class], $this->purged(), 'not a field of ShopCachedStatusPage and ShopAlerts');

        $order->status = 'shipped';
        $this->manager->flush();

        self::assertContains(ShopCachedStatusPage::class.'?order%5Bid%5D='.$order->id, $this->purged());
    }

    public function testAChangeOfACollectionIsAChangeOfItsField(): void
    {
        $order = $this->saved(new ShopOrder());
        $tag = $this->saved(new ShopTag('urgent'));

        $order->tags->add($tag);
        $this->manager->flush();

        self::assertContains(ShopAlerts::class, $this->purged());
    }

    public function testALinePurgesThePageOfItsOrder(): void
    {
        $order = $this->saved(new ShopOrder());
        $line = $this->saved(new ShopOrderLine($order));

        $line->quantity = 3;
        $this->manager->flush();

        self::assertEqualsCanonicalizing([ShopCachedOrderPage::class.'?order%5Bid%5D='.$order->id, ShopAlerts::class], $this->purged());
    }

    public function testADeletePurgesWithTheOldIdentifier(): void
    {
        $order = $this->saved(new ShopOrder());
        $id = $order->id;

        $this->manager->remove($order);
        $this->manager->flush();

        self::assertContains(ShopCachedOrderPage::class.'?order%5Bid%5D='.$id, $this->purged());
    }

    public function testAFlushThatThrowsPurgesNothing(): void
    {
        $order = $this->saved(new ShopOrder());

        $order->status = 'shipped';
        $this->manager->getConnection()->executeStatement('DROP TABLE shop_orders');

        try {
            $this->manager->flush();
            self::fail('The flush throws.');
        } catch (\Throwable) {
        }

        self::assertSame([], $this->purged());
    }

    public function testAFlushInAFlushKeepsThePurgesOfBoth(): void
    {
        $order = $this->saved(new ShopOrder());
        $other = $this->saved(new ShopOrder());

        // A postFlush listener before Phem's flushes again (an audit log).
        $nested = new class($this->manager, $other) {
            private bool $done = false;

            public function __construct(private readonly EntityManager $manager, private readonly ShopOrder $other)
            {
            }

            public function postFlush(): void
            {
                if (!$this->done) {
                    $this->done = true;
                    $this->other->note = 'Audited';
                    $this->manager->flush();
                }
            }
        };
        $events = $this->manager->getEventManager();
        $listeners = $events->getListeners(Events::postFlush);
        foreach ($listeners as $listener) {
            $events->removeEventListener([Events::postFlush], $listener);
        }

        $events->addEventListener([Events::postFlush], $nested);
        foreach ($listeners as $listener) {
            $events->addEventListener([Events::postFlush], $listener);
        }

        $order->note = 'Ring twice';
        $this->manager->flush();

        $purged = $this->purged();
        self::assertContains(ShopCachedOrderPage::class.'?order%5Bid%5D='.$order->id, $purged);
        self::assertContains(ShopCachedOrderPage::class.'?order%5Bid%5D='.$other->id, $purged);
    }

    #[Group('performance')]
    public function testTheTimeOfAFlushGrowsLinearlyWithItsEntities(): void
    {
        self::assertLinearFlush($this->manager);
    }

    public function testAClassOfOnIsAnEntity(): void
    {
        $this->listen([ShopCachedObjectPage::class]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.ShopCachedObjectPage::class.'" has #[Cache(on: ...)] with the class "ArrayObject", which is not a Doctrine entity.');

        $this->manager->persist(new ShopOrder());
        $this->manager->flush();
    }

    /**
     * @param list<string> $names
     */
    private function listen(array $names): void
    {
        $targets = new CacheTargets($this->topics, $this->keys, $names, $this->metadata);
        $this->manager->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], new CachePurgeListener($targets, $this->purge, new EntityOnCheck($this->doctrine)));
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function saved(object $entity): object
    {
        $this->manager->persist($entity);
        $this->manager->flush();
        $this->purged();

        return $entity;
    }

    /**
     * The names of the purged tags since the last call: the page or the component, and the
     * route values of a page.
     *
     * @return list<string>
     */
    private function purged(): array
    {
        $this->purge->flush();
        $tags = $this->purger->tags();
        $this->purger->reset();

        return array_map(fn (string $tag): string => substr($this->topics->name($tag), \strlen('phem:')), $tags);
    }
}
