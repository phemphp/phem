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

final class PerSideBorderColorsTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function perSideBorderColorsProvider(): array
    {
        return [
            ['border-t-some-blue border-t-other-blue', 'border-t-other-blue'],
            ['border-t-some-blue border-some-blue', 'border-some-blue'],
            ['border-some-blue border-s-some-blue', 'border-some-blue border-s-some-blue'],
            ['border-e-some-blue border-some-blue', 'border-some-blue'],
        ];
    }

    #[DataProvider('perSideBorderColorsProvider')]
    public function testItMergesClassesWithPerSideBorderColorsCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
