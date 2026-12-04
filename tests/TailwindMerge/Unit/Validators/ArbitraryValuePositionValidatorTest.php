<?php

/*
 * This file is a copy of tales-from-a-dev/tailwind-merge-php v0.5.1
 * (https://github.com/tales-from-a-dev/tailwind-merge-php). Phem changed the namespace.
 *
 * (c) Sandro Gehri <sandrogehri@gmail.com>
 * (c) Tales from a Dev <romain@talesfroma.dev>
 *
 * For the full copyright and license information, please view the LICENSE file in
 * src/Dom/TailwindMerge (MIT).
 */

declare(strict_types=1);

namespace Phem\Tests\TailwindMerge\Unit\Validators;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phem\Dom\TailwindMerge\Validators\ArbitraryValuePositionValidator;

final class ArbitraryValuePositionValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['[position:2px]', true],
            ['[position:bla]', true],
            ['[percentage:bla]', true],

            ['[2px]', false],
            ['[bla]', false],
            ['position:2px', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsArbitraryPosition(string $value, bool $expected): void
    {
        $this->assertSame($expected, ArbitraryValuePositionValidator::validate($value));
    }
}
