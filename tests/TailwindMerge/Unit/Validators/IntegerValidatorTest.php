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
use Phem\Dom\TailwindMerge\Validators\IntegerValidator;

final class IntegerValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['1', true],
            ['123', true],
            ['8312', true],

            ['[8312]', false],
            ['[2]', false],
            ['[8312px]', false],
            ['[8312%]', false],
            ['[8312rem]', false],
            ['8312.2', false],
            ['1.2', false],
            ['one', false],
            ['1/2', false],
            ['1%', false],
            ['1px', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsInteger(string $value, bool $expected): void
    {
        $this->assertSame($expected, IntegerValidator::validate($value));
    }
}
