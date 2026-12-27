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

final class TraceTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\TraceDemo';

    public function testALineIsATextWithNoRole(): void
    {
        $this->mount('Phem\Ui\TraceLine', ['id' => 'step', 'className' => 'gap-4', 'children' => new Html('Read the file')])
            ->assertSee('Read the file')
            ->assertSelectorExists('span#step[data-slot="trace-line"][data-status="done"][class~="gap-4"]:not([class~="gap-2"])')
            ->assertSelectorNotExists('[role], [type], [tag], [status], [tabindex], [data-controller]');
    }

    #[DataProvider('statuses')]
    public function testEachStatusHasItsColor(string $status, string $class): void
    {
        $this->mount('Phem\Ui\TraceLine', ['status' => $status, 'children' => new Html('Read the file')])
            ->assertSelectorExists(\sprintf('[data-status="%s"][class~="%s"]', $status, $class));

        $this->mount(self::DEMO, ['status' => $status])
            ->assertSelectorExists(\sprintf('#tests > button[data-status="%s"][class~="%s"]', $status, $class));
    }

    /** @return iterable<string, array{string, string}> */
    public static function statuses(): iterable
    {
        yield 'done' => ['done', 'text-foreground/75'];
        yield 'running' => ['running', 'text-foreground/75'];
        yield 'pending' => ['pending', 'text-muted-foreground'];
        yield 'error' => ['error', 'text-destructive'];
    }

    public function testALineIsALinkOrAButton(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#run[data-slot="trace"][class~="gap-4"] > a#link[data-slot="trace-line"][href="/source"]:not([type])')
            ->assertSelectorExists('#run > button#button[data-slot="trace-line"][type="button"]');
    }

    public function testTheTriggerIsTheLineOfTheStep(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#tests[data-slot="trace-collapsible"][data-controller="phem-collapsible"][class~="min-h-0"][class~="w-full"]:not([class~="min-h-36"], [class~="w-48"], [data-phem-collapsible-open-value])')
            ->assertSelectorExists('#tests > button[data-slot="trace-collapsible-trigger"][type="button"][aria-expanded="false"][data-phem-collapsible-target="trigger"]:not([disabled])')
            ->assertSelectorExists('#tests > button > [data-slot="trace-icon"][aria-hidden="true"] + [data-slot="trace-title"] + [data-slot="trace-description"] + [data-slot="trace-icon"][aria-hidden="true"] > svg')
            ->assertSelectorNotExists('#tests [data-slot="trace-line"]');
    }

    public function testTheDetailsAreInThePanel(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#tests > [data-slot="trace-collapsible-content"][hidden="until-found"][data-phem-collapsible-target="panel"] > div#output[data-slot="trace-collapsible-content-inner"][class~="ps-2"]:not([class~="ps-4"])');
    }

    public function testAStepIsOpenOrDisabled(): void
    {
        $this->mount(self::DEMO, ['open' => true])
            ->assertSelectorExists('#tests[data-phem-collapsible-open-value="true"] > button[aria-expanded="true"][data-panel-open] + [data-slot="trace-collapsible-content"]:not([hidden])');

        $this->mount(self::DEMO, ['disabled' => true])
            ->assertSelectorExists('#tests[data-disabled] > button[disabled]');
    }
}
