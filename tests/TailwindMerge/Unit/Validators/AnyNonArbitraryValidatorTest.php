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
use Phem\Dom\TailwindMerge\Validators\AnyNonArbitraryValidator;

final class AnyNonArbitraryValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['test', true],
            ['1234-hello-world', true],
            ['[hello', true],
            ['hello]', true],
            ['[)', true],
            ['[hello)', true],

            ['[test]', false],
            ['[label:test]', false],
            ['(test)', false],
            ['(label:test)', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsAnyNonArbitraryValue(string $value, bool $expected): void
    {
        $this->assertSame($expected, AnyNonArbitraryValidator::validate($value));
    }
}
