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

use PHPUnit\Framework\TestCase;
use Phem\Dom\TailwindMerge\Support\Config;

final class DefaultConfigTest extends TestCase
{
    public function testDefaultConfigHasCorrectTypes(): void
    {
        $defaultConfig = Config::getDefaultConfig();

        $this->assertArrayNotHasKey('nonExistent', $defaultConfig);

        $this->assertArrayHasKey('cacheSize', $defaultConfig);
        $this->assertSame(500, $defaultConfig['cacheSize']);

        $this->assertArrayHasKey('prefix', $defaultConfig);
        $this->assertNull($defaultConfig['prefix']);

        $this->assertArrayHasKey('classGroups', $defaultConfig);
        $this->assertIsArray($defaultConfig['classGroups']);

        $this->assertArrayHasKey('conflictingClassGroups', $defaultConfig);
        $this->assertIsArray($defaultConfig['conflictingClassGroups']);

        $this->assertArrayHasKey('conflictingClassGroupModifiers', $defaultConfig);
        $this->assertSame(
            [
                'font-size' => ['leading'],
            ],
            $defaultConfig['conflictingClassGroupModifiers']
        );

        $this->assertArrayHasKey('orderSensitiveModifiers', $defaultConfig);
        $this->assertSame(
            [
                '*',
                '**',
                'after',
                'backdrop',
                'before',
                'details-content',
                'file',
                'first-letter',
                'first-line',
                'marker',
                'placeholder',
                'selection',
            ],
            $defaultConfig['orderSensitiveModifiers']
        );
    }
}
