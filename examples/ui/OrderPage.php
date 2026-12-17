<?php

declare(strict_types=1);

namespace Phem\Ui\Examples;

/**
 * A page of the orders of OrderRepository: the rows as arrays (a #[State] keeps them), their ids,
 * the page after the clamp, and the number of pages.
 *
 * @phpstan-import-type Order from OrderRepository
 */
final readonly class OrderPage
{
    /**
     * @param list<Order>  $rows
     * @param list<string> $ids
     */
    public function __construct(
        public array $rows,
        public array $ids,
        public int $total,
        public int $page,
        public int $pages,
    ) {
    }
}
