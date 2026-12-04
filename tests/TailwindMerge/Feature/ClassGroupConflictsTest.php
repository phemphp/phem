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

final class ClassGroupConflictsTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function classesFromSameGroupProvider(): array
    {
        return [
            ['overflow-x-auto overflow-x-hidden', 'overflow-x-hidden'],
            ['w-full w-fit', 'w-fit'],
            ['overflow-x-auto overflow-x-hidden overflow-x-scroll', 'overflow-x-scroll'],
            ['overflow-x-auto hover:overflow-x-hidden overflow-x-scroll', 'hover:overflow-x-hidden overflow-x-scroll'],
            ['overflow-x-auto hover:overflow-x-hidden hover:overflow-x-auto overflow-x-scroll', 'hover:overflow-x-auto overflow-x-scroll'],
            ['col-span-1 col-span-full', 'col-span-full'],
            ['columns-12 columns-auto', 'columns-auto'],
            ['columns-auto columns-2xl', 'columns-2xl'],
            ['gap-2 gap-px basis-px basis-3', 'gap-px basis-3'],
        ];
    }

    /**
     * @return list<list<string>>
     */
    public static function noneValuesInSizingGroupsProvider(): array
    {
        return [
            ['max-w-lg max-w-none', 'max-w-none'],
            ['max-w-none max-w-lg', 'max-w-lg'],
            ['max-h-96 max-h-none', 'max-h-none'],
            ['max-h-none max-h-96', 'max-h-96'],
            ['max-h-[300px] max-h-none', 'max-h-none'],
            ['max-h-none max-h-screen', 'max-h-screen'],
        ];
    }

    /**
     * @return list<list<string>>
     */
    public static function classesFromFontVariantNumericSection(): array
    {
        return [
            ['lining-nums tabular-nums diagonal-fractions', 'lining-nums tabular-nums diagonal-fractions'],
            ['normal-nums tabular-nums diagonal-fractions', 'tabular-nums diagonal-fractions'],
            ['tabular-nums diagonal-fractions normal-nums', 'normal-nums'],
            ['tabular-nums proportional-nums', 'proportional-nums'],
        ];
    }

    #[DataProvider('classesFromSameGroupProvider')]
    public function testItMergesClassesFromSameGroupCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }

    #[DataProvider('noneValuesInSizingGroupsProvider')]
    public function testItMergesNoneValuesInSizingGroupsCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }

    #[DataProvider('classesFromFontVariantNumericSection')]
    public function testItMergesClassesFromFontVariantNumericSectionCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
