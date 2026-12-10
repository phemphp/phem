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

namespace Phem\Tests\Test;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\Shop\ShopCustomer;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\Shop\ShopOrderLine;
use Phem\Tests\Fixtures\Shop\ShopRegistry;
use Phem\Tests\Fixtures\Shop\ShopTag;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The entity props of a mounted component, after the reset of the services before each event:
 * the reset of `doctrine` clears the entity manager (see ShopRegistry). As in a request, the
 * handler gets managed entities, and a user entity of the firewall (see ShopCustomers).
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class DoctrinePropsTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see them).
    private const ADD_ORDER_LINE = 'App\Ui\Doctrine\AddOrderLine';
    private const ADD_ORDER_TAGS = 'App\Ui\Doctrine\AddOrderTags';
    private const CUSTOMER_ORDERS = 'App\Ui\Doctrine\CustomerOrders';

    private EntityManager $manager;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'doctrine']);

        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Fixtures/Shop'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        $this->manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->manager)->createSchema($this->manager->getMetadataFactory()->getAllMetadata());

        self::getContainer()->set('doctrine', new ShopRegistry($this->manager));
    }

    public function testAHandlerSavesAnEntityRelatedToAnEntityProp(): void
    {
        $order = new ShopOrder();
        $this->manager->persist($order);
        $this->manager->flush();

        $this->mount(self::ADD_ORDER_LINE, ['order' => $order])
            ->click('#add')
            ->assertState('added', 1)
            ->click('#add')
            ->assertState('added', 2);

        self::assertCount(2, $this->manager->getRepository(ShopOrderLine::class)->findAll());
    }

    public function testTheHandlerGetsAManagedEntity(): void
    {
        $order = new ShopOrder();
        $this->manager->persist($order);
        $this->manager->flush();

        $this->mount(self::ADD_ORDER_LINE, ['order' => $order])
            ->click('#check')
            ->assertState('managed', true);

        // The handler got the entity of the new unit of work, not the object of the test.
        self::assertSame('', $order->note);
    }

    public function testAnEntityInAListPropIsFoundAgain(): void
    {
        $a = new ShopTag('a');
        $b = new ShopTag('b');
        $this->manager->persist($a);
        $this->manager->persist($b);
        $this->manager->flush();

        $this->mount(self::ADD_ORDER_TAGS, ['tags' => [$a, $b]])
            ->click('#save')
            ->assertState('saved', 1);

        $this->manager->clear();
        $orders = $this->manager->getRepository(ShopOrder::class)->findAll();
        self::assertCount(1, $orders);
        self::assertCount(2, $orders[0]->tags);
    }

    public function testANewEntityPropStaysTheSameObject(): void
    {
        $order = new ShopOrder();

        $this->mount(self::ADD_ORDER_LINE, ['order' => $order])
            ->assertSee('Order : 0')
            ->click('#check')
            ->assertState('managed', false);

        self::assertSame('checked', $order->note);
    }

    public function testAnEntityThatTheTestRemovedStaysAsItIs(): void
    {
        $order = new ShopOrder();
        $this->manager->persist($order);
        $this->manager->flush();

        $component = $this->mount(self::ADD_ORDER_LINE, ['order' => $order]);
        $this->manager->getConnection()->executeStatement('DELETE FROM shop_orders');

        $component->click('#check')->assertSee('Order 1: 0');

        self::assertSame('checked', $order->note);
    }

    public function testAHandlerSavesAnEntityRelatedToTheUser(): void
    {
        $ada = new ShopCustomer('ada');
        $this->manager->persist($ada);
        $this->manager->flush();

        $this->mount(self::CUSTOMER_ORDERS, ['order' => new ShopOrder()], user: $ada)
            ->click('#place')
            ->assertState('placed', 1)
            ->assertState('managed', true)
            ->click('#place')
            ->assertState('placed', 2);

        $this->manager->clear();
        $orders = $this->manager->getRepository(ShopOrder::class)->findBy(['owner' => $ada->id]);
        self::assertCount(2, $orders);
    }

    public function testTheOwnerOfAnEntityPropIsTheSameObjectAsTheUser(): void
    {
        $ada = new ShopCustomer('ada');
        $order = new ShopOrder();
        $order->owner = $ada;
        $this->manager->persist($ada);
        $this->manager->persist($order);
        $this->manager->flush();

        // As a voter that compares the owner with `===`.
        $this->mount(self::CUSTOMER_ORDERS, ['order' => $order], user: $ada)
            ->click('#check')
            ->assertState('owner', true);
    }

    public function testAUserEntityWithNoIdentifierStays(): void
    {
        // The provider cannot refresh a user that is not saved: the events still run.
        $this->mount(self::CUSTOMER_ORDERS, ['order' => new ShopOrder()], user: new ShopCustomer('grace'))
            ->click('#check')
            ->assertState('owner', false);
    }
}
