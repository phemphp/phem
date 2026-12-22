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

final class SpinnerTest extends UiTestCase
{
    use InteractsWithPhem;

    public function testTheSpinnerIsAnSvgWithAName(): void
    {
        $this->mount('Phem\Ui\Spinner')
            ->assertSelectorCount(1, 'svg')
            // The HTML of docs/ui.md.
            ->assertSelectorExists('svg[data-slot="spinner"][role="status"][aria-label="Loading"][class="block size-4 shrink-0 animate-spin"]')
            // A hidden element has no role and no name for a screen reader.
            ->assertSelectorNotExists('svg[aria-hidden]')
            ->assertSelectorNotExists('[data-controller]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Spinner', ['className' => 'size-8 text-destructive'])
            ->assertSelectorExists('svg[class="block shrink-0 animate-spin size-8 text-destructive"]');
    }

    public function testTheOtherAttributesGoToTheSvg(): void
    {
        $this->mount('Phem\Ui\Spinner', ['id' => 'check', 'aria-label' => 'Checking'])
            ->assertSelectorExists('svg#check[role="status"][aria-label="Checking"]');
    }

    public function testASpinnerNextToATextIsHiddenFromAScreenReader(): void
    {
        $this->mount('Phem\Ui\Spinner', ['aria-hidden' => 'true'])
            ->assertSelectorExists('svg[data-slot="spinner"][aria-hidden="true"]');
    }

    public function testTheIconIsDecorativeAndDoesNotTurn(): void
    {
        $this->mount('Phem\Ui\SpinnerIcon')
            ->assertSelectorExists('svg[aria-hidden="true"][class="block"]')
            ->assertSelectorNotExists('svg[role]');
    }
}
