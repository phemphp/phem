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

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Phem\Tests\Fixtures\Shop\ShopOrder;

/**
 * The time that the onFlush listeners of an entity manager take for a flush of many entities, with
 * no SQL: the time of the SQL hides the time of the listeners.
 */
trait LargeFlush
{
    /**
     * The time of a flush of 16 times more entities is about 16 times longer. With a copy of the
     * list of the targets for each entity, it is more than 80 times longer.
     */
    private static function assertLinearFlush(EntityManager $manager, int $small = 500, int $large = 8000, int $maxFactor = 32): void
    {
        self::flushTime($manager, 20);

        // The two sizes take turns: a busy machine makes both slower, not only one.
        $smallTime = $largeTime = \INF;
        for ($i = 0; $i < 3; ++$i) {
            $smallTime = min($smallTime, self::flushTime($manager, $small));
            $largeTime = min($largeTime, self::flushTime($manager, $large));
        }

        self::assertLessThan($maxFactor, $largeTime / $smallTime, \sprintf('%d entities in %.1f ms, %d entities in %.1f ms.', $small, $smallTime, $large, $largeTime));
    }

    /** The time of the listeners for the delete of this number of orders, in ms. */
    private static function flushTime(EntityManager $manager, int $count): float
    {
        $manager->clear();
        for ($id = 1; $id <= $count; ++$id) {
            $order = new ShopOrder();
            $order->id = $id;
            $manager->getUnitOfWork()->registerManaged($order, ['id' => $id], []);
            $manager->remove($order);
        }

        $event = new OnFlushEventArgs($manager);
        gc_collect_cycles();
        $start = hrtime(true);
        $manager->getEventManager()->dispatchEvent(Events::onFlush, $event);

        return (hrtime(true) - $start) / 1e6;
    }
}
