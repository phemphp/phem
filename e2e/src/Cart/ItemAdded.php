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

namespace App\Cart;

/**
 * The event of ComponentEventsPage: a product card dispatches it, the cart counter of the
 * header hears it.
 */
final class ItemAdded
{
    public function __construct(
        public readonly string $product,
        public readonly int $quantity = 1,
    ) {
    }
}
