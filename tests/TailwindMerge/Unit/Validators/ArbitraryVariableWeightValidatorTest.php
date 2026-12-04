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
use Phem\Dom\TailwindMerge\Validators\ArbitraryVariableWeightValidator;

final class ArbitraryVariableWeightValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['(weight:test)', true],
            ['(number:test)', true],
            ['(--my-weight)', true],

            ['(other:test)', false],
            ['weight:test', false],
            ['[weight:test]', false],
            // A "0" label is a label, not an absent one, so this is not an
            // unlabelled arbitrary variable either.
            ['(0:test)', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsArbitraryVariableWeight(string $value, bool $expected): void
    {
        $this->assertSame($expected, ArbitraryVariableWeightValidator::validate($value));
    }
}
