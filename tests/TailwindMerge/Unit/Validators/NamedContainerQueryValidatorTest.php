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
use Phem\Dom\TailwindMerge\Validators\NamedContainerQueryValidator;

final class NamedContainerQueryValidatorTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function valueProvider(): array
    {
        return [
            ['@container/sidebar', true],
            ['@container/main', true],
            ['@container/a', true],
            ['@container-size/sidebar', true],
            ['@container-size/main', true],
            ['@container-normal/sidebar', true],
            ['@container-normal/main', true],

            ['@container', false],
            ['@container-size', false],
            ['@container-normal', false],
            ['@container/', false],
            ['@container-size/', false],
            ['@container-normal/', false],
            ['container/sidebar', false],
            ['@containers/sidebar', false],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsNamedContainerQuery(string $value, bool $expected): void
    {
        $this->assertSame($expected, NamedContainerQueryValidator::validate($value));
    }
}
