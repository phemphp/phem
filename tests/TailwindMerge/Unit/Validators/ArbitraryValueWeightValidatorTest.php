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
use Phem\Dom\TailwindMerge\Validators\ArbitraryValueWeightValidator;

final class ArbitraryValueWeightValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['[weight:400]', true],
            ['[weight:bold]', true],
            ['[number:400]', true],
            ['[number:var(--my-weight)]', true],
            ['[400]', true],
            ['[bold]', true],

            ['[family-name:test]', false],
            ['weight:400', false],
            ['(weight:400)', false],
            // A "0" label is a label, not an absent one: it matches no entry in
            // the list, so this is not an arbitrary weight.
            ['[0:red]', false],
            ['[0:400]', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsArbitraryWeight(string $value, bool $expected): void
    {
        $this->assertSame($expected, ArbitraryValueWeightValidator::validate($value));
    }
}
