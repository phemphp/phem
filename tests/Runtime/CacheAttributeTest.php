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

use Phem\Attribute\Broadcast;
use Phem\Attribute\Cache;
use Phem\Metadata\BroadcastMetadata;
use Phem\Metadata\CacheMetadata;
use Phem\Tests\Fixtures\CachedComponent;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\Shop\ShopOrderLine;
use Phem\Tests\Fixtures\Shop\ShopTag;
use Phem\Tests\Fixtures\ShopCachedMissingPage;
use Phem\Tests\Fixtures\ShopCachedOrderPage;
use Phem\Tests\Fixtures\ShopCachedStatusPage;
use Phem\Tests\Fixtures\ShopCachedTagsPage;
use Phem\Tests\Fixtures\ShopOrderPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__).'/Fixtures/CachedPages.php';
require_once \dirname(__DIR__).'/Fixtures/EntityBroadcasting.php';

final class CacheAttributeTest extends TestCase
{
    public function testTheEntitiesOfOn(): void
    {
        self::assertSame([ShopOrder::class => []], new Cache(60, ShopOrder::class)->entities());
        self::assertSame([ShopOrder::class => [], ShopOrderLine::class => []], new Cache(60, ['\\'.ShopOrder::class, ShopOrderLine::class])->entities());
        self::assertSame([ShopOrder::class => ['status'], ShopTag::class => []], new Cache(60, [ShopOrder::class => ['status'], ShopTag::class])->entities());
        self::assertSame([], new Cache(60)->entities());
    }

    /**
     * @param array<array-key, mixed> $on
     */
    #[DataProvider('invalidOn')]
    public function testAnInvalidOn(array $on, string $what): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "on" argument of #[Cache] is a class, a list of classes, or a class with a list of its fields (`[Order::class => [\'status\']]`): "%s" is not one.', $what));

        new Cache(60, $on)->entities();
    }

    /**
     * @return iterable<string, array{0: array<array-key, mixed>, 1: string}>
     */
    public static function invalidOn(): iterable
    {
        yield 'not a string' => [[42], 'int'];
        yield 'an empty class' => [[''], 'string'];
        yield 'fields that are not a list' => [[ShopOrder::class => ['a' => 'status']], ShopOrder::class];
        yield 'an empty field' => [[ShopOrder::class => ['']], ShopOrder::class];
    }

    public function testBroadcastHasTheSameRulesWithItsName(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "on" argument of #[Broadcast] is a class');

        new Broadcast([42])->entities();
    }

    public function testTheMaxAgeIsPositive(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "maxAge" argument of #[Cache] is the seconds that the shared cache keeps the page: give a number over 0, not 0.');

        new Cache(0);
    }

    public function testTheCacheOfAPage(): void
    {
        $metadata = new CacheMetadata();

        self::assertSame(60, $metadata->cache(ShopCachedOrderPage::class)?->maxAge);
        self::assertSame(60, $metadata->cache('Phem\\Tests\\Fixtures\\ShopCachedFunctionPage')?->maxAge);
        self::assertNull($metadata->cache(ShopOrderPage::class));
        self::assertNull($metadata->cache('App\\Ui\\Unknown'));
    }

    public function testTheEntitiesOfTheCacheOfAPage(): void
    {
        $metadata = new CacheMetadata();

        self::assertSame([ShopOrder::class => [], ShopOrderLine::class => []], $metadata->entityCaches(ShopCachedOrderPage::class));
        self::assertSame([ShopOrder::class => ['status']], $metadata->entityCaches(ShopCachedStatusPage::class));
        self::assertSame([], $metadata->entityCaches(ShopCachedTagsPage::class), 'only #[Cache(on: ...)]');
        self::assertSame([ShopTag::class => []], new BroadcastMetadata()->entityBroadcasts(ShopCachedTagsPage::class));
        self::assertSame([], $metadata->entityCaches(ShopOrderPage::class), 'no #[Cache]');
    }

    public function testAClassOfOnExists(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.ShopCachedMissingPage::class.'" has #[Cache(on: ...)] with the class "App\Entity\Nothing", which does not exist.');

        new CacheMetadata()->entityCaches(ShopCachedMissingPage::class);
    }

    public function testAComponentHasNoCache(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"'.CachedComponent::class.'" has #[Cache], but it is a component: a shared cache keeps the response of a page.');

        new CacheMetadata()->cache(CachedComponent::class);
    }
}
