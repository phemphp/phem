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

final class MessageScrollerTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\MessageScrollerDemo';

    public function testTheScrollerHasItsParts(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#chat[data-slot="message-scroller"][data-controller="phem-message-scroller"][data-phem-message-scroller-default-scroll-position-value="end"][class~="h-96"]:not([data-phem-message-scroller-auto-scroll-value])')
            ->assertSelectorExists('#chat > [data-slot="message-scroller-viewport"][data-phem-message-scroller-target="viewport"][role="region"][aria-label="Messages of the order"][tabindex="0"]')
            ->assertSelectorExists('[data-slot="message-scroller-viewport"] > [data-slot="message-scroller-content"][data-phem-message-scroller-target="content"][role="log"][class~="gap-2"]:not([class~="gap-6"])')
            ->assertSelectorExists('#question[data-phem-message-scroller-target="item"][data-phem-message-scroller-anchor]')
            ->assertSelectorExists('#answer[data-phem-message-scroller-target="item"]:not([data-phem-message-scroller-anchor])');
    }

    public function testTheValuesOfTheController(): void
    {
        $this->mount(self::DEMO, ['autoScroll' => false, 'position' => 'last-anchor'])
            ->assertSelectorExists('#chat[data-phem-message-scroller-auto-scroll-value="false"][data-phem-message-scroller-default-scroll-position-value="last-anchor"]');
    }

    public function testAButtonIsInertBeforeTheScriptsRun(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('button#start[type="button"][inert][data-phem-message-scroller-target="start"][aria-label="First message"] > svg[class~="rotate-180"]')
            ->assertSelectorExists('button#end[inert][data-phem-message-scroller-target="end"][aria-label="Scroll to the end"] > svg:not([class~="rotate-180"])')
            ->assertSelectorExists('button#text[inert][class~="px-3"]:not([aria-label], [class~="px-0"])')
            ->assertSelectorNotExists('#text > svg');
    }
}
