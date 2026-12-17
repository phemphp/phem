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

namespace Phem\Tests\Ui;

use Phem\Ui\PageRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageRangeTest extends TestCase
{
    /**
     * @param list<int|null> $expected
     */
    #[DataProvider('ranges')]
    public function testTheRange(int $page, int $pages, int $siblings, int $boundaries, array $expected): void
    {
        self::assertSame($expected, PageRange::of($page, $pages, $siblings, $boundaries));
    }

    /**
     * @return iterable<string, array{int, int, int, int, list<int|null>}>
     */
    public static function ranges(): iterable
    {
        yield 'one page' => [1, 1, 1, 1, [1]];
        yield 'no page counts as one' => [1, 0, 1, 1, [1]];
        yield 'all the pages fit' => [4, 7, 1, 1, [1, 2, 3, 4, 5, 6, 7]];
        yield 'the first page' => [1, 10, 1, 1, [1, 2, 3, 4, 5, null, 10]];
        yield 'near the start' => [4, 10, 1, 1, [1, 2, 3, 4, 5, null, 10]];
        yield 'the middle' => [5, 10, 1, 1, [1, null, 4, 5, 6, null, 10]];
        yield 'near the end' => [7, 10, 1, 1, [1, null, 6, 7, 8, 9, 10]];
        yield 'the last page' => [10, 10, 1, 1, [1, null, 6, 7, 8, 9, 10]];
        yield 'a page after the last' => [99, 10, 1, 1, [1, null, 6, 7, 8, 9, 10]];
        yield 'a page before the first' => [-3, 10, 1, 1, [1, 2, 3, 4, 5, null, 10]];
        yield 'two siblings' => [10, 20, 2, 1, [1, null, 8, 9, 10, 11, 12, null, 20]];
        yield 'no boundaries' => [5, 10, 1, 0, [null, 4, 5, 6, null]];
        yield 'no boundaries at the start' => [1, 10, 1, 0, [1, 2, 3, 4, null]];
        yield 'two boundaries' => [10, 20, 1, 2, [1, 2, null, 9, 10, 11, null, 19, 20]];
    }

    public function testTheLengthStaysTheSame(): void
    {
        $lengths = array_map(static fn (int $page): int => \count(PageRange::of($page, 50)), range(1, 50));

        self::assertSame([7], array_values(array_unique($lengths)));
    }
}
