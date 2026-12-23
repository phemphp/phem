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

use Phem\Test\ComponentTester;
use Phem\Test\InteractsWithPhem;
use PHPUnit\Framework\Attributes\DataProvider;

final class TextareaTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string APP = 'Phem\Tests\Ui\App\\';
    private const string CLASSES = 'block field-sizing-content min-h-16 w-full border border-input rounded-control bg-background px-2 py-1.5 text-sm any-pointer-coarse:text-base font-normal text-foreground placeholder:text-muted-foreground focus:outline-2 focus:-outline-offset-1 focus:outline-ring data-disabled:border-disabled-border data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)';

    public function testTheTextareaIsANativeTextarea(): void
    {
        $this->mount('Phem\Ui\Textarea', ['placeholder' => 'Type your message here.'])
            ->assertSelectorExists('textarea[data-slot="textarea"][placeholder="Type your message here."][class="'.self::CLASSES.'"]')
            ->assertSelectorNotExists('[data-controller]')
            ->assertSelectorNotExists('[data-phem-field-target]')
            ->assertSelectorNotExists('textarea[id]')
            ->assertSelectorNotExists('textarea[disabled]')
            ->assertSelectorNotExists('textarea[data-disabled]');
    }

    #[DataProvider('texts')]
    public function testTheDefaultValueIsTheText(?string $text): void
    {
        $tester = $this->mount('Phem\Ui\Textarea', ['defaultValue' => $text])
            ->assertSelectorCount(1, 'textarea')
            ->assertSelectorNotExists('b');

        self::assertSame((string) $text, self::textOf($tester));
    }

    #[DataProvider('texts')]
    public function testABoundTextareaShowsTheStateAndNotItsDefaultValue(?string $text): void
    {
        $tester = $this->mount(self::APP.'BoundTextareaDemo', ['text' => (string) $text])
            ->assertSelectorExists('textarea[data-phem-bind$=".bio"]:not([data-phem-field-target])')
            ->assertSelectorNotExists('b');

        self::assertSame((string) $text, self::textOf($tester));
    }

    /** @return iterable<string, array{?string}> */
    public static function texts(): iterable
    {
        yield 'a text' => ['Grace'];
        yield 'no text' => [null];
        yield 'an empty text' => [''];
        yield 'HTML' => ['<b>Bold</b></textarea><b>Out</b>'];
        yield 'a line break at the start' => ["\nAda"];
        yield 'two line breaks at the start' => ["\n\nAda\n"];
    }

    public function testTheTextareaIsTheControlOfItsField(): void
    {
        $tester = $this->mount(self::APP.'TextareaFieldDemo')
            ->assertSelectorExists('label[for="message-control"]');

        // The HTML of docs/ui.md. The HTML parser removes the line break after the start tag.
        $html = (string) preg_replace('/ data-phem-c="[^"]*"/', '', $tester->html());
        self::assertStringContainsString('<textarea data-slot="textarea" data-phem-field-target="control" class="'.self::CLASSES.'" name="message" id="message-control">Hello</textarea>', $html);
    }

    public function testTheTextareaOfAFieldWithNoIdKeepsItsOwnId(): void
    {
        $this->mount(self::APP.'TextareaFieldWithNoIdDemo')
            ->assertSelectorExists('textarea#own[data-phem-field-target="control"]');
    }

    public function testABoundTextareaIsTheControlOfItsField(): void
    {
        // The label points to the control of the field, so the `id` of the field wins.
        $tester = $this->mount(self::APP.'BoundTextareaFieldDemo')
            ->assertSelectorExists('label[for="bio-control"]')
            ->assertSelectorExists('textarea#bio-control[data-phem-field-target="control"][data-phem-bind$=".bio"]')
            ->assertSelectorNotExists('#own');

        self::assertSame('Grace', self::textOf($tester));
    }

    public function testADisabledTextarea(): void
    {
        $this->mount('Phem\Ui\Textarea', ['disabled' => true])
            ->assertSelectorExists('textarea[disabled][data-disabled=""]');
    }

    public function testTheCallerClassesMerge(): void
    {
        $this->mount('Phem\Ui\Textarea', ['className' => 'min-h-32 max-h-64'])
            ->assertSelectorExists('textarea[class~="min-h-32"][class~="max-h-64"][class~="w-full"]')
            ->assertSelectorNotExists('textarea[class~="min-h-16"]');
    }

    /** The value that the browser reads: the text of the parsed document. */
    private static function textOf(ComponentTester $tester): string
    {
        return (string) $tester->document()->querySelector('textarea')?->textContent;
    }
}
