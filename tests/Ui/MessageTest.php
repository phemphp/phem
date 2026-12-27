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

final class MessageTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\MessageDemo';

    public function testTheMessageIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\Message', ['id' => 'message', 'className' => 'gap-x-4'])
            ->assertSelectorExists('div#message[data-slot="message"][data-align="start"][class~="gap-x-4"]:not([class~="gap-x-2"])')
            ->assertSelectorNotExists('[role], [align], [data-controller]');
    }

    public function testTheMessageHasItsParts(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#messages[data-slot="message-group"] > #first > [data-slot="message-avatar"]:empty')
            ->assertSelectorExists('#last > [data-slot="message-avatar"] > [data-slot="avatar"]')
            ->assertSelectorExists('#last > [data-slot="message-content"] > [data-slot="message-header"] + [data-slot="bubble"]')
            ->assertSelectorExists('#last > [data-slot="message-content"] + [data-slot="message-footer"] > button[data-slot="message-action"][type="button"][aria-label="Copy"]');
    }

    public function testThePartsAreOnTheSideOfTheMessage(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#last[data-align="start"] > [data-slot="message-avatar"][class~="col-start-1"]')
            ->assertSelectorExists('#last > [data-slot="message-content"][class~="-col-end-1"][class~="items-start"]')
            ->assertSelectorExists('#last > [data-slot="message-footer"][class~="-col-end-1"]:not([class~="justify-end"])');

        $this->mount(self::DEMO, ['align' => 'end'])
            ->assertSelectorExists('#last[data-align="end"] > [data-slot="message-avatar"][class~="-col-end-1"]')
            ->assertSelectorExists('#last > [data-slot="message-content"][class~="col-start-1"][class~="items-end"]')
            ->assertSelectorExists('#last > [data-slot="message-footer"][class~="col-start-1"][class~="justify-end"]');
    }

    public function testABubbleHasTheSideOfItsMessage(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#text[data-align="start"][class~="me-auto"]');

        $this->mount(self::DEMO, ['align' => 'end'])
            ->assertSelectorExists('#text[data-align="end"][class~="ms-auto"] > [data-slot="bubble-content"][class~="self-end"]');
    }

    public function testABubbleCanHaveItsOwnSide(): void
    {
        $this->mount(self::DEMO, ['align' => 'end'])
            ->assertSelectorExists('#own[data-align="start"][class~="me-auto"] > [data-slot="bubble-content"][class~="self-start"]');
    }
}
