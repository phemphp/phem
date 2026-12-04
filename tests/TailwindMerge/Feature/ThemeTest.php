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
use Phem\Dom\TailwindMerge\Support\Config;
use Phem\Dom\TailwindMerge\TailwindMerge;

final class ThemeTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function configThemeScaleProvider(): array
    {
        return [
            ['p-3 p-my-space p-my-margin', 'p-my-space p-my-margin'],
            ['leading-3 leading-my-space leading-my-leading', 'leading-my-leading'],
            ['leading-my-leading leading-none', 'leading-none'],
            ['leading-none leading-my-leading', 'leading-my-leading'],
            ['leading-4 leading-none', 'leading-none'],
        ];
    }

    /**
     * @return list<list<string>>
     */
    public static function configThemeObjectProvider(): array
    {
        return [
            ['p-3 p-hello p-hallo', 'p-3 p-hello p-hallo'],
            ['px-3 px-hello px-hallo', 'px-hallo'],
        ];
    }

    #[DataProvider('configThemeScaleProvider')]
    public function testThemeScaleCanBeExtendedCorrectly(string $input, string $output): void
    {
        $instance = new TailwindMerge([
            'theme' => [
                'spacing' => ['my-space'],
                'leading' => ['my-leading'],
            ],
        ]);

        $this->assertSame($output, $instance->merge($input));
    }

    #[DataProvider('configThemeObjectProvider')]
    public function testThemeObjectCanBeExtendedCorrectly(string $input, string $output): void
    {
        $instance = new TailwindMerge([
            'theme' => [
                'my-theme' => ['hallo', 'hello'],
            ],
            'classGroups' => [
                'px' => [['px' => [Config::fromTheme('my-theme')]]],
            ],
        ]);

        $this->assertSame($output, $instance->merge($input));
    }
}
