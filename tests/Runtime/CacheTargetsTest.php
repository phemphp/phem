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

use Phem\Cache\CacheTargets;
use Phem\Handler\ObjectIdentifier;
use Phem\Metadata\ComponentMetadata;
use Phem\Path\EntityFinder;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\EntityChange;
use Phem\Stream\PathTopicValues;
use Phem\Stream\Topics;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\Shop\ShopOrderLine;
use Phem\Tests\Fixtures\Shop\ShopTag;
use Phem\Tests\Fixtures\ShopAlerts;
use Phem\Tests\Fixtures\ShopCachedAboutPage;
use Phem\Tests\Fixtures\ShopCachedOrderPage;
use Phem\Tests\Fixtures\ShopCachedOrdersPage;
use Phem\Tests\Fixtures\ShopCachedStatusPage;
use Phem\Tests\Fixtures\ShopCachedTagsPage;
use Phem\Tests\Fixtures\ShopLineItem;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__).'/Fixtures/EntityBroadcasting.php';
require_once \dirname(__DIR__).'/Fixtures/CachedPages.php';

final class CacheTargetsTest extends TestCase
{
    private const NAMES = [ShopCachedOrderPage::class, ShopCachedStatusPage::class, ShopCachedOrdersPage::class, ShopCachedTagsPage::class, ShopCachedAboutPage::class, ShopAlerts::class, ShopLineItem::class];

    private Topics $topics;
    private CacheTargets $targets;

    protected function setUp(): void
    {
        $metadata = new ComponentMetadata();
        $this->topics = new Topics($metadata, 's3cret', values: new PathTopicValues($metadata, self::identifier(), self::finder()));
        $this->targets = new CacheTargets($this->topics, new BroadcastKeys('s3cret', self::identifier(), $metadata), self::NAMES, $metadata);
    }

    public function testAnEntityPurgesTheUrlOfItsPathPropAndAllTheUrlsOfAPageWithNoEntityProp(): void
    {
        $order = self::order(42);

        self::assertEqualsCanonicalizing([
            ShopCachedOrderPage::class.'?order%5Bid%5D=42',
            ShopCachedOrdersPage::class,
            // ShopCachedStatusPage and ShopAlerts purge for their fields only.
        ], $this->names($this->targets->of(new EntityChange($order, true, ['note']))));
    }

    public function testAFieldListPurgesAfterAnUpdateOfTheseFieldsOnly(): void
    {
        $order = self::order(42);
        $status = ShopCachedStatusPage::class.'?order%5Bid%5D=42';

        self::assertNotContains($status, $this->names($this->targets->of(new EntityChange($order, true, ['note']))));
        self::assertContains($status, $this->names($this->targets->of(new EntityChange($order, true, ['status']))));
        self::assertContains($status, $this->names($this->targets->of(new EntityChange($order))), 'an insert or a delete');
    }

    public function testARelatedEntitySelectsTheUrlOfItsAssociation(): void
    {
        $order = self::order(42);
        $line = new ShopOrderLine($order);
        $line->id = 7;

        self::assertEqualsCanonicalizing([
            ShopCachedOrderPage::class.'?order%5Bid%5D=42',
            // A component tag purges all the cached pages that render it, with no key.
            ShopAlerts::class,
            ShopLineItem::class,
        ], $this->names($this->targets->of(new EntityChange($line, true, ['quantity'], [$order]))));
    }

    public function testTheEntitiesOfTheBroadcastOfACachedPagePurgeIt(): void
    {
        self::assertTrue($this->targets->watches(new ShopTag('urgent')));
        self::assertSame([ShopCachedTagsPage::class], $this->names($this->targets->of(new EntityChange(new ShopTag('urgent')))));
    }

    public function testAnEntityOfNoCachedPagePurgesNothing(): void
    {
        self::assertFalse($this->targets->watches(new \stdClass()));
        self::assertSame([], $this->targets->of(new EntityChange(new \stdClass())));
    }

    public function testTheEntitiesToCheckAreTheEntitiesOfTheCacheOfEachPage(): void
    {
        self::assertSame([
            ShopCachedOrderPage::class => [ShopOrder::class => [], ShopOrderLine::class => []],
            ShopCachedStatusPage::class => [ShopOrder::class => ['status']],
            ShopCachedOrdersPage::class => [ShopOrder::class => []],
            ShopCachedTagsPage::class => [],
            ShopCachedAboutPage::class => [],
        ], $this->targets->entities());
    }

    public function testATagIsTheTopicOfThePageRender(): void
    {
        $order = self::order(42);

        $tags = $this->targets->of(new EntityChange($order, true, ['note']));

        self::assertContains($this->topics->ofCachedPage(ShopCachedOrderPage::class, ['order' => '42'], props: ['order' => $order])[1], $tags);
        self::assertContains($this->topics->pageTopic(ShopCachedOrdersPage::class), $tags);
    }

    /**
     * @param list<string> $tags
     *
     * @return list<string>
     */
    private function names(array $tags): array
    {
        return array_map(fn (string $tag): string => substr($this->topics->name($tag), \strlen('phem:')), $tags);
    }

    private static function order(int $id): ShopOrder
    {
        $order = new ShopOrder();
        $order->id = $id;

        return $order;
    }

    private static function identifier(): ObjectIdentifier
    {
        return new class implements ObjectIdentifier {
            public function identify(object $value): ?array
            {
                return $value instanceof ShopOrder || $value instanceof ShopOrderLine ? ['id' => $value->id] : null;
            }
        };
    }

    private static function finder(): EntityFinder
    {
        return new class implements EntityFinder {
            public function supports(string $class): bool
            {
                return is_a($class, ShopOrder::class, true) || is_a($class, ShopOrderLine::class, true);
            }

            public function find(string $class, mixed $id): ?object
            {
                return null;
            }
        };
    }
}
