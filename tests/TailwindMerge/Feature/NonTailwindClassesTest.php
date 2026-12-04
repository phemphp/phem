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

namespace Phem\Tests\TailwindMerge\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phem\Dom\TailwindMerge\TailwindMerge;

final class NonTailwindClassesTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function nonTailwindClassesProvider(): array
    {
        return [
            ['non-tailwind-class inline block', 'non-tailwind-class block'],
            ['inline block inline-1', 'block inline-1'],
            ['inline block i-inline', 'block i-inline'],
            ['focus:inline focus:block focus:inline-1', 'focus:block focus:inline-1'],
        ];
    }

    #[DataProvider('nonTailwindClassesProvider')]
    public function testItDoesNotAlterNonTailwindClassesCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
