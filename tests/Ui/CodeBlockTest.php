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
use Phem\Ui\CodeLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tempest\Highlight\Highlighter;
use Tempest\Highlight\Themes\InlineTheme;

final class CodeBlockTest extends UiTestCase
{
    use InteractsWithPhem;

    private const string DEMO = 'Phem\Tests\Ui\App\CodeBlockDemo';
    private const string CODE = 'Phem\Tests\Ui\App\CodeBlockCode';

    public function testTheParts(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('div#block[data-slot="code-block"][data-variant="destructive"][data-size="sm"][data-controller="phem-clipboard"][class~="max-w-lg"][class~="text-destructive"][class~="text-xs"]')
            ->assertSelectorExists('#block > [data-slot="code-block-header"] > [data-slot="code-block-title"] + [data-slot="code-block-actions"]')
            ->assertSelectorExists('#block > pre#content[dir="ltr"][tabindex="0"][class~="max-h-40"]:not([data-wrap]):not([data-numbered]):not([style]) > code[data-phem-clipboard-target="source"]')
            ->assertSelectorExists('#block > [data-slot="code-block-footer"]:last-child');
    }

    public function testACopyButtonCopiesTheCodeOrItsValue(): void
    {
        $this->mount(self::DEMO)
            ->assertSelectorExists('[data-slot="code-block-copy-button"]:not([data-controller]):not([data-phem-clipboard-text-value]) > button#copy[type="button"][aria-label="Copy"][data-action="phem-clipboard#copy"] + [data-phem-clipboard-target="feedback"][role="status"]')
            ->assertSelectorExists('[data-controller="phem-clipboard"][data-phem-clipboard-text-value=\'a "b"\'] > button#copy-command[aria-label="Copy the command"]');
    }

    /** Each line ends with a line break, and nothing is between the lines: a copy has the same text. */
    public function testTheLinesOfTheCaller(): void
    {
        $html = $this->mount(self::DEMO)->html();

        self::assertSame("One line\n\nThree\n", self::code($html));
        self::assertStringContainsString('One <b>line</b>', $html);
        self::assertSame(3, substr_count($html, 'data-slot="code-block-line"'));
    }

    public function testACodeWithNoOptionIsOneText(): void
    {
        $html = $this->mount(self::CODE, ['code' => "  <b>\r\n\n{{ x }}\n"])->html();

        self::assertStringContainsString("data-[slot=code-block-line]:block\">  &lt;b&gt;\n\n{{ x }}</code></pre>", $html);
    }

    /** @param array<string, mixed> $props */
    #[TestWith([[]])]
    #[TestWith([['lineNumbers' => true]])]
    #[TestWith([['language' => 'php']])]
    #[TestWith([['language' => 'php', 'lineNumbers' => true, 'startLine' => 9, 'wrap' => true, 'variants' => [9 => 'added']]])]
    #[TestWith([['variants' => [2 => 'highlighted']]])]
    public function testEachOptionKeepsTheText(array $props): void
    {
        $code = "\n    /* one\n\n    two */\n\tif (\$a < 1 && \$b) { return \"x\"; }\n";

        self::assertSame(rtrim($code), rtrim(self::code($this->mount(self::CODE, ['code' => $code, ...$props])->html())));
    }

    public function testTheLineNumbersStartAtTheStartLine(): void
    {
        $this->mount(self::CODE, ['code' => "a\nb", 'lineNumbers' => true, 'startLine' => 98, 'variants' => [98 => 'removed', 99 => 'added', 1 => 'highlighted']])
            ->assertSelectorExists('pre[data-numbered=""] > code[style="counter-reset: line 97"]')
            ->assertSelectorExists('[data-slot="code-block-line"][data-variant="removed"] + [data-slot="code-block-line"][data-variant="added"]:last-child');
    }

