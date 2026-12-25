<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Tests\Ui;

use Phem\Html;
use Phem\Test\InteractsWithPhem;
use PHPUnit\Framework\Attributes\DataProvider;

final class AspectRatioTest extends UiTestCase
{
    use InteractsWithPhem;

    #[DataProvider('ratios')]
    public function testTheRatioIsAVariableOfTheBox(int|float $ratio, string $style): void
    {
        $this->mount('Phem\Ui\AspectRatio', ['ratio' => $ratio, 'children' => new Html('Map')])
            ->assertSee('Map')
            ->assertSelectorExists(\sprintf('div[data-slot="aspect-ratio"][style="%s"][class="relative aspect-(--ratio)"]', $style))
            ->assertSelectorNotExists('[data-slot="aspect-ratio"][ratio]')
            ->assertSelectorNotExists('[data-slot="aspect-ratio"][role]')
            ->assertSelectorNotExists('[data-slot="aspect-ratio"][data-controller]');
    }

    /**
     * @return iterable<string, array{int|float, string}>
     */
    public static function ratios(): iterable
    {
        yield 'landscape' => [16 / 9, '--ratio: '. 16 / 9];
        yield 'square' => [1, '--ratio: 1'];
        yield 'portrait' => [9 / 16, '--ratio: 0.5625'];
    }

    public function testTheContentIsInTheBox(): void
    {
        $this->mount('Phem\Tests\Ui\App\AspectRatioDemo')
            ->assertSelectorExists('div#photo[data-slot="aspect-ratio"][style="--ratio: 1.5"] > img[alt="A bridge"]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\AspectRatio', ['ratio' => 1, 'className' => 'overflow-hidden bg-muted'])
            ->assertSelectorExists('div[data-slot="aspect-ratio"][class="relative aspect-(--ratio) overflow-hidden bg-muted"]');

        // A ratio in a class replaces the ratio of the prop, for example at a breakpoint.
        $this->mount('Phem\Ui\AspectRatio', ['ratio' => 1, 'className' => 'aspect-video'])
            ->assertSelectorExists('div[data-slot="aspect-ratio"][class="relative aspect-video"]');
    }

    public function testTheOtherAttributesGoToTheBox(): void
    {
        $this->mount('Phem\Ui\AspectRatio', ['ratio' => 1, 'id' => 'map', 'aria-label' => 'Map'])
            ->assertSelectorExists('div#map[data-slot="aspect-ratio"][aria-label="Map"]');
    }
}
