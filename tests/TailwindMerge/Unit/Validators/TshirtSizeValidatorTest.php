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
use Phem\Dom\TailwindMerge\Validators\TshirtSizeValidator;

final class TshirtSizeValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['xs', true],
            ['sm', true],
            ['md', true],
            ['lg', true],
            ['xl', true],
            ['2xl', true],
            ['2.5xl', true],
            ['10xl', true],
            ['2xs', true],
            ['2lg', true],

            ['', false],
            ['hello', false],
            ['1', false],
            ['xl3', false],
            ['2xl3', false],
            ['-xl', false],
            ['[sm]', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsTshirtSize(string $value, bool $expected): void
    {
        $this->assertSame($expected, TshirtSizeValidator::validate($value));
    }
}
