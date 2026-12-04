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

final class ImportantModifierTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function importantModifierProvider(): array
    {
        return [
            ['font-medium! font-bold!', 'font-bold!'],
            ['font-medium! font-bold! font-thin', 'font-bold! font-thin'],
            ['right-2! -inset-x-px!', '-inset-x-px!'],
            ['focus:inline! focus:block!', 'focus:block!'],
            ['[--my-var:20px]! [--my-var:30px]!', '[--my-var:30px]!'],

            // Tailwind CSS v3 legacy syntax
            ['!font-medium !font-bold', '!font-bold'],
            ['!font-medium !font-bold font-thin', '!font-bold font-thin'],
            ['!right-2 !-inset-x-px', '!-inset-x-px'],
            ['focus:!inline focus:!block', 'focus:!block'],
            ['![--my-var:20px] ![--my-var:30px]', '![--my-var:30px]'],

            // A leading `!` shifts every offset into the base class name, so a
            // postfix modifier has to be resolved against the stripped name.
            ['!leading-3 !text-lg/7', '!text-lg/7'],
            ['leading-3! text-lg/7!', 'text-lg/7!'],
            ['hover:!leading-3 hover:!text-lg/7', 'hover:!text-lg/7'],
            ['!text-lg/7 !text-lg/9', '!text-lg/9'],
        ];
    }

    #[DataProvider('importantModifierProvider')]
    public function testItHandlesImportantModifierCorrectly(string $input, string $output): void
    {
        $this->assertSame($output, (new TailwindMerge())->merge($input));
    }
}
