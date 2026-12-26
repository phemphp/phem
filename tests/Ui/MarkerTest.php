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

final class MarkerTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\MarkerDemo';

    public function testTheMarkerIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\Marker', ['id' => 'note', 'className' => 'w-64', 'children' => new Html('Today')])
            ->assertSee('Today')
            ->assertSelectorExists('div#note[data-slot="marker"][data-variant="default"][class~="w-64"][class~="text-muted-foreground"]')
            ->assertSelectorNotExists('[class~="w-full"]')
            ->assertSelectorNotExists('[role], [type], [tag], [data-controller]');
    }

    #[DataProvider('variants')]
    public function testEachVariantHasItsLines(string $variant, string $class): void
    {
        $this->mount('Phem\Ui\Marker', ['variant' => $variant, 'children' => new Html('Today')])
            ->assertSelectorExists(\sprintf('div[data-slot="marker"][data-variant="%s"][class~="%s"]', $variant, $class))
            ->assertSelectorNotExists('[role]')
            ->assertSelectorNotExists('[variant]');
    }

    /** @return iterable<string, array{string, string}> */
    public static function variants(): iterable
    {
        yield 'border' => ['border', 'border-b'];
        yield 'separator' => ['separator', 'before:bg-separator'];
    }

    public function testAScreenReaderSkipsTheIcon(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#status[role="status"] > span[data-slot="marker-icon"][aria-hidden="true"] > svg')
            ->assertSelectorExists('#status > span[data-slot="marker-content"][class~="flex-1"]');
    }

    public function testAMarkerIsALinkOrAButton(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('a#link[data-slot="marker"][href="/files"]:not([type]) > span[data-slot="marker-content"]')
            ->assertSelectorExists('button#button[type="button"][data-slot="marker"] > span[data-slot="marker-content"]');
    }
}
