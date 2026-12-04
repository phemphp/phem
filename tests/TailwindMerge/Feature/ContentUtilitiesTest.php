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
use Phem\Dom\TailwindMerge\TailwindMerge;

final class ContentUtilitiesTest extends TestCase
{
    public function testItMergesContentUtilitiesCorrectly(): void
    {
        $this->assertSame('content-[attr(data-content)]', (new TailwindMerge())->merge("content-['hello'] content-[attr(data-content)]"));
    }
}
