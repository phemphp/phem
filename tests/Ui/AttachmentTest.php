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

final class AttachmentTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\AttachmentDemo';

    public function testTheAttachmentIsADivWithNoRole(): void
    {
        $this->mount('Phem\Ui\Attachment', ['id' => 'file', 'className' => 'w-64', 'children' => new Html('report.pdf')])
            ->assertSee('report.pdf')
            ->assertSelectorExists('div#file[data-slot="attachment"][data-state="done"][data-size="default"][data-orientation="horizontal"][class~="w-64"][class~="bg-card"]')
            ->assertSelectorNotExists('[class~="w-fit"]')
            ->assertSelectorNotExists('[role], [state], [size], [orientation], [data-controller]');
    }

    #[DataProvider('looks')]
    public function testEachOptionHasItsLook(string $option, string $value, string $class): void
    {
        $this->mount('Phem\Ui\Attachment', [$option => $value, 'children' => new Html('report.pdf')])
            ->assertSelectorExists(\sprintf('div[data-slot="attachment"][data-%s="%s"][class~="%s"]', $option, $value, $class));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function looks(): iterable
    {
        yield 'idle' => ['state', 'idle', 'border-dashed'];
        yield 'uploading' => ['state', 'uploading', 'border-border'];
        yield 'processing' => ['state', 'processing', 'border-border'];
        yield 'error' => ['state', 'error', 'border-destructive'];
        yield 'sm' => ['size', 'sm', 'p-1.5'];
        yield 'xs' => ['size', 'xs', 'p-1'];
        yield 'vertical' => ['orientation', 'vertical', 'flex-col'];
    }

    public function testThePartsAreInAListItem(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div[data-slot="attachment-group"][role="list"][aria-label="Files"] > #report[role="listitem"]')
            ->assertSelectorExists('#report > div[data-slot="attachment-media"][data-variant="icon"] > svg[aria-hidden="true"]')
            ->assertSelectorExists('#report > div[data-slot="attachment-content"] > span[data-slot="attachment-title"]')
            ->assertSelectorExists('#report > div[data-slot="attachment-content"] > span[data-slot="attachment-description"]')
            ->assertSelectorExists('#photo > div[data-slot="attachment-media"][data-variant="image"] > img[alt=""]');
    }

    public function testTheActionIsAButton(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#report > div[data-slot="attachment-actions"] > button[type="button"][data-slot="attachment-action"][aria-label="Remove report.pdf"][class~="h-6"]:not([class~="h-control"])');
    }

    public function testTheTriggerIsALinkOrAButton(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('#report > a[data-slot="attachment-trigger"][href="/report.pdf"][aria-label="Open report.pdf"]:not([type])')
            ->assertSelectorExists('#photo > button[type="button"][data-slot="attachment-trigger"][aria-label="Preview photo.jpg"]')
            ->assertSelectorNotExists('[tag]');
    }
}
