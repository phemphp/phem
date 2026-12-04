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

final class PrefixesTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function configPrefixProvider(): array
    {
        return [
            ['tw:block tw:hidden', 'tw:hidden'],
            ['block hidden', 'block hidden'],
            ['tw:p-3 tw:p-2', 'tw:p-2'],
            ['p-3 p-2', 'p-3 p-2'],
            ['tw:right-0! tw:inset-0!', 'tw:inset-0!'],
            ['tw:hover:focus:right-0! tw:focus:hover:inset-0!', 'tw:focus:hover:inset-0!'],
        ];
    }

    #[DataProvider('configPrefixProvider')]
    public function testItHandlesBasicMergesWithPrefixConfigCorrectly(string $input, string $output): void
    {
        $merger = new TailwindMerge([
            'prefix' => 'tw',
        ]);

        $this->assertSame($output, $merger->merge($input));
    }
}
