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

namespace Phem\Tests\Fixtures\Listen;

/**
 * A domain event: a product went in the cart.
 */
final class CartChanged implements CartEvent
{
    public function __construct(
        public readonly string $sku,
    ) {
    }
}
