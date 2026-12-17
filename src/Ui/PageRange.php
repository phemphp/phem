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

namespace Phem\Ui;

/**
 * The page numbers that a Pagination shows, with `null` for an ellipsis. The list always has the
 * same length for a number of pages, so the bar doesn't move when the page changes: the first
 * and the last pages (`boundaries`), the pages next to the current page (`siblings`), and an
 * ellipsis for each gap.
 *
 *     PageRange::of(5, 10)  // [1, null, 4, 5, 6, null, 10]
 *     PageRange::of(1, 10)  // [1, 2, 3, 4, 5, null, 10]
 */
final class PageRange
{
    /**
     * @param int $page       the current page, from 1; a page out of the range counts as the
     *                        nearest page
     * @param int $pages      the number of pages; less than 1 counts as 1
     * @param int $siblings   the pages on each side of the current page
     * @param int $boundaries the pages at the start and at the end
     *
     * @return list<int|null>
     */
    public static function of(int $page, int $pages, int $siblings = 1, int $boundaries = 1): array
    {
        $pages = max(1, $pages);
        $page = min(max(1, $page), $pages);
        $siblings = max(0, $siblings);
        $boundaries = max(0, $boundaries);

        // The boundaries, the siblings, the current page and two ellipses fit: no gap.
        if ($pages <= 2 * $boundaries + 2 * $siblings + 3) {
            return self::span(1, $pages);
        }

        // The siblings move away from the ends, so the list keeps its length.
        $from = max(min($page - $siblings, $pages - $boundaries - 2 * $siblings - 1), $boundaries + 2);
        $to = min(max($page + $siblings, $boundaries + 2 * $siblings + 2), $pages - $boundaries - 1);

        // A gap of one page shows the page, not an ellipsis.
        $before = $from > $boundaries + 2 ? [null] : [$boundaries + 1];
        $after = $to < $pages - $boundaries - 1 ? [null] : [$pages - $boundaries];

        return [
            ...self::span(1, $boundaries),
            ...$before,
            ...self::span($from, $to),
            ...$after,
            ...self::span($pages - $boundaries + 1, $pages),
        ];
    }

    /**
     * @return list<int>
     */
    private static function span(int $from, int $to): array
    {
        return $from > $to ? [] : range($from, $to);
    }
}
