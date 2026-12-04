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

final class StandaloneClassesTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function standaloneClassesProvider(): array
    {
        return [
            ['inline block', 'block'],
            ['hover:block hover:inline', 'hover:inline'],
            ['hover:block hover:block', 'hover:block'],
            ['inline hover:inline focus:inline hover:block hover:focus:block', 'inline focus:inline hover:block hover:focus:block'],
            ['underline line-through', 'line-through'],
            ['line-through no-underline', 'no-underline'],
        ];
    }

    #[DataProvider('standaloneClassesProvider')]
    public function testItHandlesStandaloneClassesCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
