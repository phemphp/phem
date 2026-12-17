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

use Phem\Ui\Sort;
use Phem\Ui\SortDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SortTest extends TestCase
{
    public function testAKeySortsUp(): void
    {
        $sort = Sort::parse('total', ['ref', 'total']);

        self::assertEquals(new Sort('total', SortDirection::Ascending), $sort);
        self::assertSame('total', (string) $sort);
        self::assertSame('ascending', $sort?->direction->aria());
    }

    public function testAMinusSortsDown(): void
    {
        $sort = Sort::parse('-total', ['ref', 'total']);

        self::assertEquals(new Sort('total', SortDirection::Descending), $sort);
        self::assertSame('-total', (string) $sort);
        self::assertSame('descending', $sort?->direction->aria());
    }

    /**
     * The query string comes from the user: only the keys of the app sort.
     */
    #[DataProvider('invalidValues')]
    public function testAValueOutOfTheKeysIsNull(string $value): void
    {
        self::assertNull(Sort::parse($value, ['ref', 'total']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'a minus only' => ['-'];
        yield 'an unknown key' => ['password'];
        yield 'two minus' => ['--total'];
        yield 'another case' => ['Total'];
    }

    public function testReversedTogglesTheDirection(): void
    {
        self::assertSame('-total', (string) new Sort('total')->reversed());
        self::assertSame('total', (string) new Sort('total', SortDirection::Descending)->reversed());
    }
}
