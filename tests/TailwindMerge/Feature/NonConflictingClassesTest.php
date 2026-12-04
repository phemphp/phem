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

final class NonConflictingClassesTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function nonConflictingClassesProvider(): array
    {
        return [
            ['border-t border-white/10', 'border-t border-white/10'],
            ['border-t border-white', 'border-t border-white'],
            ['text-3.5xl text-black', 'text-3.5xl text-black'],
        ];
    }

    #[DataProvider('nonConflictingClassesProvider')]
    public function testItMergesNonConflictingClassesCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
