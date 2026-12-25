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

final class AlertTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheAlertIsADivWithTheAlertRoleAndTheDefaultVariant(): void
    {
        $this->mount('Phem\Ui\Alert', ['children' => new Html('Saved')])
            ->assertSee('Saved')
            ->assertSelectorExists('div[data-slot="alert"][role="alert"][data-variant="default"][class~="bg-card"][class~="text-card-foreground"]')
            ->assertSelectorNotExists('[data-slot="alert"][data-controller]');
    }

    /**
     * @param list<string> $classes
     */
    #[DataProvider('variants')]
    public function testEachVariantHasItsClasses(string $variant, array $classes): void
    {
        $alert = $this->mount('Phem\Ui\Alert', ['variant' => $variant, 'children' => new Html('Saved')]);

        foreach ($classes as $class) {
            $alert->assertSelectorExists(\sprintf('div[data-slot="alert"][data-variant="%s"][class~="%s"]', $variant, $class));
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function variants(): iterable
    {
        yield 'default' => ['default', ['border-border', 'bg-card', 'text-card-foreground']];
        yield 'destructive' => ['destructive', ['border-border', 'bg-card', 'text-destructive', '*:data-[slot=alert-description]:text-destructive/90']];
    }

    public function testThePageCanChangeTheRole(): void
    {
        $this->mount('Phem\Ui\Alert', ['role' => 'status', 'children' => new Html('Saved')])
            ->assertSelectorExists('div[data-slot="alert"][role="status"]')
            ->assertSelectorNotExists('[role="alert"]');
    }

    public function testThePartsAreDirectChildrenOfTheAlert(): void
    {
        $this->mount('Phem\Tests\Ui\App\AlertDemo')
            ->assertSelectorExists('div#payment[data-slot="alert"][role="status"]')
            ->assertSelectorCount(1, '#payment > svg')
            ->assertSelectorTextContains('#payment > [data-slot="alert-title"]', 'Payment successful')
            ->assertSelectorTextContains('#payment > [data-slot="alert-description"]', 'Your receipt is ready.')
            ->assertSelectorExists('#payment > [data-slot="alert-description"] a[href="/receipt"]')
            ->assertSelectorTextContains('#payment > [data-slot="alert-action"] > button[data-slot="button"]', 'Undo');
    }

    public function testTheActionIsAtTheEndOfTheLine(): void
    {
        $this->mount('Phem\Tests\Ui\App\AlertDemo')
            ->assertSelectorExists('[data-slot="alert"][class~="has-data-[slot=alert-action]:pe-18"]')
            ->assertSelectorExists('[data-slot="alert-action"][class~="absolute"][class~="end-3"][class~="top-2.5"]')
            ->assertSelectorNotExists('[data-slot="alert-action"][class~="right-3"]');
    }

    public function testTheLinksAreUnderlined(): void
    {
        $this->mount('Phem\Tests\Ui\App\AlertDemo')
            ->assertSelectorExists('[data-slot="alert-title"][class~="[&_a]:underline"]')
            ->assertSelectorExists('[data-slot="alert-description"][class~="[&_a]:underline"]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Alert', ['className' => 'border-amber-200 bg-amber-50 has-data-[slot=alert-action]:pe-24', 'children' => new Html('Saved')])
            ->assertSelectorExists('div[data-slot="alert"][class~="border-amber-200"][class~="bg-amber-50"][class~="text-card-foreground"]')
            ->assertSelectorExists('div[class~="has-data-[slot=alert-action]:pe-24"]')
            ->assertSelectorNotExists('div[class~="border-border"]')
            ->assertSelectorNotExists('div[class~="bg-card"]')
            ->assertSelectorNotExists('div[class~="has-data-[slot=alert-action]:pe-18"]');

        $this->mount('Phem\Ui\AlertTitle', ['className' => 'font-bold', 'children' => new Html('Saved')])
            ->assertSelectorExists('div[data-slot="alert-title"][class~="font-bold"]')
            ->assertSelectorNotExists('div[class~="font-medium"]');

        $this->mount('Phem\Ui\AlertDescription', ['className' => 'text-foreground', 'children' => new Html('Saved')])
            ->assertSelectorExists('div[data-slot="alert-description"][class~="text-foreground"][class~="text-sm"]')
            ->assertSelectorNotExists('div[class~="text-muted-foreground"]');

        $this->mount('Phem\Ui\AlertAction', ['className' => 'top-4', 'children' => new Html('Undo')])
            ->assertSelectorExists('div[data-slot="alert-action"][class~="top-4"][class~="end-3"]')
            ->assertSelectorNotExists('div[class~="top-2.5"]');
    }

    public function testTheOtherAttributesGoToEachPart(): void
    {
        foreach (['Alert' => 'alert', 'AlertTitle' => 'alert-title', 'AlertDescription' => 'alert-description', 'AlertAction' => 'alert-action'] as $component => $slot) {
            $this->mount('Phem\Ui\\'.$component, ['id' => 'part', 'aria-label' => 'Payment', 'children' => new Html('Saved')])
                ->assertSelectorExists(\sprintf('div#part[data-slot="%s"][aria-label="Payment"]', $slot));
        }
    }

    public function testThePartsHaveNoDarkClass(): void
    {
        $html = $this->mount('Phem\Tests\Ui\App\AlertDemo')->html();

        foreach (['default', 'destructive'] as $variant) {
            $html .= $this->mount('Phem\Ui\Alert', ['variant' => $variant, 'children' => new Html('Saved')])->html();
        }

        // The theme gives the dark values.
        self::assertStringNotContainsString('dark:', $html);
    }
}
