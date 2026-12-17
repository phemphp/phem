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
 * The cart of the shop of listen.phem: a service that keeps its items for the whole test.
 */
final class Cart
{
    /** @var list<string> */
    private array $items = [];

    public function add(string $sku): void
    {
        $this->items[] = $sku;
    }

    public function count(): int
    {
        return \count($this->items);
    }

    public function total(): int
    {
        return 10 * \count($this->items);
    }
}