    /**
     * The colors and the variants are for the `code`: the children would not get them.
     *
     * @param array<string, mixed> $props
     */
    #[TestWith([['language' => 'php']])]
    #[TestWith([['lineVariants' => [1 => 'added']]])]
    public function testTheOptionsOfTheCodeNeedTheCode(array $props): void
    {
        $this->expectExceptionMessage('need its "code" prop');

        $this->mount('Phem\Ui\CodeBlockContent', [...$props, 'children' => new Html('a')])->html();
    }

    public function testALineVariantCanBeAnEnum(): void
    {
        $this->mount('Phem\Tests\Ui\App\CodeBlockEnumVariant')->assertSelectorExists('[data-variant="removed"]');
    }

    public function testTheServerColorsTheCode(): void
    {
        $html = $this->mount(self::CODE, ['code' => "return 'a';", 'language' => 'php'])->html();

        self::assertStringContainsString('<span class="hl-keyword">return</span> <span class="hl-value">\'a\'</span>;', $html);
    }

    public function testAnUnknownLanguageHasNoColors(): void
    {
        $html = $this->mount(self::CODE, ['code' => '<b>', 'language' => 'klingon'])->html();

        self::assertStringContainsString('&lt;b&gt;', $html);
        self::assertStringNotContainsString('hl-', $html);
    }

    public function testATokenOnTwoLinesIsOnEachLine(): void
    {
        self::assertSame(
            ['<span class="hl-comment">/* a</span>', '<span class="hl-comment"></span>', '<span class="hl-comment">b */</span> 1'],
            array_map(strval(...), CodeLines::of("/* a\n\nb */ 1", 'css')),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function codes(): iterable
    {
        yield 'an added marker' => ['{+ a +}', 'php'];
        yield 'a removed marker' => ['{- a -}', 'js'];
        yield 'an emphasis marker' => ['{_ a _} {* b *} {~ c ~}', 'txt'];
        yield 'a class marker' => ['{:fixed:a:}', 'html'];
        yield 'a marker in another language' => ['<?php $a = 1; ?> <script>{:fixed:a:}</script> {{~ a ~}} {%- b -%}', 'twig'];
        yield 'a character of the highlighter' => ['a ❶ ❷span class=❹x❹❸ ❿', 'php'];
        yield 'a script' => ['<script>alert("1 & 2")</script>', 'html'];
        yield 'an entity' => ['&lt;b&gt; &amp;amp; &nbsp;', 'html'];
        yield 'the class of the highlighter' => ['<span class="hl-keyword">a</span>', 'html'];
        yield 'a private use character' => ["a \u{E000} {_b_}", 'php'];
        yield 'an empty code' => ['', 'php'];
    }

    /** The highlighter has its own syntax in the code. The block shows the code as it is. */
    #[DataProvider('codes')]
    public function testTheColorsDoNotChangeTheText(string $code, string $language): void
    {
        $lines = CodeLines::of($code, $language);
        $html = implode("\n", array_map(static fn (mixed $line): string => \is_string($line) ? htmlspecialchars($line, \ENT_NOQUOTES) : (string) $line, $lines));

        self::assertSame($code, html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5));
        self::assertStringNotContainsString('fixed"', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function testTheCharactersOfTheHighlighterKeepTheColors(): void
    {
        self::assertSame('<span class="hl-keyword">return</span> {_1_}; <span class="hl-comment">// ❶</span>', (string) CodeLines::of('return {_1_}; // ❶', 'php')[0]);
    }

    /** The Highlighter service of the app: it can have other languages and another theme. */
    public function testTheAppCanGiveItsHighlighter(): void
    {
        $css = \dirname((string) new \ReflectionClass(InlineTheme::class)->getFileName()).'/Css/github-dark.css';
        $lines = CodeLines::of('return 1;', 'php', new Highlighter(new InlineTheme($css)));

        self::assertStringContainsString('<span style="', (string) $lines[0]);
    }

    /** The text of the `<code>`, as `textContent` gives it. */
    private static function code(string $html): string
    {
        self::assertSame(1, preg_match('~<code[^>]*>(.*)</code>~s', $html, $match));

        return html_entity_decode(strip_tags($match[1]), \ENT_QUOTES | \ENT_HTML5);
    }
}
