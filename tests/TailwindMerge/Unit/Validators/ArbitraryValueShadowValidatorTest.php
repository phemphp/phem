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
use Phem\Dom\TailwindMerge\Validators\ArbitraryValueShadowValidator;

final class ArbitraryValueShadowValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['[0_35px_60px_-15px_rgba(0,0,0,0.3)]', true],
            ['[inset_0_1px_0,inset_0_-1px_0]', true],
            ['[0_0_#00f]', true],
            ['[.5rem_0_rgba(5,5,5,5)]', true],
            ['[-.5rem_0_#123456]', true],
            ['[0.5rem_-0_#123456]', true],
            ['[0.5rem_-0.005vh_#123456]', true],
            ['[0.5rem_-0.005vh]', true],

            ['[rgba(5,5,5,5)]', false],
            ['[#00f]', false],
            ['[something-else]', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsArbitraryShadow(string $value, bool $expected): void
    {
        $this->assertSame($expected, ArbitraryValueShadowValidator::validate($value));
    }
}
