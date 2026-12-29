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

namespace Phem\Tests\Runtime;

use Phem\Rendering\Fiber;
use Phem\Rendering\RootTag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RootTagTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> */
    public static function oneElement(): iterable
    {
        yield 'an element' => ['<p>Hi</p>', '<p data-phem-c="phem1">Hi</p>'];
        yield 'attributes' => ['<button id="b" class="x">Go</button>', '<button id="b" class="x" data-phem-c="phem1">Go</button>'];
        yield 'a > in a value' => ['<a title="a > b">x</a>', '<a title="a > b" data-phem-c="phem1">x</a>'];
        yield 'whitespace around it' => ["\n  <tr><td>1</td></tr>\n", '<tr data-phem-c="phem1"><td>1</td></tr>'];
        yield 'nested elements of the same name' => ['<div><div>a</div><div>b</div></div>', '<div data-phem-c="phem1"><div>a</div><div>b</div></div>'];
        yield 'a void element' => ['<input name="q">', '<input name="q" data-phem-c="phem1">'];
        yield 'a self-closed element' => ['<svg><path d="M0" /></svg>', '<svg data-phem-c="phem1"><path d="M0" /></svg>'];
        yield 'a self-closed root' => ['<img src="a.png" />', '<img src="a.png" data-phem-c="phem1" />'];
        yield 'void elements inside' => ['<p>a<br>b<img src="x"></p>', '<p data-phem-c="phem1">a<br>b<img src="x"></p>'];
        yield 'a comment with tags' => ['<div><!-- </div><p> --></div>', '<div data-phem-c="phem1"><!-- </div><p> --></div>'];
        yield 'a script with tags' => ['<div><script>if (a < b) "</div>"</script></div>', '<div data-phem-c="phem1"><script>if (a < b) "</div>"</script></div>'];
        yield 'a < in the text' => ['<p>1 < 2</p>', '<p data-phem-c="phem1">1 < 2</p>'];
        yield 'more levels than the stack of PCRE has' => [str_repeat('<div>', 5_000).str_repeat('</div>', 5_000), '<div data-phem-c="phem1">'.str_repeat('<div>', 4_999).str_repeat('</div>', 5_000)];
        yield 'a self-closed script' => ['<svg><script /></svg>', '<svg data-phem-c="phem1"><script /></svg>'];
        yield 'an option' => ['<option value="1">One</option>', '<option value="1" data-phem-c="phem1">One</option>'];
        yield 'a child component inside' => ['<ul><li data-phem-c="phem2">a</li></ul>', '<ul data-phem-c="phem1"><li data-phem-c="phem2">a</li></ul>'];
        yield 'a comment longer than the backtrack limit of PCRE' => ['<p><!--'.str_repeat('-> ', 1_000_000).'--></p>', '<p data-phem-c="phem1"><!--'.str_repeat('-> ', 1_000_000).'--></p>'];
        yield 'a script longer than the backtrack limit of PCRE' => ['<p><script>'.str_repeat('a<b;', 1_000_000).'</script></p>', '<p data-phem-c="phem1"><script>'.str_repeat('a<b;', 1_000_000).'</script></p>'];
        yield 'names in another case' => ['<DIV><Br><TITLE></p></title></div>', '<DIV data-phem-c="phem1"><Br><TITLE></p></title></div>'];
        yield 'a declaration and a processing instruction inside' => ['<p><!x><?y ?>a</p>', '<p data-phem-c="phem1"><!x><?y ?>a</p>'];
        $attributes = implode('', array_map(static fn (int $i): string => ' data-a'.$i.'="1"', range(1, 20_000)));
        yield 'thousands of attributes' => ['<p'.$attributes.'>a</p>', '<p'.$attributes.' data-phem-c="phem1">a</p>'];
        yield 'a marker in a value' => ['<li title="see data-phem-c=x">a</li>', '<li title="see data-phem-c=x" data-phem-c="phem1">a</li>'];
    }

    #[DataProvider('oneElement')]
    public function testTheFiberIdGoesOnTheRootElement(string $html, string $expected): void
    {
        self::assertSame($expected, self::wrapped($html));
    }

    /** @return iterable<string, array{0: string}> */
    public static function notOneElement(): iterable
    {
        yield 'text' => ['Hello'];
        yield 'empty' => [''];
        yield 'two elements' => ['<p>a</p><p>b</p>'];
        yield 'text after the element' => ['<p>a</p> and more'];
        yield 'text before the element' => ['and <p>a</p>'];
        yield 'another component' => ['<li data-phem-c="phem2">a</li>'];
        yield 'another component with a wrapper' => ['<phem-c data-phem-c="phem2">a</phem-c>'];
        yield 'a kept component' => ['<template data-phem-keep="phem2"></template>'];
        yield 'an element that does not close' => ['<div><p>a</p>'];
        yield 'a comment' => ['<!-- a --><p>a</p>'];
        yield 'a comment that does not close' => ['<div><!-- a</div>'];
        yield 'a script that does not close' => ['<div><script>a</div>'];
        yield 'a void element with an end tag' => ['<br></br>'];
        yield 'an end tag too many' => ['<p>a</p></p>'];
        yield 'a tag with no end' => ['<div><p title="a</div>'];
    }

    public function testTheValuesOfAnOpenTagAreEmptyForACheckOfItsNames(): void
    {
        // A feed item refuses its own `id` (see PhemRuntime::feedItem()), not the text of a user.
        self::assertSame('<li title="" data-x="" id="">', RootTag::withoutValues('<li title="what is my id=5?" data-x=\'a " b\' id="x">'));
        self::assertSame(0, preg_match('/\sid\s*=/i', RootTag::withoutValues('<li title="what is my id=5?">')));
    }

    #[DataProvider('notOneElement')]
    public function testAnHtmlThatIsNotOneElementHasAWrapper(string $html): void
    {
        self::assertNull(RootTag::find($html));
        self::assertSame('<phem-c data-phem-c="phem1">'.$html.'</phem-c>', self::wrapped($html));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string|null}> */
    public static function ownHtml(): iterable
    {
        yield 'a child inside' => ['<ul><li data-phem-c="phem2">a</li></ul>', '<ul><phem-c id="phem2"></phem-c></ul>', '<ul data-phem-c="phem1"><li data-phem-c="phem2">a</li></ul>'];
        yield 'whitespace around it' => ["\n <div class=\"x\"><b data-phem-c=\"phem2\">a</b></div>\n", "\n <div class=\"x\"><phem-c id=\"phem2\"></phem-c></div>\n", '<div class="x" data-phem-c="phem1"><b data-phem-c="phem2">a</b></div>'];
        yield 'a child at the root' => ['<li data-phem-c="phem2">a</li>', '<phem-c id="phem2"></phem-c>', null];
        yield 'a child after the element' => ['<p>a</p><li data-phem-c="phem2">a</li>', '<p>a</p><phem-c id="phem2"></phem-c>', null];
    }

    /** The scan reads the HTML with a placeholder for each child, and the fiber id goes in the full HTML. */
    #[DataProvider('ownHtml')]
    public function testTheRootElementIsInTheOwnHtml(string $html, string $own, ?string $expected): void
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');
        $fiber->rendered($html, $own);

        self::assertSame($expected ?? '<phem-c data-phem-c="phem1">'.$html.'</phem-c>', $fiber->wrapped());
    }

    public function testAKeptFiberIsATemplatePlaceholder(): void
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');
        $fiber->rendered('');
        $fiber->kept = true;

        self::assertSame('<template data-phem-keep="phem1"></template>', $fiber->wrapped());
    }

    public function testTheBroadcastKeysGoNextToTheFiberId(): void
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');
        $fiber->broadcast = ['k1', 'k2'];
        $fiber->rendered('<tr><td>1</td></tr>');

        self::assertSame('<tr data-phem-c="phem1" data-phem-broadcast="k1 k2"><td>1</td></tr>', $fiber->wrapped());
    }

    private static function wrapped(string $html): string
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');
        $fiber->rendered($html);

        return $fiber->wrapped();
    }
}
