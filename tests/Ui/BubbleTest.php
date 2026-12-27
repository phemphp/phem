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

use Phem\Test\InteractsWithPhem;
use PHPUnit\Framework\Attributes\DataProvider;

final class BubbleTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\BubbleDemo';

    public function testTheBubbleIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\Bubble', ['id' => 'message', 'className' => 'max-w-64'])
            ->assertSelectorExists('div#message[data-slot="bubble"][data-variant="default"][data-align="start"][class~="max-w-64"]')
            ->assertSelectorNotExists('[class~="max-w-[80%]"], [class~="ms-auto"]')
            ->assertSelectorNotExists('[role], [variant], [align], [data-controller]');
    }

    #[DataProvider('variants')]
    public function testTheContentHasTheLookOfTheVariant(string $variant, string $class): void
    {
        $this->mount('Phem\Tests\Ui\App\BubbleVariantDemo', ['variant' => $variant])
            ->assertSelectorExists(\sprintf('[data-variant="%s"] > div[data-slot="bubble-content"][class~="%s"]', $variant, $class));
    }

    /** @return iterable<string, array{string, string}> */
    public static function variants(): iterable
    {
        yield 'default' => ['default', 'bg-primary'];
        yield 'secondary' => ['secondary', 'bg-secondary'];
        yield 'muted' => ['muted', 'bg-muted/50'];
        yield 'tinted' => ['tinted', 'bg-primary/10'];
        yield 'outline' => ['outline', 'border-border'];
        yield 'ghost' => ['ghost', 'p-0'];
        yield 'destructive' => ['destructive', 'text-destructive'];
    }

    public function testAClassOfTheContentReplacesAColorOfTheVariant(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#message > [data-slot="bubble-content"][class~="bg-accent"]:not([class~="bg-secondary"])');
    }

    public function testTheBubbleIsOnTheSideOfItsSender(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#group[data-slot="bubble-group"] > #message[data-align="start"]:not([class~="ms-auto"])')
            ->assertSelectorExists('#reply[data-align="end"][class~="ms-auto"] > [data-slot="bubble-content"][class~="self-end"]');
    }

    public function testAContentIsALinkOrAButton(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#reply > button[data-slot="bubble-content"][type="button"]')
            ->assertSelectorExists('#answer > a[data-slot="bubble-content"][href="/answer"]:not([type])');
    }

    public function testTheReactionsAreOnAnEdge(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#message > [data-slot="bubble-reactions"][data-side="top"][data-align="start"][role="img"][class~="order-first"][class~="-mb-2.5"][class~="self-start"]')
            ->assertSelectorExists('#reply > [data-slot="bubble-reactions"][data-side="bottom"][data-align="end"][class~="-mt-2.5"][class~="self-end"]');
    }

    public function testTheReactionsDoNotCoverATextWithNoBox(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#answer[class~="max-w-full"] > [data-slot="bubble-reactions"]:not([class~="-mt-2.5"])');
    }
}
