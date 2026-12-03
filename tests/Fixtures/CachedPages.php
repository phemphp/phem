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

use Phem\Attribute\Broadcast;
use Phem\Attribute\Cache;
use Phem\Attribute\Component;
use Phem\Attribute\Path;
use Phem\Tests\Fixtures\Shop\ShopOrder;
use Phem\Tests\Fixtures\Shop\ShopOrderLine;
use Phem\Tests\Fixtures\Shop\ShopTag;

// The pages with #[Cache], for the cache purges (see Phem\Cache\CacheTargets). Plain PHP, not
// compiled by phemc.

/** The URL of the order of the #[Path], also for a change of one of its lines. */
#[Cache(maxAge: 60, on: [ShopOrder::class, ShopOrderLine::class])]
final class ShopCachedOrderPage
{
    #[Path] public ShopOrder $order;
}

/** The URL of the order, only for a change of its status. */
#[Cache(maxAge: 60, on: [ShopOrder::class => ['status']])]
final class ShopCachedStatusPage
{
    #[Path] public ShopOrder $order;
}

/** A page with no entity prop: all its URLs. */
#[Cache(maxAge: 60, on: ShopOrder::class)]
final class ShopCachedOrdersPage
{
    #[Path] public int $page = 1;
}

/** A page with #[Broadcast(on: ...)] and no `on` in #[Cache]: the entities of #[Broadcast] purge it. */
#[Cache(maxAge: 60), Broadcast(on: ShopTag::class)]
final class ShopCachedTagsPage
{
}

/** A page with #[Cache] and no entities: no change purges it. */
#[Cache(maxAge: 60)]
final class ShopCachedAboutPage
{
}

/** A function page. */
#[Cache(maxAge: 60, on: ShopOrder::class)]
function ShopCachedFunctionPage(ShopOrder $order): void
{
}

/** A page with two #[Path] props: the topic of the entity prop alone. */
#[Cache(maxAge: 60, on: ShopOrder::class)]
final class ShopCachedTwoPathPage
{
    #[Path] public int $shop;
    #[Path] public ShopOrder $order;
}

/** #[Cache] on a component: a shared cache keeps only a page. */
#[Component, Cache(maxAge: 60)]
final class CachedComponent
{
}

/** A class of `on` that is not an entity (see Phem\Doctrine\CachePurgeListener). */
#[Cache(maxAge: 60, on: \ArrayObject::class)]
final class ShopCachedObjectPage
{
}

/** A class of `on` that does not exist. */
#[Cache(maxAge: 60, on: 'App\Entity\Nothing')]
final class ShopCachedMissingPage
{
}

/** A maximum age that is not positive. */
#[Cache(maxAge: 0)]
final class ShopCachedNoAgePage
{
}
