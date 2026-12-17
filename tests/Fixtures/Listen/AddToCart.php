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
 * A command of the command bus: AddToCartHandler handles it.
 */
final class AddToCart
{
    public function __construct(
        public readonly string $sku,
    ) {
    }
}
