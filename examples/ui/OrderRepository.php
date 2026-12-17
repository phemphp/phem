<?php

declare(strict_types=1);

namespace Phem\Ui\Examples;

use Phem\Ui\{Sort, SortDirection};

/**
 * The orders of the Table examples: a service that the component gets in its constructor. An app
 * queries its database: the example has 57 fixed orders, read-only, so the tests are stable.
 *
 * @phpstan-type Order array{id: string, ref: string, customer: string, status: string, total: float, date: string}
 */
final class OrderRepository
{
    /** The keys that the orders sort by: the query string comes from the user. */
    public const array SORTABLE = ['ref', 'customer', 'status', 'total', 'date'];

    private const array CUSTOMERS = ['Ada Lovelace', 'Alan Turing', 'Grace Hopper', 'Katherine Johnson', 'Linus Torvalds', 'Margaret Hamilton', 'Dennis Ritchie', 'Barbara Liskov', 'Ken Thompson', 'Radia Perlman', 'Donald Knuth', 'Frances Allen'];
    private const array STATUSES = ['Paid', 'Pending', 'Paid', 'Refunded', 'Paid', 'Failed'];

    /**
     * The orders that contain the text in their reference or their customer, sorted, and the
     * page of them. A page out of the range gives the nearest page.
     */
    public function find(string $query, Sort $sort, int $page, int $perPage = 10): OrderPage
    {
        $text = mb_strtolower(trim($query));
        $orders = array_values(array_filter(
            self::all(),
            static fn (array $order): bool => '' === $text || str_contains(mb_strtolower($order['ref'].' '.$order['customer']), $text),
        ));

        // The id breaks a tie, so a page always has the same rows.
        $direction = SortDirection::Descending === $sort->direction ? -1 : 1;
        usort($orders, static fn (array $a, array $b): int => $direction * ($a[$sort->key] <=> $b[$sort->key]) ?: $a['id'] <=> $b['id']);

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil(\count($orders) / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = \array_slice($orders, ($page - 1) * $perPage, $perPage);

        return new OrderPage($rows, array_column($rows, 'id'), \count($orders), $page, $pages);
    }

    /**
     * @return list<Order>
     */
    private static function all(): array
    {
        $orders = [];
        $start = new \DateTimeImmutable('2026-01-05');

        for ($i = 0; $i < 57; ++$i) {
            $id = (string) (1001 + $i);
            $orders[] = [
                'id' => $id,
                'ref' => 'ORD-'.$id,
                'customer' => self::CUSTOMERS[($i * 7) % \count(self::CUSTOMERS)],
                'status' => self::STATUSES[($i * 5) % \count(self::STATUSES)],
                'total' => (($i * 37) % 900) + 15 + (($i * 13) % 100) / 100,
                'date' => $start->modify(sprintf('+%d days', ($i * 11) % 330))->format('Y-m-d'),
            ];
        }

        return $orders;
    }
}
